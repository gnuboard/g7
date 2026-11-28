<?php

namespace App\Http\Controllers\Api\Public;

use App\Analytics\AnalyticsConfig;
use App\Contracts\Extension\CacheInterface;
use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Services\Analytics\RealtimeService;
use Illuminate\Http\JsonResponse;

/**
 * 공개 현재 접속자 수 API
 *
 * 사용자 화면 방문자 카운터의 「현재」 칸이 읽는 값입니다 — 숫자 하나뿐이고 누가 접속했는지(방문자 키·IP·페이지)는
 * 싣지 않습니다. 기준은 관리자 실시간 화면과 같습니다: 최근 N분(설정 `realtime_window_minutes`) 안에 화면을 본
 * 사람 방문자(guest·member·admin)의 수.
 *
 * 로그인 없이 누구나 부르므로 짧게 캐시합니다. 운영자가 끄면(`public_online_enabled`) 404 입니다.
 */
class AnalyticsOnlineController extends PublicBaseController
{
    /**
     * 수를 다시 세기까지 기다리는 시간 (초)
     */
    private const CACHE_SECONDS = 15;

    /**
     * 공개 현재 접속자 컨트롤러를 생성합니다.
     *
     * @param  RealtimeService  $realtime  현재 접속자 서비스
     * @param  CacheInterface  $cache  캐시
     */
    public function __construct(
        private readonly RealtimeService $realtime,
        private readonly CacheInterface $cache,
    ) {
        parent::__construct();
    }

    /**
     * 현재 접속자 수를 조회합니다.
     *
     * @return JsonResponse `{ data: { count } }` (꺼져 있으면 404)
     */
    public function index(): JsonResponse
    {
        $config = AnalyticsConfig::fromSettings();

        if (! $config->publicOnlineEnabled) {
            // 끈 기능은 「0명」이 아니라 「없는 것」으로 답한다 — 0 을 그리면 아무도 없는 사이트로 읽힌다.
            return $this->error('analytics.online.disabled', 404);
        }

        $count = $this->cache->remember(
            'analytics:public-online:'.$config->realtimeWindowMinutes,
            fn (): int => $this->realtime->publicCount($config),
            self::CACHE_SECONDS,
        );

        return $this->success('analytics.online.fetch_success', ['count' => (int) $count]);
    }
}
