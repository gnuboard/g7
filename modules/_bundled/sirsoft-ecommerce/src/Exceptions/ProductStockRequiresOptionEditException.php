<?php

namespace Modules\Sirsoft\Ecommerce\Exceptions;

use Exception;

/**
 * 상품 재고 칸만 바꾸는 일괄 변경을 거부할 때 던지는 예외.
 *
 * 상품 재고는 활성 옵션 재고의 합이다. 활성 옵션이 2개 이상인(또는 옵션은 있는데 활성 옵션이 없는) 상품은 어느 옵션의
 * 재고를 바꿀지 정할 수 없으므로, 상품 재고 칸을 직접 바꾸면 합계 불변식이 깨진다 — 그 상품들을 모아 거부한다.
 */
class ProductStockRequiresOptionEditException extends Exception
{
    /**
     * @param  array<int, array{id: int, name: string}>  $products  거부한 상품 (id·현재 언어 이름)
     */
    public function __construct(
        public readonly array $products,
    ) {
        parent::__construct(trans_count('sirsoft-ecommerce::messages.products.stock_requires_option_edit_summary', ['count' => count($products)]));
    }

    /**
     * 상품별 안내 문구를 돌려줍니다.
     *
     * @return array<int, string> 상품마다 한 줄
     */
    public function messages(): array
    {
        return array_map(
            fn (array $product) => __('sirsoft-ecommerce::messages.products.stock_requires_option_edit', ['name' => $product['name']]),
            $this->products
        );
    }
}
