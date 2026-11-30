<?php

namespace Plugins\Sirsoft\Sso\Tests\Feature\Admin;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Plugins\Sirsoft\Sso\Tests\PluginTestCase;
use Plugins\Sirsoft\Sso\Tests\Support\PolicyFixtures;

/**
 * 관리자 사전 등록이 코어의 가입 금지 메일 도메인(코어 7.2.2)을 따르는지 고정합니다.
 */
class PreregisterBlockedEmailDomainTest extends PluginTestCase
{
    use PolicyFixtures;

    /**
     * 금지 도메인 메일로 사전 등록하면 422 `email_domain_blocked` 로 거절하고 회원을 만들지 않습니다.
     *
     * @scenario case=preregister
     *
     * @effects preregister_rejects_blocked_email_domain
     *
     * @return void 반환값 없음
     */
    public function test_preregister_rejects_blocked_email_domain(): void
    {
        config(['g7_settings.core.security.registration_blocked_email_domains' => ['corp798.test']]);
        Sanctum::actingAs($this->makeAdmin(['sirsoft-sso.accounts.view', 'sirsoft-sso.accounts.provision']));
        $idp = $this->makeIdp('corp');

        $code = $this->postJson('/api/plugins/sirsoft-sso/admin/accounts', [
            'idp_id' => $idp->id,
            'subject' => 'S-blocked',
            'new_user' => ['name' => '새 직원', 'email' => 'new.hire@corp798.test'],
        ])->assertStatus(422)->json('errors.code');

        $this->assertSame('email_domain_blocked', $code);
        $this->assertFalse(User::query()->where('email', 'new.hire@corp798.test')->exists());
    }
}
