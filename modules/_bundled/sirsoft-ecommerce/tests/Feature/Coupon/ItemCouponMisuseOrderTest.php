<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon;

use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Exceptions\OrderProcessingException;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\BestCouponSelector;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품별 쿠폰 자리에 잘못 넣은 쿠폰으로는 주문이 만들어지지 않는다.
 *
 * 계산기를 흉내 내지 않고 임시 주문 → 주문 생성 경로를 그대로 지난다.
 */
class ItemCouponMisuseOrderTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 판매가 할인·통화 시험 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * 종류·적용 상품이 틀렸거나 두 번 쓴 쿠폰이 저장된 임시 주문은 주문이 되지 않고, 재고와 쿠폰이 그대로다.
     *
     * @scenario case=item_coupon_misuse
     *
     * @effects order_creation_blocked_for_misused_item_coupon
     *
     * @return void 반환값 없음
     */
    public function test_misused_item_coupon_blocks_order_creation(): void
    {
        $member = $this->scenarioMember();
        [$high, $highOption] = $this->scenarioProduct(500000);
        [$low, $lowOption] = $this->scenarioProduct(10000);
        $shipping = $this->scenarioCoupon($member, CouponTargetType::SHIPPING_FEE, 'rate', 100);
        $lowOnly = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 90, ['target_scope' => CouponTargetScope::PRODUCTS]);
        $lowOnly->coupon->products()->attach([$low->id => ['type' => 'include']]);
        $all = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10);
        $stock = $highOption->fresh()->stock_quantity;

        $cases = [
            '배송비 쿠폰' => [$shipping->id],
            '다른 상품 전용 쿠폰' => [$lowOnly->id],
            '한 장을 두 칸에' => [$all->id, $all->id],
        ];
        foreach ($cases as $name => $issueIds) {
            $orders = Order::count();
            try {
                $this->placeScenarioOrder($this->scenarioInput([[$highOption, 1]], $member->id, ['item' => [$highOption->id => $issueIds]]));
                $this->fail($name.': 주문이 만들어졌다');
            } catch (OrderProcessingException) {
                $this->assertSame($orders, Order::count(), $name);
                $this->assertSame($stock, $highOption->fresh()->stock_quantity, $name);
                $this->assertSame([CouponIssueRecordStatus::AVAILABLE], CouponIssue::whereIn('id', $issueIds)->get()->pluck('status')->unique()->values()->all(), $name);
            }
        }

        $order = $this->placeScenarioOrder($this->scenarioInput([[$lowOption, 1]], $member->id, ['item' => [$lowOption->id => [$lowOnly->id]]]));
        $this->assertEquals(9000, $order->total_product_coupon_discount_amount ?? $order->total_coupon_discount_amount);
        $this->assertSame(CouponIssueRecordStatus::USED, $lowOnly->fresh()->status);
    }

    /**
     * 최대 혜택 자동 선택은 여러 상품에 같은 발급분을 겹쳐 주지 않고, 고른 결과가 새 검사를 모두 통과한다.
     *
     * @scenario case=best_selection_many_lines
     *
     * @effects best_selection_never_repeats_an_issue
     *
     * @return void 반환값 없음
     */
    public function test_best_selection_never_repeats_an_issue(): void
    {
        $member = $this->scenarioMember();
        [, $highOption] = $this->scenarioProduct(500000);
        [$low, $lowOption] = $this->scenarioProduct(10000);
        $all = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10);
        $lowOnly = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 90, ['target_scope' => CouponTargetScope::PRODUCTS]);
        $lowOnly->coupon->products()->attach([$low->id => ['type' => 'include']]);
        $shipping = $this->scenarioCoupon($member, CouponTargetType::SHIPPING_FEE, 'rate', 100);

        $selection = app(BestCouponSelector::class)->select(
            $this->scenarioInput([[$highOption, 1], [$lowOption, 1]], $member->id),
            [$all->load('coupon'), $lowOnly->load('coupon'), $shipping->load('coupon')]
        );

        $picked = array_merge(...array_values($selection->itemCoupons));
        $this->assertSame($picked, array_values(array_unique($picked)));
        $this->assertSame([$highOption->id => [$all->id], $lowOption->id => [$lowOnly->id]], $selection->itemCoupons);
        $this->assertSame([], $selection->result->validationErrors);
    }

    /**
     * 자동 적용 쿠폰과 고객이 고른 상품 쿠폰은 함께 적용된다 — 임시 발급 ID 가 중복 검사에 걸리지 않는다.
     *
     * @scenario case=auto_and_customer_coupon
     *
     * @effects auto_coupon_is_not_treated_as_duplicate
     *
     * @return void 반환값 없음
     */
    public function test_auto_coupon_is_not_treated_as_duplicate(): void
    {
        $member = $this->scenarioMember();
        [, $option] = $this->scenarioProduct(100000);
        $auto = $this->scenarioCoupon(null, CouponTargetType::ORDER_AMOUNT, 'fixed', 5000, ['issue_method' => CouponIssueMethod::AUTO_APPLY]);
        $mine = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10);

        $this->assertInstanceOf(Coupon::class, $auto);
        $result = $this->scenarioCalc($this->scenarioInput([[$option, 1]], $member->id, ['item' => [$option->id => [$mine->id]]]));

        $this->assertSame([], $result->validationErrors);
        $this->assertEquals(10000, $result->summary->productCouponDiscount);
        $this->assertEquals(5000, $result->summary->orderCouponDiscount);
    }
}
