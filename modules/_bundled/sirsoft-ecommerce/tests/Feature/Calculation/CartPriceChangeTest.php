<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Models\Cart;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 장바구니 가격 변경 안내와 장바구니 등급 할인.
 */
class CartPriceChangeTest extends ModuleTestCase
{
    /**
     * 장바구니에 담을 때 등급 할인 뒤 단가가 기록되고, 등급 할인 규칙이 사라지면 줄마다 가격 변경(이전·현재 단가)이 안내되는지 확인한다.
     *
     * @scenario case=price_changed_after_rule_ends
     *
     * @effects cart_line_price_changed
     *
     * @return void 반환값 없음
     */
    public function test_cart_line_reports_price_change_and_member_grade_discount_applies(): void
    {
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => ! MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $product = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => 30000, 'list_price' => 30000]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        $rule = GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $member = User::factory()->create();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);

        $this->actingAs($member)->postJson('/api/modules/sirsoft-ecommerce/cart', [
            'product_id' => $product->id,
            'items' => [['product_option_id' => $option->id, 'quantity' => 1]],
        ])->assertStatus(201);
        $cart = Cart::query()->where('user_id', $member->id)->firstOrFail();
        $this->assertEquals(27000, (float) $cart->quoted_unit_price, '담을 때 등급 할인 뒤 단가를 기록한다');

        $before = $this->actingAs($member)->getJson('/api/modules/sirsoft-ecommerce/cart')->assertOk();
        $before->assertJsonPath('data.calculation.summary.payment_amount', 27000);
        $this->assertNull($before->json('data.items.0.price_changed'));

        $rule->delete();
        $after = $this->actingAs($member)->getJson('/api/modules/sirsoft-ecommerce/cart')->assertOk();
        $this->assertEquals(27000, $after->json('data.items.0.price_changed.from'));
        $this->assertEquals(30000, $after->json('data.items.0.price_changed.to'));
    }
}
