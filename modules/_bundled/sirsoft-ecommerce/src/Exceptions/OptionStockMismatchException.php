<?php

namespace Modules\Sirsoft\Ecommerce\Exceptions;

use Exception;

/**
 * 옵션 재고 조정에서 기대 SKU 와 현재 옵션 SKU 가 다를 때 던지는 공개 예외 (매니페스트 `public_api.classes`)
 *
 * 다른 확장이 자기 상품 코드와 옵션 id 대응을 잘못 들고 있으면 엉뚱한 옵션의 재고를 바꾼다 — `OptionStock::adjust()` 에
 * 기대 SKU 를 주면 그 대응을 여기서 거른다.
 *
 * @since 1.4.2
 */
class OptionStockMismatchException extends Exception
{
    /**
     * @param  int  $optionId  상품 옵션 id
     * @param  string  $expectedSku  기대 SKU
     * @param  string|null  $actualSku  현재 SKU
     */
    public function __construct(
        public readonly int $optionId,
        public readonly string $expectedSku,
        public readonly ?string $actualSku,
    ) {
        parent::__construct(__('sirsoft-ecommerce::exceptions.option_stock_sku_mismatch', [
            'option_id' => $optionId,
            'expected' => $expectedSku,
            'actual' => $actualSku ?? '-',
        ]));
    }
}
