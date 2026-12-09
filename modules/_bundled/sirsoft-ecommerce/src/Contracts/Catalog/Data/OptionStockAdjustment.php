<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data;

/**
 * 옵션 재고 증감 결과 (공개 계약 DTO)
 *
 * @since 1.4.2
 */
final readonly class OptionStockAdjustment
{
    /**
     * OptionStockAdjustment 생성자
     *
     * @param  int  $optionId  상품 옵션 id
     * @param  int  $productId  상품 id
     * @param  string|null  $sku  현재 옵션 SKU (없으면 null)
     * @param  int  $delta  반영한 증감량
     * @param  int  $stockAfter  반영 직후 옵션 재고 (재호출이면 첫 반영 직후 값)
     * @param  bool  $replayed  같은 멱등 키의 재호출이라 다시 반영하지 않았는지
     */
    public function __construct(
        public int $optionId,
        public int $productId,
        public ?string $sku,
        public int $delta,
        public int $stockAfter,
        public bool $replayed,
    ) {}
}
