<?php

namespace Plugins\Sirsoft\SocialLogin\Tests\Feature\Signup;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Plugins\Sirsoft\SocialLogin\Models\SocialLoginAttempt;
use Plugins\Sirsoft\SocialLogin\Tests\PluginTestCase;

/**
 * 소셜 가입이 코어의 가입 금지 메일 도메인(코어 7.2.2)을 따르는지 고정합니다.
 *
 * 제공자가 준 메일(잠금 모드)은 가입 대기를 만들기 전에, 회원이 적는 메일(입력 모드)은 인증번호를 보내기 전에
 * 막는다. 대기를 만든 뒤 운영자가 도메인을 금지하면 가입 완료에서 막는다.
 */
class SignupBlockedEmailDomainTest extends PluginTestCase
{
    /**
     * 카카오 제공자를 켜고 금지 목록을 넣습니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        Queue::fake();
        Role::firstOrCreate(['identifier' => 'user'], ['name' => ['ko' => '사용자', 'en' => 'User']]);
        $this->enableKakao();
        config(['g7_settings.core.security.registration_blocked_email_domains' => ['mailinator.com']]);
    }

    /**
     * 제공자가 준 메일이 금지 도메인이면 가입 대기 없이 로그인 화면 오류로 돌아갑니다.
     *
     * @return void 반환값 없음
     *
     * @scenario email_source=provider_locked
     *
     * @effects provider_email_on_blocked_domain_is_refused
     */
    public function test_provider_email_on_blocked_domain_is_refused_before_pending(): void
    {
        $email = 'sl.'.Str::lower(Str::random(8)).'@sub.mailinator.com';
        $before = User::query()->count();

        $response = $this->kakaoRoundTrip($this->kakaoProfile('k-blocked', $email));

        $this->assertSame('/login', $this->redirectPath($response));
        $this->assertSame('email_domain_blocked', $this->redirectQuery($response)['social_error']);
        $this->assertSame('denied', SocialLoginAttempt::query()->latest('id')->value('outcome'));
        $this->assertSame($before, User::query()->count());
    }

    /**
     * 회원이 적는 메일이 금지 도메인이면 인증번호를 보내지 않고 이메일 칸 오류로 돌려줍니다.
     *
     * @return void 반환값 없음
     *
     * @scenario email_source=input
     *
     * @effects input_email_on_blocked_domain_gets_no_code
     */
    public function test_input_email_on_blocked_domain_gets_no_code(): void
    {
        $response = $this->kakaoRoundTrip($this->kakaoProfile('k-input', null));
        $token = $this->redirectQuery($response)['social_pending'];

        $this->postJson('/api/plugins/sirsoft-social_login/signup/email/request', [
            'pending_token' => $token,
            'email' => 'someone@mailinator.com',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    /**
     * 가입 대기를 만든 뒤 도메인이 금지되면 가입 완료를 소셜 문구로 거절합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario email_source=provider_locked
     *
     * @effects blocked_after_pending_refuses_completion
     */
    public function test_domain_blocked_after_pending_refuses_completion(): void
    {
        $email = 'sl.'.Str::lower(Str::random(8)).'@later.example.test';
        $response = $this->kakaoRoundTrip($this->kakaoProfile('k-later', $email));
        $token = $this->redirectQuery($response)['social_pending'];

        config(['g7_settings.core.security.registration_blocked_email_domains' => ['example.test']]);

        $this->postJson('/api/plugins/sirsoft-social_login/signup/complete', [
            'pending_token' => $token,
            'agree_terms' => true,
            'agree_privacy' => true,
        ])->assertStatus(422)
            ->assertJsonPath('message', __('sirsoft-social_login::exceptions.flow.email_domain_blocked'));

        $this->assertFalse(User::query()->where('email', $email)->exists());
    }
}
