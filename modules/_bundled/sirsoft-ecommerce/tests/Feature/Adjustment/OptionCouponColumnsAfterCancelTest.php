<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Adjustment;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 결함 ③ — 부분취소 뒤 남은 주문상품 행의 쿠폰 칸 3개(상품쿠폰·주문쿠폰 몫·쿠폰 합)와 새 칸(판매가 할인
 * 종류별·합계)이 남은 줄 재계산 값과 같다.
 */
class OptionCouponColumnsAfterCancelTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /**
     * 등급·통화·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * 취소 모양.
     *
     * @return array<string, array{0: string}> 이름 → [모양]
     */
    public static function shapes(): array
    {
        return ['partial_quantity' => ['partial_quantity'], 'whole_line' => ['whole_line'], 'two_steps' => ['two_steps']];
    }

    #[DataProvider('shapes')]
    /**
     * 상품쿠폰·주문쿠폰·판매가 할인이 걸린 주문을 부분취소(수량 일부·줄 전체·연속 2회)한 뒤 남은 행의 쿠폰 칸 3개와
     * 판매가 할인 칸이 재계산 값과 같은지 확인한다.
     *
     * @scenario case=option_coupon_columns_follow_recalc_after_cancel
     *
     * @effects option_coupon_columns_follow_recalc_after_cancel
     *
     * @param  string  $shape  취소 모양
     * @return void 반환값 없음
     */
    public function test_option_coupon_columns_follow_recalc_after_cancel(string $shape): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 200000);
        [$p1, $o1] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        [$p3, $o3] = $this->scenarioProduct(9900, 'taxable', 0, $policy);
        $member = $this->scenarioMember();
        $this->applySaleKind('grade_rate', [$p1, $p2, $p3]);
        $coupons = [
            'item' => [$o1->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10)->id]],
            'order' => $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 6000)->id,
        ];
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 3], [$o2, 2], [$o3, 1]], $member->id, $coupons));
        $rows = $order->options->keyBy('product_option_id');
        $this->assertGreaterThan(0, (float) $rows[$o1->id]->product_coupon_discount_amount);
        $this->assertGreaterThan(0, (float) $rows[$o2->id]->order_coupon_discount_amount);

        $steps = match ($shape) {
            'partial_quantity' => [[['order_option_id' => $rows[$o1->id]->id, 'cancel_quantity' => 1]]],
            'whole_line' => [[['order_option_id' => $rows[$o3->id]->id, 'cancel_quantity' => 1]]],
            'two_steps' => [[['order_option_id' => $rows[$o2->id]->id, 'cancel_quantity' => 1]], [['order_option_id' => $rows[$o1->id]->id, 'cancel_quantity' => 2]]],
        };
        $columns = ['product_coupon_discount_amount', 'order_coupon_discount_amount', 'coupon_discount_amount', 'sale_discount_amount', 'grade_discount_amount', 'subtotal_tax_amount', 'subtotal_tax_free_amount', 'subtotal_paid_amount'];
        foreach ($steps as $n => $items) {
            $preview = $this->cancelScenarioLines($order, $items);
            $recalc = collect($preview->recalculated->items)->keyBy('productOptionId');
            $live = $this->liveOptionColumns($order, $columns);
            $this->assertEqualsCanonicalizing(array_keys($recalc->all()), array_keys($live), "[{$shape}#{$n}] 남은 줄 = 재계산 줄");
            foreach ($live as $optionId => $cols) {
                $item = $recalc[$optionId];
                $expected = [
                    'product_coupon_discount_amount' => (float) $item->productCouponDiscountAmount,
                    'order_coupon_discount_amount' => (float) $item->orderCouponDiscountShare,
                    'coupon_discount_amount' => (float) $item->productCouponDiscountAmount,
                    'sale_discount_amount' => (float) $item->saleDiscountAmount,
                    'grade_discount_amount' => (float) $item->gradeDiscountAmount,
                    'subtotal_tax_amount' => (float) $item->taxableAmount,
                    'subtotal_tax_free_amount' => (float) $item->taxFreeAmount,
                    'subtotal_paid_amount' => (float) $item->finalAmount,
                ];
                $this->assertEquals($expected, $cols, "[{$shape}#{$n}] 옵션 {$optionId} 칸 ≠ 재계산");
            }
            $this->assertStoredOrderInvariants($order->fresh('options'), "{$shape}#{$n}");
        }
    }
}
