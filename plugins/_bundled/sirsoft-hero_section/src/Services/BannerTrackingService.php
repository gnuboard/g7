<?php

namespace Plugins\Sirsoft\HeroSection\Services;

use App\Helpers\TimezoneHelper;
use App\Seo\BotDetector;
use App\Seo\SeoRenderRequest;
use App\Support\RuntimeRole;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Contracts\Extension\CacheInterface;
use Plugins\Sirsoft\HeroSection\Enums\BannerStatus;
use Plugins\Sirsoft\HeroSection\Models\Banner;
use Plugins\Sirsoft\HeroSection\Repositories\Contracts\BannerMetricRepositoryInterface;
use Plugins\Sirsoft\HeroSection\Repositories\Contracts\BannerRepositoryInterface;

/**
 * 배너 노출·클릭 보고 적재
 *
 * 공개 배너 응답은 방문자 공용 캐시라 서버가 노출을 셀 수 없다 — 브라우저가 실제로 보인 배너와 누른 배너를 알려 온다.
 *
 * - 빼는 것: 봇, SEO 렌더러 자기 호출, 검수(stage) 런타임, 지금 노출 중이 아닌 배너(코어 방문 수집과 같은 제외 기준)
 * - 노출: 한 요청 안의 같은 배너는 한 번. 「페이지 진입당 배너별 1회」는 브라우저가 보장한다(마운트 단위 기억)
 * - 클릭: 같은 사람(IP + 브라우저)의 같은 배너 반복 클릭은 설정 `click_dedupe_minutes`(기본 30분) 안에서 한 번.
 *   판정 키는 해시로 만들어 캐시에만 두고 저장하지 않는다.
 */
class BannerTrackingService
{
    /** 클릭 중복 판정 기본 시간(분) */
    public const DEFAULT_CLICK_DEDUPE_MINUTES = 30;

    /**
     * BannerTrackingService 생성자
     *
     * @param  BannerRepositoryInterface  $banners  배너 Repository
     * @param  BannerMetricRepositoryInterface  $metrics  성과 Repository
     * @param  BotDetector  $botDetector  봇 판별기
     * @param  CacheInterface  $cache  플러그인 캐시 (클릭 중복 판정 키)
     */
    public function __construct(
        private BannerRepositoryInterface $banners,
        private BannerMetricRepositoryInterface $metrics,
        private BotDetector $botDetector,
        private CacheInterface $cache,
    ) {}

    /**
     * 보고 이벤트를 적재합니다 — 실패해도 예외를 밖으로 던지지 않습니다(보고 경로는 늘 204).
     *
     * @param  Request  $request  HTTP 요청
     * @param  list<array{banner_id: int, type: string}>  $events  검증된 이벤트
     * @return array{impressions: int, clicks: int} 실제로 센 수
     */
    public function record(Request $request, array $events): array
    {
        $counted = ['impressions' => 0, 'clicks' => 0];

        if (RuntimeRole::isStage() || SeoRenderRequest::matches($request) || $this->botDetector->isBot($request)) {
            return $counted;
        }

        // 한 요청 안에서 유형별로 같은 배너는 한 번
        $byType = ['impression' => [], 'click' => []];
        foreach ($events as $event) {
            $byType[$event['type']][(int) $event['banner_id']] = true;
        }

        $ids = array_keys($byType['impression'] + $byType['click']);
        $now = Carbon::now('UTC');
        $exposed = $this->banners->findMany($ids)
            ->filter(fn (Banner $banner) => $banner->statusAt($now) === BannerStatus::Active)
            ->keyBy('id');
        // audit:allow datetime-display-user-timezone reason: 사이트 표준시 일자 키 — 일 집계 기준(기계값)
        $date = Carbon::now(TimezoneHelper::getSiteTimezone())->toDateString();
        $dedupeSeconds = $this->clickDedupeMinutes() * 60;
        $who = hash('sha256', (string) $request->ip().'|'.(string) $request->userAgent().'|'.(string) config('app.key'));

        foreach ($exposed as $id => $banner) {
            $impressions = isset($byType['impression'][$id]) ? 1 : 0;
            $clicks = 0;

            // 판정 키는 플러그인 캐시에만 둔다(해시라 원래 값을 되돌릴 수 없다). has→put 사이 동시 클릭은 드물게 2회로 셀 수 있다(알려진 한계)
            $key = "click:{$id}:{$who}";
            if (isset($byType['click'][$id]) && ! $this->cache->has($key)) {
                $this->cache->put($key, 1, $dedupeSeconds);
                $clicks = 1;
            }

            $this->metrics->increment((int) $id, $date, $impressions, $clicks);
            $counted['impressions'] += $impressions;
            $counted['clicks'] += $clicks;
        }

        return $counted;
    }

    /**
     * 클릭 중복 판정 시간(분) — 플러그인 설정 `click_dedupe_minutes`(1~1440).
     *
     * @return int 분
     */
    public function clickDedupeMinutes(): int
    {
        $value = (int) (plugin_setting('sirsoft-hero_section', 'click_dedupe_minutes', self::DEFAULT_CLICK_DEDUPE_MINUTES) ?? self::DEFAULT_CLICK_DEDUPE_MINUTES);

        // audit:allow service-config-value-clamp reason: 설정 검증과 같은 범위 — 저장소가 깨져도 0 분(무제한 클릭)이나 수년 창이 되지 않게
        return max(1, min(1440, $value));
    }
}