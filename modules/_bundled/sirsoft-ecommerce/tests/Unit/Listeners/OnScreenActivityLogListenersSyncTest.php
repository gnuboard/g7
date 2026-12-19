<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use Modules\Sirsoft\Ecommerce\Listeners\ClaimActivityLogListener;
use Modules\Sirsoft\Ecommerce\Listeners\OrderActivityLogListener;
use Modules\Sirsoft\Ecommerce\Listeners\ProductActivityLogListener;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 화면 안 활동 기록 표를 채우는 리스너는 동기로 구독한다
 *
 * 주문 상세·클레임 상세·상품 수정 화면은 처리 직후 자기 활동 기록 표를 다시 부른다.
 * 기록 리스너가 큐로 돌면 응답 뒤에 줄이 쓰여, 다시 부른 표에 방금 한 일이 없다
 * (브라우저 실측: 입금확인·상태 변경 뒤 10초 동안 새 줄 0, 새로고침해야 보임).
 */
class OnScreenActivityLogListenersSyncTest extends ModuleTestCase
{
    /**
     * 주문 상세 화면 기록 리스너의 모든 구독이 동기다
     *
     * @scenario listener=order
     *
     * @effects on_screen_activity_log_listeners_subscribe_sync
     *
     * @return void 반환값 없음
     */
    public function test_order_listener_subscriptions_are_sync(): void
    {
        $this->assertAllSync(OrderActivityLogListener::class);
    }

    /**
     * 클레임 상세 화면 기록 리스너의 모든 구독이 동기다
     *
     * @scenario listener=claim
     *
     * @effects on_screen_activity_log_listeners_subscribe_sync
     *
     * @return void 반환값 없음
     */
    public function test_claim_listener_subscriptions_are_sync(): void
    {
        $this->assertAllSync(ClaimActivityLogListener::class);
    }

    /**
     * 상품 수정 화면 기록 리스너의 모든 구독이 동기다
     *
     * @scenario listener=product
     *
     * @effects on_screen_activity_log_listeners_subscribe_sync
     *
     * @return void 반환값 없음
     */
    public function test_product_listener_subscriptions_are_sync(): void
    {
        $this->assertAllSync(ProductActivityLogListener::class);
    }

    /**
     * 리스너의 구독 목록에 큐 구독('sync' 가 true 가 아닌 것)이 없는지 단언합니다.
     *
     * @param  class-string  $class  검사할 리스너 클래스
     * @return void 반환값 없음
     */
    private function assertAllSync(string $class): void
    {
        $hooks = $class::getSubscribedHooks();
        $this->assertNotEmpty($hooks);

        $async = array_keys(array_filter($hooks, fn (array $h) => ($h['sync'] ?? false) !== true));

        $this->assertSame([], $async, $class.' 의 큐 구독: '.implode(', ', $async));
    }
}
