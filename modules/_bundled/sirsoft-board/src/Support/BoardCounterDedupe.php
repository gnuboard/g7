<?php

namespace Modules\Sirsoft\Board\Support;

use App\Extension\Cache\CacheDriverFactory;
use App\Seo\BotDetector;
use App\Seo\SeoRenderRequest;
use App\Support\RuntimeRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 링크 클릭·첨부 다운로드 집계의 제외 판정과 중복 판정.
 *
 * - 제외(isExcluded): 검색 봇(BotDetector::isBot), SEO 렌더러가 서버 자신에게 보내는 호출(SeoRenderRequest::matches),
 *   검수 런타임(RuntimeRole::isStage) — 배너·팝업 집계(BannerTrackingService::record)와 같은 기준.
 * - 중복(claim): 같은 사람이 같은 대상을 창(spam_security.link_download_dedupe_minutes, 기본 30분, 1~1440) 안에 다시 누르면
 *   세지 않는다. 사람 키는 회원이면 `u:{회원 ID}`, 비회원이면 sha256(IP|브라우저|app.key) — 키는 모듈 캐시에만 두고 저장하지 않는다.
 *
 * 자리는 원자적으로 선점한다(`add`) — 「있는지 보고(has) 나중에 저장(put)」하면 동시에 들어온 클릭이 모두 통과해 두 번 센다
 * (CooldownRule 과 같은 이유, 모듈 AGENTS.md 금지 패턴). 캐시가 오류를 내면 세지 않는다 — 집계 하나 때문에 다운로드·이동을
 * 막지 않되, 장애 중 반복 집계로 수가 부풀지 않게 한다.
 */
class BoardCounterDedupe
{
    /**
     * 창 기본값 (분)
     */
    public const DEFAULT_MINUTES = 30;

    /**
     * @param  BotDetector  $botDetector  검색 봇 판정기
     */
    public function __construct(private BotDetector $botDetector) {}

    /**
     * 이 요청을 집계에서 빼야 하는지 판정합니다 (봇·SEO 렌더러·검수 런타임).
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 빼야 하면 true
     */
    public function isExcluded(Request $request): bool
    {
        return RuntimeRole::isStage()
            || SeoRenderRequest::matches($request)
            || $this->botDetector->isBot($request);
    }

    /**
     * 같은 사람·같은 대상의 첫 집계 자리를 선점합니다.
     *
     * @param  string  $kind  대상 종류 (link | download)
     * @param  int  $id  대상 ID (링크 ID 또는 첨부 ID)
     * @param  Request  $request  HTTP 요청
     * @return bool 이번 요청이 세야 하는 첫 요청이면 true
     */
    public function claim(string $kind, int $id, Request $request): bool
    {
        $who = Auth::id() !== null
            ? 'u:'.Auth::id()
            : 'g:'.hash('sha256', (string) $request->ip().'|'.(string) $request->userAgent().'|'.(string) config('app.key'));

        $cache = CacheDriverFactory::extension('module', 'sirsoft-board');

        try {
            // audit:allow no-cache-facade-direct reason: CacheInterface 에는 원자적 선점(add)이 없다 — CooldownRule 과 같이 같은 스토어(getStore)와
            // 같은 키(resolveKey)로 add 만 직접 부른다.
            $store = Cache::store($cache->getStore());

            return (bool) $store->add($cache->resolveKey("counter:{$kind}:{$id}:{$who}"), 1, $this->windowMinutes() * 60);
        } catch (Throwable $e) {
            Log::warning('[sirsoft-board] 링크·다운로드 중복 판정 캐시 오류 — 이번 요청은 세지 않습니다', [
                'kind' => $kind,
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 중복 판정 창(분)을 설정 범위 안으로 잘라 돌려줍니다.
     *
     * @return int 창 (분)
     */
    public function windowMinutes(): int
    {
        $limits = config('sirsoft-board.limits', []);
        $min = (int) ($limits['link_download_dedupe_minutes_min'] ?? 1);
        $max = (int) ($limits['link_download_dedupe_minutes_max'] ?? 1440);

        // audit:allow service-config-value-clamp reason: 저장 검증(StoreBoardSettingsRequest)을 거치지 않은 손 편집 설정 파일도
        // 집계 창이 0 이나 수년이 되지 않게 읽는 쪽에서 한 번 더 자른다(배너 클릭 창 BannerTrackingService::clickDedupeMinutes 선례).
        $minutes = (int) g7_module_settings('sirsoft-board', 'spam_security.link_download_dedupe_minutes', self::DEFAULT_MINUTES);

        return max($min, min($max, $minutes));
    }
}
