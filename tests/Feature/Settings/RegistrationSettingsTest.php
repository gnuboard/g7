<?php

namespace Tests\Feature\Settings;

use App\Services\EmailDomainPolicyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PasswordPolicyFixtures;
use Tests\Feature\Auth\RegisterBlockedEmailDomainTest;
use Tests\Feature\Role\RegistrationExtraRoleTest;
use Tests\TestCase;

/**
 * 환경설정 > 보안 > 회원가입 카드의 저장 검증 상한을 고정합니다 (7.2.2).
 *
 * 금지 도메인 형식·`invalid` 거부는 {@see RegisterBlockedEmailDomainTest}, 추가 역할 후보는
 * {@see RegistrationExtraRoleTest} 가 덮는다. 여기서는 개수 상한과 확인 제한 범위를 본다.
 */
class RegistrationSettingsTest extends TestCase
{
    use DatabaseTransactions;
    use PasswordPolicyFixtures;

    /** 관리자 토큰 */
    private string $token;

    /**
     * 관리자 토큰을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $suffix = Str::lower(Str::random(6));
        $this->token = $this->issueToken($this->makeAdmin(['email' => "i935-regset-{$suffix}@example.com"]));
    }

    /**
     * 보안 탭에 값을 저장합니다.
     *
     * @param  array<string, mixed>  $values  보안 값
     * @return TestResponse 응답
     */
    private function saveSecurity(array $values): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->token)->postJson('/api/admin/settings', [
            '_tab' => 'security',
            'security' => ['force_https' => false, 'login_attempt_enabled' => true] + $values,
        ]);
    }

    /**
     * 금지 도메인은 500개까지 받고 501개부터 422 입니다.
     *
     * @return void 반환값 없음
     *
     * @effects blocked_domain_setting_validation
     */
    public function test_blocked_domain_list_is_capped(): void
    {
        $domains = fn (int $n): array => array_map(fn (int $i): string => "d{$i}.example.org", range(1, $n));

        $this->saveSecurity(['registration_blocked_email_domains' => $domains(EmailDomainPolicyService::MAX_ENTRIES)])
            ->assertOk();

        $this->saveSecurity(['registration_blocked_email_domains' => $domains(EmailDomainPolicyService::MAX_ENTRIES + 1)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['security.registration_blocked_email_domains']);
    }

    /**
     * 실시간 확인 제한은 설정 한계(1~1000) 안만 받습니다.
     *
     * @return void 반환값 없음
     *
     * @effects availability_is_rate_limited_by_setting
     */
    public function test_check_rate_limit_range(): void
    {
        $min = (int) config('core.settings_limits.security_register_check_rate_limit_per_minute_min');
        $max = (int) config('core.settings_limits.security_register_check_rate_limit_per_minute_max');
        $this->assertSame([1, 1000], [$min, $max]);

        foreach ([$min, $max] as $good) {
            $this->saveSecurity(['register_check_rate_limit_per_minute' => $good])->assertOk();
        }

        foreach ([$min - 1, $max + 1, 'abc'] as $bad) {
            $this->saveSecurity(['register_check_rate_limit_per_minute' => $bad])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['security.register_check_rate_limit_per_minute']);
        }
    }
}
