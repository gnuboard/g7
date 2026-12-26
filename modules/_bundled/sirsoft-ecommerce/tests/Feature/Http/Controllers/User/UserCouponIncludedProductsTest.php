<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\User;

use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon\AutoIssue\Concerns\CreatesAutoIssueCoupons;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 쿠폰함의 적용 상품 이름·개수가 숨김·판매중지 상품을 빼는지
 *
 * 쿠폰 적용·할인 계산은 바꾸지 않는다 — 표시 이름과 개수만 거른다.
 *
 * @scenario-manifest tests/scenarios/listable-scope.yaml
 */
class UserCouponIncludedProductsTest extends ModuleTestCase
{
    use CreatesAutoIssueCoupons;

    /**
     * 적용 상품 이름과 개수에서 숨김·판매중지가 빠진다
     *
     * @scenario surface=coupon_box
     *
     * @effects coupon_box_names_exclude_unlisted
     *
     * @return void 반환값 없음
     */
    public function test_included_names_exclude_hidden_and_suspended(): void
    {
        $user = $this->createUser();
        $coupon = $this->makeDownloadCoupon(['target_scope' => CouponTargetScope::PRODUCTS]);
        $listed = Product::factory()->onSale()->create(['name' => ['ko' => '보이는 상품', 'en' => 'Listed']]);
        $suspended = Product::factory()->suspended()->create(['name' => ['ko' => '판매중지 상품', 'en' => 'Suspended']]);
        $hidden = Product::factory()->hidden()->create(['name' => ['ko' => '숨긴 상품', 'en' => 'Hidden']]);
        $coupon->includedProducts()->attach([$listed->id, $suspended->id, $hidden->id]);

        CouponIssue::query()->create([
            'coupon_id' => $coupon->id,
            'user_id' => $user->id,
            'coupon_code' => 'DL-'.uniqid(),
            'status' => 'available',
            'issued_at' => now(),
            'expired_at' => now()->addDays(5),
        ]);

        $block = $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/user/coupons')
            ->assertOk()->json('data.coupons.data.0.coupon');

        $this->assertSame([$listed->getLocalizedName()], $block['included_product_names']);
        $this->assertSame(1, $block['included_product_count']);
    }
}
