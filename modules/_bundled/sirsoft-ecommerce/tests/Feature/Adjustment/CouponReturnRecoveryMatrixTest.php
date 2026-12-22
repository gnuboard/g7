<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Adjustment;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 쿠폰 반환·회수 매트릭스 — 「쿠폰 종류 4(상품·주문·배송비·자동) × 최소금액 깨짐 여부 × 판매가 할인 유무 ×
 * 전체/부분 = 32」, INV-6·7.
 *
 * 줄 2개(20,000 × 2 · 15,000 × 1), 고정 배송비 3,000. 깨짐 케이스는 쿠폰 최소금액(상품 25,000 · 그 밖 40,000)이 주문 때는
 * 넘고 첫 줄 1개 취소 뒤에는 못 넘는다(판매가 할인 10% 가 있어도). 케이스 이름 = `쿠폰|깨짐|할인|범위`.
 */
class CouponReturnRecoveryMatrixTest extends ModuleTestCase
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
     * 케이스.
     *
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: string}> 이름 → [쿠폰, 깨짐, 판매가 할인, 범위]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (['product', 'order', 'shipping', 'auto'] as $coupon) {
            foreach ([true, false] as $broken) {
                foreach ([true, false] as $sale) {
                    foreach (['full', 'partial'] as $scope) {
                        $cases[$coupon.'|'.($broken ? 'min_broken' : 'min_kept').'|'.($sale ? 'sale' : 'no_sale').'|'.$scope] = [$coupon, $broken, $sale, $scope];
                    }
                }
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * 전체취소면 고객 쿠폰은 쿠폰함으로 반환(available)되고 자동 적용 발급 행은 cancelled 로 닫히며, 부분취소로 최소금액이
     * 깨지면 재계산에서 그 쿠폰 할인이 빠지고 같은 규칙으로 반환·닫힘, 깨지지 않으면 할인이 남고 used 그대로인지 —
     * 그리고 환불액이 「직전 − 재계산」인지 확인한다.
     *
     * @scenario case=coupon_return_recovery_matrix
     *
     * @effects coupon_return_recovery_matrix
     *
     * @param  string  $kind  쿠폰 종류
     * @param  bool  $broken  최소금액 깨짐 케이스
     * @param  bool  $sale  판매가 할인 유무
     * @param  string  $scope  취소 범위(full·partial)
     * @return void 반환값 없음
     */
    public function test_coupon_return_recovery_matrix(string $kind, bool $broken, bool $sale, string $scope): void
    {
        $case = "{$kind}|".($broken ? 'min_broken' : 'min_kept').'|'.($sale ? 'sale' : 'no_sale')."|{$scope}";
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$p1, $o1] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(15000, 'taxable', 0, $policy);
        $member = $this->scenarioMember();
        if ($sale) {
            $this->applySaleKind('grade_rate', [$p1, $p2]);
        }
        $min = $broken ? ($kind === 'product' ? 25000 : 40000) : 0;
        $coupons = [];
        $autoCoupon = null;
        match ($kind) {
            'product' => $coupons['item'] = [$o1->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'fixed', 2000, ['min_order_amount' => $min])->id]],
            'order' => $coupons['order'] = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 4000, ['min_order_amount' => $min])->id,
            'shipping' => $coupons['shipping'] = $this->scenarioCoupon($member, CouponTargetType::SHIPPING_FEE, 'fixed', 3000, ['min_order_amount' => $min])->id,
            'auto' => $autoCoupon = $this->scenarioCoupon(null, CouponTargetType::ORDER_AMOUNT, 'fixed', 4000, ['min_order_amount' => $min, 'issue_method' => CouponIssueMethod::AUTO_APPLY]),
        };
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member->id, $coupons));
        $issueId = match ($kind) {
            'product' => $coupons['item'][$o1->id][0],
            'order' => $coupons['order'],
            'shipping' => $coupons['shipping'],
            'auto' => (int) CouponIssue::query()->where('coupon_id', $autoCoupon->id)->where('order_id', $order->id)->value('id'),
        };
        $this->assertGreaterThan(0, $issueId, "[{$case}] 쿠폰 발급 행");
        $this->assertCouponIssueStates([$issueId => 'used'], "{$case}|placed");
        $discount = fn ($s) => match ($kind) {
            'product' => $s->productCouponDiscount,
            'shipping' => $s->shippingDiscount,
            default => $s->orderCouponDiscount,
        };
        $placedDiscount = match ($kind) {
            'product' => (float) $order->total_product_coupon_discount_amount,
            'shipping' => (float) $order->shipping_discount_amount,
            default => (float) $order->total_order_coupon_discount_amount,
        };
        $this->assertGreaterThan(0, $placedDiscount, "[{$case}] 쿠폰 할인 적용");

        $rows = $order->options->keyBy('product_option_id');
        $items = $scope === 'full'
            ? [['order_option_id' => $rows[$o1->id]->id, 'cancel_quantity' => 2], ['order_option_id' => $rows[$o2->id]->id, 'cancel_quantity' => 1]]
            // 깨짐: 첫 줄 1개(남은 금액이 최소금액 아래) · 유지: 둘째 줄(상품쿠폰 줄은 그대로)
            : ($broken ? [['order_option_id' => $rows[$o1->id]->id, 'cancel_quantity' => 1]] : [['order_option_id' => $rows[$o2->id]->id, 'cancel_quantity' => 1]]);
        $paid = (float) $order->total_paid_amount + (float) $order->total_points_used_amount;
        $preview = $this->cancelScenarioLines($order, $items);

        $this->assertRefundInvariant($preview, $paid, 0, $preview->refundAmount + $preview->refundPointsAmount, $paid, $case);
        if ($scope === 'partial') {
            $this->assertCalcInvariants($preview->recalculated, $case);
            $this->assertSame($broken ? 0 : (int) $placedDiscount, $broken ? $discount($preview->recalculated->summary) : (int) $discount($preview->recalculated->summary), "[{$case}] 재계산 쿠폰 할인");
        }

        $returned = $scope === 'full' || $broken;
        $expected = ! $returned ? 'used' : ($kind === 'auto' ? 'cancelled' : 'available');
        $this->assertCouponIssueStates([$issueId => $expected], $case);
        $this->assertNotNull(Coupon::find(CouponIssue::find($issueId)->coupon_id), "[{$case}] 쿠폰 원본 유지");
    }
}
