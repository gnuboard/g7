<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data;

/**
 * 옵션 재고 읽기 결과 (공개 계약 DTO)
 *
 * @since 1.4.2
 */
final readonly class OptionStockSnapshot
{
    /**
     * OptionStockSnapshot 생성자
     *
     * @param  int  $optionId  상품 옵션 id
     * @param  int  $productId  상품 id
     * @param  string|null  $sku  현재 옵션 SKU (없으면 null, 대조용)
     * @param  int  $stockQuantity  현재 옵션 재고
     * @param  bool  $isActive  판매 중인 옵션인지 (상품 재고 합에 드는지)
     */
    public function __construct(
        public int $optionId,
        public int $productId,
        public ?string $sku,
        public int $stockQuantity,
        public bool $isActive,
    ) {}
}
