<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Resources;

use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Http\Resources\OrderResource;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 주문 상세 결제정보의 할인 내역이 최종 결제금액과 맞아떨어지도록 재료를 내는지 확인한다.
 *
 * 결함(2차 브라우저 실측 D18): 배송비 쿠폰 할인(주문의 shipping_discount_amount)이 주문 리소스에 없어
 * 관리자 결제정보에 「배송비 할인」 줄을 그릴 수 없었다. 주문금액 + 배송비 − 총 할인 − 마일리지 가
 * 최종 결제금액과 달라 보였다(47,000 + 2,500 − 6,500 − 3,000 = 40,000 ≠ 37,500).
 * 시나리오 SSoT: tests/scenarios/admin-order-payment-breakdown.yaml
 */
class AdminOrderPaymentBreakdownFieldsTest extends ModuleTestCase
{
    /**
     * 주문 리소스가 배송비 할인액과 그 표기를 낸다.
     *
     * @scenario field=shipping_discount
     *
     * @effects order_resource_exposes_shipping_discount_amount
     *
     * @return void 반환값 없음
     */
    public function test_order_resource_exposes_shipping_discount_amount(): void
    {
        $order = OrderFactory::new()->create([
            'subtotal_amount' => 47000,
            'total_shipping_amount' => 2500,
            'shipping_discount_amount' => 2500,
            'total_discount_amount' => 6500,
            'total_product_coupon_discount_amount' => 2000,
            'total_order_coupon_discount_amount' => 4500,
            'total_points_used_amount' => 3000,
            'total_amount' => 37500,
            'total_paid_amount' => 37500,
        ]);

        $resource = (new OrderResource($order))->resolve();

        $this->assertArrayHasKey('shipping_discount_amount', $resource);
        $this->assertEquals(2500, $resource['shipping_discount_amount']);
        $this->assertSame('2,500원', $resource['shipping_discount_amount_formatted']);
        // 내역이 최종 결제금액과 맞아떨어진다
        $this->assertEquals(
            $resource['total_paid_amount'],
            $resource['subtotal_amount'] + $resource['total_shipping_amount'] - $resource['shipping_discount_amount']
                - $resource['total_discount_amount'] - $resource['total_points_used_amount'],
        );
    }

    /**
     * 배송비 할인이 없는 주문은 0 을 낸다(화면은 0 이면 줄을 그리지 않는다).
     *
     * @scenario field=shipping_discount_zero
     *
     * @effects order_resource_shipping_discount_zero_when_none
     *
     * @return void 반환값 없음
     */
    public function test_order_resource_shipping_discount_zero_when_none(): void
    {
        $order = OrderFactory::new()->create(['shipping_discount_amount' => 0]);

        $resource = (new OrderResource($order))->resolve();

        $this->assertEquals(0, $resource['shipping_discount_amount']);
    }
}
