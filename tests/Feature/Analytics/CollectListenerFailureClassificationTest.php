<?php

namespace Tests\Feature\Analytics;

use App\Enums\Analytics\CollectFailureReason;
use App\Extension\HookListenerRegistrar;
use App\Http\Middleware\Analytics\TrackServerVisit;
use App\Models\Analytics\AnalyticsCollectFailure;
use App\Models\Analytics\AnalyticsVisit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\Support\Hooks\ThrowingHookListener;
use Tests\TestCase;

/**
 * 수집 진입 훅의 리스너 실패 분류 (공개 #170).
 *
 * 비콘 수집 API 와 서버 폴백 미들웨어는 `core.analytics.tracking_request_received` 를 발화하고, 코어 리스너
 * (`RecordTrackingRequestListener`)가 그 훅에서 방문을 적재한다. 수정 전에는:
 *
 * - 수집 API 는 확장 리스너의 예외까지 **`db_error` 로 오분류**했고, 그 뒤의 방문자 쿠키 발급을 건너뛰었다.
 * - 서버 폴백은 빈 catch 로 **완전히 침묵**해 방문이 기록 없이 사라졌다.
 *
 * 고친 뒤: 훅 호출을 리스너 단위로 격리하고, 실패 출처로 분류를 가른다 — 확장이면 `listener_exception`(훅·확장
 * 식별자), **코어 리스너면 종전대로 `db_error`**(적재 자체의 실패라 진단 화면이 그렇게 말해야 맞다).
 */
class CollectListenerFailureClassificationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 확장 리스너의 실패는 `listener_exception` 으로 분류되고, 코어 적재와 쿠키 발급은 이어진다.
     *
     * @scenario site_kind=collect_path, listeners=one_throws, driver=inline
     *
     * @effects collect_endpoint_classifies_extension_listener_failure_as_listener_exception
     *
     * @return void 반환값 없음
     */
    public function test_extension_listener_failure_is_classified_as_listener_exception(): void
    {
        $this->throwingListener('vendor-boom');
        $visits = AnalyticsVisit::count();

        $response = $this->postJson('/api/analytics/collect', [
            't' => 'pageview',
            'url' => 'https://example.test/board/free',
            'init' => true,
        ]);

        $response->assertNoContent();
        $this->assertNotNull($response->getCookie((string) config('analytics.cookies.visitor', 'g7_vid'), false), '확장 실패가 방문자 쿠키 발급을 건너뛰게 했다');
        $this->assertSame($visits + 1, AnalyticsVisit::count(), '확장 실패가 코어 적재를 막았다');

        $failure = AnalyticsCollectFailure::query()->latest('id')->firstOrFail();
        $this->assertSame(CollectFailureReason::ListenerException, $failure->reason, '확장 리스너 실패가 데이터베이스 오류로 오분류됐다');
        $this->assertStringContainsString('core.analytics.tracking_request_received', $failure->message);
        $this->assertStringContainsString('vendor-boom', $failure->message);
        $this->assertSame(0, AnalyticsCollectFailure::query()->where('reason', CollectFailureReason::DbError->value)->count());
    }

    /**
     * 코어 리스너의 실패는 종전대로 `db_error` 다 — 일괄 개명 방지 잠금.
     *
     * @scenario site_kind=collect_path, listeners=one_throws, driver=inline
     *
     * @effects core_listener_failure_stays_db_error
     *
     * @return void 반환값 없음
     */
    public function test_core_listener_failure_is_still_db_error(): void
    {
        $this->throwingListener('core');

        $this->postJson('/api/analytics/collect', [
            't' => 'pageview',
            'url' => 'https://example.test/board/free',
            'init' => true,
        ])->assertNoContent();

        $this->assertSame(1, AnalyticsCollectFailure::query()->where('reason', CollectFailureReason::DbError->value)->count(), '코어 리스너 실패가 db_error 가 아니다');
        $this->assertSame(0, AnalyticsCollectFailure::query()->where('reason', CollectFailureReason::ListenerException->value)->count());
    }

    /**
     * 확장과 코어 리스너가 모두 던지면 실패가 출처마다 따로 분류된다 — 확장은 `listener_exception`, 코어는 `db_error`.
     *
     * @scenario site_kind=collect_path, listeners=all_throw, driver=inline
     *
     * @effects collect_endpoint_classifies_extension_listener_failure_as_listener_exception, core_listener_failure_stays_db_error
     *
     * @return void 반환값 없음
     */
    public function test_every_throwing_listener_is_classified_by_its_source(): void
    {
        $this->throwingListener('vendor-boom');
        $this->throwingListener('core');

        $this->postJson('/api/analytics/collect', [
            't' => 'pageview',
            'url' => 'https://example.test/board/free',
            'init' => true,
        ])->assertNoContent();

        $this->assertSame(1, AnalyticsCollectFailure::query()->where('reason', CollectFailureReason::ListenerException->value)->where('message', 'like', '%vendor-boom%')->count());
        $this->assertSame(1, AnalyticsCollectFailure::query()->where('reason', CollectFailureReason::DbError->value)->count());
    }

    /**
     * 서버 폴백 수집의 확장 리스너 실패가 원장에 남고, 코어 적재는 이어진다.
     *
     * @scenario site_kind=collect_path, listeners=one_throws, driver=inline
     *
     * @effects server_fallback_listener_failure_is_recorded
     *
     * @return void 반환값 없음
     */
    public function test_server_fallback_tracking_failure_is_recorded(): void
    {
        $this->throwingListener('vendor-boom');
        $visits = AnalyticsVisit::count();

        $request = Request::create('/board/free', 'GET', server: [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36',
            'HTTP_ACCEPT_LANGUAGE' => 'ko-KR,ko;q=0.9',
            'REMOTE_ADDR' => '203.0.113.51',
        ]);
        app(TrackServerVisit::class)->terminate($request, new Response('<!doctype html><html></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']));

        $this->assertSame($visits + 1, AnalyticsVisit::count(), '확장 실패가 서버 폴백 적재를 막았다');

        $failure = AnalyticsCollectFailure::query()->latest('id')->first();
        $this->assertNotNull($failure, '서버 폴백의 리스너 실패가 아무 기록 없이 사라졌다');
        $this->assertSame(CollectFailureReason::ListenerException, $failure->reason);
        $this->assertStringContainsString('core.analytics.tracking_request_received', $failure->message);
        $this->assertStringContainsString('vendor-boom', $failure->message);
    }

    /**
     * 수집 진입 훅에서 던지는 리스너를 주어진 출처로, 코어 적재 리스너(우선순위 10)보다 앞에 답니다.
     *
     * @param  string  $source  등록 출처 ('core' 또는 확장 식별자)
     * @return void 반환값 없음
     */
    private function throwingListener(string $source): void
    {
        HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
            'core.analytics.tracking_request_received' => ['method' => 'action', 'priority' => 5, 'sync' => true],
        ], $source);
    }
}
