<?php

namespace Plugins\Sirsoft\Totp\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Plugins\Sirsoft\Totp\Tests\PluginTestCase;

/**
 * 인증 앱 등록 상태 응답의 「로그인 때 적용되는가」 판정
 *
 * 등록 카드가 「로그인할 때 인증 앱의 코드를 확인합니다」 라고 말해도 사이트 보안 설정 「2단계 인증」 이 꺼져 있으면
 * 비밀번호만으로 로그인됐다. 카드가 그 사실을 말할 수 있게 등록 상태 응답에 `applies_at_login` 을 싣는다 — 값은
 * 로그인 판정과 같은 함수(코어 `AuthService::twoFactorAppliesTo()`)에서 온다.
 */
class TotpEnrollmentAppliesAtLoginTest extends PluginTestCase
{
    /**
     * 등록 상태를 읽어 applies_at_login 을 돌려줍니다.
     *
     * @param  User  $user  요청 사용자
     * @return mixed 응답의 applies_at_login
     */
    private function appliesFor(User $user): mixed
    {
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/plugins/sirsoft-totp/enrollment')->assertOk();
        $this->assertArrayHasKey('applies_at_login', $response->json('data'));

        return $response->json('data.applies_at_login');
    }

    /**
     * 사이트 설정 「2단계 인증」 이 꺼져 있으면 등록해도 로그인 때 적용되지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=backend_applies_flag
     *
     * @effects totp_card_says_site_setting_required_when_off
     **/
    #[Test]
    public function 사이트_2단계_인증이_꺼져_있으면_false(): void
    {
        Config::set('g7_settings.core.security.two_factor_auth', false);

        $this->assertFalse($this->appliesFor(User::factory()->create()));
    }

    /**
     * 설정이 켜져 있고 적용 범위가 전체면 로그인 때 적용된다(카드 문구 유지).
     *
     * @return void 반환값 없음
     *
     * @scenario case=backend_applies_flag
     *
     * @effects totp_card_says_site_setting_required_when_off
     **/
    #[Test]
    public function 켜져_있고_범위가_전체면_true(): void
    {
        Config::set('g7_settings.core.security.two_factor_auth', true);
        Config::set('g7_settings.core.security.two_factor_scope', 'all');

        $this->assertTrue($this->appliesFor(User::factory()->create()));
    }

    /**
     * 적용 범위가 관리자면 일반 회원 로그인에는 적용되지 않는다(로그인 판정과 같은 기준).
     *
     * @return void 반환값 없음
     *
     * @scenario case=backend_applies_flag
     *
     * @effects totp_card_says_site_setting_required_when_off
     **/
    #[Test]
    public function 범위가_관리자면_일반_회원은_false(): void
    {
        Config::set('g7_settings.core.security.two_factor_auth', true);
        Config::set('g7_settings.core.security.two_factor_scope', 'admin');

        $this->assertFalse($this->appliesFor(User::factory()->create()));
    }
}
