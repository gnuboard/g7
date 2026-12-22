<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Enums\PermissionType;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGradeHistory;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 고객 내 등급 API — 비회원 401, 내 등급 이력.
 */
class MemberGradeUserApiTest extends ModuleTestCase
{
    /**
     * 로그인하지 않은 요청은 내 등급·내 등급 이력 모두 401 이다.
     *
     * @scenario case=user_member_grade_guest_401
     *
     * @effects user_member_grade_guest_401
     *
     * @return void 반환값 없음
     */
    public function test_guest_gets_401_for_my_grade_and_history(): void
    {
        $this->getJson('/api/modules/sirsoft-ecommerce/user/member-grade')->assertUnauthorized();
        $this->getJson('/api/modules/sirsoft-ecommerce/user/member-grade/history')->assertUnauthorized();
    }

    /**
     * 내 등급 이력은 본인 행만 최신순(생성 시각 내림차순)으로, 이력 표 키(변경 전·후 등급과 동결 이름·사유·시각)만 싣고
     * 산정 지표(metrics)는 싣지 않으며, 건수(total)가 본인 행 수와 같다.
     *
     * @scenario case=user_member_grade_history
     *
     * @effects user_member_grade_history
     *
     * @return void 반환값 없음
     */
    public function test_history_returns_own_rows_newest_first_with_table_keys(): void
    {
        MemberGrade::query()->delete();
        $basic = MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $silver = MemberGrade::create(['name' => ['ko' => '실버'], 'rank' => 2]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 3]);
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-member-grade.read'],
            ['name' => ['ko' => '내 등급 조회', 'en' => 'View My Grade'], 'type' => PermissionType::User]
        );
        Role::where('identifier', 'user')->first()->permissions()->syncWithoutDetaching([$permission->id]);
        $user = $this->createUser();
        $other = $this->createUser();
        $row = fn (int $userId, MemberGrade $from, MemberGrade $to, string $reason, string $at) => UserGradeHistory::query()->create([
            'user_id' => $userId, 'from_grade_id' => $from->id, 'to_grade_id' => $to->id,
            'from_grade_name' => $from->name, 'to_grade_name' => $to->name,
            'reason_type' => $reason, 'reason' => null, 'actor_id' => null, 'metrics' => ['purchase_amount' => 1], 'created_at' => $at,
        ]);
        $oldest = $row($user->id, $basic, $silver, 'promoted', '2026-01-01 10:00:00');
        $newest = $row($user->id, $gold, $silver, 'demoted', '2026-03-01 10:00:00');
        $middle = $row($user->id, $silver, $gold, 'manual', '2026-02-01 10:00:00');
        $row($other->id, $basic, $gold, 'manual', '2026-04-01 10:00:00');

        $response = $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/user/member-grade/history')->assertOk();

        $this->assertSame([$newest->id, $middle->id, $oldest->id], array_column($response->json('data.data'), 'id'), '본인 행만 최신순');
        $this->assertSame(3, (int) $response->json('data.total'));
        $first = $response->json('data.data.0');
        $this->assertEqualsCanonicalizing(
            ['id', 'user_id', 'from_grade_id', 'to_grade_id', 'from_grade_name', 'to_grade_name', 'reason_type', 'reason', 'actor_id', 'created_at', 'created_at_formatted', 'created_date_formatted'],
            array_keys($first),
            '이력 표 키만 — 산정 지표(metrics)는 싣지 않는다'
        );
        $this->assertSame((int) $gold->id, (int) $first['from_grade_id']);
        $this->assertSame((int) $silver->id, (int) $first['to_grade_id']);
        $this->assertSame('실버', $first['to_grade_name']['ko']);
        $this->assertSame('demoted', $first['reason_type']);
    }

    /**
     * 이력 날짜는 사용자 시간대로 서버가 만든 값이다 — UTC 원본을 잘라 쓰면 한국 시각 0~9시(정기 산정 03:30 포함)
     * 이력이 전날로 보인다(계획 5-8 등급 이력 날짜, 화면에는 서버가 만든 *_formatted 를 바인딩).
     *
     * @return void 반환값 없음
     *
     * @scenario case=member_grade_history_dates_in_user_timezone
     *
     * @effects member_grade_history_dates_in_user_timezone
     */
    public function test_history_dates_are_formatted_in_user_timezone(): void
    {
        MemberGrade::query()->delete();
        $basic = MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $silver = MemberGrade::create(['name' => ['ko' => '실버'], 'rank' => 2]);
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-member-grade.read'],
            ['name' => ['ko' => '내 등급 조회', 'en' => 'View My Grade'], 'type' => PermissionType::User]
        );
        Role::where('identifier', 'user')->first()->permissions()->syncWithoutDetaching([$permission->id]);
        $user = $this->createUser();
        config(['app.default_user_timezone' => 'Asia/Seoul']);
        app()->forgetInstance('user_timezone');
        // UTC 2026-11-30 18:30 = 한국 2026-12-01 03:30 (정기 산정 시각)
        UserGradeHistory::query()->create([
            'user_id' => $user->id, 'from_grade_id' => $basic->id, 'to_grade_id' => $silver->id,
            'from_grade_name' => $basic->name, 'to_grade_name' => $silver->name,
            'reason_type' => 'promoted', 'reason' => null, 'actor_id' => null, 'created_at' => '2026-11-30 18:30:00',
        ]);

        $first = $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/user/member-grade/history')->assertOk()->json('data.data.0');

        $this->assertSame('2026-12-01', $first['created_date_formatted']);
        $this->assertSame('2026-12-01 03:30:00', $first['created_at_formatted']);
    }

    /**
     * 비회원 401 은 세 겹이 함께 막는다 — 라우트의 로그인 확인(`auth:sanctum`), 라우트의 권한 확인(`permission:user,…`), 컨트롤러 부모의 로그인 확인.
     * 어느 하나를 빼도 응답은 401 이라 응답만으로는 빠진 것을 못 잡으므로, 라우트에 두 확인이 선언되어 있는지와 비회원 역할에 권한을 줘도
     * 로그인 확인이 막는지를 따로 본다.
     *
     * @scenario case=user_member_grade_guest_401
     *
     * @effects user_member_grade_guest_401
     *
     * @return void 반환값 없음
     */
    public function test_guest_block_layers_are_declared_on_routes(): void
    {
        foreach (['user/member-grade', 'user/member-grade/history'] as $path) {
            $route = Route::getRoutes()->match(Request::create('/api/modules/sirsoft-ecommerce/'.$path, 'GET'));
            $declared = $route->middleware();
            $this->assertContains('auth:sanctum', $declared, "{$path} 라우트의 로그인 확인");
            $this->assertContains('permission:user,sirsoft-ecommerce.user-member-grade.read', $declared, "{$path} 라우트의 권한 확인");
        }

        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-member-grade.read'],
            ['name' => ['ko' => '내 등급 조회', 'en' => 'View My Grade'], 'type' => PermissionType::User]
        );
        Role::where('identifier', 'guest')->firstOrFail()->permissions()->syncWithoutDetaching([$permission->id]);
        PermissionMiddleware::clearGuestRoleCache();
        $this->getJson('/api/modules/sirsoft-ecommerce/user/member-grade')->assertUnauthorized();
        $this->getJson('/api/modules/sirsoft-ecommerce/user/member-grade/history')->assertUnauthorized();
        PermissionMiddleware::clearGuestRoleCache();
    }
}
