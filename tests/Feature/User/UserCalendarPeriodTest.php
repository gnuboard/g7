<?php

namespace Tests\Feature\User;

use App\Enums\ExtensionOwnerType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Repositories\UserRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 회원 「이번 주」·「이번 달」이 달력 기준인지 검증한다.
 *
 * 기준 시각: 2026-11-25(수) 03:00 UTC = 서울 12:00. 서울 기준 이번 주 월요일 0시 = 2026-11-22 15:00 UTC,
 * 이번 달 1일 0시 = 2026-10-31 15:00 UTC. 롤링(지금부터 7일·한 달 전)이면 그 경계 앞의 가입자까지 센다.
 *
 * - 대시보드 공용 수치(getStatistics)는 사이트 표준시 달력
 * - 회원 목록 필터(date_filter)는 보는 사람의 계정 시간대 달력
 * - 「오늘 가입」(users_today)은 보는 사람의 오늘 그대로
 */
class UserCalendarPeriodTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 사이트 표준시를 서울로, 지금을 2026-11-25(수) 03:00 UTC 로 고정합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.default_user_timezone' => 'Asia/Seoul']);
        Carbon::setTestNow(Carbon::parse('2026-11-25 03:00:00', 'UTC'));
    }

    /**
     * 고정한 지금을 풉니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * 경계 양쪽에 가입자를 둔다 — 롤링이면 4명, 달력이면 주 1명·달 2명이 잡힌다.
     *
     * @return void 반환값 없음
     */
    private function seedBoundaryUsers(): void
    {
        // 서울 일요일 23:30 — 이번 주 아님(롤링 7일에는 들어감)
        User::factory()->create(['created_at' => '2026-11-22 14:30:00', 'last_login_at' => '2026-11-22 14:30:00']);
        // 서울 월요일 00:30 — 이번 주
        User::factory()->create(['created_at' => '2026-11-22 15:30:00', 'last_login_at' => '2026-11-22 15:30:00']);
        // 서울 10월 31일 23:30 — 이번 달 아님(롤링 한 달에는 들어감)
        User::factory()->create(['created_at' => '2026-10-31 14:30:00', 'last_login_at' => null]);
        // 서울 11월 1일 00:30 — 이번 달, 지난주
        User::factory()->create(['created_at' => '2026-10-31 15:30:00', 'last_login_at' => null]);
    }

    /**
     * 대시보드 회원 수치가 사이트 표준시 이번 주 월요일·이번 달 1일부터 센다.
     *
     * @scenario case=dashboard_site_calendar
     *
     * @effects dashboard_week_month_count_from_site_calendar_start
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function dashboard_statistics_use_site_timezone_calendar(): void
    {
        $this->seedBoundaryUsers();

        $stats = app(UserRepository::class)->getStatistics(false);

        $this->assertSame(1, $stats['users_this_week'], '서울 월요일 0시 이후 가입자만 이번 주');
        // 이번 달 = 11월 1일 00:30 + 월요일 00:30 + 일요일 23:30 (셋 다 11월)
        $this->assertSame(3, $stats['users_this_month'], '서울 11월 1일 0시 이후 가입자만 이번 달');
        $this->assertSame(1, $stats['active_users_this_week'], '서울 월요일 0시 이후 로그인만 이번 주 활동');
    }

    /**
     * 보는 사람 시간대가 달라도 대시보드 공용 수치는 사이트 표준시 달력이다.
     *
     * @scenario case=dashboard_viewer_differs
     *
     * @effects dashboard_counts_ignore_viewer_timezone
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function dashboard_statistics_follow_site_timezone_not_viewer(): void
    {
        // 보는 사람이 뉴욕이어도 대시보드 공용 수치는 서울 달력이다
        app()->instance('user_timezone', 'America/New_York');
        $this->seedBoundaryUsers();

        $stats = app(UserRepository::class)->getStatistics(false);

        $this->assertSame(1, $stats['users_this_week']);
        $this->assertSame(3, $stats['users_this_month']);
    }

    /**
     * 「오늘 가입」은 바꾸지 않았다 — 보는 사람의 오늘 그대로다.
     *
     * @scenario case=dashboard_today
     *
     * @effects users_today_unchanged_viewer_today
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function users_today_keeps_viewer_today(): void
    {
        // 서울 오늘(11-25) 00:10 = 11-24 15:10 UTC — 보는 사람(서울)의 오늘
        User::factory()->create(['created_at' => '2026-11-24 15:10:00']);
        // 서울 어제 23:50
        User::factory()->create(['created_at' => '2026-11-24 14:50:00']);

        $stats = app(UserRepository::class)->getStatistics(false);

        $this->assertSame(1, $stats['users_today']);
    }

    /**
     * 회원 조회 권한이 있는 관리자를 만든다 — 가입일은 경계와 무관한 과거로 둔다.
     *
     * @param  string  $timezone  관리자 계정 시간대
     * @return User 관리자
     */
    private function createAdmin(string $timezone): User
    {
        $user = User::factory()->create(['created_at' => '2025-01-01 00:00:00', 'timezone' => $timezone]);

        $permission = Permission::firstOrCreate(
            ['identifier' => 'core.users.read'],
            [
                'name' => ['ko' => '사용자 조회', 'en' => 'Read Users'],
                'description' => ['ko' => '사용자 목록 조회 권한', 'en' => 'Permission to read users'],
                'extension_type' => ExtensionOwnerType::Core,
                'extension_identifier' => 'core',
                'type' => 'admin',
            ]
        );
        $role = Role::firstOrCreate(
            ['identifier' => 'admin'],
            [
                'name' => ['ko' => '관리자', 'en' => 'Administrator'],
                'description' => ['ko' => '시스템 관리자', 'en' => 'System Administrator'],
                'extension_type' => ExtensionOwnerType::Core,
                'extension_identifier' => 'core',
                'type' => 'admin',
                'is_active' => true,
            ]
        );
        if (! $role->permissions()->where('permissions.id', $permission->id)->exists()) {
            $role->permissions()->attach($permission->id);
        }
        $user->roles()->attach($role->id, ['assigned_at' => now(), 'assigned_by' => null]);

        return $user->fresh();
    }

    /**
     * 목록 필터 결과 건수를 돌려준다.
     *
     * @param  User  $admin  보는 관리자
     * @param  string  $filter  date_filter 값
     * @return int 결과 건수
     */
    private function listTotal(User $admin, string $filter): int
    {
        $token = $admin->createToken('t')->plainTextToken;
        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->getJson('/api/admin/users?per_page=100&date_filter='.$filter);
        $response->assertOk();

        return (int) $response->json('data.pagination.total');
    }

    /**
     * 회원 목록 이번 주·이번 달 필터가 보는 사람(서울) 달력으로 센다.
     *
     * @scenario case=list_viewer_calendar
     *
     * @effects list_week_month_filter_from_viewer_calendar_start
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function list_filter_uses_viewer_calendar(): void
    {
        $admin = $this->createAdmin('Asia/Seoul');
        $this->seedBoundaryUsers();

        $this->assertSame(1, $this->listTotal($admin, 'week'), '보는 사람(서울) 이번 주 월요일부터');
        $this->assertSame(3, $this->listTotal($admin, 'month'), '보는 사람(서울) 이번 달 1일부터');
        $this->assertSame(5, $this->listTotal($admin, 'all'));
    }

    /**
     * 뉴욕 관리자의 목록 필터는 뉴욕 달력으로 센다.
     *
     * @scenario case=list_viewer_differs
     *
     * @effects list_filter_follows_viewer_timezone
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function list_filter_follows_viewer_timezone(): void
    {
        // 뉴욕 관리자: 지금 = 11-24(화) 22:00 → 이번 주 월요일 0시 = 11-23 05:00 UTC, 이번 달 1일 0시 = 11-01 04:00 UTC
        $admin = $this->createAdmin('America/New_York');
        User::factory()->create(['created_at' => '2026-11-23 04:30:00']); // 뉴욕 일요일 23:30 — 지난주
        User::factory()->create(['created_at' => '2026-11-23 05:30:00']); // 뉴욕 월요일 00:30 — 이번 주
        User::factory()->create(['created_at' => '2026-11-01 03:30:00']); // 뉴욕 10월 31일 23:30 — 지난달

        $this->assertSame(1, $this->listTotal($admin, 'week'));
        $this->assertSame(2, $this->listTotal($admin, 'month'));
    }

    /**
     * 통계 칸의 기간 — 오늘은 보는 사람의 오늘, 이번 주는 사이트 월요일부터, 이번 달은 사이트 1일부터 사이트 오늘까지.
     *
     * 기준 시각: 2026-11-28(토) 01:00 UTC = 서울 10:00.
     *
     * @scenario case=periods_site_calendar
     *
     * @effects statistics_periods_follow_site_calendar_and_viewer_today
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function statistics_periods_follow_site_calendar(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 01:00:00', 'UTC'));

        $periods = UserRepository::statisticsPeriods('Asia/Seoul', 'Asia/Seoul');

        $this->assertSame([
            'today' => ['start_date' => '2026-11-28', 'end_date' => '2026-11-28'],
            'week' => ['start_date' => '2026-11-23', 'end_date' => '2026-11-28'],
            'month' => ['start_date' => '2026-11-01', 'end_date' => '2026-11-28'],
        ], $periods);
    }

    /**
     * 자정 무렵 보는 사람 시간대가 사이트와 다르면 「오늘」만 보는 사람 날짜이고 주·달은 사이트 달력이다.
     *
     * 기준 시각: 2026-11-30 15:30 UTC = 서울 12-01(화) 00:30, 뉴욕 11-30(월) 10:30.
     *
     * @scenario case=periods_viewer_differs
     *
     * @effects statistics_periods_today_follows_viewer_near_midnight
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function statistics_periods_today_follows_viewer_when_timezones_differ(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 15:30:00', 'UTC'));

        $periods = UserRepository::statisticsPeriods('Asia/Seoul', 'America/New_York');

        $this->assertSame(['start_date' => '2026-11-30', 'end_date' => '2026-11-30'], $periods['today'], '보는 사람(뉴욕)의 오늘');
        $this->assertSame(['start_date' => '2026-11-30', 'end_date' => '2026-12-01'], $periods['week'], '서울 이번 주 월요일 ~ 서울 오늘');
        $this->assertSame(['start_date' => '2026-12-01', 'end_date' => '2026-12-01'], $periods['month'], '서울은 이미 12월');

        // 반대로 사이트가 뉴욕, 보는 사람이 서울이면 오늘은 서울 날짜, 주·달은 뉴욕 달력이다.
        $reverse = UserRepository::statisticsPeriods('America/New_York', 'Asia/Seoul');
        $this->assertSame(['start_date' => '2026-12-01', 'end_date' => '2026-12-01'], $reverse['today']);
        $this->assertSame(['start_date' => '2026-11-30', 'end_date' => '2026-11-30'], $reverse['week']);
        $this->assertSame(['start_date' => '2026-11-01', 'end_date' => '2026-11-30'], $reverse['month']);
    }

    /**
     * 날짜별 가입·탈퇴 수가 지정 시간대의 날짜 경계로 나뉘고, 빈 날짜도 0 으로 채워지며, 탈퇴는 withdrawn_at 으로 따로 센다.
     *
     * @scenario case=daily_counts_timezone_bucket
     *
     * @effects daily_join_withdraw_counts_bucket_by_timezone_and_zero_fill
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function daily_join_withdraw_counts_bucket_by_timezone(): void
    {
        User::factory()->create(['created_at' => '2026-11-24 16:30:00']); // 서울 11-25 01:30
        User::factory()->create(['created_at' => '2026-11-24 14:30:00']); // 서울 11-24 23:30
        User::factory()->create(['created_at' => '2026-11-26 15:30:00']); // 서울 11-27 00:30 — 범위 밖
        User::factory()->create(['created_at' => '2026-11-23 14:59:00']); // 서울 11-23 23:59 — 범위 밖
        // 가입은 오래전, 탈퇴는 서울 11-26 00:10
        User::factory()->create(['created_at' => '2025-01-01 00:00:00', 'withdrawn_at' => '2026-11-25 15:10:00']);

        $repository = app(UserRepository::class);

        $this->assertSame([
            '2026-11-24' => ['joined' => 1, 'withdrawn' => 0],
            '2026-11-25' => ['joined' => 1, 'withdrawn' => 0],
            '2026-11-26' => ['joined' => 0, 'withdrawn' => 1],
        ], $repository->getDailyJoinWithdrawCounts('2026-11-24', '2026-11-26', 'Asia/Seoul'));

        // 같은 기록을 UTC 달력으로 나누면 경계가 달라진다.
        $this->assertSame([
            '2026-11-24' => ['joined' => 2, 'withdrawn' => 0],
            '2026-11-25' => ['joined' => 0, 'withdrawn' => 1],
            '2026-11-26' => ['joined' => 1, 'withdrawn' => 0],
        ], $repository->getDailyJoinWithdrawCounts('2026-11-24', '2026-11-26', 'UTC'));

        // 기록 없는 기간도 날짜마다 0 으로 채운다.
        $this->assertSame([
            '2026-10-01' => ['joined' => 0, 'withdrawn' => 0],
            '2026-10-02' => ['joined' => 0, 'withdrawn' => 0],
        ], $repository->getDailyJoinWithdrawCounts('2026-10-01', '2026-10-02', 'Asia/Seoul'));
    }

    /**
     * 회원 목록 응답의 statistics 에 칸별 기간(periods)이 실린다.
     *
     * 기준 시각: 2026-11-25(수) 03:00 UTC = 서울 12:00.
     *
     * @scenario case=list_statistics_periods
     *
     * @effects users_list_statistics_carry_periods
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function users_list_statistics_include_periods(): void
    {
        $admin = $this->createAdmin('Asia/Seoul');
        $token = $admin->createToken('t')->plainTextToken;

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->getJson('/api/admin/users?per_page=10');

        $response->assertOk();
        $this->assertSame([
            'today' => ['start_date' => '2026-11-25', 'end_date' => '2026-11-25'],
            'week' => ['start_date' => '2026-11-23', 'end_date' => '2026-11-25'],
            'month' => ['start_date' => '2026-11-01', 'end_date' => '2026-11-25'],
        ], $response->json('data.statistics.periods'));
    }
}
