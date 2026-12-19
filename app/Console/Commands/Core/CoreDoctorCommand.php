<?php

namespace App\Console\Commands\Core;

use App\Console\Commands\Traits\LocalizesDescription;
use App\CoreUpdate\CoreUpdatePreflight;
use App\Extension\Integrity\PackageSignatureVerifier;
use App\Extension\Integrity\SignatureBackend;
use App\Extension\Integrity\UnsignedPackagePolicy;
use App\Helpers\TimezoneHelper;
use App\Services\CoreUpdateService;
use App\Services\StorageLeftoverPruneService;
use App\Support\DiskSpace\DiskSpaceGuard;
use App\Support\PhpBinaryResolver;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * 코어 업데이트 전 서버 진단 — 읽기만 한다 (P4, 7.2.3).
 *
 * 공유 호스팅 운영자가 업데이트가 막히는 까닭(옛 PHP·서명 확인 불가·공간·쓰기 권한)을 한 번에 보게 한다. 항목마다 상태
 * (`ok`·`warn`·`block`)와 막혔을 때 실행할 정확한 명령을 낸다. 막힘이 하나라도 있으면 종료 코드 1.
 *
 * 출력에는 비밀값·호스트명·DB 접속 정보를 넣지 않는다 — 운영자가 그대로 질문 게시판에 붙여 넣는 출력이다.
 */
class CoreDoctorCommand extends Command
{
    use LocalizesDescription;

    protected $signature = 'core:doctor
        {--json : 진단 결과를 JSON 으로 출력}';

    /**
     * 커맨드를 실행합니다.
     *
     * @param  CoreUpdateService  $service  코어 업데이트 서비스
     * @return int 막힘이 있으면 1, 없으면 0
     */
    public function handle(CoreUpdateService $service): int
    {
        $items = [
            'php' => $this->checkPhp(),
            'signature' => $this->checkSignature(),
            'update' => $this->checkUpdate($service),
            'disk' => $this->checkDisk(),
            'writable' => $this->checkWritable(),
            'layout' => $this->checkLayout(),
            'last_failure' => $this->checkLastFailure(),
        ];

        $next = [];
        foreach ($items as $item) {
            if ($item['status'] !== 'ok' && $item['command'] !== null) {
                $next[] = $item['command'];
            }
        }
        $blocked = in_array('block', array_column($items, 'status'), true);

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode([
                'ok' => ! $blocked,
                'items' => $items,
                'next_steps' => array_values(array_unique($next)),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return $blocked ? self::FAILURE : self::SUCCESS;
        }

        foreach ($items as $key => $item) {
            $mark = match ($item['status']) {
                'ok' => '✅',
                'warn' => '⚠️ ',
                default => '❌',
            };
            $this->line($mark.' '.__('common.console.core_doctor.items.'.$key).': '.$item['summary']);
            foreach ($item['details'] as $detail) {
                $this->line('    '.$detail);
            }
        }

        $this->newLine();
        if ($next !== []) {
            $this->line(__('common.console.core_doctor.next_steps'));
            foreach (array_values(array_unique($next)) as $command) {
                $this->line('  '.$command);
            }
        }
        $blocked
            ? $this->error(__('common.console.core_doctor.result_blocked'))
            : $this->info(__('common.console.core_doctor.result_ok'));

        return $blocked ? self::FAILURE : self::SUCCESS;
    }

    /**
     * 1. PHP — 실행 경로·판·SAPI, `.env` `PHP_BINARY` 와 그 판, 자식 프로세스 실행 파일.
     *
     * @return array{status: string, summary: string, details: list<string>, command: string|null, data: array<string, mixed>}
     */
    private function checkPhp(): array
    {
        $runtime = PhpBinaryResolver::runtimeReport();
        $details = [
            __('common.console.core_doctor.php.child', ['path' => $runtime['child_binary']]),
            __('common.console.core_doctor.php.configured', ['value' => $runtime['configured'] ?? __('common.console.core_doctor.php.auto'), 'version' => $runtime['configured_version'] ?? '-']),
        ];
        $tooOld = version_compare(PHP_VERSION, '8.2.0', '<');

        return [
            'status' => $tooOld ? 'block' : ($runtime['mismatch'] ? 'warn' : 'ok'),
            'summary' => __('common.console.core_doctor.php.summary', ['path' => $runtime['binary'], 'version' => $runtime['version'], 'sapi' => $runtime['sapi']]),
            'details' => $runtime['mismatch'] ? [...$details, __('common.console.core_doctor.php.mismatch')] : $details,
            'command' => $runtime['mismatch'] ? PhpBinaryResolver::shellToken((string) $runtime['configured']).' artisan core:doctor' : null,
            'data' => $runtime,
        ];
    }

    /**
     * 2. 서명 확인 — 확인 방식, sodium 확장 유무, 「미서명 패키지 차단」.
     *
     * @return array{status: string, summary: string, details: list<string>, command: string|null, data: array<string, mixed>}
     */
    private function checkSignature(): array
    {
        $backend = app(PackageSignatureVerifier::class)->backend();
        $blocks = app(UnsignedPackagePolicy::class)->blocksUnsigned();
        $details = [
            __('common.console.core_doctor.signature.sodium', ['state' => SignatureBackend::nativeAvailable() ? __('common.console.core_doctor.yes') : __('common.console.core_doctor.no')]),
            __('common.console.core_doctor.signature.block_unsigned', ['state' => $blocks ? __('common.console.core_doctor.on') : __('common.console.core_doctor.off')]),
        ];

        // 확인할 수 없는데 차단이 켜져 있으면 서명된 공식 배포본도 받을 수 없다
        $status = $backend->canVerify() ? 'ok' : ($blocks ? 'block' : 'warn');

        return [
            'status' => $status,
            'summary' => $backend->label(),
            'details' => $details,
            // 설정(`G7_SIGNATURE_BACKEND=none`)으로 끈 서버는 그 줄을 되돌린 뒤 설정 캐시를 비우면 풀린다. 그 밖(sodium 확장도 순수
            // PHP 확인도 없음)은 서버 쪽 조치 뒤 확인 방식을 다시 보는 명령을 낸다 — 이 자리에서 대신 풀 명령은 없다
            'command' => match (true) {
                $status === 'ok' => null,
                config('app.update.signature_backend') === 'none' => PhpBinaryResolver::artisanCommand('config:clear'),
                default => PhpBinaryResolver::artisanCommand('about'),
            },
            'data' => ['backend' => $backend->value, 'sodium' => SignatureBackend::nativeAvailable(), 'block_unsigned' => $blocks],
        ];
    }

    /**
     * 3. 업데이트 확인 — GitHub 최신 판과 서명 자산 유무 (실패해도 다음 항목으로).
     *
     * @param  CoreUpdateService  $service  코어 업데이트 서비스
     * @return array{status: string, summary: string, details: list<string>, command: string|null, data: array<string, mixed>}
     */
    private function checkUpdate(CoreUpdateService $service): array
    {
        try {
            $result = $service->checkForUpdates();
        } catch (\Throwable $e) {
            $result = ['check_failed' => true, 'error' => $e->getMessage()];
        }

        if (! empty($result['check_failed'])) {
            return [
                'status' => 'warn',
                'summary' => __('common.console.core_doctor.update.check_failed'),
                'details' => [],
                'command' => PhpBinaryResolver::artisanCommand('core:check-updates'),
                'data' => ['check_failed' => true],
            ];
        }

        $signed = $result['signature_available'] ?? null;

        return [
            'status' => 'ok',
            'summary' => __('common.console.core_doctor.update.summary', [
                'current' => (string) ($result['current_version'] ?? '-'),
                'latest' => (string) ($result['latest_version'] ?? '-'),
            ]),
            'details' => [__('common.console.core_doctor.update.signed', [
                'state' => $signed === null ? '-' : ($signed ? __('common.console.core_doctor.yes') : __('common.console.core_doctor.no')),
            ])],
            'command' => null,
            'data' => [
                'current_version' => $result['current_version'] ?? null,
                'latest_version' => $result['latest_version'] ?? null,
                'update_available' => (bool) ($result['update_available'] ?? false),
                'signature_available' => $signed,
            ],
        ];
    }

    /**
     * 4. 공간 — 예산/디스크 여유, 업데이트 필요량 추정, 정리할 수 있는 용량.
     *
     * @return array{status: string, summary: string, details: list<string>, command: string|null, data: array<string, mixed>}
     */
    private function checkDisk(): array
    {
        $disk = app(CoreUpdatePreflight::class)->checkDiskSpace(true);
        try {
            $reclaimable = app(StorageLeftoverPruneService::class)->pruneWithSizes(0, 30, true)['total_bytes'];
        } catch (\Throwable) {
            $reclaimable = null;
        }

        $status = ! $disk['measurable'] ? 'warn' : ($disk['ok'] ? 'ok' : 'block');

        return [
            'status' => $status,
            'summary' => __('common.console.core_doctor.disk.summary', [
                'free' => $disk['free_bytes'] === null ? __('common.unknown') : DiskSpaceGuard::humanBytes((int) $disk['free_bytes']),
                'required' => DiskSpaceGuard::humanBytes((int) ($disk['required_bytes'] ?? 0)).(($disk['estimated'] ?? false) ? ' '.__('settings.core_update.web.preflight_estimated') : ''),
                'source' => __('common.console.core_doctor.disk.source_'.($disk['source'] ?? 'disk')),
            ]),
            'details' => [__('common.console.core_doctor.disk.reclaimable', ['size' => $reclaimable === null ? __('common.unknown') : DiskSpaceGuard::humanBytes($reclaimable)])],
            'command' => $status === 'ok' ? null : PhpBinaryResolver::artisanCommand('storage:prune-leftovers --dry-run --days=0'),
            'data' => $disk + ['reclaimable_bytes' => $reclaimable],
        ];
    }

    /**
     * 5. 쓰기 권한 — 업데이트 사전 진단의 쓰기 검사.
     *
     * @return array{status: string, summary: string, details: list<string>, command: string|null, data: array<string, mixed>}
     */
    private function checkWritable(): array
    {
        $writable = app(CoreUpdatePreflight::class)->checkWritableTargets(true);

        return [
            'status' => $writable['ok'] ? 'ok' : 'block',
            'summary' => $writable['ok']
                ? __('common.console.core_doctor.writable.ok', ['count' => $writable['checked']])
                : __('common.console.core_doctor.writable.blocked', ['count' => count($writable['blocked'])]),
            'details' => array_slice($writable['blocked'], 0, 10),
            // 웹 업데이트 시작 전 점검(`preflight_not_writable`)과 같은 다음 행동 — 파일 소유자 계정의 명령줄에서 업데이트한다
            'command' => $writable['ok'] ? null : PhpBinaryResolver::artisanCommand('core:update'),
            'data' => $writable,
        ];
    }

    /**
     * 6. 배치 — 앱 루트와 진입 파일이 앱 루트 밖에 있는지(`G7_BASE_PATH`).
     *
     * @return array{status: string, summary: string, details: list<string>, command: string|null, data: array<string, mixed>}
     */
    private function checkLayout(): array
    {
        $index = public_path('index.php');
        $usesBasePath = is_file($index) && preg_match('/define\s*\(\s*[\'"]G7_BASE_PATH/', (string) @file_get_contents($index)) === 1;

        return [
            'status' => 'ok',
            'summary' => __('common.console.core_doctor.layout.summary', ['path' => base_path()]),
            'details' => [__('common.console.core_doctor.layout.base_path', ['state' => $usesBasePath ? __('common.console.core_doctor.yes') : __('common.console.core_doctor.no')])],
            'command' => null,
            'data' => ['app_root' => base_path(), 'g7_base_path_defined' => $usesBasePath],
        ];
    }

    /**
     * 7. 마지막 실패 — 마지막 코어 업데이트 실패 리포트 경로와 시각.
     *
     * @return array{status: string, summary: string, details: list<string>, command: string|null, data: array<string, mixed>}
     */
    private function checkLastFailure(): array
    {
        // 리포트 이름의 시각 자리(YYYYmmdd_HHMMSS)를 정규식으로 맞춘다 — 지금 시각으로 만든 이름을 치환하면 초가 넘어가는 순간 어긋난다.
        // glob() 은 호스팅이 막을 수 있어 목록은 scandir 로 읽는다
        $sample = CoreUpdateService::updateReportPath('failure');
        $dir = dirname($sample);
        $regex = '/^'.str_replace('TIMESTAMP', '\d{8}_\d{6}', preg_quote((string) preg_replace('/\d{8}_\d{6}/', 'TIMESTAMP', basename($sample)), '/')).'$/';
        $files = [];
        foreach (is_dir($dir) ? (@scandir($dir) ?: []) : [] as $name) {
            if (preg_match($regex, $name) === 1) {
                $files[] = $dir.DIRECTORY_SEPARATOR.$name;
            }
        }
        rsort($files);
        $latest = $files[0] ?? null;

        return [
            'status' => 'ok',
            'summary' => $latest === null
                ? __('common.console.core_doctor.last_failure.none')
                // 콘솔 출력은 사이트 시간대로 보인다
                : __('common.console.core_doctor.last_failure.found', ['path' => $latest, 'at' => (string) TimezoneHelper::toSiteDateTimeString(Carbon::createFromTimestamp((int) @filemtime($latest)))]),
            'details' => [],
            'command' => null,
            'data' => ['path' => $latest],
        ];
    }
}
