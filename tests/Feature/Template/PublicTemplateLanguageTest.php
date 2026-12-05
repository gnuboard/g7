<?php

namespace Tests\Feature\Template;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * 공개 다국어 응답에서 설정 화면 문구 분리 테스트 (공개 #167 묶음 D1)
 *
 * 종전에는 공개 `GET /api/templates/{관리자템플릿}/lang/{locale}.json` 응답에 설치된 전 템플릿(꺼진 것 포함)의
 * 설정 화면 문구가 `{템플릿id}.{묶음}` 으로 감싸여 실렸다. **무인증 라우트**라 꺼진 템플릿의 존재와 문구가 그대로
 * 밖으로 나갔다.
 *
 * 꺼진 템플릿만 빼는 방식은 쓸 수 없다 — 설정 화면은 꺼진 템플릿도 열 수 있어야 하므로 그러면 그 화면 문구가
 * 비어 버린다. 그래서 통로를 관리자 인증 경로(`GET /api/admin/templates/{식별자}/settings/lang/{locale}`)로 옮겼다.
 */
class PublicTemplateLanguageTest extends TestCase
{
    use CreatesTemplateSettingsFixtures;
    use RefreshDatabase;

    /**
     * 테스트가 만든 픽스처·캐시를 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanUpTemplateSettingsFixtures();
        Cache::flush();

        parent::tearDown();
    }

    /**
     * 설정 문구를 가진 템플릿을 만듭니다.
     *
     * @param  string  $identifier  식별자
     * @param  string  $type  종류 (user|admin)
     * @param  string  $status  상태 (active|inactive)
     * @return void 반환값 없음
     */
    private function makeWithStrings(string $identifier, string $type, string $status): void
    {
        $this->makeSettingsTemplate($identifier, $type, $status);

        $root = base_path('templates/'.$identifier);
        File::ensureDirectoryExists($root.'/lang');
        File::put($root.'/lang/ko.json', json_encode([
            'settings' => ['screen' => ['choose_file' => '파일 고르기 '.$identifier]],
            'common' => ['ok' => '확인 '.$identifier],
        ], JSON_UNESCAPED_UNICODE));
        File::put($root.'/components.settings.json', json_encode([
            'identifier' => $identifier,
            'version' => '1.0.0',
            'lang' => ['settings', 'common'],
            'components' => ['basic' => [], 'composite' => [], 'layout' => []],
        ]));
    }

    /**
     * 공개 다국어 응답에 설정 문구가 하나도 없다 — 켜진 템플릿도, 꺼진 템플릿도.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_strings_wrapped_for_admin
     *
     * @return void 반환값 없음
     */
    public function test_public_language_response_carries_no_settings_strings(): void
    {
        $this->makeWithStrings('qa167-host', 'admin', 'active');
        $this->makeWithStrings('qa167-on', 'user', 'active');
        $this->makeWithStrings('qa167-off', 'user', 'inactive');

        $response = $this->get('/api/templates/qa167-host/lang/ko.json')->assertStatus(200);
        $body = $response->json();
        $keys = array_keys(is_array($body) ? $body : []);

        $this->assertNotContains('qa167-off', $keys, '꺼진 템플릿 문구가 무인증 공개 응답에 남아 있다');
        $this->assertNotContains('qa167-on', $keys, '켜진 템플릿 설정 문구도 공개 응답에서는 빠진다');
        $this->assertStringNotContainsString('파일 고르기 qa167-off', $response->getContent());
    }

    /**
     * 관리자 인증 경로가 그 템플릿 문구만 `{템플릿id}.{묶음}` 으로 내준다 — 꺼진 템플릿도.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_strings_wrapped_for_admin
     *
     * @return void 반환값 없음
     */
    public function test_admin_route_returns_only_that_template_strings(): void
    {
        $this->makeWithStrings('qa167-host', 'admin', 'active');
        $this->makeWithStrings('qa167-off', 'user', 'inactive');

        $admin = $this->makeAdmin();

        $body = $this->actingAs($admin)->get('/api/admin/templates/qa167-off/settings/lang/ko.json')->assertStatus(200)->json('data');

        $this->assertSame(['qa167-off'], array_keys($body), '다른 템플릿 문구가 섞였다');
        $this->assertSame('파일 고르기 qa167-off', $body['qa167-off']['settings']['screen']['choose_file'] ?? null);
        $this->assertSame('확인 qa167-off', $body['qa167-off']['common']['ok'] ?? null);
    }

    /**
     * 비인증·미설치 요청은 막는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_strings_wrapped_for_admin
     *
     * @return void 반환값 없음
     */
    public function test_admin_route_requires_auth_and_installed_template(): void
    {
        $this->makeWithStrings('qa167-off', 'user', 'inactive');

        // 비인증 — 꺼진 템플릿 문구가 무인증으로 나가지 않는다(종전 공개 경로가 하던 일)
        $this->getJson('/api/admin/templates/qa167-off/settings/lang/ko.json')->assertStatus(401);

        // 설정 권한 없는 관리자도 막는다
        $this->actingAs($this->makeAdmin(['core.settings.read']))
            ->getJson('/api/admin/templates/qa167-off/settings/lang/ko.json')
            ->assertForbidden();

        // 미설치 템플릿
        $this->actingAs($this->makeAdmin())
            ->getJson('/api/admin/templates/qa167-missing/settings/lang/ko.json')
            ->assertStatus(404);
    }

    /**
     * 설정 화면을 공급하지 않는 템플릿은 빈 데이터 — 그 화면 자체가 열리지 않는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_strings_wrapped_for_admin
     *
     * @return void 반환값 없음
     */
    public function test_template_without_settings_screen_returns_empty_data(): void
    {
        $this->makeSettingsTemplate('qa167-noscreen', 'user', 'inactive', null, withLayout: false);

        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/api/admin/templates/qa167-noscreen/settings/lang/ko.json')
            ->assertStatus(200)
            ->assertJsonPath('data', []);
    }
}
