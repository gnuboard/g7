<?php

namespace Plugins\Sirsoft\Sso\Tests\Feature\Flow;

use App\Models\User;
use Plugins\Sirsoft\Sso\Tests\PluginTestCase;

/**
 * 자동 생성(JIT)·동의 창 가입이 코어의 가입 금지 메일 도메인(코어 7.2.2)을 따르는지 고정합니다.
 */
class JitBlockedEmailDomainTest extends PluginTestCase
{
    /**
     * 금지 도메인 메일로 처음 온 사람은 동의 창 유무와 관계없이 회원을 만들지 않고 거절합니다.
     *
     * @scenario case=jit_with_or_without_consent
     *
     * @effects jit_rejects_blocked_email_domain
     *
     * @return void 반환값 없음
     */
    public function test_jit_rejects_blocked_email_domain_with_or_without_consent(): void
    {
        config(['g7_settings.core.security.registration_blocked_email_domains' => ['corp798.test']]);
        $before = User::query()->count();

        foreach ([false, true] as $i => $consent) {
            $idp = $this->mockOidcIdp(['require_consent' => $consent], 'mock_oidc'.$i);
            $this->switchBrowser();

            $response = $this->roundTrip($idp, 'full', ['sub' => 'blocked-'.$i, 'email' => $this->uniqueEmail('corp798.test')]);

            $this->assertSame('email_domain_blocked', $this->redirectQuery($response)['sso_error'] ?? null, '동의 창 '.($consent ? '켬' : '끔'));
            $this->assertDatabaseMissing('sso_accounts', ['idp_id' => $idp->id, 'subject' => 'blocked-'.$i]);
        }

        $this->assertSame($before, User::query()->count());

        // 목록을 비우면 종전처럼 만든다
        config(['g7_settings.core.security.registration_blocked_email_domains' => []]);
        $idp = $this->mockOidcIdp(['require_consent' => false], 'mock_oidc9');
        $this->switchBrowser();
        $this->roundTrip($idp, 'full', ['sub' => 'allowed-9', 'email' => $this->uniqueEmail('corp798.test')]);
        $this->assertDatabaseHas('sso_accounts', ['idp_id' => $idp->id, 'subject' => 'allowed-9']);
    }
}
