<?php

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature\Concerns;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Plugins\Sirsoft\PayNhnkcp\Concerns\SerializesPaymentCallbacks;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 같은 주문의 결제 콜백을 잠금으로 한 번에 하나씩 처리하는지 검증한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/payment-callback-lock.yaml`
 */
class SerializesPaymentCallbacksTest extends PluginTestCase
{
    private object $traitSubject;

    /**
     * 대기 0초·유지 5초로 줄인 잠금 대상을 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->traitSubject = new class
        {
            use SerializesPaymentCallbacks {
                acquireOrderCallbackLock as public;
                releaseOrderCallbackLock as public;
                callbackLockKey as public;
            }

            /**
             * 시험에서는 기다리지 않는다.
             *
             * @return int 대기 시간(초)
             */
            protected function callbackLockWaitSeconds(): int
            {
                return 0;
            }

            /**
             * 시험에서는 짧게 유지한다.
             *
             * @return int 유지 시간(초)
             */
            protected function callbackLockTtlSeconds(): int
            {
                return 5;
            }
        };
    }

    /**
     * 같은 콜백 종류·주문의 두 번째 잠금은 첫 잠금이 풀릴 때까지 잡히지 않는다.
     *
     * @scenario case=same_order
     *
     * @effects same_order_callbacks_are_serialized
     *
     * @return void 반환값 없음
     */
    public function test_same_context_and_order_are_serialized(): void
    {
        $orderNumber = 'ORD-KCP-LOCK-'.random_int(10000, 99999);
        $firstLock = $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);

        try {
            $this->expectException(LockTimeoutException::class);

            $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);
        } finally {
            $this->traitSubject->releaseOrderCallbackLock($firstLock);
        }
    }

    /**
     * 풀린 잠금은 다음 콜백이 다시 잡을 수 있다.
     *
     * @scenario case=released
     *
     * @effects released_lock_is_acquirable
     *
     * @return void 반환값 없음
     */
    public function test_released_lock_allows_next_callback(): void
    {
        $orderNumber = 'ORD-KCP-LOCK-'.random_int(10000, 99999);
        $firstLock = $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);
        $this->traitSubject->releaseOrderCallbackLock($firstLock);

        $secondLock = $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);

        $this->assertNotNull($secondLock);
        $this->traitSubject->releaseOrderCallbackLock($secondLock);
    }

    /**
     * 콜백 잠금은 KCP 요청 두 번(승인 뒤 자동취소)보다 오래 유지된다 — 짧으면 응답을 기다리는 사이 잠금이 풀려
     * 같은 주문의 콜백이 동시에 진행된다. 환불 잠금도 같은 값(RestKcpTransport::LOCK_TTL_SECONDS)을 쓴다.
     *
     * @scenario case=ttl
     *
     * @effects lock_ttl_outlasts_two_kcp_requests
     *
     * @return void 반환값 없음
     */
    public function test_default_lock_ttl_outlasts_two_kcp_requests(): void
    {
        $subject = new class
        {
            use SerializesPaymentCallbacks {
                callbackLockTtlSeconds as public;
            }
        };

        $this->assertSame(RestKcpTransport::LOCK_TTL_SECONDS, $subject->callbackLockTtlSeconds());
        $this->assertGreaterThan(2 * RestKcpTransport::MAX_REQUEST_SECONDS, RestKcpTransport::LOCK_TTL_SECONDS);
    }

    /**
     * 잠금 키는 콜백 종류와 주문번호마다 다르다.
     *
     * @scenario case=other_context_or_order
     *
     * @effects lock_key_is_scoped
     *
     * @return void 반환값 없음
     */
    public function test_lock_key_is_scoped_by_context_and_order(): void
    {
        $this->assertNotSame(
            $this->traitSubject->callbackLockKey('authCallback', 'ORD-KCP-LOCK-A'),
            $this->traitSubject->callbackLockKey('vbankNotify', 'ORD-KCP-LOCK-A'),
        );

        $this->assertNotSame(
            $this->traitSubject->callbackLockKey('authCallback', 'ORD-KCP-LOCK-A'),
            $this->traitSubject->callbackLockKey('authCallback', 'ORD-KCP-LOCK-B'),
        );
    }
}
