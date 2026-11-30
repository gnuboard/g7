<?php

namespace Tests\Feature\Api\Profile;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use Database\Seeders\CoreFieldDefinitionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 회원이 고르는 프로필 공개 여부 — 내 정보 수정 저장, 재변경 기간, 관리자 경로 차단, 변경 액션 (7.2.2).
 */
class ProfileVisibilityUpdateTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{0: User, 1: bool}> 받은 변경 액션 */
    private array $announced = [];

    /**
     * 역할과 회원 항목을 시딩하고 변경 액션을 받아 적는다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(CoreFieldDefinitionSeeder::class);
        $this->announced = [];
        HookManager::addAction('core.user.profile_visibility_changed', function (User $user, bool $public) {
            $this->announced[] = [$user, $public];
        });
    }

    /**
     * 테스트가 건 구독자를 지운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        HookManager::clearAction('core.user.profile_visibility_changed');
        parent::tearDown();
    }

    /**
     * 일반 사용자 역할을 가진 회원을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  회원 속성
     * @return User 회원
     */
    private function member(array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['name' => '홍길동', 'nickname' => null]);
        $role = Role::where('identifier', 'user')->first();
        $user->roles()->attach($role->id, ['assigned_at' => now(), 'assigned_by' => null]);

        return $user->fresh();
    }

    /**
     * 본인 수정으로 공개 여부를 보냅니다.
     *
     * @param  User  $user  회원
     * @param  array<string, mixed>  $payload  추가 본문
     * @return TestResponse 응답
     */
    private function save(User $user, array $payload)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken)
            ->putJson('/api/me', ['name' => $user->name, 'email' => $user->email] + $payload);
    }

    /**
     * 재변경 기간이 0 이면 자유롭게 여러 번 바꾸고, 바꿀 때마다 변경 시각과 액션이 남는다. 응답에 새 값이 실린다.
     *
     * @scenario case=visibility_free_toggle
     *
     * @effects profile_public_saved_on_self_update, profile_public_changed_at_recorded, profile_visibility_action_fired_once_per_change
     *
     * @return void 반환값 없음
     */
    public function test_member_toggles_freely_when_interval_zero(): void
    {
        config(['g7_settings.core.member.profile_visibility_change_interval_days' => 0]);
        $user = $this->member();

        $this->save($user, ['profile_public' => false])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($user->fresh()->createToken('t')->plainTextToken)->getJson('/api/me')->assertOk()
            ->assertJsonPath('data.profile_public', false)
            ->assertJsonPath('data.profile_public_next_changeable_at', null);
        $this->assertFalse($user->fresh()->profile_public);
        $this->assertNotNull($user->fresh()->profile_public_changed_at);

        $this->save($user->fresh(), ['profile_public' => true])->assertOk();
        $this->save($user->fresh(), ['profile_public' => false])->assertOk();

        $this->assertCount(3, $this->announced);
        $this->assertSame([false, true, false], array_map(fn ($row) => $row[1], $this->announced));
    }

    /**
     * 재변경 기간 안에 다시 바꾸면 422 와 다음 가능 시각이고 값은 그대로다. 첫 변경은 기록이 없어 제한이 없다.
     *
     * @scenario case=visibility_interval_block
     *
     * @effects first_change_not_limited, change_within_interval_rejected_with_date, next_changeable_at_in_self_response
     *
     * @return void 반환값 없음
     */
    public function test_change_within_interval_is_rejected(): void
    {
        config(['g7_settings.core.member.profile_visibility_change_interval_days' => 7]);
        $user = $this->member();

        $this->save($user, ['profile_public' => false])->assertOk();

        $response = $this->save($user->fresh(), ['profile_public' => true]);
        $response->assertStatus(422)->assertJsonValidationErrors(['profile_public']);
        $this->assertStringContainsString(
            // 문구의 날짜는 사이트(사용자) 시간대다 — UTC 밤 시각이면 날짜가 하루 넘어간다.
            $user->fresh()->profile_public_changed_at->copy()->addDays(7)->setTimezone(TimezoneHelper::getUserTimezone())->format('Y-m-d'),
            $response->json('errors.profile_public.0'),
        );
        $this->assertFalse($user->fresh()->profile_public);

        $this->app['auth']->forgetGuards();
        $me = $this->withToken($user->fresh()->createToken('t')->plainTextToken)->getJson('/api/me')->assertOk();
        $this->assertNotNull($me->json('data.profile_public_next_changeable_at'));
        $this->assertCount(1, $this->announced);
    }

    /**
     * 같은 값을 보내거나 다른 칸만 고치면 변경 시각을 남기지 않는다(재변경 기간이 새로 시작되지 않는다).
     *
     * @scenario case=visibility_same_value
     *
     * @effects same_value_not_recorded, other_field_update_not_recorded
     *
     * @return void 반환값 없음
     */
    public function test_same_value_or_other_field_is_not_recorded(): void
    {
        config(['g7_settings.core.member.profile_visibility_change_interval_days' => 7]);
        $user = $this->member();

        $this->save($user, ['profile_public' => true])->assertOk();
        $this->save($user->fresh(), ['bio' => '소개를 고쳤습니다'])->assertOk();

        $this->assertNull($user->fresh()->profile_public_changed_at);
        $this->assertTrue($user->fresh()->profile_public);
        $this->assertSame([], $this->announced);
    }

    /**
     * 관리자 회원 수정 경로와 서비스의 관리자 표면으로 보낸 값은 버린다(관리자는 회원의 공개 여부를 바꾸지 않는다).
     *
     * @scenario case=visibility_admin_path
     *
     * @effects admin_path_cannot_change_visibility
     *
     * @return void 반환값 없음
     */
    public function test_admin_path_cannot_change_visibility(): void
    {
        $user = $this->member();

        app(UserService::class)->updateUser($user, ['profile_public' => false, 'profile_public_changed_at' => now()]);

        $this->assertTrue($user->fresh()->profile_public);
        $this->assertNull($user->fresh()->profile_public_changed_at);
        $this->assertSame([], $this->announced);
    }
}
