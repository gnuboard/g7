<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\TempOrderFactory;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\PromotionsSummary;
use Modules\Sirsoft\Ecommerce\DTO\Summary;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\CheckoutDataService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * B6(알림 배송지 변수) 테스트 (MP08 후속) + 주문서 응답에서 뺀 무료배송 안내 값
 */
class ShippingCountryNotificationAndFreeShippingTest extends ModuleTestCase
{
    /**
     * 한국과 미국으로 배송하는 상점 설정을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('shipping.available_countries', [
            ['code' => 'KR', 'name' => ['ko' => '대한민국', 'en' => 'South Korea'], 'is_active' => true],
            ['code' => 'US', 'name' => ['ko' => '미국', 'en' => 'United States'], 'is_active' => true],
        ]);
    }

    /**
     * 주문 알림 변수에 배송 국가와 우편번호가 실린다.
     *
     * @scenario actor=member, setting_location=checkout_select
     *
     * @effects notification_includes_shipping_country
     *
     * @return void 반환값 없음
     */
    public function test_b6_order_notification_includes_shipping_country_variables(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $order->addresses()->create([
            'address_type' => 'shipping',
            'orderer_name' => 'John Doe',
            'orderer_phone' => '010-1111-2222',
            'orderer_email' => 'john@example.com',
            'recipient_name' => 'John Doe',
            'recipient_phone' => '010-1111-2222',
            'recipient_country_code' => 'US',
            'zipcode' => '',
            'address' => '',
            'address_detail' => '',
            'address_line_1' => '123 Main St',
            'intl_city' => 'New York',
            'intl_postal_code' => '10001',
        ]);
        $order->load('shippingAddress');

        $listener = app(EcommerceNotificationDataListener::class);
        $result = $listener->extractData([], 'order_confirmed', [$order]);

        $data = $result['data'] ?? [];
        $this->assertSame('John Doe', $data['shipping_recipient_name']);
        $this->assertSame('US', $data['shipping_country_code']);
        // config('countries.localized_names') 에 US 가 있으면 현지화명, 없으면 코드 폴백
        $this->assertNotSame('', $data['shipping_country_name']);
        $this->assertStringContainsString('123 Main St', $data['shipping_address']);
    }

    /**
     * 주문서 응답에는 어디서도 읽지 않던 무료배송 안내 값을 싣지 않는다 (무료배송 조건은 배송정책이 정한다).
     *
     * @scenario step=upgrade
     *
     * @effects checkout_response_has_no_free_shipping_block
     *
     * @return void 반환값 없음
     */
    public function test_checkout_response_has_no_free_shipping_block(): void
    {
        $user = User::factory()->create();
        $tempOrder = TempOrderFactory::new()->forUser($user)->create();
        $calc = new OrderCalculationResult(
            items: [],
            summary: new Summary(subtotal: 30000, finalAmount: 30000),
            promotions: new PromotionsSummary,
        );

        $response = app(CheckoutDataService::class)->buildResponseData($tempOrder, $calc, $user->id);

        $this->assertArrayNotHasKey('free_shipping', $response);
        $this->assertArrayHasKey('no_earn_payment_methods', $response);
        $this->assertArrayHasKey('guest_privacy_consent', $response);
    }
}
