<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Order;

use Illuminate\Support\Carbon;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\OrderShipping;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 구매확정 때 배송 기록을 배송완료로 올린다
 *
 * 배송중 상품을 바로 구매확정하면(관리자·회원 모두 허용된 전이) 회원 주문 상세 「배송 현황」 이 계속 「배송중」 이었다 —
 * 상태→배송 기록 대응표가 배송중·배송완료만 다뤘다. 구매확정은 받은 것을 확인한 것이므로 배송 기록을 배송완료로 올리고,
 * 완료 시각은 구매확정 시각으로 남긴다. 이미 배송완료 시각이 있으면 덮지 않는다(저장소 규칙).
 * 경로: 관리자 주문 상세 일괄 변경 · 관리자 주문 목록 일괄 변경 · 회원 구매확정(비회원 구매확정도 같은 서비스).
 */
class ConfirmMarksShippingDeliveredTest extends ModuleTestCase
{
    /**
     * 배송중 주문·상품·배송 기록을 만듭니다.
     *
     * @param  int|null  $userId  주문 회원 ID
     * @param  Carbon|null  $deliveredAt  이미 찍힌 배송완료 시각
     * @return array{0: Order, 1: OrderOption, 2: OrderShipping} 주문·상품·배송 기록
     */
    private function shippingOrder(?int $userId = null, ?Carbon $deliveredAt = null): array
    {
        $order = OrderFactory::new()->create(array_filter([
            'user_id' => $userId,
            'order_status' => OrderStatusEnum::SHIPPING,
        ], fn ($v) => $v !== null));
        $option = OrderOptionFactory::new()->forOrder($order)->create([
            'quantity' => 1,
            'option_status' => OrderStatusEnum::SHIPPING,
        ]);
        $shipping = OrderShipping::create([
            'order_id' => $order->id,
            'order_option_id' => $option->id,
            'shipping_status' => $deliveredAt ? 'delivered' : 'shipped',
            'shipping_type' => 'parcel',
            'shipping_policy_id' => 1,
            'shipped_at' => now()->subDays(2),
            'delivered_at' => $deliveredAt,
        ]);

        return [$order, $option, $shipping];
    }

    /**
     * 관리자 주문 상세 일괄 변경으로 구매확정하면 배송 기록이 배송완료가 되고 완료 시각은 확정 시각이다.
     *
     * @effects confirm_marks_shipping_delivered
     *
     * @return void 반환값 없음
     */
    public function test_admin_detail_bulk_confirm_marks_shipping_delivered(): void
    {
        Carbon::setTestNow('2026-12-19 10:00:00');
        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.update']);
        [$order, $option, $shipping] = $this->shippingOrder();

        $this->actingAs($admin)
            ->patchJson("/api/modules/sirsoft-ecommerce/admin/orders/{$order->order_number}/options/bulk-status", [
                'items' => [['option_id' => $option->id, 'quantity' => 1]],
                'status' => OrderStatusEnum::CONFIRMED->value,
            ])
            ->assertOk();

        $shipping->refresh();
        $this->assertSame('delivered', $shipping->shipping_status instanceof \BackedEnum ? $shipping->shipping_status->value : (string) $shipping->shipping_status);
        $this->assertSame('2026-12-19 10:00:00', $shipping->delivered_at?->format('Y-m-d H:i:s'));
        $this->assertSame($option->fresh()->confirmed_at?->format('Y-m-d H:i:s'), $shipping->delivered_at?->format('Y-m-d H:i:s'));
    }

    /**
     * 관리자 주문 목록 일괄 변경(주문 단위)으로 구매확정해도 같은 결과다.
     *
     * @effects confirm_marks_shipping_delivered
     *
     * @return void 반환값 없음
     */
    public function test_admin_list_bulk_confirm_marks_shipping_delivered(): void
    {
        Carbon::setTestNow('2026-12-19 11:00:00');
        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.update']);
        [$order, , $shipping] = $this->shippingOrder();

        $this->actingAs($admin)
            ->patchJson('/api/modules/sirsoft-ecommerce/admin/orders/bulk', [
                'ids' => [$order->id],
                'order_status' => OrderStatusEnum::CONFIRMED->value,
            ])
            ->assertOk();

        $shipping->refresh();
        $this->assertSame('delivered', $shipping->shipping_status instanceof \BackedEnum ? $shipping->shipping_status->value : (string) $shipping->shipping_status);
        $this->assertSame('2026-12-19 11:00:00', $shipping->delivered_at?->format('Y-m-d H:i:s'));
    }

    /**
     * 회원이 배송중 상품을 구매확정하면 배송 기록이 배송완료가 되고 완료 시각은 확정 시각이다.
     *
     * @effects confirm_marks_shipping_delivered
     *
     * @return void 반환값 없음
     */
    public function test_member_confirm_marks_shipping_delivered(): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $user = $this->createUser();
        [$order, $option, $shipping] = $this->shippingOrder($user->id);

        $this->actingAs($user)
            ->postJson("/api/modules/sirsoft-ecommerce/user/orders/{$order->id}/options/{$option->id}/confirm")
            ->assertOk();

        $shipping->refresh();
        $this->assertSame('delivered', $shipping->shipping_status instanceof \BackedEnum ? $shipping->shipping_status->value : (string) $shipping->shipping_status);
        $this->assertSame('2026-12-19 12:00:00', $shipping->delivered_at?->format('Y-m-d H:i:s'));
        $this->assertSame($option->fresh()->confirmed_at?->format('Y-m-d H:i:s'), $shipping->delivered_at?->format('Y-m-d H:i:s'));
    }

    /**
     * 이미 배송완료 시각이 있는 기록은 구매확정해도 그 시각을 덮지 않는다.
     *
     * @effects confirm_marks_shipping_delivered
     *
     * @return void 반환값 없음
     */
    public function test_member_confirm_keeps_existing_delivered_at(): void
    {
        Carbon::setTestNow('2026-12-19 13:00:00');
        $user = $this->createUser();
        [$order, $option, $shipping] = $this->shippingOrder($user->id, Carbon::parse('2026-12-17 09:30:00'));
        $option->update(['option_status' => OrderStatusEnum::DELIVERED]);

        $this->actingAs($user)
            ->postJson("/api/modules/sirsoft-ecommerce/user/orders/{$order->id}/options/{$option->id}/confirm")
            ->assertOk();

        $this->assertSame('2026-12-17 09:30:00', $shipping->fresh()->delivered_at?->format('Y-m-d H:i:s'));
    }

    /**
     * 시험 시각 고정을 풉니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
