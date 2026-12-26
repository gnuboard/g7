<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Concerns;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;

/**
 * 같은 주문의 결제 콜백(승인·입금통보)을 한 번에 하나씩 처리하도록 잠근다.
 */
trait SerializesPaymentCallbacks
{
    /**
     * 주문 콜백 잠금을 잡습니다. 다른 콜백이 쥐고 있으면 대기 시간만큼 기다린 뒤 포기합니다.
     *
     * @param  string  $context  콜백 종류 (authCallback·vbankNotify 등)
     * @param  string  $orderNumber  주문번호
     * @return mixed 잡은 잠금
     *
     * @throws LockTimeoutException 대기 시간 안에 잠금을 잡지 못했을 때
     */
    protected function acquireOrderCallbackLock(string $context, string $orderNumber): mixed
    {
        $key = $this->callbackLockKey($context, $orderNumber);
        $lock = Cache::lock($key, $this->callbackLockTtlSeconds());

        try {
            $lock->block($this->callbackLockWaitSeconds());
        } catch (LockTimeoutException $e) {
            Log::warning('NHN KCP: callback lock timeout', [
                'context' => $context,
                'order_number' => $orderNumber,
                'lock_key' => $key,
            ]);

            throw $e;
        }

        return $lock;
    }

    /**
     * 주문 콜백 잠금을 풉니다. 잠금이 없으면 아무것도 하지 않습니다.
     *
     * @param  mixed  $lock  acquireOrderCallbackLock 이 돌려준 잠금
     * @return void 반환값 없음
     */
    protected function releaseOrderCallbackLock(mixed $lock): void
    {
        if (is_object($lock) && method_exists($lock, 'release')) {
            $lock->release();
        }
    }

    /**
     * 콜백 종류와 주문번호로 잠금 키를 만듭니다.
     *
     * @param  string  $context  콜백 종류
     * @param  string  $orderNumber  주문번호
     * @return string 잠금 키
     */
    protected function callbackLockKey(string $context, string $orderNumber): string
    {
        return 'sirsoft-pay_nhnkcp:callback:'
            .$context
            .':'
            .sha1(trim($orderNumber));
    }

    /**
     * 콜백 잠금의 유지 시간(초) — 콜백 안의 KCP 요청(승인 뒤 자동취소까지)보다 길어야 합니다.
     *
     * @return int 유지 시간(초)
     */
    protected function callbackLockTtlSeconds(): int
    {
        return RestKcpTransport::LOCK_TTL_SECONDS;
    }

    /**
     * 다른 콜백이 잠금을 쥐고 있을 때 기다리는 시간(초)입니다.
     *
     * @return int 대기 시간(초)
     */
    protected function callbackLockWaitSeconds(): int
    {
        return 10;
    }
}
