<?php

namespace Tests\Feature\Settings;

use App\Models\Role;
use App\Models\User;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Services\SettingsService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 환경설정 범주 `member` — 기본값, 탭 저장, 공개 노출 범위.
 *
 * 닉네임 금지어와 영역별 표시 이름 설정은 비로그인 공개 API 로 나가면 안 된다.
 */
class MemberSettingsCategoryTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    /**
     * 권한을 시딩하고 최고관리자 토큰을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->create(['is_super' => true]);
        $adminRole = Role::where('identifier', 'admin')->first();
        if ($adminRole) {
            $admin->roles()->attach($adminRole->id, ['assigned_at' => now(), 'assigned_by' => null]);
        }
        $this->token = $admin->fresh()->createToken('test')->plainTextToken;
    }

    /**
     * 인증 헤더를 만듭니다.
     *
     * @return array<string, string> 헤더
     */
    private function auth(): array
    {
        return ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json'];
    }

    /**
     * 기본값은 종전 동작과 같다 — 닉네임 정책 전부 꺼짐, 모든 영역 「이름」(상품 문의만 가린 이름).
     *
     * @scenario setting=defaults
     *
     * @effects member_settings_defaults_keep_legacy_behavior
     *
     * @return void 반환값 없음
     */
    public function test_defaults_keep_legacy_behavior(): void
    {
        $member = app(SettingsService::class)->getSettings('member');

        $this->assertFalse($member['nickname_unique']);
        $this->assertSame([], $member['nickname_banned_words']);
        $this->assertSame(0, $member['nickname_change_interval_days']);
        $this->assertSame(['name'], $member['display_name_selectable_kinds']);
        $this->assertSame('name', $member['display_name_member_default_kind']);
        // 사이트 기본은 「회원이 고른 값」이다. 회원 기본 종류가 「이름」이고 고를 수 있는 종류도 「이름」뿐이라 보이는 이름은 종전과 같다.
        $this->assertSame(['mode' => 'member'], $member['display_name_areas']['core:site']);
        $this->assertSame(['mode' => 'fixed', 'kind' => 'name'], $member['display_name_areas']['core:admin']);
        $this->assertSame(['mode' => 'fixed', 'kind' => 'masked_name'], $member['display_name_areas']['sirsoft-ecommerce:inquiry']);
    }

    /**
     * 회원 탭 저장이 통과하고 저장한 값이 다시 읽힌다.
     *
     * @scenario setting=save
     *
     * @effects member_settings_tab_save_roundtrip
     *
     * @return void 반환값 없음
     */
    public function test_member_tab_save_roundtrip(): void
    {
        $this->postJson('/api/admin/settings', [
            '_tab' => 'member',
            'member' => [
                'nickname_unique' => true,
                'nickname_banned_words' => ['관리자', 'admin'],
                'nickname_change_interval_days' => 30,
            ],
        ], $this->auth())->assertOk();

        $member = $this->getJson('/api/admin/settings', $this->auth())->assertOk()->json('data.member');
        $this->assertTrue($member['nickname_unique']);
        $this->assertSame(['관리자', 'admin'], $member['nickname_banned_words']);
        $this->assertSame(30, $member['nickname_change_interval_days']);
        // 보내지 않은 키는 기본값으로 남는다(범주는 기본값과 얕게 병합된다).
        $this->assertSame(['name'], $member['display_name_selectable_kinds']);
    }

    /**
     * 회원 탭의 값 검증 — 변경 주기 범위, 금지어 길이·중복, 영역 방식.
     *
     * @scenario setting=validation
     *
     * @effects member_settings_validation
     *
     * @return void 반환값 없음
     */
    public function test_member_tab_validation(): void
    {
        $save = fn (array $member) => $this->postJson('/api/admin/settings', ['_tab' => 'member', 'member' => $member], $this->auth());

        $save(['nickname_change_interval_days' => -1])->assertStatus(422)->assertJsonValidationErrors(['member.nickname_change_interval_days']);
        $save(['nickname_change_interval_days' => 3651])->assertStatus(422)->assertJsonValidationErrors(['member.nickname_change_interval_days']);
        $save(['nickname_banned_words' => [str_repeat('가', 51)]])->assertStatus(422)->assertJsonValidationErrors(['member.nickname_banned_words.0']);
        $save(['nickname_banned_words' => ['중복', '중복']])->assertStatus(422);
        $save(['display_name_areas' => ['core:site' => ['mode' => 'random']]])->assertStatus(422)->assertJsonValidationErrors(['member.display_name_areas.core:site.mode']);
        $save(['display_name_selectable_kinds' => []])->assertStatus(422)->assertJsonValidationErrors(['member.display_name_selectable_kinds']);
    }

    /**
     * 공개 설정에는 회원이 고를 수 있는 종류, 회원 기본 종류, 닉네임 변경 주기만 나가고 금지어·영역 설정은 나가지 않는다.
     *
     * @scenario setting=frontend_exposure
     *
     * @effects member_settings_public_exposure_is_limited
     *
     * @return void 반환값 없음
     */
    public function test_public_frontend_config_exposes_only_safe_keys(): void
    {
        $this->postJson('/api/admin/settings', [
            '_tab' => 'member',
            'member' => ['nickname_banned_words' => ['비밀금지어'], 'nickname_change_interval_days' => 7],
        ], $this->auth())->assertOk();

        $frontend = app(SettingsService::class)->getFrontendSettings();
        $this->assertSame(
            // 7.2.2: 업로드 화면 사전 검사용 프로필 이미지 용량과 이름 옆 프로필 이미지 표시 여부가 더해졌다
            ['display_name_selectable_kinds', 'display_name_member_default_kind', 'nickname_change_interval_days', 'avatar_max_size_kb', 'avatar_icon_enabled'],
            array_keys($frontend['member']),
        );
        $this->assertSame(7, $frontend['member']['nickname_change_interval_days']);

        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/frontend-config', ['Accept' => 'application/json'])->assertOk();
        $body = $public->getContent();
        $this->assertStringNotContainsString('비밀금지어', $body, '닉네임 금지어가 공개 설정 응답에 실렸다');
        $this->assertStringNotContainsString('nickname_banned_words', $body);
        $this->assertStringNotContainsString('display_name_areas', $body, '영역별 표시 이름 설정이 공개 설정 응답에 실렸다');
        // 재변경 기간·글자 수·가로세로 상한은 서버 판정이라 공개 설정에 나가지 않는다
        $this->assertStringNotContainsString('profile_visibility_change_interval_days', $body);
        $this->assertStringNotContainsString('avatar_max_width', $body);
    }

    /**
     * 7.2.2 의 새 회원 키 다섯 개는 기본값이 지금 동작과 같고(자르지 않음, 제한 없음, 2MB, 전역 상한, 아이콘 보임),
     * 범위를 벗어나면 422 이며, 범위 안의 값은 저장 뒤 다시 읽힌다.
     *
     * @scenario setting=display_items_960
     *
     * @effects member_display_items_defaults, member_display_items_range_validation, member_display_items_roundtrip
     *
     * @return void 반환값 없음
     */
    public function test_display_item_keys_defaults_validation_and_roundtrip(): void
    {
        $member = app(SettingsService::class)->getSettings('member');
        $this->assertSame(0, $member['display_name_max_length']);
        $this->assertSame(0, $member['profile_visibility_change_interval_days']);
        $this->assertSame(2048, $member['avatar_max_size_kb']);
        $this->assertSame(0, $member['avatar_max_width']);
        $this->assertSame(0, $member['avatar_max_height']);
        $this->assertTrue($member['avatar_icon_enabled']);

        $save = fn (array $values) => $this->postJson('/api/admin/settings', ['_tab' => 'member', 'member' => $values], $this->auth());

        foreach ([
            'display_name_max_length' => [-1, 51],
            'profile_visibility_change_interval_days' => [-1, 3651],
            'avatar_max_size_kb' => [63, 10241],
            'avatar_max_width' => [-1, 4001],
            'avatar_max_height' => [-1, 4001],
        ] as $key => $bad) {
            foreach ($bad as $value) {
                $save([$key => $value])->assertStatus(422)->assertJsonValidationErrors(['member.'.$key]);
            }
        }
        $save(['avatar_icon_enabled' => 'maybe'])->assertStatus(422)->assertJsonValidationErrors(['member.avatar_icon_enabled']);

        $save([
            'display_name_max_length' => 50,
            'profile_visibility_change_interval_days' => 7,
            'avatar_max_size_kb' => 512,
            'avatar_max_width' => 200,
            'avatar_max_height' => 200,
            'avatar_icon_enabled' => false,
        ])->assertOk();

        $saved = $this->getJson('/api/admin/settings', $this->auth())->assertOk()->json('data.member');
        $this->assertSame(50, $saved['display_name_max_length']);
        $this->assertSame(7, $saved['profile_visibility_change_interval_days']);
        $this->assertSame(512, $saved['avatar_max_size_kb']);
        $this->assertSame(200, $saved['avatar_max_width']);
        $this->assertFalse($saved['avatar_icon_enabled']);
    }

    /**
     * 회원 탭을 저장하면 이름과 프로필 이미지가 구워진 SEO 캐시를 모두 비운다(글자 수, 아이콘 설정 포함).
     *
     * @scenario setting=seo_clear
     *
     * @effects member_save_clears_seo_cache
     *
     * @return void 반환값 없음
     */
    public function test_member_save_clears_seo_cache(): void
    {
        $manager = \Mockery::mock(SeoCacheManagerInterface::class)->shouldIgnoreMissing();
        $manager->shouldReceive('clearAll')->atLeast()->once();
        $this->app->instance(SeoCacheManagerInterface::class, $manager);

        $this->postJson('/api/admin/settings', [
            '_tab' => 'member',
            'member' => ['display_name_max_length' => 8, 'avatar_icon_enabled' => false],
        ], $this->auth())->assertOk();
    }
}
