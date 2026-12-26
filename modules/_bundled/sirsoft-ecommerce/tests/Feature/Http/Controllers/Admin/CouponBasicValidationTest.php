<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 쿠폰 기본정보 검증 — 최소주문금액 빈값 정규화 (A14 §1-b)
 *
 * min_order_amount/discount_max_amount/total_quantity 를 빈 문자열로 저장 시
 * cast 오류(NOT NULL 제약/500) 없이 정상 저장되는지 검증합니다. min_order_amount 는
 * NOT NULL default 0 컬럼이라 빈값 → 0("최소금액 없음") 정규화, discount_max_amount/
 * total_quantity 는 nullable 이라 빈값 → null 정규화입니다.
 */
class CouponBasicValidationTest extends ModuleTestCase
{
    protected User $adminUser;

    /**
     * 쿠폰 권한을 가진 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('ko');

        $this->adminUser = $this->createAdminUser([
            'sirsoft-ecommerce.promotion-coupon.read',
            'sirsoft-ecommerce.promotion-coupon.create',
            'sirsoft-ecommerce.promotion-coupon.update',
        ]);
    }

    /**
     * 쿠폰 생성 시 필요한 기본 데이터
     *
     * @param  array<string, mixed>  $overrides  오버라이드할 속성
     * @return array<string, mixed> 쿠폰 생성 요청 값
     */
    private function validCouponData(array $overrides = []): array
    {
        return array_merge([
            'name' => ['ko' => '테스트 쿠폰', 'en' => 'Test Coupon'],
            'description' => ['ko' => '테스트 설명', 'en' => 'Test description'],
            'target_type' => CouponTargetType::PRODUCT_AMOUNT->value,
            'discount_type' => CouponDiscountType::FIXED->value,
            'discount_value' => 1000,
            'min_order_amount' => 5000,
            'issue_method' => CouponIssueMethod::DIRECT->value,
            'issue_condition' => CouponIssueCondition::MANUAL->value,
            'issue_status' => CouponIssueStatus::ISSUING->value,
            'per_user_limit' => 0,
            'valid_type' => 'period',
            'valid_from' => now()->format('Y-m-d'),
            'valid_to' => now()->addMonth()->format('Y-m-d'),
            'is_combinable' => true,
            'target_scope' => CouponTargetScope::ALL->value,
        ], $overrides);
    }

    /**
     * 생성: 최소주문금액 빈 문자열 → 저장 오류 없이 0 정규화 (NOT NULL default 0 컬럼)
     *
     * @scenario min_order_amount=empty, request=store
     *
     * @effects empty_min_order_no_500_saves_null
     *
     * @return void 반환값 없음
     */
    public function test_store_empty_min_order_amount_normalizes_to_zero(): void
    {
        $data = $this->validCouponData([
            'min_order_amount' => '',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/promotion-coupons', $data);

        $response->assertStatus(201);

        $coupon = Coupon::find($response->json('data.id'));
        $this->assertEquals(0, $coupon->min_order_amount);
    }

    /**
     * 생성: 최소주문금액 null → 0 정규화 (NOT NULL default 0)
     *
     * @scenario min_order_amount=null, request=store
     *
     * @effects empty_min_order_no_500_saves_null
     *
     * @return void 반환값 없음
     */
    public function test_store_null_min_order_amount_is_valid(): void
    {
        $data = $this->validCouponData([
            'min_order_amount' => null,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/promotion-coupons', $data);

        $response->assertStatus(201);
        $this->assertEquals(0, Coupon::find($response->json('data.id'))->min_order_amount);
    }

    /**
     * 생성: discount_max_amount/total_quantity 빈 문자열 → null 정규화 (회귀 방지)
     *
     * @scenario min_order_amount=empty, request=store
     *
     * @effects empty_min_order_no_500_saves_null
     *
     * @return void 반환값 없음
     */
    public function test_store_empty_nullable_numerics_normalize_to_null(): void
    {
        $data = $this->validCouponData([
            'discount_max_amount' => '',
            'total_quantity' => '',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/promotion-coupons', $data);

        $response->assertStatus(201);

        $coupon = Coupon::find($response->json('data.id'));
        $this->assertNull($coupon->discount_max_amount);
        $this->assertNull($coupon->total_quantity);
    }

    /**
     * 최대 할인액 0 은 무제한이므로 생성·수정 모두 빈칸으로 저장한다.
     *
     * @scenario max_discount_amount=zero, request=store
     * @scenario max_discount_amount=zero, request=update
     *
     * @effects zero_max_discount_is_saved_as_unlimited
     *
     * @return void 반환값 없음
     */
    public function test_zero_max_discount_is_saved_as_unlimited(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/promotion-coupons';

        $created = $this->actingAs($this->adminUser)->postJson($url, $this->validCouponData(['discount_max_amount' => 0]));
        $created->assertStatus(201);
        $coupon = Coupon::findOrFail($created->json('data.id'));
        $this->assertNull($coupon->discount_max_amount);

        $coupon->update(['discount_max_amount' => 3000]);
        $this->actingAs($this->adminUser)
            ->putJson($url.'/'.$coupon->id, $this->validCouponData(['discount_max_amount' => '0']))
            ->assertOk();
        $this->assertNull($coupon->fresh()->discount_max_amount);
    }

    /**
     * 생성: 정상 입력 비파괴 (min_order_amount=5000 유지)
     *
     * @scenario min_order_amount=5000, request=store
     *
     * @effects valid_input_preserved
     *
     * @return void 반환값 없음
     */
    public function test_store_valid_min_order_amount_preserved(): void
    {
        $data = $this->validCouponData([
            'min_order_amount' => 5000,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/promotion-coupons', $data);

        $response->assertStatus(201);
        $this->assertEquals(5000, Coupon::find($response->json('data.id'))->min_order_amount);
    }

    /**
     * 수정: 최소주문금액 빈 문자열 → 저장 오류 없이 0 정규화
     *
     * @scenario min_order_amount=empty, request=update
     *
     * @effects empty_min_order_no_500_saves_null
     *
     * @return void 반환값 없음
     */
    public function test_update_empty_min_order_amount_normalizes_to_zero(): void
    {
        $createResponse = $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/promotion-coupons', $this->validCouponData());
        $createResponse->assertStatus(201);
        $couponId = $createResponse->json('data.id');

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/modules/sirsoft-ecommerce/admin/promotion-coupons/{$couponId}", [
                'min_order_amount' => '',
                'per_user_limit' => 0,
            ]);

        $response->assertStatus(200);
        $this->assertEquals(0, Coupon::find($couponId)->min_order_amount);
    }

    /**
     * 공통 조건의 주문 1건·회원 월 최대 할인액 0 은 생성·수정 모두 빈칸(무제한)으로 저장된다 (Q9).
     *
     * @scenario condition_cap=zero, request=store
     *
     * @effects zero_condition_cap_is_saved_as_unlimited
     *
     * @return void 반환값 없음
     */
    public function test_zero_condition_caps_are_saved_as_unlimited(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/promotion-coupons';
        $caps = ['max_discount_per_order' => 0, 'max_discount_per_member_month' => '0'];

        $created = $this->actingAs($this->adminUser)->postJson($url, $this->validCouponData(['conditions' => $caps + ['min_quantity' => 2]]));
        $created->assertStatus(201);
        $coupon = Coupon::findOrFail($created->json('data.id'));
        $this->assertNull($coupon->conditions['max_discount_per_order'] ?? null);
        $this->assertNull($coupon->conditions['max_discount_per_member_month'] ?? null);
        $this->assertSame(2, (int) $coupon->conditions['min_quantity'], '다른 조건은 그대로');

        $coupon->update(['conditions' => ['max_discount_per_order' => 3000]]);
        $this->actingAs($this->adminUser)->putJson($url.'/'.$coupon->id, $this->validCouponData(['conditions' => $caps]))->assertOk();
        $this->assertNull($coupon->fresh()->conditions['max_discount_per_order'] ?? null);
        $this->assertNull($coupon->fresh()->conditions['max_discount_per_member_month'] ?? null);
    }

    /**
     * 숫자 칸의 오류 문구에 영문 항목 이름이 아니라 화면과 같은 칸 이름이 나온다 (생성·수정).
     *
     * @scenario numeric_error=below_min, request=store
     * @scenario numeric_error=below_min, request=update
     *
     * @effects numeric_errors_use_localized_field_names
     *
     * @return void 반환값 없음
     */
    public function test_numeric_errors_use_localized_field_names(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/promotion-coupons';
        $this->withHeader('Accept-Language', 'ko');
        $created = $this->actingAs($this->adminUser)->postJson($url, $this->validCouponData())->assertStatus(201);

        foreach (['postJson' => $url, 'putJson' => $url.'/'.$created->json('data.id')] as $call => $path) {
            $errors = $this->actingAs($this->adminUser)->{$call}($path, $this->validCouponData(['total_quantity' => -1, 'min_order_amount' => -1]))
                ->assertStatus(422)
                ->json('errors');

            $this->assertStringContainsString('발급수량', $errors['total_quantity'][0], $call);
            $this->assertStringContainsString('최소주문금액', $errors['min_order_amount'][0], $call);
        }
    }
}
