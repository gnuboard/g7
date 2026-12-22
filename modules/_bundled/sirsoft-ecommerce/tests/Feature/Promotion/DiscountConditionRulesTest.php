<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Promotion;

use Illuminate\Support\Facades\Validator;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreCouponRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreExhibitionRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreMemberGradeRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreTimeSaleRequest;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Rules\DiscountConditionRules;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 공통 조건 저장 검증 묶음 `DiscountConditionRules::rules(prefix)` 와 등급 상시할인 율 상한.
 */
class DiscountConditionRulesTest extends ModuleTestCase
{
    /**
     * 타임세일·기획전 할인(기본·묶음)·쿠폰·등급 상시할인 Request 가 같은 공통 조건 묶음을 쓰고, 묶음이 없는 ID·날짜가 아닌 기간·
     * 모르는 기기·카탈로그에 없는 결제수단·틀린 시각 형식을 거르는지 확인한다(A-05).
     *
     * @scenario case=discount_condition_rules_shared_by_four_requests
     *
     * @effects discount_condition_rules_shared_by_four_requests
     *
     * @return void 반환값 없음
     */
    public function test_shared_rules_reject_malformed_conditions(): void
    {
        $requests = [
            'conditions' => new StoreTimeSaleRequest,
            'discount.conditions' => new StoreExhibitionRequest,
            'sections.*.discount.conditions' => new StoreExhibitionRequest,
            'discount_rules.*.conditions' => new StoreMemberGradeRequest,
        ];
        foreach ($requests as $prefix => $request) {
            $rules = $request->rules();
            foreach (array_keys(DiscountConditionRules::rules($prefix)) as $key) {
                $this->assertArrayHasKey($key, $rules, get_class($request)." 에 {$key} 규칙이 없다");
            }
        }
        $couponRules = (new StoreCouponRequest)->rules();
        $this->assertArrayHasKey('conditions.devices.*', $couponRules, '쿠폰 Request 에 공통 조건 규칙이 없다');

        $rules = DiscountConditionRules::rules('conditions');
        $bad = Validator::make(['conditions' => [
            'targets' => ['product_ids' => [999999999]],
            'period' => ['from' => 'not-a-date'],
            'time_window' => ['from' => '25:99'],
            'devices' => ['watch'],
            'payment_methods' => ['no_such_method'],
            'recurrence' => ['type' => 'yearly', 'days' => [0]],
            'min_amount' => -1,
        ]], $rules);
        $this->assertTrue($bad->fails());
        foreach (['conditions.targets.product_ids.0', 'conditions.period.from', 'conditions.time_window.from', 'conditions.devices.0',
            'conditions.payment_methods.0', 'conditions.recurrence.type', 'conditions.recurrence.days.0', 'conditions.min_amount'] as $key) {
            $this->assertArrayHasKey($key, $bad->errors()->toArray(), "{$key} 가 걸러지지 않았다");
        }

        $good = Validator::make(['conditions' => [
            'period' => ['from' => '2030-01-01T10:00', 'to' => '2030-01-31T10:00'],
            'time_window' => ['from' => '22:00', 'to' => '02:00'],
            'devices' => ['mobile'], 'shipping_countries' => ['KR'], 'recurrence' => ['type' => 'weekdays', 'days' => [1, 7]],
            'min_amount' => 10000, 'max_discount_per_member_month' => 5000,
        ]], $rules);
        $this->assertFalse($good->fails(), json_encode($good->errors()->toArray(), JSON_UNESCAPED_UNICODE));
    }

    /**
     * 등급 상시할인 규칙의 할인율(rate)이 100% 를 넘으면 422 로 막히고, 정액(fixed)은 100 을 넘어도 저장되는지 확인한다(B-01).
     *
     * @scenario case=grade_discount_rate_is_capped_at_100
     *
     * @effects grade_discount_rate_is_capped_at_100
     *
     * @return void 반환값 없음
     */
    public function test_grade_discount_rate_is_capped_at_100(): void
    {
        MemberGrade::query()->firstOrCreate(['is_signup_default' => true], ['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $payload = fn (string $type, int $value) => [
            'name' => ['ko' => '율 상한 등급'], 'rank' => (int) MemberGrade::max('rank') + 5, 'badge_color' => '#111111',
            'is_invite_only' => true, 'transition_mode' => 'auto', 'condition_logic' => 'and', 'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
            'discount_rules' => [['name' => ['ko' => '상시'], 'discount_type' => $type, 'discount_value' => $value]],
        ];

        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades', $payload('rate', 150))
            ->assertStatus(422)->assertJsonValidationErrors(['discount_rules.0.discount_value']);
        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades', $payload('fixed', 1500))
            ->assertCreated();
    }

    /**
     * 조건 묶음의 모든 규칙 키에 표시 이름이 있고, 그 이름이 원시 키가 아닌 번역 문구로 풀리며, 묶음을 쓰는 네 요청이 그 이름을 싣는지 확인한다.
     *
     * @scenario case=discount_condition_rules_shared_by_four_requests
     *
     * @effects discount_condition_rules_shared_by_four_requests
     *
     * @return void 반환값 없음
     */
    public function test_shared_rules_have_attribute_labels_in_every_request(): void
    {
        $labels = DiscountConditionRules::attributes('conditions');
        foreach (array_keys(DiscountConditionRules::rules('conditions')) as $key) {
            $this->assertArrayHasKey($key, $labels, "표시 이름 없음: {$key}");
            $this->assertStringNotContainsString('validation.attributes', __($labels[$key]), "번역 안 됨: {$key}");
        }

        foreach ([
            [new StoreTimeSaleRequest, 'conditions.devices.*'],
            [new StoreExhibitionRequest, 'discount.conditions.devices.*'],
            [new StoreMemberGradeRequest, 'discount_rules.*.conditions.devices.*'],
            [new StoreCouponRequest, 'conditions.devices.*'],
        ] as [$request, $key]) {
            $this->assertArrayHasKey($key, $request->attributes(), $request::class);
        }
    }
}
