<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Concerns;

use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;

/**
 * 콜백 락을 얻지 못한 주문 결제의 복귀 주소를 정합니다.
 *
 * 승인 API 제한 시간이 락 대기보다 길어, 이중 제출된 뒤 요청이 앞 요청보다 먼저 끝날 수 있다.
 * 브라우저에는 뒤 요청의 응답이 보이므로 실패로 단정하지 않는다.
 * 이 경로는 PG 검증을 거치지 않은 비인증 요청이므로 영수증 쿠키를 발급하지 않는다.
 * 사용하는 컨트롤러는 `bridge`(이커머스 결제 공개 계약), `resolveSuccessUrl()`, `resolveFailUrl()` 을 갖는다.
 */
trait ResolvesBusyCallback
{
    /**
     * 주문을 다시 읽어 이미 결제됐으면 완료 화면, 아니면 처리 중 안내 주소를 돌려줍니다.
     *
     * @param  string  $orderNumber  주문번호
     * @return string 리다이렉트 URL
     */
    private function resolveBusyCallbackUrl(string $orderNumber): string
    {
        $order = $this->bridge->findOrderByNumber($orderNumber, 'kginicis');

        if ($order?->payment?->paymentStatus === PaymentStatusEnum::PAID) {
            return $this->resolveSuccessUrl($orderNumber);
        }

        Log::warning('KG Inicis: callback skipped because the callback lock is busy', [
            'order_number' => $orderNumber,
        ]);

        return $this->resolveFailUrl([
            'error' => 'callback_locked',
            'message' => __('sirsoft-pay_kginicis::messages.errors.callback_locked'),
            'orderId' => $orderNumber,
        ]);
    }
}
