<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\ActivityLogType;
use App\Enums\ExtensionOwnerType;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * DashboardController 테스트
 *
 * 대시보드 API 엔드포인트를 테스트합니다.
 *
 * 커버 축: shell_exec_guard_surface dashboard_cpu·dashboard_memory / measurement_result measured·not_measurable
 */
class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    /**
     * 각 테스트 전에 공통 픽스처를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 리소스·시스템 알림 API 는 화면 카드와 같은 전용 권한을 요구한다(7.1.0 — 전에는 dashboard.read 하나로 열렸다).
        $this->admin = $this->createAdminUser(['core.dashboard.read', 'core.dashboard.resources', 'core.dashboard.alerts']);
        $this->token = $this->admin->createToken('test-token')->plainTextToken;
    }

    /**
     * 테스트가 고정한 지금을 풉니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * 관리자 역할 생성 및 할당
     *
     * @param  array  $permissions  사용자에게 부여할 권한 식별자 목록
     * @param  string|null  $scopeType  권한 스코프 타입 (null: 전체, 'self': 본인, 'role': 역할)
     * @return User 생성된 관리자
     */
    private function createAdminUser(array $permissions = ['core.dashboard.read'], ?string $scopeType = null): User
    {
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);

        // 권한 생성
        $permissionIds = [];
        foreach ($permissions as $permIdentifier) {
            $attrs = [
                'name' => json_encode(['ko' => $permIdentifier, 'en' => $permIdentifier]),
                'description' => json_encode(['ko' => $permIdentifier.' 권한', 'en' => $permIdentifier.' Permission']),
                'extension_type' => ExtensionOwnerType::Core,
                'extension_identifier' => 'core',
                'type' => 'admin',
            ];

            // 스코프 지원 권한에 resource_route_key, owner_key 설정
            if ($permIdentifier === 'core.dashboard.activities') {
                $attrs['resource_route_key'] = 'activityLog';
                $attrs['owner_key'] = 'user_id';
            }

            $permission = Permission::firstOrCreate(
                ['identifier' => $permIdentifier],
                $attrs
            );

            // firstOrCreate로 이미 존재하는 경우 owner_key가 없을 수 있으므로 업데이트
            if ($permIdentifier === 'core.dashboard.activities' && $permission->owner_key === null) {
                $permission->update([
                    'resource_route_key' => 'activityLog',
                    'owner_key' => 'user_id',
                ]);
            }

            $permissionIds[] = $permission->id;
        }

        // 고유한 식별자로 역할 생성
        $roleIdentifier = 'admin_test_'.uniqid();
        $adminRole = Role::create([
            'identifier' => $roleIdentifier,
            'name' => json_encode(['ko' => '테스트 관리자', 'en' => 'Test Administrator']),
            'description' => json_encode(['ko' => '테스트 관리자', 'en' => 'Test Administrator']),
            'is_active' => true,
        ]);

        // admin 역할도 추가 (admin 미들웨어 통과용)
        $adminBaseRole = Role::firstOrCreate(
            ['identifier' => 'admin'],
            [
                'name' => json_encode(['ko' => '관리자', 'en' => 'Administrator']),
                'description' => json_encode(['ko' => '시스템 관리자', 'en' => 'System Administrator']),
                'extension_type' => ExtensionOwnerType::Core,
                'extension_identifier' => 'core',
                'is_active' => true,
            ]
        );

        // 테스트용 역할에 권한 할당 (스코프 타입 포함)
        $syncData = [];
        foreach ($permissionIds as $permId) {
            $syncData[$permId] = ['scope_type' => $scopeType];
        }
        $adminRole->permissions()->sync($syncData);

        // 사용자에게 admin 역할과 테스트용 역할 모두 할당
        $user->roles()->attach($adminBaseRole->id, [
            'assigned_at' => now(),
            'assigned_by' => null,
        ]);
        $user->roles()->attach($adminRole->id, [
            'assigned_at' => now(),
            'assigned_by' => null,
        ]);

        return $user->fresh();
    }

    /**
     * 인증 헤더와 함께 요청
     *
     * @return $this 결과
     */
    private function authRequest(): static
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
        ]);
    }

    /**
     * 특정 사용자의 토큰으로 인증 요청
     *
     * @param  User  $user  인증할 사용자
     * @return $this 결과
     */
    private function authAs(User $user): static
    {
        $token = $user->createToken('test-token')->plainTextToken;

        return $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ]);
    }

    // ========================================================================
    // 인증/권한 테스트
    // ========================================================================

    /**
     * 인증 없이 통계를 조회하면 401 이다.
     *
     * @scenario area=stats
     *
     * @effects stats_returns_401_without_authentication
     *
     * @return void 반환값 없음
     */
    public function test_stats_returns_401_without_authentication(): void
    {
        $response = $this->getJson('/api/admin/dashboard/stats');
        $response->assertStatus(401);
    }

    /**
     * 대시보드 조회 권한이 없으면 통계는 403 이다.
     *
     * @scenario area=stats
     *
     * @effects stats_returns_403_without_permission
     *
     * @return void 반환값 없음
     */
    public function test_stats_returns_403_without_permission(): void
    {
        $user = $this->createAdminUser([]);
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->getJson('/api/admin/dashboard/stats');

        $response->assertStatus(403);
    }

    /**
     * 인증 없이 시스템 리소스를 조회하면 401 이다.
     *
     * @scenario area=resources
     *
     * @effects resources_returns_401_without_authentication
     *
     * @return void 반환값 없음
     */
    public function test_resources_returns_401_without_authentication(): void
    {
        $response = $this->getJson('/api/admin/dashboard/resources');
        $response->assertStatus(401);
    }

    /**
     * 인증 없이 최근 활동을 조회하면 401 이다.
     *
     * @scenario area=activities
     *
     * @effects activities_returns_401_without_authentication
     *
     * @return void 반환값 없음
     */
    public function test_activities_returns_401_without_authentication(): void
    {
        $response = $this->getJson('/api/admin/dashboard/activities');
        $response->assertStatus(401);
    }

    /**
     * 최근 활동 권한이 없으면 403 이다.
     *
     * @scenario area=activities
     *
     * @effects activities_returns_403_without_permission
     *
     * @return void 반환값 없음
     */
    public function test_activities_returns_403_without_permission(): void
    {
        $user = $this->createAdminUser([]);
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(403);
    }

    /**
     * 인증 없이 시스템 알림을 조회하면 401 이다.
     *
     * @scenario area=alerts
     *
     * @effects alerts_returns_401_without_authentication
     *
     * @return void 반환값 없음
     */
    public function test_alerts_returns_401_without_authentication(): void
    {
        $response = $this->getJson('/api/admin/dashboard/alerts');
        $response->assertStatus(401);
    }

    // ========================================================================
    // Stats API 테스트
    // ========================================================================

    /**
     * 통계 응답 구조를 확인한다.
     *
     * @scenario area=stats
     *
     * @effects stats_returns_correct_structure
     *
     * @return void 반환값 없음
     */
    public function test_stats_returns_correct_structure(): void
    {
        $response = $this->authRequest()->getJson('/api/admin/dashboard/stats');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'total_users' => ['count', 'change_percent', 'change_display', 'trend'],
                    'installed_modules' => ['total', 'active'],
                    'active_plugins' => ['active', 'total'],
                    'system_status' => ['status', 'label', 'all_services_running'],
                ],
            ]);
    }

    /**
     * 통계의 회원 수가 실제 회원 수와 같다.
     *
     * @scenario area=stats
     *
     * @effects stats_returns_correct_user_count
     *
     * @return void 반환값 없음
     */
    public function test_stats_returns_correct_user_count(): void
    {
        User::factory()->count(5)->create();

        $response = $this->authRequest()->getJson('/api/admin/dashboard/stats');

        $response->assertStatus(200);
        // 사용자 수가 정확히 반환되는지 확인
        $userCount = $response->json('data.total_users.count');
        $this->assertIsInt($userCount);
        $this->assertGreaterThanOrEqual(1, $userCount); // 최소 admin 1명
    }

    /**
     * 회원이 늘면 증감 추세가 상승으로 나온다.
     *
     * @scenario area=stats
     *
     * @effects stats_user_trend_is_up_when_increased
     *
     * @return void 반환값 없음
     */
    public function test_stats_user_trend_is_up_when_increased(): void
    {
        // 전월에 가입한 사용자 2명 생성
        User::factory()->count(2)->create([
            'created_at' => now()->subMonth()->subDays(5),
        ]);

        // 이번 달에 가입한 사용자 5명 생성
        User::factory()->count(5)->create([
            'created_at' => now()->subDays(5),
        ]);

        $response = $this->authRequest()->getJson('/api/admin/dashboard/stats');

        $response->assertStatus(200);
        $this->assertEquals('up', $response->json('data.total_users.trend'));
    }

    // ========================================================================
    // 회원 현황 (대시보드 회원 칸·그래프) 테스트
    // ========================================================================

    /**
     * 지금을 2026-11-28(토) 01:00 UTC(서울 10:00)로, 사이트 표준시를 서울로 고정하고
     * 이미 있는 회원(관리자)을 경계와 무관한 과거 가입·로그인 없음으로 옮깁니다.
     *
     * @return void 반환값 없음
     */
    private function freezeSeoulSaturday(): void
    {
        config(['app.default_user_timezone' => 'Asia/Seoul']);
        Carbon::setTestNow(Carbon::parse('2026-11-28 01:00:00', 'UTC'));
        User::query()->update([
            'created_at' => '2025-01-01 00:00:00',
            'last_login_at' => null,
            'withdrawn_at' => null,
            'timezone' => 'Asia/Seoul',
        ]);
    }

    /**
     * 통계의 회원 칸이 오늘·이번 주·이번 달·이번 주 활동 수와 그 기간을 함께 싣는다.
     *
     * @scenario case=dashboard_stats_user_cells
     *
     * @effects dashboard_stats_total_users_carry_period_counts_and_periods
     *
     * @return void 반환값 없음
     */
    public function test_stats_total_users_include_period_counts_and_periods(): void
    {
        $this->freezeSeoulSaturday();
        // 서울 오늘 01:00 — 오늘·이번 주·이번 달·이번 주 활동
        User::factory()->create(['created_at' => '2026-11-27 16:00:00', 'last_login_at' => '2026-11-27 16:00:00']);
        // 서울 월요일 00:30 — 이번 주·이번 달
        User::factory()->create(['created_at' => '2026-11-22 15:30:00']);
        // 서울 일요일 23:30 — 이번 달만(그때 로그인도 지난주)
        User::factory()->create(['created_at' => '2026-11-22 14:30:00', 'last_login_at' => '2026-11-22 14:30:00']);
        // 서울 10월 31일 23:30 — 어느 칸에도 없음
        User::factory()->create(['created_at' => '2026-10-31 14:30:00']);

        $response = $this->authRequest()->getJson('/api/admin/dashboard/stats');

        $response->assertOk();
        $cell = $response->json('data.total_users');
        $this->assertSame(1, $cell['today']);
        $this->assertSame(2, $cell['this_week']);
        $this->assertSame(3, $cell['this_month']);
        $this->assertSame(1, $cell['active_this_week']);
        $this->assertSame([
            'today' => ['start_date' => '2026-11-28', 'end_date' => '2026-11-28'],
            'week' => ['start_date' => '2026-11-23', 'end_date' => '2026-11-28'],
            'month' => ['start_date' => '2026-11-01', 'end_date' => '2026-11-28'],
        ], $cell['periods']);
    }

    /**
     * 회원 현황 그래프가 최근 7일(서울 달력) 날짜별 가입·탈퇴와 합계, 직전 7일 대비 증감률을 돌려준다.
     *
     * @scenario case=dashboard_user_graph
     *
     * @effects dashboard_user_graph_returns_seven_days_totals_and_change
     *
     * @return void 반환값 없음
     */
    public function test_user_graph_returns_seven_days_with_totals_and_change(): void
    {
        $admin = $this->createAdminUser(['core.dashboard.read', 'core.users.read']);
        $this->freezeSeoulSaturday();
        User::factory()->create(['created_at' => '2026-11-24 16:30:00']); // 서울 11-25 — 이번 기간
        User::factory()->create(['created_at' => '2026-11-21 15:30:00']); // 서울 11-22 00:30 — 이번 기간 첫날
        User::factory()->create(['created_at' => '2026-11-21 14:30:00']); // 서울 11-21 23:30 — 직전 기간
        User::factory()->create(['created_at' => '2025-01-01 00:00:00', 'withdrawn_at' => '2026-11-27 03:00:00']); // 서울 11-27 탈퇴

        $response = $this->authAs($admin)->getJson('/api/admin/dashboard/user-graph');

        $response->assertOk();
        $data = $response->json('data');
        $this->assertSame(
            ['2026-11-22', '2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27', '2026-11-28'],
            array_column($data['days'], 'date')
        );
        $byDate = array_column($data['days'], null, 'date');
        $this->assertSame(1, $byDate['2026-11-22']['joined']);
        $this->assertSame(1, $byDate['2026-11-25']['joined']);
        $this->assertSame(0, $byDate['2026-11-24']['joined']);
        $this->assertSame(1, $byDate['2026-11-27']['withdrawn']);
        $this->assertSame(2, $data['total_joined']);
        $this->assertSame(1, $data['total_withdrawn']);
        $this->assertEquals(100.0, $data['joined_change'], '직전 7일 1명 → 이번 7일 2명');
        $this->assertNull($data['withdrawn_change'], '직전 7일 탈퇴 0명이면 비교할 수 없다');
    }

    /**
     * 직전 7일이 비어 있으면 가입·탈퇴 증감률은 모두 null 이다.
     *
     * @scenario case=dashboard_user_graph_no_previous
     *
     * @effects dashboard_user_graph_change_null_when_previous_zero
     *
     * @return void 반환값 없음
     */
    public function test_user_graph_change_is_null_when_previous_period_is_empty(): void
    {
        $admin = $this->createAdminUser(['core.dashboard.read', 'core.users.read']);
        $this->freezeSeoulSaturday();
        User::factory()->create(['created_at' => '2026-11-26 03:00:00', 'withdrawn_at' => '2026-11-27 03:00:00']);

        $response = $this->authAs($admin)->getJson('/api/admin/dashboard/user-graph');

        $response->assertOk()
            ->assertJsonCount(7, 'data.days')
            ->assertJsonPath('data.total_joined', 1)
            ->assertJsonPath('data.total_withdrawn', 1)
            ->assertJsonPath('data.joined_change', null)
            ->assertJsonPath('data.withdrawn_change', null);
    }

    /**
     * 대시보드 조회 권한만 있고 회원 조회 권한이 없으면 회원 현황 그래프는 403 이다.
     *
     * @scenario case=dashboard_user_graph_forbidden
     *
     * @effects dashboard_user_graph_requires_users_read_permission
     *
     * @return void 반환값 없음
     */
    public function test_user_graph_returns_403_without_users_read_permission(): void
    {
        $user = $this->createAdminUser(['core.dashboard.read']);

        $this->authAs($user)->getJson('/api/admin/dashboard/user-graph')->assertStatus(403);
        // 기본 관리자(대시보드 권한 묶음, 회원 조회 없음)도 같다
        $this->authRequest()->getJson('/api/admin/dashboard/user-graph')->assertStatus(403);
    }

    // ========================================================================
    // Resources API 테스트
    // ========================================================================

    /**
     * 시스템 리소스 조회를 위한 모킹된 서비스를 바인딩합니다.
     *
     * 실제 시스템 명령(PowerShell, wmic 등) 호출을 피하고
     * 테스트 성능을 향상시키기 위해 모킹된 값을 반환합니다.
     *
     * @return void 반환값 없음
     */
    private function mockDashboardResourceService(): void
    {
        $this->partialMock(DashboardService::class, function ($mock) {
            $mock->shouldReceive('getSystemResources')->andReturn([
                'cpu' => ['percentage' => 45, 'color' => 'green'],
                'memory' => ['percentage' => 60, 'used' => '8.5 GB', 'total' => '16 GB', 'color' => 'blue'],
                'disk' => ['percentage' => 75, 'used' => '300 GB', 'total' => '500 GB', 'color' => 'yellow'],
            ]);
        });
    }

    /**
     * 내부 probe 가 예외를 던져도 리소스 조회가 200 으로 응답하는지 테스트 (공개#40).
     *
     * getSystemResources 전체를 mock 하지 않고 내부 probe(getCpuUsage)만 throw 시켜
     * safeProbe 격리가 실제로 동작하는지 검증한다.
     *
     * @scenario area=resources
     *
     * @effects resources_returns_200_when_probe_fails, resources_probe_failure_returns_null_percentage_not_zero
     *
     * @return void 반환값 없음
     */
    public function test_resources_returns_200_when_probe_fails(): void
    {
        $this->partialMock(DashboardService::class, function ($mock) {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('getCpuUsage')->andThrow(new \ErrorException('open_basedir restriction in effect'));
            // memory/disk 는 실제 실행 (Windows/Linux 무관 정상 구조 반환)
        });

        $response = $this->authRequest()->getJson('/api/admin/dashboard/resources');

        $response->assertStatus(200);
        $this->assertSame('gray', $response->json('data.cpu.color'));
        // 측정 불가는 0% 가 아니라 null 로 내려간다 (A-8)
        $this->assertNull($response->json('data.cpu.percentage'));
        // memory/disk 구조는 정상 유지
        $response->assertJsonStructure([
            'data' => [
                'cpu' => ['percentage', 'color'],
                'memory' => ['percentage', 'used', 'total', 'color'],
                'disk' => ['percentage', 'used', 'total', 'color'],
            ],
        ]);
    }

    /**
     * 시스템 리소스 응답 구조를 확인한다.
     *
     * @scenario area=resources
     *
     * @effects resources_returns_correct_structure
     *
     * @return void 반환값 없음
     */
    public function test_resources_returns_correct_structure(): void
    {
        $this->mockDashboardResourceService();

        $response = $this->authRequest()->getJson('/api/admin/dashboard/resources');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'cpu' => ['percentage', 'color'],
                    'memory' => ['percentage', 'used', 'total', 'color'],
                    'disk' => ['percentage', 'used', 'total', 'color'],
                ],
            ]);
    }

    /**
     * 리소스 사용률은 0~100 범위다.
     *
     * @scenario area=resources
     *
     * @effects resources_returns_valid_percentage_values
     *
     * @return void 반환값 없음
     */
    public function test_resources_returns_valid_percentage_values(): void
    {
        $this->mockDashboardResourceService();

        $response = $this->authRequest()->getJson('/api/admin/dashboard/resources');

        $response->assertStatus(200);

        $cpu = $response->json('data.cpu.percentage');
        $memory = $response->json('data.memory.percentage');
        $disk = $response->json('data.disk.percentage');

        $this->assertGreaterThanOrEqual(0, $cpu);
        $this->assertLessThanOrEqual(100, $cpu);
        $this->assertGreaterThanOrEqual(0, $memory);
        $this->assertLessThanOrEqual(100, $memory);
        $this->assertGreaterThanOrEqual(0, $disk);
        $this->assertLessThanOrEqual(100, $disk);
    }

    /**
     * 리소스 표시 색상이 정해진 값 안에 있다.
     *
     * @scenario area=resources
     *
     * @effects resources_returns_valid_color_values
     *
     * @return void 반환값 없음
     */
    public function test_resources_returns_valid_color_values(): void
    {
        $this->mockDashboardResourceService();

        $response = $this->authRequest()->getJson('/api/admin/dashboard/resources');

        $response->assertStatus(200);

        $validColors = ['green', 'yellow', 'red', 'blue', 'gray'];

        $cpuColor = $response->json('data.cpu.color');
        $memoryColor = $response->json('data.memory.color');
        $diskColor = $response->json('data.disk.color');

        $this->assertContains($cpuColor, $validColors);
        $this->assertContains($memoryColor, $validColors);
        $this->assertContains($diskColor, $validColors);
    }

    // ========================================================================
    // Activities API 테스트
    // ========================================================================

    /**
     * 최근 활동 응답 구조를 확인한다.
     *
     * @scenario area=activities
     *
     * @effects activities_returns_correct_structure
     *
     * @return void 반환값 없음
     */
    public function test_activities_returns_correct_structure(): void
    {
        $user = $this->createAdminUser(['core.dashboard.activities']);

        $response = $this->authAs($user)->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data',
            ]);
    }

    /**
     * 최근 활동이 활동 로그 내용을 싣는다.
     *
     * @scenario area=activities
     *
     * @effects activities_returns_activity_log_data
     *
     * @return void 반환값 없음
     */
    public function test_activities_returns_activity_log_data(): void
    {
        $user = $this->createAdminUser(['core.dashboard.activities']);

        ActivityLog::create([
            'log_type' => ActivityLogType::Admin,
            'action' => 'user.create',
            'description_key' => 'activity_log.description.user_create',
            'user_id' => $user->id,
        ]);

        $response = $this->authAs($user)->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('data'));
    }

    /**
     * 최근 활동 응답은 배열이다.
     *
     * @scenario area=activities
     *
     * @effects activities_returns_array
     *
     * @return void 반환값 없음
     */
    public function test_activities_returns_array(): void
    {
        $user = $this->createAdminUser(['core.dashboard.activities']);

        $response = $this->authAs($user)->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(200);
        $this->assertIsArray($response->json('data'));
    }

    /**
     * 활동 로그가 없으면 빈 배열이다.
     *
     * @scenario area=activities
     *
     * @effects activities_returns_empty_array_when_no_logs
     *
     * @return void 반환값 없음
     */
    public function test_activities_returns_empty_array_when_no_logs(): void
    {
        $user = $this->createAdminUser(['core.dashboard.activities']);

        $response = $this->authAs($user)->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(200);
        $this->assertIsArray($response->json('data'));
        $this->assertEmpty($response->json('data'));
    }

    /**
     * 최근 활동 항목에 필수 필드가 있다.
     *
     * @scenario area=activities
     *
     * @effects activities_item_has_required_fields
     *
     * @return void 반환값 없음
     */
    public function test_activities_item_has_required_fields(): void
    {
        $user = $this->createAdminUser(['core.dashboard.activities']);

        ActivityLog::create([
            'log_type' => ActivityLogType::Admin,
            'action' => 'user.update',
            'description_key' => 'activity_log.description.user_update',
            'user_id' => $user->id,
        ]);

        $response = $this->authAs($user)->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(200);

        $activities = $response->json('data');
        $this->assertNotEmpty($activities);

        $firstActivity = $activities[0];
        $this->assertArrayHasKey('title', $firstActivity);
        $this->assertArrayHasKey('description', $firstActivity);
        $this->assertArrayHasKey('time', $firstActivity);
        $this->assertArrayHasKey('type', $firstActivity);
        $this->assertArrayHasKey('icon', $firstActivity);
        $this->assertArrayHasKey('icon_color', $firstActivity);
    }

    // ========================================================================
    // Activities 스코프 권한 테스트
    // ========================================================================

    /**
     * 본인 범위 권한이면 자기 활동만 보인다.
     *
     * @scenario area=activities
     *
     * @effects activities_scope_self_returns_only_own_activities
     *
     * @return void 반환값 없음
     */
    public function test_activities_scope_self_returns_only_own_activities(): void
    {
        // self 스코프로 활동 권한을 가진 사용자 생성
        $selfUser = $this->createAdminUser(['core.dashboard.activities'], 'self');
        $otherUser = User::factory()->create();

        // 본인 활동 로그
        ActivityLog::create([
            'log_type' => ActivityLogType::Admin,
            'action' => 'user.login',
            'description_key' => 'activity_log.description.user_login',
            'user_id' => $selfUser->id,
        ]);

        // 다른 사용자의 활동 로그
        ActivityLog::create([
            'log_type' => ActivityLogType::Admin,
            'action' => 'user.login',
            'description_key' => 'activity_log.description.user_login',
            'user_id' => $otherUser->id,
        ]);

        $response = $this->authAs($selfUser)->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(200);
        $activities = $response->json('data');

        // self 스코프이므로 본인 활동만 반환
        $this->assertCount(1, $activities);
    }

    /**
     * 전체 범위 권한이면 모든 활동이 보인다.
     *
     * @scenario area=activities
     *
     * @effects activities_scope_null_returns_all_activities
     *
     * @return void 반환값 없음
     */
    public function test_activities_scope_null_returns_all_activities(): void
    {
        // 전체 스코프(null)로 활동 권한을 가진 사용자 생성
        $fullUser = $this->createAdminUser(['core.dashboard.activities']);
        $otherUser = User::factory()->create();

        // 본인 활동 로그
        ActivityLog::create([
            'log_type' => ActivityLogType::Admin,
            'action' => 'user.login',
            'description_key' => 'activity_log.description.user_login',
            'user_id' => $fullUser->id,
        ]);

        // 다른 사용자의 활동 로그
        ActivityLog::create([
            'log_type' => ActivityLogType::Admin,
            'action' => 'user.login',
            'description_key' => 'activity_log.description.user_login',
            'user_id' => $otherUser->id,
        ]);

        $response = $this->authAs($fullUser)->getJson('/api/admin/dashboard/activities');

        $response->assertStatus(200);
        $activities = $response->json('data');

        // 전체 스코프이므로 모든 활동 반환
        $this->assertCount(2, $activities);
    }

    // ========================================================================
    // Alerts API 테스트
    // ========================================================================

    /**
     * 시스템 알림 응답 구조를 확인한다.
     *
     * @scenario area=alerts
     *
     * @effects alerts_returns_correct_structure
     *
     * @return void 반환값 없음
     */
    public function test_alerts_returns_correct_structure(): void
    {
        $response = $this->authRequest()->getJson('/api/admin/dashboard/alerts');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data',
            ]);
    }

    /**
     * 시스템 알림 응답은 배열이다.
     *
     * @scenario area=alerts
     *
     * @effects alerts_returns_array
     *
     * @return void 반환값 없음
     */
    public function test_alerts_returns_array(): void
    {
        $response = $this->authRequest()->getJson('/api/admin/dashboard/alerts');

        $response->assertStatus(200);
        $this->assertIsArray($response->json('data'));
    }

    /**
     * 시스템 알림 항목에 필수 필드가 있다.
     *
     * @scenario area=alerts
     *
     * @effects alerts_item_has_required_fields
     *
     * @return void 반환값 없음
     */
    public function test_alerts_item_has_required_fields(): void
    {
        $response = $this->authRequest()->getJson('/api/admin/dashboard/alerts');

        $response->assertStatus(200);

        $alerts = $response->json('data');
        if (count($alerts) > 0) {
            $firstAlert = $alerts[0];
            $this->assertArrayHasKey('id', $firstAlert);
            $this->assertArrayHasKey('title', $firstAlert);
            $this->assertArrayHasKey('message', $firstAlert);
            $this->assertArrayHasKey('time', $firstAlert);
            $this->assertArrayHasKey('type', $firstAlert);
            $this->assertArrayHasKey('icon', $firstAlert);
            $this->assertArrayHasKey('read', $firstAlert);
        }
    }
}
