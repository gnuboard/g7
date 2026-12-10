<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data;

use App\Contracts\Extension\HookPayloadInterface;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeDirection;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;

/**
 * 재고 변동 한 줄 (공개 계약 DTO — `sirsoft-ecommerce.stock.after_change` 의 첫 인자 원소)
 *
 * 상품 옵션 하나의 재고가 한 번 바뀐 기록이다. 큐 리스너도 같은 객체를 받는다(`HookPayloadInterface`).
 *
 * - 식별자는 `productOptionId`(+`productId`)다. `optionSku` 는 **변경 시점의 현재 상품 옵션 SKU** 로, 비어 있을 수 있고
 *   유일하지 않다 — 대조용 값으로만 쓴다(주문 시점 사본이 아니다).
 * - 옵션 ID 는 평소 재사용되지 않지만, 데이터를 지우고 다시 설치하면 처음부터 다시 매겨진다.
 * - `delta` 는 부호 있는 변동량(감소는 음수), `stockAfter` 는 변경 직후 옵션 재고다.
 * - `eventKey` 는 같은 변동을 두 번 처리하지 않도록 쓰는 멱등 키다(사유별 규칙은 확장점 문서).
 *
 * @since 1.4.2
 */
final readonly class StockChangeLine implements HookPayloadInterface
{
    /**
     * StockChangeLine 생성자
     *
     * @param  int  $productOptionId  상품 옵션 id
     * @param  int  $productId  상품 id
     * @param  string|null  $optionSku  변경 시점의 옵션 SKU (없으면 null, 대조용)
     * @param  int  $delta  부호 있는 변동량
     * @param  int  $stockAfter  변경 직후 옵션 재고
     * @param  StockChangeDirection  $direction  방향
     * @param  StockChangeReason  $reason  사유
     * @param  string|null  $orderNumber  주문 번호 (주문 경로가 아니면 null)
     * @param  int|null  $orderOptionId  주문 옵션 id
     * @param  string|null  $claimType  클레임 종류 (cancel|refund|return|exchange)
     * @param  int|null  $claimId  클레임 id (취소·환불·반품·교환 신청서)
     * @param  string  $eventKey  멱등 키
     */
    public function __construct(
        public int $productOptionId,
        public int $productId,
        public ?string $optionSku,
        public int $delta,
        public int $stockAfter,
        public StockChangeDirection $direction,
        public StockChangeReason $reason,
        public ?string $orderNumber,
        public ?int $orderOptionId,
        public ?string $claimType,
        public ?int $claimId,
        public string $eventKey,
    ) {}

    /**
     * 큐로 실을 값을 돌려줍니다.
     *
     * @return array<string, mixed> 필드 값
     */
    public function toHookPayload(): array
    {
        return [
            'productOptionId' => $this->productOptionId,
            'productId' => $this->productId,
            'optionSku' => $this->optionSku,
            'delta' => $this->delta,
            'stockAfter' => $this->stockAfter,
            'direction' => $this->direction,
            'reason' => $this->reason,
            'orderNumber' => $this->orderNumber,
            'orderOptionId' => $this->orderOptionId,
            'claimType' => $this->claimType,
            'claimId' => $this->claimId,
            'eventKey' => $this->eventKey,
        ];
    }

    /**
     * 실린 값으로 되살립니다.
     *
     * @param  array<string, mixed>  $data  `toHookPayload()` 값 (직렬화기가 복원한 뒤)
     * @return static 줄
     */
    public static function fromHookPayload(array $data): static
    {
        $direction = $data['direction'] ?? null;
        $reason = $data['reason'] ?? null;

        return new self(
            productOptionId: (int) ($data['productOptionId'] ?? 0),
            productId: (int) ($data['productId'] ?? 0),
            optionSku: isset($data['optionSku']) ? (string) $data['optionSku'] : null,
            delta: (int) ($data['delta'] ?? 0),
            stockAfter: (int) ($data['stockAfter'] ?? 0),
            direction: $direction instanceof StockChangeDirection ? $direction : StockChangeDirection::from((string) $direction),
            reason: $reason instanceof StockChangeReason ? $reason : StockChangeReason::from((string) $reason),
            orderNumber: isset($data['orderNumber']) ? (string) $data['orderNumber'] : null,
            orderOptionId: isset($data['orderOptionId']) ? (int) $data['orderOptionId'] : null,
            claimType: isset($data['claimType']) ? (string) $data['claimType'] : null,
            claimId: isset($data['claimId']) ? (int) $data['claimId'] : null,
            eventKey: (string) ($data['eventKey'] ?? ''),
        );
    }
}
