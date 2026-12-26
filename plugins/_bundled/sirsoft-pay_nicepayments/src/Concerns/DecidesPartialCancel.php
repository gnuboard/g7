<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNicepayments\Concerns;

use Carbon\CarbonInterface;

/**
 * 나이스페이먼츠 부분 취소 가능 판정 본문 — 주문 결제(`payment.supports_partial_cancel`)와
 * 개인결제(`personal_payment.supports_partial_cancel`)가 같은 규칙을 쓰도록 한 자리에 둔다.
 *
 * - 가상계좌: 입금된 가상계좌 환불은 환불계좌가 필요해 일반 취소 훅이 처리하지 않고, 관리자 가상계좌 환불 API 는 전액취소 전용이다.
 * - 에스크로: 결과코드 2052 「에스크로 거래는 부분취소 불가」(P-D7).
 * - 휴대폰: 통신사 월 마감 때문에 결제한 달에만 취소된다 — 한국 시간으로 달이 바뀐 결제는 false.
 */
trait DecidesPartialCancel
{
    /**
     * 결제 사실로 부분 취소 가능 여부를 판정합니다.
     *
     * @param  string  $method  결제수단 값 (card·phone·vbank …)
     * @param  CarbonInterface|null  $paidAt  결제(입금) 시각
     * @param  bool  $isVirtualAccount  가상계좌 결제인지
     * @param  bool  $isEscrow  에스크로 결제인지
     * @return bool 부분 취소 가능하면 true
     */
    protected function partialCancelAllowed(string $method, ?CarbonInterface $paidAt, bool $isVirtualAccount, bool $isEscrow): bool
    {
        if ($isVirtualAccount || $isEscrow) {
            return false;
        }

        if ($method === 'phone' && $paidAt !== null) {
            // 휴대폰 결제 환불의 「같은 달」은 PG·통신사 정산 월 규칙이라 한국 시간으로 판정한다(D4).
            // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
            return $paidAt->copy()->timezone('Asia/Seoul')->format('Y-m')
                // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
                === now()->copy()->timezone('Asia/Seoul')->format('Y-m');
        }

        return true;
    }
}
