<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Enums\PermissionType;
use App\Extension\HookManager;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Listeners\MemberGradeImmediatePromotionListener;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGradeHistory;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeUserService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 회원등급 산정·승인·수동 지정·삭제.
 *
 * 등급: 일반(가입, rank 1) · 실버(rank 2, 10만 원) · 골드(rank 3, 30만 원)
 */
class MemberGradeEvaluationTest extends ModuleTestCase
{
    private MemberGrade $basic;

    private MemberGrade $silver;

    private MemberGrade $gold;

    /**
     * 등급 3개를 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        MemberGrade::query()->delete();
        $this->basic = $this->grade('basic', 1, [], true);
        $this->silver = $this->grade('silver', 2, ['purchase_amount' => ['enabled' => true, 'min' => 100000]]);
        $this->gold = $this->grade('gold', 3, ['purchase_amount' => ['enabled' => true, 'min' => 300000]]);
        app(MemberGradeService::class)->forget();
    }

    /**
     * 등급을 만든다.
     *
     * @param  string  $name  이름
     * @param  int  $rank  순위
     * @param  array<string, mixed>  $conditions  조건
     * @param  bool  $signup  가입 등급
     * @param  array<string, mixed>  $extra  추가 값
     * @return MemberGrade 등급
     */
    private function grade(string $name, int $rank, array $conditions, bool $signup = false, array $extra = []): MemberGrade
    {
        return MemberGrade::query()->create(array_merge([
            'name' => ['ko' => $name, 'en' => $name],
            'rank' => $rank,
            'badge_color' => '#101828',
            'is_signup_default' => $signup,
            'is_invite_only' => false,
            'transition_mode' => 'auto',
            'condition_logic' => 'and',
            'conditions' => $conditions,
            'earn_bonus_type' => 'none',
            'earn_bonus_value' => 0,
            'shipping_benefit_type' => 'none',
            'shipping_benefit_overseas' => false,
        ], $extra));
    }

    /**
     * 구매확정 실적을 만든다.
     *
     * @param  User  $user  회원
     * @param  float  $amount  결제 금액
     * @return void 반환값 없음
     */
    private function confirmedPurchase(User $user, float $amount): void
    {
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'order_status' => OrderStatusEnum::CONFIRMED,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);
        $option = OrderOption::factory()->forOrder($order)->create([
            'option_status' => OrderStatusEnum::CONFIRMED,
            'subtotal_price' => $amount,
            'subtotal_paid_amount' => $amount,
        ]);
        $option->forceFill(['confirmed_at' => now()->subDay(), 'subtotal_points_used_amount' => 0])->save();
    }

    /**
     * 활성 회원을 만든다.
     *
     * @return User 회원
     */
    private function member(): User
    {
        $user = $this->createUser();
        $user->forceFill(['status' => 'active'])->save();

        return $user;
    }

    /**
     * 행이 없는 회원은 가입 등급이고, 실적이 차면 정기 산정이 승급한다.
     *
     * @scenario case=grade_evaluate_promote
     *
     * @effects grade_evaluate_promote
     *
     * @return void 반환값 없음
     */
    public function test_periodic_evaluation_promotes_to_highest_satisfied_grade(): void
    {
        $user = $this->member();
        $this->assertSame((int) $this->basic->id, (int) app(MemberGradeService::class)->gradeOf($user->id)->id);

        $this->confirmedPurchase($user, 350000);
        $summary = app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);

        $this->assertSame(1, $summary['promoted']);
        $this->assertSame((int) $this->gold->id, (int) UserGrade::query()->find($user->id)->grade_id);
        $history = UserGradeHistory::query()->where('user_id', $user->id)->first();
        $this->assertSame('promoted', $history->reason_type->value);
        $this->assertSame((int) $this->basic->id, (int) $history->from_grade_id);
    }

    /**
     * 실적이 없고 바뀌지 않는 회원에게는 행을 만들지 않는다 (S43).
     *
     * @scenario case=grade_evaluate_no_row_when_unchanged
     *
     * @effects grade_evaluate_no_row_when_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_unchanged_member_without_row_gets_no_row(): void
    {
        $user = $this->member();
        app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);

        $this->assertNull(UserGrade::query()->find($user->id));
    }

    /**
     * 즉시 산정은 강등하지 않고, 정기 산정은 강등한다 (S33).
     *
     * @scenario case=grade_evaluate_demotion_periodic_only
     *
     * @effects grade_evaluate_demotion_periodic_only
     *
     * @return void 반환값 없음
     */
    public function test_demotion_happens_only_in_periodic_mode(): void
    {
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()->subYear()]);

        app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_IMMEDIATE);
        $this->assertSame((int) $this->gold->id, (int) UserGrade::query()->find($user->id)->grade_id);

        app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);
        $this->assertSame((int) $this->basic->id, (int) UserGrade::query()->find($user->id)->grade_id);
    }

    /**
     * 한 단계 강등이면 바로 아래 등급으로 내려간다 (D9).
     *
     * @scenario case=grade_evaluate_step_demotion
     *
     * @effects grade_evaluate_step_demotion
     *
     * @return void 반환값 없음
     */
    public function test_step_demotion_goes_one_rank_down(): void
    {
        app(EcommerceSettingsService::class)->setSetting('member_grade.demotion_mode', 'step');
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()->subYear()]);

        app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);

        $this->assertSame((int) $this->silver->id, (int) UserGrade::query()->find($user->id)->grade_id);
    }

    /**
     * 고정된 회원은 산정에서 빠진다 (D11).
     *
     * @scenario case=grade_evaluate_locked
     *
     * @effects grade_evaluate_locked
     *
     * @return void 반환값 없음
     */
    public function test_locked_member_is_skipped(): void
    {
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now(), 'locked' => true]);

        app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);

        $this->assertSame((int) $this->gold->id, (int) UserGrade::query()->find($user->id)->grade_id);
    }

    /**
     * 승인제 등급은 대기로 가고, 승인 API 가 대기 값을 적용한다 (D10).
     *
     * @scenario case=grade_approval_approve
     *
     * @effects grade_approval_approve
     *
     * @return void 반환값 없음
     */
    public function test_approval_grade_goes_pending_then_approve_applies(): void
    {
        $this->gold->update(['transition_mode' => 'approval']);
        $user = $this->member();
        $this->confirmedPurchase($user, 350000);

        app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);
        $row = UserGrade::query()->find($user->id);
        $this->assertSame((int) $this->basic->id, (int) $row->grade_id);
        $this->assertSame((int) $this->gold->id, (int) $row->pending_grade_id);

        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.update']);
        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades/pending/approve', ['ids' => [$user->id]])
            ->assertOk()->assertJsonPath('data.count', 1);

        $row->refresh();
        $this->assertSame((int) $this->gold->id, (int) $row->grade_id);
        $this->assertNull($row->pending_grade_id);
    }

    /**
     * 수동 지정은 고정과 이력을 남기고, 사유가 없으면 422.
     *
     * @scenario case=grade_assign_manual
     *
     * @effects grade_assign_manual
     *
     * @return void 반환값 없음
     */
    public function test_manual_assign_locks_and_records_history(): void
    {
        $user = $this->member();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.update']);
        $url = '/api/modules/sirsoft-ecommerce/admin/member-grades/assign';

        $this->actingAs($admin)->postJson($url, ['user_ids' => [$user->id], 'grade_id' => $this->gold->id, 'lock' => true])
            ->assertStatus(422);

        $this->actingAs($admin)->postJson($url, ['user_ids' => [$user->id], 'grade_id' => $this->gold->id, 'lock' => true, 'reason' => 'VIP'])
            ->assertOk();

        $row = UserGrade::query()->find($user->id);
        $this->assertSame((int) $this->gold->id, (int) $row->grade_id);
        $this->assertTrue($row->locked);
        $this->assertSame('manual', UserGradeHistory::query()->where('user_id', $user->id)->first()->reason_type->value);
    }

    /**
     * 지금 등급과 같은 등급으로 다시 지정하면(고정만 걸기) 고정 정보만 바뀌고 등급 변경 이력·변경 훅(강등 알림)은 없다.
     *
     * @scenario case=grade_assign_same_grade_lock_only
     *
     * @effects grade_assign_same_grade_lock_only
     *
     * @return void 반환값 없음
     */
    public function test_assign_same_grade_only_updates_lock(): void
    {
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()->subMonth()]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.update']);
        $changes = 0;
        HookManager::addAction('sirsoft-ecommerce.member_grade.after_change', function () use (&$changes) {
            $changes++;
        }, 99);

        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades/assign', [
            'user_ids' => [$user->id], 'grade_id' => $this->gold->id, 'lock' => true, 'reason' => '고정만',
        ])->assertOk();

        $row = UserGrade::query()->find($user->id);
        $this->assertSame((int) $this->gold->id, (int) $row->grade_id);
        $this->assertTrue($row->locked);
        $this->assertSame(0, UserGradeHistory::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, $changes);
    }

    /**
     * 등급이 바뀌기 전에 member_grade.before_change 가 이전·새 등급·사유·문맥과 함께 난다.
     *
     * @scenario case=grade_before_change_hook
     *
     * @effects grade_before_change_hook
     *
     * @return void 반환값 없음
     */
    public function test_before_change_hook_fires_before_grade_change(): void
    {
        $user = $this->member();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.update']);
        $seen = [];
        HookManager::addAction('sirsoft-ecommerce.member_grade.before_change', function ($userId, $from, $to, $reason, $context = []) use (&$seen) {
            $seen[] = [(int) $userId, $from?->id, (int) $to->id, $reason, $context['direction'] ?? null, UserGrade::query()->find($userId)?->grade_id];
        }, 99);

        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades/assign', [
            'user_ids' => [$user->id], 'grade_id' => $this->gold->id, 'lock' => false, 'reason' => 'VIP',
        ])->assertOk();

        $this->assertSame([[(int) $user->id, $this->basic->id, (int) $this->gold->id, 'manual', 'up', null]], $seen);
    }

    /**
     * 가입 등급은 지울 수 없고, 회원이 있는 등급은 옮길 등급이 있어야 지워진다 (D13·D16).
     *
     * @scenario case=grade_delete_move_members
     *
     * @effects grade_delete_move_members
     *
     * @return void 반환값 없음
     */
    public function test_delete_requires_move_target_and_moves_members(): void
    {
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $base = '/api/modules/sirsoft-ecommerce/admin/member-grades/';

        $this->actingAs($admin)->deleteJson($base.$this->basic->id)->assertStatus(422);
        $this->actingAs($admin)->deleteJson($base.$this->gold->id)->assertStatus(422);
        $this->actingAs($admin)->deleteJson($base.$this->gold->id, ['move_to_grade_id' => $this->silver->id])->assertOk();

        $this->assertNull(MemberGrade::query()->find($this->gold->id));
        $this->assertSame((int) $this->silver->id, (int) UserGrade::query()->find($user->id)->grade_id);
        $this->assertSame('grade_deleted', UserGradeHistory::query()->where('user_id', $user->id)->first()->reason_type->value);
    }

    /**
     * 소속 회원이 없는 등급을 지우면 그 등급 전용 상품의 제한이 풀려 전체 공개가 된다 — 옮길 등급을 보내도 쓰지 않는다.
     * 목록 응답의 `restricted_product_count` 가 삭제 확인 창에 보일 대상 상품 수다(6차 부채를 결함으로 올림).
     * 회원이 있어 옮기면 그 등급 전용 상품도 옮길 등급 전용으로 바뀐다.
     *
     * @scenario case=grade_delete_releases_restricted_products
     *
     * @effects grade_delete_releases_restricted_products
     *
     * @return void 반환값 없음
     */
    public function test_delete_without_members_makes_restricted_products_public(): void
    {
        $goldOnly = ProductFactory::new()->create(['min_grade_id' => $this->gold->id]);
        $goldOnly2 = ProductFactory::new()->create(['min_grade_id' => $this->gold->id]);
        $silverOnly = ProductFactory::new()->create(['min_grade_id' => $this->silver->id]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update', 'sirsoft-ecommerce.member-grades.read']);
        $base = '/api/modules/sirsoft-ecommerce/admin/member-grades';

        $rows = collect($this->actingAs($admin)->getJson($base)->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame(2, $rows[$this->gold->id]['restricted_product_count'], '삭제 확인 창에 보일 대상 상품 수');
        $this->assertSame(1, $rows[$this->silver->id]['restricted_product_count']);
        $this->assertSame(0, $rows[$this->basic->id]['restricted_product_count']);

        // 회원 0명 — 옮길 등급을 보내도 상품은 그 등급으로 옮기지 않고 제한을 푼다
        $this->actingAs($admin)->deleteJson($base.'/'.$this->gold->id, ['move_to_grade_id' => $this->silver->id])->assertOk();

        $this->assertNull($goldOnly->fresh()->min_grade_id, '전체 공개로 전환');
        $this->assertNull($goldOnly2->fresh()->min_grade_id);
        $this->assertSame((int) $this->silver->id, (int) $silverOnly->fresh()->min_grade_id, '다른 등급 전용 상품은 그대로');

        // 회원이 있으면 옮길 등급 전용으로
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->silver->id, 'assigned_at' => now()]);
        $this->actingAs($admin)->deleteJson($base.'/'.$this->silver->id, ['move_to_grade_id' => $this->basic->id])->assertOk();
        $this->assertSame((int) $this->basic->id, (int) $silverOnly->fresh()->min_grade_id, '회원을 옮기면 상품도 옮길 등급 전용');
    }

    /**
     * 대상 등급이 지우는 등급 하나뿐인 쿠폰은 대상 제한이 풀려 모두에게 열리지 않도록 발급을 멈춘다(N3, PO 최종 결정 1).
     * 여러 등급을 대상으로 하는 쿠폰은 지우는 등급만 목록에서 빠지고 발급은 그대로다.
     * 목록 응답의 `sole_target_coupon_count` 가 삭제 확인 창의 경고에 보일 「발급이 멈출 쿠폰 수」다.
     *
     * @scenario case=grade_delete_stops_sole_target_coupons
     *
     * @effects grade_delete_stops_sole_target_coupons
     *
     * @return void 반환값 없음
     */
    public function test_delete_stops_coupons_whose_only_target_was_the_grade(): void
    {
        $sole = $this->targetCoupon([$this->gold->id]);
        $soleStopped = $this->targetCoupon([$this->gold->id], CouponIssueStatus::STOPPED);
        $shared = $this->targetCoupon([$this->gold->id, $this->silver->id]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update', 'sirsoft-ecommerce.member-grades.read']);
        $base = '/api/modules/sirsoft-ecommerce/admin/member-grades';

        $rows = collect($this->actingAs($admin)->getJson($base)->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame(1, $rows[$this->gold->id]['sole_target_coupon_count'], '삭제 확인 창 경고 — 발급 중인 단독 대상 쿠폰 수');
        $this->assertSame(0, $rows[$this->silver->id]['sole_target_coupon_count']);

        $this->actingAs($admin)->deleteJson($base.'/'.$this->gold->id)->assertOk();

        $sole->refresh();
        $this->assertSame(CouponIssueStatus::STOPPED, $sole->issue_status, '단독 대상 쿠폰은 발급중단');
        $this->assertSame(CouponIssueStatus::STOPPED, $soleStopped->fresh()->issue_status);
        $shared->refresh();
        $this->assertSame([(int) $this->silver->id], array_map('intval', $shared->target_grade_ids), '여러 등급 대상은 그 등급만 빠짐');
        $this->assertSame(CouponIssueStatus::ISSUING, $shared->issue_status, '여러 등급 대상은 발급 유지');

        // 쿠폰존 — 비회원에게도 단독 대상 쿠폰이 보이지 않는다(대상 제한 없는 쿠폰은 보이는지 함께 잰다)
        $open = $this->targetCoupon([]);
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-products.read'],
            ['name' => ['ko' => '상품 조회', 'en' => 'View Products'], 'type' => PermissionType::User]
        );
        Role::whereIn('identifier', ['guest', 'user'])->get()->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
        PermissionMiddleware::clearGuestRoleCache();
        $this->app['auth']->forgetGuards(); // 앞 요청의 관리자 로그인을 지우고 비회원으로 본다
        $ids = collect($this->getJson('/api/modules/sirsoft-ecommerce/coupons/downloadable')->assertOk()->json('data.data'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains($open->id, $ids, '대조군 — 대상 제한 없는 쿠폰');
        $this->assertNotContains($sole->id, $ids, '지운 등급 전용 쿠폰이 모두에게 열리지 않음');
    }

    /**
     * 대상 등급을 지정한 다운로드 쿠폰.
     *
     * @param  array<int, int>  $gradeIds  대상 등급
     * @param  CouponIssueStatus  $status  발급 상태
     * @return Coupon 쿠폰
     */
    private function targetCoupon(array $gradeIds, CouponIssueStatus $status = CouponIssueStatus::ISSUING): Coupon
    {
        return Coupon::create([
            'name' => ['ko' => '등급 전용'], 'target_type' => CouponTargetType::ORDER_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED, 'discount_value' => 1000, 'min_order_amount' => 0,
            'issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_condition' => CouponIssueCondition::MANUAL,
            'issue_status' => $status, 'target_scope' => CouponTargetScope::ALL,
            'valid_type' => 'days_from_issue', 'valid_days' => 30, 'per_user_limit' => 0,
            'target_grade_ids' => $gradeIds,
        ]);
    }

    /**
     * 등급을 지우면 기획전 할인 표(rates)·타임세일 등급별 할인(grade_rates)에서 그 등급 줄이 빠진다.
     *
     * @scenario case=grade_delete_removes_rate_rows
     *
     * @effects grade_delete_removes_rate_rows
     *
     * @return void 반환값 없음
     */
    public function test_delete_removes_grade_rows_from_sale_rate_tables(): void
    {
        $exhibition = Exhibition::factory()->create();
        $discount = ExhibitionDiscount::query()->create([
            'exhibition_id' => $exhibition->id,
            'is_active' => true,
            'rates' => [['grade_id' => null, 'rate' => 5], ['grade_id' => $this->gold->id, 'rate' => 10], ['grade_id' => $this->silver->id, 'rate' => 7]],
        ]);
        $sale = TimeSale::query()->create([
            'name' => ['ko' => '세일'], 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'is_visible' => true,
            'grade_rates' => [['grade_id' => $this->gold->id, 'rate' => 3], ['grade_id' => $this->silver->id, 'rate' => 2]],
        ]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);

        $this->actingAs($admin)->deleteJson('/api/modules/sirsoft-ecommerce/admin/member-grades/'.$this->gold->id)->assertOk();

        $this->assertEquals([['grade_id' => null, 'rate' => 5], ['grade_id' => $this->silver->id, 'rate' => 7]], $discount->fresh()->rates);
        $this->assertEquals([['grade_id' => $this->silver->id, 'rate' => 2]], $sale->fresh()->grade_rates);
    }

    /**
     * 초대 전용이 아닌 비가입 등급은 조건이 있어야 저장된다.
     *
     * @scenario case=grade_store_condition_required
     *
     * @effects grade_store_condition_required
     *
     * @return void 반환값 없음
     */
    public function test_store_requires_condition_for_non_invite_grade(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $payload = [
            'name' => ['ko' => 'VIP'],
            'rank' => 9,
            'badge_color' => '#AA00FF',
            'transition_mode' => 'auto',
            'condition_logic' => 'and',
            'conditions' => [],
            'earn_bonus_type' => 'none',
            'shipping_benefit_type' => 'none',
        ];

        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades', $payload)
            ->assertStatus(422)->assertJsonValidationErrors(['conditions']);

        $payload['is_invite_only'] = true;
        $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades', $payload)->assertCreated();
    }

    /**
     * 내 등급 API 는 지금 등급과 다음 등급까지 남은 금액, 다음 등급이 승인제인지(V10)를 준다.
     *
     * @scenario case=user_member_grade_summary
     *
     * @effects user_member_grade_summary
     *
     * @return void 반환값 없음
     */
    public function test_user_summary_shows_progress_to_next_grade(): void
    {
        $user = $this->member();
        $this->confirmedPurchase($user, 40000);
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-member-grade.read'],
            ['name' => ['ko' => '내 등급 조회', 'en' => 'View My Grade'], 'type' => PermissionType::User]
        );
        Role::where('identifier', 'user')->first()->permissions()->syncWithoutDetaching([$permission->id]);

        $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/user/member-grade')
            ->assertOk()
            ->assertJsonPath('data.grade.id', (int) $this->basic->id)
            ->assertJsonPath('data.progress.next_grade.id', (int) $this->silver->id)
            ->assertJsonPath('data.progress.remaining_amount', 60000)
            ->assertJsonPath('data.progress.requires_approval', false);

        // 다음 등급이 승인제면 「관리자 확인 뒤 바뀌어요」 표시값이 켜진다 (V10)
        $this->silver->forceFill(['transition_mode' => 'approval'])->save();
        app(MemberGradeService::class)->forget();
        $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/user/member-grade')
            ->assertOk()->assertJsonPath('data.progress.requires_approval', true);
    }

    /**
     * 고객 강등 예상은 정기 산정과 같은 결정 규칙을 따른다 — 최소 유지 기간 안이면 없음, step 이면 한 단계 아래, 승인제면 승인 필요 표시.
     *
     * @scenario case=grade_demotion_forecast_follows_policy
     *
     * @effects grade_demotion_forecast_follows_policy
     *
     * @return void 반환값 없음
     */
    public function test_demotion_forecast_follows_hold_step_and_approval(): void
    {
        $settings = app(EcommerceSettingsService::class);
        $service = app(MemberGradeUserService::class);
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now(), 'last_promoted_at' => now()->subDay()]);

        $settings->setSetting('member_grade.min_hold_months', 6);
        $settings->setSetting('member_grade.demotion_mode', 'direct');
        $this->assertNull($service->summary($user->id)['demotion_forecast'], '최소 유지 기간 안에는 강등 예상이 없다');

        $settings->setSetting('member_grade.min_hold_months', 0);
        $settings->setSetting('member_grade.demotion_mode', 'step');
        $settings->setSetting('member_grade.demotion_requires_approval', false);
        $forecast = $service->summary($user->id)['demotion_forecast'];
        $this->assertSame((int) $this->silver->id, (int) $forecast['grade']['id'], 'step 강등은 한 단계 아래');
        $this->assertFalse($forecast['requires_approval']);

        $settings->setSetting('member_grade.demotion_requires_approval', true);
        $this->assertTrue($service->summary($user->id)['demotion_forecast']['requires_approval'], '승인제면 운영자 승인 뒤 바뀐다');
    }

    /**
     * 고정 만료 경우 — 고정 종료일(오늘 기준 일수), 기대 등급 키.
     *
     * @return array<string, array{0: int, 1: string}> 고정 종료일 일수, 정기 산정 뒤 기대 등급(gold=고정 유지, basic=강등)
     */
    public static function lockExpiryCases(): array
    {
        return [
            'lock_until_yesterday_expired' => [-1, 'basic'],
            'lock_until_today_still_locked' => [0, 'gold'],
            'lock_until_tomorrow_still_locked' => [1, 'gold'],
        ];
    }

    /**
     * 고정 만료: 고정 종료일이 지난 회원은 다시 산정 대상이라 강등되고, 종료일 당일(끝까지)·이후는 고정이 유지된다 (D11).
     *
     * @scenario case=grade_evaluate_lock_expiry
     *
     * @effects grade_evaluate_lock_expiry
     *
     * @param  int  $untilDays  고정 종료일(오늘 기준 일수)
     * @param  string  $expected  기대 등급(gold·basic)
     * @return void 반환값 없음
     */
    #[DataProvider('lockExpiryCases')]
    public function test_lock_expiry_returns_member_to_evaluation(int $untilDays, string $expected): void
    {
        $user = $this->member();
        UserGrade::query()->create([
            'user_id' => $user->id,
            'grade_id' => $this->gold->id,
            'assigned_at' => now()->subYear(),
            'locked' => true,
            'locked_until' => now()->addDays($untilDays)->toDateString(),
        ]);

        app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);

        $this->assertSame((int) $this->{$expected}->id, (int) UserGrade::query()->find($user->id)->grade_id);
    }

    /**
     * 강등 승인: 강등에 승인이 필요하면 정기 산정이 강등을 대기(아래 방향)로 올리고 등급은 그대로 두며, 승인하면 그때 강등된다.
     *
     * @scenario case=grade_demotion_requires_approval
     *
     * @effects grade_demotion_requires_approval
     *
     * @return void 반환값 없음
     */
    public function test_demotion_requiring_approval_goes_pending_then_approve_demotes(): void
    {
        app(EcommerceSettingsService::class)->setSetting('member_grade.demotion_requires_approval', true);
        $user = $this->member();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()->subYear()]);

        $summary = app(MemberGradeEvaluator::class)->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);

        $this->assertSame(1, $summary['pending']);
        $this->assertSame(0, $summary['demoted']);
        $row = UserGrade::query()->find($user->id);
        $this->assertSame((int) $this->gold->id, (int) $row->grade_id, '승인 전에는 그대로');
        $this->assertSame((int) $this->basic->id, (int) $row->pending_grade_id);
        $this->assertSame('down', $row->pending_direction);

        $this->assertSame(1, app(MemberGradeAdminService::class)->approve([$user->id], null, null));

        $row->refresh();
        $this->assertSame((int) $this->basic->id, (int) $row->grade_id, '승인하면 강등');
        $this->assertNull($row->pending_grade_id);
        $this->assertSame('approved', UserGradeHistory::query()->where('user_id', $user->id)->latest('id')->first()->reason_type->value);
    }

    /**
     * 반려 후 재등재: 반려된 승급 대기는 즉시 산정이 되살리지 않고, 다음 정기 산정이 다시 대기로 올린다(반려 시각은 지운다).
     *
     * @scenario case=grade_pending_requeued_after_reject
     *
     * @effects grade_pending_requeued_after_reject
     *
     * @return void 반환값 없음
     */
    public function test_rejected_pending_is_requeued_only_by_periodic_evaluation(): void
    {
        $this->gold->update(['transition_mode' => 'approval']);
        $user = $this->member();
        $this->confirmedPurchase($user, 350000);
        $evaluator = app(MemberGradeEvaluator::class);

        $evaluator->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);
        $this->assertSame(1, app(MemberGradeAdminService::class)->reject([$user->id], '반려', null));
        $row = UserGrade::query()->find($user->id);
        $this->assertNull($row->pending_grade_id);
        $this->assertNotNull($row->pending_rejected_at);

        $immediate = $evaluator->evaluate([$user->id], MemberGradeEvaluator::MODE_IMMEDIATE);
        $this->assertSame(0, $immediate['pending'], '즉시 산정은 반려된 대기를 되살리지 않는다');
        $this->assertNull(UserGrade::query()->find($user->id)->pending_grade_id);

        $periodic = $evaluator->evaluate([$user->id], MemberGradeEvaluator::MODE_PERIODIC);
        $this->assertSame(1, $periodic['pending'], '정기 산정은 다시 대기로 올린다');
        $row->refresh();
        $this->assertSame((int) $this->gold->id, (int) $row->pending_grade_id);
        $this->assertNull($row->pending_rejected_at, '재등재하면 반려 시각을 지운다');
        $this->assertSame((int) $this->basic->id, (int) $row->grade_id);
    }

    /**
     * 산정 시점 「정기만」(timing=periodic_only)이면 구매확정·리뷰 작성 훅이 실적이 차도 즉시 승급하지 않고(이력도 없음),
     * 「승급 즉시」(promote_immediately)로 바꾸면 같은 훅 처리기가 바로 승급한다 — 두 훅(구매확정·리뷰 작성)이 이 처리기에 걸려 있다 (D8, S33).
     *
     * @scenario case=grade_periodic_only_blocks_immediate_promotion
     *
     * @effects grade_periodic_only_blocks_immediate_promotion
     *
     * @return void 반환값 없음
     */
    public function test_periodic_only_timing_blocks_immediate_promotion_hooks(): void
    {
        $hooks = MemberGradeImmediatePromotionListener::getSubscribedHooks();
        $this->assertSame('handleConfirm', $hooks['sirsoft-ecommerce.order-option.after_confirm']['method'] ?? null);
        $this->assertSame('handleReview', $hooks['sirsoft-ecommerce.product-review.after_create']['method'] ?? null);

        $settings = app(EcommerceSettingsService::class);
        $user = $this->member();
        $this->confirmedPurchase($user, 350000);
        $order = (new Order)->forceFill(['user_id' => $user->id]);
        $review = (new ProductReview)->forceFill(['user_id' => $user->id]);

        $settings->setSetting('member_grade.timing', 'periodic_only');
        $listener = app(MemberGradeImmediatePromotionListener::class);
        $listener->handleConfirm($order);
        $listener->handleReview($review);
        $this->assertNull(UserGrade::query()->find($user->id), '정기만이면 구매확정·리뷰 뒤 즉시 승급하지 않는다');
        $this->assertSame(0, UserGradeHistory::query()->where('user_id', $user->id)->count());

        $settings->setSetting('member_grade.timing', 'promote_immediately');
        app(MemberGradeImmediatePromotionListener::class)->handleConfirm($order);
        $this->assertSame((int) $this->gold->id, (int) UserGrade::query()->find($user->id)?->grade_id, '승급 즉시면 구매확정 훅이 바로 승급한다');
    }

    /**
     * 실제 훅 발행 모양 그대로 — 구매확정 훅은 주문·주문상품·스냅샷(옛 발행자 3개) 또는 확정 문맥까지 4개 인자, 리뷰 훅은 1개 인자 —
     * 로 발행해도 「승급 즉시」 처리기가 등록되어 있고 주문자·작성자를 바로 승급한다 (D8, S33).
     *
     * @scenario case=grade_immediate_promotion_via_real_hook_arguments
     *
     * @effects grade_immediate_promotion_via_real_hook_arguments
     *
     * @return void 반환값 없음
     */
    public function test_immediate_promotion_runs_through_real_hook_arguments(): void
    {
        app(EcommerceSettingsService::class)->setSetting('member_grade.timing', 'promote_immediately');
        $gradeOf = fn (User $user) => (int) UserGrade::query()->find($user->id)?->grade_id;

        foreach ([3, 4] as $count) {
            $user = $this->member();
            $this->confirmedPurchase($user, 350000);
            $order = Order::query()->where('user_id', $user->id)->with('options')->firstOrFail();
            $args = [$order, $order->options->first(), ['option_status' => 'delivered'], ['source' => 'customer', 'actor_id' => $user->id]];

            HookManager::doAction('sirsoft-ecommerce.order-option.after_confirm', ...array_slice($args, 0, $count));

            $this->assertSame((int) $this->gold->id, $gradeOf($user), "구매확정 훅 인자 {$count}개");
        }

        $reviewer = $this->member();
        $this->confirmedPurchase($reviewer, 150000);
        $option = Order::query()->where('user_id', $reviewer->id)->firstOrFail()->options()->firstOrFail();
        $review = ProductReview::query()->create([
            'product_id' => $option->product_id, 'order_option_id' => $option->id, 'user_id' => $reviewer->id,
            'rating' => 5, 'content' => '좋아요', 'content_mode' => 'text', 'status' => 'visible',
        ]);
        HookManager::doAction('sirsoft-ecommerce.product-review.after_create', $review);
        $this->assertSame((int) $this->silver->id, $gradeOf($reviewer), '리뷰 작성 훅');
    }

    /**
     * 등급을 지워 회원을 옮기면, 옮긴 등급과 같아졌거나 방향이 어긋난 승인 대기는 비운다 — 승인해도 같은 등급으로 「변경」되지 않는다. 여전히 뜻이 있는 대기는 남는다.
     *
     * @scenario case=grade_delete_clears_stale_pending
     *
     * @effects grade_delete_clears_stale_pending
     *
     * @return void 반환값 없음
     */
    public function test_delete_clears_pending_that_lost_its_meaning(): void
    {
        $row = fn (MemberGrade $from, MemberGrade $pending, string $direction) => UserGrade::query()->create([
            'user_id' => $this->member()->id, 'grade_id' => $from->id, 'assigned_at' => now(),
            'pending_grade_id' => $pending->id, 'pending_direction' => $direction, 'pending_since' => now(),
        ])->user_id;
        $platinum = $this->grade('platinum', 4, ['purchase_amount' => ['enabled' => true, 'min' => 500000]]);
        $same = $row($this->gold, $this->silver, 'down');
        $valid = $row($this->gold, $platinum, 'up');
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update', 'sirsoft-ecommerce.member-grade-assignments.update']);
        $base = '/api/modules/sirsoft-ecommerce/admin/member-grades/';

        $this->actingAs($admin)->deleteJson($base.$this->gold->id, ['move_to_grade_id' => $this->silver->id])->assertOk();

        $this->assertNull(UserGrade::query()->find($same)->pending_grade_id, '옮긴 등급과 같은 대기는 비운다');
        $this->assertSame((int) $platinum->id, (int) UserGrade::query()->find($valid)->pending_grade_id, '뜻이 있는 대기는 남는다');
        $this->actingAs($admin)->postJson($base.'pending/approve', ['ids' => [$same, $valid]])->assertOk()->assertJsonPath('data.count', 1);
    }

    /**
     * 이미 같은 등급으로 남아 있던 승인 대기를 승인하면 대기만 비우고 등급 변경 이력·알림 훅은 남기지 않는다.
     *
     * @scenario case=grade_approve_same_grade_only_clears_pending
     *
     * @effects grade_approve_same_grade_only_clears_pending
     *
     * @return void 반환값 없음
     */
    public function test_approving_same_grade_pending_only_clears_it(): void
    {
        $user = $this->member();
        UserGrade::query()->create([
            'user_id' => $user->id, 'grade_id' => $this->silver->id, 'assigned_at' => now(),
            'pending_grade_id' => $this->silver->id, 'pending_direction' => 'down', 'pending_since' => now(),
        ]);
        $changes = 0;
        HookManager::addAction('sirsoft-ecommerce.member_grade.after_change', function () use (&$changes) {
            $changes++;
        }, 99);

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.update']))
            ->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades/pending/approve', ['ids' => [$user->id]])
            ->assertOk()->assertJsonPath('data.count', 0);

        $row = UserGrade::query()->find($user->id);
        $this->assertNull($row->pending_grade_id);
        $this->assertSame((int) $this->silver->id, (int) $row->grade_id);
        $this->assertSame(0, $changes, '등급 변경 알림 훅 없음');
        $this->assertSame(0, UserGradeHistory::query()->where('user_id', $user->id)->count());
    }
}
