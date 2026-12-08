<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Orders;

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Jobs\DispatchHookListenerJob;
use App\Listeners\NotificationHookListener;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GenericNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderPaymentFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Listeners\IssueCashReceiptOnDepositListener;
use Modules\Sirsoft\Ecommerce\Listeners\OrderStatusNotificationListener;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Tests\Helpers\MocksChannelReadiness;

/**
 * 주문 상태 전이 훅 우회 경로 연결 테스트 (1.4.2)
 *
 * - 결제 완료(PG·무통장·0원)도 `order.after_status_change(→ payment_complete, context: notified)` 를 내되, 알림은 `after_confirm`
 *   한 번뿐이다(상태 알림 매핑 리스너가 notified 를 보고 건너뛴다).
 * - 결제 실패·전체 취소도 `after_status_change(→ cancelled)` 를 낸다.
 * - 관리자가 결제완료로 옮기면 `order.after_payment_complete` 를 내 현금영수증 자동 발급 리스너가 실린다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/order-status-transition-hooks.yaml
 */
class OrderStatusTransitionHookTest extends ModuleTestCase
{
    use MocksChannelReadiness;

    /**
     * 잡은 훅 — 훅 이름 => 인자 목록
     *
     * @var array<string, array<int, array<int, mixed>>>
     */
    private array $fired = [];

    /**
     * 잡을 훅 이름
     */
    private const HOOKS = [
        'sirsoft-ecommerce.order.after_status_change',
        'sirsoft-ecommerce.order.after_confirm',
        'sirsoft-ecommerce.order.after_payment_complete',
        'sirsoft-ecommerce.order.payment_failed',
    ];

    /**
     * 상태 알림 리스너를 붙이고 훅 발화를 기록합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        HookListenerRegistrar::register(OrderStatusNotificationListener::class, 'sirsoft-ecommerce');
        foreach (self::HOOKS as $hook) {
            HookManager::addAction($hook, function (...$args) use ($hook) {
                $this->fired[$hook][] = $args;
            }, 1);
        }
    }

    /**
     * 결제 레코드와 옵션 하나를 갖춘 주문을 만듭니다.
     *
     * @param  OrderStatusEnum  $status  주문 상태
     * @param  bool  $withPayment  결제 행을 만들지 (결제 실패·미입금 취소는 결제 행 없이)
     * @return Order 주문
     */
    private function makeOrder(OrderStatusEnum $status, bool $withPayment = true): Order
    {
        $order = OrderFactory::new()->create(['order_status' => $status, 'total_paid_amount' => 0, 'total_due_amount' => 10000]);
        if ($withPayment) {
            OrderPaymentFactory::new()->forOrder($order)->create();
        }
        OrderOptionFactory::new()->forOrder($order)->create(['quantity' => 1, 'option_status' => $status]);

        return $order->fresh(['options', 'payment']);
    }

    /**
     * 결제 완료 경로 — 상태 전이 훅이 notified 문맥으로 나고, 결제완료 알림(after_confirm)은 한 번뿐이다.
     *
     * @scenario path=payment_complete
     *
     * @effects payment_complete_fires_status_change_with_notified_once
     *
     * @return void 반환값 없음
     */
    public function test_payment_complete_fires_status_change_without_double_notification(): void
    {
        $order = $this->makeOrder(OrderStatusEnum::PENDING_PAYMENT);

        app(OrderProcessingService::class)->completePayment($order, ['transaction_id' => 'T-1']);

        $changes = $this->fired['sirsoft-ecommerce.order.after_status_change'] ?? [];
        $this->assertCount(1, $changes);
        $this->assertSame(OrderStatusEnum::PENDING_PAYMENT->value, $changes[0][1]);
        $this->assertSame(OrderStatusEnum::PAYMENT_COMPLETE->value, $changes[0][2]);
        $this->assertSame(['notified' => true], $changes[0][3]);
        $this->assertCount(1, $this->fired['sirsoft-ecommerce.order.after_confirm'] ?? [], '결제완료 알림은 한 번');
    }

    /**
     * 결제 완료 경로 — 실제 알림 정의(고객 결제완료·운영자 새 주문)로 보내면 고객과 운영자가 채널마다 알림을 한 건씩만 받는다.
     * 상태 전이 훅이 notified 문맥으로 나므로 상태 알림 매핑이 결제완료 알림을 한 번 더 보내지 않는다.
     *
     * @scenario path=payment_complete
     *
     * @effects payment_complete_fires_status_change_with_notified_once
     *
     * @return void 반환값 없음
     */
    public function test_payment_complete_sends_one_notification_each_to_customer_and_staff(): void
    {
        Notification::fake();
        $this->mockAllChannelsReady();
        HookListenerRegistrar::register(EcommerceNotificationDataListener::class, 'sirsoft-ecommerce');

        $definitions = collect(app(Module::class)->getNotificationDefinitions())->keyBy('type');
        $helper = app(NotificationSyncHelper::class);
        $channelsByType = [];
        foreach (['order_confirmed', 'new_order_admin'] as $type) {
            $data = $definitions[$type] + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-ecommerce'];
            $definition = $helper->syncDefinition($data);
            foreach ($data['templates'] as $template) {
                $helper->syncTemplate($definition->id, $template);
            }
            $channelsByType[$type] = $definition->templates()->where('is_active', true)->pluck('channel')->sort()->values()->all();
        }
        $this->assertNotSame([], $channelsByType['order_confirmed'], '고객 결제완료 알림의 활성 채널이 있어야 시험이 성립한다');
        $this->assertNotSame([], $channelsByType['new_order_admin'], '운영자 새 주문 알림의 활성 채널이 있어야 시험이 성립한다');
        app(NotificationHookListener::class)->registerDynamicHooks();

        $customer = User::factory()->create();
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::firstOrCreate(['identifier' => 'admin'], ['name' => ['ko' => '관리자', 'en' => 'Admin']])->id);

        $order = $this->makeOrder(OrderStatusEnum::PENDING_PAYMENT);
        $order->forceFill(['user_id' => $customer->id])->save();

        app(OrderProcessingService::class)->completePayment($order->fresh(['options', 'payment']), ['transaction_id' => 'T-2']);

        $this->assertSame($channelsByType['order_confirmed'], $this->sentChannels($customer), '고객: 결제완료 알림이 채널마다 한 건');
        $this->assertSame($channelsByType['new_order_admin'], $this->sentChannels($staff), '운영자: 새 주문 알림이 채널마다 한 건');
    }

    /**
     * 회원이 받은 알림의 채널 목록을 정렬해 돌려줍니다 (같은 채널로 두 번 받으면 두 번 실린다).
     *
     * @param  User  $user  회원
     * @return array<int, string> 채널 목록
     */
    private function sentChannels(User $user): array
    {
        $channels = [];
        foreach (Notification::sent($user, GenericNotification::class) as $notification) {
            $channels[] = (string) (new \ReflectionProperty(GenericNotification::class, 'channel'))->getValue($notification);
        }
        sort($channels);

        return $channels;
    }

    /**
     * 결제 실패 — 취소로의 상태 전이 훅이 payment_failed 앞에 한 번 난다.
     *
     * @scenario path=payment_failed
     *
     * @effects payment_failed_fires_status_change_to_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_payment_failure_fires_status_change_to_cancelled(): void
    {
        $order = $this->makeOrder(OrderStatusEnum::PENDING_ORDER, withPayment: false);

        app(OrderProcessingService::class)->failPayment($order, 'USER_CANCEL', '결제창 닫힘');

        $changes = $this->fired['sirsoft-ecommerce.order.after_status_change'] ?? [];
        $this->assertCount(1, $changes);
        $this->assertSame(OrderStatusEnum::PENDING_ORDER->value, $changes[0][1]);
        $this->assertSame(OrderStatusEnum::CANCELLED->value, $changes[0][2]);
        $this->assertCount(1, $this->fired['sirsoft-ecommerce.order.payment_failed'] ?? []);
    }

    /**
     * 전체 취소 — after_cancel 뒤에 취소로의 상태 전이 훅이 한 번 난다.
     *
     * @scenario path=full_cancel
     *
     * @effects full_cancel_fires_status_change_to_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_full_cancel_fires_status_change_to_cancelled(): void
    {
        $order = $this->makeOrder(OrderStatusEnum::PENDING_PAYMENT, withPayment: false);

        app(OrderCancellationService::class)->cancelOrder($order, '단순 변심');

        $changes = array_values(array_filter(
            $this->fired['sirsoft-ecommerce.order.after_status_change'] ?? [],
            fn (array $args) => ($args[2] ?? null) === OrderStatusEnum::CANCELLED->value
        ));
        $this->assertCount(1, $changes);
        $this->assertSame(OrderStatusEnum::PENDING_PAYMENT->value, $changes[0][1]);
    }

    /**
     * 관리자 결제완료 전이 — after_payment_complete 가 주문마다 한 번 나고, 현금영수증 자동 발급 리스너가 큐에 실린다.
     *
     * @scenario path=admin_payment_complete
     *
     * @effects admin_payment_complete_fires_payment_complete_and_cash_receipt_job
     *
     * @return void 반환값 없음
     */
    public function test_admin_payment_complete_fires_payment_complete_hook(): void
    {
        Queue::fake();
        HookListenerRegistrar::register(IssueCashReceiptOnDepositListener::class, 'sirsoft-ecommerce');
        $order = $this->makeOrder(OrderStatusEnum::PENDING_PAYMENT);

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.orders.update']))
            ->patchJson('/api/modules/sirsoft-ecommerce/admin/orders/bulk', [
                'ids' => [$order->id],
                'order_status' => 'payment_complete',
            ])
            ->assertOk();

        $payment = $this->fired['sirsoft-ecommerce.order.after_payment_complete'] ?? [];
        $this->assertCount(1, $payment);
        $this->assertSame((int) $order->id, (int) $payment[0][0]->id);
        $this->assertSame(OrderStatusEnum::PENDING_PAYMENT->value, $payment[0][1]['order_status'] ?? null, '두 번째 인자는 전이 전 스냅샷');

        Queue::assertPushed(DispatchHookListenerJob::class, fn (DispatchHookListenerJob $job) => $job->listenerClass === IssueCashReceiptOnDepositListener::class);
        $this->assertCount(
            1,
            Queue::pushed(DispatchHookListenerJob::class, fn (DispatchHookListenerJob $job) => $job->listenerClass === IssueCashReceiptOnDepositListener::class),
            '현금영수증 자동 발급 리스너 큐 잡은 1개'
        );

        // 결제완료가 아닌 전이(결제완료 → 상품준비중)에서는 결제완료 훅이 다시 나지 않는다
        $this->fired = [];
        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.orders.update']))
            ->patchJson('/api/modules/sirsoft-ecommerce/admin/orders/bulk', [
                'ids' => [$order->id],
                'order_status' => 'preparing',
            ])
            ->assertOk();

        $this->assertSame(OrderStatusEnum::PREPARING, $order->fresh()->order_status);
        $this->assertSame([], $this->fired['sirsoft-ecommerce.order.after_payment_complete'] ?? [], '결제완료가 아닌 전이는 결제완료 훅을 내지 않는다');
    }
}
