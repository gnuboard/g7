<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout\PlacesCheckoutOrders;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 결제수단 재계산 매트릭스 — 「결제수단 4 × 조건부 할인 유무 × 생성 시 수단 불일치 = 16」(L-9·L-10).
 *
 * 40,000원 상품 1개, 골드 5% 등급 할인(조건부 = 무통장만). 주문서 PUT 으로 수단 m 을 고른 뒤, 같은 수단 또는 다른 수단
 * (m 이 무통장이면 카드, 아니면 무통장)으로 주문을 만든다. 케이스 이름 = `m|조건|생성수단`.
 */
class PaymentMethodRecalcMatrixTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    /**
     * 주문서 항목 정의 메모를 비운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->forgetCheckoutMemo();
        parent::tearDown();
    }

    /**
     * 케이스.
     *
     * @return array<string, array{0: string, 1: bool, 2: bool}> 이름 → [수단, 조건부, 불일치]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (['card', 'vbank', 'dbank', 'bank'] as $method) {
            foreach ([true, false] as $conditional) {
                foreach ([false, true] as $mismatch) {
                    $cases["{$method}|".($conditional ? 'conditional' : 'unconditional').'|'.($mismatch ? 'create_other_method' : 'create_same_method')] = [$method, $conditional, $mismatch];
                }
            }
        }

        return $cases;
    }

    /**
     * 골드 회원과 40,000원 상품 주문서를 연다.
     *
     * @param  bool  $conditional  결제수단 조건(무통장) 여부
     * @return User 회원
     */
    private function openGoldCheckout(bool $conditional): User
    {
        $this->prepareCheckout();
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => ! MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 5%'], 'discount_type' => 'rate', 'discount_value' => 5,
            'conditions' => $conditional ? ['payment_methods' => ['dbank']] : []]);
        $member = $this->createUser();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $product = ProductFactory::new()->onSale()->create(['tax_status' => 'taxable', 'selling_price' => 40000, 'list_price' => 40000, 'shipping_policy_id' => null]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true, 'is_active' => true]);
        $line = ['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1];
        TempOrder::create([
            'user_id' => $member->id, 'cart_key' => $this->cartKey, 'items' => [$line],
            'calculation_result' => ['items' => [$line + ['unit_price' => 40000, 'subtotal' => 40000, 'final_amount' => 40000]],
                'summary' => ['subtotal' => 40000, 'total_discount' => 0, 'total_shipping' => 0, 'payment_amount' => 40000, 'final_amount' => 40000]],
            'expires_at' => now()->addMinutes(30),
        ]);

        return $member;
    }

    #[DataProvider('cases')]
    /**
     * 수단 m 의 PUT 금액이 조건부면 무통장일 때만 5% 빠지고(그 밖은 40,000), 조건이 없으면 수단과 무관하게 38,000 이며
     * `payment_method_affects_price` 가 조건 유무와 같고(L-10), 주문서와 다른 수단으로 생성해 금액이 달라지면 422 `amount_changed`
     * (저장·재계산 금액 동봉, 주문 미생성)로 막히며(L-9), 금액이 같으면 `amount_changed` 로 막히지 않는지 확인한다.
     *
     * @scenario case=payment_method_recalc_matrix
     *
     * @effects payment_method_recalc_matrix
     *
     * @param  string  $method  주문서 PUT 결제수단
     * @param  bool  $conditional  결제수단 조건부 할인
     * @param  bool  $mismatch  생성 때 다른 수단
     * @return void 반환값 없음
     */
    public function test_payment_method_recalc_matrix(string $method, bool $conditional, bool $mismatch): void
    {
        $member = $this->openGoldCheckout($conditional);
        $amountOf = fn (string $m) => ! $conditional || $m === 'dbank' ? 38000 : 40000;

        $put = $this->actingAs($member, 'sanctum')->putJson(self::CHECKOUT_URL, ['payment_method' => $method], ['X-Cart-Key' => $this->cartKey])->assertOk();
        $this->assertSame($amountOf($method), (int) $put->json('data.calculation.summary.payment_amount'), 'PUT 금액');
        $this->assertSame($conditional, $put->json('data.calculation.metadata.payment_method_affects_price'), 'L-10 payment_method_affects_price');

        $createMethod = ! $mismatch ? $method : ($method === 'dbank' ? 'card' : 'dbank');
        $before = Order::query()->count();
        $response = $this->placeOrder($member, ['payment_method' => $createMethod, 'expected_total_amount' => $amountOf($method)]);

        if ($amountOf($method) !== $amountOf($createMethod)) {
            $response->assertStatus(422)->assertJsonPath('errors.code', 'amount_changed');
            $this->assertSame($amountOf($method), (int) $response->json('errors.stored_amount'));
            $this->assertSame($amountOf($createMethod), (int) $response->json('errors.recalculated_amount'));
            $this->assertSame($before, Order::query()->count(), '주문이 만들어지지 않는다');

            return;
        }

        $this->assertNotSame('amount_changed', $response->json('errors.code'), '금액이 같으면 amount_changed 로 막지 않는다 (응답 '.$response->status().')');
        if ($response->isSuccessful()) {
            $order = Order::query()->latest('id')->first();
            $this->assertEquals($amountOf($createMethod), (float) $order->total_amount);
        }
    }
}
