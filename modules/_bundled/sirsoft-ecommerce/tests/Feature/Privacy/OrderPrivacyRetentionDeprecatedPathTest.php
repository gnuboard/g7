<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Privacy;

use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderAddress;
use Modules\Sirsoft\Ecommerce\Models\OrderPayment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderPrivacyRetentionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 1.4.x 공개 계약 호환 경로 — deprecated `OrderPrivacyRetentionRepositoryInterface::anonymizeOrder()`·`purgeOrder()`.
 *
 * 번들 코드는 1.4.2 부터 `OrderPrivacyRetentionService` 가 각 전용 저장소로 처리하지만, 1.5.0 제거 전까지 외부 확장이
 * 부르던 두 메서드가 종전대로 동작하는지(같은 칸 목록 `OrderPrivacyColumns` 를 읽는지) 잠근다.
 *
 * 소유 시나리오: `order-privacy-retention`
 */
class OrderPrivacyRetentionDeprecatedPathTest extends ModuleTestCase
{
    /**
     * deprecated `anonymizeOrder()` 가 배송지 NOT NULL 칸을 치환값으로, 결제 연락처를 NULL 로 가리고 주문 메타를 남긴다.
     *
     * @return void 반환값 없음
     *
     * @scenario order_state=confirmed, toggle=on, mode=anonymize
     *
     * @effects deprecated_anonymize_order_still_masks_rows
     */
    #[Test]
    public function deprecated_anonymize_order_still_masks_address_and_payment(): void
    {
        $order = Order::factory()->confirmed()->create();
        OrderAddress::factory()->forOrder($order)->shipping()->create();
        OrderPayment::factory()->forOrder($order)->create(['buyer_name' => '홍길동', 'buyer_phone' => '010-1234-5678']);

        app(OrderPrivacyRetentionRepositoryInterface::class)->anonymizeOrder($order->id, ['marker' => 'x'], '***');

        $address = OrderAddress::query()->where('order_id', $order->id)->first();
        $this->assertSame('***', $address->recipient_name);
        $this->assertSame('***', $address->address);
        $this->assertNull($address->address_detail);

        $payment = OrderPayment::query()->where('order_id', $order->id)->first();
        $this->assertNull($payment->buyer_name);
        $this->assertNull($payment->buyer_phone);

        $this->assertSame('x', Order::withTrashed()->find($order->id)->order_meta['marker'] ?? null);
    }

    /**
     * deprecated `purgeOrder()` 가 주문과 배송지·결제 행을 지운다.
     *
     * @return void 반환값 없음
     *
     * @scenario order_state=confirmed, toggle=on, mode=delete
     *
     * @effects deprecated_purge_order_still_deletes_rows
     */
    #[Test]
    public function deprecated_purge_order_still_deletes_order_rows(): void
    {
        $order = Order::factory()->confirmed()->create();
        OrderAddress::factory()->forOrder($order)->shipping()->create();
        OrderPayment::factory()->forOrder($order)->create();

        app(OrderPrivacyRetentionRepositoryInterface::class)->purgeOrder($order->id);

        $this->assertNull(Order::withTrashed()->find($order->id));
        $this->assertSame(0, OrderAddress::query()->where('order_id', $order->id)->count());
        $this->assertSame(0, OrderPayment::query()->where('order_id', $order->id)->count());
    }
}
