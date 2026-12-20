<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\Tosspayments\Concerns;

use Carbon\CarbonInterface;

/**
 * 토스 결제의 부분취소 가능 판정 본문 (주문 `payment.supports_partial_cancel`·개인결제 `personal_payment.supports_partial_cancel` 공유)
 *
 * 토스 문서(https://docs.tosspayments.com/guides/v2/cancel-payment, /guides/v2/get-started/payment-methods)의 제약:
 * - 에스크로 결제는 배송 정보 등록 뒤에는 구매확정 전 부분취소가 되지 않는다.
 * - 휴대폰 결제는 결제한 달의 말일까지만 취소된다(통신사 월 마감). 달이 바뀐 휴대폰 결제는 부분취소할 수 없다.
 * - 입금된 가상계좌는 환불 계좌로 부분취소된다 — 막지 않는다(입금 전 가상계좌는 이커머스가 이미 막는다).
 *
 * 주문 결제행과 개인결제 거래는 모델이 달라, 호출하는 리스너가 판정 값(수단·결제 시각·가상계좌·에스크로)만 뽑아 넘긴다.
 */
trait DecidesPartialCancel
{
    /**
     * 판정 값으로 부분취소 가능 여부를 돌려줍니다.
     *
     * @param  string  $method  결제수단 값 (PaymentMethodEnum 값)
     * @param  CarbonInterface|null  $paidAt  결제(입금) 시각
     * @param  bool  $isVirtualAccount  가상계좌 결제인지 (토스는 판정에 쓰지 않는다 — 네 PG 같은 서명)
     * @param  bool  $isEscrow  에스크로 결제인지
     * @return bool 부분취소 가능하면 true
     */
    protected function partialCancelAllowed(string $method, ?CarbonInterface $paidAt, bool $isVirtualAccount, bool $isEscrow): bool
    {
        if ($isEscrow) {
            return false;
        }

        if ($method === 'phone' && $paidAt !== null) {
            // 통신사 마감은 한국 시간 기준 월말이다 — PG·통신사 정산 월 규칙이라 사이트·보는 사람 시간대가 아니다(D4).
            // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
            $paidMonth = $paidAt->copy()->timezone('Asia/Seoul')->format('Y-m');

            // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
            return $paidMonth === now()->copy()->timezone('Asia/Seoul')->format('Y-m');
        }

        return true;
    }
}
