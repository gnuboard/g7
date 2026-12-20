<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources\Traits;

use Modules\Sirsoft\Ecommerce\Models\Product;

/**
 * 공개 상품 응답의 판매가 할인 키.
 *
 * `PriceQuoteService` 가 붙인 `price_quote`·`grade_restriction` 속성이 있을 때만 싣는다 — 관리자 응답·견적을 붙이지 않은
 * 응답은 키가 없다. 기존 `selling_price`·`discount_rate`(정가 대비)는 그대로 둔다.
 * 쓰는 리소스는 HasMultiCurrencyPrices 도 쓴다.
 */
trait HasSaleQuote
{
    /**
     * 판매가 할인 키 묶음.
     *
     * @param  Product|null  $product  견적을 붙인 상품 (null 이면 이 리소스의 상품)
     * @return array<string, mixed> sale_price·sale_price_formatted·sale_discount_rate·sale_discount_display·sale_discount_amount(_formatted)·multi_currency_sale_discount_amount·sale_badges·multi_currency_sale_price·grade_restriction
     */
    protected function saleQuoteFields(?Product $product = null): array
    {
        $product ??= $this->resource;
        $fields = [];
        $quote = $product->getAttribute('price_quote');
        if (is_array($quote)) {
            $fields = [
                'sale_price' => $this->roundToBaseCurrency($quote['sale_price']),
                'sale_price_formatted' => $this->formatBaseCurrency($quote['sale_price']),
                'sale_discount_rate' => (int) $quote['sale_discount_rate'],
                // 정액이 든 할인은 금액으로 보인다 — 화면은 rate 면 율, amount 면 1개 할인액(판매가 − 할인가)을 쓴다
                'sale_discount_display' => (string) ($quote['sale_discount_display'] ?? 'rate'),
                'sale_discount_amount' => $this->roundToBaseCurrency((float) ($quote['sale_discount'] ?? 0)),
                'sale_discount_amount_formatted' => $this->formatBaseCurrency((float) ($quote['sale_discount'] ?? 0)),
                'multi_currency_sale_discount_amount' => $this->buildMultiCurrencyPrices((float) ($quote['sale_discount'] ?? 0)),
                'sale_badges' => $quote['sale_badges'],
                'multi_currency_sale_price' => $this->buildMultiCurrencyPrices($quote['sale_price']),
            ];
        }
        if (array_key_exists('grade_restriction', $product->getAttributes())) {
            $fields['grade_restriction'] = $product->getAttribute('grade_restriction');
        }

        return $fields;
    }
}
