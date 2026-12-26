<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderShippingFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_5_0;

/**
 * 1.5.0 업그레이드 — 주문상품 배송완료·구매확정 시각 백필.
 *
 * S37 백필 우선순위(배송 행 → 주문 confirmed_at → 행 updated_at), 이미 값 있는 행 불변, 적립금 거래 0건 생성.
 *
 * 시나리오 매니페스트: `tests/scenarios/upgrade-1-5-0.yaml`
 */
class Upgrade150BackfillTimestampsTest extends ModuleTestCase
{
    /**
     * 마일리지를 켭니다 — 켜진 사이트에서도 소급 적립이 없어야 한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        app(EcommerceSettingsService::class)->setSetting('mileage.enabled', true);
    }

    /**
     * 1.5.0 업그레이드 스텝을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_5_0)->run(new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade'));
    }

    /**
     * 시각이 빈 주문상품을 만듭니다 (1.4.x raw 동기화 재현).
     *
     * @param  OrderStatusEnum  $status  상품 상태
     * @param  string|null  $orderConfirmedAt  주문 confirmed_at
     * @param  string  $updatedAt  행 updated_at
     * @return array{0: Order, 1: int} 주문, 주문상품 ID
     */
    private function row(OrderStatusEnum $status, ?string $orderConfirmedAt, string $updatedAt): array
    {
        $order = Order::factory()->forUser($this->createUser())->create([
            'order_status' => $status,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $option = OrderOption::factory()->forOrder($order)->create([
            'option_status' => $status,
            'subtotal_earned_points_amount' => 500,
        ]);
        DB::table('ecommerce_orders')->where('id', $order->id)->update(['confirmed_at' => $orderConfirmedAt]);
        DB::table('ecommerce_order_options')->where('id', $option->id)->update([
            'delivered_at' => null,
            'confirmed_at' => null,
            'updated_at' => $updatedAt,
        ]);

        return [$order, (int) $option->id];
    }

    /**
     * 행의 시각 칸을 읽습니다.
     *
     * @param  int  $id  주문상품 ID
     * @return array{0: ?string, 1: ?string} 배송 완료 시각(delivered_at)과 구매확정 시각(confirmed_at)
     */
    private function times(int $id): array
    {
        $r = DB::table('ecommerce_order_options')->where('id', $id)->first(['delivered_at', 'confirmed_at']);

        return [$r->delivered_at === null ? null : (string) Carbon::parse($r->delivered_at), $r->confirmed_at === null ? null : (string) Carbon::parse($r->confirmed_at)];
    }

    /**
     * delivered_at = 배송 행 → 주문 confirmed_at → 행 updated_at, confirmed_at = 주문 confirmed_at → 배송 행 → 행 updated_at.
     *
     * @scenario step=backfill_timestamps
     *
     * @effects backfill_priority_follows_s37
     *
     * @return void 반환값 없음
     */
    public function test_backfill_priority(): void
    {
        $ship = '2026-11-01 10:00:00';
        $orderConfirmed = '2026-11-05 12:00:00';
        $updated = '2026-11-09 09:00:00';

        // ① 배송 행 있음 + 주문 확정 시각 있음 (구매확정 행)
        [$o1, $withShip] = $this->row(OrderStatusEnum::CONFIRMED, $orderConfirmed, $updated);
        OrderShippingFactory::new()->forOrder($o1)->delivered(Carbon::parse($ship))->create();
        // ② 배송 행 없음 + 주문 확정 시각 있음 (배송완료 행)
        [, $orderOnly] = $this->row(OrderStatusEnum::DELIVERED, $orderConfirmed, $updated);
        // ③ 아무것도 없음 (구매확정 행)
        [, $nothing] = $this->row(OrderStatusEnum::CONFIRMED, null, $updated);
        // ④ 배송 행만 있음 (구매확정 행) — confirmed_at 은 배송 행으로
        [$o4, $shipOnly] = $this->row(OrderStatusEnum::CONFIRMED, null, $updated);
        OrderShippingFactory::new()->forOrder($o4)->delivered(Carbon::parse($ship))->create();

        $this->runUpgrade();

        $this->assertSame([(string) Carbon::parse($ship), (string) Carbon::parse($orderConfirmed)], $this->times($withShip), '① 배송 행 → 주문 확정');
        $this->assertSame([(string) Carbon::parse($orderConfirmed), null], $this->times($orderOnly), '② 주문 확정 시각 (배송완료 행은 confirmed_at 없음)');
        $this->assertSame([(string) Carbon::parse($updated), (string) Carbon::parse($updated)], $this->times($nothing), '③ 행 updated_at');
        $this->assertSame([(string) Carbon::parse($ship), (string) Carbon::parse($ship)], $this->times($shipOnly), '④ 배송 행');
    }

    /**
     * 이미 값이 있는 행은 바꾸지 않고, 다른 상태 행도 건드리지 않는다.
     *
     * @scenario step=backfill_timestamps
     *
     * @effects backfill_keeps_existing_values
     *
     * @return void 반환값 없음
     */
    public function test_rows_with_values_are_unchanged(): void
    {
        [, $filled] = $this->row(OrderStatusEnum::CONFIRMED, '2026-11-05 12:00:00', '2026-11-09 09:00:00');
        DB::table('ecommerce_order_options')->where('id', $filled)->update([
            'delivered_at' => '2026-10-01 01:00:00',
            'confirmed_at' => '2026-10-02 02:00:00',
        ]);
        [, $shipping] = $this->row(OrderStatusEnum::SHIPPING, null, '2026-11-09 09:00:00');
        $before = DB::table('ecommerce_order_options')->whereIn('id', [$filled, $shipping])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $this->runUpgrade();

        $after = DB::table('ecommerce_order_options')->whereIn('id', [$filled, $shipping])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $this->assertSame($before, $after);
    }

    /**
     * 백필은 적립금 거래를 하나도 만들지 않는다(소급 지급 없음).
     *
     * @scenario step=backfill_timestamps
     *
     * @effects backfill_creates_no_mileage
     *
     * @return void 반환값 없음
     */
    public function test_backfill_creates_no_mileage_transactions(): void
    {
        [, $confirmed] = $this->row(OrderStatusEnum::CONFIRMED, '2026-11-05 12:00:00', '2026-11-09 09:00:00');
        [, $delivered] = $this->row(OrderStatusEnum::DELIVERED, null, '2026-11-09 09:00:00');
        // 업그레이드 전부터 시각이 있던 행 — 표시하지 않고 지연 적립 대상으로 남는다
        [, $normal] = $this->row(OrderStatusEnum::CONFIRMED, null, '2026-11-09 09:00:00');
        DB::table('ecommerce_order_options')->where('id', $normal)->update(['delivered_at' => '2026-11-01 09:00:00', 'confirmed_at' => '2026-11-02 09:00:00']);
        $before = MileageTransaction::query()->count();

        $this->runUpgrade();

        $this->assertSame($before, MileageTransaction::query()->count(), '적립금 거래 0건 생성');

        // 백필이 채운 칸을 행에 남겨 지연 적립 스케줄러가 그 행을 건너뛴다 — 표시가 빠지면 다음 스케줄에서 소급 지급된다
        $marks = DB::table('ecommerce_order_options')->whereIn('id', [$confirmed, $delivered, $normal])->pluck('backfilled_timestamps', 'id');
        $this->assertSame('delivered_at,confirmed_at', $marks[$confirmed]);
        $this->assertSame('delivered_at', $marks[$delivered]);
        $this->assertNull($marks[$normal]);
        $earnable = fn (string $column, array $statuses) => app(MileageTransactionRepositoryInterface::class)
            ->getEarnableOptions($column, $statuses, 1, Carbon::parse('2027-01-01'))->pluck('option_id')->map(fn ($id) => (int) $id)
            ->intersect([$confirmed, $delivered, $normal])->values()->all();
        $this->assertSame([$normal], $earnable('confirmed_at', ['confirmed']), '구매확정 적립 대상은 원래 시각이 있던 행뿐');
        $this->assertSame([$normal], $earnable('delivered_at', ['delivered', 'confirmed']), '배송완료 적립 대상은 원래 시각이 있던 행뿐');
    }
}
