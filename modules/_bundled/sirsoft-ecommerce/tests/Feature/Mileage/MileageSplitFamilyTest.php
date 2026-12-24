<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Mileage;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Resources\OrderOptionResource;
use Modules\Sirsoft\Ecommerce\Models\MileageBalance;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageBalanceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\OrderReturnService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 나뉜 주문상품은 한 묶음으로 적립 한도를 본다
 *
 * 적립 거래는 주문상품 행에 붙는데 교환·반품 신청은 행을 나눈다. 행마다 한도를 보면 이미 적립한 상품에서 나뉜
 * 조각이 「받은 적 없음」 이 되어, 신청과 철회를 되풀이할 때마다 같은 구매에 또 적립됐다. 적립 예정 금액과 배치
 * 대상도 같은 계산을 쓰는지 함께 본다.
 *
 * 시나리오 매니페스트: `tests/scenarios/mileage-split-family.yaml`
 */
class MileageSplitFamilyTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;

    private UserMileageService $service;

    private User $member;

    private Order $order;

    /**
     * 마일리지 기능을 켜고 회원 주문을 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        app(EcommerceSettingsService::class)->setSetting('mileage.enabled', true);
        $this->service = app(UserMileageService::class);
        $this->member = User::factory()->create();
        $this->order = Order::factory()->create(['user_id' => $this->member->id, 'currency' => 'KRW']);
    }

    /**
     * 구매확정 상태의 주문상품 행을 만듭니다.
     *
     * @param  int  $target  적립 목표액
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return OrderOption 주문상품
     */
    private function row(int $target, array $attributes = []): OrderOption
    {
        return OrderOption::factory()->forOrder($this->order)->create(array_merge([
            'quantity' => 1,
            'subtotal_earned_points_amount' => $target,
            'option_status' => OrderStatusEnum::CONFIRMED,
            'confirmed_at' => now()->subDays(3),
        ], $attributes));
    }

    /**
     * 원장에 적립·회수 거래를 직접 남깁니다.
     *
     * @param  OrderOption  $row  주문상품
     * @param  int  $amount  금액 (회수는 음수)
     * @param  MileageTransactionTypeEnum  $type  거래 유형
     * @return void 반환값 없음
     */
    private function ledger(OrderOption $row, int $amount, MileageTransactionTypeEnum $type = MileageTransactionTypeEnum::PURCHASE_EARN): void
    {
        MileageTransaction::create([
            'user_id' => $row->order->user_id,
            'currency' => 'KRW',
            'type' => $type->value,
            'amount' => $amount,
            'remaining_amount' => max(0, $amount),
            'balance_after' => max(0, $amount),
            'order_id' => $row->order_id,
            'order_option_id' => $row->id,
        ]);
    }

    /**
     * 행을 적립하고 이번에 지급된 금액을 돌려줍니다.
     *
     * @param  OrderOption  $row  주문상품
     * @return float 이번에 늘어난 구매 적립 합
     */
    private function earn(OrderOption $row): float
    {
        $before = $this->earnedTotal((int) $row->order_id);
        $this->service->earnForOrderOption($row->order, $row->fresh(), MileageTransactionTypeEnum::PURCHASE_EARN);

        return $this->earnedTotal((int) $row->order_id) - $before;
    }

    /**
     * 주문의 구매 적립 합계를 구합니다.
     *
     * @param  int  $orderId  주문 ID
     * @return float 구매 적립 합
     */
    private function earnedTotal(int $orderId): float
    {
        return (float) MileageTransaction::query()
            ->where('order_id', $orderId)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->sum('amount');
    }

    /**
     * 회원의 적립 예정 금액을 다시 계산해 읽습니다.
     *
     * @return float 적립 예정
     */
    private function pending(): float
    {
        app(MileageBalanceRepositoryInterface::class)->recalculatePending($this->member->id, 'KRW');

        return (float) MileageBalance::query()->where('user_id', $this->member->id)->value('pending');
    }

    /**
     * 배치가 고른 적립 대상 행 ID 를 읽습니다.
     *
     * @param  int|null  $limit  처리 건수 제한
     * @return array<int, int> 주문상품 ID 목록
     */
    private function batchTargets(?int $limit = null): array
    {
        return app(MileageTransactionRepositoryInterface::class)
            ->getEarnableOptions('confirmed_at', 'confirmed', 1, now(), $limit)
            ->pluck('option_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * 신청할 수량.
     *
     * @return array<string, array{0: int}> 이름 → [신청 수량]
     */
    public static function withdrawQuantities(): array
    {
        return ['일부' => [1], '전량' => [3]];
    }

    /**
     * 적립한 상품의 반품을 신청했다 철회하기를 세 번 되풀이해도 적립은 처음 한 번뿐이다.
     *
     * @scenario case=withdrawn_claim_does_not_earn_again
     *
     * @effects withdrawn_claim_does_not_earn_again
     *
     * @param  int  $quantity  신청 수량
     * @return void 반환값 없음
     */
    #[DataProvider('withdrawQuantities')]
    public function test_repeated_return_request_and_withdraw_earns_only_once(int $quantity): void
    {
        $this->seedClaimReasons();
        $order = $this->deliveredClaimOrder(quantity: 3);
        $order->options->first()->forceFill(['subtotal_earned_points_amount' => 300])->save();
        $this->assertSame(300.0, $this->earn($order->options->first()));

        $returns = app(OrderReturnService::class);
        for ($round = 1; $round <= 3; $round++) {
            $order = $order->fresh(['options', 'shippings', 'payment']);
            $row = $order->options->first(fn (OrderOption $option) => (int) $option->quantity >= $quantity);
            $this->assertNotNull($row, "{$round}회차에 신청할 행이 없다");
            $return = $returns->requestReturn($order, [
                'items' => [['order_option_id' => $row->id, 'quantity' => $quantity]],
                'reason_code' => 'changed_mind',
                'charge_method' => ClaimChargeMethodEnum::DEDUCT_FROM_REFUND,
            ]);
            $returns->withdraw($return);

            foreach ($order->fresh(['options'])->options as $option) {
                $option->forceFill(['option_status' => OrderStatusEnum::CONFIRMED])->save();
                $this->service->earnForOrderOption($order, $option->fresh(), MileageTransactionTypeEnum::PURCHASE_EARN);
                $option->forceFill(['option_status' => OrderStatusEnum::DELIVERED])->save();
            }
            $this->assertSame(300.0, $this->earnedTotal((int) $order->id), "{$round}회차 철회 뒤 확정");
        }
    }

    /**
     * 이미 적립한 상품에서 나뉜 조각은 적립하지 않고, 화면에도 「적립 예정」 을 말하지 않는다.
     *
     * @scenario case=split_piece_of_earned_item_reads_as_earned
     *
     * @effects split_piece_of_earned_item_reads_as_earned
     *
     * @return void 반환값 없음
     */
    public function test_split_piece_of_earned_item_neither_earns_nor_promises(): void
    {
        $parent = $this->row(200);
        $this->ledger($parent, 300);
        $piece = $this->row(100, ['parent_option_id' => $parent->id]);

        $this->assertSame(0.0, $this->earn($piece));
        $this->assertSame(0.0, $this->pending());
        $this->assertSame([], $this->batchTargets());

        $resource = (new OrderOptionResource($piece->fresh()))->resolve();
        $this->assertTrue($resource['is_points_earned']);
        $this->assertSame(0.0, (float) $resource['remaining_earn_points_amount']);
        $this->assertSame(0.0, $this->service->orderEarnSummary($this->order->fresh())['remaining']);
    }

    /**
     * 적립 전에 나뉜 조각은 각자 자기 몫을 받고 합계는 원래 목표와 같다.
     *
     * @scenario case=unearned_split_pieces_earn_their_own_share
     *
     * @effects unearned_split_pieces_earn_their_own_share
     *
     * @return void 반환값 없음
     */
    public function test_pieces_split_before_earning_earn_their_own_share(): void
    {
        $parent = $this->row(200);
        $piece = $this->row(100, ['parent_option_id' => $parent->id]);

        $this->assertSame(300.0, $this->pending());
        $this->assertSame([$parent->id, $piece->id], $this->batchTargets());
        $this->assertSame(100.0, $this->earn($piece));
        $this->assertSame(200.0, $this->pending());
        $this->assertSame(200.0, $this->earn($parent));
        $this->assertSame(300.0, $this->earnedTotal($this->order->id));
    }

    /**
     * 교환품을 다시 나눈 조각은 부모가 비어 있어도 같은 교환에서 나온 행이라 한 번만 적립한다.
     *
     * @scenario case=exchange_pieces_without_parent_share_one_limit
     *
     * @effects exchange_pieces_without_parent_share_one_limit
     *
     * @return void 반환값 없음
     */
    public function test_exchange_pieces_without_parent_share_one_limit(): void
    {
        $exchange = ['source_type' => OrderOptionSourceTypeEnum::EXCHANGE];
        $source = $this->row(300, ['option_status' => OrderStatusEnum::EXCHANGED]);
        $first = $this->row(200, $exchange + ['source_option_id' => $source->id]);
        $second = $this->row(100, $exchange + ['source_option_id' => $source->id]);

        // 원 행이 적립 전이면 조각마다 자기 몫
        $this->assertSame(300.0, $this->pending());
        $this->assertSame(200.0, $this->earn($first));
        $this->assertSame(100.0, $this->earn($second));

        // 첫 조각이 나뉘기 전에 전부 받았으면 나중 조각은 없다
        $otherSource = $this->row(300, ['option_status' => OrderStatusEnum::EXCHANGED]);
        $earned = $this->row(200, $exchange + ['source_option_id' => $otherSource->id]);
        $this->ledger($earned, 300);
        $late = $this->row(100, $exchange + ['source_option_id' => $otherSource->id]);
        $this->assertSame(0.0, $this->earn($late));
    }

    /**
     * 교환을 거듭해도 처음 받은 적립을 기억한다.
     *
     * @scenario case=exchange_chain_remembers_first_earn
     *
     * @effects exchange_chain_remembers_first_earn
     *
     * @return void 반환값 없음
     */
    public function test_exchange_chain_remembers_first_earn(): void
    {
        $first = $this->row(300, ['option_status' => OrderStatusEnum::EXCHANGED]);
        $this->ledger($first, 300);
        $second = $this->row(300, ['option_status' => OrderStatusEnum::EXCHANGED, 'source_type' => OrderOptionSourceTypeEnum::EXCHANGE, 'source_option_id' => $first->id]);
        $third = $this->row(200, ['source_type' => OrderOptionSourceTypeEnum::EXCHANGE, 'source_option_id' => $second->id]);
        $piece = $this->row(100, ['source_type' => OrderOptionSourceTypeEnum::SPLIT, 'source_option_id' => $second->id, 'parent_option_id' => $third->id]);

        $this->assertSame(0.0, $this->earn($third));
        $this->assertSame(0.0, $this->earn($piece));
        $this->assertSame(0.0, $this->pending());
    }

    /**
     * 적립을 받은 교환 원 행의 교환품이 반품돼도, 아직 적립하지 않은 나머지 상품의 적립은 줄지 않는다.
     *
     * @scenario case=unearned_sibling_keeps_its_share
     *
     * @effects unearned_sibling_keeps_its_share
     *
     * @return void 반환값 없음
     */
    public function test_returned_exchange_does_not_reduce_unearned_sibling(): void
    {
        $sibling = $this->row(200);
        $source = $this->row(100, ['option_status' => OrderStatusEnum::EXCHANGED, 'parent_option_id' => $sibling->id]);
        $this->ledger($source, 100);
        $this->row(100, ['option_status' => OrderStatusEnum::RETURNED, 'source_type' => OrderOptionSourceTypeEnum::EXCHANGE, 'source_option_id' => $source->id]);

        $this->assertSame(200.0, $this->earn($sibling));
    }

    /**
     * 목표액이 늘어난 행은 늘어난 만큼만 더 받는다 — 적립 내역은 한 줄로 남는다.
     *
     * @scenario case=increased_target_earns_the_difference
     *
     * @effects increased_target_earns_the_difference
     *
     * @return void 반환값 없음
     */
    public function test_increased_target_earns_only_the_difference(): void
    {
        $row = $this->row(300);
        $this->ledger($row, 200);

        $this->assertSame(100.0, $this->pending());
        $this->assertSame([$row->id], $this->batchTargets());
        $this->assertSame(100.0, $this->earn($row));
        $this->assertSame(1, MileageTransaction::query()->where('order_option_id', $row->id)->count());
        $this->assertSame([], $this->batchTargets());
    }

    /**
     * 지급액은 회수분을 뺀 순액으로 센다.
     *
     * @scenario case=recovered_amount_is_not_counted_as_earned
     *
     * @effects recovered_amount_is_not_counted_as_earned
     *
     * @return void 반환값 없음
     */
    public function test_recovered_amount_is_not_counted_as_earned(): void
    {
        $row = $this->row(300);
        $this->ledger($row, 300);
        $this->ledger($row, -100, MileageTransactionTypeEnum::EARN_CANCEL);

        $this->assertSame(100.0, $this->service->earnStateOf($row->fresh())['payable']);
    }

    /**
     * 받을 몫이 없는 묶음은 배치의 처리 건수를 차지하지 않는다.
     *
     * @scenario case=batch_limit_is_not_consumed_by_exhausted_families
     *
     * @effects batch_limit_is_not_consumed_by_exhausted_families
     *
     * @return void 반환값 없음
     */
    public function test_exhausted_families_do_not_consume_batch_limit(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $parent = $this->row(200);
            $this->ledger($parent, 300);
            $this->row(100, ['parent_option_id' => $parent->id]);
        }
        $normal = $this->row(500);

        $this->assertSame([$normal->id], $this->batchTargets(1));
    }

    /**
     * 자기 자신이나 서로를 부모로 가리키는 옛 행이 있어도 계산이 끝나고 한 묶음으로 센다.
     *
     * @scenario case=cyclic_parent_rows_do_not_hang
     *
     * @effects cyclic_parent_rows_do_not_hang
     *
     * @return void 반환값 없음
     */
    public function test_cyclic_parent_rows_are_one_family(): void
    {
        $a = $this->row(100);
        $b = $this->row(100, ['parent_option_id' => $a->id]);
        $a->forceFill(['parent_option_id' => $b->id])->save();
        $this->ledger($a, 200);
        $self = $this->row(50);
        $self->forceFill(['parent_option_id' => $self->id])->save();

        $this->assertSame(0.0, $this->earn($b));
        $this->assertSame(50.0, $this->earn($self));
    }

    /**
     * 한도를 확인하기 전에 묶음의 뿌리 행을 잠근다 — 나뉜 조각을 동시에 확정해도 한쪽이 기다린다.
     *
     * 한 연결 안에서는 실제 대기를 만들 수 없어 잠금 순서를 확인한다(실제 동시 실행은 브라우저 실측 축).
     *
     * @scenario case=family_root_is_locked_before_limit_check
     *
     * @effects family_root_is_locked_before_limit_check
     *
     * @return void 반환값 없음
     */
    public function test_family_root_is_locked_before_limit_is_read(): void
    {
        $parent = $this->row(200);
        $piece = $this->row(100, ['parent_option_id' => $parent->id]);

        DB::enableQueryLog();
        $this->earn($piece);
        $queries = array_column(DB::getQueryLog(), 'query');
        $bindings = array_column(DB::getQueryLog(), 'bindings');
        DB::disableQueryLog();

        $locks = array_keys(array_filter($queries, fn (string $sql) => str_contains($sql, 'for update')));
        $inserts = array_keys(array_filter($queries, fn (string $sql) => str_starts_with($sql, 'insert') && str_contains($sql, 'mileage_transactions')));
        $this->assertNotEmpty($locks);
        $this->assertContains($parent->id, array_map('intval', $bindings[$locks[0]]), '첫 잠금은 뿌리 행이다');
        $this->assertCount(1, $inserts);
        $this->assertLessThan($inserts[0], $locks[0]);
        $sumAfterLock = array_filter($queries, fn (string $sql, int $i) => $i > $locks[0] && $i < $inserts[0] && str_contains($sql, 'as net') && str_contains($sql, 'for update'), ARRAY_FILTER_USE_BOTH);
        $this->assertNotEmpty($sumAfterLock, '지급 합계는 잠근 뒤 최신 값으로 다시 읽는다');
    }

    /**
     * 두 연결이 나뉜 두 조각을 동시에 적립하면 뒤쪽은 앞쪽이 끝날 때까지 기다리고, 기다린 뒤에는 남은 한도가 없어 지급하지 않는다.
     *
     * 두 번째 연결이 봐야 하므로 준비물은 별도 연결로 커밋하고 끝에서 지운다.
     *
     * @scenario case=family_root_is_locked_before_limit_check
     *
     * @effects concurrent_earn_pays_the_limit_once
     *
     * @return void 반환값 없음
     */
    public function test_concurrent_earn_on_two_connections_pays_the_limit_once(): void
    {
        $default = DB::getDefaultConnection();
        $base = config('database.connections.'.$default);
        config(['database.connections.race_a' => $base, 'database.connections.race_b' => $base]);
        [$a, $b] = [DB::connection('race_a'), DB::connection('race_b')];
        $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $user = $order = null;

        try {
            DB::setDefaultConnection('race_a');
            [$user, $order, $first, $second] = Model::withoutEvents(function () {
                $user = User::factory()->create();
                $order = Order::factory()->create(['user_id' => $user->id, 'currency' => 'KRW']);
                $row = fn (array $attributes) => OrderOption::factory()->forOrder($order)->create($attributes + [
                    'quantity' => 1, 'option_status' => OrderStatusEnum::CONFIRMED, 'confirmed_at' => now()->subDays(3),
                ]);
                // 120원 가운데 60원을 받은 뒤 교환한 상품 — 교환품 두 조각이 남은 60원을 함께 쓴다
                $source = $row(['subtotal_earned_points_amount' => 120, 'option_status' => OrderStatusEnum::EXCHANGED]);
                $this->ledger($source, 60);
                $pieces = array_map(fn () => $row(['subtotal_earned_points_amount' => 60, 'source_option_id' => $source->id, 'source_type' => OrderOptionSourceTypeEnum::EXCHANGE]), [1, 2]);

                return [$user, $order, ...$pieces];
            });
            $service = app(UserMileageService::class);

            $a->beginTransaction();
            $service->earnForOrderOption($order, $first, MileageTransactionTypeEnum::PURCHASE_EARN);
            $paid = (float) $a->table('ecommerce_mileage_transactions')->where('order_id', $order->id)->sum('amount');
            $this->assertSame(120.0, $paid, '첫 조각이 남은 60원을 받는다');

            DB::setDefaultConnection('race_b');
            try {
                $service->earnForOrderOption(Order::query()->findOrFail($order->id), OrderOption::query()->findOrFail($second->id), MileageTransactionTypeEnum::PURCHASE_EARN);
                $this->fail('먼저 잠근 적립이 끝나기 전에 두 번째 적립이 지나갔다');
            } catch (QueryException $e) {
                $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0), '잠금 대기 초과여야 한다');
                // 금액을 정한 뒤에 기다리면 풀린 다음 그 금액을 그대로 지급한다 — 한도를 읽기 전의 행 잠금에서 기다려야 한다
                $this->assertStringStartsWith('select', $e->getSql());
                $this->assertStringContainsString('order_options', $e->getSql());
            }

            $a->commit();
            $service->earnForOrderOption(Order::query()->findOrFail($order->id), OrderOption::query()->findOrFail($second->id), MileageTransactionTypeEnum::PURCHASE_EARN);
            $this->assertSame(120.0, (float) $b->table('ecommerce_mileage_transactions')->where('order_id', $order->id)->sum('amount'), '지급 합은 한도까지');
        } finally {
            foreach ([$a, $b] as $connection) {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            }
            if ($order !== null) {
                $transactions = $a->table('ecommerce_mileage_transactions')->where('order_id', $order->id);
                $a->table('activity_logs')->where('loggable_type', (new MileageTransaction)->getMorphClass())->whereIn('loggable_id', $transactions->pluck('id')->all())->delete();
                $transactions->delete();
                $a->table('ecommerce_mileage_balances')->where('user_id', $user->id)->delete();
                $a->table('ecommerce_order_options')->where('order_id', $order->id)->orderByDesc('id')->delete();
                $a->table('ecommerce_orders')->where('id', $order->id)->delete();
                $a->table('users')->where('id', $user->id)->delete();
            }
            DB::setDefaultConnection($default);
            DB::purge('race_a');
            DB::purge('race_b');
        }
    }
}
