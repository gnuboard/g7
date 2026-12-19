<?php

namespace App\Extension\Vendor;

use App\Extension\Vendor\Exceptions\VendorInstallException;
use App\Support\DiskSpace\DiskSpaceGuard;
use Illuminate\Support\Facades\Log;

/**
 * Vendor 설치 진입점.
 *
 * CLI / 웹 인스톨러 / Admin API 모든 경로가 최종적으로 이 클래스를 경유합니다.
 * 모드를 결정(resolveMode)하고 적절한 전략으로 위임합니다.
 *
 * Composer 전략은 외부 콜백(executeComposer)에 위임 — 코어(CoreUpdateService)와
 * 확장(ExtensionManager)이 각자 기존 composer 실행 로직을 전달하는 형태.
 */
class VendorResolver
{
    /**
     * 환경 감지기·무결성 검사기·번들 설치기를 주입받습니다.
     *
     * @param  EnvironmentDetector  $environmentDetector  composer 실행 가능 여부를 판정하는 환경 감지기
     * @param  VendorIntegrityChecker  $integrityChecker  번들 zip·매니페스트 무결성 검사기
     * @param  VendorBundleInstaller  $bundleInstaller  번들 설치기
     * @return void 반환값 없음
     */
    public function __construct(
        private readonly EnvironmentDetector $environmentDetector,
        private readonly VendorIntegrityChecker $integrityChecker,
        private readonly VendorBundleInstaller $bundleInstaller,
    ) {}

    /**
     * 사용할 Vendor 모드를 결정합니다.
     *
     * 우선순위:
     * 1. 명시적 요청 모드 (composer/bundled) → 그대로 사용
     * 2. 업데이트 시 이전 설치 모드 상속 (auto가 아닐 때)
     * 3. 전역 기본값 config('app.install.default_vendor_mode')
     * 4. 환경 감지: composer 가능하면 composer, 불가 시 번들 존재 여부 확인
     *
     * @param  VendorInstallContext  $ctx  설치 컨텍스트
     * @return VendorMode 사용할 모드 (composer 또는 bundled)
     *
     * @throws VendorInstallException
     */
    public function resolveMode(VendorInstallContext $ctx): VendorMode
    {
        // 1. 명시적 지정
        if ($ctx->requestedMode !== VendorMode::Auto) {
            return $ctx->requestedMode;
        }

        // 2. 업데이트 시 이전 모드 상속
        if ($ctx->operation === 'update'
            && $ctx->previousMode !== null
            && $ctx->previousMode !== VendorMode::Auto
        ) {
            return $ctx->previousMode;
        }

        // 3. 전역 기본값
        $configured = config('app.install.default_vendor_mode', 'auto');
        if ($configured !== 'auto') {
            $parsed = VendorMode::tryFrom((string) $configured);
            if ($parsed !== null && $parsed !== VendorMode::Auto) {
                return $parsed;
            }
        }

        // 4. auto → 환경 감지
        if ($this->environmentDetector->canExecuteComposer($ctx->composerBinaryHint)) {
            return VendorMode::Composer;
        }

        // 5. composer 불가 → 번들 존재 확인
        $zipPath = $ctx->sourceDir.DIRECTORY_SEPARATOR.VendorIntegrityChecker::ZIP_FILENAME;
        if (file_exists($zipPath)) {
            return VendorMode::Bundled;
        }

        throw new VendorInstallException('no_vendor_strategy_available');
    }

    /**
     * Vendor 설치를 수행합니다.
     *
     * @param  VendorInstallContext  $ctx  설치 컨텍스트
     * @param  callable|null  $composerExecutor  Composer 모드일 때 실행될 콜백
     *                                           시그니처: fn(VendorInstallContext $ctx): VendorInstallResult
     * @return VendorInstallResult 설치 결과 (composer 실패로 번들에 넘어온 경우 `isFallback()` 이 true)
     *
     * @throws VendorInstallException
     */
    public function install(VendorInstallContext $ctx, ?callable $composerExecutor = null): VendorInstallResult
    {
        $mode = $this->resolveMode($ctx);

        Log::info('Vendor 설치 모드 결정됨', [
            'target' => $ctx->label(),
            'requested_mode' => $ctx->requestedMode->value,
            'resolved_mode' => $mode->value,
            'operation' => $ctx->operation,
        ]);

        $this->validateModeFeasibility($mode, $ctx, $composerExecutor);

        if ($mode === VendorMode::Composer && $this->canFallBackToBundle($ctx)) {
            try {
                return $this->executeComposer($ctx, $composerExecutor);
            } catch (\Throwable $composerFailure) {
                return $this->fallBackToBundle($ctx, $composerFailure);
            }
        }

        return match ($mode) {
            VendorMode::Composer => $this->executeComposer($ctx, $composerExecutor),
            VendorMode::Bundled => $this->executeBundle($ctx),
            VendorMode::Auto => throw new VendorInstallException('no_vendor_strategy_available'),
        };
    }

    /**
     * composer 실행이 실패했을 때 번들로 넘어가도 되는 실행인지 판정합니다.
     *
     * 운영자가 방식을 고르지 않은 실행(요청 모드 auto, 전역 기본값도 auto)이고 번들 zip 이 있을 때만
     * 넘어간다. composer 를 지정한 실행은 그 실패를 그대로 알린다 — 지정한 방식을 몰래 바꾸지 않는다.
     *
     * 사전 판정(`composer --version`)은 통과하지만 `composer install` 만 실패하는 서버가 있다(홈 디렉토리
     * 환경변수 없음, 디스크·네트워크·메모리 한도 등). 판정만으로는 그 서버를 가려낼 수 없다.
     *
     * @param  VendorInstallContext  $ctx  설치 컨텍스트
     * @return bool 넘어갈 수 있으면 true
     */
    private function canFallBackToBundle(VendorInstallContext $ctx): bool
    {
        if ($ctx->requestedMode !== VendorMode::Auto) {
            return false;
        }

        if (config('app.install.default_vendor_mode', 'auto') !== 'auto') {
            return false;
        }

        return file_exists($ctx->sourceDir.DIRECTORY_SEPARATOR.VendorIntegrityChecker::ZIP_FILENAME);
    }

    /**
     * composer 실패 뒤 번들로 vendor 를 구성합니다.
     *
     * composer 가 남긴 반쪽 vendor 는 번들 설치기가 통째로 치우고 번들 내용으로 바꾼다. 번들도 쓸 수
     * 없으면(무결성 불일치·풀기 실패) 처음의 composer 실패를 다시 던진다 — 운영자가 고쳐야 할 원인은 그쪽이다.
     * 다만 번들이 공간 부족으로 실패했으면 그 공간 부족 예외를 던진다(composer 를 고쳐도 풀리지 않는다).
     *
     * @param  VendorInstallContext  $ctx  설치 컨텍스트
     * @param  \Throwable  $composerFailure  composer 실행 실패
     * @return VendorInstallResult 번들 설치 결과 (`details.fallback_from`·`details.fallback_reason` 포함)
     *
     * @throws \Throwable 번들도 쓸 수 없을 때 처음의 composer 실패
     */
    private function fallBackToBundle(VendorInstallContext $ctx, \Throwable $composerFailure): VendorInstallResult
    {
        $reason = ComposerOutput::summarize($composerFailure->getMessage(), 8);

        Log::warning('Composer 실행 실패 — 번들 vendor 로 전환', [
            'target' => $ctx->label(),
            'operation' => $ctx->operation,
            'error' => $composerFailure->getMessage(),
        ]);

        try {
            $this->validateModeFeasibility(VendorMode::Bundled, $ctx, null);
            $result = $this->executeBundle($ctx);
        } catch (\Throwable $bundleFailure) {
            Log::error('번들 vendor 전환 실패 — composer 실패를 그대로 알림', [
                'target' => $ctx->label(),
                'bundle_error' => $bundleFailure->getMessage(),
            ]);

            // 공간 부족은 composer 를 고쳐도 풀리지 않는다 — 공간 부족 문장(필요·여유·정리 명령)을 그대로 알린다
            // (계획 P6 「같은 문구」, 7.2.3 계획 대조 3회차). composer 가 없는 공유호스팅은 늘 이 전환을 지난다
            if (DiskSpaceGuard::isSpaceError($bundleFailure)) {
                throw app(DiskSpaceGuard::class)->wrapIfSpaceError($bundleFailure, $ctx->targetDir);
            }

            throw $composerFailure;
        }

        return new VendorInstallResult(
            mode: $result->mode,
            strategy: $result->strategy,
            packageCount: $result->packageCount,
            durationSeconds: $result->durationSeconds,
            details: array_merge($result->details, [
                'fallback_from' => 'composer',
                'fallback_reason' => $reason,
            ]),
        );
    }

    /**
     * 선택된 모드가 실제로 가능한지 사전 검증합니다.
     *
     * @param  VendorMode  $mode  검증할 모드
     * @param  VendorInstallContext  $ctx  설치 컨텍스트
     * @param  callable|null  $composerExecutor  Composer 모드일 때 실행될 콜백
     * @return void 반환값 없음
     *
     * @throws VendorInstallException
     */
    private function validateModeFeasibility(
        VendorMode $mode,
        VendorInstallContext $ctx,
        ?callable $composerExecutor,
    ): void {
        if ($mode === VendorMode::Composer) {
            if (! $this->environmentDetector->canExecuteComposer($ctx->composerBinaryHint)) {
                throw new VendorInstallException('composer_not_available');
            }
            if ($composerExecutor === null) {
                throw new VendorInstallException(
                    errorKey: 'composer_execution_failed',
                    context: ['message' => 'composer executor callback not provided'],
                );
            }

            return;
        }

        if ($mode === VendorMode::Bundled) {
            $zipPath = $ctx->sourceDir.DIRECTORY_SEPARATOR.VendorIntegrityChecker::ZIP_FILENAME;
            if (! file_exists($zipPath)) {
                throw new VendorInstallException(
                    errorKey: 'bundle_zip_missing',
                    context: ['path' => $zipPath],
                );
            }

            $integrity = $this->integrityChecker->verify($ctx->sourceDir);
            if (! $integrity->valid) {
                throw new VendorInstallException(
                    errorKey: 'bundle_integrity_failed',
                    context: ['details' => implode(', ', $integrity->errorMessages())],
                );
            }
        }
    }

    /**
     * 호출부가 넘긴 콜백으로 composer install 을 실행합니다.
     *
     * @param  VendorInstallContext  $ctx  설치 컨텍스트
     * @param  callable  $composerExecutor  composer 실행 콜백
     * @return VendorInstallResult 설치 결과
     */
    private function executeComposer(VendorInstallContext $ctx, callable $composerExecutor): VendorInstallResult
    {
        $startTime = microtime(true);
        $result = $composerExecutor($ctx);
        $duration = microtime(true) - $startTime;

        if ($result instanceof VendorInstallResult) {
            return $result;
        }

        // 콜백이 단순 true/void를 반환한 경우 — 기본 결과 생성
        return new VendorInstallResult(
            mode: VendorMode::Composer,
            strategy: 'composer',
            packageCount: 0,
            durationSeconds: $duration,
            details: ['raw_result' => $result],
        );
    }

    /**
     * 번들 zip 을 풀어 vendor 를 구성합니다.
     *
     * @param  VendorInstallContext  $ctx  설치 컨텍스트
     * @return VendorInstallResult 설치 결과
     */
    private function executeBundle(VendorInstallContext $ctx): VendorInstallResult
    {
        return $this->bundleInstaller->install($ctx->sourceDir, $ctx->targetDir);
    }
}
