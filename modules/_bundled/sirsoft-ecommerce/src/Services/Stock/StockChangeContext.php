<?php

namespace Modules\Sirsoft\Ecommerce\Services\Stock;

use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;

/**
 * 재고 변동 맥락 (내부) — 재고를 바꾸는 호출부가 `StockService` 에 사유·클레임·멱등 키 재료를 넘긴다.
 *
 * 값이 없으면 `StockService` 메서드가 경로별 기본 사유를 쓴다. 공개 계약이 아니다(공개 값은 `StockChangeLine`).
 */
final class StockChangeContext
{
    /**
     * StockChangeContext 생성자
     *
     * @param  StockChangeReason  $reason  사유
     * @param  string|null  $claimType  클레임 종류 (cancel|refund|return|exchange)
     * @param  int|null  $claimId  클레임 신청서 id
     * @param  string|null  $eventKey  멱등 키 (주면 그대로 쓴다 — 클레임 줄·교환 재발송)
     * @param  string|null  $orderNumber  주문 번호 (모르면 주문 옵션에서 읽는다)
     */
    public function __construct(
        public readonly StockChangeReason $reason,
        public readonly ?string $claimType = null,
        public readonly ?int $claimId = null,
        public readonly ?string $eventKey = null,
        public readonly ?string $orderNumber = null,
    ) {}

    /**
     * 사유만 있는 맥락을 만듭니다.
     *
     * @param  StockChangeReason  $reason  사유
     * @return self 맥락
     */
    public static function of(StockChangeReason $reason): self
    {
        return new self($reason);
    }

    /**
     * 클레임 줄 맥락을 만듭니다 — 멱등 키 `claim:{type}:{itemId}:{direction}`.
     *
     * @param  StockChangeReason  $reason  사유
     * @param  string  $claimType  클레임 종류
     * @param  int|null  $claimId  클레임 신청서 id
     * @param  int  $itemId  클레임 품목 id
     * @return self 맥락
     */
    public static function claimItem(StockChangeReason $reason, string $claimType, ?int $claimId, int $itemId): self
    {
        return new self($reason, $claimType, $claimId, 'claim:'.$claimType.':'.$itemId.':'.$reason->direction()->value);
    }
}
