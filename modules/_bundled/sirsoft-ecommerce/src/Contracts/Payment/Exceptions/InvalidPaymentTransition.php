<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Payment\Exceptions;

use RuntimeException;

/**
 * 허용되지 않는 결제 상태 전이를 요청했을 때 던지는 공개 예외
 *
 * 재결제 복구에서 결제 완료 이력이나 부분 취소 이력이 있는 주문을 되살리려 할 때 쓴다.
 *
 * @since 1.4.0
 */
class InvalidPaymentTransition extends RuntimeException
{
    /** 결제 완료 이력이 있음 */
    public const PAID_HISTORY = 'paid_history';

    /** 부분 취소 이력이 있음 */
    public const PARTIAL_CANCEL_HISTORY = 'partial_cancel_history';

    /** 결제 실패 때 돌려준 쿠폰을 다시 쓸 수 없음(만료·회수·다른 주문 사용) — 1.4.2 */
    public const COUPON_UNAVAILABLE = 'coupon_unavailable';

    /** 결제 실패로 풀린 판매가 할인 한도(한정 수량·1인·월 한도)가 그새 소진되어 할인가로 다시 결제할 수 없음 — 1.5.0 */
    public const DISCOUNT_LIMIT_EXHAUSTED = 'discount_limit_exhausted';

    /** @var string 사유 코드(PAID_HISTORY, PARTIAL_CANCEL_HISTORY, COUPON_UNAVAILABLE, DISCOUNT_LIMIT_EXHAUSTED) */
    public string $reason = '';

    /**
     * 사유 코드로 예외를 만듭니다.
     *
     * @param  string  $orderNumber  주문번호
     * @param  string  $reason  사유 코드
     * @return self 예외
     */
    public static function because(string $orderNumber, string $reason): self
    {
        // 사유 코드는 그대로 `reason` 에 두고, 문구에는 사람이 읽는 사유를 싣는다(번역이 없으면 코드 그대로)
        $labelKey = 'sirsoft-ecommerce::exceptions.payment_contract.transition_reasons.'.$reason;
        $label = __($labelKey);
        $exception = new self(__('sirsoft-ecommerce::exceptions.payment_contract.transition_denied', ['order_number' => $orderNumber, 'reason' => $label !== $labelKey ? $label : $reason]));
        $exception->reason = $reason;

        return $exception;
    }

    /**
     * 고객이 직접 할 일이 있는 사유면 고객에게 보일 안내 문구를 돌려줍니다 (쿠폰 사용 불가·할인 한도 소진 — 새로 주문하도록 안내).
     *
     * 결제사 플러그인이 재결제 준비 실패 응답에 그대로 싣는다. 그 밖의 사유(결제·부분 취소 이력)는 null — 플러그인의 일반 문구를 쓴다.
     *
     * @since 1.5.0
     *
     * @return string|null 안내 문구
     */
    public function customerMessage(): ?string
    {
        if (! in_array($this->reason, [self::COUPON_UNAVAILABLE, self::DISCOUNT_LIMIT_EXHAUSTED], true)) {
            return null;
        }

        return __('sirsoft-ecommerce::exceptions.payment_contract.customer_messages.'.$this->reason);
    }
}
