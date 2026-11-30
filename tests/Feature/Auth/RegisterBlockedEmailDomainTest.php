<?php

namespace Tests\Feature\Auth;

use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\PasswordPolicyFixtures;
use Tests\TestCase;

/**
 * 가입 금지 메일 도메인이 모든 가입·변경 경로에서 같게 막히는지 고정합니다 (7.2.2).
 *
 * 화면 경로(공개 가입·관리자 추가·수정)는 요청 규칙이, 요청을 거치지 않는 경로(확장이 부르는
 * `AuthService::register()`)는 서비스의 최종 방어선이 막는다. 한쪽만 막히면 일회용 메일이 다른 쪽
 * 경로로 조용히 들어온다.
 */
class RegisterBlockedEmailDomainTest extends TestCase
{
    use DatabaseTransactions;
    use PasswordPolicyFixtures;

    /** 이 실행의 고유 접미어 */
    private string $suffix;

    /**
     * 금지 목록을 켜고 공개 가입을 엽니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = Str::lower(Str::random(6));
        $this->setSecurity([
            'registration_enabled' => true,
            'registration_blocked_email_domains' => ['mailinator.com'],
            'register_rate_limit_per_minute' => 1000,
        ]);
    }

    /**
     * 공개 가입 요청 본문을 만듭니다.
     *
     * @param  string  $email  메일
     * @return array<string, mixed> 본문
     */
    private function signupBody(string $email): array
    {
        return [
            'name' => '가입자',
            'email' => $email,
            'password' => 'Iss935!policyAa1',
            'password_confirmation' => 'Iss935!policyAa1',
            'agree_terms' => true,
            'agree_privacy' => true,
        ];
    }

    /**
     * 공개 가입은 금지 도메인·하위 도메인을 이메일 칸 오류로 거부하고, 비슷한 이름은 받습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario path=public_signup, email_domain=exact|subdomain|lookalike
     *
     * @effects public_signup_rejects_blocked_domain
     */
    public function test_public_signup_rejects_blocked_domain(): void
    {
        $exact = "i935-{$this->suffix}@mailinator.com";
        $sub = "i935-{$this->suffix}@sub.mailinator.com";
        $lookalike = "i935-{$this->suffix}@notmailinator.com";

        $this->postJson('/api/auth/register', $this->signupBody($exact))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $response = $this->postJson('/api/auth/register', $this->signupBody($sub));
        $response->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertStringContainsString('sub.mailinator.com', $response->json('errors.email.0'));

        $this->assertDatabaseMissing('users', ['email' => $exact]);
        $this->assertDatabaseMissing('users', ['email' => $sub]);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/register', $this->signupBody($lookalike))->assertCreated();
        $this->assertDatabaseHas('users', ['email' => $lookalike]);
    }

    /**
     * 요청을 거치지 않는 가입(확장 경로)도 서비스가 막습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario path=register_direct, email_domain=subdomain
     *
     * @effects register_direct_rejects_blocked_domain
     */
    public function test_register_called_directly_rejects_blocked_domain(): void
    {
        $email = "i935-direct-{$this->suffix}@x.mailinator.com";

        try {
            app(AuthService::class)->register(['name' => '확장 가입', 'email' => $email], ['issue_token' => false, 'record_consents' => false]);
            $this->fail('금지 도메인 가입이 서비스 경로로 통과했습니다.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }

        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    /**
     * 목록이 비어 있으면 종전처럼 가입됩니다.
     *
     * @return void 반환값 없음
     *
     * @scenario path=public_signup, email_domain=not_listed
     *
     * @effects empty_domain_list_keeps_previous_behavior
     */
    public function test_empty_list_keeps_previous_behavior(): void
    {
        $this->setSecurity(['registration_blocked_email_domains' => []]);
        $email = "i935-empty-{$this->suffix}@mailinator.com";

        $this->postJson('/api/auth/register', $this->signupBody($email))->assertCreated();
        $this->assertDatabaseHas('users', ['email' => $email]);
    }

    /**
     * 관리자 추가·메일 변경은 거부하고, 이미 금지 도메인인 회원의 다른 칸 수정은 받습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario path=admin_create|admin_update_change|admin_update_keep, email_domain=exact
     *
     * @effects admin_create_and_change_reject_blocked_domain, existing_member_with_blocked_domain_keeps_editing
     */
    public function test_admin_paths_reject_new_blocked_domain_but_keep_existing_member_editable(): void
    {
        $token = $this->issueToken($this->makeAdmin(['email' => "i935-admin-{$this->suffix}@example.com"]));

        $this->withToken($token)->postJson('/api/admin/users', [
            'name' => '관리자 추가',
            'email' => "i935-new-{$this->suffix}@mailinator.com",
            'password' => 'Str0ng!Passw0rd@2026',
            'password_confirmation' => 'Str0ng!Passw0rd@2026',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $member = $this->makeMember(['email' => "i935-member-{$this->suffix}@example.com"]);
        $this->withToken($token)->putJson('/api/admin/users/'.$member->uuid, [
            'name' => $member->name,
            'email' => "i935-member-{$this->suffix}@mailinator.com",
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertSame("i935-member-{$this->suffix}@example.com", $member->fresh()->email);

        // 금지 목록을 넣기 전에 가입한 회원 — 메일을 그대로 두고 다른 칸만 고치면 통과해야 한다
        $old = $this->makeMember(['email' => "i935-old-{$this->suffix}@mailinator.com"]);
        $this->withToken($token)->putJson('/api/admin/users/'.$old->uuid, [
            'name' => '이름만 변경',
            'email' => "i935-old-{$this->suffix}@mailinator.com",
            'role_ids' => $old->roles->pluck('id')->all(),
        ])->assertOk();
        $this->assertSame('이름만 변경', $old->fresh()->name);
    }

    /**
     * 설정 저장은 도메인을 정리해 저장하고, 형식 밖·invalid 최상위 항목은 거부합니다.
     *
     * @return void 반환값 없음
     *
     * @effects blocked_domain_setting_validation
     */
    public function test_setting_normalizes_and_rejects_bad_domains(): void
    {
        $token = $this->issueToken($this->makeAdmin(['email' => "i935-settings-{$this->suffix}@example.com"]));

        $this->withToken($token)->postJson('/api/admin/settings', [
            '_tab' => 'security',
            'security' => [
                'force_https' => false,
                'login_attempt_enabled' => true,
                'registration_blocked_email_domains' => [' @MailInator.com ', '*.tempmail.org', 'mailinator.com'],
            ],
        ])->assertOk();

        $stored = app(ConfigRepositoryInterface::class)->getCategory('security');
        $this->assertSame(['mailinator.com', 'tempmail.org'], $stored['registration_blocked_email_domains']);

        $this->withToken($token)->postJson('/api/admin/settings', [
            '_tab' => 'security',
            'security' => [
                'force_https' => false,
                'login_attempt_enabled' => true,
                'registration_blocked_email_domains' => ['localhost', 'social.invalid'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'security.registration_blocked_email_domains.0',
            'security.registration_blocked_email_domains.1',
        ]);
    }
}
