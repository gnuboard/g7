<?php

namespace Plugins\Sirsoft\Sso\Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Support\SensitiveSettingMask;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Plugins\Sirsoft\Sso\Models\IdentityProvider;
use Plugins\Sirsoft\Sso\Models\SsoRoleGrant;
use Plugins\Sirsoft\Sso\Models\SsoScimGroup;
use Plugins\Sirsoft\Sso\Models\SsoSession;
use Plugins\Sirsoft\Sso\Models\SsoUserAttribute;
use Plugins\Sirsoft\Sso\Tests\PluginTestCase;
use Plugins\Sirsoft\Sso\Tests\Support\PolicyFixtures;

/**
 * 관리자 IdP API — CRUD, 비밀값 가림과 유지, 활성화 조건(W9), 연결 테스트, SP 키, SCIM 토큰, 권한 4단계.
 *
 * @since 1.0.0
 */
class AdminIdpApiTest extends PluginTestCase
{
    use PolicyFixtures;

    /** API 접두 */
    private const BASE = '/api/plugins/sirsoft-sso/admin/idps';

    /**
     * IdP 를 추가, 조회, 수정, 삭제하고 비밀값을 가리는지 확인한다.
     *
     * @scenario action=store|show|update|destroy, secrets=new|masked|null
     *
     * @effects secrets_masked, masked_secret_kept, activity_log_idp
     *
     * @return void 반환값 없음
     */
    public function test_crud_and_secret_masking(): void
    {
        Sanctum::actingAs($this->makeSuper());

        $created = $this->postJson(self::BASE, [
            'key' => 'hq',
            'protocol' => 'oidc',
            'label' => ['ko' => '본사', 'en' => 'HQ'],
            'owned_domains' => ['Corp798.TEST'],
            'config' => ['discovery_url' => 'https://idp.corp798.test/.well-known/openid-configuration', 'client_id' => 'g7'],
            'secrets' => ['client_secret' => 'top-secret'],
        ])->assertStatus(201)->json('data');

        $this->assertSame(['corp798.test'], $created['owned_domains']);
        $this->assertFalse($created['enabled']);
        $this->assertSame(SensitiveSettingMask::MASK, $created['secrets']['client_secret']);
        $this->assertStringNotContainsString('top-secret', json_encode($created));
        $this->assertNotEmpty($created['schema']);
        $this->assertNotEmpty($created['schema'][0]['label']);

        $id = $created['id'];
        $this->putJson(self::BASE.'/'.$id, ['secrets' => ['client_secret' => SensitiveSettingMask::MASK], 'enabled' => true])->assertOk();
        $this->assertSame('top-secret', IdentityProvider::query()->find($id)->secret('client_secret'));
        $this->assertTrue(IdentityProvider::query()->find($id)->enabled);

        $this->putJson(self::BASE.'/'.$id, ['secrets' => ['client_secret' => 'rotated']])->assertOk();
        $this->assertSame('rotated', IdentityProvider::query()->find($id)->secret('client_secret'));

        $list = $this->getJson(self::BASE)->assertOk()->json('data');
        $this->assertSame('hq', $list['idps'][0]['key']);
        $this->assertContains('oidc', array_column($list['protocols'], 'key'));

        $this->deleteJson(self::BASE.'/'.$id)->assertOk();
        $this->assertNull(IdentityProvider::query()->find($id));

        foreach (['sso.idp_created', 'sso.idp_updated', 'sso.idp_deleted'] as $action) {
            $this->assertGreaterThan(0, ActivityLog::query()->where('action', $action)->count(), $action);
        }
    }

    /**
     * 설정이 비어 있으면 활성화가 422 로 거절되고 칸별 오류를 주는지 확인한다.
     *
     * @scenario enabled=true, config=invalid
     *
     * @effects config_invalid_422_with_fields
     *
     * @return void 반환값 없음
     */
    public function test_enable_requires_valid_config(): void
    {
        Sanctum::actingAs($this->makeSuper());

        $response = $this->postJson(self::BASE, ['key' => 'bad', 'protocol' => 'oidc', 'label' => ['ko' => '불량', 'en' => 'Bad'], 'enabled' => true]);

        $response->assertStatus(422);
        $this->assertSame('config_invalid', $response->json('errors.code'));
        $this->assertArrayHasKey('discovery_url', $response->json('errors.fields'));
        $this->assertNull(IdentityProvider::query()->where('key', 'bad')->first());
    }

    /**
     * 키 예약, 중복, 연결 회원이 있는 IdP 삭제를 거절하는지 확인한다.
     *
     * @scenario key=mock_prefix|duplicate, destroy=with_accounts
     *
     * @effects key_reserved_422, key_taken_422, has_accounts_409
     *
     * @return void 반환값 없음
     */
    public function test_key_rules_and_delete_guard(): void
    {
        Sanctum::actingAs($this->makeSuper());
        $idp = $this->makeIdp('corp');
        $this->linkAccount($this->makeMember(), $idp);

        $this->assertSame('idp_key_reserved', $this->postJson(self::BASE, ['key' => 'mock_x', 'protocol' => 'oidc', 'label' => ['ko' => 'x', 'en' => 'x']])->assertStatus(422)->json('errors.code'));
        $this->assertSame('idp_key_taken', $this->postJson(self::BASE, ['key' => 'corp', 'protocol' => 'oidc', 'label' => ['ko' => 'x', 'en' => 'x']])->assertStatus(422)->json('errors.code'));
        $this->assertSame('idp_has_accounts', $this->deleteJson(self::BASE.'/'.$idp->id)->assertStatus(409)->json('errors.code'));
    }

    /**
     * 로그인 이력이 남은 IdP 는 연결을 모두 해제한 뒤 지울 수 있고, 그 IdP 를 가리키던 세션 기록, 추가 속성, 역할 기록, SCIM 그룹이
     * 함께 정리된다. 다른 IdP 의 기록과 회원이 가진 역할은 그대로다.
     *
     * @scenario destroy=used_then_unlinked
     *
     * @effects used_idp_deleted, idp_dependents_cleared, other_idp_records_kept
     *
     * @return void 반환값 없음
     */
    public function test_delete_clears_records_left_by_past_logins(): void
    {
        Sanctum::actingAs($this->makeSuper());
        $idp = $this->makeIdp('corp');
        $other = $this->makeIdp('other', ['owned_domains' => ['other798.test']]);
        $member = $this->makeMember();
        $role = $this->makeRole('sso_mapped_798');
        $member->roles()->syncWithoutDetaching([$role->id]);

        $groupIds = [];
        foreach ([$idp, $other] as $target) {
            SsoSession::query()->create(['idp_id' => $target->id, 'user_id' => $member->id, 'name_id' => 'sub-1', 'ended_at' => now(), 'end_reason' => 'logout']);
            SsoSession::query()->create(['idp_id' => $target->id, 'user_id' => $member->id, 'name_id' => 'sub-1']);
            SsoUserAttribute::query()->create(['user_id' => $member->id, 'idp_id' => $target->id, 'key' => 'department', 'value' => '개발', 'synced_at' => now()]);
            SsoRoleGrant::query()->create(['user_id' => $member->id, 'role_id' => $role->id, 'idp_id' => $target->id, 'granted_at' => now()]);
            $groupIds[$target->id] = SsoScimGroup::query()->create(['idp_id' => $target->id, 'display_name' => 'engineering'])->id;
        }
        $otherAccount = $this->linkAccount($member, $other);
        DB::table(SsoScimGroup::MEMBERS_TABLE)->insert(['group_id' => $groupIds[$other->id], 'sso_account_id' => $otherAccount->id]);

        $this->deleteJson(self::BASE.'/'.$idp->id)->assertOk();

        $this->assertNull(IdentityProvider::query()->find($idp->id));
        $this->assertSame(0, SsoSession::query()->where('idp_id', $idp->id)->count());
        $this->assertSame(0, SsoUserAttribute::query()->where('idp_id', $idp->id)->count());
        $this->assertSame(0, SsoRoleGrant::query()->where('idp_id', $idp->id)->count());
        $this->assertSame(0, SsoScimGroup::query()->where('idp_id', $idp->id)->count());

        $this->assertSame(2, SsoSession::query()->where('idp_id', $other->id)->count());
        $this->assertSame(1, SsoUserAttribute::query()->where('idp_id', $other->id)->count());
        $this->assertSame(1, SsoRoleGrant::query()->where('idp_id', $other->id)->count());
        $this->assertSame(1, DB::table(SsoScimGroup::MEMBERS_TABLE)->where('group_id', $groupIds[$other->id])->count());
        $this->assertTrue($member->fresh()->roles()->whereKey($role->id)->exists());
        $this->assertNotNull(ActivityLog::query()->where('action', 'sso.idp_deleted')->first());
    }

    /**
     * 한 도메인은 IdP 하나만 소유한다(§7 G-3) — 다른 IdP 가 소유한 도메인은 추가·수정 모두 422 로 거절하고, 자기 도메인을 다시 저장하거나
     * 대소문자만 다른 겹침도 같은 도메인으로 본다.
     *
     * @scenario action=create|update, domain=owned_by_other|own|case_variant
     *
     * @effects domain_owned_by_other_idp_rejected, own_domain_resaved
     *
     * @return void 반환값 없음
     */
    public function test_domain_owned_by_one_idp_only(): void
    {
        Sanctum::actingAs($this->makeSuper());
        $corp = $this->makeIdp('corp', ['owned_domains' => ['corp798.test']]);
        $other = $this->makeIdp('other', ['owned_domains' => ['other798.test']]);

        $created = $this->postJson(self::BASE, ['key' => 'dup', 'protocol' => 'oidc', 'label' => ['ko' => 'x', 'en' => 'x'], 'owned_domains' => ['new798.test', 'Corp798.TEST']])->assertStatus(422);
        $this->assertSame('domain_owned_by_other_idp', $created->json('errors.code'));
        $this->assertSame(['corp798.test'], $created->json('errors.domains'));

        $updated = $this->putJson(self::BASE.'/'.$other->id, ['owned_domains' => ['other798.test', 'corp798.test']])->assertStatus(422);
        $this->assertSame('domain_owned_by_other_idp', $updated->json('errors.code'));
        $this->assertSame(['other798.test'], $other->fresh()->owned_domains);

        $this->putJson(self::BASE.'/'.$corp->id, ['owned_domains' => ['corp798.test', 'corp798-2.test']])->assertOk();
        $this->assertSame(['corp798.test', 'corp798-2.test'], $corp->fresh()->owned_domains);
    }

    /**
     * SCIM 토큰을 한 번만 보이고 해시로 저장하며, 다시 발급하면 해시가 바뀌는지 확인한다.
     *
     * @scenario action=scim_token, times=2
     *
     * @effects token_shown_once, hash_stored, previous_invalidated
     *
     * @return void 반환값 없음
     */
    public function test_scim_token_issue(): void
    {
        Sanctum::actingAs($this->makeSuper());
        $idp = $this->makeIdp('corp');

        $first = $this->postJson(self::BASE.'/'.$idp->id.'/scim-token')->assertOk()->json('data');
        $this->assertSame(64, strlen($first['token']));
        $this->assertSame(hash('sha256', $first['token']), $idp->fresh()->scim_token_hash);

        $second = $this->postJson(self::BASE.'/'.$idp->id.'/scim-token')->assertOk()->json('data');
        $this->assertNotSame($first['token'], $second['token']);
        $this->assertSame(hash('sha256', $second['token']), $idp->fresh()->scim_token_hash);

        $show = $this->getJson(self::BASE.'/'.$idp->id)->assertOk()->json('data');
        $this->assertTrue($show['scim']['has_token']);
        $this->assertStringNotContainsString($second['token'], json_encode($show));
    }

    /**
     * 브라우저 로그인 테스트가 1회용 시작 주소를 주고, SP 키는 SAML 만 받는지 확인한다.
     *
     * @scenario action=test(browser=true)|sp_keys(protocol=oidc)
     *
     * @effects start_url_with_ticket, sp_keys_saml_only_422
     *
     * @return void 반환값 없음
     */
    public function test_browser_test_and_sp_keys_guard(): void
    {
        Sanctum::actingAs($this->makeSuper());
        $idp = $this->makeIdp('corp');

        $start = $this->postJson(self::BASE.'/'.$idp->id.'/test', ['browser' => true])->assertOk()->json('data.start_url');
        $this->assertStringStartsWith('/plugins/sirsoft-sso/login/corp?ticket=', $start);

        $this->assertSame('sp_keys_saml_only', $this->postJson(self::BASE.'/'.$idp->id.'/sp-keys')->assertStatus(422)->json('errors.code'));
    }

    /**
     * 권한 4단계 — 권한 없음 403, 조회만 가능, 변경 가능, 비관리자 차단.
     *
     * @scenario actor=member|no_permission|view|update
     *
     * @effects permission_matrix
     *
     * @return void 반환값 없음
     */
    public function test_permission_levels(): void
    {
        $idp = $this->makeIdp('corp');

        Sanctum::actingAs($this->makeMember());
        $this->getJson(self::BASE)->assertStatus(403);

        Sanctum::actingAs($this->makeAdmin([]));
        $this->getJson(self::BASE)->assertStatus(403);

        Sanctum::actingAs($this->makeAdmin(['sirsoft-sso.settings.view']));
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('data.abilities.can_update', false);
        $this->putJson(self::BASE.'/'.$idp->id, ['sort_order' => 3])->assertStatus(403);
        $this->postJson(self::BASE.'/'.$idp->id.'/scim-token')->assertStatus(403);

        Sanctum::actingAs($this->makeAdmin(['sirsoft-sso.settings.view', 'sirsoft-sso.settings.update']));
        $this->putJson(self::BASE.'/'.$idp->id, ['sort_order' => 3])->assertOk();
        $this->assertSame(3, $idp->fresh()->sort_order);
    }

    /**
     * 관리자 계정이 연결된 IdP 의 연결 정보, 비밀값, 2단계 인증 방식, SCIM 토큰, SP 키는 최고관리자만 바꾼다. 거절되면 저장된 값은 그대로다.
     *
     * @scenario case=identity_super_only_403
     *
     * @effects identity_super_only_403, idp_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_identity_settings_are_super_only_when_admin_is_linked(): void
    {
        $idp = $this->makeIdp('corp', ['protocol' => 'saml', 'enabled' => false]);
        $this->linkAccount($this->makeAdmin(), $idp);
        $before = $idp->fresh()->getRawOriginal();

        Sanctum::actingAs($this->makeAdmin(self::allSsoPermissions()));
        $url = self::BASE.'/'.$idp->id;

        $requests = [
            'config' => fn () => $this->putJson($url, ['config' => ['discovery_url' => 'https://other.test/.well-known/openid-configuration']]),
            'secrets' => fn () => $this->putJson($url, ['secrets' => ['client_secret' => 'replaced']]),
            'secrets_null' => fn () => $this->putJson($url, ['secrets' => ['client_secret' => null]]),
            'two_factor_mode' => fn () => $this->putJson($url, ['two_factor_mode' => 'always_skip']),
            'scim_token' => fn () => $this->postJson($url.'/scim-token'),
            'sp_keys' => fn () => $this->postJson($url.'/sp-keys'),
        ];

        foreach ($requests as $name => $request) {
            $this->assertSame('super_only', $request()->assertStatus(403)->json('errors.code'), $name);
            $this->assertSame($before, $idp->fresh()->getRawOriginal(), $name);
        }
    }

    /**
     * 잠긴 IdP 라도 화면이 폼 전체를 그대로 다시 보내는 저장과 다른 칸 변경은 된다.
     *
     * @scenario case=unchanged_identity_saved
     *
     * @effects unchanged_identity_saved, identity_locked_flag
     *
     * @return void 반환값 없음
     */
    public function test_locked_idp_accepts_resubmitted_form(): void
    {
        $idp = $this->makeIdp('corp');
        $this->linkAccount($this->makeAdmin(), $idp);
        $config = $idp->config;

        Sanctum::actingAs($this->makeAdmin(self::allSsoPermissions()));
        $url = self::BASE.'/'.$idp->id;

        $form = $this->getJson($url)->assertOk()->assertJsonPath('data.abilities.identity_locked', true)->json('data');
        $form['sort_order'] = 7;
        $form['config']['email_claim'] = '';
        $this->putJson($url, $form)->assertOk();

        $saved = $idp->fresh();
        $this->assertSame(7, (int) $saved->sort_order);
        $this->assertSame($config['discovery_url'], $saved->config['discovery_url']);
        $this->assertSame('secret-798', $saved->secret('client_secret'));
    }

    /**
     * 관리자 계정이 연결되지 않았거나 요청자가 최고관리자면 잠기지 않는다.
     *
     * @scenario case=identity_editable
     *
     * @effects identity_editable
     *
     * @return void 반환값 없음
     */
    public function test_identity_settings_stay_editable_without_linked_admin_or_for_super(): void
    {
        $delegate = $this->makeAdmin(self::allSsoPermissions());
        $payload = ['config' => ['client_id' => 'changed'], 'secrets' => ['client_secret' => 'changed'], 'two_factor_mode' => 'always_skip'];

        $memberOnly = $this->makeIdp('memberonly');
        $this->linkAccount($this->makeMember(), $memberOnly);
        $withAdmin = $this->makeIdp('withadmin', ['owned_domains' => ['second798.test']]);
        $this->linkAccount($this->makeAdmin(), $withAdmin);

        foreach ([[$delegate, $memberOnly], [$this->makeSuper(), $withAdmin]] as [$actor, $idp]) {
            Sanctum::actingAs($actor);
            $url = self::BASE.'/'.$idp->id;
            $this->getJson($url)->assertOk()->assertJsonPath('data.abilities.identity_locked', false);
            $this->putJson($url, $payload)->assertOk();
            $this->postJson($url.'/scim-token')->assertOk();

            $saved = $idp->fresh();
            $this->assertSame('changed', $saved->config['client_id']);
            $this->assertSame('changed', $saved->secret('client_secret'));
            $this->assertSame('always_skip', $saved->two_factor_mode);
        }

        // SP 키 — 관리자가 연결된 SAML IdP 는 최고관리자가, 연결되지 않은 IdP 는 위임받은 관리자가 만든다
        $samlFree = $this->makeIdp('samlfree', ['protocol' => 'saml', 'enabled' => false, 'owned_domains' => ['third798.test']]);
        $samlAdmin = $this->makeIdp('samladmin', ['protocol' => 'saml', 'enabled' => false, 'owned_domains' => ['fourth798.test']]);
        $this->linkAccount($this->makeAdmin(), $samlAdmin);
        foreach ([[$delegate, $samlFree], [$this->makeSuper(), $samlAdmin]] as [$actor, $idp]) {
            Sanctum::actingAs($actor);
            $this->postJson(self::BASE.'/'.$idp->id.'/sp-keys')->assertOk();
        }
    }
}
