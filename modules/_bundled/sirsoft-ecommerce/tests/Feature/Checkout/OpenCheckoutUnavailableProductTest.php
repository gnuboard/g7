<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout;

use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductSalesStatus;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문서를 연 뒤 판매를 멈춘 상품·옵션은 그 주문서로 주문되지 않는다
 */
class OpenCheckoutUnavailableProductTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    /**
     * 주문서를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareCheckout();
    }

    /**
     * 항목 정의 메모를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->forgetCheckoutMemo();
        parent::tearDown();
    }

    /**
     * 열어 둔 주문서의 상품이 판매중지·품절·출시예정·숨김으로 바뀌거나 옵션 판매를 멈추면 주문을 거절하고(판매 상태 사유),
     * 주문 행을 만들지 않는다. 다시 판매하면 같은 주문서로 주문된다.
     *
     * @scenario case=block
     *
     * @effects open_checkout_rejects_product_no_longer_on_sale, open_checkout_orders_again_after_resale
     *
     * @return void 반환값 없음
     */
    public function test_open_checkout_rejects_product_that_stopped_selling(): void
    {
        foreach ([
            'suspended' => ['product', ['sales_status' => ProductSalesStatus::SUSPENDED->value]],
            'sold_out' => ['product', ['sales_status' => ProductSalesStatus::SOLD_OUT->value]],
            'coming_soon' => ['product', ['sales_status' => ProductSalesStatus::COMING_SOON->value]],
            'hidden' => ['product', ['display_status' => ProductDisplayStatus::HIDDEN->value]],
            'option_inactive' => ['option', ['is_active' => false]],
        ] as $case => [$target, $change]) {
            $this->cartKey = 'ck_'.strtolower(Str::random(32));
            $tempOrder = $this->openCheckout();
            [$productId, $optionId] = [$tempOrder->items[0]['product_id'], $tempOrder->items[0]['product_option_id']];
            $model = $target === 'product'
                ? Product::find($productId)
                : ProductOption::find($optionId);
            $before = $model->only(array_keys($change));
            $model->forceFill($change)->save();

            $response = $this->placeOrder();
            $response->assertStatus(422);
            $this->assertSame('status', $response->json('errors.unavailable_items.0.reason'), $case);
            $this->assertSame($productId, $response->json('errors.unavailable_items.0.product_id'), $case);
            $this->assertSame(0, Order::count(), $case);

            $model->forceFill($before)->save();
            $this->assertTrue(TempOrder::whereKey($tempOrder->id)->exists(), $case.': 거절된 주문서는 남는다');
            $this->placeOrder()->assertStatus(201);
            Order::query()->delete();
        }
    }

    /**
     * 쿠폰·적립금·배송지를 바꿔 다시 계산하는 요청(PUT)도 조회(GET)와 같은 구매 불가 목록을 싣는다 — 화면이 주문서 데이터를
     * 이 응답으로 통째로 바꾸므로, 빠지면 판매중지 안내가 사라진다.
     *
     * @scenario case=block
     *
     * @effects checkout_update_carries_unavailable_items
     *
     * @return void 반환값 없음
     */
    public function test_checkout_update_response_carries_unavailable_items(): void
    {
        $tempOrder = $this->openCheckout();
        $headers = ['X-Cart-Key' => $this->cartKey];
        $this->assertSame([], $this->putJson(self::CHECKOUT_URL, ['use_points' => 0], $headers)->assertOk()->json('data.unavailable_items') ?? []);

        Product::whereKey($tempOrder->items[0]['product_id'])->update(['sales_status' => ProductSalesStatus::SUSPENDED->value]);

        $shown = $this->getJson(self::CHECKOUT_URL, $headers)->assertOk()->json('data.unavailable_items');
        $updated = $this->putJson(self::CHECKOUT_URL, ['use_points' => 0], $headers)->assertOk()->json('data.unavailable_items');
        $this->assertSame('status', $updated[0]['reason'] ?? null);
        $this->assertSame($shown, $updated);
    }
}
