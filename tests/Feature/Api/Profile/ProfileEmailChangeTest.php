<?php

namespace Tests\Feature\Api\Profile;

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\PasswordPolicyFixtures;
use Tests\TestCase;

/**
 * 본인 API 의 메일 변경 차단(7.2.2)을 고정합니다.
 *
 * 마이페이지·관리자 수정 화면은 메일 칸을 잠갔지만 `PUT /api/me`·`PUT /api/user/profile` 은 다른 메일을 받아 소유 확인 없이
 * 저장했다. 본인 API 는 현재 메일만 받고, 관리자 API 는 그대로 바꿀 수 있어야 한다.
 */
class ProfileEmailChangeTest extends TestCase
{
    use DatabaseTransactions;
    use PasswordPolicyFixtures;

    /**
     * 회원 기본 권한(내 정보 수정 포함)을 깝니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * 두 본인 경로 모두 다른 메일을 422 로 거부하고, 대소문자만 다른 같은 메일은 받습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario path=self_update
     *
     * @effects self_api_rejects_email_change
     */
    public function test_self_api_rejects_email_change_but_accepts_same_email(): void
    {
        $suffix = Str::lower(Str::random(6));
        $member = $this->makeMember(['email' => "i935-pe-{$suffix}@example.com"]);
        $token = $this->issueToken($member);

        foreach (['/api/me', '/api/user/profile'] as $path) {
            $this->app['auth']->forgetGuards();
            $response = $this->withToken($token)->putJson($path, [
                'name' => $member->name,
                'email' => "i935-pe-other-{$suffix}@example.com",
            ]);
            $response->assertStatus(422)->assertJsonValidationErrors(['email']);
            $this->assertSame(__('user.validation.email_change_not_allowed'), $response->json('errors.email.0'), $path);
            $this->assertSame("i935-pe-{$suffix}@example.com", $member->fresh()->email, $path.' 거부된 요청이 메일을 바꿨습니다.');
        }

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson('/api/me', [
            'name' => '이름만 변경',
            'email' => strtoupper("i935-pe-{$suffix}").'@EXAMPLE.com ',
        ])->assertOk();
        $this->assertSame('이름만 변경', $member->fresh()->name);
    }

    /**
     * 관리자 API 는 회원 메일을 바꿀 수 있습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario path=admin_update_change
     *
     * @effects admin_api_still_changes_email
     */
    public function test_admin_api_still_changes_email(): void
    {
        $suffix = Str::lower(Str::random(6));
        $member = $this->makeMember(['email' => "i935-pa-{$suffix}@example.com"]);
        $token = $this->issueToken($this->makeAdmin(['email' => "i935-pa-admin-{$suffix}@example.com"]));

        $this->withToken($token)->putJson('/api/admin/users/'.$member->uuid, [
            'name' => $member->name,
            'email' => "i935-pa-new-{$suffix}@example.com",
            'role_ids' => $member->roles->pluck('id')->all(),
        ])->assertOk();

        $this->assertSame("i935-pa-new-{$suffix}@example.com", $member->fresh()->email);
    }
}
