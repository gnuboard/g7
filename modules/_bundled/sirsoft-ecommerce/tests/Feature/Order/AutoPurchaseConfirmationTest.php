<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Order;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\OrderRefundOption;
use Modules\Sirsoft\Ecommerce\Models\OrderShipping;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\AutoPurchaseConfirmationService;
use Modules\Sirsoft\Ecommerce\Services\ClaimQuantityGuard;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Services\OrderService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 자동 구매확정·확정 경로 통일.
 *
 * - 배송완료 후 N×24시간이 지난 상품만 확정한다(시각 기준, 기산 = 주문상품 → 배송 행 delivered_at)
 * - 열린 클레임이 있는 상품은 건너뛴다
 * - 확정 주체 confirm_source=auto, 훅 네 번째 인자 문맥, 주문 단위 after_auto_confirm 1회
 * - 꺼져 있으면 아무것도 하지 않는다
 * - 관리자 주문 단위 일괄 상태 변경이 주문상품 상태·시각을 함께 옮긴다(①-b)
 */
class AutoPurchaseConfirmationTest extends ModuleTestCase
{
    /**
     * 각 테스트 전에 자동 구매확정을 켭니다 (7일, 예고 2일).
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('order_settings.auto_confirm_enabled', true);
        $settings->setSetting('order_settings.auto_confirm_days', 7);
        $settings->setSetting('order_settings.auto_confirm_notice_days', 2);
    }

    /**
     * 배송완료 주문과 상품을 만듭니다.
     *
     * @param  CarbonImmutable|null  $deliveredAt  배송완료 시각
     * @return array{0: Order, 1: OrderOption} 주문·상품
     */
    private function deliveredOrder(?CarbonImmutable $deliveredAt): array
    {
        $user = $this->createUser();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'order_status' => OrderStatusEnum::DELIVERED,
            'subtotal_amount' => 10000,
            'total_amount' => 10000,
            'total_paid_amount' => 10000,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $option = OrderOption::factory()->forOrder($order)->create([
            'quantity' => 1,
            'unit_price' => 10000,
            'subtotal_price' => 10000,
            'subtotal_paid_amount' => 10000,
            'option_status' => OrderStatusEnum::DELIVERED,
        ]);
        $option->forceFill(['delivered_at' => $deliveredAt, 'confirmed_at' => null])->save();

        return [$order, $option->fresh()];
    }

    /**
     * N×24시간이 지난 상품만 확정하고 확정 주체·문맥·주문 단위 훅이 남는다.
     *
     * @scenario case=auto_confirm_due_and_not_due
     *
     * @effects auto_confirm_due_and_not_due
     *
     * @return void 반환값 없음
     */
    public function test_confirms_only_options_past_the_period(): void
    {
        $now = CarbonImmutable::now();
        [$dueOrder, $due] = $this->deliveredOrder($now->subHours(7 * 24 + 1));
        [, $notDue] = $this->deliveredOrder($now->subHours(7 * 24 - 1));

        $contexts = [];
        HookManager::addAction('sirsoft-ecommerce.order-option.after_confirm', function ($order, $option, $snapshot = null, $context = []) use (&$contexts) {
            $contexts[] = $context;
        }, 99);
        $autoHooks = 0;
        HookManager::addAction('sirsoft-ecommerce.order.after_auto_confirm', function () use (&$autoHooks) {
            $autoHooks++;
        }, 99);

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $due->refresh();
        $notDue->refresh();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $due->option_status);
        $this->assertSame('auto', $due->confirm_source);
        $this->assertNotNull($due->confirmed_at);
        $this->assertSame(OrderStatusEnum::DELIVERED, $notDue->option_status);
        $this->assertSame(OrderStatusEnum::CONFIRMED, $dueOrder->fresh()->order_status);
        $this->assertSame([['source' => 'auto', 'actor_id' => null]], $contexts);
        $this->assertSame(1, $autoHooks);
    }

    /**
     * 미리보기는 대상 건수와 함께 「한 번 실행에 확정하는 최대 건수」와 「필요한 실행 횟수」를 낸다 (#1008 B1).
     *
     * 예전에는 미리보기가 10만 건까지 세어 「다음 실행(매시 정각)에 약 N건」이라 했지만, 예약 실행은
     * 한 번에 500건만 확정한다 — 500건을 넘는 상점에서는 안내한 N건이 다음 실행에 다 처리되지 않았다.
     * 한도는 서비스 한 곳(`runLimit()`)이 소유하고, 명령의 기본 한도와 미리보기가 같은 값을 읽는다.
     *
     * @scenario case=auto_confirm_preview_per_run_limit
     *
     * @effects auto_confirm_preview_reports_per_run_limit
     *
     * @return void 반환값 없음
     */
    public function test_preview_reports_the_per_run_limit_the_scheduled_command_uses(): void
    {
        $this->app->bind(AutoPurchaseConfirmationService::class, fn ($app) => new class(...$this->autoConfirmDeps()) extends AutoPurchaseConfirmationService
        {
            /**
             * 시험용 회당 한도 — 대상 3건이 두 번에 나뉘는지 보려고 2로 줄인다.
             *
             * @return int 회당 최대 확정 건수
             */
            public function runLimit(): int
            {
                return 2;
            }
        });

        $now = CarbonImmutable::now();
        $options = [];
        foreach (range(1, 3) as $_) {
            [, $options[]] = $this->deliveredOrder($now->subHours(7 * 24 + 1));
        }

        $admin = $this->createAdminUser(['sirsoft-ecommerce.settings.read']);
        $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/settings/auto-confirm-preview?days=7')
            ->assertOk()
            ->assertJsonPath('data.count', 3)
            ->assertJsonPath('data.per_run', 2)
            ->assertJsonPath('data.runs', 2);

        // 예약 실행(한도 미지정)은 같은 한도로 2건만 확정한다 — 미리보기가 예고한 「한 번에 2건」과 같다.
        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
        $confirmed = collect($options)->filter(fn (OrderOption $o) => $o->fresh()->option_status === OrderStatusEnum::CONFIRMED)->count();
        $this->assertSame(2, $confirmed);
    }

    /**
     * 서비스 생성자 의존성을 컨테이너에서 꺼냅니다 (한도만 바꾼 하위 클래스를 만들 때).
     *
     * @return array<int, mixed> 생성자 인자
     */
    private function autoConfirmDeps(): array
    {
        $ctor = (new \ReflectionClass(AutoPurchaseConfirmationService::class))->getConstructor();

        return array_map(fn (\ReflectionParameter $p) => app($p->getType()->getName()), $ctor?->getParameters() ?? []);
    }

    /**
     * 기산 시각이 비면 대상이 아니다 (S36 — updated_at 을 쓰지 않는다).
     *
     * @scenario case=auto_confirm_no_basis
     *
     * @effects auto_confirm_no_basis
     *
     * @return void 반환값 없음
     */
    public function test_skips_option_without_delivered_at(): void
    {
        [, $option] = $this->deliveredOrder(null);
        $option->forceFill(['updated_at' => now()->subDays(30)])->save();

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $this->assertSame(OrderStatusEnum::DELIVERED, $option->fresh()->option_status);
    }

    /**
     * 열린 클레임 수량이 있는 상품은 건너뛴다.
     *
     * @scenario case=auto_confirm_open_claim
     *
     * @effects auto_confirm_open_claim
     *
     * @return void 반환값 없음
     */
    public function test_skips_option_with_open_claim(): void
    {
        [, $option] = $this->deliveredOrder(CarbonImmutable::now()->subDays(10));
        $this->mock(ClaimQuantityGuard::class, function ($mock) use ($option) {
            $mock->shouldReceive('lockedQuantities')->andReturn([(int) $option->id => 1]);
        });

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $this->assertSame(OrderStatusEnum::DELIVERED, $option->fresh()->option_status);
    }

    /**
     * 꺼져 있으면 확정하지 않는다.
     *
     * @scenario case=auto_confirm_disabled
     *
     * @effects auto_confirm_disabled
     *
     * @return void 반환값 없음
     */
    public function test_does_nothing_when_disabled(): void
    {
        app(EcommerceSettingsService::class)->setSetting('order_settings.auto_confirm_enabled', false);
        [, $option] = $this->deliveredOrder(CarbonImmutable::now()->subDays(10));

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $this->assertSame(OrderStatusEnum::DELIVERED, $option->fresh()->option_status);
    }

    /**
     * 예고는 확정 예정 2일 안의 상품에 주문당 한 번, 다시 보내지 않는다.
     *
     * @scenario case=auto_confirm_notice_once
     *
     * @effects auto_confirm_notice_once
     *
     * @return void 반환값 없음
     */
    public function test_notice_is_sent_once_per_order(): void
    {
        [, $soon] = $this->deliveredOrder(CarbonImmutable::now()->subDays(5)->subHour());
        [, $later] = $this->deliveredOrder(CarbonImmutable::now()->subDay());

        $notices = 0;
        HookManager::addAction('sirsoft-ecommerce.order.auto_confirm_notice', function () use (&$notices) {
            $notices++;
        }, 99);

        $this->artisan('sirsoft-ecommerce:notify-auto-confirm')->assertSuccessful();
        $this->artisan('sirsoft-ecommerce:notify-auto-confirm')->assertSuccessful();

        $this->assertSame(1, $notices);
        $this->assertNotNull($soon->fresh()->auto_confirm_notified_at);
        $this->assertNull($later->fresh()->auto_confirm_notified_at);
    }

    /**
     * 관리자 주문 단위 일괄 상태 변경(배송완료)이 주문상품 상태와 배송완료 시각을 옮긴다 (결함 ①-b).
     *
     * @scenario case=order_bulk_status_delivered
     *
     * @effects order_bulk_status_delivered
     *
     * @return void 반환값 없음
     */
    public function test_bulk_status_to_delivered_moves_options_and_stamps_time(): void
    {
        $user = $this->createUser();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'order_status' => OrderStatusEnum::SHIPPING,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $option = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::SHIPPING]);
        $option->forceFill(['delivered_at' => null])->save();

        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.update']);
        $this->actingAs($admin);
        app(OrderService::class)->bulkUpdateStatus([$order->id], OrderStatusEnum::DELIVERED->value);

        $option->refresh();
        $this->assertSame(OrderStatusEnum::DELIVERED, $option->option_status);
        $this->assertNotNull($option->delivered_at);
    }

    /**
     * 주문 단위 배송완료가 상품 단위 경로와 같이 주문상품마다 상태 변경 훅을 낸다 (배송완료 즉시 적립이 이 훅을 듣는다).
     *
     * @scenario case=order_bulk_status_delivered_fires_option_hook
     *
     * @effects order_bulk_status_delivered_fires_option_hook
     *
     * @return void 반환값 없음
     */
    public function test_order_level_delivered_fires_option_status_change(): void
    {
        $user = $this->createUser();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'order_status' => OrderStatusEnum::SHIPPING,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $option = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::SHIPPING]);

        $fired = [];
        HookManager::addAction('sirsoft-ecommerce.order_option.after_status_change', function ($original, $newStatus) use (&$fired) {
            $fired[] = [(int) $original->id, $newStatus->value];
        }, 99);

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.orders.update']));
        app(OrderService::class)->bulkUpdateStatus([$order->id], OrderStatusEnum::DELIVERED->value);

        $this->assertSame([[(int) $option->id, 'delivered']], $fired);
        $this->assertSame(OrderStatusEnum::DELIVERED, $option->fresh()->option_status);
    }

    /**
     * 주문 단위 구매확정은 아직 확정되지 않은 상품만 상품 단위 경로로 옮기고, 이미 확정된 상품의 확정 주체·시각은 그대로 둔다.
     *
     * @scenario case=order_update_confirmed_keeps_confirmed_rows
     *
     * @effects order_update_confirmed_keeps_confirmed_rows
     *
     * @return void 반환값 없음
     */
    public function test_order_level_confirm_keeps_already_confirmed_rows(): void
    {
        $user = $this->createUser();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'order_status' => OrderStatusEnum::DELIVERED,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $autoConfirmedAt = now()->subDays(3)->startOfSecond();
        $already = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::CONFIRMED]);
        $already->forceFill(['confirm_source' => 'auto', 'confirmed_at' => $autoConfirmedAt, 'delivered_at' => now()->subDays(10)])->save();
        $pending = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::DELIVERED]);
        $pending->forceFill(['delivered_at' => now()->subDays(1), 'confirmed_at' => null])->save();

        $confirmed = [];
        HookManager::addAction('sirsoft-ecommerce.order-option.after_confirm', function ($o, $option, $snapshot = null, $context = []) use (&$confirmed) {
            $confirmed[] = [(int) $option->id, $context['source'] ?? null];
        }, 99);
        $statusChanged = [];
        HookManager::addAction('sirsoft-ecommerce.order_option.after_status_change', function ($original) use (&$statusChanged) {
            $statusChanged[] = (int) $original->id;
        }, 99);

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.orders.update']));
        app(OrderService::class)->update($order->fresh(), ['order_status' => OrderStatusEnum::CONFIRMED->value]);

        $already->refresh();
        $pending->refresh();
        $this->assertSame('auto', $already->confirm_source);
        $this->assertSame($autoConfirmedAt->toDateTimeString(), $already->confirmed_at->toDateTimeString());
        $this->assertSame(OrderStatusEnum::CONFIRMED, $pending->option_status);
        $this->assertSame('admin', $pending->confirm_source);
        $this->assertNotNull($pending->confirmed_at);
        $this->assertSame([[(int) $pending->id, 'admin']], $confirmed);
        $this->assertSame([(int) $pending->id], $statusChanged);
    }

    /**
     * 상품 단위 전이 규칙으로 갈 수 없는 행의 상태 동기화(주문상품 저장소)는 지정한 행만 옮기고, 취소·클레임 행은 건드리지 않으며,
     * 비어 있는 시각만 채우고 이미 확정된 행의 확정 주체·시각은 덮지 않는다.
     *
     * @scenario case=order_option_raw_status_sync
     *
     * @effects order_option_raw_status_sync
     *
     * @return void 반환값 없음
     */
    public function test_raw_status_sync_moves_given_rows_and_keeps_existing_stamps(): void
    {
        $order = Order::factory()->create([
            'user_id' => $this->createUser()->id,
            'order_status' => OrderStatusEnum::SHIPPING,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $customerConfirmedAt = now()->subDays(2)->startOfSecond();
        $moving = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::SHIPPING]);
        $moving->forceFill(['delivered_at' => null, 'confirmed_at' => null, 'confirm_source' => null])->save();
        $cancelled = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::CANCELLED]);
        $confirmed = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::CONFIRMED]);
        $confirmed->forceFill(['confirm_source' => 'customer', 'confirmed_at' => $customerConfirmedAt, 'delivered_at' => now()->subDays(5)])->save();
        $untouched = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::SHIPPING]);

        app(OrderOptionRepositoryInterface::class)->bulkSyncStatusByIds(
            [(int) $moving->id, (int) $cancelled->id, (int) $confirmed->id],
            OrderStatusEnum::CONFIRMED->value
        );

        $moving->refresh();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $moving->option_status);
        $this->assertNotNull($moving->delivered_at);
        $this->assertNotNull($moving->confirmed_at);
        $this->assertSame('admin', $moving->confirm_source);
        $this->assertSame(OrderStatusEnum::CANCELLED, $cancelled->fresh()->option_status);
        $confirmed->refresh();
        $this->assertSame('customer', $confirmed->confirm_source);
        $this->assertSame($customerConfirmedAt->toDateTimeString(), $confirmed->confirmed_at->toDateTimeString());
        $this->assertSame(OrderStatusEnum::SHIPPING, $untouched->fresh()->option_status);
        $this->assertSame(0, app(OrderOptionRepositoryInterface::class)->bulkSyncStatusByIds([], OrderStatusEnum::CONFIRMED->value));
    }

    /**
     * 배송완료를 배송중으로 정정했다가 다시 배송완료하면 자동 확정 기산을 그 시각으로 새로 시작하고 예고 표식을 비운다
     * (6차 부채를 결함으로 올림). 일괄 경로(`bulkSyncStatusByIds`)와 상품 단위 경로(`changeStatusWithQuantity`,
     * 전량·부분 수량) 모두 같고, 이미 배송완료인 행을 다시 배송완료로 맞추면 처음 시각을 유지한다.
     *
     * @scenario case=redelivery_after_correction_restarts_clock
     *
     * @effects redelivery_after_correction_restarts_clock
     *
     * @return void 반환값 없음
     */
    public function test_redelivery_after_correction_restarts_auto_confirm_clock(): void
    {
        $firstDeliveredAt = CarbonImmutable::now()->subDays(6)->startOfSecond();
        $noticeAt = CarbonImmutable::now()->subDay()->startOfSecond();
        [$order, $corrected] = $this->deliveredOrder($firstDeliveredAt);
        $corrected->forceFill(['option_status' => OrderStatusEnum::SHIPPING, 'auto_confirm_notified_at' => $noticeAt])->save();
        $stillDelivered = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::DELIVERED]);
        $stillDelivered->forceFill(['delivered_at' => $firstDeliveredAt, 'auto_confirm_notified_at' => $noticeAt])->save();

        // 일괄 경로
        app(OrderOptionRepositoryInterface::class)->bulkSyncStatusByIds([(int) $corrected->id, (int) $stillDelivered->id], OrderStatusEnum::DELIVERED->value);

        $corrected->refresh();
        $this->assertSame(OrderStatusEnum::DELIVERED, $corrected->option_status);
        $this->assertTrue($corrected->delivered_at->greaterThan($firstDeliveredAt->addDays(5)), '다시 배송완료된 시각으로 새로 기산');
        $this->assertNull($corrected->auto_confirm_notified_at, '예고 표식을 비운다');
        $stillDelivered->refresh();
        $this->assertSame($firstDeliveredAt->toDateTimeString(), $stillDelivered->delivered_at->toDateTimeString(), '이미 배송완료인 행은 처음 시각 유지');
        $this->assertNotNull($stillDelivered->auto_confirm_notified_at);

        // 상품 단위 경로 — 전량
        $corrected->forceFill(['option_status' => OrderStatusEnum::SHIPPING, 'delivered_at' => $firstDeliveredAt, 'auto_confirm_notified_at' => $noticeAt])->save();
        app(OrderOptionService::class)->changeStatusWithQuantity($corrected->fresh(), OrderStatusEnum::DELIVERED, (int) $corrected->quantity, [], true, false);
        $corrected->refresh();
        $this->assertTrue($corrected->delivered_at->greaterThan($firstDeliveredAt->addDays(5)), '상품 단위 전량도 새로 기산');
        $this->assertNull($corrected->auto_confirm_notified_at);

        // 상품 단위 경로 — 부분 수량(분할된 행이 새로 기산)
        $partial = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::SHIPPING, 'quantity' => 2]);
        $partial->forceFill(['delivered_at' => $firstDeliveredAt, 'auto_confirm_notified_at' => $noticeAt])->save();
        $result = app(OrderOptionService::class)->changeStatusWithQuantity($partial->fresh(), OrderStatusEnum::DELIVERED, 1, [], true, false);
        $split = $result['split']->fresh();
        $this->assertSame(OrderStatusEnum::DELIVERED, $split->option_status);
        $this->assertTrue($split->delivered_at->greaterThan($firstDeliveredAt->addDays(5)), '분할 행도 새로 기산');
        $this->assertNull($split->auto_confirm_notified_at);

        // 새 기산이라 자동 확정 후보에서 빠진다(7일 기준)
        $candidates = app(OrderOptionRepositoryInterface::class)->findAutoConfirmCandidates(CarbonImmutable::now()->subDays(5), 100);
        $this->assertFalse($candidates->pluck('id')->contains($corrected->id));
        $this->assertTrue($candidates->pluck('id')->contains($stillDelivered->id));
    }

    /**
     * N×24시간 경계: 정확히 N×24시간이면 확정하고, 1초 모자라면 확정하지 않는다 (계획서 8절 「N×24h −1초/정확히」).
     *
     * @scenario case=auto_confirm_boundary_exact
     *
     * @effects auto_confirm_boundary_exact
     *
     * @return void 반환값 없음
     */
    public function test_boundary_is_exactly_n_times_24_hours(): void
    {
        $now = CarbonImmutable::now()->startOfSecond();
        [, $exact] = $this->deliveredOrder($now->subHours(7 * 24));
        [, $oneSecondShort] = $this->deliveredOrder($now->subHours(7 * 24)->addSecond());

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases', ['--now' => $now->setTimezone(TimezoneHelper::getSiteTimezone())->format('Y-m-d H:i:s')])->assertSuccessful();

        $this->assertSame(OrderStatusEnum::CONFIRMED, $exact->fresh()->option_status, '정확히 N×24시간');
        $this->assertSame(OrderStatusEnum::DELIVERED, $oneSecondShort->fresh()->option_status, 'N×24시간 −1초');
    }

    /**
     * 교환 재발송 후속 행도 배송완료 후 기간이 지나면 자동 확정 대상이다 (7-1 ⑰).
     *
     * @scenario case=auto_confirm_exchange_successor
     *
     * @effects auto_confirm_exchange_successor
     *
     * @return void 반환값 없음
     */
    public function test_exchange_successor_row_is_auto_confirmed(): void
    {
        [$order, $original] = $this->deliveredOrder(CarbonImmutable::now()->subDays(20));
        $original->forceFill(['option_status' => OrderStatusEnum::EXCHANGED])->save();
        $successor = OrderOption::factory()->forOrder($order)->create([
            'quantity' => 1,
            'unit_price' => 10000,
            'subtotal_price' => 10000,
            'subtotal_paid_amount' => 10000,
            'option_status' => OrderStatusEnum::DELIVERED,
            'source_type' => OrderOptionSourceTypeEnum::EXCHANGE,
            'source_option_id' => $original->id,
        ]);
        $successor->forceFill(['delivered_at' => CarbonImmutable::now()->subDays(8), 'confirmed_at' => null])->save();

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $successor->refresh();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $successor->option_status);
        $this->assertSame('auto', $successor->confirm_source);
    }

    /**
     * 한 주문의 여러 상품이 함께 확정돼도 완료 알림(order_auto_confirmed)은 주문당 1통이다.
     *
     * @scenario case=auto_confirm_completion_notice_once
     *
     * @effects auto_confirm_completion_notice_once
     *
     * @return void 반환값 없음
     */
    public function test_completion_notice_is_one_per_order(): void
    {
        [$order, $first] = $this->deliveredOrder(CarbonImmutable::now()->subDays(10));
        $second = OrderOption::factory()->forOrder($order)->create([
            'quantity' => 1,
            'unit_price' => 5000,
            'subtotal_price' => 5000,
            'subtotal_paid_amount' => 5000,
            'option_status' => OrderStatusEnum::DELIVERED,
        ]);
        $second->forceFill(['delivered_at' => CarbonImmutable::now()->subDays(9), 'confirmed_at' => null])->save();

        $calls = [];
        HookManager::addAction('sirsoft-ecommerce.order.after_auto_confirm', function (...$args) use (&$calls) {
            $calls[] = $args;
        }, 99);

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $this->assertSame(OrderStatusEnum::CONFIRMED, $first->fresh()->option_status);
        $this->assertSame(OrderStatusEnum::CONFIRMED, $second->fresh()->option_status);
        $this->assertCount(1, $calls, '주문당 완료 알림 훅 1회');
        $this->assertCount(2, $calls[0][1], '한 통에 확정 상품 2개');

        $extracted = app(EcommerceNotificationDataListener::class)->extractData(
            ['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []],
            'order_auto_confirmed',
            $calls[0],
        );
        $this->assertFalse($extracted['context']['skip'] ?? false, '완료 알림은 건너뛰지 않는다');
        $this->assertSame($order->order_number, $extracted['data']['order_number'] ?? null);
    }

    /**
     * 자동 확정으로 주문 전체가 확정되면 고객용 order_completed 는 건너뛰고 운영자용 order_completed_admin 은 보낸다.
     *
     * @scenario case=auto_confirm_order_completed_admin_only
     *
     * @effects auto_confirm_order_completed_admin_only
     *
     * @return void 반환값 없음
     */
    public function test_order_completed_skipped_for_customer_but_sent_to_admin(): void
    {
        $this->deliveredOrder(CarbonImmutable::now()->subDays(10));

        $calls = [];
        HookManager::addAction('sirsoft-ecommerce.order.after_complete', function (...$args) use (&$calls) {
            $calls[] = $args;
        }, 99);

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $this->assertCount(1, $calls, 'after_complete 1회');
        $this->assertTrue(($calls[0][1] ?? [])['auto'] ?? false, 'after_complete 문맥 auto=true');

        $listener = app(EcommerceNotificationDataListener::class);
        $base = ['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []];
        $customer = $listener->extractData($base, 'order_completed', $calls[0]);
        $admin = $listener->extractData($base, 'order_completed_admin', $calls[0]);

        $this->assertTrue(($customer['context']['skip'] ?? false) || $customer['data'] === [], '고객용 order_completed 생략');
        $this->assertFalse($admin['context']['skip'] ?? false, '운영자용 order_completed_admin 발송');
        $this->assertNotSame([], $admin['data'], '운영자용 데이터 있음');
    }

    /**
     * --dry-run 은 대상만 세고 확정·훅·시각을 남기지 않는다.
     *
     * @scenario case=auto_confirm_dry_run
     *
     * @effects auto_confirm_dry_run
     *
     * @return void 반환값 없음
     */
    public function test_dry_run_changes_nothing(): void
    {
        [, $option] = $this->deliveredOrder(CarbonImmutable::now()->subDays(10));

        $confirms = 0;
        HookManager::addAction('sirsoft-ecommerce.order-option.after_confirm', function () use (&$confirms) {
            $confirms++;
        }, 99);
        $autoHooks = 0;
        HookManager::addAction('sirsoft-ecommerce.order.after_auto_confirm', function () use (&$autoHooks) {
            $autoHooks++;
        }, 99);

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases', ['--dry-run' => true])->assertSuccessful();

        $option->refresh();
        $this->assertSame(OrderStatusEnum::DELIVERED, $option->option_status);
        $this->assertNull($option->confirmed_at);
        $this->assertNull($option->confirm_source);
        $this->assertSame(0, $confirms);
        $this->assertSame(0, $autoHooks);
    }

    /**
     * 기산 대체(S36): 주문상품 delivered_at 이 비면 배송 행 delivered_at 으로 기산한다 — 배송 행 기준 N×24시간이 지났으면 확정, 안 지났으면 그대로.
     *
     * @scenario case=auto_confirm_basis_falls_back_to_shipping_row
     *
     * @effects auto_confirm_basis_falls_back_to_shipping_row
     *
     * @return void 반환값 없음
     */
    public function test_basis_falls_back_to_shipping_row_delivered_at(): void
    {
        [, $due] = $this->deliveredOrder(null);
        OrderShipping::factory()->forOrderOption($due)->create(['delivered_at' => CarbonImmutable::now()->subDays(10)]);
        [, $notDue] = $this->deliveredOrder(null);
        OrderShipping::factory()->forOrderOption($notDue)->create(['delivered_at' => CarbonImmutable::now()->subDays(3)]);

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $due->refresh();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $due->option_status, '배송 행 기산 10일 → 확정');
        $this->assertSame('auto', $due->confirm_source);
        $this->assertSame(OrderStatusEnum::DELIVERED, $notDue->fresh()->option_status, '배송 행 기산 3일 → 대상 아님');
    }

    /**
     * 환불 신청(직접 환불, 진행 중) 수량이 걸린 상품은 자동 확정에서 빠지고, 같은 신청이 반려(종결)되면 다시 대상이 된다.
     *
     * @scenario case=auto_confirm_skips_pending_refund_request
     *
     * @effects auto_confirm_skips_pending_refund_request
     *
     * @return void 반환값 없음
     */
    public function test_skips_option_with_pending_refund_request(): void
    {
        [$order, $option] = $this->deliveredOrder(CarbonImmutable::now()->subDays(10));
        $refund = OrderRefund::create([
            'order_id' => $order->id,
            'refund_source_type' => RefundSourceTypeEnum::DIRECT,
            'refund_number' => 'RF-TEST-'.uniqid(),
            'refund_status' => RefundStatusEnum::REQUESTED,
            'refund_method' => RefundMethodEnum::PG,
            'refund_amount' => 0,
            'refund_points_amount' => 0,
            'refund_shipping_amount' => 0,
        ]);
        $refundOption = OrderRefundOption::create([
            'order_refund_id' => $refund->id,
            'order_id' => $order->id,
            'order_option_id' => $option->id,
            'option_status' => RefundStatusEnum::REQUESTED,
            'quantity' => 1,
            'unit_price' => 10000,
            'subtotal_amount' => 10000,
            'discount_amount' => 0,
            'refund_amount' => 0,
        ]);

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
        $this->assertSame(OrderStatusEnum::DELIVERED, $option->fresh()->option_status, '환불 신청 중이면 확정하지 않는다');

        $refund->forceFill(['refund_status' => RefundStatusEnum::REJECTED])->save();
        $refundOption->forceFill(['option_status' => RefundStatusEnum::REJECTED])->save();

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $option->fresh()->option_status, '신청이 종결되면 다시 대상');
    }

    /**
     * 주문 단위 트랜잭션 격리: 한 주문의 둘째 상품 확정이 실패하면 그 주문의 모든 상품이 되돌려지고(일부만 확정 없음)
     * 완료 알림도 없으며, 다른 주문의 확정은 그대로 진행된다.
     *
     * @scenario case=auto_confirm_order_transaction_isolation
     *
     * @effects auto_confirm_order_transaction_isolation
     *
     * @return void 반환값 없음
     */
    public function test_failure_rolls_back_only_that_order(): void
    {
        [$failing, $firstOfFailing] = $this->deliveredOrder(CarbonImmutable::now()->subDays(10));
        $secondOfFailing = OrderOption::factory()->forOrder($failing)->create([
            'quantity' => 1,
            'unit_price' => 5000,
            'subtotal_price' => 5000,
            'subtotal_paid_amount' => 5000,
            'option_status' => OrderStatusEnum::DELIVERED,
        ]);
        $secondOfFailing->forceFill(['delivered_at' => CarbonImmutable::now()->subDays(10), 'confirmed_at' => null])->save();
        [$healthy, $healthyOption] = $this->deliveredOrder(CarbonImmutable::now()->subDays(10));

        $failId = (int) $secondOfFailing->id;
        HookManager::addAction('sirsoft-ecommerce.order-option.before_confirm', function ($order, $option) use ($failId) {
            if ((int) $option->id === $failId) {
                throw new \RuntimeException('forced failure');
            }
        }, 99);
        $completed = [];
        HookManager::addAction('sirsoft-ecommerce.order.after_auto_confirm', function ($order) use (&$completed) {
            $completed[] = (int) $order->id;
        }, 99);

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();

        $firstOfFailing->refresh();
        $this->assertSame(OrderStatusEnum::DELIVERED, $firstOfFailing->option_status, '실패한 주문의 앞 상품도 되돌려진다');
        $this->assertNull($firstOfFailing->confirmed_at);
        $this->assertNull($firstOfFailing->confirm_source);
        $this->assertSame(OrderStatusEnum::DELIVERED, $secondOfFailing->fresh()->option_status);
        $this->assertSame(OrderStatusEnum::DELIVERED, $failing->fresh()->order_status);
        $this->assertSame(OrderStatusEnum::CONFIRMED, $healthyOption->fresh()->option_status, '다른 주문은 계속 확정');
        $this->assertSame([(int) $healthy->id], $completed, '완료 알림은 성공한 주문만');
    }

    /**
     * 예고 일수 0 = 예고 없음 — 확정 기간이 지난 상품이 있어도 예고 훅·예고 시각을 남기지 않는다.
     *
     * @scenario case=auto_confirm_notice_days_zero
     *
     * @effects auto_confirm_notice_days_zero
     *
     * @return void 반환값 없음
     */
    public function test_notice_days_zero_sends_nothing(): void
    {
        app(EcommerceSettingsService::class)->setSetting('order_settings.auto_confirm_notice_days', 0);
        [, $option] = $this->deliveredOrder(CarbonImmutable::now()->subDays(8));

        $notices = 0;
        HookManager::addAction('sirsoft-ecommerce.order.auto_confirm_notice', function () use (&$notices) {
            $notices++;
        }, 99);

        $this->artisan('sirsoft-ecommerce:notify-auto-confirm')->assertSuccessful();

        $this->assertSame(0, $notices);
        $this->assertNull($option->fresh()->auto_confirm_notified_at);
    }

    /**
     * 확정 시각이 이미 지난 상품에는 예고를 보내지 않고, 그런 상품이 밀려 있어도 한도를 차지하지 않는다 (7.2.3 실측 X1-D6 — 지난 날짜로 예고가 나갔다).
     *
     * @scenario case=auto_confirm_notice_skips_overdue
     *
     * @effects auto_confirm_notice_skips_overdue
     *
     * @return void 반환값 없음
     */
    public function test_notice_skips_options_already_past_the_confirm_time(): void
    {
        [, $overdue] = $this->deliveredOrder(CarbonImmutable::now()->subDays(30));
        [, $soon] = $this->deliveredOrder(CarbonImmutable::now()->subDays(6));

        $dates = [];
        HookManager::addAction('sirsoft-ecommerce.order.auto_confirm_notice', function ($order, $options, $context) use (&$dates) {
            $dates[] = $context['confirm_at'];
        }, 99);

        $this->assertSame(['orders' => 1, 'options' => 1], app(AutoPurchaseConfirmationService::class)->notify(CarbonImmutable::now()->endOfDay(), 1));

        $this->assertCount(1, $dates);
        $this->assertTrue($dates[0]->isFuture());
        $this->assertNotNull($soon->fresh()->auto_confirm_notified_at);
        $this->assertNull($overdue->fresh()->auto_confirm_notified_at);
    }

    /**
     * 예고 경계일: 기준 날짜 끝(사이트 시간대) − (N − 예고일수)×24시간 에 정확히 기산된 상품은 예고하고, 1초 늦게 기산된 상품은 예고하지 않는다.
     *
     * @scenario case=auto_confirm_notice_boundary_day
     *
     * @effects auto_confirm_notice_boundary_day
     *
     * @return void 반환값 없음
     */
    public function test_notice_boundary_day(): void
    {
        $siteTz = TimezoneHelper::getSiteTimezone();
        $date = CarbonImmutable::now($siteTz)->subDay()->format('Y-m-d');
        // N=7, 예고 2일 → 기산 + 5×24시간 ≤ 기준 날짜 끝
        $edge = CarbonImmutable::createFromFormat('!Y-m-d', $date, $siteTz)->endOfDay()->startOfSecond()->subHours(5 * 24)->setTimezone(config('app.timezone'));
        [, $onEdge] = $this->deliveredOrder($edge);
        [, $afterEdge] = $this->deliveredOrder($edge->addSecond());

        $noticed = [];
        HookManager::addAction('sirsoft-ecommerce.order.auto_confirm_notice', function ($order, $options) use (&$noticed) {
            foreach ($options as $option) {
                $noticed[] = (int) $option->id;
            }
        }, 99);

        $this->artisan('sirsoft-ecommerce:notify-auto-confirm', ['--date' => $date])->assertSuccessful();

        $this->assertSame([(int) $onEdge->id], $noticed, '경계일에 정확히 걸린 상품만 예고');
        $this->assertNotNull($onEdge->fresh()->auto_confirm_notified_at);
        $this->assertNull($afterEdge->fresh()->auto_confirm_notified_at);
    }

    /**
     * 나눠 배송완료한 같은 상품의 두 행이 합쳐지면 자동 구매확정·예고의 기산이 마지막 배송완료 시각이다 — 먼저 받은 쪽에 예고가 갔어도 예고를 다시 보낸다.
     *
     * @scenario case=auto_confirm_split_delivery_uses_last_delivered_at
     *
     * @effects auto_confirm_split_delivery_uses_last_delivered_at
     *
     * @return void 반환값 없음
     */
    public function test_split_delivery_merge_restarts_clock_at_last_delivery(): void
    {
        $now = CarbonImmutable::now();
        [$order, $option] = $this->deliveredOrder(null);
        $order->update(['order_status' => OrderStatusEnum::SHIPPING]);
        $option->forceFill(['option_status' => OrderStatusEnum::SHIPPING, 'quantity' => 2])->save();
        $service = app(OrderOptionService::class);

        $this->travelTo($now->subDays(8));
        $first = $service->changeStatusWithQuantity($option->fresh(), OrderStatusEnum::DELIVERED, 1)['split'];
        $first->forceFill(['auto_confirm_notified_at' => $now->subDays(3)])->save();

        $last = $now->subDays(2)->startOfSecond();
        $this->travelTo($last);
        $service->changeStatusWithQuantity($option->fresh(), OrderStatusEnum::DELIVERED, 1);
        $this->travelTo($now);

        $rows = OrderOption::query()->where('order_id', $order->id)->get();
        $this->assertCount(1, $rows, '두 행이 한 행으로 합쳐진다');
        $this->assertSame(2, (int) $rows[0]->quantity);
        $this->assertSame($last->timestamp, $rows[0]->delivered_at->timestamp, '기산은 마지막 배송완료');
        $this->assertNull($rows[0]->auto_confirm_notified_at, '예고는 새 확정일 기준으로 다시 보낸다');

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
        $this->assertSame(OrderStatusEnum::DELIVERED, $rows[0]->fresh()->option_status, '첫 배송완료 8일째여도 확정하지 않는다');

        $this->travelTo($last->addDays(7)->addHour());
        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $rows[0]->fresh()->option_status);
    }

    /**
     * 주문상품에 배송완료 시각이 없고 배송 행이 여러 개면 마지막 배송 행의 배송완료 시각부터 센다.
     *
     * @scenario case=auto_confirm_shipping_rows_use_last_delivered_at
     *
     * @effects auto_confirm_shipping_rows_use_last_delivered_at
     *
     * @return void 반환값 없음
     */
    public function test_basis_fallback_uses_last_shipping_row(): void
    {
        $now = CarbonImmutable::now();
        [$order, $option] = $this->deliveredOrder(null);
        foreach ([10, 2] as $days) {
            OrderShipping::factory()->create(['order_id' => $order->id, 'order_option_id' => $option->id, 'delivered_at' => $now->subDays($days)]);
        }

        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
        $this->assertSame(OrderStatusEnum::DELIVERED, $option->fresh()->option_status, '마지막 배송 행이 2일 전이라 아직 아니다');

        $this->travelTo($now->addDays(6));
        $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $option->fresh()->option_status);
    }

    /**
     * 한 번에 처리할 건수는 열린 클레임을 뺀 뒤에 센다 — 막힌 주문이 앞에 쌓여도 뒤 주문이 밀리지 않는다.
     *
     * @scenario case=auto_confirm_limit_counts_after_open_claims
     *
     * @effects auto_confirm_limit_counts_after_open_claims
     *
     * @return void 반환값 없음
     */
    public function test_limit_is_counted_after_open_claims_are_excluded(): void
    {
        $now = CarbonImmutable::now();
        $blocked = [];
        for ($i = 0; $i < 3; $i++) {
            $blocked[(int) $this->deliveredOrder($now->subDays(10))[1]->id] = 1;
        }
        $free = [(int) $this->deliveredOrder($now->subDays(9))[1]->id, (int) $this->deliveredOrder($now->subDays(9))[1]->id];
        $this->mock(ClaimQuantityGuard::class, function ($mock) use ($blocked) {
            $mock->shouldReceive('lockedQuantities')->andReturnUsing(fn (array $ids) => array_intersect_key($blocked, array_flip($ids)));
        });

        $due = app(AutoPurchaseConfirmationService::class)->dueOptions($now, 2);

        $this->assertSame($free, $due->flatten()->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
    }
}
