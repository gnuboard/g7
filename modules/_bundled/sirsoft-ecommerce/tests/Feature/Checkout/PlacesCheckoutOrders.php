<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout;

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Fields\FieldSetRegistry;
use App\Models\FieldDefinition;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Enums\PaymentMethodEnum;
use Modules\Sirsoft\Ecommerce\Fields\OrderContactFields;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;

/**
 * 주문서를 열고 무통장 주문을 만드는 시험 공용 준비물
 */
trait PlacesCheckoutOrders
{
    protected const CHECKOUT_URL = '/api/modules/sirsoft-ecommerce/checkout';

    protected const ORDERS_URL = '/api/modules/sirsoft-ecommerce/user/orders';

    protected string $cartKey;

    /**
     * 기본 역할과 주문서 항목 선언을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function prepareCheckout(): void
    {
        $this->createDefaultRoles();
        app(FieldSetRegistry::class)->flush();
        $this->syncMemberFieldDeclarations();
        $this->cartKey = 'ck_'.strtolower(Str::random(32));
    }

    /**
     * 항목 정의 메모를 비웁니다 (롤백된 행이 다음 시험에 남지 않게).
     *
     * @return void 반환값 없음
     */
    protected function forgetCheckoutMemo(): void
    {
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();
        app(FieldSetRegistry::class)->flush();
    }

    /**
     * 주문설정 값을 저장합니다.
     *
     * @param  array<string, mixed>  $values  키 => 값
     * @return void 반환값 없음
     */
    protected function orderSettings(array $values): void
    {
        foreach ($values as $key => $value) {
            app(EcommerceSettingsService::class)->setSetting('order_settings.'.$key, $value);
        }
    }

    /**
     * 주문서 항목의 사용과 필수를 운영자가 바꾼 것처럼 고칩니다.
     *
     * @param  string  $key  항목 키
     * @param  bool  $enabled  사용
     * @param  bool  $required  필수
     * @return void 반환값 없음
     */
    protected function setCheckoutField(string $key, bool $enabled, bool $required = false): void
    {
        FieldDefinition::where('field_set', OrderContactFields::SET)->where('key', $key)->update(compact('enabled', 'required'));
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();
    }

    /**
     * 판매가 15,000원 상품 하나가 담긴 임시 주문을 만듭니다.
     *
     * @param  User|null  $user  회원 (비회원이면 null)
     * @return TempOrder 임시 주문
     */
    protected function openCheckout(?User $user = null): TempOrder
    {
        $product = Product::factory()->onSale()->create(['list_price' => 15000, 'selling_price' => 15000, 'shipping_policy_id' => null]);
        $option = ProductOption::factory()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 50, 'is_active' => true]);
        $line = ['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1];

        return TempOrder::create([
            'user_id' => $user?->id,
            'cart_key' => $this->cartKey,
            'items' => [$line],
            'calculation_result' => [
                'items' => [$line + ['unit_price' => 15000, 'subtotal' => 15000, 'final_amount' => 15000]],
                'summary' => ['subtotal' => 15000, 'total_discount' => 0, 'total_shipping' => 0, 'payment_amount' => 15000, 'final_amount' => 15000],
            ],
            'expires_at' => now()->addMinutes(30),
        ]);
    }

    /**
     * 열어 둔 주문서로 주문을 만듭니다.
     *
     * @param  User|null  $user  회원 (비회원이면 null)
     * @param  array<string, mixed>  $overrides  덮어쓸 요청 값
     * @return TestResponse 응답
     */
    protected function placeOrder(?User $user = null, array $overrides = []): TestResponse
    {
        if ($user !== null) {
            $this->actingAs($user, 'sanctum');
        }

        $this->registerDepositAccount();

        return $this->postJson(self::ORDERS_URL, array_merge([
            'orderer' => ['name' => '홍길동', 'phone' => '010-1234-5678', 'email' => 'buyer@example.test'],
            'shipping' => [
                'recipient_name' => '김철수', 'recipient_phone' => '010-9876-5432', 'country_code' => 'KR',
                'zipcode' => '12345', 'address' => '서울시 강남구 테헤란로 123', 'address_detail' => '101동 1001호',
            ],
            'payment_method' => PaymentMethodEnum::DBANK->value,
            'expected_total_amount' => 15000,
            'depositor_name' => '홍길동',
            'dbank' => ['bank_code' => 'KB', 'bank_name' => '국민은행', 'account_number' => '123-456-789012', 'account_holder' => '주식회사 테스트'],
        ], $user === null ? ['guest_lookup_password' => 'guest1234', 'guest_lookup_password_confirmation' => 'guest1234'] : [], $overrides), [
            'X-Cart-Key' => $this->cartKey, 'Accept-Language' => 'ko',
        ]);
    }
}
