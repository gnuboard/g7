<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Concerns;

use Carbon\CarbonInterface;

/**
 * NHN KCP 부분취소 가능 판정 본문 (P-D7)
 *
 * 주문 결제(`payment.supports_partial_cancel`)와 개인결제(`personal_payment.supports_partial_cancel`)가 같은 규칙을 쓰도록
 * 판정 본문을 한 곳에 둔다. NHN KCP 공개 문서(developer.kcp.co.kr guide/mobile-payment·reference/escrow·guide/account)의 제약:
 * - 에스크로 결제는 구매확인 전 부분취소 금액 필드가 없어 일반 부분취소를 막는다.
 * - 입금된 가상계좌는 이 플러그인이 자동 환불하지 않는다 — 부분취소도 막는다.
 * - 휴대폰 결제는 결제한 달에만 취소된다 — 한국 시간으로 달이 바뀐 결제는 false.
 */
trait DecidesPartialCancel
{
    /**
     * 부분취소를 받을 수 있는 결제인지 판정합니다.
     *
     * @param  string  $method  결제수단 값 (card·phone·vbank …)
     * @param  CarbonInterface|null  $paidAt  결제(입금) 확인 시각
     * @param  bool  $isVirtualAccount  가상계좌 결제 여부
     * @param  bool  $isEscrow  에스크로 결제 여부
     * @return bool 부분취소 가능이면 true
     */
    protected function partialCancelAllowed(string $method, ?CarbonInterface $paidAt, bool $isVirtualAccount, bool $isEscrow): bool
    {
        if ($isEscrow || ($isVirtualAccount && $paidAt !== null)) {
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
