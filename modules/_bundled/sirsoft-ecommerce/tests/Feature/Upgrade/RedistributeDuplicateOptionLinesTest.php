<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use App\Models\User;
use App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations\RedistributeDuplicateOptionLines;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 1.5.0 보정 스텝 — 같은 옵션 여러 줄 주문의 줄별 금액 부풀림을 줄 몫으로 다시 나눈다(결함 D11, U20).
 *
 * 대상: 같은 옵션 2+ 최초행·클레임/적립 없음·각 줄 소계가 그룹 줄 소계 합과 같음.
 * 제외: 분할·교환 행, 취소 수량, 취소·교환·반품·환불 기록(철회 포함), 적립 거래, 이미 바른(줄 소계가 다른) 주문.
 * 두 번 돌려도 결과가 같다(멱등).
 */
class RedistributeDuplicateOptionLinesTest extends ModuleTestCase
{
    /**
     * 보정 스텝(_bundled 원본)을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runStep(): void
    {
        require_once __DIR__.'/../../../upgrades/data/1.5.0/migrations/05_RedistributeDuplicateOptionLines.php';
        (new RedistributeDuplicateOptionLines)->run(new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade'));
    }

    /**
     * 주문 한 건을 만들고 그 ID 를 돌려줍니다.
     *
     * @return int 주문 ID
     */
    private function makeOrder(): int
    {
        return (int) OrderFactory::new()->create()->id;
    }

    /**
     * 그룹이 공유할 실제 상품옵션을 하나 만들어 [product_id, product_option_id] 를 돌려준다.
     *
     * @return array{0: int, 1: int} 상품 ID 와 상품옵션 ID 쌍
     */
    private function sharedOption(): array
    {
        $po = ProductOption::factory()->state(['stock_quantity' => 100])->create();

        return [(int) $po->product_id, (int) $po->id];
    }

    /**
     * 옵션 줄을 넣는다. $subtotal 을 그룹 합으로 주면 부풀림을 재현한다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array{0: int, 1: int}  $option  상품 ID 와 상품옵션 ID 쌍
     * @param  float  $subtotal  줄 소계(그룹 합을 주면 부풀림)
     * @param  array<string, mixed>  $over  덮어쓸 컬럼
     * @return int 주문상품 행 ID
     */
    private function makeOption(int $orderId, array $option, float $subtotal, array $over = []): int
    {
        $out = OrderOptionFactory::new()->create(array_merge([
            'order_id' => $orderId, 'product_id' => $option[0], 'product_option_id' => $option[1],
            'option_status' => 'payment_complete', 'parent_option_id' => null, 'source_type' => 'order',
            'quantity' => 1, 'unit_price' => 66000, 'additional_options_total' => 0,
            'subtotal_price' => $subtotal, 'subtotal_discount_amount' => 4000,
            'coupon_discount_amount' => 4000, 'product_coupon_discount_amount' => 4000, 'order_coupon_discount_amount' => 0,
            'subtotal_tax_amount' => 128000, 'subtotal_paid_amount' => 128000, 'subtotal_earned_points_amount' => 1280,
        ], $over));

        return (int) $out->id;
    }

    /**
     * 같은 옵션 2줄(각 소계=그룹합 132,000)인 주문은 줄 몫(66,000씩)으로 나뉘고 합이 보존된다.
     *
     * @scenario step=redistribute_duplicate_option_lines
     *
     * @effects redistribute_inflated_duplicate_option_lines
     *
     * @return void 반환값 없음
     */
    public function test_inflated_duplicate_option_lines_are_redistributed(): void
    {
        $order = $this->makeOrder();
        $opt = $this->sharedOption();
        $a = $this->makeOption($order, $opt, 132000);
        $b = $this->makeOption($order, $opt, 132000);

        $this->runStep();

        $rowA = DB::table('ecommerce_order_options')->find($a);
        $rowB = DB::table('ecommerce_order_options')->find($b);

        $this->assertEqualsWithDelta(66000, (float) $rowA->subtotal_price, 0.01);
        $this->assertEqualsWithDelta(66000, (float) $rowB->subtotal_price, 0.01);
        // 합 보존
        $this->assertEqualsWithDelta(132000, (float) $rowA->subtotal_price + (float) $rowB->subtotal_price, 0.01);
        $this->assertEqualsWithDelta(4000, (float) $rowA->subtotal_discount_amount + (float) $rowB->subtotal_discount_amount, 0.01);
        $this->assertEqualsWithDelta(128000, (float) $rowA->subtotal_tax_amount + (float) $rowB->subtotal_tax_amount, 0.01);
        $this->assertEqualsWithDelta(1280, (float) $rowA->subtotal_earned_points_amount + (float) $rowB->subtotal_earned_points_amount, 0.01);
    }

    /**
     * 적립 거래가 있는 주문은 보정 대상에서 빠진다.
     *
     * @scenario step=redistribute_duplicate_option_lines
     *
     * @effects redistribute_excludes_order_with_earn
     *
     * @return void 반환값 없음
     */
    public function test_order_with_earn_transaction_is_excluded(): void
    {
        $order = $this->makeOrder();
        $opt = $this->sharedOption();
        $a = $this->makeOption($order, $opt, 132000);
        $b = $this->makeOption($order, $opt, 132000);
        $userId = (int) User::factory()->create()->id;
        DB::table('ecommerce_mileage_transactions')->insert([
            'user_id' => $userId, 'currency' => 'KRW', 'type' => 'purchase_earn', 'amount' => 1280,
            'remaining_amount' => 1280, 'balance_after' => 1280, 'order_id' => $order, 'order_option_id' => $a,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->runStep();

        $this->assertEqualsWithDelta(132000, (float) DB::table('ecommerce_order_options')->find($a)->subtotal_price, 0.01);
        $this->assertEqualsWithDelta(132000, (float) DB::table('ecommerce_order_options')->find($b)->subtotal_price, 0.01);
    }

    /**
     * 이미 줄 몫으로 바른 주문(줄 소계가 그룹 합보다 작음)은 건드리지 않고, 다시 실행해도 그대로다(멱등).
     *
     * @scenario step=redistribute_duplicate_option_lines
     *
     * @effects redistribute_leaves_correct_order_and_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_correct_order_untouched_and_idempotent(): void
    {
        $order = $this->makeOrder();
        $opt = $this->sharedOption();
        $a = $this->makeOption($order, $opt, 66000); // 이미 줄 몫
        $b = $this->makeOption($order, $opt, 66000);

        $this->runStep();
        $this->runStep(); // 두 번째

        $this->assertEqualsWithDelta(66000, (float) DB::table('ecommerce_order_options')->find($a)->subtotal_price, 0.01);
        $this->assertEqualsWithDelta(66000, (float) DB::table('ecommerce_order_options')->find($b)->subtotal_price, 0.01);

        // 부풀림 주문은 한 번 보정 뒤 두 번째 실행에도 바뀌지 않는다
        $order2 = $this->makeOrder();
        $opt2 = $this->sharedOption();
        $c = $this->makeOption($order2, $opt2, 132000);
        $d = $this->makeOption($order2, $opt2, 132000);
        $this->runStep();
        $after1 = (float) DB::table('ecommerce_order_options')->find($c)->subtotal_price;
        $this->runStep();
        $after2 = (float) DB::table('ecommerce_order_options')->find($c)->subtotal_price;
        $this->assertEqualsWithDelta($after1, $after2, 0.01);
        $this->assertEqualsWithDelta(66000, $after1, 0.01);
        unset($d);
    }

    /**
     * 다통화 칸은 통화마다 그 통화의 자릿수로 나뉘고, 처음부터 줄 몫인 무게·부피와 주문 행은 그대로다. 원화 몫에는 소수가 없다.
     *
     * @scenario step=redistribute_duplicate_option_lines
     *
     * @effects redistribute_splits_each_currency, redistribute_keeps_weight_and_order_totals, redistribute_uses_base_currency_scale
     *
     * @return void 반환값 없음
     */
    public function test_multi_currency_amounts_are_split_per_currency_and_weight_is_kept(): void
    {
        $order = (int) OrderFactory::new()->create([
            'currency_snapshot' => ['base_currency' => 'KRW', 'order_currency' => 'KRW', 'exchange_rates' => [
                'KRW' => ['rate' => 1, 'decimal_places' => 0], 'USD' => ['rate' => 0.85, 'decimal_places' => 2], 'JPY' => ['rate' => 115, 'decimal_places' => 0],
            ]],
            'order_meta' => ['calculation_version' => 2],
        ])->id;
        $orderBefore = (array) DB::table('ecommerce_orders')->find($order);
        $opt = $this->sharedOption();
        $over = [
            'unit_price' => 1000, 'subtotal_discount_amount' => 1000, 'coupon_discount_amount' => 1000, 'product_coupon_discount_amount' => 1000,
            'subtotal_paid_amount' => 2000, 'subtotal_tax_amount' => 2000, 'subtotal_earned_points_amount' => 20,
            'unit_weight' => 800, 'subtotal_weight' => 800, 'unit_volume' => 2500, 'subtotal_volume' => 2500,
            'mc_subtotal_price' => ['KRW' => 3000, 'USD' => 2.55, 'JPY' => 345], 'mc_final_amount' => ['KRW' => 2000, 'USD' => 1.7, 'JPY' => 230],
            'mc_subtotal_earned_points_amount' => ['KRW' => 20, 'USD' => 0.02, 'JPY' => 2],
        ];
        $ids = [$this->makeOption($order, $opt, 3000, $over), $this->makeOption($order, $opt, 3000, $over), $this->makeOption($order, $opt, 3000, $over)];

        $this->runStep();

        $rows = DB::table('ecommerce_order_options')->whereIn('id', $ids)->orderBy('id')->get();
        $money = fn (string $column): array => $rows->map(fn ($row): float => (float) $row->{$column})->all();
        $byCurrency = fn (string $column): array => $rows->map(fn ($row) => json_decode((string) $row->{$column}, true))->all();

        $this->assertSame([1000.0, 1000.0, 1000.0], $money('subtotal_price'));
        $this->assertSame([333.0, 333.0, 334.0], $money('subtotal_discount_amount'));
        $this->assertSame([666.0, 666.0, 668.0], $money('subtotal_paid_amount'));
        $this->assertSame([6.0, 6.0, 8.0], $money('subtotal_earned_points_amount'));
        $this->assertEquals([['KRW' => 1000, 'USD' => 0.85, 'JPY' => 115], ['KRW' => 1000, 'USD' => 0.85, 'JPY' => 115], ['KRW' => 1000, 'USD' => 0.85, 'JPY' => 115]], $byCurrency('mc_subtotal_price'));
        $this->assertEquals([['KRW' => 666, 'USD' => 0.56, 'JPY' => 76], ['KRW' => 666, 'USD' => 0.56, 'JPY' => 76], ['KRW' => 668, 'USD' => 0.58, 'JPY' => 78]], $byCurrency('mc_final_amount'));
        $this->assertEquals([6, 6, 8], array_column($byCurrency('mc_subtotal_earned_points_amount'), 'KRW'));
        $this->assertSame([800.0, 800.0, 800.0], $money('subtotal_weight'));
        $this->assertSame([2500.0, 2500.0, 2500.0], $money('subtotal_volume'));
        $this->assertSame($orderBefore, (array) DB::table('ecommerce_orders')->find($order));
    }

    /**
     * 결제 전·배송 단계의 상태도 대상이고, 보정한 회원의 적립 예정액이 줄 몫 합으로 다시 계산된다.
     *
     * @scenario step=redistribute_duplicate_option_lines
     *
     * @effects redistribute_covers_open_statuses, redistribute_recalculates_pending_points
     *
     * @return void 반환값 없음
     */
    public function test_open_statuses_are_fixed_and_pending_points_recalculated(): void
    {
        $userId = (int) User::factory()->create()->id;
        $fixed = [];
        foreach (['pending_payment', 'shipping_hold', 'shipping_ready', 'shipping'] as $status) {
            $order = (int) OrderFactory::new()->create(['user_id' => $userId, 'currency' => 'KRW'])->id;
            $opt = $this->sharedOption();
            $fixed[] = $this->makeOption($order, $opt, 132000, ['option_status' => $status]);
            $this->makeOption($order, $opt, 132000, ['option_status' => $status]);
        }
        DB::table('ecommerce_mileage_balances')->insert(['user_id' => $userId, 'currency' => 'KRW', 'available' => 50, 'pending' => 10240, 'total_earned' => 50, 'total_used' => 0, 'expiring_soon' => 0]);

        $this->runStep();

        $this->assertSame([66000.0, 66000.0, 66000.0, 66000.0], DB::table('ecommerce_order_options')->whereIn('id', $fixed)->pluck('subtotal_price')->map(fn ($v): float => (float) $v)->all());
        $balance = DB::table('ecommerce_mileage_balances')->where('user_id', $userId)->first();
        $this->assertSame([5120.0, 50.0], [(float) $balance->pending, (float) $balance->available]);
    }

    /**
     * 제외 조건 하나만 걸린 주문은 부풀려진 그대로 둔다 — 조건마다 1건.
     *
     * @scenario step=redistribute_duplicate_option_lines
     *
     * @effects redistribute_excludes_orders_with_claim_or_split
     *
     * @param  string  $condition  제외 조건
     * @return void 반환값 없음
     */
    #[DataProvider('exclusionProvider')]
    public function test_order_matching_an_exclusion_is_left_untouched(string $condition): void
    {
        $order = $this->makeOrder();
        $opt = $this->sharedOption();
        $a = $this->makeOption($order, $opt, 132000, $condition === 'cancelled_quantity' ? ['cancelled_quantity' => 1] : []);
        $b = $this->makeOption($order, $opt, 132000);
        $other = $this->sharedOption();
        match ($condition) {
            'split_row' => $this->makeOption($order, $other, 66000, ['source_type' => 'split', 'parent_option_id' => $a]),
            'exchange_row' => $this->makeOption($order, $other, 66000, ['source_type' => 'exchange', 'source_option_id' => $a]),
            'cancel_record' => DB::table('ecommerce_order_cancels')->insert(['order_id' => $order, 'cancel_number' => 'T-C1', 'cancel_type' => 'partial', 'cancel_status' => 'withdrawn', 'cancel_reason_type' => 'etc', 'items_snapshot' => '[]']),
            'withdrawn_return' => DB::table('ecommerce_order_returns')->insert(['order_id' => $order, 'return_number' => 'T-R1', 'return_status' => 'withdrawn', 'reason_code' => 'changed_mind', 'fault_type' => 'customer', 'shipping_fee_mode' => 'policy', 'items_snapshot' => '[]']),
            'withdrawn_exchange' => DB::table('ecommerce_order_exchanges')->insert(['order_id' => $order, 'exchange_number' => 'T-E1', 'exchange_status' => 'withdrawn', 'reason_code' => 'changed_mind', 'fault_type' => 'customer', 'shipping_fee_mode' => 'policy', 'items_snapshot' => '[]']),
            'refund_record' => DB::table('ecommerce_order_refunds')->insert(['order_id' => $order, 'refund_number' => 'T-F1', 'refund_status' => 'rejected', 'refund_method' => 'pg']),
            default => null,
        };

        $this->runStep();

        $this->assertSame([132000.0, 132000.0], DB::table('ecommerce_order_options')->whereIn('id', [$a, $b])->orderBy('id')->pluck('subtotal_price')->map(fn ($v): float => (float) $v)->all());
    }

    /**
     * 제외 조건 목록입니다.
     *
     * @return array<string, array{0: string}> 조건
     */
    public static function exclusionProvider(): array
    {
        $conditions = ['cancelled_quantity', 'split_row', 'exchange_row', 'cancel_record', 'withdrawn_return', 'withdrawn_exchange', 'refund_record'];

        return array_combine($conditions, array_map(fn (string $condition): array => [$condition], $conditions));
    }

    /**
     * 한 주문의 저장이 실패하면 그 주문만 통째로 그대로 두고 다음 주문을 고친다.
     *
     * @scenario step=redistribute_duplicate_option_lines
     *
     * @effects redistribute_skips_failed_order_and_continues
     *
     * @return void 반환값 없음
     */
    public function test_failed_order_is_rolled_back_and_next_order_is_fixed(): void
    {
        $bad = $this->makeOrder();
        $opt = $this->sharedOption();
        $badIds = [$this->makeOption($bad, $opt, 132000), $this->makeOption($bad, $opt, 132000)];
        $good = $this->makeOrder();
        $goodIds = [$this->makeOption($good, $opt, 132000), $this->makeOption($good, $opt, 132000)];

        $armed = true;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$armed, $badIds): void {
            // 첫 줄을 고친 뒤 둘째 줄에서 실패시킨다 — 반쯤 바뀐 채 남지 않는지 본다
            if ($armed && str_starts_with($sql, 'update') && str_contains($sql, 'ecommerce_order_options') && end($bindings) === $badIds[1]) {
                throw new \RuntimeException('시험용 저장 실패');
            }
        });
        try {
            $this->runStep();
        } finally {
            $armed = false;
        }

        $subtotals = fn (array $ids): array => DB::table('ecommerce_order_options')->whereIn('id', $ids)->orderBy('id')->pluck('subtotal_price')->map(fn ($v): float => (float) $v)->all();
        $this->assertSame([132000.0, 132000.0], $subtotals($badIds));
        $this->assertSame([66000.0, 66000.0], $subtotals($goodIds));
    }
}
