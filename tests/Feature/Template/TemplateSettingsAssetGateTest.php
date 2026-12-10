<?php

namespace Tests\Feature\Template;

use App\Extension\Template\TemplateSettingsSchema;
use App\Services\TemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * 꺼진 템플릿의 자산 서빙 게이트 테스트 (공개 #167)
 *
 * 설정 화면 묶음 적재가 「관리자 화면 전체 선적재」에서 「그 화면 진입 시 개별 적재」로 바뀌어도
 * **서빙 게이트는 그대로여야 한다** — 설정 화면은 꺼진 템플릿도 열 수 있어야 하므로 규약 2파일
 * ({@see TemplateSettingsSchema::SETTINGS_ASSETS})은 꺼진 템플릿도 내준다. 이 예외를 좁히면
 * 꺼진 템플릿 설정 화면이 통째로 죽고, 넓히면 꺼진 템플릿의 화면 부품이 밖으로 나간다.
 *
 * 형제 축(공개 다국어·editor-spec)은 PublicTemplateLanguageTest·EditorSpecVisibilityTest 가 잠근다.
 */
class TemplateSettingsAssetGateTest extends TestCase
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
     * 설정 묶음과 규약 밖 파일을 모두 갖춘 템플릿을 만듭니다.
     *
     * @param  string  $identifier  식별자
     * @param  string  $status  상태 (active|inactive)
     * @return void 반환값 없음
     */
    private function makeTemplateWithAssets(string $identifier, string $status): void
    {
        $this->makeSettingsTemplate($identifier, 'user', $status);

        $dist = base_path('templates/'.$identifier.'/dist');
        File::ensureDirectoryExists($dist.'/settings');
        File::ensureDirectoryExists($dist.'/js');
        File::ensureDirectoryExists($dist.'/css');
        File::put($dist.'/settings/settings.iife.js', 'window.__i167 = 1;');
        File::put($dist.'/settings/settings.css', '.i167{color:red}');
        File::put($dist.'/js/components.iife.js', 'window.__i167_main = 1;');
        File::put($dist.'/css/components.css', '.i167-main{color:blue}');
    }

    /**
     * 꺼진 템플릿도 규약 2파일은 내준다 — 설정 화면이 그 묶음을 받아야 열린다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_inactive_template_serves_contract_settings_assets(): void
    {
        $this->makeTemplateWithAssets('qa167-off', 'inactive');

        $service = app(TemplateService::class);

        foreach (TemplateSettingsSchema::SETTINGS_ASSETS as $relative) {
            $result = $service->getAssetFilePath('qa167-off', $relative);
            $this->assertTrue($result['success'], "꺼진 템플릿의 규약 파일을 막았다: {$relative}");
            $this->assertStringEndsWith(str_replace('/', DIRECTORY_SEPARATOR, $relative), str_replace('/', DIRECTORY_SEPARATOR, (string) $result['filePath']));
        }
    }

    /**
     * 꺼진 템플릿의 규약 밖 파일은 막는다 — 화면 부품·화면 CSS 는 켜진 템플릿만.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_inactive_template_blocks_non_contract_assets(): void
    {
        $this->makeTemplateWithAssets('qa167-off', 'inactive');

        $service = app(TemplateService::class);

        foreach (['js/components.iife.js', 'css/components.css'] as $relative) {
            $result = $service->getAssetFilePath('qa167-off', $relative);
            $this->assertFalse($result['success'], "꺼진 템플릿의 규약 밖 파일을 내줬다: {$relative}");
            $this->assertSame('template_not_found', $result['error']);
        }
    }

    /**
     * 켜진 템플릿은 규약 밖 파일도 내준다 — 게이트가 꺼진 상태에만 걸린다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_active_template_serves_every_built_asset(): void
    {
        $this->makeTemplateWithAssets('qa167-on', 'active');

        $service = app(TemplateService::class);

        foreach (['settings/settings.css', 'settings/settings.iife.js', 'js/components.iife.js', 'css/components.css'] as $relative) {
            $this->assertTrue($service->getAssetFilePath('qa167-on', $relative)['success'], "켜진 템플릿의 파일을 막았다: {$relative}");
        }
    }

    /**
     * 규약 경로를 돌려 쓴 주소는 막는다 — 정제 전 문자열이 규약과 다르면 통과시키지 않는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_inactive_template_blocks_path_traversal_dressed_as_contract(): void
    {
        $this->makeTemplateWithAssets('qa167-off', 'inactive');

        $service = app(TemplateService::class);

        foreach ([
            'settings/../js/components.iife.js',
            'settings/./../css/components.css',
            // 정제하면 규약 경로가 되지만 **판정은 정제 전 문자열**로 한다 — 돌려 쓴 주소를 규약으로 보지 않는다
            'settings/../settings/settings.css',
            '../qa167-off/dist/settings/settings.css',
            'dist/settings/settings.css',
        ] as $relative) {
            $result = $service->getAssetFilePath('qa167-off', $relative);
            $this->assertFalse($result['success'], "우회 주소를 내줬다: {$relative}");
            $this->assertSame('template_not_found', $result['error'], "우회 주소가 다른 단계에서 걸렸다: {$relative}");
        }
    }

    /**
     * 구분자·앞 슬래시만 다른 같은 규약 경로는 통과시킨다 — 서버·클라이언트가 만든 주소 모양이 갈려도 404 가 되지 않게.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_inactive_template_accepts_normalized_contract_paths(): void
    {
        $this->makeTemplateWithAssets('qa167-off', 'inactive');

        $service = app(TemplateService::class);

        foreach (['/settings/settings.css', 'settings\\settings.css', '\\settings\\settings.iife.js'] as $relative) {
            $this->assertTrue(
                $service->getAssetFilePath('qa167-off', $relative)['success'],
                "같은 규약 경로의 다른 표기를 막았다: {$relative}"
            );
        }
    }

    /**
     * 설치되지 않은 템플릿은 규약 경로여도 막는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_uninstalled_template_is_blocked(): void
    {
        $service = app(TemplateService::class);

        $result = $service->getAssetFilePath('qa167-missing', 'settings/settings.css');

        $this->assertFalse($result['success']);
        $this->assertSame('template_not_found', $result['error']);
    }

    /**
     * 꺼진 템플릿에 묶음이 빌드되어 있지 않으면 파일 없음으로 끝난다 — 서버가 존재 여부를 미리 알려 주지 않는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_inactive_template_without_built_bundle_reports_file_not_found(): void
    {
        $this->makeSettingsTemplate('qa167-nobuild', 'user', 'inactive');

        $result = app(TemplateService::class)->getAssetFilePath('qa167-nobuild', 'settings/settings.css');

        $this->assertFalse($result['success']);
        $this->assertSame('file_not_found', $result['error'], '게이트가 아니라 파일 부재로 끝나야 한다 — 404 가 곧 「묶음 없음」이다');
    }

    /**
     * 공개 자산 라우트도 같은 판정을 따른다 — 서비스 단위 판정과 HTTP 응답이 갈리지 않게.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_public_asset_route_matches_the_gate(): void
    {
        $this->makeTemplateWithAssets('qa167-off', 'inactive');

        $this->get('/api/templates/assets/qa167-off/settings/settings.css')->assertStatus(200);
        $this->get('/api/templates/assets/qa167-off/settings/settings.iife.js')->assertStatus(200);
        $this->get('/api/templates/assets/qa167-off/js/components.iife.js')->assertStatus(404);
        $this->get('/api/templates/assets/qa167-off/css/components.css')->assertStatus(404);
    }
}
