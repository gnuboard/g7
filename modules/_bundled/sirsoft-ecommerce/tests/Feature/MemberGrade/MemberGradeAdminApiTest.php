<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Contracts\Extension\CacheInterface;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Jobs\EvaluateMemberGradesJob;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGradeHistory;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeUserService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 회원등급 관리자 API — 수동 지정 일괄 500, 지금 산정 미리보기=실행 결과,
 * 동시 실행 잠금, 권한 2종 분리(403).
 *
 * 등급: 일반(가입, rank 1) · 실버(rank 2, 10만 원) · 골드(rank 3, 30만 원)
 */
class MemberGradeAdminApiTest extends ModuleTestCase
{
    private const BASE = '/api/modules/sirsoft-ecommerce/admin/member-grades';

    /** 「지금 산정」 동시 실행 잠금 이름 — MemberGradeAdminService::RUN_LOCK 과 같은 값 */
    private const RUN_LOCK = 'sirsoft-ecommerce:member-grade-evaluate-lock';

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
     * 시험이 잡은 산정 잠금이 남지 않게 푼다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Cache::lock(self::RUN_LOCK)->forceRelease();
        parent::tearDown();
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
        ]);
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
     * 수동 지정은 한 번에 500명까지 — 501명은 422, 500명은 통과하고 500명 모두 그 등급이 된다.
     *
     * @scenario case=grade_assign_bulk_limit_500
     *
     * @effects grade_assign_bulk_limit_500
     *
     * @return void 반환값 없음
     */
    public function test_manual_assign_accepts_up_to_500_users(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.update']);
        $ids = User::factory()->count(501)->create()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $url = self::BASE.'/assign';

        $this->actingAs($admin)->postJson($url, ['user_ids' => $ids, 'grade_id' => $this->silver->id, 'reason' => '일괄'])
            ->assertStatus(422)->assertJsonValidationErrors(['user_ids']);
        $this->assertSame(0, UserGrade::query()->whereIn('user_id', $ids)->where('grade_id', $this->silver->id)->count(), '거절되면 아무도 바뀌지 않는다');

        $five = array_slice($ids, 0, 500);
        $this->actingAs($admin)->postJson($url, ['user_ids' => $five, 'grade_id' => $this->silver->id, 'reason' => '일괄'])
            ->assertOk()->assertJsonPath('data.count', 500);
        $this->assertSame(500, UserGrade::query()->whereIn('user_id', $five)->where('grade_id', $this->silver->id)->count());
    }

    /**
     * 「지금 산정」 미리보기 숫자가 실행 결과와 같다 — 같은 엔진의 dry-run 이라 승급·강등·대기·유지·분포가 일치한다.
     *
     * @scenario case=grade_evaluate_preview_equals_run
     *
     * @effects grade_evaluate_preview_equals_run
     *
     * @return void 반환값 없음
     */
    public function test_evaluate_preview_equals_run_result(): void
    {
        $toSilver = $this->member();
        $this->confirmedPurchase($toSilver, 150000);
        $toGold = $this->member();
        $this->confirmedPurchase($toGold, 350000);
        $demoted = $this->member();
        UserGrade::query()->create(['user_id' => $demoted->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()->subYear()]);
        $this->member();
        app(MemberGradeService::class)->forget();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);

        $preview = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/preview')->assertOk()->json('data');
        $this->assertSame(0, UserGrade::query()->where('user_id', $toGold->id)->count(), '미리보기는 아무것도 바꾸지 않는다');
        $this->assertGreaterThanOrEqual(2, $preview['promoted']);

        $run = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->json('data');
        $this->assertSame('completed', $run['status']);

        foreach (['evaluated', 'promoted', 'demoted', 'pending', 'unchanged'] as $key) {
            $this->assertSame($preview[$key], $run[$key], "미리보기 {$key} = 실행 {$key}");
        }
        $this->assertEquals($preview['distribution'], $run['distribution'], '등급별 예상 인원 = 실행 뒤 인원');
        $this->assertSame((int) $this->gold->id, (int) UserGrade::query()->find($toGold->id)->grade_id);
    }

    /**
     * 미리보기 표의 「지금」(등급 목록 회원 수 — 탈퇴만 뺀 전체)과 「산정 후」가 같은 모집단이다 — 활성이 아닌 회원(비활성·차단 등)은
     * 산정하지 않고 지금 등급을 유지하므로 `excluded_distribution` 으로 따로 실려, 산정 후(= distribution + excluded_distribution)가
     * 실행 뒤 등급 목록 회원 수와 같다. 승급·강등이 0 이면 표의 변화도 0 이다(#1008 PO 검수: 지금 106 → 산정 후 35, 변화 -71).
     *
     * @scenario case=grade_evaluate_preview_same_population
     *
     * @effects grade_evaluate_preview_same_population
     *
     * @return void 반환값 없음
     */
    public function test_evaluate_preview_counts_non_active_members_as_kept(): void
    {
        $this->member();
        $blocked = $this->member();
        $blocked->forceFill(['status' => 'blocked'])->save();
        $inactiveGold = $this->member();
        $inactiveGold->forceFill(['status' => 'inactive'])->save();
        UserGrade::query()->create(['user_id' => $inactiveGold->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()->subYear()]);
        $withdrawn = $this->member();
        $withdrawn->forceFill(['status' => 'withdrawn'])->save();
        app(MemberGradeService::class)->forget();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);

        $before = $this->listedCounts($admin);
        $preview = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/preview')->assertOk()->json('data');
        $this->assertSame(0, $preview['promoted'] + $preview['demoted'] + $preview['pending']);
        $this->assertSame(2, $preview['excluded'], '비활성·차단 회원 2명은 산정 제외(탈퇴는 목록에도 없다)');
        $this->assertSame($preview['evaluated'] + $preview['excluded'], array_sum($before), '산정 + 제외 = 표의 지금 합계');

        $after = [];
        foreach ($before as $gid => $now) {
            $after[$gid] = (int) ($preview['distribution'][$gid] ?? 0) + (int) ($preview['excluded_distribution'][$gid] ?? 0);
            $this->assertSame($now, $after[$gid], "승급·강등 0 이면 등급 {$gid} 의 변화는 0");
        }

        $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk();
        $this->assertSame($after, $this->listedCounts($admin), '미리보기 산정 후 = 실행 뒤 등급 목록 회원 수');
    }

    /**
     * 현황 탭의 등급별 회원 수는 등급을 옮긴 직후에도 등급 목록과 같다 (#1008 B4).
     *
     * 현황은 월별 매출 집계 때문에 1시간 캐시하는데, 회원 수까지 그 캐시에 넣어 산정·직접 지정 뒤 한 시간 동안
     * 현황 탭과 등급 목록 탭의 회원 수가 달랐다. 매출은 주문 시점 등급으로 집계해 등급 이동에 바뀌지 않으므로 캐시에 두고,
     * 회원 수는 매번 등급 목록과 같은 출처로 센다.
     *
     * @scenario case=grade_stats_member_counts_live
     *
     * @effects grade_stats_member_counts_match_list
     *
     * @return void 반환값 없음
     */
    public function test_stats_member_counts_follow_a_grade_change_without_waiting_for_the_cache(): void
    {
        $moved = $this->member();
        $this->member();
        app(MemberGradeService::class)->forget();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);

        $statsCounts = fn () => collect($this->actingAs($admin)->getJson(self::BASE.'/stats')->assertOk()->json('data.grades'))
            ->mapWithKeys(fn ($g) => [(int) $g['id'] => (int) $g['member_count']])->sortKeys()->all();

        $this->assertSame($this->listedCounts($admin), $statsCounts(), '처음 — 현황 = 목록');

        app(MemberGradeAdminService::class)->assign([$moved->id], $this->gold, false, null, 'B4', $admin->id);

        $listed = $this->listedCounts($admin);
        $this->assertSame(1, $listed[(int) $this->gold->id] ?? 0);
        $this->assertSame($listed, $statsCounts(), '등급을 옮긴 직후 — 현황 = 목록 (캐시를 기다리지 않는다)');
    }

    /**
     * 현황 탭의 집계 시각은 보는 관리자의 시간대로 서버가 만든 표기(`generated_at_formatted`)를 낸다 (#1008 B7).
     *
     * 화면이 ISO 문자열(UTC)을 잘라 보여 「집계 09:32 기준」처럼 한국 시각보다 9시간 이르게 떴다(실측 18:32 KST).
     *
     * @scenario case=grade_stats_generated_at_user_timezone
     *
     * @effects grade_stats_generated_at_formatted_in_user_timezone
     *
     * @return void 반환값 없음
     */
    public function test_stats_generated_at_is_formatted_in_the_viewer_timezone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:32:00', 'UTC'));
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read']);
        $admin->forceFill(['timezone' => 'Asia/Seoul'])->save();

        $data = $this->actingAs($admin)->getJson(self::BASE.'/stats')->assertOk()->json('data');

        $this->assertSame('2026-12-21 18:32', $data['generated_at_formatted'] ?? null);
    }

    /**
     * 등급 목록 화면의 등급별 회원 수.
     *
     * @param  User  $admin  관리자
     * @return array<int, int> 등급 ID => 회원 수
     */
    private function listedCounts(User $admin): array
    {
        $counts = [];
        foreach ($this->actingAs($admin)->getJson(self::BASE)->assertOk()->json('data.data') as $g) {
            $counts[(int) $g['id']] = (int) ($g['member_count'] ?? 0);
        }
        ksort($counts);

        return $counts;
    }

    /**
     * 「지금 산정」은 동시에 하나만 — 잠금이 잡혀 있으면 실행이 409 로 거절되고 아무 회원도 바뀌지 않으며, 잠금이 풀리면 실행된다.
     *
     * @scenario case=grade_evaluate_run_lock
     *
     * @effects grade_evaluate_run_lock
     *
     * @return void 반환값 없음
     */
    public function test_evaluate_run_is_rejected_while_another_run_holds_lock(): void
    {
        $user = $this->member();
        $this->confirmedPurchase($user, 150000);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);

        $held = Cache::lock(self::RUN_LOCK, 60);
        $this->assertTrue($held->get());

        $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertStatus(409);
        $this->assertSame(0, UserGrade::query()->where('user_id', $user->id)->count(), '거절된 실행은 산정하지 않는다');

        $held->release();
        $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame((int) $this->silver->id, (int) UserGrade::query()->find($user->id)->grade_id);
    }

    /**
     * 권한 2종 분리 — 등급 수정 권한(member-grades.update)만으로는 수동 지정이 403, 등급 배정 권한(member-grade-assignments.update)만으로는
     * 등급 수정이 403 이다. 각자 자기 권한의 일은 된다.
     *
     * @scenario case=grade_permissions_split_403
     *
     * @effects grade_permissions_split_403
     *
     * @return void 반환값 없음
     */
    public function test_grade_update_and_assignment_permissions_are_separate(): void
    {
        $user = $this->member();
        $gradeEditor = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $assigner = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.read', 'sirsoft-ecommerce.member-grade-assignments.update']);
        $assign = ['user_ids' => [$user->id], 'grade_id' => $this->silver->id, 'reason' => '권한 확인'];
        $update = [
            'name' => ['ko' => '실버2', 'en' => 'Silver2'], 'rank' => 2, 'badge_color' => '#101828',
            'is_invite_only' => true, 'transition_mode' => 'auto', 'condition_logic' => 'and', 'conditions' => [],
            'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
        ];

        // 등급 수정 권한만 — 수동 지정 403
        $this->actingAs($gradeEditor)->postJson(self::BASE.'/assign', $assign)->assertForbidden();
        $this->assertSame(0, UserGrade::query()->where('user_id', $user->id)->count());
        // 등급 배정 권한만 — 등급 수정 403
        $this->actingAs($assigner)->putJson(self::BASE.'/'.$this->silver->id, $update)->assertForbidden();
        $this->assertSame('silver', $this->silver->fresh()->name['ko']);

        // 각자 자기 권한의 일은 된다
        $this->actingAs($assigner)->postJson(self::BASE.'/assign', $assign)->assertOk();
        $this->assertSame((int) $this->silver->id, (int) UserGrade::query()->find($user->id)->grade_id);
        $this->actingAs($gradeEditor)->putJson(self::BASE.'/'.$this->silver->id, $update)->assertOk();
        $this->assertSame('실버2', $this->silver->fresh()->name['ko']);
    }

    /**
     * 등급은 최대 10개(L-17) — 10개가 차 있으면 새 등급 만들기가 422 「최대 10개」로 거절되고 아무것도 생기지 않으며, 하나를 지우면 다시 만들 수 있다.
     *
     * @scenario case=grade_store_limit_10
     *
     * @effects grade_store_limit_10
     *
     * @return void 반환값 없음
     */
    public function test_store_is_rejected_when_ten_grades_exist(): void
    {
        $max = (int) config('sirsoft-ecommerce.limits.member_grades_max', 10);
        $this->assertSame(10, $max, '계획 L-17 의 상한은 10');
        for ($rank = 4; $rank <= $max; $rank++) {
            $this->grade('extra'.$rank, $rank, []);
        }
        $this->assertSame($max, MemberGrade::query()->count());
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $payload = [
            'name' => ['ko' => '열한째', 'en' => 'Eleventh'], 'rank' => 50, 'badge_color' => '#101828',
            'is_invite_only' => true, 'transition_mode' => 'auto', 'condition_logic' => 'and', 'conditions' => [],
            'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
        ];

        $response = $this->actingAs($admin)->postJson(self::BASE, $payload)->assertStatus(422);
        $this->assertStringContainsString('10', (string) $response->json('message'), '상한 숫자가 메시지에 담긴다');
        $this->assertSame($max, MemberGrade::query()->count(), '거절되면 등급이 생기지 않는다');

        MemberGrade::query()->where('rank', $max)->delete();
        $this->actingAs($admin)->postJson(self::BASE, $payload)->assertSuccessful();
        $this->assertSame($max, MemberGrade::query()->count(), '9개일 때는 만들어져 다시 10개');
    }

    /**
     * 반려 API — 대기를 지우고 반려 시각·반려 이력(사유·처리자)을 남기며 등급은 그대로 둔다. 배정 권한 없이는 403, 대기 없는 회원은 세지 않는다.
     *
     * @scenario case=grade_pending_reject_api
     *
     * @effects grade_pending_reject_api
     *
     * @return void 반환값 없음
     */
    public function test_reject_api_clears_pending_and_records_history(): void
    {
        $this->gold->update(['transition_mode' => 'approval']);
        $user = $this->member();
        $this->confirmedPurchase($user, 350000);
        $other = $this->member();
        app(MemberGradeService::class)->forget();
        app(MemberGradeEvaluator::class)->evaluate([$user->id, $other->id], MemberGradeEvaluator::MODE_PERIODIC);
        $this->assertSame((int) $this->gold->id, (int) UserGrade::query()->find($user->id)->pending_grade_id);

        // 새벽(서울)에 생긴 대기·배정은 UTC 날짜(하루 앞)가 아니라 보는 관리자의 날짜로 보인다 (7.2.3 실측 X2-D11)
        UserGrade::query()->whereKey($user->id)->update(['pending_since' => '2026-12-24 22:06:00', 'assigned_at' => '2026-12-24 22:06:00', 'grade_id' => $this->basic->id]);
        $viewer = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grade-assignments.read']);
        $this->actingAs($viewer)->getJson(self::BASE.'/pending')->assertOk()->assertJsonPath('data.data.0.pending_since_formatted', '2026-12-25');
        $rows = collect($this->actingAs($viewer)->getJson(self::BASE.'/'.$this->basic->id.'/members?per_page=100')->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame('2026-12-25', $rows[$user->id]['assigned_at_formatted']);
        $this->assertArrayHasKey('created_at_formatted', $rows[$user->id]);

        $editor = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $this->actingAs($editor)->postJson(self::BASE.'/pending/reject', ['ids' => [$user->id], 'reason' => '반려 사유'])->assertForbidden();
        $this->assertNotNull(UserGrade::query()->find($user->id)->pending_grade_id, '권한 없는 반려는 대기를 건드리지 않는다');

        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.update']);
        $this->actingAs($admin)->postJson(self::BASE.'/pending/reject', ['ids' => [$user->id, $other->id], 'reason' => '반려 사유'])
            ->assertOk()->assertJsonPath('data.count', 1);

        $row = UserGrade::query()->find($user->id);
        $this->assertSame((int) $this->basic->id, (int) $row->grade_id, '등급은 그대로');
        $this->assertNull($row->pending_grade_id);
        $this->assertNull($row->pending_direction);
        $this->assertNotNull($row->pending_rejected_at);
        $history = UserGradeHistory::query()->where('user_id', $user->id)->latest('id')->first();
        $this->assertNotNull($history);
        $this->assertSame('approval_rejected', $history->reason_type->value);
        $this->assertSame((int) $this->gold->id, (int) $history->to_grade_id);
        $this->assertSame('반려 사유', $history->reason);

        // 실적이 다음 등급 조건을 이미 넘었어도 목표는 조건 값이다 — 실적을 되돌려 주면 「350,000원 / 350,000원」으로 보인다 (7.2.3 실측 X2-D13)
        $this->silver->update(['conditions' => ['purchase_amount' => ['enabled' => true, 'min' => 100000], 'order_count' => ['enabled' => true, 'min' => 1]]]);
        app(MemberGradeService::class)->forget();
        $progress = app(MemberGradeUserService::class)->summary($user->id)['progress'];
        $this->assertSame((int) $this->silver->id, $progress['next_grade']['id']);
        $this->assertSame(ecommerce_format_price(100000), $progress['target_amount_formatted']);
        $this->assertSame(1, $progress['target_count']);
        $this->assertSame(0.0, $progress['remaining_amount']);
        $this->assertSame((int) $admin->id, (int) $history->actor_id);
    }

    /**
     * 가입 등급은 정확히 하나 — 새 등급·기존 등급을 가입 등급으로 켜면 다른 등급의 표시가 꺼지고, 지금 가입 등급의 표시를
     * 끄면 422(member_grade_signup_default_required)로 막아 0개가 되지 않는다. 계획 8절 MemberGradeAdminApiTest 줄 「가입 등급 1개 보장」.
     *
     * @scenario case=grade_signup_default_exactly_one
     *
     * @effects grade_signup_default_exactly_one
     *
     * @return void 반환값 없음
     */
    public function test_signup_default_grade_stays_exactly_one(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $payload = fn (string $name, int $rank, bool $signup): array => [
            'name' => ['ko' => $name, 'en' => $name], 'rank' => $rank, 'badge_color' => '#101828',
            'is_signup_default' => $signup, 'is_invite_only' => false, 'transition_mode' => 'auto', 'condition_logic' => 'and',
            'conditions' => [], 'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
        ];
        $signupIds = fn (): array => MemberGrade::query()->where('is_signup_default', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([(int) $this->basic->id], $signupIds());

        // 새 등급을 가입 등급으로 만들면 기존 가입 등급이 꺼진다
        $created = $this->actingAs($admin)->postJson(self::BASE, $payload('newbie', 9, true))->assertSuccessful();
        $newId = (int) MemberGrade::query()->where('rank', 9)->value('id');
        $this->assertNotSame(0, $newId, (string) $created->getContent());
        $this->assertSame([$newId], $signupIds(), '생성 — 가입 등급은 새 등급 하나');

        // 기존 등급을 가입 등급으로 고치면 다른 등급이 꺼진다
        $this->actingAs($admin)->putJson(self::BASE.'/'.$this->silver->id, $payload('silver', 2, true))->assertSuccessful();
        $this->assertSame([(int) $this->silver->id], $signupIds(), '수정 — 가입 등급은 고친 등급 하나');

        // 지금 가입 등급의 표시를 끄면 422 — 0개가 되지 않는다(요청 검증은 통과하는 본문: 승급 조건 1개 켬)
        $off = array_merge($payload('silver', 2, false), ['conditions' => ['purchase_amount' => ['enabled' => true, 'min' => 100000]]]);
        $response = $this->actingAs($admin)->putJson(self::BASE.'/'.$this->silver->id, $off)->assertStatus(422);
        $this->assertArrayNotHasKey('conditions', (array) $response->json('errors'), '조건 누락이 아니라 가입 등급 해제로 거절된다');
        $this->assertSame([(int) $this->silver->id], $signupIds(), '끄기 거절 — 가입 등급이 그대로 하나');
    }

    /**
     * 초대 전용 규칙 — 초대 전용은 가입 등급이 될 수 없고(422), 저장하면 승급 조건을 비우며, 수동 지정은 고정을 끄고
     * 보내도 항상 고정된다. 계획 8절 MemberGradeAdminApiTest 줄 「초대 전용 규칙」·4-B 288(D11·D16)·4-B-7.
     *
     * @scenario case=grade_invite_only_rules
     *
     * @effects grade_invite_only_rules
     *
     * @return void 반환값 없음
     */
    public function test_invite_only_grade_rules(): void
    {
        $admin = $this->createAdminUser([
            'sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update', 'sirsoft-ecommerce.member-grade-assignments.update',
        ]);
        $payload = fn (bool $signup): array => [
            'name' => ['ko' => 'vip', 'en' => 'vip'], 'rank' => 9, 'badge_color' => '#101828',
            'is_signup_default' => $signup, 'is_invite_only' => true, 'transition_mode' => 'auto', 'condition_logic' => 'and',
            'conditions' => ['purchase_amount' => ['enabled' => true, 'min' => 100000]], 'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
        ];

        // 이름을 비우면 「등급 이름」 오류 하나만 — 영문 칸 이름(name)이 섞이지 않는다 (7.2.3 실측 X2-D9)
        $errors = $this->actingAs($admin)->postJson(self::BASE, ['name' => []] + $payload(false))->assertStatus(422)->json('errors');
        $this->assertArrayHasKey('name.ko', $errors);
        $this->assertArrayNotHasKey('name', $errors);

        // 초대 전용 + 가입 등급 → 422, 아무것도 만들어지지 않는다
        $this->actingAs($admin)->postJson(self::BASE, $payload(true))->assertStatus(422)->assertJsonValidationErrors(['is_signup_default']);
        $this->assertSame(0, MemberGrade::query()->where('rank', 9)->count());

        // 초대 전용으로 저장하면 보낸 승급 조건은 비워진다
        $this->actingAs($admin)->postJson(self::BASE, $payload(false))->assertSuccessful();
        $vip = MemberGrade::query()->where('rank', 9)->firstOrFail();
        $this->assertTrue((bool) $vip->is_invite_only);
        $this->assertSame([], (array) $vip->conditions, '초대 전용은 조건을 저장하지 않는다');

        // 수동 지정은 lock=false 로 보내도 고정된다(정기 산정이 끌어내리지 않게)
        $user = $this->member();
        $this->actingAs($admin)->postJson(self::BASE.'/assign', ['user_ids' => [$user->id], 'grade_id' => $vip->id, 'lock' => false, 'reason' => '초대'])
            ->assertOk();
        $row = UserGrade::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame((int) $vip->id, (int) $row->grade_id);
        $this->assertTrue((bool) $row->locked, '초대 전용 수동 지정은 항상 고정');
    }

    /**
     * 지금 가입 등급을 초대 전용으로 바꾸는 수정은 요청에서 가입 등급 값을 빼고 보내도 422 로 막는다 — 저장된 값으로 판정한다.
     *
     * @scenario case=grade_invite_only_signup_conflict_uses_stored_value
     *
     * @effects grade_invite_only_signup_conflict_uses_stored_value
     *
     * @return void 반환값 없음
     */
    public function test_invite_only_is_rejected_for_signup_grade_even_when_signup_value_is_omitted(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $payload = [
            'name' => ['ko' => 'basic', 'en' => 'basic'], 'rank' => 1, 'badge_color' => '#101828', 'is_invite_only' => true,
            'transition_mode' => 'auto', 'condition_logic' => 'and', 'conditions' => [], 'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
        ];

        $this->actingAs($admin)->putJson(self::BASE.'/'.$this->basic->id, $payload)->assertStatus(422)->assertJsonValidationErrors(['is_signup_default']);

        $this->assertFalse((bool) $this->basic->fresh()->is_invite_only);
        $this->assertTrue((bool) $this->basic->fresh()->is_signup_default);
    }

    /**
     * 정기 산정은 [지금 산정]과 같은 잠금을 써 동시에 돌지 않는다 — 기다려도 끝나지 않으면 바꾸지 않고 실패로 끝나고, 잠금이 풀리면 산정한다.
     *
     * @scenario case=grade_periodic_evaluation_shares_run_lock
     *
     * @effects grade_periodic_evaluation_shares_run_lock
     *
     * @return void 반환값 없음
     */
    public function test_periodic_command_waits_for_the_admin_run_lock(): void
    {
        $user = $this->member();
        $this->confirmedPurchase($user, 150000);
        $held = Cache::lock(self::RUN_LOCK, 60);
        $this->assertTrue($held->get());

        $this->artisan('sirsoft-ecommerce:evaluate-member-grades', ['--force' => true, '--wait' => 0])->assertFailed();
        $this->assertSame(0, UserGrade::query()->where('user_id', $user->id)->count(), '겹친 정기 산정은 아무도 바꾸지 않는다');
        $this->artisan('sirsoft-ecommerce:evaluate-member-grades', ['--force' => true, '--dry-run' => true])->assertSuccessful();

        $held->release();
        $this->artisan('sirsoft-ecommerce:evaluate-member-grades', ['--force' => true, '--wait' => 0])->assertSuccessful();
        $this->assertSame((int) $this->silver->id, (int) UserGrade::query()->find($user->id)->grade_id);
        $this->assertTrue(Cache::lock(self::RUN_LOCK, 5)->get(), '끝나면 잠금을 푼다');
        Cache::lock(self::RUN_LOCK)->forceRelease();
    }

    /**
     * 회원 수가 상한을 넘어 큐로 넘긴 산정이 바로 끝나는 환경(sync 큐)에서도 진행 상태가 「완료」로 남는다 — 대기로 덮이면 화면이 끝나지 않는다.
     *
     * @scenario case=grade_evaluate_queued_run_completes
     *
     * @effects grade_evaluate_queued_run_completes
     *
     * @return void 반환값 없음
     */
    public function test_queued_run_state_is_not_overwritten_after_completion(): void
    {
        config(['sirsoft-ecommerce.limits.member_grade_evaluate_sync_max' => 0, 'queue.default' => 'sync']);
        $user = $this->member();
        $this->confirmedPurchase($user, 150000);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);

        $run = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->json('data');

        $this->assertSame('queued', $run['status']);
        $this->actingAs($admin)->getJson(self::BASE.'/evaluate/runs/'.$run['run_id'])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame((int) $this->silver->id, (int) UserGrade::query()->find($user->id)->grade_id);
    }

    /**
     * 큐 산정이 예외·시간 초과로 죽으면 진행 조회가 「실패」를 주고 잠금이 풀린다. 재예약으로 생긴 시도 횟수 초과는 도는 중인 실행을 건드리지 않는다.
     *
     * @scenario case=grade_evaluate_queued_run_fails
     *
     * @effects grade_evaluate_queued_run_fails
     *
     * @return void 반환값 없음
     */
    public function test_failed_queued_run_is_reported_as_failed(): void
    {
        config(['sirsoft-ecommerce.limits.member_grade_evaluate_sync_max' => 0]);
        Queue::fake();
        $this->member();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $start = fn (): array => $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->json('data');
        $status = fn (string $id) => $this->actingAs($admin)->getJson(self::BASE.'/evaluate/runs/'.$id)->assertOk()->json('data.status');
        $job = fn () => Queue::pushed(EvaluateMemberGradesJob::class)->last();

        $run = $start();
        $job()->failed(new MaxAttemptsExceededException('중복 시도'));
        $this->assertSame('queued', $status($run['run_id']), '도는 중일 수 있는 실행은 닫지 않는다');
        $this->assertFalse(Cache::lock(self::RUN_LOCK, 5)->get(), '잠금도 그대로다');

        $job()->failed(new \RuntimeException('중간 실패'));
        $this->assertSame('failed', $status($run['run_id']));

        $again = $start();
        $job()->failed(new TimeoutExceededException('시간 초과'));
        $this->assertSame('failed', $status($again['run_id']));

        $stalled = $start();
        $this->travel(11)->minutes();
        $job()->failed(new MaxAttemptsExceededException('첫 실행이 죽은 뒤'));
        $this->assertSame('failed', $status($stalled['run_id']), '기록이 멈춘 실행은 닫는다');
    }

    /**
     * 워커가 죽은 뒤 재시도 초과가 멈춤 판정 시간 안에 와 큐 작업이 상태를 닫지 않아도, 진행 기록이 10분 멈추면
     * 진행 조회가 failed 를 알린다 — [지금 산정] 창이 끝나지 않고 남지 않는다(15차).
     *
     * @scenario case=member_grade_stalled_running_run_reported_failed
     *
     * @effects member_grade_stalled_running_run_reported_failed
     *
     * @return void 반환값 없음
     */
    public function test_stalled_running_run_is_reported_as_failed(): void
    {
        config(['sirsoft-ecommerce.limits.member_grade_evaluate_sync_max' => 0]);
        Queue::fake();
        $this->member();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $run = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->json('data');
        $status = fn () => $this->actingAs($admin)->getJson(self::BASE.'/evaluate/runs/'.$run['run_id'])->assertOk()->json('data.status');

        // 첫 실행이 한 묶음을 처리하고 진행을 남긴 뒤 워커가 죽는다
        app(CacheInterface::class)->put('member_grade.evaluate_run.'.$run['run_id'], ['status' => 'running', 'total' => 10, 'processed' => 5, 'updated_at' => now()->toIso8601String()], 86400);
        $this->travel(2)->minutes();
        Queue::pushed(EvaluateMemberGradesJob::class)->last()->failed(new MaxAttemptsExceededException('워커가 죽은 뒤 재시도 초과'));
        $this->assertSame('running', $status(), '기록이 아직 움직일 수 있는 동안은 진행 중이다');

        $this->travel(9)->minutes();
        $this->assertSame('failed', $status(), '기록이 10분 넘게 멈추면 진행 조회가 실패를 알린다');
    }

    /**
     * 진행 조회가 멈춤 실패를 알리면 그 실행의 잠금도 회수한다 — 운영자가 실패 문구대로 바로 다시 실행하면 409 「이미 진행 중」이 아니라
     * 새 실행이 시작된다(PO 최종 결정 4). 아직 움직이는 실행의 잠금은 건드리지 않는다.
     *
     * @scenario case=member_grade_stalled_run_failure_releases_lock
     *
     * @effects member_grade_stalled_run_failure_releases_lock
     *
     * @return void 반환값 없음
     */
    public function test_stalled_failure_report_releases_run_lock(): void
    {
        config(['sirsoft-ecommerce.limits.member_grade_evaluate_sync_max' => 0]);
        Queue::fake();
        $this->member();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $run = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->json('data');
        $status = fn () => $this->actingAs($admin)->getJson(self::BASE.'/evaluate/runs/'.$run['run_id'])->assertOk()->json('data.status');

        // 첫 실행이 한 묶음을 처리하고 진행을 남긴 뒤 워커가 죽는다(작업의 failed 도 오지 않는다)
        app(CacheInterface::class)->put('member_grade.evaluate_run.'.$run['run_id'], ['status' => 'running', 'total' => 10, 'processed' => 5, 'updated_at' => now()->toIso8601String()], 86400);
        $this->travel(5)->minutes();
        $this->assertSame('running', $status());
        $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertStatus(409); // 움직일 수 있는 동안은 잠금 유지

        $this->travel(6)->minutes();
        $this->assertSame('failed', $status(), '멈춤 실패를 알린다');
        $this->assertSame('failed', $status(), '실패는 기록으로 남아 다시 물어도 같다');

        $again = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->json('data');
        $this->assertSame('queued', $again['status'], '실패를 알린 뒤 바로 다시 실행된다(잠금 회수)');
        $this->assertNotSame($run['run_id'], $again['run_id']);
    }

    /**
     * 큐 산정을 받을 워커가 없으면 실행 응답과 진행 조회가 `worker_missing` 을 알린다 — [지금 산정] 창이 「0/N」에서 말없이 멈추지 않고
     * 워커가 없다고 안내한다(PO 최종 결정 5). 워커 생존 신호가 들어오면 안내는 사라지고, null 드라이버는 늘 없음이다.
     *
     * @scenario case=member_grade_queued_run_reports_missing_worker
     *
     * @effects member_grade_queued_run_reports_missing_worker
     *
     * @return void 반환값 없음
     */
    public function test_queued_run_reports_missing_worker(): void
    {
        config(['sirsoft-ecommerce.limits.member_grade_evaluate_sync_max' => 0, 'queue.default' => 'database']);
        Queue::fake();
        $this->member();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $cache = app(CacheInterface::class);
        $beatKey = 'queue:heartbeat:database:'.(config('queue.connections.database.queue') ?: 'default');
        $cache->forget($beatKey);

        $run = $this->actingAs($admin)->postJson(self::BASE.'/evaluate/run')->assertOk()->json('data');
        $this->assertSame('queued', $run['status']);
        $this->assertTrue($run['worker_missing'], '생존 신호가 없으면 워커 없음');
        $state = fn () => $this->actingAs($admin)->getJson(self::BASE.'/evaluate/runs/'.$run['run_id'])->assertOk()->json('data');
        $this->assertTrue($state()['worker_missing']);

        // 워커가 뜨면 안내가 사라진다
        $cache->put($beatKey, now()->getTimestamp(), 3600);
        $this->assertFalse($state()['worker_missing'], '생존 신호가 있으면 안내 없음');

        // 낡은 생존 신호(기준 초 넘김)는 없음과 같다
        $cache->put($beatKey, now()->subSeconds((int) config('queue.worker_registry.heartbeat_stale_seconds', 300) + 1)->getTimestamp(), 3600);
        $this->assertTrue($state()['worker_missing']);

        // null 드라이버는 작업이 버려지므로 늘 없음
        config(['queue.default' => 'null', 'queue.connections.null' => ['driver' => 'null']]);
        $this->assertTrue($state()['worker_missing']);
    }

    /**
     * 상시할인 규칙으로 0원이 되는 상품이 있으면 확인을 켠 저장은 409 로 알리고 저장하지 않는다. 등급 할인 제외 상품과 꺼진 규칙은 보지 않는다.
     *
     * @scenario case=grade_zero_price_check
     *
     * @effects grade_zero_price_discount_asks_before_saving
     *
     * @return void 반환값 없음
     */
    public function test_zero_price_rule_asks_before_saving(): void
    {
        $cheap = ProductFactory::new()->create(['name' => ['ko' => '싼 상품', 'en' => 'Cheap'], 'list_price' => 1000, 'selling_price' => 1000]);
        ProductFactory::new()->create(['list_price' => 1000, 'selling_price' => 1000, 'exclude_grade_discount' => true]);
        ProductFactory::new()->create(['list_price' => 5000, 'selling_price' => 5000]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $body = fn (array $rule, bool $check = true) => [
            'name' => ['ko' => '영원 등급', 'en' => 'Zero'], 'rank' => 60, 'badge_color' => '#101828', 'zero_price_check' => $check,
            'is_invite_only' => true, 'transition_mode' => 'auto', 'condition_logic' => 'and', 'conditions' => [],
            'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
            'discount_rules' => [$rule + ['name' => ['ko' => '정액', 'en' => 'Fixed'], 'discount_type' => 'fixed', 'discount_value' => 1000]],
        ];
        $before = MemberGrade::query()->count();

        $response = $this->actingAs($admin)->postJson(self::BASE, $body([]))->assertStatus(409);
        $this->assertSame([$cheap->id], array_column($response->json('errors.zero_price.products'), 'id'));
        $this->assertSame($before, MemberGrade::query()->count(), '확인을 받기 전에는 저장하지 않는다');

        $id = $this->actingAs($admin)->postJson(self::BASE, $body(['is_active' => false]))->assertSuccessful()->json('data.id');
        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, $body(['discount_value' => 999]))->assertSuccessful();
        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, $body([]))->assertStatus(409);
        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, $body([], false))->assertSuccessful();
    }
}
