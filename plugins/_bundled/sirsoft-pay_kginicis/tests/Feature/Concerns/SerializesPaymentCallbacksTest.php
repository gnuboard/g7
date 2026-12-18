<?php

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Concerns;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Plugins\Sirsoft\PayKginicis\Concerns\SerializesPaymentCallbacks;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 결제 콜백 직렬화 락의 겹침 방지·해제·키 범위·유지 시간을 검증한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/callback-lock-serialization.yaml`
 */
class SerializesPaymentCallbacksTest extends PluginTestCase
{
    private object $traitSubject;

    /**
     * 대기 없이 바로 시간 초과가 나는 락 사용 객체를 준비합니다.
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
             * 락 대기 시간을 0초로 줄입니다.
             *
             * @return int 초
             */
            protected function callbackLockWaitSeconds(): int
            {
                return 0;
            }

            /**
             * 락 유지 시간을 짧게 줄입니다.
             *
             * @return int 초
             */
            protected function callbackLockTtlSeconds(): int
            {
                return 5;
            }
        };
    }

    /**
     * 같은 문맥과 주문의 콜백은 겹치지 못한다.
     *
     * @scenario concern=serialization
     *
     * @effects same_order_callbacks_do_not_overlap
     *
     * @return void 반환값 없음
     */
    public function test_same_context_and_order_are_serialized(): void
    {
        $orderNumber = 'ORD-KG-LOCK-'.random_int(10000, 99999);
        $firstLock = $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);

        try {
            $this->expectException(LockTimeoutException::class);

            $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);
        } finally {
            $this->traitSubject->releaseOrderCallbackLock($firstLock);
        }
    }

    /**
     * 락은 승인·망취소·취소 API 를 모두 제한 시간까지 쓴 콜백이 끝날 때까지 유지된다.
     *
     * @scenario concern=ttl
     *
     * @effects lock_outlives_the_slowest_callback
     *
     * @return void 반환값 없음
     */
    public function test_lock_outlives_the_slowest_callback(): void
    {
        $subject = new class
        {
            use SerializesPaymentCallbacks {
                callbackLockTtlSeconds as public;
            }
        };
        $service = new \ReflectionClass(KgInicisApiService::class);
        $slowestCall = $service->getConstant('PG_CONNECT_TIMEOUT_SECONDS') + $service->getConstant('PG_REQUEST_TIMEOUT_SECONDS');

        $this->assertGreaterThan(3 * $slowestCall, $subject->callbackLockTtlSeconds());
    }

    /**
     * 앞선 콜백이 락을 풀면 다음 콜백이 들어온다.
     *
     * @scenario concern=release
     *
     * @effects released_lock_admits_the_next_callback
     *
     * @return void 반환값 없음
     */
    public function test_released_lock_allows_next_callback(): void
    {
        $orderNumber = 'ORD-KG-LOCK-'.random_int(10000, 99999);
        $firstLock = $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);
        $this->traitSubject->releaseOrderCallbackLock($firstLock);

        $secondLock = $this->traitSubject->acquireOrderCallbackLock('authCallback', $orderNumber);

        $this->assertNotNull($secondLock);
        $this->traitSubject->releaseOrderCallbackLock($secondLock);
    }

    /**
     * 문맥이나 주문이 다르면 서로 막지 않는다.
     *
     * @scenario concern=key_scope
     *
     * @effects lock_key_is_scoped_by_context_and_order
     *
     * @return void 반환값 없음
     */
    public function test_lock_key_is_scoped_by_context_and_order(): void
    {
        $this->assertNotSame(
            $this->traitSubject->callbackLockKey('authCallback', 'ORD-KG-LOCK-A'),
            $this->traitSubject->callbackLockKey('vbankNotify', 'ORD-KG-LOCK-A'),
        );

        $this->assertNotSame(
            $this->traitSubject->callbackLockKey('authCallback', 'ORD-KG-LOCK-A'),
            $this->traitSubject->callbackLockKey('authCallback', 'ORD-KG-LOCK-B'),
        );
    }
}
