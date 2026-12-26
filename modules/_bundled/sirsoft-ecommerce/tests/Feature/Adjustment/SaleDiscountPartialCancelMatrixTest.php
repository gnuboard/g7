<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Adjustment;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 판매가 할인 주문 부분취소 매트릭스 — 「B 8 × G(부분 4종) × H 9 = 288」, INV-6·7·8·9·10.
 *
 * 같은 조건의 주문 둘을 만든다. 주문 A 는 사후 변경 없이, 주문 B 는 사후 변경(H)을 가한 뒤 같은 부분취소를 실행해
 * 회차마다 환불액·과세 칸이 같은지(INV-10) 본다. 회차마다 환불 산식(INV-6)·쿠폰 상태(INV-7)·적립 예정(INV-8)·
 * 원장(INV-9)·저장 칸(INV-3·5)을 함께 단언한다. 케이스 이름 = `v2|B|G|H`.
 *
 * 줄 3개(과세 23,000 × 3 · 면세 17,500 × 2 · 영세 9,900 × 1), 주문쿠폰 정액 3,000, 적립금 2,000, 조건부 무료(3,000 / 200,000).
 */
class SaleDiscountPartialCancelMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** B 8종 — 원장(한정 수량·월 한도)이 주문 사이에 공유되지 않는 것 */
    public const B = ['timesale_price', 'timesale_grade', 'exhibition_grade', 'exhibition_section', 'grade_rate', 'grade_fixed', 'stack', 'order_cap'];

    /** G 부분 4종 */
    public const G = ['partial_qty', 'whole_line', 'two_steps', 'leave_one_unit'];

    /** H 9종 */
    public const H = ['none', 'grade_changed', 'rule_edited', 'sale_ended', 'exhibition_hidden', 'coupon_deleted', 'rate_changed', 'shipping_policy_edited', 'stack_policy_changed'];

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
     * B × G × H 케이스.
     *
     * @return array<string, array{0: string, 1: string, 2: string}> 이름 → [B, G, H]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (self::B as $b) {
            foreach (self::G as $g) {
                foreach (self::H as $h) {
                    $cases["v2|{$b}|{$g}|{$h}"] = [$b, $g, $h];
                }
            }
        }

        return $cases;
    }

    /**
     * 같은 조건의 주문 하나를 만든다.
     *
     * @param  array<int, \Modules\Sirsoft\Ecommerce\Models\ProductOption>  $options  옵션
     * @param  User  $member  회원
     * @return array{0: Order, 1: int} [주문, 주문쿠폰 발급 ID]
     */
    private function order(array $options, User $member): array
    {
        $issue = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 3000);
        $this->scenarioPoints($member->id, 2000);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$options[0], 3], [$options[1], 2], [$options[2], 1]], $member->id, ['order' => $issue->id], 2000));

        return [$order, (int) $issue->id];
    }

    /**
     * 부분취소 회차를 만든다(주문상품 행은 상품 옵션 순서로 고른다).
     *
     * @param  Order  $order  주문
     * @param  string  $g  부분취소 모양
     * @param  array<int, int>  $optionIds  상품 옵션 ID(줄 순서)
     * @return array<int, array<int, array{order_option_id: int, cancel_quantity: int}>> 회차 → 취소 줄
     */
    private function steps(Order $order, string $g, array $optionIds): array
    {
        $row = fn (int $i) => $order->fresh('options')->options->first(fn ($o) => (int) $o->product_option_id === $optionIds[$i] && $o->option_status !== OrderStatusEnum::CANCELLED);

        return match ($g) {
            'partial_qty' => [[['order_option_id' => $row(0)->id, 'cancel_quantity' => 1]]],
            'whole_line' => [[['order_option_id' => $row(1)->id, 'cancel_quantity' => 2]]],
            'two_steps' => [[['order_option_id' => $row(0)->id, 'cancel_quantity' => 2]], [['order_option_id' => $row(2)->id, 'cancel_quantity' => 1]]],
            'leave_one_unit' => [[['order_option_id' => $row(0)->id, 'cancel_quantity' => 2], ['order_option_id' => $row(1)->id, 'cancel_quantity' => 2], ['order_option_id' => $row(2)->id, 'cancel_quantity' => 1]]],
        };
    }

    /**
     * 부분취소를 회차대로 실행하며 회차별 결과를 모으고 INV-6·7·8·9·3·5 를 건다.
     *
     * @param  Order  $order  주문
     * @param  string  $g  부분취소 모양
     * @param  array<int, int>  $optionIds  상품 옵션 ID
     * @param  int  $couponIssueId  주문쿠폰 발급 ID
     * @param  string  $case  케이스 이름
     * @return array<int, array<string, mixed>> 회차 → {refund, points, taxable, tax_free, zero, earn}
     */
    private function runSteps(Order $order, string $g, array $optionIds, int $couponIssueId, string $case): array
    {
        $paid = (float) $order->total_paid_amount + (float) $order->total_points_used_amount;
        $baseline = $paid;
        $cumulative = 0.0;
        $out = [];
        $stepCount = count($this->steps($order, $g, $optionIds));
        for ($n = 0; $n < $stepCount; $n++) {
            $items = $this->steps($order, $g, $optionIds)[$n];
            $preview = $this->cancelScenarioLines($order, $items);
            $refund = round($preview->refundAmount + $preview->refundPointsAmount, 2);
            $cumulative += $refund;
            $label = "{$case}#{$n}";

            $this->assertRefundInvariant($preview, $baseline, 0, $cumulative, $paid, $label);
            $this->assertCalcInvariants($preview->recalculated, $label);
            $order = $order->fresh(['options', 'shippings', 'payment']);
            $this->assertEarnMatchesRecalc($order, $preview->recalculated, $label);
            $this->assertLedgerMatchesRemaining($order, $label);
            $this->assertStoredOrderInvariants($order, $label);
            // INV-7: 쿠폰이 재계산에서 빠졌으면 반환(available), 남았으면 사용 그대로
            $this->assertCouponIssueStates([$couponIssueId => in_array($couponIssueId, $preview->restoredCouponIssueIds, true) ? 'available' : 'used'], $label);

            $baseline = (float) $preview->recalculated->summary->finalAmount + (float) $preview->recalculated->summary->pointsUsed;
            $s = $preview->recalculated->summary;
            $out[$n] = ['refund' => $refund, 'taxable' => $s->taxableAmount, 'tax_free' => $s->taxFreeAmount, 'zero' => $s->zeroRatedAmount, 'vat' => $s->vatAmount,
                'sale' => $s->saleDiscount, 'earn' => $s->pointsEarning, 'restored' => $preview->restoredCouponIssueIds !== []];
        }

        return $out;
    }

    /**
     * 사후 변경을 가한다.
     *
     * @param  string  $h  사후 변경
     * @param  User  $member  회원
     * @param  ShippingPolicy  $policy  배송정책
     * @return void 반환값 없음
     */
    private function applyPostChange(string $h, User $member, ShippingPolicy $policy): void
    {
        match ($h) {
            'none' => null,
            'grade_changed' => [UserGrade::where('user_id', $member->id)->update(['grade_id' => $this->basicGrade->id]), app()->forgetInstance(MemberGradeService::class)],
            'rule_edited' => [GradeDiscountRule::query()->update(['discount_value' => 50, 'discount_type' => 'rate']), ExhibitionDiscount::query()->update(['rates' => [['grade_id' => null, 'rate' => 60]]])],
            'sale_ended' => TimeSale::query()->update(['starts_at' => now()->subDays(3), 'ends_at' => now()->subMinute()]),
            'exhibition_hidden' => \Modules\Sirsoft\Ecommerce\Models\Exhibition::query()->update(['is_visible' => false]),
            'coupon_deleted' => Coupon::query()->get()->each->delete(),
            'rate_changed' => $this->setScenarioCurrencies(1.5, 200.0),
            'shipping_policy_edited' => $policy->countrySettings()->update(['base_fee' => 7000, 'free_threshold' => 10000]),
            'stack_policy_changed' => app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one'),
        };
    }

    #[DataProvider('cases')]
    /**
     * 판매가 할인 8종 × 부분취소 4종 × 사후 변경 9종마다 회차별 환불액이 「직전 − 재계산 − 추가비용」이고 쿠폰·적립·원장·저장
     * 칸 불변식을 지키며, 사후 변경을 가한 주문의 환불액·과세 칸이 변경 없는 주문과 같은지 확인한다.
     *
     * @scenario case=partial_cancel_matrix_keeps_invariants
     *
     * @effects partial_cancel_matrix_keeps_invariants
     *
     * @param  string  $b  판매가 할인 차원
     * @param  string  $g  부분취소 모양
     * @param  string  $h  사후 변경
     * @return void 반환값 없음
     */
    public function test_partial_cancel_matrix_keeps_invariants(string $b, string $g, string $h): void
    {
        $case = "v2|{$b}|{$g}|{$h}";
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 200000);
        $products = $options = [];
        foreach ([[23000, 'taxable'], [17500, 'tax_free'], [9900, 'zero_rated']] as $i => [$price, $tax]) {
            [$products[$i], $options[$i]] = $this->scenarioProduct($price, $tax, 0, $policy);
        }
        $member = $this->scenarioMember();
        $this->applySaleKind($b, $products, $member->id);
        $optionIds = array_map(fn ($o) => (int) $o->id, $options);

        [$orderA, $couponA] = $this->order($options, $member);
        [$orderB, $couponB] = $this->order($options, $member);
        $this->assertGreaterThan(0, (float) $orderA->total_sale_discount_amount, "[{$case}] 판매가 할인 미적용");
        $this->assertEquals((float) $orderA->total_paid_amount, (float) $orderB->total_paid_amount, "[{$case}] 같은 조건 주문 둘");

        $plain = $this->runSteps($orderA, $g, $optionIds, $couponA, "{$case}|A");
        $this->applyPostChange($h, $member, $policy);
        $changed = $this->runSteps($orderB, $g, $optionIds, $couponB, "{$case}|B");

        $this->assertSame($plain, $changed, "[{$case}] INV-10 사후 변경 뒤 환불액·과세 칸이 변경 없음 판과 다름");
    }
}
