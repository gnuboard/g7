<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Concerns;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

trait SerializesPaymentCallbacks
{
    /**
     * 같은 주문의 콜백이 겹치지 않도록 락을 얻습니다.
     *
     * @param  string  $context  콜백 문맥
     * @param  string  $orderNumber  주문번호
     * @return mixed 해제에 쓸 락
     *
     * @throws LockTimeoutException 대기 시간 안에 락을 얻지 못했을 때
     */
    protected function acquireOrderCallbackLock(string $context, string $orderNumber): mixed
    {
        $key = $this->callbackLockKey($context, $orderNumber);
        $lock = Cache::lock($key, $this->callbackLockTtlSeconds());

        try {
            $lock->block($this->callbackLockWaitSeconds());
        } catch (LockTimeoutException $e) {
            Log::warning('KG Inicis: callback lock timeout', [
                'context' => $context,
                'order_number' => $orderNumber,
                'lock_key' => $key,
            ]);

            throw $e;
        }

        return $lock;
    }

    /**
     * 얻은 락을 해제합니다.
     *
     * @param  mixed  $lock  해제할 락(얻기 전이면 null)
     * @return void 반환값 없음
     */
    protected function releaseOrderCallbackLock(mixed $lock): void
    {
        if (is_object($lock) && method_exists($lock, 'release')) {
            $lock->release();
        }
    }

    /**
     * 콜백 문맥과 주문번호로 락 키를 만듭니다.
     *
     * @param  string  $context  콜백 문맥
     * @param  string  $orderNumber  주문번호
     * @return string 락 키
     */
    protected function callbackLockKey(string $context, string $orderNumber): string
    {
        return 'sirsoft-pay_kginicis:callback:'
            .$context
            .':'
            .sha1(trim($orderNumber));
    }

    /**
     * 락 유지 시간을 돌려줍니다.
     *
     * @return int 초
     */
    protected function callbackLockTtlSeconds(): int
    {
        // 승인·망취소·취소 API 가 모두 제한 시간까지 걸려도 처리가 끝나기 전에 풀리지 않아야 한다.
        return 90;
    }

    /**
     * 락 대기 시간을 돌려줍니다.
     *
     * @return int 초
     */
    protected function callbackLockWaitSeconds(): int
    {
        return 10;
    }
}
