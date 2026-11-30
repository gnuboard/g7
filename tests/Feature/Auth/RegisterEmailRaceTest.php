<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 같은 메일 동시 가입의 unique 위반이 500 이 아니라 이메일 칸 검증 오류가 되는지 고정합니다 (7.2.2).
 */
class RegisterEmailRaceTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 요청 규칙을 통과한 뒤 다른 가입이 같은 메일을 먼저 저장한 상황 — 저장 단계의 unique 위반을 `email` 오류로 바꿉니다.
     *
     * @return void 반환값 없음
     *
     * @scenario path=register_direct
     *
     * @effects concurrent_email_signup_becomes_validation_error
     */
    public function test_unique_violation_on_email_becomes_validation_error(): void
    {
        $email = 'i935-race-'.Str::lower(Str::random(8)).'@example.com';
        User::factory()->create(['email' => $email]);

        try {
            app(AuthService::class)->register(['name' => '경합 가입', 'email' => $email], ['issue_token' => false, 'record_consents' => false]);
            $this->fail('같은 메일의 두 번째 가입이 저장되었습니다.');
        } catch (ValidationException $e) {
            $this->assertSame([__('validation.auth.email.unique')], $e->errors()['email'] ?? null);
        }

        $this->assertSame(1, User::query()->where('email', $email)->count());
    }
}
