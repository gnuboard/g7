<?php

namespace Tests\Feature\Role;

use App\Enums\ExtensionOwnerType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\RegistrationRoleResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\PasswordPolicyFixtures;
use Tests\TestCase;

/**
 * 「가입 시 추가로 줄 역할」(7.2.2)을 고정합니다.
 *
 * 새 회원은 언제나 `user` 를 받고 고른 역할을 함께 받는다. 후보는 관리자 권한이 없는 활성 역할뿐이고, 후보에서 빠진
 * 역할은 조용히 무시된다(`user` 만). 관리자 회원 추가는 역할을 고르지 않으면 가입과 같고, 추가 역할은 권한 상한 검사에서
 * `user` 처럼 면제된다.
 */
class RegistrationExtraRoleTest extends TestCase
{
    use DatabaseTransactions;
    use PasswordPolicyFixtures;

    /** 고유 접미어 */
    private string $suffix;

    /**
     * 기본 역할과 가입을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = Str::lower(Str::random(6));
        $this->makeMember(['email' => "i935-er-seed-{$this->suffix}@example.com"]); // user 역할 보장
        $this->setSecurity(['registration_enabled' => true, 'register_rate_limit_per_minute' => 1000]);
    }

    /**
     * 역할을 만듭니다.
     *
     * @param  string  $identifier  식별자 앞부분
     * @param  string|null  $permissionType  붙일 권한 유형(admin|user, null 이면 권한 없음)
     * @param  bool  $active  활성 여부
     * @return Role 역할
     */
    private function role(string $identifier, ?string $permissionType = 'user', bool $active = true): Role
    {
        $role = Role::create([
            'identifier' => "i935-{$identifier}-{$this->suffix}",
            'name' => ['ko' => "i935 {$identifier}", 'en' => "i935 {$identifier}"],
            'description' => ['ko' => '시험', 'en' => 'Test'],
            'extension_type' => ExtensionOwnerType::Core,
            'extension_identifier' => 'core',
            'is_active' => $active,
        ]);

        if ($permissionType !== null) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "i935.{$permissionType}.{$this->suffix}"],
                [
                    'name' => ['ko' => '시험 권한', 'en' => 'Test permission'],
                    'description' => ['ko' => '시험', 'en' => 'Test'],
                    'extension_type' => ExtensionOwnerType::Core,
                    'extension_identifier' => 'core',
                    'type' => $permissionType,
                ],
            );
            $role->permissions()->sync([$permission->id]);
        }

        return $role->fresh();
    }

    /**
     * 공개 가입으로 회원을 만들고 역할 식별자를 돌려줍니다.
     *
     * @param  string  $local  메일 앞부분
     * @return array<int, string> 역할 식별자 (정렬)
     */
    private function signupRoles(string $local): array
    {
        $this->app['auth']->forgetGuards();
        $email = "i935-er-{$local}-{$this->suffix}@example.com";
        $this->postJson('/api/auth/register', [
            'name' => '가입자',
            'email' => $email,
            'password' => 'Iss935!policyAa1',
            'password_confirmation' => 'Iss935!policyAa1',
            'agree_terms' => true,
            'agree_privacy' => true,
        ])->assertCreated();

        return User::query()->where('email', $email)->firstOrFail()->roles->pluck('identifier')->sort()->values()->all();
    }

    /**
     * 고른 역할을 함께 받고, 고르지 않으면 user 만 받습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario extra_role=none|usable, path=public_signup
     *
     * @effects new_member_gets_user_and_extra_role
     */
    public function test_signup_gets_user_plus_selected_role(): void
    {
        $this->assertSame(['user'], $this->signupRoles('none'));

        $member = $this->role('member');
        $this->setSecurity(['registration_extra_role' => $member->identifier]);

        $this->assertSame(collect([$member->identifier, 'user'])->sort()->values()->all(), $this->signupRoles('extra'));
    }

    /**
     * 고른 역할이 비활성·관리자 권한 추가·삭제로 후보에서 빠지면 user 만 받고, 상태가 쓸 수 없음으로 바뀝니다.
     *
     * @return void 반환값 없음
     *
     * @scenario extra_role=unusable, path=public_signup
     *
     * @effects unusable_extra_role_falls_back_to_user_only
     */
    public function test_unusable_selected_role_falls_back_to_user_only(): void
    {
        $member = $this->role('fallback');
        $this->setSecurity(['registration_extra_role' => $member->identifier]);
        $resolver = app(RegistrationRoleResolver::class);
        $this->assertTrue($resolver->status()['usable']);

        $member->update(['is_active' => false]);
        $this->assertSame(['user'], $this->signupRoles('inactive'));
        $this->assertFalse($resolver->status()['usable']);

        $member->update(['is_active' => true]);
        $admin = Permission::firstOrCreate(['identifier' => "i935.admin.{$this->suffix}"], [
            'name' => ['ko' => '관리', 'en' => 'Admin'], 'description' => ['ko' => '관리', 'en' => 'Admin'],
            'extension_type' => ExtensionOwnerType::Core, 'extension_identifier' => 'core', 'type' => 'admin',
        ]);
        $member->permissions()->attach($admin->id);
        $this->assertSame(['user'], $this->signupRoles('admin-perm'));

        $this->setSecurity(['registration_extra_role' => 'i935-deleted-'.$this->suffix]);
        $this->assertSame(['user'], $this->signupRoles('deleted'));
        $this->assertFalse($resolver->status()['usable']);
    }

    /**
     * 관리자 회원 추가는 역할을 고르지 않으면 가입과 같고, 고르면 그 역할만 받습니다.
     *
     * 권한 상한이 낮은 관리자(역할 권한 없음)도 추가 역할 자동 부여는 막히지 않고, 추가 역할이 아닌 역할은 계속 상한 검사를 받습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario extra_role=usable, path=admin_create
     *
     * @effects admin_create_without_roles_matches_signup, extra_role_is_exempt_from_escalation_guard
     */
    public function test_admin_create_matches_signup_and_extra_role_is_exempt(): void
    {
        $member = $this->role('admin-create');
        $other = $this->role('other');
        $this->setSecurity(['registration_extra_role' => $member->identifier]);

        $actor = $this->makeLimitedAdmin(['core.users.create', 'core.users.read']);
        $token = $this->issueToken($actor);

        $email = "i935-er-admin-{$this->suffix}@example.com";
        $this->withToken($token)->postJson('/api/admin/users', [
            'name' => '관리자 추가',
            'email' => $email,
            'password' => 'Str0ng!Passw0rd@2026',
            'password_confirmation' => 'Str0ng!Passw0rd@2026',
        ])->assertCreated();
        $this->assertSame(
            collect([$member->identifier, 'user'])->sort()->values()->all(),
            User::query()->where('email', $email)->firstOrFail()->roles->pluck('identifier')->sort()->values()->all(),
        );

        // 명시 지정 — 추가 역할은 상한 면제, 다른 역할은 상한 검사(액터가 그 권한이 없어 403)
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/admin/users', [
            'name' => '명시 지정',
            'email' => "i935-er-explicit-{$this->suffix}@example.com",
            'password' => 'Str0ng!Passw0rd@2026',
            'password_confirmation' => 'Str0ng!Passw0rd@2026',
            'role_ids' => [$member->id],
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/admin/users', [
            'name' => '상한 초과',
            'email' => "i935-er-ceiling-{$this->suffix}@example.com",
            'password' => 'Str0ng!Passw0rd@2026',
            'password_confirmation' => 'Str0ng!Passw0rd@2026',
            'role_ids' => [$other->id],
        ])->assertForbidden();
    }

    /**
     * 저장 검증은 후보만 받고, 설정 응답 메타에 후보와 상태를 싣습니다.
     *
     * @return void 반환값 없음
     *
     * @effects extra_role_setting_accepts_only_candidates, settings_meta_exposes_role_options_and_status
     */
    public function test_setting_accepts_only_candidates_and_meta_lists_them(): void
    {
        // 관리자를 먼저 만든다 — 관리자 준비가 돌리는 권한 시더는 선언 밖의 core 권한(아래 시험 권한)을 정리한다
        $token = $this->issueToken($this->makeAdmin(['email' => "i935-er-settings-{$this->suffix}@example.com"]));
        $member = $this->role('candidate');
        $adminRole = $this->role('has-admin', 'admin');
        $inactive = $this->role('inactive', 'user', false);

        foreach ([$adminRole->identifier, $inactive->identifier, 'guest', 'user', 'no-such-role'] as $bad) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->postJson('/api/admin/settings', [
                '_tab' => 'security',
                'security' => ['force_https' => false, 'login_attempt_enabled' => true, 'registration_extra_role' => $bad],
            ])->assertStatus(422)->assertJsonValidationErrors(['security.registration_extra_role']);
        }

        foreach ([$member->identifier, ''] as $good) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->postJson('/api/admin/settings', [
                '_tab' => 'security',
                'security' => ['force_https' => false, 'login_attempt_enabled' => true, 'registration_extra_role' => $good],
            ])->assertOk();
        }

        $this->app['auth']->forgetGuards();
        $meta = $this->withToken($token)->getJson('/api/admin/settings')->assertOk()->json('data._meta');
        $identifiers = collect($meta['registration_role_options'] ?? [])->pluck('identifier')->all();
        $this->assertContains($member->identifier, $identifiers);
        $this->assertNotContains($adminRole->identifier, $identifiers);
        $this->assertNotContains($inactive->identifier, $identifiers);
        $this->assertNotContains('admin', $identifiers);
        $this->assertNotContains('user', $identifiers);
        $this->assertArrayHasKey('usable', $meta['registration_extra_role_status'] ?? []);
    }

    /**
     * 저장해 둔 역할이 뒤에 쓸 수 없게 되어도 보안 탭의 다른 설정 저장을 막지 않습니다 — 화면이 예전 값을 그대로 다시 보내면
     * 「없음」으로 받아 저장합니다(새 회원은 이미 user 역할만 받고 있다). 저장돼 있지 않은 후보 밖 값은 여전히 거부합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario extra_role=unusable, path=settings_save
     *
     * @effects stale_unusable_extra_role_is_saved_as_none_without_blocking_other_settings
     */
    public function test_stale_unusable_role_resubmitted_by_the_screen_is_saved_as_none(): void
    {
        $token = $this->issueToken($this->makeAdmin(['email' => "i935-er-stale-{$this->suffix}@example.com"]));
        $member = $this->role('stale');
        $other = $this->role('other-off', 'user', false);

        $save = function (array $security) use ($token) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->postJson('/api/admin/settings', [
                '_tab' => 'security',
                'security' => ['force_https' => false, 'login_attempt_enabled' => true] + $security,
            ]);
        };
        $stored = function () use ($token) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->getJson('/api/admin/settings')->assertOk()->json('data.security');
        };

        $save(['registration_extra_role' => $member->identifier])->assertOk();
        $member->update(['is_active' => false]);

        // 화면은 불러온 값을 그대로 다시 보낸다 — 다른 칸(확인 제한)만 고친 저장
        $save(['registration_extra_role' => $member->identifier, 'register_check_rate_limit_per_minute' => 31])->assertOk();
        $after = $stored();
        $this->assertSame('', (string) ($after['registration_extra_role'] ?? ''));
        $this->assertSame(31, (int) $after['register_check_rate_limit_per_minute']);

        // 저장돼 있지 않은 후보 밖 값은 계속 거부한다
        $save(['registration_extra_role' => $other->identifier])
            ->assertStatus(422)->assertJsonValidationErrors(['security.registration_extra_role']);
    }
}
