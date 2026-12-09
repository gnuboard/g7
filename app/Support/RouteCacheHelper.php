<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * 라우트 캐시(bootstrap/cache/routes-v*.php) 재빌드 헬퍼.
 *
 * 라우트의 소스(코어 routes/*.php, 활성 모듈·플러그인의 routes/api.php)를 변경하는
 * 모든 라이프사이클 지점이 이 헬퍼를 호출해 "변경 반영 + 캐시 재최적화"를 일관되게
 * 수행한다. 산발적으로 route:clear 를 각 지점에 뿌리면 누락이 생기고(확장 설치·활성화는
 * clear 조차 하지 않았다), 반대로 clear 만 하면 한 번 비워진 캐시가 재생성되지 않아
 * 성능 이점이 영구히 사라진다 — 이를 단일 SSoT 로 막는다.
 *
 * 라우트 캐시는 훅 캐시와 성질이 다르다. 훅 캐시는 항목이 없으면 스캔 폴백으로 동작해
 * 낡아도 안전하지만, **라우트 캐시에는 폴백이 없다** — 캐시에 없는 라우트는 그대로 404 다.
 * 오류도 경고도 남지 않고 그 엔드포인트만 조용히 사라지므로, 확장을 설치한 쪽에서는
 * "내 코드는 분명히 있는데 라우트가 없다" 는 형태로만 관측된다.
 *
 * 정책: 환경 무관 항상 재생성 (`ConfigCacheHelper` 와 동일). route:cache 는 그 자체로
 * 부팅 비용을 절감하고, 라우트는 배포 단위로 고정되므로 항상 켜두는 것이 이득이다.
 * local 개발 시 라우트 파일 수정이 즉시 반영되지 않는 점은 개발자가 `php artisan route:clear`
 * 로 대응하는 개발자 책임 영역이며, 확장 라우트는 `{module|plugin}:update` 가 이 헬퍼를
 * 경유하므로 그 경로에서는 자동 반영된다.
 */
class RouteCacheHelper
{
    /**
     * deferRebuilds() 중첩 깊이 — 0 보다 크면 rebuild() 는 대기 표시만 한다.
     */
    private static int $deferDepth = 0;

    /**
     * 묶는 동안 재생성 요청이 있었는지 여부.
     */
    private static bool $rebuildPending = false;

    /**
     * 콜백이 도는 동안의 재생성 요청을 모아 가장 바깥 호출이 끝날 때 한 번만 재생성합니다.
     *
     * 모듈·플러그인 비활성화는 1건마다 route:cache(일회용 앱 부팅)를 돌린다. 부팅 시 자동 비활성화 연쇄 17건에서
     * MySQL 연결 151개가 고갈됐다(공개 #145 F6). 여러 확장을 한꺼번에 바꾸는 경로는 이 래퍼로 감싼다.
     * 예외가 나도 깊이는 복구하고, 대기 중인 재생성은 실행한다(이미 바뀐 라우트를 캐시에 반영해야 한다 — 낡은
     * 라우트 캐시는 폴백이 없다).
     *
     * @param  callable  $callback  묶을 작업
     * @return mixed 콜백 반환값
     */
    public static function deferRebuilds(callable $callback): mixed
    {
        self::beginDeferral();

        try {
            return $callback();
        } finally {
            self::endDeferral();
        }
    }

    /**
     * 재생성 묶기 구간을 엽니다 — {@see deferRebuilds()} 를 콜백으로 감쌀 수 없는 진입점(작업 잠금 등)이 쓴다.
     *
     * 반드시 {@see endDeferral()} 과 짝을 이룬다. 일회용 앱은 굽고 나도 회수되지 않고 쌓이므로(회차마다 약 12MB,
     * 실측) 한 요청 안의 굽기 횟수가 곧 그 요청의 메모리 상한을 정한다.
     *
     * @return void 반환값 없음
     */
    public static function beginDeferral(): void
    {
        self::$deferDepth++;
    }

    /**
     * 재생성 묶기 구간을 닫습니다 — 가장 바깥 구간이 닫힐 때 대기 중인 재생성을 한 번만 실행합니다.
     *
     * @return void 반환값 없음
     */
    public static function endDeferral(): void
    {
        self::$deferDepth = max(0, self::$deferDepth - 1);

        if (self::$deferDepth === 0 && self::$rebuildPending) {
            self::$rebuildPending = false;
            self::rebuild();
        }
    }

    /**
     * 라우트 캐시를 다시 굽습니다 — 임시 파일에 다 구운 뒤 실제 파일과 바꿔 끼웁니다(`AtomicBootstrapCache`).
     *
     * `route:cache` 는 새 애플리케이션 인스턴스를 부팅해 라우트를 수집하므로, 방금 설치·활성화한 확장의
     * 라우트도 함께 잡힌다. 굽는 동안 실제 파일은 그대로 남아 다른 요청이 계속 쓴다 — 종전처럼 먼저 지우면
     * 그 사이 요청이 500 을 받았다.
     *
     * 설치 미완료(installer 실행 전) 환경에서는 불완전한 부팅을 캐시에 박제할 수 있으므로
     * clear 만 수행한다. 테스트 환경은 캐시 생성이 격리를 깨므로 동일하게 스킵한다.
     *
     * 재생성 실패(직렬화 불가한 클로저 라우트, 권한/디스크 등)는 치명적이지 않다 —
     * 실패하면 그때 route:clear 로 stale 캐시를 지워 다음 요청이 fresh 라우트로 안전하게 부팅된다.
     * 비어 있으면 느릴 뿐 정확하지만, 낡으면 방금 설치한 확장이 통째로 동작하지 않는다.
     *
     * deferRebuilds() 안에서는 대기 표시만 하고 즉시 돌아간다.
     *
     * @return void
     */
    public static function rebuild(): void
    {
        if (self::$deferDepth > 0) {
            self::$rebuildPending = true;

            return;
        }

        // 굽지 않는 환경(시험·설치 전)은 낡은 캐시만 지운다 (변경 반영 보장).
        if (app()->environment('testing') || ! self::isInstalled()) {
            Artisan::call('route:clear');

            return;
        }

        // 이 프로세스에서 일회용 앱을 하나 더 띄워도 되는지 먼저 본다 — 한도 상향 → 여유 판정 → 별도 프로세스 → 포기.
        // 메모리 고갈은 치명 오류라 아래 catch 가 받지 못한다. 포기하면 낡은 캐시만 지우고 표식을 남긴다(관리자 경고).
        $budget = FreshAppBootBudget::decide();
        if ($budget['decision'] === FreshAppBootBudget::SKIP) {
            Log::warning('라우트 캐시를 굽지 않았습니다 — 이 프로세스의 메모리 여유가 부족하고 별도 프로세스도 쓸 수 없습니다', $budget);
            Artisan::call('route:clear');
            BootstrapCacheMarker::mark(BootstrapCacheMarker::ROUTES, $budget['reason']);

            return;
        }

        try {
            // 먼저 지우지 않는다 — 지운 뒤 굽는 1~2초 사이 다른 요청이 500(`routes-v7.php: No such file`)을 받았다.
            // 임시 파일에 다 구운 뒤 실제 파일과 바꿔 끼우고, 굽기가 실패하면 그때 낡은 캐시를 지운다.
            //
            // `route:cache` 도 새 Application 을 부팅하며 전역 Container 인스턴스를 그 일회용 앱으로
            // 바꿔 놓는다(`config:cache` 와 동일). 되돌리지 않으면 이 뒤에 등록되는
            // `app()->terminating()` 이 종료되지 않는 앱에 걸려 실행되지 않는다 — 단독 실행
            // `core:execute-upgrade-steps` 가 라우트 재생성 뒤에 확장 캐시 버전을 올리므로 그
            // 재게시 예약이 그렇게 사라졌다 (2026-09-06 전수조사).
            $inChild = $budget['decision'] === FreshAppBootBudget::SUBPROCESS;
            $command = 'route:cache';
            $promoted = AtomicBootstrapCache::regenerate(
                'APP_ROUTES_CACHE',
                app()->getCachedRoutesPath(),
                $inChild
                    ? static fn () => FreshAppBootBudget::runInChild($command)
                    : static fn () => ConfigCacheHelper::withPreservedContainer(static fn () => Artisan::call('route:cache')),
                static fn () => Artisan::call('route:clear'),
            );

            if (! $inChild) {
                FreshAppBootBudget::recordInProcessBoot();
            }
            // 실패(false)면 낡은 캐시는 이미 지워졌다 — 비캐시로 느려진 상태라 포기와 같은 경고를 남긴다.
            BootstrapCacheMarker::settle(BootstrapCacheMarker::ROUTES, $promoted);
        } catch (\Throwable $e) {
            Log::warning('라우트 캐시 재생성 실패 (route:clear 로 stale 은 제거됨 — 다음 요청은 비캐시 부팅)', [
                'error' => $e->getMessage(),
            ]);
            BootstrapCacheMarker::settle(BootstrapCacheMarker::ROUTES, false);
        }
    }

    /**
     * 라우트 캐시만 제거합니다 (재생성 없음).
     *
     * 재생성이 부적절한 특수 경로(예: 코어 업데이트 흐름 중간 — vendor 교체 중 상태를
     * 캐시에 구울 수 없다)를 위한 보조 진입점.
     *
     * @return void
     */
    public static function clear(): void
    {
        Artisan::call('route:clear');
    }

    /**
     * G7 설치 완료 여부를 확인합니다.
     *
     * @return bool 설치 완료 시 true
     */
    private static function isInstalled(): bool
    {
        if (config('app.installer_completed')) {
            return true;
        }

        return file_exists(storage_path('app/g7_installed'));
    }
}
