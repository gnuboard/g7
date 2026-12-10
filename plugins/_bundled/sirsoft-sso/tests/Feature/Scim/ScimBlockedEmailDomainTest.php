<?php

namespace Plugins\Sirsoft\Sso\Tests\Feature\Scim;

use App\Models\User;
use Plugins\Sirsoft\Sso\Services\Provisioning\ScimSchema;
use Plugins\Sirsoft\Sso\Tests\PluginTestCase;
use Plugins\Sirsoft\Sso\Tests\Support\ProvisioningTestHelpers;

/**
 * SCIM 생성·메일 변경이 코어의 가입 금지 메일 도메인(코어 7.2.2)을 따르는지 고정합니다.
 */
class ScimBlockedEmailDomainTest extends PluginTestCase
{
    use ProvisioningTestHelpers;

    /**
     * SCIM 사용자 본문을 만듭니다.
     *
     * @param  string  $userName  사용자 이름
     * @param  string  $email  메일
     * @return array<string, mixed> 본문
     */
    private function userBody(string $userName, string $email): array
    {
        return [
            'schemas' => [ScimSchema::USER],
            'userName' => $userName,
            'name' => ['formatted' => '스킴 차단'],
            'emails' => [['value' => $email, 'primary' => true]],
            'active' => true,
        ];
    }

    /**
     * 금지 도메인 메일로 만들거나 바꾸면 400 invalidValue 로 거절하고, 다른 칸 갱신은 받습니다.
     *
     * @scenario case=scim_create_and_replace_email
     *
     * @effects scim_rejects_blocked_email_domain
     *
     * @return void 반환값 없음
     */
    public function test_scim_create_and_email_change_reject_blocked_domain(): void
    {
        $idp = $this->makeIdp(['owned_domains' => ['corp798.test', 'blocked798.test']]);
        $token = $this->issueScimToken($idp);
        config(['g7_settings.core.security.registration_blocked_email_domains' => ['blocked798.test']]);

        $blocked = $this->uniqueEmail('blocked798.test');
        $this->scim('POST', $idp, '/Users', $token, $this->userBody('scim-blocked', $blocked))
            ->assertStatus(400)
            ->assertJsonPath('scimType', 'invalidValue');
        $this->assertFalse(User::query()->where('email', $blocked)->exists());

        $email = $this->uniqueEmail('corp798.test');
        $id = (string) $this->scim('POST', $idp, '/Users', $token, $this->userBody('scim-ok', $email))->assertStatus(201)->json('id');

        $this->scim('PUT', $idp, '/Users/'.$id, $token, $this->userBody('scim-ok', $this->uniqueEmail('blocked798.test')))
            ->assertStatus(400)
            ->assertJsonPath('scimType', 'invalidValue');
        $this->assertTrue(User::query()->where('email', $email)->exists(), '거절된 메일 변경이 회원 메일을 바꿨습니다.');

        $this->scim('PUT', $idp, '/Users/'.$id, $token, ['name' => ['formatted' => '이름만 변경']] + $this->userBody('scim-ok', $email))
            ->assertOk();
    }
}
