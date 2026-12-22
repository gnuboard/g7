<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Adjustment;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\DTO\ExchangeAdjustment;
use Modules\Sirsoft\Ecommerce\Enums\CancelTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\DiscountUsageService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\OrderAdjustmentService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 판매가 할인 주문의 부분취소 — 스냅샷 복원: 주문 뒤 등급 변경·규칙 수정·세일 종료·기획전 비공개 → 환불액
 * 불변(수용 기준). 최소 수량 깨짐 → 할인 회수. 주문 1건 한도 재절단. 원장 해제. 교환 차액(다른 옵션 — 원래 줄의 할인 규칙 유지, 4-H-6).
 */
class SaleDiscountPartialCancelTest extends ModuleTestCase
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
     * 판매가 할인 3종이 걸린 결제 완료 주문(줄 2개).
     *
     * @return array{0: Order, 1: User, 2: array} [주문, 회원, 만든 규칙]
     */
    private function saleOrder(): array
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 100000);
        [$p1, $o1] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        $member = $this->scenarioMember();
        $made = $this->applySaleKind('timesale_rate', [$p1]);
        $made += $this->applySaleKind('exhibition_grade', [$p2]);
        $made += $this->applySaleKind('grade_rate', [$p1, $p2]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 3], [$o2, 2]], $member->id));

        return [$order, $member, $made];
    }

    /**
     * 첫 줄 1개 부분취소 미리보기의 환불액·과세 칸.
     *
     * @param  Order  $order  주문
     * @return array{refund: float, points: float, taxable: int, tax_free: int} 환불·과세
     */
    private function previewFirstLine(Order $order): array
    {
        $order = $order->fresh(['options', 'shippings', 'payment']);
        $first = $order->options->sortBy('id')->first();
        $adj = app(OrderCancellationService::class)->previewRefund($order, [['order_option_id' => $first->id, 'cancel_quantity' => 1]]);

        return [
            'refund' => round($adj->refundAmount, 2),
            'points' => round($adj->refundPointsAmount, 2),
            'taxable' => $adj->recalculated->summary->taxableAmount,
            'tax_free' => $adj->recalculated->summary->taxFreeAmount,
        ];
    }

    /**
     * 사후 변경 종류.
     *
     * @return array<string, array{0: string}> 이름 → [변경]
     */
    public static function postChanges(): array
    {
        return ['grade_changed' => ['grade_changed'], 'rule_edited' => ['rule_edited'], 'sale_ended' => ['sale_ended'], 'exhibition_hidden' => ['exhibition_hidden'], 'rule_deleted' => ['rule_deleted'], 'stack_policy_changed' => ['stack_policy_changed']];
    }

    #[DataProvider('postChanges')]
    /**
     * 주문 뒤 등급 변경·규칙 수정·세일 종료·기획전 비공개·규칙 삭제·중복 정책 변경이 있어도 부분취소 환불액과 재계산 과세 칸이
     * 변경 없음 판과 같은지(INV-10, 수용 기준) 확인한다.
     *
     * @scenario case=partial_cancel_refund_unchanged_after_post_change
     *
     * @effects partial_cancel_refund_unchanged_after_post_change
     *
     * @param  string  $change  사후 변경
     * @return void 반환값 없음
     */
    public function test_refund_unchanged_after_post_change(string $change): void
    {
        [$order, $member, $made] = $this->saleOrder();
        $before = $this->previewFirstLine($order);
        $this->assertGreaterThan(0, $before['refund']);

        match ($change) {
            'grade_changed' => [UserGrade::where('user_id', $member->id)->update(['grade_id' => $this->basicGrade->id]), app()->forgetInstance(MemberGradeService::class)],
            'rule_edited' => $made['rule']->update(['discount_value' => 50]),
            'sale_ended' => $made['timesale']->update(['ends_at' => now()->subMinute(), 'starts_at' => now()->subDays(2)]),
            'exhibition_hidden' => $made['exhibition']->update(['is_visible' => false]),
            'rule_deleted' => [GradeDiscountRule::query()->delete(), ExhibitionDiscount::query()->delete()],
            'stack_policy_changed' => app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one'),
        };

        $this->assertSame($before, $this->previewFirstLine($order), "INV-10 {$change}");
    }

    /**
     * 최소 수량 조건(3개 이상)으로 받은 할인은 부분취소로 2개가 남으면 회수되어, 환불액이 「취소분 결제액 − 회수 할인」이 되는지 확인한다.
     *
     * @scenario case=partial_cancel_recovers_discount_when_min_quantity_breaks
     *
     * @effects partial_cancel_recovers_discount_when_min_quantity_breaks
     *
     * @return void 반환값 없음
     */
    public function test_min_quantity_break_recovers_discount(): void
    {
        [$p, $o] = $this->scenarioProduct(10000);
        $member = $this->scenarioMember();
        $this->applySaleKind('grade_rate', [$p])['rule']->update(['conditions' => ['min_quantity' => 3]]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o, 3]], $member->id));
        $this->assertEquals(3000, (float) $order->total_sale_discount_amount);

        $adj = app(OrderCancellationService::class)->previewRefund($order, [['order_option_id' => $order->options[0]->id, 'cancel_quantity' => 1]]);

        // 결제 27,000 → 남은 2개 20,000(할인 회수) → 환불 7,000
        $this->assertSame(0, $adj->recalculated->summary->saleDiscount);
        $this->assertEquals(7000, $adj->refundAmount + $adj->refundPointsAmount);
        $this->assertRefundInvariant($adj, 27000, 0, $adj->refundAmount + $adj->refundPointsAmount, 27000, 'min_qty');
    }

    /**
     * 주문 1건 한도로 잘린 할인은 줄 하나를 취소하면 남은 줄로 다시 잘려(한도 안이면 원래 율대로) 환불액에 반영되는지 확인한다.
     *
     * @scenario case=partial_cancel_recuts_order_cap
     *
     * @effects partial_cancel_recuts_order_cap
     *
     * @return void 반환값 없음
     */
    public function test_order_cap_is_recut_on_partial_cancel(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        [$p2, $o2] = $this->scenarioProduct(10000);
        $member = $this->scenarioMember();
        $this->applySaleKind('order_cap', [$p1, $p2]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 1], [$o2, 1]], $member->id));
        // 30% × 2 = 6,000 → 한도 4,000 (2,000 · 2,000)
        $this->assertEquals(4000, (float) $order->total_sale_discount_amount);
        $first = $order->options->firstWhere('product_option_id', $o1->id);

        $adj = app(OrderCancellationService::class)->previewRefund($order, [['order_option_id' => $first->id, 'cancel_quantity' => 1]]);

        // 남은 줄 30% = 3,000 (한도 4,000 안) → 결제 16,000 − 남은 7,000 = 환불 9,000
        $this->assertSame(3000, $adj->recalculated->summary->saleDiscount);
        $this->assertEquals(9000, $adj->refundAmount + $adj->refundPointsAmount);
    }

    /**
     * 월 한도 원장 행이 있는 줄을 부분취소로 닫으면 그 행이 active 가 아니게 되고, 남은 줄의 행은 남는지(INV-9) 확인한다.
     *
     * @scenario case=partial_cancel_releases_ledger_rows
     *
     * @effects partial_cancel_releases_ledger_rows
     *
     * @return void 반환값 없음
     */
    public function test_ledger_rows_are_released_on_partial_cancel(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        [$p2, $o2] = $this->scenarioProduct(12000);
        $member = $this->scenarioMember();
        $this->applySaleKind('month_cap', [$p1, $p2]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 1], [$o2, 1]], $member->id));
        $this->assertSame(2, DiscountUsage::where('order_id', $order->id)->where('status', 'active')->count());
        $first = $order->options->firstWhere('product_option_id', $o1->id);

        app(OrderCancellationService::class)->cancelOrderOptions(order: $order, cancelItems: [['order_option_id' => $first->id, 'cancel_quantity' => 1]], cancelPg: false);

        $order = $order->fresh(['options']);
        $this->assertSame(OrderStatusEnum::CANCELLED, $order->options->firstWhere('product_option_id', $o1->id)->option_status);
        $this->assertSame(0, DiscountUsage::where('order_option_id', $first->id)->where('status', 'active')->count(), '닫힌 줄의 원장은 풀린다');
        $this->assertLedgerMatchesRemaining($order, 'ledger_release');
    }

    /**
     * 다른 옵션으로 교환하면 교환 후 주문금액 재계산(패스 B)이 원래 줄의 판매가 할인 규칙(율)을 새 옵션 가격에 그대로
     * 적용하고, 지금 규칙이 바뀌었어도 주문 당시 규칙을 쓰는지(4-H-6) 확인한다.
     *
     * @scenario case=exchange_to_other_option_keeps_original_line_rule
     *
     * @effects exchange_to_other_option_keeps_original_line_rule
     *
     * @return void 반환값 없음
     */
    public function test_exchange_to_other_option_keeps_original_rule(): void
    {
        [$p, $o] = $this->scenarioProduct(20000);
        $pricier = $this->scenarioExtraOption($p, 5000);
        $member = $this->scenarioMember();
        $rule = $this->applySaleKind('grade_rate', [$p])['rule'];
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o, 1]], $member->id));
        $this->assertEquals(2000, (float) $order->total_sale_discount_amount);
        $rule->update(['discount_value' => 40]);
        $line = $order->options[0];

        $adj = app(OrderAdjustmentService::class)->calculate($order->fresh(['options', 'shippings', 'payment']), new ExchangeAdjustment(
            exchangeItems: [['order_option_id' => $line->id, 'cancel_quantity' => 1]],
            substitutions: [$line->id => [
                'quantity' => 1, 'product_option_id' => $pricier->id, 'unit_price' => 25000,
                'option_snapshot' => $pricier->toSnapshotArray(), 'additional_options_snapshot' => [],
            ]],
        ));

        // 교환 후: 25,000 의 주문 당시 율 10% = 2,500 (지금 율 40% 아님)
        // 패스 B(표시 열)는 교환 후 주문 = 25,000 − 주문 당시 율 10%(2,500) — 지금 율 40% 가 아니다
        $after = $adj->recalculatedSnapshot;
        $this->assertEquals(25000, $after['subtotal_amount'], '교환 후 소계 = 새 옵션가');
        $this->assertEquals(2500, $after['total_discount_amount'], '교환 후 판매가 할인 = 새 옵션가 × 주문 당시 율');
        $this->assertEquals(22500, $after['total_amount']);
    }

    /**
     * 주문상품 행이 일부 수량으로 갈리면 그 줄의 원장(월 한도)도 수량만큼 새 행으로 따라가고, 갈라진 행을 풀면
     * 그 몫만 풀린다 — 원장이 원 행 ID 에만 남아 분할 행의 반품·취소가 원장을 못 풀던 결함(계획 516 「그 주문상품의 원장 행」).
     * 다시 병합되면 원장도 남는 행으로 옮겨진다.
     *
     * @scenario case=partial_cancel_releases_ledger_rows
     *
     * @effects ledger_follows_option_split_and_merge
     *
     * @return void 반환값 없음
     */
    public function test_ledger_follows_option_split_and_merge(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        $member = $this->scenarioMember();
        $this->applySaleKind('month_cap', [$p1]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 3]], $member->id));
        $line = $order->fresh(['options'])->options->first();
        $before = DiscountUsage::where('order_option_id', $line->id)->where('status', 'active')->firstOrFail();
        $this->assertSame(3, (int) $before->quantity);

        $result = app(OrderOptionService::class)->changeStatusWithQuantity($line, OrderStatusEnum::PREPARING, 1, [], true, false);
        $split = $result['split'];
        $this->assertNotNull($split);
        $moved = DiscountUsage::where('order_option_id', $split->id)->where('status', 'active')->get();
        $this->assertCount(1, $moved, '갈라진 행에 원장 몫이 따라간다');
        $this->assertSame(1, (int) $moved->first()->quantity);
        $this->assertEqualsWithDelta((float) $before->amount, (float) $moved->first()->amount + (float) $before->fresh()->amount, 0.01, '원장 금액 합은 그대로');
        $this->assertLedgerMatchesRemaining($order->fresh(), 'ledger_split');

        // 갈라진 행만 풀면 그 몫만 풀린다
        app(DiscountUsageService::class)->release((int) $order->id, [(int) $split->id => 1]);
        $this->assertSame(0, DiscountUsage::where('order_option_id', $split->id)->where('status', 'active')->count());
        $this->assertSame(2, (int) $before->fresh()->quantity, '남은 행의 원장은 그대로');

        // 병합: 다른 한 개를 같은 상태로 갈라 냈다가 나머지를 모두 그 상태로 — 지워지는 행의 원장이 남는 행으로
        $line = $line->fresh();
        $first = app(OrderOptionService::class)->changeStatusWithQuantity($line, OrderStatusEnum::SHIPPING_READY, 1, [], true, false)['split'];
        $merged = app(OrderOptionService::class)->changeStatusWithQuantity($line->fresh(), OrderStatusEnum::SHIPPING_READY, 1);
        $survivor = $merged['merged_into'] ?? $merged['original'];
        $this->assertSame(0, DiscountUsage::whereNotIn('order_option_id', $order->fresh(['options'])->options->pluck('id'))->where('order_id', $order->id)->where('status', 'active')->count(), '지워진 행 ID 에 남은 활성 원장이 없다');
        $this->assertSame(2, (int) DiscountUsage::where('order_option_id', $survivor->id)->where('status', 'active')->sum('quantity'));
    }

    /**
     * 주문 단위 원장 행(쿠폰 월 한도 — 주문상품 없이 걸린 행)은 주문상품이 모두 취소·반품으로 끝나면 풀리고,
     * 살아 있는 줄이 남아 있으면 그대로다(계획 516·4-D-2).
     *
     * @scenario case=partial_cancel_releases_ledger_rows
     *
     * @effects order_level_ledger_released_when_no_live_option
     *
     * @return void 반환값 없음
     */
    public function test_order_level_coupon_ledger_is_released_when_no_live_option_remains(): void
    {
        [, $o1] = $this->scenarioProduct(10000);
        [, $o2] = $this->scenarioProduct(12000);
        $member = $this->scenarioMember();
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 1], [$o2, 1]], $member->id));
        DiscountUsage::create([
            'kind' => 'member_month_cap', 'rule_type' => 'coupon', 'rule_id' => 1, 'user_id' => $member->id,
            'order_id' => $order->id, 'order_option_id' => null, 'quantity' => 1, 'amount' => 1000, 'period_key' => now()->format('Y-m'), 'status' => 'active',
        ]);
        [$a, $b] = $order->fresh(['options'])->options->sortBy('id')->values()->all();

        $a->forceFill(['option_status' => OrderStatusEnum::RETURNED])->save();
        app(DiscountUsageService::class)->release((int) $order->id, [(int) $a->id => 1]);
        $this->assertSame(1, DiscountUsage::where('order_id', $order->id)->whereNull('order_option_id')->where('status', 'active')->count(), '살아 있는 줄이 남으면 주문 단위 행은 그대로');

        $b->forceFill(['option_status' => OrderStatusEnum::RETURNED])->save();
        app(DiscountUsageService::class)->release((int) $order->id, [(int) $b->id => 1]);
        $this->assertSame(0, DiscountUsage::where('order_id', $order->id)->whereNull('order_option_id')->where('status', 'active')->count(), '모두 반품되면 쿠폰 월 한도 원장도 풀린다');
    }

    /**
     * 한 줄의 일부 수량을 두 번에 걸쳐 취소하면 취소된 분할 행의 원장이 풀리고 살아 있는 행의 원장은 남은 수량과 같다 —
     * 원장은 분할을 따라 취소된 행으로 옮겨 가므로 신청서의 원 행 ID 로 풀면 살아 있는 행이 깎이고 취소 행 원장이 남던 결함(계획 516).
     *
     * @scenario case=partial_cancel_releases_ledger_rows
     *
     * @effects partial_quantity_cancel_releases_cancelled_split_row
     *
     * @return void 반환값 없음
     */
    public function test_partial_quantity_cancel_releases_the_cancelled_split_row_ledger(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        [, $o2] = $this->scenarioProduct(12000);
        $member = $this->scenarioMember();
        $this->applySaleKind('month_cap', [$p1]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 3], [$o2, 1]], $member->id));
        $line = $order->options->firstWhere('product_option_id', $o1->id);

        foreach ([2, 1] as $left) {
            app(OrderCancellationService::class)->cancelOrderOptions(order: $order->fresh(['options', 'payment', 'shippings']), cancelItems: [['order_option_id' => $line->id, 'cancel_quantity' => 1]], cancelPg: false);
            $options = $order->fresh(['options'])->options;
            $cancelledIds = $options->where('option_status', OrderStatusEnum::CANCELLED)->pluck('id');
            $this->assertSame(0, DiscountUsage::whereIn('order_option_id', $cancelledIds)->where('status', 'active')->count(), "취소된 행의 원장은 풀린다 (남은 {$left})");
            $this->assertSame($left, (int) DiscountUsage::where('order_option_id', $line->id)->where('status', 'active')->sum('quantity'), "살아 있는 행의 원장 = 남은 수량 {$left}");
        }
    }

    /**
     * 반품·교환에서 난 환불이 취소 기록을 지날 때 원장을 다시 풀지 않는다 — 반품은 반품 완료가 이미 풀었고, 교환은 풀지 않는다(계획 516).
     *
     * @scenario case=partial_cancel_releases_ledger_rows
     *
     * @effects claim_refund_record_does_not_release_ledger_again
     *
     * @return void 반환값 없음
     */
    public function test_refund_record_of_exchanged_or_returned_line_does_not_release_ledger(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        [$p2, $o2] = $this->scenarioProduct(12000);
        $member = $this->scenarioMember();
        $this->applySaleKind('month_cap', [$p1, $p2]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member->id));
        $exchanged = $order->options->firstWhere('product_option_id', $o1->id);
        $exchanged->forceFill(['option_status' => OrderStatusEnum::EXCHANGED])->save();

        foreach ([CancelTypeEnum::PARTIAL, CancelTypeEnum::FULL] as $type) {
            app(OrderCancellationService::class)->recordCancellation(
                order: $order->fresh(['options', 'payment', 'shippings']),
                cancelItems: [['order_option_id' => $exchanged->id, 'cancel_quantity' => 2]],
                cancelType: $type,
                transitionOptions: false,
                syncOrderStatus: false,
                accumulatePayment: false,
                recalculatePaidAmount: false,
                restoreCouponsAndStock: false,
            );
            $this->assertSame(2, DiscountUsage::where('order_id', $order->id)->where('status', 'active')->count(), "교환 줄 환불 기록({$type->value})이 원장을 풀지 않는다");
        }
    }

    /**
     * 같은 상태로 다시 모인(병합) 행에는 같은 원장이 한 행으로 합쳐지고, 그 행에서 1개를 풀면 1개만 풀린다 —
     * 같은 원장이 두 행으로 남아 해제가 행마다 같은 수량을 적용하던 과다 해제(계획 516).
     *
     * @scenario case=partial_cancel_releases_ledger_rows
     *
     * @effects merged_option_ledger_is_folded_into_one_row
     *
     * @return void 반환값 없음
     */
    public function test_merged_option_ledger_is_folded_and_released_by_quantity(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        $member = $this->scenarioMember();
        $this->applySaleKind('month_cap', [$p1]);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 3]], $member->id));
        $line = $order->fresh(['options'])->options->first();
        $service = app(OrderOptionService::class);

        $service->changeStatusWithQuantity($line, OrderStatusEnum::SHIPPING_READY, 1, [], true, false);
        $merged = $service->changeStatusWithQuantity($line->fresh(), OrderStatusEnum::SHIPPING_READY, 1);
        $survivor = ($merged['merged_into'] ?? $merged['original'])->fresh();

        $rows = DiscountUsage::where('order_option_id', $survivor->id)->where('status', 'active')->get();
        $this->assertCount(1, $rows, '병합된 행의 같은 원장은 한 행');
        $this->assertSame(2, (int) $rows->first()->quantity);
        $mergedAmount = (float) $rows->first()->amount;
        $activeTotal = (float) DiscountUsage::where('order_id', $order->id)->where('status', 'active')->sum('amount');
        $this->assertEqualsWithDelta(9000.0, $activeTotal, 0.01, '10,000 × 3 의 30% = 9,000 이 병합 뒤에도 그대로');
        $this->assertEqualsWithDelta(6000.0, $mergedAmount, 0.01, '병합 행 금액 = 3개 중 2개 몫');

        app(DiscountUsageService::class)->release((int) $order->id, [(int) $survivor->id => 1]);
        $this->assertSame(1, (int) DiscountUsage::where('order_option_id', $survivor->id)->where('status', 'active')->sum('quantity'), '1개를 풀면 1개만 풀린다');
        // 금액도 푼 수량 몫만큼만 준다 — 2개 중 1개를 풀면 병합 행은 절반, 주문 전체는 그 절반만큼 준다
        $this->assertEqualsWithDelta(3000.0, (float) DiscountUsage::where('order_option_id', $survivor->id)->where('status', 'active')->sum('amount'), 0.01, '남은 1개 몫');
        $this->assertEqualsWithDelta(6000.0, (float) DiscountUsage::where('order_id', $order->id)->where('status', 'active')->sum('amount'), 0.01, '주문 활성 원장은 푼 1개 몫만 준다');
    }

    /**
     * 계산 판 표식이 없는 옛 주문의 부분취소 환불액·과세 칸을 손계산 값으로 잠근다 — 환불은 주문 당시 쿠폰 율로, 과세는 1.5.0 이전 방식
     * (주문쿠폰·적립금을 빼지 않은 분류 금액)으로 다시 계산한다. 같은 주문에 새 판 표식이 있으면 과세 칸만 다르다.
     *
     * 과세 10,000 × 2 + 면세 15,000, 주문쿠폰 10%(3,500), 적립금 3,000 → 결제 28,500.
     * 과세 1개 취소: 남은 25,000 − 2,500 − 3,000 = 19,500 → 환불 9,000. 옛 판 과세 10,000 · 면세 15,000,
     * 새 판은 공제 5,500 을 2:3 으로 나눠 과세 7,800 · 면세 11,700.
     *
     * @scenario case=legacy_order_partial_cancel_refund
     *
     * @effects v1_order_partial_cancel_refund_locked
     *
     * @return void 반환값 없음
     */
    public function test_legacy_order_partial_cancel_refund_is_locked_by_hand_values(): void
    {
        [$taxable, $o1] = $this->scenarioProduct(10000);
        [$free, $o2] = $this->scenarioProduct(15000, 'tax_free');
        $member = $this->scenarioMember();
        $this->scenarioPoints($member->id, 3000);
        $coupon = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'rate', 10);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member->id, ['order' => $coupon->id], 3000));
        $this->assertEquals(28500, (float) $order->total_paid_amount);
        $items = [['order_option_id' => $order->options->firstWhere('product_option_id', $o1->id)->id, 'cancel_quantity' => 1]];
        $service = app(OrderCancellationService::class);

        $new = $service->previewRefund($order, $items);
        $this->assertEquals([7800, 11700], [$new->recalculated->summary->taxableAmount, $new->recalculated->summary->taxFreeAmount], '새 판 과세 칸');

        $meta = (array) $order->order_meta;
        $this->assertSame(2, (int) $meta['calculation_version']);
        unset($meta['calculation_version']);
        $order->forceFill(['order_meta' => $meta])->save();
        $legacy = $this->cancelScenarioLines($order, $items);

        $this->assertEquals(9000, $legacy->refundAmount, '옛 주문 환불액');
        $this->assertEquals(0, $legacy->refundPointsAmount);
        $this->assertEquals(19500, $legacy->recalculated->summary->finalAmount);
        $this->assertEquals([10000, 15000], [$legacy->recalculated->summary->taxableAmount, $legacy->recalculated->summary->taxFreeAmount], '옛 판 과세 칸');
        $this->assertEquals(9000, (float) $order->fresh()->total_cancelled_amount, '실행한 취소액');
    }
}
