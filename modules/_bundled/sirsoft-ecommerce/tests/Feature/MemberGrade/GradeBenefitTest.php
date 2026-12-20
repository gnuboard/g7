<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Extension\HookManager;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGradeReward;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\GradeBenefitService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 등급 혜택 — 정기 쿠폰·정기 적립금·승급 축하.
 */
class GradeBenefitTest extends ModuleTestCase
{
    protected MemberGrade $basic;

    protected MemberGrade $gold;

    protected GradeBenefitService $benefits;

    /**
     * 테스트마다 일반(가입 기본)·골드 등급과 등급 혜택 서비스를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->basic = MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $this->gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 2]);
        $this->benefits = app(GradeBenefitService::class);
    }

    /**
     * 등급 자동 발급 쿠폰.
     *
     * @param  CouponIssueCondition  $condition  발급 조건
     * @param  array<string, mixed>  $overrides  덮어쓸 값
     * @return Coupon 쿠폰
     */
    protected function gradeCoupon(CouponIssueCondition $condition, array $overrides = []): Coupon
    {
        return Coupon::create(array_merge([
            'name' => ['ko' => '등급 쿠폰'], 'target_type' => CouponTargetType::ORDER_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED, 'discount_value' => 1000, 'min_order_amount' => 0,
            'issue_method' => CouponIssueMethod::AUTO, 'issue_condition' => $condition,
            'issue_status' => CouponIssueStatus::ISSUING, 'target_scope' => CouponTargetScope::ALL,
            'valid_type' => 'days_from_issue', 'valid_days' => 30, 'per_user_limit' => 0,
            'target_grade_ids' => [$this->gold->id],
        ], $overrides));
    }

    /**
     * 정기 혜택 주기 키가 월 지정일·요일·분기 첫날에만 만들어지고(말일 보정 포함) 그 밖의 날에는 null 인지 확인한다.
     *
     * @scenario case=cycle_key_matches_only_cycle_day
     *
     * @effects cycle_key_matches_only_cycle_day
     *
     * @return void 반환값 없음
     */
    public function test_cycle_key_matches_only_cycle_day(): void
    {
        $day = CarbonImmutable::parse('2026-12-15');

        $this->assertSame('2026-12', $this->benefits->cycleKey(['type' => 'monthly_day', 'day' => 15], $day));
        $this->assertNull($this->benefits->cycleKey(['type' => 'monthly_day', 'day' => 1], $day));
        $this->assertSame('2026-02', $this->benefits->cycleKey(['type' => 'monthly_day', 'day' => 31], CarbonImmutable::parse('2026-02-28')), '말일 보정');
        $this->assertSame('2026-W51', $this->benefits->cycleKey(['type' => 'weekday', 'day' => 2], $day));
        $this->assertSame('2026-Q4', $this->benefits->cycleKey(['type' => 'quarter_first'], CarbonImmutable::parse('2026-10-01')));
        $this->assertNull($this->benefits->cycleKey(['type' => 'quarter_first'], CarbonImmutable::parse('2026-11-01')));

        // 등급 정기 적립금 주기(저장 검증 값 monthly·yearly + cycle_day) — 매월 N일, 매년 1월 N일
        $this->assertSame('2026-12', $this->benefits->cycleKey(['cycle' => 'monthly', 'cycle_day' => 15], $day));
        $this->assertNull($this->benefits->cycleKey(['cycle' => 'monthly', 'cycle_day' => 1], $day));
        $this->assertSame('2027', $this->benefits->cycleKey(['cycle' => 'yearly', 'cycle_day' => 5], CarbonImmutable::parse('2027-01-05')));
        $this->assertNull($this->benefits->cycleKey(['cycle' => 'yearly', 'cycle_day' => 5], CarbonImmutable::parse('2027-02-05')));
    }

    /**
     * 등급 정기 쿠폰이 대상 등급 회원에게만 주기당 한 번 발급되고 등급·주기 자동 발급 키가 남는지 확인한다.
     *
     * @scenario case=periodic_coupon_goes_to_target_grade_once_per_cycle
     *
     * @effects periodic_coupon_goes_to_target_grade_once_per_cycle
     *
     * @return void 반환값 없음
     */
    public function test_periodic_coupon_goes_to_target_grade_once_per_cycle(): void
    {
        $coupon = $this->gradeCoupon(CouponIssueCondition::GRADE_PERIODIC, ['periodic_cycle' => ['type' => 'monthly_day', 'day' => 15]]);
        $goldUser = User::factory()->create();
        UserGrade::create(['user_id' => $goldUser->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);
        $basicUser = User::factory()->create();

        $today = CarbonImmutable::parse('2026-12-15');
        $this->benefits->grantPeriodic($today);
        $this->benefits->grantPeriodic($today);

        $this->assertSame(1, CouponIssue::where('coupon_id', $coupon->id)->where('user_id', $goldUser->id)->count());
        $this->assertSame(0, CouponIssue::where('coupon_id', $coupon->id)->where('user_id', $basicUser->id)->count());
        $this->assertSame('grade:'.$this->gold->id.':2026-12', CouponIssue::where('coupon_id', $coupon->id)->value('auto_issue_key'));
    }

    /**
     * 정기 적립금과 승급 축하 쿠폰·적립금이 같은 주기·같은 등급에 대해 한 번만 지급되고 지급 기록이 남는지 확인한다.
     *
     * @scenario case=periodic_mileage_and_promotion_rewards_are_given_once
     *
     * @effects periodic_mileage_and_promotion_rewards_are_given_once
     *
     * @return void 반환값 없음
     */
    public function test_periodic_mileage_and_promotion_rewards_are_given_once(): void
    {
        app(EcommerceSettingsService::class)->setSetting('mileage.enabled', true);
        // 저장 검증·화면 값(cycle monthly·yearly + cycle_day)을 그대로 쓴다
        $this->gold->update(['periodic_mileage' => ['amount' => 500, 'cycle' => 'monthly', 'cycle_day' => 1], 'promotion_mileage' => 2000]);
        $coupon = $this->gradeCoupon(CouponIssueCondition::GRADE_PROMOTION);
        $user = User::factory()->create();
        UserGrade::create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);

        $first = $this->benefits->grantPeriodic(CarbonImmutable::parse('2026-12-01'));
        $again = $this->benefits->grantPeriodic(CarbonImmutable::parse('2026-12-01'));
        $this->assertSame(1, $first['mileage']);
        $this->assertSame(0, $again['mileage']);

        $promo = $this->benefits->grantPromotion($user->id, $this->gold->fresh());
        $promoAgain = $this->benefits->grantPromotion($user->id, $this->gold->fresh());
        $this->assertSame(['coupons' => 1, 'mileage' => 1], $promo);
        $this->assertSame(['coupons' => 0, 'mileage' => 0], $promoAgain);
        $this->assertSame(1, CouponIssue::where('coupon_id', $coupon->id)->count());
        $this->assertTrue(UserGradeReward::where('user_id', $user->id)->where('reward_key', 'promotion_mileage:'.$this->gold->id)->exists());
    }

    /**
     * 등급 정기 적립금·승급 축하 적립금이 들어오면 기존 적립 알림(mileage_earned)이 사유 grade 로 난다.
     *
     * @scenario case=grade_mileage_notifies_earned_with_grade_reason
     *
     * @effects grade_mileage_notifies_earned_with_grade_reason
     *
     * @return void 반환값 없음
     */
    public function test_grade_mileage_notifies_earned_with_grade_reason(): void
    {
        app(EcommerceSettingsService::class)->setSetting('mileage.enabled', true);
        $this->gold->update(['periodic_mileage' => ['amount' => 500, 'cycle' => 'monthly', 'cycle_day' => 1], 'promotion_mileage' => 2000]);
        $user = User::factory()->create();
        UserGrade::create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);
        $earned = [];
        HookManager::addAction('sirsoft-ecommerce.mileage.after_earn', function ($earnedUser, $amount, $currency, $balance, $reason) use (&$earned) {
            $earned[] = [(int) $earnedUser->id, (float) $amount, $reason];
        }, 99);

        $this->benefits->grantPeriodic(CarbonImmutable::parse('2026-12-01'));
        $this->benefits->grantPromotion($user->id, $this->gold->fresh());

        $this->assertSame([[(int) $user->id, 500.0, 'grade'], [(int) $user->id, 2000.0, 'grade']], $earned);
    }

    /**
     * 휴면 제외: 같은 등급이라도 휴면·차단 회원에게는 정기 쿠폰·정기 적립금을 주지 않고, 활성 회원에게만 준다.
     *
     * @scenario case=periodic_benefits_skip_dormant_members
     *
     * @effects periodic_benefits_skip_dormant_members
     *
     * @return void 반환값 없음
     */
    public function test_periodic_benefits_skip_dormant_members(): void
    {
        app(EcommerceSettingsService::class)->setSetting('mileage.enabled', true);
        $this->gold->update(['periodic_mileage' => ['amount' => 500, 'cycle' => 'monthly', 'cycle_day' => 15]]);
        $coupon = $this->gradeCoupon(CouponIssueCondition::GRADE_PERIODIC, ['periodic_cycle' => ['type' => 'monthly_day', 'day' => 15]]);
        $members = [];
        foreach (['active', 'dormant', 'blocked'] as $status) {
            $user = User::factory()->create();
            $user->forceFill(['status' => $status])->save();
            UserGrade::create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);
            $members[$status] = (int) $user->id;
        }

        $summary = $this->benefits->grantPeriodic(CarbonImmutable::parse('2026-12-15'));

        $this->assertSame(['coupons' => 1, 'mileage' => 1], $summary, '활성 회원 1명에게만');
        $this->assertSame([$members['active']], CouponIssue::where('coupon_id', $coupon->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$members['active']], UserGradeReward::where('reward_key', 'like', 'mileage:'.$this->gold->id.':%')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * 산정 엔진이 실적으로 회원을 승급시키면(실제 승급 경로: 산정 → 등급 변경 훅 → 축하 혜택 처리기) 축하 쿠폰·적립금이 한 번 지급되고,
     * 강등될 때와 다시 같은 등급으로 오를 때는 더 주지 않는다.
     *
     * @scenario case=promotion_rewards_through_real_promotion_path
     *
     * @effects promotion_rewards_through_real_promotion_path
     *
     * @return void 반환값 없음
     */
    public function test_promotion_rewards_are_given_through_real_promotion_path(): void
    {
        app(EcommerceSettingsService::class)->setSetting('mileage.enabled', true);
        $this->gold->update([
            'promotion_mileage' => 2000, 'transition_mode' => 'auto', 'condition_logic' => 'and',
            'conditions' => ['purchase_amount' => ['enabled' => true, 'min' => 100000]],
        ]);
        app(MemberGradeService::class)->forget();
        $coupon = $this->gradeCoupon(CouponIssueCondition::GRADE_PROMOTION);
        $user = $this->createUser();
        $user->forceFill(['status' => 'active'])->save();
        $order = Order::factory()->create([
            'user_id' => $user->id, 'order_status' => OrderStatusEnum::CONFIRMED,
            'promotions_applied_snapshot' => [], 'shipping_policy_applied_snapshot' => [],
        ]);
        $option = OrderOption::factory()->forOrder($order)->create([
            'option_status' => OrderStatusEnum::CONFIRMED, 'subtotal_price' => 150000, 'subtotal_paid_amount' => 150000,
        ]);
        $option->forceFill(['confirmed_at' => now()->subDay(), 'subtotal_points_used_amount' => 0])->save();

        $evaluator = app(MemberGradeEvaluator::class);
        $gradeId = fn () => (int) UserGrade::query()->find($user->id)?->grade_id;
        $given = fn () => [
            CouponIssue::where('coupon_id', $coupon->id)->where('user_id', $user->id)->count(),
            (float) MileageTransaction::where('user_id', $user->id)->where('type', MileageTransactionTypeEnum::GRADE_EARN->value)->sum('amount'),
        ];

        $evaluator->evaluate([$user->id], MemberGradeEvaluator::MODE_IMMEDIATE);
        $this->assertSame((int) $this->gold->id, $gradeId());
        $this->assertSame([1, 2000.0], $given(), '승급하면 축하 쿠폰 1장·적립금 2,000');

        // 실적이 사라져 강등 → 다시 실적이 차서 승급 — 같은 등급 축하는 한 번뿐이다
        $option->forceFill(['option_status' => OrderStatusEnum::CANCELLED])->save();
        $evaluator->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);
        $this->assertSame((int) $this->basic->id, $gradeId());
        $this->assertSame([1, 2000.0], $given(), '강등에는 축하 혜택이 없다');
        $option->forceFill(['option_status' => OrderStatusEnum::CONFIRMED])->save();
        $evaluator->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);
        $this->assertSame((int) $this->gold->id, $gradeId());
        $this->assertSame([1, 2000.0], $given(), '다시 올라도 또 주지 않는다');
    }
}
