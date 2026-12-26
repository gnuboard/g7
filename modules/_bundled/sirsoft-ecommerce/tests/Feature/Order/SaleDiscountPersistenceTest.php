<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Order;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\PaymentAmountMismatchException;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 판매가 할인 주문 저장 — 주문 생성 저장 칸·mc·스냅샷 형식·`user_grade_snapshot`·`calculation_version=2`·
 * 원장 행, `validatePaymentAmount()` 통과/불일치.
 *
 * 실제 주문 생성 경로(임시 주문 → createFromTempOrder → completePayment)로 만든다.
 */
class SaleDiscountPersistenceTest extends ModuleTestCase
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
     * 타임세일(월 한도 등급 규칙 동반) 주문을 결제 완료까지 만든다.
     *
     * @param  bool  $pay  결제 완료 처리
     * @return array{0: \Modules\Sirsoft\Ecommerce\Models\Order, 1: \App\Models\User, 2: array} [주문, 회원, 만든 규칙]
     */
    private function saleOrder(bool $pay = true): array
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 100000);
        [$p1, $o1] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        $member = $this->scenarioMember();
        $made = $this->applySaleKind('timesale_grade', [$p1]);
        $made += $this->applySaleKind('month_cap', [$p2], $member->id);
        // 등급 규칙은 면세 상품에만
        $made['rule']->update(['conditions' => ['max_discount_per_member_month' => 9000, 'targets' => ['product_ids' => [$p2->id]]]]);

        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member->id), 'dbank', $pay);

        return [$order, $member, $made];
    }

    /**
     * 주문상품마다 판매가 할인 칸(종류별·합계)·mc 칸·줄 스냅샷(sale_discounts)이, 주문에 합계 칸·규칙 원본·중복 정책·
     * 등급 스냅샷·계산 판 2 가 저장되고, 원장 행(월 한도)이 남는지 확인한다.
     *
     * @scenario case=order_persists_sale_discount_columns_snapshots_and_ledger
     *
     * @effects order_persists_sale_discount_columns_snapshots_and_ledger
     *
     * @return void 반환값 없음
     */
    public function test_order_persists_sale_discount_columns_snapshots_and_ledger(): void
    {
        [$order, , $made] = $this->saleOrder();
        $options = $order->options->keyBy(fn ($o) => (float) $o->unit_price);
        $ts = $options[23000.0];
        $gr = $options[17500.0];

        // 세일가 18,400 → (23,000 − 18,400) × 2 = 9,200, 세일가 뒤 5% = 1,840
        $this->assertEquals(11040, (float) $ts->timesale_discount_amount);
        $this->assertEquals(11040, (float) $ts->sale_discount_amount);
        // 30% = 5,250, 월 한도 9,000 − 사용 4,000 = 5,000
        $this->assertEquals(5000, (float) $gr->grade_discount_amount);
        $this->assertEquals(16040, (float) $order->total_sale_discount_amount);
        $this->assertEquals(11040, (float) $order->total_timesale_discount_amount);
        $this->assertEquals(5000, (float) $order->total_grade_discount_amount);

        // 4-H-2: 줄 스냅샷 형식
        $entry = $ts->promotions_applied_snapshot['sale_discounts'][0];
        $this->assertSame('timesale', $entry['kind']);
        $this->assertSame((int) $made['timesale']->id, (int) $entry['rule_id']);
        $this->assertSame('sale_price', $entry['basis']);
        $this->assertEquals(5, $entry['grade_extra_rate']);
        $this->assertEquals(11040, $entry['amount']);
        $this->assertArrayHasKey('ends_at', $entry);

        // 주문 스냅샷: 규칙 원본·중복 정책·등급·계산 판
        $promo = $order->promotions_applied_snapshot;
        $kinds = array_map(fn ($r) => $r['kind'].':'.$r['rule_id'], $promo['sale_discount_rules']);
        $this->assertContains('timesale:'.$made['timesale']->id, $kinds);
        $this->assertContains('grade:'.$made['rule']->id, $kinds);
        $gradeRule = collect($promo['sale_discount_rules'])->firstWhere('kind', 'grade');
        $this->assertSame(5000, (int) $gradeRule['member_month_cap'], '주문 당시 월 한도 잔여 동결');
        $this->assertSame('stack', $promo['stack_policy']);
        $this->assertSame($this->goldGrade->id, (int) $order->user_grade_snapshot['id']);
        $this->assertSame($this->goldGrade->id, (int) $order->user_grade_id);
        $this->assertSame(2, (int) $order->order_meta['calculation_version']);

        // mc 칸 = 주문 통화 스냅샷으로 다시 변환한 값 (USD 0.75/1,000원)
        $this->assertEquals(8.28, (float) $ts->mc_timesale_discount_amount['USD']);
        $this->assertStoredOrderInvariants($order, 'persist');

        // 원장: 월 한도 행 = 등급 할인액
        $ledger = DiscountUsage::query()->where('order_id', $order->id)->where('kind', 'member_month_cap')->get();
        $this->assertCount(1, $ledger);
        $this->assertEquals(5000, (float) $ledger[0]->amount);
        $this->assertSame((int) $gr->id, (int) $ledger[0]->order_option_id);
        $this->assertLedgerMatchesRemaining($order, 'persist');
        $this->assertSame(OrderStatusEnum::PAYMENT_COMPLETE, $order->order_status);
    }

    /**
     * 판매가 할인이 든 주문의 결제 금액 검증(validatePaymentAmount)이 판매가 할인 합계를 빼고 맞으면 통과하고, PG 금액이
     * 1원이라도 다르거나 저장된 판매가 할인 칸이 변조되면 불일치 예외를 던지는지 확인한다.
     *
     * @scenario case=validate_payment_amount_passes_and_rejects_mismatch
     *
     * @effects validate_payment_amount_passes_and_rejects_mismatch
     *
     * @return void 반환값 없음
     */
    public function test_validate_payment_amount_passes_and_rejects_mismatch(): void
    {
        [$order] = $this->saleOrder(false);
        $processing = app(OrderProcessingService::class);
        $validate = new \ReflectionMethod($processing, 'validatePaymentAmount');
        $due = (int) $order->total_due_amount;
        $this->assertSame(23000 * 2 + 17500 - 16040 + 3000, $due);

        // 통과
        $validate->invoke($processing, $order, $due);

        // PG 금액 불일치
        try {
            $validate->invoke($processing, $order, $due - 1);
            $this->fail('PG 금액 불일치가 통과했다');
        } catch (PaymentAmountMismatchException $e) {
            $this->assertSame('pg_amount_verification', $e->getContext()['stage'] ?? null);
        }

        // 판매가 할인 칸 변조 → 컴포넌트 재합산 불일치
        $order->total_sale_discount_amount = 0;
        try {
            $validate->invoke($processing, $order, $due);
            $this->fail('판매가 할인 칸 변조가 통과했다');
        } catch (PaymentAmountMismatchException $e) {
            $this->assertSame('component_verification', $e->getContext()['stage'] ?? null);
        }
    }
}
