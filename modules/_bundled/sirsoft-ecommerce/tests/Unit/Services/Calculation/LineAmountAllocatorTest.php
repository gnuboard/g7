<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services\Calculation;

use Modules\Sirsoft\Ecommerce\DTO\AppliedShippingPolicy;
use Modules\Sirsoft\Ecommerce\DTO\ItemCalculation;
use Modules\Sirsoft\Ecommerce\DTO\MultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Services\Calculation\LineAmountAllocator;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 옵션 합계를 줄 몫으로 나누는 규칙.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/duplicate-option-lines.yaml
 */
class LineAmountAllocatorTest extends ModuleTestCase
{
    /**
     * 옵션 합계를 든 결과 줄을 만듭니다.
     *
     * @param  int  $unitPrice  단가
     * @param  int  $additional  추가옵션 단위 합계
     * @param  int  $quantity  수량
     * @param  int  $optionId  상품옵션 ID
     * @return ItemCalculation 결과 줄
     */
    private function line(int $unitPrice, int $additional, int $quantity, int $optionId = 1): ItemCalculation
    {
        return new ItemCalculation(
            productId: 1, productOptionId: $optionId, quantity: $quantity, unitPrice: $unitPrice, additionalOptionsTotal: $additional,
            subtotal: 50000, productCouponDiscountAmount: 1001, orderCouponDiscountShare: 777, pointsUsedShare: 100, pointsEarning: 481,
            taxableAmount: 47122, finalAmount: 47022, saleDiscountAmount: 1000, timesaleDiscountAmount: 1000,
            saleDiscounts: [['kind' => 'timesale', 'rule_id' => 7, 'amount' => 1000]],
            metadata: ['grade_earn_bonus' => ['type' => 'rate', 'value' => 1, 'amount' => 101]],
            appliedShippingPolicy: new AppliedShippingPolicy(policyId: 1, shippingAmount: 3000, extraShippingAmount: 2001, totalShippingAmount: 5001, shippingDiscountAmount: 500, standaloneShippingAmount: 3000),
        );
    }

    /**
     * 줄 몫을 모두 더하면 옵션 합계와 같고, 추가옵션 값이 다른 줄은 소계 비중대로 나뉘며 끝수는 마지막 줄이 받는다.
     *
     * @scenario case=line_shares_sum_to_option_total
     *
     * @effects line_shares_sum_to_option_total
     *
     * @return void 반환값 없음
     */
    public function test_shares_follow_subtotal_weight_and_sum_to_total(): void
    {
        $source = [$this->line(10000, 0, 1), $this->line(10000, 10000, 2), $this->line(9000, 0, 3, 2)];
        $lines = LineAmountAllocator::forResult(new OrderCalculationResult(items: $source), BaseMoney::forBaseCurrency());

        $this->assertSame([10000, 40000], [$lines[0]->subtotal, $lines[1]->subtotal]);
        $this->assertSame([200, 801], [$lines[0]->productCouponDiscountAmount, $lines[1]->productCouponDiscountAmount]);
        foreach (LineAmountAllocator::AMOUNT_FIELDS as $field) {
            $this->assertEquals($source[0]->{$field}, $lines[0]->{$field} + $lines[1]->{$field}, $field);
        }
        $this->assertSame(1000, $lines[0]->saleDiscounts[0]['amount'] + $lines[1]->saleDiscounts[0]['amount']);
        $this->assertSame(7, $lines[1]->saleDiscounts[0]['rule_id']);
        $this->assertSame(101, $lines[0]->metadata['grade_earn_bonus']['amount'] + $lines[1]->metadata['grade_earn_bonus']['amount']);

        $shipping = [$lines[0]->appliedShippingPolicy, $lines[1]->appliedShippingPolicy];
        $this->assertSame([5001, 500], [$shipping[0]->totalShippingAmount + $shipping[1]->totalShippingAmount, $shipping[0]->shippingDiscountAmount + $shipping[1]->shippingDiscountAmount]);
        $this->assertSame($shipping[1]->shippingAmount + $shipping[1]->extraShippingAmount, $shipping[1]->totalShippingAmount);
        $this->assertSame(3000, $shipping[1]->standaloneShippingAmount);

        $this->assertSame($source[2], $lines[2], '줄이 하나인 옵션은 그대로다');
        $this->assertSame(50000, $source[0]->subtotal, '원본 계산 결과는 바뀌지 않는다');
    }

    /**
     * 0원 줄만 있으면 똑같이 나누고, 적립은 정한 절사 단위를 따른다.
     *
     * @scenario case=zero_weight_split_evenly
     *
     * @effects zero_weight_split_evenly, mileage_rounding_respected
     *
     * @return void 반환값 없음
     */
    public function test_zero_weight_and_mileage_rounding(): void
    {
        $money = BaseMoney::forBaseCurrency();

        $this->assertSame([33, 33, 34], LineAmountAllocator::splitByWeight(100, [0, 0, 0], $money));
        $this->assertSame([200, 281], LineAmountAllocator::splitByWeight(481, [1, 1], $money, ['unit' => '100', 'method' => 'floor']));
    }

    /**
     * 쿠폰 이름 옆 금액은 줄이 받은 몫이다 — 쿠폰별 금액의 합이 그 줄의 할인액과 같고, 상품·주문 쿠폰은 따로 나누며, 받은 몫이 없는 쿠폰은 뺀다.
     *
     * @scenario case=coupon_label_shows_line_share
     *
     * @effects coupon_label_shows_line_share
     *
     * @return void 반환값 없음
     */
    public function test_coupon_shares_sum_to_line_discount(): void
    {
        $coupon = fn (int $id, string $target, int $amount) => ['coupon_issue_id' => $id, 'name' => "쿠폰{$id}", 'target_type' => $target, 'total_discount' => $amount];
        $shares = fn (array $coupons, int $product, int $order) => array_column(LineAmountAllocator::couponShares($coupons, $product, $order, new BaseMoney), 'discount_amount', 'coupon_issue_id');
        $both = [$coupon(1, 'product_amount', 4000), $coupon(2, 'product_amount', 2000), $coupon(3, 'order_amount', 900)];

        $this->assertSame([1 => 2000], $shares([$both[0]], 2000, 0));
        $this->assertSame([1 => 666, 2 => 334, 3 => 300], $shares($both, 1000, 300));
        $this->assertSame([1 => 4000, 2 => 2000, 3 => 900], $shares($both, 6000, 900), '한 줄이면 쿠폰 금액 그대로');
        $this->assertSame([], $shares($both, 0, 0));
        $this->assertSame([4 => 3000], $shares([$coupon(4, 'shipping_fee', 3000)], 0, 0), '배송비 쿠폰은 줄 할인액이 없다');
        $this->assertSame([], $shares([], 1000, 0));
    }

    /**
     * 소수를 쓰는 통화는 센트까지 나눠 합이 맞고, 옵션 합계로 만든 다통화 값은 나뉜 줄에서만 비운다(쓰는 쪽이 줄 몫으로 다시 바꾼다).
     *
     * @scenario case=line_shares_sum_to_option_total
     *
     * @effects multi_currency_values_follow_line_share
     *
     * @return void 반환값 없음
     */
    public function test_decimal_currency_and_multi_currency_values(): void
    {
        $this->assertSame([33.33, 33.33, 33.34], LineAmountAllocator::splitByWeight(100, [1, 1, 1], new BaseMoney(2)));

        $source = [$this->line(10000, 0, 1), $this->line(10000, 0, 1), $this->line(9000, 0, 3, 2)];
        $usd = new MultiCurrencyPrices(['USD' => ['final_amount' => 47.02]]);
        foreach ($source as $item) {
            $item->multiCurrency = $usd;
        }
        $lines = LineAmountAllocator::forResult(new OrderCalculationResult(items: $source), new BaseMoney(2));

        $this->assertNull($lines[0]->multiCurrency);
        $this->assertNull($lines[1]->multiCurrency);
        $this->assertSame($usd, $lines[2]->multiCurrency);
        $this->assertEquals(47022, $lines[0]->finalAmount + $lines[1]->finalAmount);
    }
}
