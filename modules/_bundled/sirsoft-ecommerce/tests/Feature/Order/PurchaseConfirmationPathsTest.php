<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Order;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Services\OrderService;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon\AutoIssue\Concerns\CreatesAutoIssueCoupons;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 구매확정 경로 통일 — 계획서 8절 `Feature/Order/PurchaseConfirmationPathsTest`.
 *
 * 확정 경로(회원·비회원·관리자 상품 일괄·주문 단건 수정·주문 목록 일괄변경·상태 일괄변경) 각각이
 * `confirmed_at`·`confirm_source`·`after_confirm` 1회·적립(즉시 적립 설정)·첫구매 쿠폰을 남기는지,
 * 배송완료 경로가 `delivered_at`·`order_option.after_status_change`·적립(배송완료 적립 설정)을 남기는지 잰다.
 *
 * 시나리오 매니페스트: `tests/scenarios/auto-confirm-purchases.yaml`
 */
class PurchaseConfirmationPathsTest extends ModuleTestCase
{
    use CreatesAutoIssueCoupons;

    /** 주문상품 적립 예정액 */
    private const EARN = 300;

    /**
     * 마일리지 즉시 적립(구매확정 시점, 지연 0일)을 켭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('mileage.enabled', true);
        $settings->setSetting('mileage.earn_trigger', 'confirmed');
        $settings->setSetting('mileage.earn_delay_days', 0);
        $settings->setSetting('order_settings.confirmable_statuses', ['shipping', 'delivered']);
    }

    /**
     * 주문과 주문상품 1개를 만듭니다.
     *
     * @param  User|null  $user  주문자 (null = 비회원)
     * @param  OrderStatusEnum  $status  주문·주문상품 상태
     * @return array{0: Order, 1: OrderOption} 주문·주문상품
     */
    private function orderWith(?User $user, OrderStatusEnum $status): array
    {
        $factory = Order::factory();
        $factory = $user === null ? $factory->forGuest() : $factory->forUser($user);
        $order = $factory->create([
            'order_status' => $status,
            'currency' => 'KRW',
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
            'subtotal_earned_points_amount' => self::EARN,
            'option_status' => $status,
        ]);
        $option->forceFill([
            'delivered_at' => $status === OrderStatusEnum::DELIVERED ? now()->subDay() : null,
            'confirmed_at' => null,
            'confirm_source' => null,
        ])->save();
        $order->forceFill(['confirmed_at' => null])->save();

        return [$order->fresh(), $option->fresh()];
    }

    /**
     * 훅 발화 횟수·문맥을 모읍니다.
     *
     * @param  string  $hook  훅 이름
     * @param  array<int, array<int, mixed>>  $calls  발화마다 받은 인자 (참조)
     * @return void 반환값 없음
     */
    private function record(string $hook, array &$calls): void
    {
        HookManager::addAction($hook, function (...$args) use (&$calls) {
            $calls[] = $args;
        }, 99);
    }

    /**
     * 경로 이름으로 확정을 실행합니다.
     *
     * @param  string  $path  경로 이름
     * @param  Order  $order  주문
     * @param  OrderOption  $option  주문상품
     * @param  OrderStatusEnum  $target  목표 상태 (구매확정·배송완료)
     * @return void 반환값 없음
     */
    private function runPath(string $path, Order $order, OrderOption $option, OrderStatusEnum $target): void
    {
        match ($path) {
            'member', 'guest' => app(OrderService::class)->confirmOption($order, $option),
            'admin_option_bulk' => app(OrderOptionService::class)->bulkChangeStatusWithQuantity(
                [['option_id' => $option->id, 'quantity' => (int) $option->quantity]],
                $target,
                (int) $order->id,
            ),
            'order_update' => app(OrderService::class)->update($order, ['order_status' => $target->value]),
            'order_bulk_update' => app(OrderService::class)->bulkUpdate(['ids' => [$order->id], 'order_status' => $target->value]),
            'order_bulk_status' => app(OrderService::class)->bulkUpdateStatus([$order->id], $target->value),
        };
    }

    /**
     * 구매확정 경로 6개를 준다 (경로 이름, 기대 confirm_source).
     *
     * @return array<string, array{string, string}> 경로, 기대 확정 주체
     */
    public static function confirmPaths(): array
    {
        return [
            'member' => ['member', 'user'],
            'guest' => ['guest', 'guest'],
            'admin_option_bulk' => ['admin_option_bulk', 'admin'],
            'order_update' => ['order_update', 'admin'],
            'order_bulk_update' => ['order_bulk_update', 'admin'],
            'order_bulk_status' => ['order_bulk_status', 'admin'],
        ];
    }

    /**
     * 확정 경로마다 confirmed_at·confirm_source·after_confirm 1회·적립·첫구매 쿠폰이 남는다.
     *
     * @scenario case=confirm_path_each
     *
     * @effects confirm_path_stamps_source_hook_earn_coupon
     *
     * @param  string  $path  경로 이름
     * @param  string  $expectedSource  기대 확정 주체
     * @return void 반환값 없음
     */
    #[DataProvider('confirmPaths')]
    public function test_each_confirm_path_records_time_source_hook_earn_and_coupon(string $path, string $expectedSource): void
    {
        $isGuest = $path === 'guest';
        $coupon = $this->makeAutoCoupon(CouponIssueCondition::FIRST_PURCHASE, ['first_purchase_trigger_status' => 'confirmed']);
        $member = $isGuest ? null : $this->createUser();
        [$order, $option] = $this->orderWith($member, OrderStatusEnum::DELIVERED);

        if ($path === 'member') {
            $this->actingAs($member);
        } elseif (! $isGuest) {
            $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.orders.update']));
        }

        $confirms = [];
        $this->record('sirsoft-ecommerce.order-option.after_confirm', $confirms);

        $this->runPath($path, $order, $option, OrderStatusEnum::CONFIRMED);

        $option->refresh();
        $this->assertSame(OrderStatusEnum::CONFIRMED, $option->option_status, "{$path}: 상태");
        $this->assertNotNull($option->confirmed_at, "{$path}: confirmed_at");
        $this->assertSame($expectedSource, $option->confirm_source, "{$path}: confirm_source");

        $this->assertCount(1, $confirms, "{$path}: after_confirm 1회");
        $this->assertSame($expectedSource, $confirms[0][3]['source'] ?? null, "{$path}: after_confirm 문맥 source");

        if ($isGuest) {
            // 비회원은 적립 원장·첫구매 쿠폰 대상이 아니다 (FirstPurchaseCouponIssueTest 와 같은 규칙)
            $this->assertSame(0, MileageTransaction::query()->where('order_id', $order->id)->count(), 'guest: 적립 없음');
            $this->assertSame(0, CouponIssue::query()->where('coupon_id', $coupon->id)->count(), 'guest: 쿠폰 없음');

            return;
        }

        $earned = MileageTransaction::query()
            ->where('order_option_id', $option->id)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->get();
        $this->assertCount(1, $earned, "{$path}: 적립 거래 1건");
        $this->assertEquals(self::EARN, (float) $earned->first()->amount, "{$path}: 적립액");

        $issues = CouponIssue::query()->where('coupon_id', $coupon->id)->where('user_id', $member->id)->get();
        $this->assertCount(1, $issues, "{$path}: 첫구매 쿠폰 1장");
        $this->assertSame('first_purchase', $issues->first()->auto_issue_key);
    }

    /**
     * 배송완료 경로 4개를 준다 (관리자 상품 일괄·주문 단건 수정·주문 목록 일괄변경·상태 일괄변경).
     *
     * @return array<string, array{string}> 경로
     */
    public static function deliveredPaths(): array
    {
        return [
            'admin_option_bulk' => ['admin_option_bulk'],
            'order_update' => ['order_update'],
            'order_bulk_update' => ['order_bulk_update'],
            'order_bulk_status' => ['order_bulk_status'],
        ];
    }

    /**
     * 배송완료 경로마다 delivered_at·order_option.after_status_change·배송완료 시점 적립이 남는다.
     *
     * @scenario case=delivered_path_each
     *
     * @effects delivered_path_stamps_time_hook_earn
     *
     * @param  string  $path  경로 이름
     * @return void 반환값 없음
     */
    #[DataProvider('deliveredPaths')]
    public function test_each_delivered_path_records_time_hook_and_earn(string $path): void
    {
        app(EcommerceSettingsService::class)->setSetting('mileage.earn_trigger', 'delivered');
        $member = $this->createUser();
        [$order, $option] = $this->orderWith($member, OrderStatusEnum::SHIPPING);
        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.orders.update']));

        $changes = [];
        $this->record('sirsoft-ecommerce.order_option.after_status_change', $changes);

        $this->runPath($path, $order, $option, OrderStatusEnum::DELIVERED);

        $option->refresh();
        $this->assertSame(OrderStatusEnum::DELIVERED, $option->option_status, "{$path}: 상태");
        $this->assertNotNull($option->delivered_at, "{$path}: delivered_at");

        $toDelivered = array_filter($changes, fn (array $args) => ($args[1] ?? null) === OrderStatusEnum::DELIVERED);
        $this->assertCount(1, $toDelivered, "{$path}: after_status_change(배송완료) 1회");

        $earned = MileageTransaction::query()
            ->where('order_option_id', $option->id)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->count();
        $this->assertSame(1, $earned, "{$path}: 배송완료 적립 1건");
    }

    /**
     * 이미 확정된 행을 다시 구매확정으로 지정하거나(같은 상태 재지정) 반품·교환 반려로 구매확정에 되돌려도
     * 처음 확정한 주체(고객·자동)가 남는다 — 관리자 경로가 admin 으로 덮지 않는다(주문 단위 경로의 보존 규칙과 같음).
     * 일부 수량만 되돌리는 분할 행도 원래 주체를 잇는다.
     *
     * @scenario case=confirm_path_keeps_existing_source
     *
     * @effects confirm_path_keeps_existing_source
     *
     * @return void 반환값 없음
     */
    public function test_reconfirm_and_claim_reversal_keep_existing_confirm_source(): void
    {
        $user = User::factory()->create();
        $service = app(OrderOptionService::class);

        // ① 자동 확정된 행을 관리자 상품 일괄 변경으로 다시 구매확정 지정
        [$order, $option] = $this->orderWith($user, OrderStatusEnum::CONFIRMED);
        $option->forceFill(['confirm_source' => 'auto', 'confirmed_at' => now()->subDay()])->save();
        $sources = [];
        $this->record('sirsoft-ecommerce.order-option.after_confirm', $sources);
        $this->runPath('admin_option_bulk', $order, $option->fresh(), OrderStatusEnum::CONFIRMED);
        $this->assertSame('auto', $option->fresh()->confirm_source, '같은 상태 재지정이 자동 확정 주체를 덮었다');
        foreach ($sources as $args) {
            $this->assertSame('auto', $args[3]['source'] ?? null, '확정 훅 문맥도 원래 주체를 실어야 한다');
        }

        // ② 고객이 확정한 행이 반품 진행 중 → 반려로 구매확정 복귀 (전량)
        [, $returned] = $this->orderWith($user, OrderStatusEnum::RETURN_IN_PROGRESS);
        $returned->forceFill(['confirm_source' => 'user', 'confirmed_at' => now()->subDays(2)])->save();
        $service->changeStatusWithQuantity($returned->fresh(), OrderStatusEnum::CONFIRMED, 1, []);
        $this->assertSame('user', $returned->fresh()->confirm_source, '반려 복귀가 고객 확정 주체를 덮었다');

        // ③ 같은 복귀를 일부 수량만 — 분할 행도 원래 주체를 잇는다
        [, $partial] = $this->orderWith($user, OrderStatusEnum::RETURN_IN_PROGRESS);
        $partial->forceFill(['quantity' => 3, 'confirm_source' => 'user', 'confirmed_at' => now()->subDays(2)])->save();
        $result = $service->changeStatusWithQuantity($partial->fresh(), OrderStatusEnum::CONFIRMED, 1, [], true, false);
        $this->assertNotNull($result['split'], '일부 수량 복귀는 분할 행을 만든다');
        $this->assertSame('user', $result['split']->fresh()->confirm_source, '분할 복귀 행이 고객 확정 주체를 잃었다');

        // ④ 처음 확정하는 관리자 경로는 여전히 admin
        [$fresh, $delivered] = $this->orderWith($user, OrderStatusEnum::DELIVERED);
        $this->runPath('admin_option_bulk', $fresh, $delivered, OrderStatusEnum::CONFIRMED);
        $this->assertSame('admin', $delivered->fresh()->confirm_source);
    }
}
