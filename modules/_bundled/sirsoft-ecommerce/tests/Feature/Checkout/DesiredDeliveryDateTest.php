<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문서 희망배송일 — 고를 수 있는 범위, 필수, 저장, 주문 뒤 관리자 수정
 */
class DesiredDeliveryDateTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    /**
     * 시각을 고정하고 주문서를 준비합니다 (사이트 시간대 2026-12-17 00:30 = UTC 전날 15:30).
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.default_user_timezone' => 'Asia/Seoul']);
        Carbon::setTestNow(Carbon::parse('2026-12-16 15:30:00', 'UTC'));
        $this->prepareCheckout();
    }

    /**
     * 고정한 시각과 항목 정의 메모를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->forgetCheckoutMemo();
        parent::tearDown();
    }

    /**
     * 비회원으로 희망배송일을 실어 주문합니다.
     *
     * @param  mixed  $date  희망배송일 (false 면 키를 싣지 않는다)
     * @return array{0: int, 1: string|null, 2: array} 상태 코드, 저장된 날짜, 오류
     */
    private function orderWith(mixed $date): array
    {
        $this->cartKey = 'ck_'.strtolower(Str::random(32));
        $this->openCheckout();
        $response = $this->placeOrder(null, $date === false ? [] : ['desired_delivery_date' => $date]);
        $order = $response->status() === 201 ? Order::query()->latest('id')->first() : null;

        return [$response->status(), $order?->getRawOriginal('desired_delivery_date'), $response->json('errors') ?? []];
    }

    /**
     * 기본은 꺼짐 — 요청에 실려 와도 저장하지 않고 주문서 응답에 날짜 범위가 없다.
     *
     * @scenario case=off
     *
     * @effects desired_date_ignored_when_off
     *
     * @return void 반환값 없음
     */
    public function test_off_by_default_and_ignored(): void
    {
        $this->assertSame([201, null, []], $this->orderWith('2026-12-25'));
        $this->openCheckout();
        $builtin = $this->getJson(self::CHECKOUT_URL, ['X-Cart-Key' => $this->cartKey])->json('data.order_fields.builtin.desired_delivery_date');
        $this->assertSame(['enabled' => false, 'required' => false], $builtin);
    }

    /**
     * 선택이면 비워도 되고, 범위는 양 끝을 포함하며 그 하루 밖은 거절한다. 오늘은 사이트 시간대로 센다.
     *
     * @scenario case=range
     *
     * @effects desired_date_optional_when_not_required, desired_date_range_inclusive, desired_date_uses_site_timezone, checkout_response_carries_range
     *
     * @return void 반환값 없음
     */
    public function test_range_is_inclusive_in_site_timezone(): void
    {
        $this->setCheckoutField('desired_delivery_date', true);
        $this->orderSettings(['desired_delivery_min_days' => 2, 'desired_delivery_window_days' => 3]);

        $this->openCheckout();
        $this->assertSame(
            ['enabled' => true, 'required' => false, 'min_date' => '2026-12-19', 'max_date' => '2026-12-21'],
            $this->getJson(self::CHECKOUT_URL, ['X-Cart-Key' => $this->cartKey])->json('data.order_fields.builtin.desired_delivery_date'),
        );

        $this->assertSame([201, null, []], $this->orderWith(false));
        $this->assertSame([201, null, []], $this->orderWith(''));
        foreach (['2026-12-19', '2026-12-21'] as $inside) {
            $this->assertSame([201, $inside, []], $this->orderWith($inside));
        }
        foreach (['2026-12-18', '2026-12-22', '2026/12/20', 'tomorrow'] as $outside) {
            [$status, , $errors] = $this->orderWith($outside);
            $this->assertSame(422, $status, $outside);
            $this->assertArrayHasKey('desired_delivery_date', $errors);
        }
    }

    /**
     * 최소 일수가 0 이면 오늘부터 고를 수 있고, 필수면 비울 수 없다.
     *
     * @scenario case=required
     *
     * @effects desired_date_required_when_operator_requires, zero_min_days_allows_today
     *
     * @return void 반환값 없음
     */
    public function test_required_and_zero_min_days(): void
    {
        $this->setCheckoutField('desired_delivery_date', true, true);
        $this->orderSettings(['desired_delivery_min_days' => 0, 'desired_delivery_window_days' => 1]);

        [$status, , $errors] = $this->orderWith(false);
        $this->assertSame(422, $status);
        $this->assertArrayHasKey('desired_delivery_date', $errors);
        $this->assertSame([201, '2026-12-17', []], $this->orderWith('2026-12-17'));
        $this->assertSame(422, $this->orderWith('2026-12-18')[0]);
    }

    /**
     * 관리자는 주문서 범위 밖 날짜로도 고치고 지울 수 있으며, 고친 날짜가 상세와 주문 목록에 나온다.
     *
     * @scenario case=admin_edit
     *
     * @effects admin_can_set_date_outside_range, order_response_carries_desired_date, admin_order_list_carries_desired_date
     *
     * @return void 반환값 없음
     */
    public function test_admin_can_edit_outside_range(): void
    {
        $this->setCheckoutField('desired_delivery_date', true);
        $this->orderWith('2026-12-20');
        $order = Order::query()->latest('id')->firstOrFail();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.read', 'sirsoft-ecommerce.orders.update']);
        $url = "/api/modules/sirsoft-ecommerce/admin/orders/{$order->order_number}";
        $body = [
            'recipient_name' => '김철수', 'recipient_phone' => '010-9876-5432', 'recipient_zipcode' => '12345',
            'recipient_address' => '서울시 강남구 테헤란로 123', 'recipient_detail_address' => '101동 1001호',
        ];

        $this->actingAs($admin, 'sanctum')->patchJson($url, $body + ['desired_delivery_date' => '2027-03-01'])->assertOk();
        $this->assertSame('2027-03-01', $this->actingAs($admin, 'sanctum')->getJson($url)->assertOk()->json('data.desired_delivery_date'));
        $row = collect($this->actingAs($admin, 'sanctum')->getJson('/api/modules/sirsoft-ecommerce/admin/orders?per_page=100')->assertOk()->json('data.data'))->firstWhere('order_number', $order->order_number);
        $this->assertSame('2027-03-01', $row['desired_delivery_date'], '관리자 주문 목록');

        $this->actingAs($admin, 'sanctum')->patchJson($url, $body + ['desired_delivery_date' => '3월 1일'])->assertStatus(422)->assertJsonValidationErrors(['desired_delivery_date']);
        $this->actingAs($admin, 'sanctum')->patchJson($url, $body + ['desired_delivery_date' => null])->assertOk();
        $this->assertNull($order->fresh()->desired_delivery_date);
    }

    /**
     * 관리자 주문 목록 응답은 주문서 항목 「희망배송일」을 켰는지 싣는다 — 목록 화면이 이 값으로 그 열을 올리거나 거른다.
     *
     * @scenario case=admin_list_flag
     *
     * @effects admin_order_list_reports_desired_date_enabled
     *
     * @return void 반환값 없음
     */
    public function test_admin_order_list_reports_whether_desired_date_is_enabled(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.read']);
        $list = fn () => $this->actingAs($admin, 'sanctum')->getJson('/api/modules/sirsoft-ecommerce/admin/orders')->assertOk()->json('data.desired_delivery_enabled');

        $this->assertFalse($list(), '기본은 꺼짐');
        $this->setCheckoutField('desired_delivery_date', true);
        $this->forgetCheckoutMemo();
        $this->assertTrue($list(), '켠 뒤');
    }
}
