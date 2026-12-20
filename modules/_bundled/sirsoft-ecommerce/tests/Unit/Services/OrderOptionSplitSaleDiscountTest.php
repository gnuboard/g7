<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services;

use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문상품 행 분할·병합이 판매가 할인 칸을 수량대로 나누고 합친다 (계획 4-H-2 「주문상품 판매가 할인 4칸 + 영세 칸」 쓰기 경로).
 *
 * 일부 수량만 배송·구매확정하면 행이 둘로 갈린다. 판매가 할인 칸(타임세일·기획전·등급·합계)과 영세 금액, 그 다중 통화 칸이
 * 나뉘지 않으면 두 행이 각각 원래 줄 전체 할인액을 들고 있어 거래명세서·등급별 월별 현황의 할인 합계가 부푼다.
 *
 * 시나리오 매니페스트: `tests/scenarios/partial-cancel-sale-discount.yaml`
 */
class OrderOptionSplitSaleDiscountTest extends ModuleTestCase
{
    /** 판매가 할인·영세 칸과 원래 줄(수량 4) 값 */
    private const COLUMNS = [
        'timesale_discount_amount' => 4000,
        'exhibition_discount_amount' => 1200,
        'grade_discount_amount' => 800,
        'sale_discount_amount' => 6000,
        'subtotal_zero_rated_amount' => 2000,
    ];

    /**
     * 수량 4, 판매가 할인 칸이 채워진 배송완료 주문상품을 만듭니다.
     *
     * @return OrderOption 주문상품
     */
    private function deliveredOption(): OrderOption
    {
        $order = OrderFactory::new()->create(['order_status' => OrderStatusEnum::DELIVERED, 'currency' => 'KRW']);
        $values = ['option_status' => OrderStatusEnum::DELIVERED, 'delivered_at' => now()->subDay(), 'quantity' => 4];
        foreach (self::COLUMNS as $column => $amount) {
            $values[$column] = $amount;
            $values['mc_'.$column] = ['KRW' => $amount, 'USD' => round($amount / 1000, 2)];
        }

        return OrderOptionFactory::new()->forOrder($order)->create($values)->fresh();
    }

    /**
     * 일부 수량 분할은 판매가 할인·영세 칸(다중 통화 포함)을 수량 비율로 나누고, 두 행의 합은 원래 값이다.
     *
     * @scenario case=option_split_divides_sale_discount
     *
     * @effects option_split_and_merge_carry_sale_discount_columns
     *
     * @return void 반환값 없음
     */
    public function test_split_divides_sale_discount_columns_by_quantity(): void
    {
        $option = $this->deliveredOption();

        $result = app(OrderOptionService::class)->changeStatusWithQuantity($option, OrderStatusEnum::CONFIRMED, 1, [], true, false);
        $split = $result['split']->fresh();
        $rest = $option->fresh();

        foreach (self::COLUMNS as $column => $amount) {
            $this->assertEqualsWithDelta($amount / 4, (float) $split->{$column}, 0.01, $column.' 분할 행은 1/4');
            $this->assertEqualsWithDelta($amount * 3 / 4, (float) $rest->{$column}, 0.01, $column.' 남은 행은 3/4');
            $this->assertEqualsWithDelta($amount / 4, (float) $split->{'mc_'.$column}['KRW'], 0.01, 'mc_'.$column.' 분할 행');
            $this->assertEqualsWithDelta(($amount - $amount / 4) / 1000, (float) $rest->{'mc_'.$column}['USD'], 0.01, 'mc_'.$column.' 남은 행 USD');
        }
    }

    /**
     * 쿠폰 자리별 칸(상품쿠폰·주문쿠폰)도 분할 때 수량 비율로 나뉘고 병합 때 합쳐진다 — 거래명세서 줄 쿠폰 할인(S40)이 이 칸을 읽는다.
     *
     * @scenario case=option_split_divides_coupon_slot_columns
     *
     * @effects option_split_and_merge_carry_sale_discount_columns
     *
     * @return void 반환값 없음
     */
    public function test_split_and_merge_carry_coupon_slot_columns(): void
    {
        $option = $this->deliveredOption();
        $option->forceFill(['product_coupon_discount_amount' => 2000, 'order_coupon_discount_amount' => 1000, 'coupon_discount_amount' => 3000])->save();
        $service = app(OrderOptionService::class);

        $result = $service->changeStatusWithQuantity($option->fresh(), OrderStatusEnum::CONFIRMED, 1, [], true, false);
        $split = $result['split']->fresh();
        $rest = $option->fresh();

        $this->assertEqualsWithDelta(500, (float) $split->product_coupon_discount_amount, 0.01, '분할 행 상품쿠폰 1/4');
        $this->assertEqualsWithDelta(250, (float) $split->order_coupon_discount_amount, 0.01, '분할 행 주문쿠폰 1/4');
        $this->assertEqualsWithDelta(1500, (float) $rest->product_coupon_discount_amount, 0.01, '남은 행 상품쿠폰 3/4');
        $this->assertEqualsWithDelta(750, (float) $rest->order_coupon_discount_amount, 0.01, '남은 행 주문쿠폰 3/4');

        $merged = $service->changeStatusWithQuantity($rest, OrderStatusEnum::CONFIRMED, 3);
        $survivor = ($merged['merged_into'] ?? $merged['original'])->fresh();

        $this->assertSame(4, (int) $survivor->quantity);
        $this->assertEqualsWithDelta(2000, (float) $survivor->product_coupon_discount_amount, 0.01, '병합 뒤 상품쿠폰 원래 값');
        $this->assertEqualsWithDelta(1000, (float) $survivor->order_coupon_discount_amount, 0.01, '병합 뒤 주문쿠폰 원래 값');
    }

    /**
     * 갈린 두 행이 같은 상태로 다시 모이면(병합) 판매가 할인·영세 칸이 원래 값으로 합쳐진다.
     *
     * @scenario case=option_merge_sums_sale_discount
     *
     * @effects option_split_and_merge_carry_sale_discount_columns
     *
     * @return void 반환값 없음
     */
    public function test_merge_sums_sale_discount_columns_back(): void
    {
        $option = $this->deliveredOption();
        $service = app(OrderOptionService::class);

        $service->changeStatusWithQuantity($option, OrderStatusEnum::CONFIRMED, 1, [], true, false);
        $merged = $service->changeStatusWithQuantity($option->fresh(), OrderStatusEnum::CONFIRMED, 3);
        $survivor = ($merged['merged_into'] ?? $merged['original'])->fresh();

        $this->assertSame(4, (int) $survivor->quantity, '두 행이 하나로 모였다');
        foreach (self::COLUMNS as $column => $amount) {
            $this->assertEqualsWithDelta($amount, (float) $survivor->{$column}, 0.01, $column.' 병합 뒤 원래 값');
            $this->assertEqualsWithDelta($amount, (float) $survivor->{'mc_'.$column}['KRW'], 0.01, 'mc_'.$column.' 병합 뒤 원래 값');
        }
    }
}
