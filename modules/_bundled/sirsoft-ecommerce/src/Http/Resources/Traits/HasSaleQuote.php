<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources\Traits;

use Illuminate\Support\Arr;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Support\EarnedPointsFormatter;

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
     * @return array<string, mixed> sale_price·sale_price_formatted·sale_discount_rate·sale_discount_display·sale_discount_amount(_formatted)·multi_currency_sale_discount_amount·sale_badges·multi_currency_sale_price·base_price·coupon_price·coupon_discount_amount(각 _formatted·multi_currency_)·coupon_applied·points_earning·payment_prices·quantity_prices·grade_restriction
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
                // 할인마다 이름과 1개 할인액 — 상세의 할인 내역 줄이 어느 할인이 얼마인지 보인다
                'sale_badges' => array_map(
                    fn (array $badge) => Arr::except($badge, 'discount_amount') + $this->quoteMoney('discount_amount', $badge['discount_amount'] ?? 0),
                    $quote['sale_badges'] ?? []
                ),
                'multi_currency_sale_price' => $this->buildMultiCurrencyPrices($quote['sale_price']),
                // 할인 전 금액 — 기본 옵션 추가금을 더한 판매가 (판매가 할인·쿠폰 적용가의 취소선)
                ...$this->quoteMoney('base_price', $quote['base_price'] ?? $quote['sale_price']),
                // 가진 쿠폰·자동 적용 쿠폰을 가장 유리하게 쓴 금액
                ...$this->quoteMoney('coupon_price', $quote['coupon_price'] ?? $quote['sale_price']),
                ...$this->quoteMoney('coupon_discount_amount', $quote['coupon_discount'] ?? 0),
                'coupon_applied' => array_map(
                    fn (array $row) => Arr::except($row, 'discount_amount') + $this->quoteMoney('discount_amount', $row['discount_amount']),
                    $quote['coupon_applied'] ?? []
                ),
                'points_earning' => (int) ($quote['points_earning'] ?? 0),
                'points_earning_formatted' => EarnedPointsFormatter::format($quote['points_earning'] ?? 0),
            ];
            // 상품 상세에만 있다 — 결제수단별·수량별 금액
            if (isset($quote['payment_prices'])) {
                $fields['payment_prices'] = array_map(
                    fn (array $row) => ['method' => $row['method'], 'label' => $row['label']] + $this->quoteMoney('price', $row['price']) + $this->quoteMoney('discount_amount', $row['discount']),
                    $quote['payment_prices']
                );
            }
            if (isset($quote['quantity_prices'])) {
                $fields['quantity_prices'] = array_map(
                    fn (array $row) => ['quantity' => $row['quantity']] + $this->quoteMoney('total', $row['total']) + $this->quoteMoney('unit_price', $row['unit_price']) + $this->quoteMoney('discount_amount', $row['discount']),
                    $quote['quantity_prices']
                );
            }
        }
        if (array_key_exists('grade_restriction', $product->getAttributes())) {
            $fields['grade_restriction'] = $product->getAttribute('grade_restriction');
        }

        return $fields;
    }

    /**
     * 금액 하나를 값·표기·다중 통화 키로 만듭니다.
     *
     * @param  string  $key  응답 키
     * @param  int|float  $amount  기준 통화 금액
     * @return array<string, mixed> {key, key_formatted, multi_currency_key}
     */
    private function quoteMoney(string $key, int|float $amount): array
    {
        return [
            $key => $this->roundToBaseCurrency((float) $amount),
            $key.'_formatted' => $this->formatBaseCurrency((float) $amount),
            'multi_currency_'.$key => $this->buildMultiCurrencyPrices((float) $amount),
        ];
    }
}
