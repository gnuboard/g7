<?php

namespace Plugins\Sirsoft\Sso\Tests\Feature\Policy;

use App\Extension\HookManager;
use Plugins\Sirsoft\Sso\DTO\ExternalIdentity;
use Plugins\Sirsoft\Sso\Services\LoginFlowService;
use Plugins\Sirsoft\Sso\Tests\PluginTestCase;
use Plugins\Sirsoft\Sso\Tests\Support\PolicyFixtures;

/**
 * SSO 로그인 뒤 2단계 인증 생략(D13, B-4) — IdP 방식 3 × IdP 다중 인증 신호 3 × 회원 3종.
 *
 * @since 1.0.0
 */
class TwoFactorContextTest extends PluginTestCase
{
    use PolicyFixtures;

    /**
     * 방식과 신호, 회원 종류별 `skip_two_factor` 를 확인한다 — 관리자 계정에는 「항상 생략」이 적용되지 않는다.
     *
     * @scenario case=skip_matrix
     *
     * @effects skip_matrix, admin_never_always_skipped
     *
     * @return void 반환값 없음
     */
    public function test_skip_matrix(): void
    {
        $users = ['member' => $this->makeMember(), 'admin' => $this->makeAdmin(), 'super' => $this->makeMember(['is_super' => true])];
        $expected = [
            'always_skip' => ['member' => [true, true, true], 'admin' => [true, false, false], 'super' => [true, false, false]],
            'skip_if_mfa' => ['member' => [true, false, false], 'admin' => [true, false, false], 'super' => [true, false, false]],
            'always' => ['member' => [false, false, false], 'admin' => [false, false, false], 'super' => [false, false, false]],
        ];

        foreach ($expected as $mode => $byUser) {
            $idp = $this->makeIdp('tf_'.$mode, ['two_factor_mode' => $mode]);

            foreach ($byUser as $kind => $results) {
                $account = $this->linkAccount($users[$kind], $idp);

                foreach ([true, false, null] as $i => $mfa) {
                    $identity = new ExternalIdentity(subject: 's', mfa: $mfa);
                    $context = HookManager::applyFilters(LoginFlowService::FILTER_HANDOFF_CONTEXT, ['login_method' => 'sso:'.$idp->key], $users[$kind], $account, $identity, $idp);
                    $this->assertSame($results[$i], $context['skip_two_factor'], $mode.' '.$kind.' mfa='.var_export($mfa, true));
                    $this->assertSame('sso:'.$idp->key, $context['login_method']);
                }
            }
        }
    }
}
