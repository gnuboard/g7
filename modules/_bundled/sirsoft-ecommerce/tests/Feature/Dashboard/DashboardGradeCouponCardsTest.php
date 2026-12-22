<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Dashboard;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 대시보드 「등급 산정 예정·변경 대기」·「쿠폰 현황」 카드 API.
 *
 * 등급: 일반(가입, rank 1, 조건 없음) · 실버(rank 2, 가입 0일 이상이면 만족) · 골드(rank 3, 주문 1,000건 — 아무도 만족하지 않음)
 */
class DashboardGradeCouponCardsTest extends ModuleTestCase
{
    private const GRADE = '/api/modules/sirsoft-ecommerce/admin/member-grades/schedule';

    private const COUPON = '/api/modules/sirsoft-ecommerce/admin/promotion-coupons/summary';

    private MemberGrade $basic;

    private MemberGrade $silver;

    private MemberGrade $gold;

    /**
     * 사이트 표준시 2026-10-07 12시로 고정하고 등급 3개를 만든다. 쿠폰은 비운다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-07 03:00:00', 'UTC'));

        CouponIssue::query()->delete();
        Coupon::query()->forceDelete();
        User::query()->update(['status' => 'inactive']);
        UserGrade::query()->delete();
        MemberGrade::query()->delete();
        $this->basic = $this->grade('basic', 1, [], true);
        $this->silver = $this->grade('silver', 2, ['membership_days' => ['enabled' => true, 'min' => 0]]);
        $this->gold = $this->grade('gold', 3, ['order_count' => ['enabled' => true, 'min' => 1000]]);
        app(MemberGradeService::class)->forget();
    }

    /**
     * 등급을 만든다.
     *
     * @param  string  $name  이름
     * @param  int  $rank  순위
     * @param  array<string, mixed>  $conditions  조건
     * @param  bool  $signup  가입 등급
     * @return MemberGrade 등급
     */
    private function grade(string $name, int $rank, array $conditions, bool $signup = false): MemberGrade
    {
        return MemberGrade::query()->create([
            'name' => ['ko' => $name, 'en' => $name], 'rank' => $rank, 'badge_color' => '#101828', 'is_signup_default' => $signup,
            'is_invite_only' => false, 'transition_mode' => 'auto', 'condition_logic' => 'and', 'conditions' => $conditions,
            'earn_bonus_type' => 'none', 'earn_bonus_value' => 0, 'shipping_benefit_type' => 'none', 'shipping_benefit_overseas' => false,
        ]);
    }

    /**
     * 활성 회원을 등급에 넣는다.
     *
     * @param  MemberGrade|null  $grade  등급 (null 이면 등급 행 없음)
     * @param  MemberGrade|null  $pending  승인 대기 등급
     * @return User 회원
     */
    private function member(?MemberGrade $grade = null, ?MemberGrade $pending = null): User
    {
        $user = $this->createUser();
        $user->forceFill(['status' => 'active'])->save();
        if ($grade !== null) {
            UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $grade->id, 'assigned_at' => now(), 'pending_grade_id' => $pending?->id,
                'pending_direction' => $pending === null ? null : ($pending->rank > $grade->rank ? 'up' : 'down'), 'pending_since' => $pending === null ? null : now()]);
        }

        return $user;
    }

    /**
     * 권한을 가진 관리자를 만든다. 산정 모집단에 섞이지 않게 등급을 골라 넣는다.
     *
     * @param  array<int, string>  $permissions  권한
     * @return User 관리자
     */
    private function admin(array $permissions): User
    {
        $admin = $this->createAdminUser($permissions);
        UserGrade::query()->updateOrCreate(['user_id' => $admin->id], ['grade_id' => $this->silver->id, 'assigned_at' => now()]);

        return $admin;
    }

    /**
     * 쿠폰을 만든다.
     *
     * @param  array<string, mixed>  $attributes  덮어쓸 값
     * @return Coupon 쿠폰
     */
    private function coupon(array $attributes = []): Coupon
    {
        return Coupon::query()->create(array_merge([
            'name' => ['ko' => '시험 쿠폰', 'en' => 'Test coupon'], 'target_type' => 'order_amount', 'discount_type' => 'fixed', 'discount_value' => 1000, 'min_order_amount' => 0,
            'issue_method' => 'download', 'issue_condition' => 'manual', 'per_user_limit' => 0, 'is_combinable' => true, 'target_scope' => 'all',
            'issue_status' => CouponIssueStatus::ISSUING, 'issue_from' => null, 'issue_to' => null, 'valid_type' => 'period', 'valid_from' => null, 'valid_to' => null,
            'total_quantity' => null, 'issued_count' => 0,
        ], $attributes));
    }

    /**
     * 발급 내역을 만든다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  CouponIssueRecordStatus  $status  상태
     * @param  string  $issuedAt  발급 시각 (UTC)
     * @param  string|null  $usedAt  사용 시각 (UTC)
     * @return void 반환값 없음
     */
    private function issue(Coupon $coupon, CouponIssueRecordStatus $status, string $issuedAt, ?string $usedAt = null): void
    {
        CouponIssue::query()->create(['coupon_id' => $coupon->id, 'user_id' => $this->createUser()->id, 'coupon_code' => 'T'.uniqid(), 'status' => $status, 'issued_at' => $issuedAt, 'used_at' => $usedAt]);
    }

    /**
     * 두 카드 API 는 비로그인 401, 조회 권한 없는 관리자 403 이다.
     *
     * @scenario card=both, viewer=without_permission
     *
     * @effects dashboard_card_apis_require_read_permission
     *
     * @return void 반환값 없음
     */
    public function test_card_apis_require_their_read_permission(): void
    {
        foreach ([self::GRADE, self::COUPON] as $url) {
            $this->getJson($url)->assertStatus(401);
        }
        $admin = $this->admin(['sirsoft-ecommerce.dashboard.view']);
        foreach ([self::GRADE, self::COUPON] as $url) {
            $this->actingAs($admin)->getJson($url)->assertStatus(403);
        }
    }

    /**
     * 다음 산정일·승급·강등 예정·승인 대기 회원 수를 준다. 이미 같은 등급으로 승인을 기다리는 회원은 예정에서 뺀다.
     *
     * @scenario card=grade_schedule, viewer=with_permission
     *
     * @effects grade_schedule_counts_match_next_evaluation
     *
     * @return void 반환값 없음
     */
    public function test_schedule_counts_promotions_demotions_and_pending(): void
    {
        app(EcommerceSettingsService::class)->setSetting('member_grade.period.type', 'lifetime');
        app(EcommerceSettingsService::class)->setSetting('member_grade.schedule.cycle', 'monthly');
        app(EcommerceSettingsService::class)->setSetting('member_grade.schedule.day', 1);
        $admin = $this->admin(['sirsoft-ecommerce.member-grades.read']);
        $this->member();
        $this->member($this->basic);
        $this->member($this->gold);
        $this->member($this->silver);
        $this->member($this->basic, $this->silver);

        $this->actingAs($admin)->getJson(self::GRADE)->assertStatus(200)
            ->assertJsonPath('data.next_evaluation_date', '2026-11-01')
            ->assertJsonPath('data.days_left', 25)
            ->assertJsonPath('data.forecast.promoted', 2)
            ->assertJsonPath('data.forecast.demoted', 1)
            ->assertJsonPath('data.pending_count', 1);
    }

    /**
     * 승인을 거칠 승급도 승급 예정으로 세고, 예정 인원은 실제 정기 산정 결과와 같다.
     *
     * @scenario card=grade_schedule, viewer=with_permission
     *
     * @effects grade_schedule_forecast_equals_periodic_evaluation
     *
     * @return void 반환값 없음
     */
    public function test_forecast_equals_the_periodic_evaluation(): void
    {
        $this->member();
        $this->member($this->gold);
        $at = CarbonImmutable::parse('2026-11-01', 'Asia/Seoul')->subSecond();
        $evaluator = app(MemberGradeEvaluator::class);

        $forecast = $evaluator->forecast($at);
        $dry = $evaluator->evaluate(null, MemberGradeEvaluator::MODE_PERIODIC, true, $at);
        $this->assertSame(['promoted' => $dry['promoted'], 'demoted' => $dry['demoted']], $forecast);
        $this->assertSame(['promoted' => 1, 'demoted' => 1], $forecast);

        $this->silver->update(['transition_mode' => 'approval']);
        $this->assertSame(1, $evaluator->forecast($at)['promoted']);
        $this->assertSame(0, UserGrade::query()->whereNotNull('pending_grade_id')->count(), '예정 집계는 저장하지 않는다');
    }

    /**
     * 등급이 바뀌면 예정 인원을 다시 센다.
     *
     * @scenario card=grade_schedule, viewer=with_permission
     *
     * @effects grade_schedule_forecast_refreshes_after_change
     *
     * @return void 반환값 없음
     */
    public function test_forecast_is_recounted_after_a_grade_change(): void
    {
        $admin = $this->admin(['sirsoft-ecommerce.member-grades.read']);
        $user = $this->member($this->basic);
        $this->actingAs($admin)->getJson(self::GRADE)->assertJsonPath('data.forecast.promoted', 1);

        app(MemberGradeAdminService::class)->assign([$user->id], $this->silver, false, null, '시험', $admin->id);
        $this->actingAs($admin)->getJson(self::GRADE)->assertJsonPath('data.forecast.promoted', 0);
    }

    /**
     * 회원이 많으면 화면 요청에서 세지 않는다 — 매일 도는 산정 명령이 센 값을 보이고, 아직 없으면 null 이다.
     *
     * @scenario card=grade_schedule, viewer=with_permission
     *
     * @effects grade_schedule_large_site_uses_daily_count
     *
     * @return void 반환값 없음
     */
    public function test_large_site_reads_the_daily_forecast(): void
    {
        config(['sirsoft-ecommerce.limits.member_grade_evaluate_sync_max' => 0]);
        app(EcommerceSettingsService::class)->setSetting('member_grade.period.type', 'lifetime');
        app(EcommerceSettingsService::class)->setSetting('member_grade.schedule.cycle', 'monthly');
        app(EcommerceSettingsService::class)->setSetting('member_grade.schedule.day', 1);
        $admin = $this->admin(['sirsoft-ecommerce.member-grades.read']);
        $this->member($this->basic);
        $this->actingAs($admin)->getJson(self::GRADE)->assertStatus(200)->assertJsonPath('data.forecast', null)->assertJsonPath('data.next_evaluation_date', '2026-11-01');

        $this->artisan('sirsoft-ecommerce:evaluate-member-grades')->assertSuccessful();
        $this->actingAs($admin)->getJson(self::GRADE)->assertJsonPath('data.forecast.promoted', 1);
    }

    /**
     * 진행 중 쿠폰은 발급중·기간 안·수량 남음만, 소진 임박은 남은 수량 20% 이하만 센다. 남은 비율이 적은 순으로 3개까지 이름을 준다.
     *
     * @scenario card=coupon_status, viewer=with_permission
     *
     * @effects coupon_summary_counts_ongoing_and_running_out
     *
     * @return void 반환값 없음
     */
    public function test_coupon_summary_counts_ongoing_and_running_out(): void
    {
        $this->coupon();
        $this->coupon(['issue_status' => CouponIssueStatus::STOPPED]);
        $this->coupon(['issue_from' => now()->addDay()]);
        $this->coupon(['issue_to' => now()->subDay()]);
        $this->coupon(['valid_to' => now()->subDay()]);
        $this->coupon(['total_quantity' => 10, 'issued_count' => 10]);
        $this->coupon(['total_quantity' => 100, 'issued_count' => 79]);
        $edge = $this->coupon(['total_quantity' => 100, 'issued_count' => 80]);
        $most = $this->coupon(['total_quantity' => 100, 'issued_count' => 99]);
        $mid = $this->coupon(['total_quantity' => 10, 'issued_count' => 9]);
        $fourth = $this->coupon(['total_quantity' => 100, 'issued_count' => 85]);

        $response = $this->actingAs($this->admin(['sirsoft-ecommerce.promotion-coupon.read']))->getJson(self::COUPON)->assertStatus(200)
            ->assertJsonPath('data.active_count', 6)
            ->assertJsonPath('data.running_out_count', 4)
            ->assertJsonPath('data.running_out.0.remaining', 1)
            ->assertJsonPath('data.running_out.0.total', 100);
        $this->assertSame([$most->id, $mid->id, $fourth->id], array_column($response->json('data.running_out'), 'id'));
        $this->assertNotContains($edge->id, array_column($response->json('data.running_out'), 'id'));
    }

    /**
     * 오늘은 사이트 하루다. 회수한 발급과 되돌린 사용은 세지 않는다.
     *
     * @scenario card=coupon_status, viewer=with_permission
     *
     * @effects coupon_summary_today_is_site_day
     *
     * @return void 반환값 없음
     */
    public function test_coupon_summary_counts_the_site_day(): void
    {
        $coupon = $this->coupon();
        // 사이트 오늘(10-07 한국) = UTC 10-06 15:00 ~ 10-07 15:00
        $this->issue($coupon, CouponIssueRecordStatus::AVAILABLE, '2026-10-06 15:00:00');
        $this->issue($coupon, CouponIssueRecordStatus::AVAILABLE, '2026-10-06 14:59:59');
        $this->issue($coupon, CouponIssueRecordStatus::CANCELLED, '2026-10-07 01:00:00', '2026-10-07 01:00:00');
        $this->issue($coupon, CouponIssueRecordStatus::USED, '2026-10-01 00:00:00', '2026-10-07 02:00:00');
        $this->issue($coupon, CouponIssueRecordStatus::USED, '2026-10-07 02:00:00', '2026-10-07 02:00:00');
        $this->issue($coupon, CouponIssueRecordStatus::USED, '2026-10-01 00:00:00', '2026-10-06 14:59:59');

        $this->actingAs($this->admin(['sirsoft-ecommerce.promotion-coupon.read']))->getJson(self::COUPON)
            ->assertJsonPath('data.issued_today', 2)
            ->assertJsonPath('data.used_today', 2);
    }

    /**
     * 「본인만」 범위 관리자에게는 본인이 만든 쿠폰만 센다 (쿠폰 목록과 같은 범위).
     *
     * @scenario card=coupon_status, viewer=self_scope
     *
     * @effects coupon_summary_respects_list_scope
     *
     * @return void 반환값 없음
     */
    public function test_coupon_summary_respects_the_list_scope(): void
    {
        $admin = $this->admin(['sirsoft-ecommerce.promotion-coupon.read']);
        $permission = Permission::query()->where('identifier', 'sirsoft-ecommerce.promotion-coupon.read')->firstOrFail();
        $permission->forceFill(['owner_key' => 'created_by', 'type' => PermissionType::Admin])->save();
        foreach ($admin->roles as $role) {
            $role->permissions()->updateExistingPivot($permission->id, ['scope_type' => 'self']);
        }
        $mine = $this->coupon(['created_by' => $admin->id, 'total_quantity' => 10, 'issued_count' => 9]);
        $other = $this->coupon(['created_by' => $this->createUser()->id, 'total_quantity' => 10, 'issued_count' => 9]);
        $this->issue($mine, CouponIssueRecordStatus::USED, '2026-10-07 01:00:00', '2026-10-07 01:00:00');
        $this->issue($other, CouponIssueRecordStatus::USED, '2026-10-07 01:00:00', '2026-10-07 01:00:00');

        $this->actingAs(User::query()->findOrFail($admin->id))->getJson(self::COUPON)->assertStatus(200)
            ->assertJsonPath('data.active_count', 1)
            ->assertJsonPath('data.issued_today', 1)
            ->assertJsonPath('data.used_today', 1)
            ->assertJsonPath('data.running_out_count', 1)
            ->assertJsonPath('data.running_out.0.id', $mine->id);
    }
}
