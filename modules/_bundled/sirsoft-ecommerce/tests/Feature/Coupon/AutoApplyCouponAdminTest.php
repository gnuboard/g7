<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon;

use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 자동 적용·등급 쿠폰 관리 검증.
 */
class AutoApplyCouponAdminTest extends ModuleTestCase
{
    private const URL = '/api/modules/sirsoft-ecommerce/admin/promotion-coupons';

    /**
     * 기본 입력.
     *
     * @param  array<string, mixed>  $overrides  덮을 값
     * @return array<string, mixed> 입력
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => ['ko' => '자동 적용 쿠폰', 'en' => 'Auto apply'],
            'target_type' => 'order_amount',
            'discount_type' => 'fixed',
            'discount_value' => 1000,
            'min_order_amount' => 0,
            'issue_method' => 'auto_apply',
            'issue_condition' => 'manual',
            'issue_status' => 'issuing',
            'per_user_limit' => 1,
            'valid_type' => 'period',
            'issue_from' => now()->toDateString(),
            'issue_to' => now()->addMonth()->toDateString(),
            'is_combinable' => false,
            'target_scope' => 'all',
        ], $overrides);
    }

    /**
     * 자동 적용 쿠폰은 자동 적용 권한이 있어야 만들 수 있고, 대상 등급·판매가 할인 상품 허용 여부와 적용 기간 기준 유효기간이 저장되는지 확인한다.
     *
     * @scenario case=auto_apply_needs_permission_and_saves_target_grades
     *
     * @effects auto_apply_needs_permission_and_saves_target_grades
     *
     * @return void 반환값 없음
     */
    public function test_auto_apply_needs_permission_and_saves_target_grades(): void
    {
        $base = ['sirsoft-ecommerce.promotion-coupon.read', 'sirsoft-ecommerce.promotion-coupon.create'];
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 2]);

        $this->actingAs($this->createAdminUser($base))->postJson(self::URL, $this->payload())
            ->assertStatus(422)->assertJsonValidationErrors(['issue_method']);

        $this->actingAs($this->createAdminUser([...$base, 'sirsoft-ecommerce.promotion-coupon.auto-apply']))
            ->postJson(self::URL, $this->payload(['target_grade_ids' => [$gold->id], 'allow_on_sale_discounted' => 'false']))
            ->assertCreated();

        $coupon = Coupon::latest('id')->first();
        $this->assertSame([$gold->id], $coupon->target_grade_ids);
        $this->assertFalse($coupon->allow_on_sale_discounted);
        $this->assertNotNull($coupon->valid_from, '유효기간은 적용 기간으로 채운다');
    }

    /**
     * 등급 정기 발급 쿠폰은 발급 주기 없이는 검증에 걸리고, 주기를 넣으면 만들어지는지 확인한다.
     *
     * @scenario case=grade_periodic_coupon_requires_cycle
     *
     * @effects grade_periodic_coupon_requires_cycle
     *
     * @return void 반환값 없음
     */
    public function test_grade_periodic_coupon_requires_cycle(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.promotion-coupon.read', 'sirsoft-ecommerce.promotion-coupon.create']);
        $periodic = [
            'issue_method' => 'auto', 'issue_condition' => 'grade_periodic', 'per_user_limit' => 0,
            'valid_type' => 'days_from_issue', 'valid_days' => 30,
        ];

        $this->actingAs($admin)->postJson(self::URL, $this->payload($periodic))
            ->assertStatus(422)->assertJsonValidationErrors(['periodic_cycle']);
        $this->actingAs($admin)->postJson(self::URL, $this->payload($periodic + ['periodic_cycle' => ['type' => 'monthly_day', 'day' => 1]]))
            ->assertCreated();
    }
}
