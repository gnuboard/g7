<?php

namespace Tests\Feature\Api\Auth;

use App\Fields\FieldSet;
use App\Models\FieldDefinition;
use App\Services\FieldDefinitionService;
use Database\Seeders\CoreFieldDefinitionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PasswordPolicyFixtures;
use Tests\TestCase;

/**
 * 실시간 중복 확인 API(`POST /api/auth/availability`, 7.2.2)를 고정합니다.
 *
 * 가용 여부와 사유만 알려 주고 다른 회원 정보는 돌려주지 않는지, 본인 값은 빼는지, 가입이 닫힌 사이트에서 비로그인 조회를
 * 막는지, 리미터가 설정값을 따르는지 본다.
 */
class AvailabilityTest extends TestCase
{
    use DatabaseTransactions;
    use PasswordPolicyFixtures;

    /** 고유 접미어 */
    private string $suffix;

    /**
     * 회원 항목·가입 열림·넉넉한 리미터를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CoreFieldDefinitionSeeder::class);
        $this->suffix = Str::lower(Str::random(6));
        $this->setSecurity([
            'registration_enabled' => true,
            'register_check_rate_limit_per_minute' => 1000,
            'registration_blocked_email_domains' => ['mailinator.com'],
        ]);
        config(['g7_settings.core.member.nickname_unique' => true, 'g7_settings.core.member.nickname_banned_words' => ['운영자']]);
        RateLimiter::clear('auth-register-check');
    }

    /**
     * 확인을 요청합니다.
     *
     * @param  string  $field  칸
     * @param  string  $value  값
     * @param  string|null  $token  로그인 토큰
     * @param  string  $ip  요청 IP
     * @return TestResponse 응답
     */
    private function check(string $field, string $value, ?string $token = null, string $ip = '198.51.100.35'): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $request = $this->withServerVariables(['REMOTE_ADDR' => $ip]);
        $request = $token !== null ? $request->withToken($token) : $request->withoutToken();

        return $request->postJson('/api/auth/availability', ['field' => $field, 'value' => $value]);
    }

    /**
     * 세 칸의 사유를 모두 판정하고, 응답에는 가용 여부·사유·문구만 싣습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario caller=guest, field=email|nickname|mobile
     *
     * @effects availability_reports_reason_per_field, availability_reveals_only_availability
     */
    public function test_reports_reason_per_field_and_reveals_nothing_else(): void
    {
        $owner = $this->makeMember([
            'email' => "i935-av-{$this->suffix}@example.com",
            'nickname' => "i935닉{$this->suffix}",
            'nickname_normalized' => mb_strtolower("i935닉{$this->suffix}"),
            'mobile' => '010-9350-0001',
        ]);

        $cases = [
            ['email', "i935-av-{$this->suffix}@example.com", false, 'taken'],
            ['email', 'new-'.$this->suffix.'@sub.mailinator.com', false, 'blocked_domain'],
            ['email', 'not-an-email', false, 'invalid'],
            ['email', "i935-free-{$this->suffix}@example.com", true, null],
            ['nickname', "i935닉{$this->suffix}", false, 'taken'],
            ['nickname', '나는운영자다', false, 'forbidden_word'],
            ['nickname', "새닉{$this->suffix}", true, null],
            ['mobile', '010-9350-0001', true, null], // 휴대폰 중복 금지는 꺼져 있다 — 형식만 본다
            ['mobile', 'abc', false, 'invalid'],
        ];

        foreach ($cases as [$field, $value, $available, $reason]) {
            $response = $this->check($field, $value)->assertOk();
            $this->assertSame($available, $response->json('data.available'), "{$field}={$value}");
            $this->assertSame($reason, $response->json('data.reason'), "{$field}={$value}");
            $this->assertSame(['available', 'field', 'message', 'reason'], collect(array_keys($response->json('data')))->sort()->values()->all());
            $this->assertStringNotContainsString((string) $owner->uuid, $response->getContent());
        }

        // 휴대폰 중복 금지를 켜면 숫자만 같은 번호도 taken
        app(FieldDefinitionService::class)->update(
            FieldDefinition::query()->where('field_set', FieldSet::CORE_USER)->where('key', 'mobile')->firstOrFail(),
            ['constraints' => ['unique' => true]],
        );
        $this->assertSame('taken', $this->check('mobile', '01093500001')->json('data.reason'));

        // 칸 이름이 목록 밖이거나 값이 너무 길면 422
        $this->check('password', 'x')->assertStatus(422)->assertJsonValidationErrors(['field']);
        $this->check('nickname', str_repeat('가', 256))->assertStatus(422)->assertJsonValidationErrors(['value']);
    }

    /**
     * 로그인한 회원은 본인 값을 그대로 확인해도 사용 가능으로 받습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario caller=member, field=email|nickname
     *
     * @effects availability_excludes_own_values
     */
    public function test_excludes_own_values_for_logged_in_member(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $member = $this->makeMember([
            'email' => "i935-av-own-{$this->suffix}@example.com",
            'nickname' => "본인닉{$this->suffix}",
            'nickname_normalized' => mb_strtolower("본인닉{$this->suffix}"),
        ]);
        $token = $this->issueToken($member);

        $this->assertTrue($this->check('email', $member->email, $token)->json('data.available'));
        $this->assertTrue($this->check('nickname', $member->nickname, $token)->json('data.available'));
        $this->assertSame('taken', $this->check('nickname', $member->nickname)->json('data.reason'), '비로그인으로는 같은 닉네임이 사용 중이어야 합니다.');
    }

    /**
     * 공개 가입이 닫혀 있으면 비로그인 호출은 403, 로그인 회원은 200 입니다.
     *
     * @return void 반환값 없음
     *
     * @scenario caller=guest|member
     *
     * @effects availability_closed_registration_forbids_guests
     */
    public function test_closed_registration_forbids_guests_only(): void
    {
        $this->setSecurity(['registration_enabled' => false]);
        $this->check('email', "i935-closed-{$this->suffix}@example.com")->assertForbidden();

        $this->seed(RolePermissionSeeder::class);
        $token = $this->issueToken($this->makeMember(['email' => "i935-av-closed-{$this->suffix}@example.com"]));
        $this->check('email', "i935-closed-{$this->suffix}@example.com", $token)->assertOk();
    }

    /**
     * 같은 IP 의 분당 확인 수가 설정값을 넘으면 429 와 재시도 초를 돌려줍니다.
     *
     * @return void 반환값 없음
     *
     * @scenario caller=guest
     *
     * @effects availability_is_rate_limited_by_setting
     */
    public function test_rate_limit_follows_setting(): void
    {
        $this->setSecurity(['register_check_rate_limit_per_minute' => 3]);
        $ip = '198.51.100.'.random_int(100, 199);

        for ($i = 0; $i < 3; $i++) {
            $this->check('email', "i935-rl{$i}-{$this->suffix}@example.com", null, $ip)->assertOk();
        }

        $limited = $this->check('email', "i935-rl9-{$this->suffix}@example.com", null, $ip);
        $limited->assertStatus(429);
        $this->assertNotEmpty($limited->headers->get('Retry-After'));
    }
}
