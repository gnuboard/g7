<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Concerns;

use Carbon\CarbonInterface;

/**
 * KG이니시스 부분취소 가능 판정 본문 — 주문 결제(`payment.supports_partial_cancel`)와
 * 개인결제(`personal_payment.supports_partial_cancel`)가 같은 규칙을 쓰도록 한곳에 둔다.
 *
 * KG이니시스 취소 매뉴얼(https://manual.inicis.com/pay/cancel.html)의 제약:
 * - 휴대폰 결제는 「당월 거래만 취소가 가능」하다 — 한국 시간으로 달이 바뀐 결제는 false(토스와 같은 판정).
 * - 에스크로 결제는 배송등록 뒤 구매거절 절차로만 돌려줄 수 있어 일반 부분취소를 막는다.
 * - 입금된 가상계좌는 `/v2/pg/partialRefund/vacct` 로 부분환불되므로 막지 않는다. 입금 전 가상계좌는 이커머스가 이미 막는다.
 */
trait DecidesPartialCancel
{
    /**
     * 결제 사실로 부분취소 가능 여부를 판정합니다.
     *
     * @param  string  $method  결제수단 값 (card·phone·vbank …)
     * @param  CarbonInterface|null  $paidAt  결제(입금) 시각
     * @param  bool  $isVirtualAccount  가상계좌 결제인지 (이니시스는 판정에 쓰지 않는다 — 다른 PG 와 같은 시그니처)
     * @param  bool  $isEscrow  에스크로 결제인지
     * @return bool 부분취소 가능 여부
     */
    protected function partialCancelAllowed(string $method, ?CarbonInterface $paidAt, bool $isVirtualAccount, bool $isEscrow): bool
    {
        if ($isEscrow) {
            return false;
        }

        if ($method === 'phone' && $paidAt !== null) {
            // 휴대폰 결제 환불의 「같은 달」은 PG·통신사 정산 월 규칙이라 사이트·보는 사람 시간대가 아니라 한국 시간으로 판정한다(D4).
            // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
            return $paidAt->copy()->timezone('Asia/Seoul')->format('Y-m')
                // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
                === now()->copy()->timezone('Asia/Seoul')->format('Y-m');
        }

        return true;
    }
}
