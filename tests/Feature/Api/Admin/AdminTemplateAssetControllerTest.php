<?php

namespace Tests\Feature\Api\Admin;

use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Repositories\ModuleRepositoryInterface;
use App\Enums\ExtensionStatus;
use App\Extension\HookManager;
use App\Http\Controllers\Api\Admin\AdminTemplateAssetController;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Models\TemplateLayoutVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * AdminTemplateAssetController 회귀 테스트
 *
 * 회귀 원인: 본 컨트롤러가 `$this->logApiUsage(...)` 를 호출했으나
 * `AdminBaseController` 에는 그 메서드가 정의되어 있지 않아 500 에러 발생.
 * 또한 `getEditorAssets` 가 `public/manifest.json` 위치를 가정했지만 실제
 * 빌드 결과물은 `dist/js/components.iife.js` 에 위치해 manifest_present=false
 * 로 떨어졌다. 본 테스트는 두 결함을 함께 가드.
 */
class AdminTemplateAssetControllerTest extends TestCase
{
    use CreatesTemplateSettingsFixtures;
    use RefreshDatabase;

    protected array $requiredExtensions = [
        'plugins/sirsoft-gdpr',
        'modules/sirsoft-ecommerce',
    ];

    private User $adminUser;

    private string $adminToken;

    /**
     * 이 테스트가 만든 템플릿 픽스처와 캐시를 정리한다.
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
     * 레이아웃 편집 권한(`core.templates.layouts.edit`)을 가진 관리자 토큰을 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $editPermission = Permission::firstOrCreate([
            'identifier' => 'core.templates.layouts.edit',
        ], [
            'name' => '레이아웃 편집',
            'display_name' => '레이아웃 편집',
            'type' => 'admin',
        ]);

        $role = Role::firstOrCreate(['identifier' => 'super-admin'], [
            'name' => 'Super Admin',
            'display_name' => 'Super Admin',
            'is_default' => false,
        ]);
        $role->permissions()->syncWithoutDetaching([$editPermission->id]);

        $this->adminUser = User::factory()->create();
        $this->adminUser->roles()->syncWithoutDetaching([$role->id]);

        $this->adminToken = $this->adminUser->createToken('admin')->plainTextToken;
    }

    /**
     * 편집기 자산 매니페스트 엔드포인트가 치명 오류 없이 200 과 매니페스트 구조를 돌려준다.
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_get_editor_assets_returns_200_without_fatal_error(): void
    {
        // 편집기는 sirsoft-basic 설치본(templates/sirsoft-basic)만 읽는다 — 배포 원본 폴백 없음.
        // 설치본 빌드가 없어도 200 + manifest_present=false 로 흘러야 한다.
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor-assets');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'message',
            'data' => ['identifier', 'js', 'css', 'manifest_present'],
        ]);

        // 빌드된 IIFE 파일이 설치본에 존재하면 manifest_present=true
        // 빌드되지 않았으면 false (빌드 누락 케이스도 200 으로 흘러야 함)
        $data = $response->json('data');
        $this->assertIsArray($data['js']);
        $this->assertIsArray($data['css']);
        $this->assertIsBool($data['manifest_present']);

        // 빌드되어 있고 **설치된 템플릿이면** js 배열에 components.iife.js URL 이 들어 있어야 함.
        // DB 행이 없으면 받을 수 없는 주소라 내주지 않는다(꺼진 템플릿 축은 아래 전용 테스트).
        $installed = Template::where('identifier', 'sirsoft-basic')
            ->whereIn('status', [ExtensionStatus::Active->value, ExtensionStatus::Inactive->value])
            ->exists();

        if ($data['manifest_present'] && $installed) {
            $this->assertNotEmpty($data['js']);
            $this->assertStringContainsString('components.iife.js', $data['js'][0]);
        } else {
            $this->assertSame([], $data['js'], '설치되지 않은 템플릿에 404 날 주소를 내줬다');
        }
    }

    /**
     * 꺼진 템플릿에도 부품 번들(JS) 주소와 그 템플릿만의 자원 허가 쿠키를 내준다 — 시각 편집기가 켜기 전 화면을 그린다.
     *
     * `<script src>` 는 인증 헤더를 실을 수 없어, 편집 권한을 확인한 매니페스트 응답이 서명 쿠키를 굽고 공개 자산 라우트가
     * 그 쿠키로만 문을 연다. 종전에는 주소를 내지 않아 캔버스가 비었다(공개 #167 묶음 D3 를 대체, 7.2.3).
     *
     * @effects editor_endpoints_respond_200_for_installed_template, inactive_template_editor_receives_bundle_grant
     *
     * @return void 반환값 없음
     */
    public function test_get_editor_assets_grants_the_bundle_of_an_inactive_template(): void
    {
        // 매니페스트는 **DB 상태 + 설치본 빌드**로 갈린다. 설치본 빌드를 남의 템플릿(`sirsoft-basic`)에 기대면
        // 그 빌드가 없는 클론에서 이 축이 조용히 건너뛰어진다 — 초록이지만 아무것도 재지 않은 상태가 된다.
        // 그래서 DB 행과 두 빌드 산출물을 **이 테스트가 직접 만든다**(tearDown 이 지운다).
        $identifier = 'qa167-assets';
        $template = $this->makeSettingsTemplate($identifier, 'user', ExtensionStatus::Active->value);

        $root = base_path('templates/'.$identifier);
        File::ensureDirectoryExists($root.'/dist/js');
        File::put($root.'/dist/js/components.iife.js', '/* qa167 */');
        File::ensureDirectoryExists($root.'/dist/css');
        File::put($root.'/dist/css/components.css', '/* qa167 */');

        $headers = ['Authorization' => "Bearer {$this->adminToken}", 'Accept' => 'application/json'];

        // 켜진 상태 — 주소를 낸다
        Cache::flush();
        $active = $this->withHeaders($headers)->getJson("/api/admin/templates/{$identifier}/editor-assets")
            ->assertStatus(200)->json('data');

        $this->assertTrue($active['manifest_present'], '이 테스트가 만든 빌드가 있으므로 매니페스트는 있다 — 건너뛰지 않는다');
        $this->assertNotEmpty($active['js'], '켜진 템플릿에는 부품 번들 주소를 낸다');

        // 꺼진 상태 — 같은 모양이고, 그 템플릿만의 자원 허가 쿠키를 함께 굽는다
        $template->update(['status' => ExtensionStatus::Inactive->value]);
        Cache::flush();
        $response = $this->withHeaders($headers)->getJson("/api/admin/templates/{$identifier}/editor-assets")->assertStatus(200);
        $inactive = $response->json('data');

        $this->assertTrue($inactive['manifest_present'], '빌드가 있으면 매니페스트는 있다 — 「재업데이트」 안내로 바뀌지 않는다');
        $this->assertCount(1, $inactive['js']);
        $this->assertStringContainsString("/api/templates/assets/{$identifier}", $inactive['js'][0]);

        $cookie = $response->getCookie('g7_template_editor_'.$identifier, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/api/templates', $cookie->getPath());

        // 허가가 없으면 종전대로 막히고, 있으면 내주되 캐시에 남기지 않는다
        $url = "/api/templates/assets/{$identifier}/js/components.iife.js";
        $grant = fn (string $name, string $value) => $this->call('GET', $url, [], [$name => $value]);
        $this->get($url)->assertNotFound();
        $ok = $grant($cookie->getName(), $cookie->getValue())->assertOk();
        $this->assertStringContainsString('no-store', (string) $ok->headers->get('Cache-Control'));

        // 다른 템플릿의 허가·고친 만료 시각·만료된 허가는 받지 않는다
        $grant('g7_template_editor_other', $cookie->getValue())->assertNotFound();
        $grant($cookie->getName(), '9999999999.'.explode('.', $cookie->getValue())[1])->assertNotFound();
        $this->travel(5)->hours();
        $grant($cookie->getName(), $cookie->getValue())->assertNotFound();
        $this->travelBack();
        // 주소 끝의 판 번호(v)는 캐시를 비운 시각이라 비교에서 뺀다
        $path = fn (array $urls): array => array_map(fn (string $css): string => strtok($css, '?'), $urls);
        $this->assertSame($path($active['css']), $path($inactive['css']), 'CSS 는 관리자 전용 경로라 꺼진 템플릿도 그대로 내준다');
    }

    /**
     * 편집기 components.json 엔드포인트가 설치본을 읽어 200 을 돌려준다.
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_components_returns_200_without_fatal_error(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/components.json');

        $response->assertStatus(200);
        $response->assertJsonStructure(['success', 'message', 'data']);
    }

    /**
     * 편집기 config 엔드포인트가 **꺼진 템플릿에도** template.json + cache_version 을 내준다.
     *
     * 공개 `templates/{id}/config.json` 은 꺼진 템플릿에 404 다. 편집기는 그 값에서 오류 코드 목록·
     * `scroll_restoration` 초깃값·최신 `cache_version` 을 읽으므로, 폴백이 없으면 꺼 둔 템플릿을
     * 편집할 때 그 세 자리가 아무 안내 없이 빈다(공개 #167 묶음 D2 잔여).
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_config_returns_template_json_for_inactive_template(): void
    {
        $template = Template::firstOrCreate(
            ['identifier' => 'sirsoft-basic'],
            [
                'vendor' => 'sirsoft',
                'name' => ['ko' => 'sirsoft-basic', 'en' => 'sirsoft-basic'],
                'description' => ['ko' => '', 'en' => ''],
                'version' => '1.0.0',
                'type' => 'user',
                'status' => ExtensionStatus::Active->value,
            ]
        );

        $headers = ['Authorization' => "Bearer {$this->adminToken}", 'Accept' => 'application/json'];

        // 공개 경로는 꺼진 템플릿을 막는다 — 폴백이 필요한 이유를 같은 시험에서 고정한다
        $template->update(['status' => ExtensionStatus::Inactive->value]);
        Cache::flush();
        $this->getJson('/api/templates/sirsoft-basic/config.json')->assertStatus(404);

        // 관리자 편집기 경로는 꺼진 상태에서도 내준다
        $inactive = $this->withHeaders($headers)
            ->getJson('/api/admin/templates/sirsoft-basic/editor/config.json')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('sirsoft-basic', $inactive['identifier'] ?? null, 'template.json 전문을 내준다');
        $this->assertArrayHasKey('cache_version', $inactive, '편집기가 신선한 lang 을 받으려면 최신 버전이 필요하다');
        $this->assertIsInt($inactive['cache_version']);

        // 켜진 상태에서도 같은 모양 — 상태 가드가 아니라 편집 권한이 게이트다
        $template->update(['status' => ExtensionStatus::Active->value]);
        Cache::flush();
        $active = $this->withHeaders($headers)
            ->getJson('/api/admin/templates/sirsoft-basic/editor/config.json')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame($inactive['identifier'], $active['identifier']);
    }

    /**
     * 편집기 레이아웃 엔드포인트가 꺼진 템플릿의 병합 레이아웃을 출처 메타와 함께 내준다.
     *
     * 공개 `GET /api/layouts/{템플릿}/{이름}` 은 꺼진 템플릿에 404 라, 부품·문구·명세·설정값이 모두
     * 관리자 경로로 복구돼도 캔버스가 비어 편집이 성립하지 않았다(공개 #167 묶음 D 잔여).
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_layout_returns_merged_document_with_source_meta_for_inactive_template(): void
    {
        $template = Template::firstOrCreate(
            ['identifier' => 'sirsoft-basic'],
            [
                'vendor' => 'sirsoft',
                'name' => ['ko' => 'sirsoft-basic', 'en' => 'sirsoft-basic'],
                'description' => ['ko' => '', 'en' => ''],
                'version' => '1.0.0',
                'type' => 'user',
                'status' => ExtensionStatus::Active->value,
            ]
        );

        $headers = ['Authorization' => "Bearer {$this->adminToken}", 'Accept' => 'application/json'];

        // 레이아웃을 이 시험이 직접 만든다 — 클론에 무엇이 들어 있는지에 기대면 가드가 조용히 건너뛰어진다
        $name = 'qa167_editor_layout';
        TemplateLayout::create([
            'template_id' => $template->id,
            'name' => $name,
            'content' => ['components' => [['name' => 'Div', 'props' => ['id' => 'qa167_root']]]],
        ]);
        Cache::flush();

        // 공개 경로는 꺼진 템플릿을 막는다 — 폴백이 필요한 이유를 같은 시험에서 고정한다
        $template->update(['status' => ExtensionStatus::Inactive->value]);
        Cache::flush();
        $this->getJson("/api/layouts/sirsoft-basic/{$name}.json?with_source_meta=1")->assertStatus(404);

        // 공개 훅 짝(`core.layout.before_get`·`core.layout.after_get`)이 **둘 다** 불려야 한다 —
        // 전에서 켜고 후에서 거두는 구독자가 이 경로에서 켜기만 하고 거두지 못하면 안 된다.
        $fired = [];
        HookManager::addAction('core.layout.before_get', function () use (&$fired) {
            $fired[] = 'before';
        });
        HookManager::addAction('core.layout.after_get', function () use (&$fired) {
            $fired[] = 'after';
        });

        $data = $this->withHeaders($headers)
            ->getJson("/api/admin/templates/sirsoft-basic/editor/layout/{$name}.json")
            ->assertStatus(200)
            ->json('data');

        $this->assertIsArray($data['components'] ?? null, '병합된 components 를 내준다');
        $this->assertArrayHasKey('lock_version', $data, '편집기 저장 충돌 판정에 필요하다');
        $this->assertSame(['before', 'after'], $fired, '공개 훅 짝이 순서대로 둘 다 불려야 한다');

        // 출처 메타가 없으면 주입 조각이 「잠금 없음」으로 판정돼 편집기가 드래그·속성 편집을 열어 버린다
        $encoded = json_encode($data['components']);
        $this->assertStringContainsString('__source', (string) $encoded, '출처 메타가 빠졌다 — 공개 경로와 같은 산출이어야 한다');

        $template->update(['status' => ExtensionStatus::Active->value]);
        Cache::flush();
    }

    /**
     * 편집기 레이아웃 엔드포인트가 미설치 식별자·없는 레이아웃에 404 를, 비인증에 401 을 준다.
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_layout_rejects_unknown_identifier_and_unauthorized(): void
    {
        $this->getJson('/api/admin/templates/sirsoft-basic/editor/layout/qa167_editor_layout.json')->assertStatus(401);

        $headers = ['Authorization' => "Bearer {$this->adminToken}", 'Accept' => 'application/json'];

        $this->withHeaders($headers)
            ->getJson('/api/admin/templates/qa167-not-installed/editor/layout/qa167_editor_layout.json')
            ->assertStatus(404);

        $this->withHeaders($headers)
            ->getJson('/api/admin/templates/sirsoft-basic/editor/layout/qa167-no-such-layout.json')
            ->assertStatus(404);
    }

    /**
     * 편집기 config 엔드포인트가 미설치 식별자에 404 를, 비인증·무권한에 401·403 을 준다.
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_config_rejects_unknown_identifier_and_unauthorized(): void
    {
        $this->getJson('/api/admin/templates/sirsoft-basic/editor/config.json')->assertStatus(401);

        $this->withHeaders(['Authorization' => "Bearer {$this->adminToken}", 'Accept' => 'application/json'])
            ->getJson('/api/admin/templates/qa167-not-installed/editor/config.json')
            ->assertStatus(404);
    }

    /**
     * 편집기 routes.json 엔드포인트가 설치본을 읽어 200 을 돌려준다.
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_routes_returns_200_without_fatal_error(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/routes.json');

        $response->assertStatus(200);
        $response->assertJsonStructure(['success', 'message', 'data']);
    }

    /**
     * 편집기 routes 응답의 각 라우트에 source 태깅(`{kind, identifier}`)이 포함된다.
     *
     * 회귀: 편집기 진입 routes fetch 를 가드 엔드포인트로 전환할 때,
     * 가드 컨트롤러가 raw routes.json 을 그대로 반환해 source 태깅이 빠졌다. 편집기
     * `buildRouteTree`(useRouteTree)는 `route.source.kind` 로 그룹핑하므로, source 가
     * 없으면 클라이언트가 `undefined.kind` 접근에서 throw → 라우트 트리 전체가 network
     * 에러로 무너졌다(유효한 토큰으로도 편집기 진입 불가). public getRoutes 와 동일하게
     * 모든 라우트에 source 를 태깅해야 한다.
     *
     * @effects editor_routes_tag_every_route_with_source
     *
     * @return void 반환값 없음
     */
    public function test_serve_routes_tags_every_route_with_source(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/routes.json');

        $response->assertStatus(200);
        $routes = $response->json('data.routes');
        $this->assertIsArray($routes);
        $this->assertNotEmpty($routes, '편집기 routes 응답에 라우트가 1개 이상 있어야 한다');

        foreach ($routes as $route) {
            $this->assertArrayHasKey('source', $route, "라우트({$route['path']})에 source 태깅 누락");
            $this->assertIsArray($route['source']);
            $this->assertArrayHasKey('kind', $route['source']);
            $this->assertContains(
                $route['source']['kind'],
                ['template', 'module', 'plugin', 'core'],
                "라우트({$route['path']}) source.kind 가 허용 값이 아님"
            );
        }
    }

    /**
     * 편집기 routes 응답이 base 레이아웃 + 인라인 모달 목록을 함께 반환한다.
     *
     * 위지윅 편집기 라우트 트리의 `[공통 레이아웃]` ·
     * `[모달]` 그룹은 base/modal 정보가 필요하나, 종전 routes 응답은 `{version, routes}`
     * 만 반환해 두 그룹이 영구히 미표시였다(클라이언트가 `baseLayouts:[], modals:[]` 하드
     * 코딩으로 디그레이드). 백엔드가 레이아웃 파일에서 `meta.is_base` base 레이아웃과
     * 인라인 `modals[]` 를 수집해 응답에 실어야 두 그룹이 트리에 표시된다.
     *
     * @effects editor_routes_collect_base_layouts_and_modals
     *
     * @return void 반환값 없음
     */
    public function test_serve_routes_includes_base_layouts_and_modals(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/routes.json');

        $response->assertStatus(200);

        // base_layouts / modals 키가 응답에 존재하고 배열이어야 한다.
        $response->assertJsonStructure([
            'data' => ['version', 'routes', 'base_layouts', 'modals'],
        ]);

        $baseLayouts = $response->json('data.base_layouts');
        $modals = $response->json('data.modals');
        $this->assertIsArray($baseLayouts);
        $this->assertIsArray($modals);

        // sirsoft-basic 은 `_user_base`(meta.is_base) 를 가진다 — base 레이아웃 1개 이상.
        $this->assertNotEmpty($baseLayouts, 'base_layouts 에 base 레이아웃이 1개 이상 있어야 한다');
        $baseNames = array_column($baseLayouts, 'layout_name');
        $this->assertContains('_user_base', $baseNames, '`_user_base` 가 base_layouts 에 포함돼야 한다');
        foreach ($baseLayouts as $base) {
            $this->assertArrayHasKey('layout_name', $base);
            $this->assertArrayHasKey('label', $base);
        }

        // sirsoft-basic 의 모달은 전부 partial 참조(`{"partial": "..."}`)이며
        // 라우트 레이아웃은 하위 디렉토리(`auth/`, `shop/` 등)에 있다. 종전 수집 로직은
        // (1) partial 참조 모달을 건너뛰고 (2) 최상위 디렉토리만 읽어 모달을 전부 누락했다.
        // 이제 partial 을 해석하고 재귀 순회하므로 모달이 1건 이상 수집돼야 한다.
        $this->assertNotEmpty($modals, 'partial 참조 모달도 수집돼 `[모달]` 그룹이 표시돼야 한다');

        // 모달 항목 구조 검증.
        foreach ($modals as $modal) {
            $this->assertArrayHasKey('modal_id', $modal);
            $this->assertArrayHasKey('host_layout', $modal);
            $this->assertArrayHasKey('label', $modal);
            $this->assertIsString($modal['modal_id']);
            $this->assertIsString($modal['host_layout']);
            $this->assertNotSame('', $modal['modal_id'], 'partial 해석 후 modal_id 가 실제 값이어야 한다');
        }

        // base 호스트(`_user_base`)의 partial 모달이 host_layout 매칭으로 수집됐는지 확인.
        $hostLayouts = array_column($modals, 'host_layout');
        $this->assertContains('_user_base', $hostLayouts, 'base 호스트의 partial 모달이 수집돼야 한다');

        // 하위 디렉토리 라우트(`auth/register`)의 partial 모달도 재귀 순회로 수집됐는지 확인.
        $this->assertContains('auth/register', $hostLayouts, '하위 디렉토리 라우트의 모달이 수집돼야 한다');
    }

    /**
     * 편집기 `[모달]` 그룹은 활성 모듈/플러그인 레이아웃의 모달도 수집해야 한다.
     *
     * 회귀: `collectEditorBaseAndModals()` 가 `templates/{id}/layouts` 만 스캔하고
     * `modules/{id}/resources/layouts` · `plugins/{id}/resources/layouts` 는 누락해,
     * 모듈/플러그인 화면(편집기 트리에 라우트로 노출됨)의 모달이 `[모달]` 그룹에
     * 영구히 미표시였다(예: ecommerce 주문 상세의 비회원 비밀번호 재설정 모달).
     * 계획서 8.4.5("대상 템플릿의 모든 레이아웃의 modals 섹션을 스캔") 위반.
     *
     * host_layout 은 라우트 트리 layout 규약(`{moduleId}.admin/...`)과 일치해야
     * 트리에서 호스트 화면 노드와 매칭된다.
     *
     * @effects editor_routes_collect_base_layouts_and_modals
     *
     * @return void 반환값 없음
     */
    public function test_serve_routes_includes_module_layout_modals(): void
    {
        // 모달 수집은 `getActiveModules()`(modules 테이블 status=active) 기준이므로
        // ecommerce 모듈을 활성 상태로 시드한다. requiredExtensions 는 마이그레이션 경로만
        // 등록하고 active 행을 만들지 않는다.
        Module::query()->updateOrCreate(
            ['identifier' => 'sirsoft-ecommerce'],
            [
                'vendor' => 'sirsoft',
                'name' => 'E-Commerce',
                'version' => '1.0.0',
                'status' => ExtensionStatus::Active->value,
            ]
        );
        app(ModuleRepositoryInterface::class); // 바인딩 보장
        Cache::flush(); // 활성 식별자 캐시 무효화

        // 디스크 스캔을 명시적으로 수행한다.
        //
        // `getActiveModules()` 는 "디스크에서 로드된 모듈"(loadModules) 과 "DB 의 활성
        // 식별자" 의 **교집합**이다. 부팅 시점에는 RefreshDatabase 로 modules 테이블이
        // 비어 있어 디스크 스캔이 일어나지 않으므로, 위에서 행을 심어도 교집합이 공집합인
        // 채로 남는다. 이 호출이 없으면 결과가 부팅 전 캐시 상태에 좌우돼
        // (파일 캐시에 활성 식별자가 남아 있으면 통과, 비면 실패) 순서 의존 테스트가 된다.
        app(ModuleManagerInterface::class)->loadModules();

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-admin_basic/editor/routes.json');

        $response->assertStatus(200);

        $modals = $response->json('data.modals');
        $this->assertIsArray($modals);

        $hostLayouts = array_column($modals, 'host_layout');
        $modalIds = array_column($modals, 'modal_id');

        // ecommerce 주문 상세는 모달 5개를 partial 참조로 선언한다.
        // host_layout 은 모듈 라우트 layout 규약(`{moduleId}.{layout_name}`)을 따른다.
        $this->assertContains(
            'sirsoft-ecommerce.admin_ecommerce_order_detail',
            $hostLayouts,
            '모듈 레이아웃(주문 상세)의 모달이 `[모달]` 그룹에 수집돼야 한다'
        );

        // develop 신규 비회원 비밀번호 재설정 모달이 편집 진입점으로 노출돼야 한다.
        $this->assertContains(
            'modal_reset_guest_password',
            $modalIds,
            '비회원 비밀번호 재설정 모달이 편집기 트리에 노출돼야 한다'
        );

        // 모달 라벨은 modal_id 원문이 아니라 Modal 컴포넌트 props.title 의 친화 제목(대개 $t: 키)
        // 으로 채워져야 한다. G7 모달은 제목을 props.title 에 두므로 최상위 title 만 읽으면
        // 라벨이 비어 트리에 modal_id 원문이 노출되는 회귀를 차단한다.
        $resetGuest = collect($modals)->firstWhere('modal_id', 'modal_reset_guest_password');
        $this->assertNotEmpty(
            $resetGuest['label'] ?? null,
            'props.title 기반 모달 라벨이 채워져야 한다 (modal_id 원문 노출 방지)'
        );
        $this->assertStringStartsWith(
            '$t:',
            $resetGuest['label'],
            '모달 라벨은 props.title 의 다국어 키를 그대로 전달해야 한다'
        );

        // 모든 모달은 친화 라벨을 가져야 한다 — (1) 라벨 미부여(modal_id 원문 노출) 0건,
        // (2) props.title 이 표현식(`{{...}}` 삼항·필터)인 모달은 라벨로 부적합하므로
        //     meta.editor_label 정적 키가 부여돼 표현식 라벨이 트리에 노출되지 않아야 한다.
        $noLabel = collect($modals)->filter(fn ($m) => empty($m['label']))->pluck('modal_id')->all();
        $this->assertSame([], $noLabel, '라벨 미부여 모달이 없어야 한다(트리에 modal_id 원문 노출 방지): '.implode(', ', $noLabel));

        $exprLabel = collect($modals)
            ->filter(fn ($m) => is_string($m['label']) && str_contains($m['label'], '{{'))
            ->pluck('modal_id')->all();
        $this->assertSame([], $exprLabel, '표현식 라벨 모달은 meta.editor_label 정적 키가 부여돼야 한다: '.implode(', ', $exprLabel));
    }

    /**
     * 편집기 routes 응답에 레이아웃별 현재(최신) 저장 버전 맵이 동봉된다.
     *
     * 라우트 트리 버전 배지의 데이터 소스 — 버전 이력이 있는 레이아웃만 최신 버전
     * 번호로 포함되고, 이력이 없는(원본) 레이아웃은 맵에 없어야 한다(배지 미표시).
     *
     * @scenario edit_mode=route, version_domain=layout, layout_history=has_versions, backend_response_shape=with_layout_versions
     *
     * @effects editor_routes_response_includes_layout_versions_map, layout_versions_map_only_contains_layouts_with_history
     *
     * @return void 반환값 없음
     */
    public function test_serve_routes_includes_layout_versions_map(): void
    {
        $template = Template::where('identifier', 'sirsoft-basic')->first()
            ?? Template::factory()->create(['identifier' => 'sirsoft-basic']);
        $layout = TemplateLayout::factory()->create([
            'template_id' => $template->id,
            'name' => 'home',
        ]);
        TemplateLayoutVersion::factory()->create(['layout_id' => $layout->id, 'version' => 1]);
        TemplateLayoutVersion::factory()->create(['layout_id' => $layout->id, 'version' => 2]);
        TemplateLayout::factory()->create([
            'template_id' => $template->id,
            'name' => 'never-saved',
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/routes.json');

        $response->assertStatus(200);
        $versions = $response->json('data.layout_versions');
        $this->assertIsArray($versions);
        $this->assertSame(2, $versions['home'] ?? null, '이력 보유 레이아웃은 최신 버전 번호로 표시');
        $this->assertArrayNotHasKey('never-saved', $versions, '이력 없는 레이아웃은 맵 미포함(배지 미표시)');
    }

    /**
     * 편집기 routes 엔드포인트는 비로그인 시 401 로 진입을 차단한다.
     *
     * 종전엔 편집기가 공개 routes.json 을 호출해 세션 만료 상태에서도
     * 200 을 받아 편집기 접근이 허용됐다. 가드 엔드포인트는 auth:sanctum 으로 차단.
     *
     * @effects editor_endpoints_reject_unauthenticated_or_unpermitted
     *
     * @return void 반환값 없음
     */
    public function test_serve_routes_requires_authentication(): void
    {
        $response = $this->withHeaders([
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/routes.json');

        $response->assertStatus(401);
    }

    /**
     * 편집기 editor-spec 엔드포인트가 설치본 스펙을 읽어 200 과 `{identifier, spec}` 구조를 돌려준다.
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_editor_spec_returns_200_without_fatal_error(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/editor-spec.json');

        $response->assertStatus(200);
        $response->assertJsonStructure(['success', 'message', 'data' => ['identifier', 'spec']]);
    }

    /**
     * 편집기 다국어 엔드포인트가 설치본 lang 파일을 읽어 200 을 돌려준다.
     *
     * @effects editor_endpoints_respond_200_for_installed_template
     *
     * @return void 반환값 없음
     */
    public function test_serve_language_returns_200_without_fatal_error(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/lang/ko.json');

        $response->assertStatus(200);
        $response->assertJsonStructure(['success', 'message', 'data']);
    }

    /**
     * 표시 권한 후보 엔드포인트 — 코어 + 활성 확장 권한을 {key, name} 으로 반환.
     *
     * 속성 모달 표시 권한 TagInput 후보 주입. 종전 G7Config 상시 노출에서
     * 편집 권한 가드된 편집기 전용 엔드포인트로 전환(노출 범위 한정).
     *
     * @effects permission_candidates_returned_as_key_name
     *
     * @return void 반환값 없음
     */
    public function test_serve_permission_candidates_returns_key_name_list(): void
    {
        Permission::firstOrCreate([
            'identifier' => 'core.users.read',
        ], [
            'name' => ['ko' => '사용자 조회', 'en' => 'View Users'],
            'type' => 'admin',
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/permission-candidates.json');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'message',
            'data' => ['identifier', 'permissions' => [['key', 'name']]],
        ]);

        $keys = array_column($response->json('data.permissions'), 'key');
        $this->assertContains('core.users.read', $keys, '표시 권한 후보에 코어 권한 키가 포함되어야 한다');
        // 모든 항목이 {key, name} 형태이며 key 가 비어있지 않다
        foreach ($response->json('data.permissions') as $row) {
            $this->assertArrayHasKey('key', $row);
            $this->assertArrayHasKey('name', $row);
            $this->assertNotSame('', $row['key']);
        }
    }

    /**
     * 표시 권한 후보 엔드포인트는 편집 권한(core.templates.layouts.edit) 가드 하에만 접근 가능.
     * 권한 없는 사용자는 403 — 권한 카탈로그 노출이 편집 권한자에게만 한정됨을 보장.
     *
     * @effects editor_endpoints_reject_unauthenticated_or_unpermitted
     *
     * @return void 반환값 없음
     */
    public function test_serve_permission_candidates_requires_edit_permission(): void
    {
        $noPermUser = User::factory()->create();
        $token = $noPermUser->createToken('noperm')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor/permission-candidates.json');

        $response->assertStatus(403);
    }

    /**
     * 편집기 프리뷰 CSS 엔드포인트 — text/css 200 + 다크 셀렉터 격리 치환.
     *
     * sirsoft-basic 의 darkMode.previewIsolation 선언(.dark → .g7le-preview-dark)에 따라,
     * 빌드 CSS 의 다크 조상 셀렉터(`.dark .foo`)가 프리뷰 마커로 치환돼야 한다. 동시에
     * 유틸리티 클래스(`.dark\:bg-x` — 이스케이프 콜론)는 보존돼야 한다(사용자 토큰 무손실).
     * 편집기는 설치본 CSS 만 서빙하므로 비교 기준도 설치본(`templates/sirsoft-basic`) 빌드다.
     *
     * @scenario read_site=template_editor_css, file_state=installed_present
     *
     * @effects installed_file_served
     *
     * @return void 반환값 없음
     */
    public function test_serve_editor_css_isolates_dark_ancestor_selector(): void
    {
        $cssPath = base_path('templates/sirsoft-basic/dist/css/components.css');
        if (! file_exists($cssPath)) {
            $this->markTestSkipped('sirsoft-basic dist CSS 미빌드 — 빌드 후 검증');
        }

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'text/css',
        ])->get('/api/admin/templates/sirsoft-basic/editor/component-styles.css');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/css', (string) $response->headers->get('Content-Type'));

        $css = $response->getContent();
        // 다크 조상 셀렉터가 프리뷰 마커로 치환됨 — 원본 빌드에 `.dark ` 가 있었다면.
        $original = (string) file_get_contents($cssPath);
        if (preg_match('/\.dark(?=[\s,){>~+])/', $original)) {
            $this->assertStringContainsString('.g7le-preview-dark', $css, '다크 조상 셀렉터가 프리뷰 마커로 치환되어야 한다');
            // 원본 `.dark ` 조상 셀렉터(공백/조합자 경계)는 더 이상 남지 않아야 한다.
            $this->assertSame(0, preg_match('/\.dark(?=[\s,){>~+])/', $css), '치환 후 원본 다크 조상 셀렉터가 남으면 안 된다');
        }
        // 유틸리티 클래스(.dark\:...)는 보존 — 이스케이프 콜론은 치환 대상 아님.
        if (str_contains($original, '.dark\\:')) {
            $this->assertStringContainsString('.dark\\:', $css, '다크 유틸리티 클래스(.dark\\:)는 보존되어야 한다');
        }

        // @layer 평탄화 — 편집기 CSS 는 어드민 호스트 CSS 와의 cross-build 레이어 우선순위
        // 충돌을 피하려 템플릿 층 이름을 프리뷰 층(`g7-preview`) 하나로 모은다.
        // 원본에 @layer {} 블록이 있었다면 서빙된 CSS 의 층 블록은 모두 프리뷰 층이어야 한다.
        if (preg_match('/@layer\s+[^;{]*\{/', $original)) {
            $this->assertSame(0, preg_match('/@layer\s+(?!g7-preview\{)[^;{]*\{/', $css), '서빙 CSS 에 템플릿 층 이름이 남으면 cross-build 우선순위 충돌');
            $this->assertStringContainsString('@layer g7-preview{', $css, '층 안 규칙은 프리뷰 층에 담긴다');
        }
    }

    /**
     * 편집기 CSS 엔드포인트는 편집 권한 가드 하에만 접근 가능 (403 경계).
     *
     * @effects editor_endpoints_reject_unauthenticated_or_unpermitted
     *
     * @return void 반환값 없음
     */
    public function test_serve_editor_css_requires_edit_permission(): void
    {
        $noPermUser = User::factory()->create();
        $token = $noPermUser->createToken('noperm')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'Accept' => 'text/css',
        ])->get('/api/admin/templates/sirsoft-basic/editor/component-styles.css');

        $response->assertStatus(403);
    }

    /**
     * editor-assets 매니페스트의 css URL 은 편집기 전용 CSS 엔드포인트를 가리켜야 한다
     * 일반 자산 서빙(public)이 아님.
     *
     * @effects editor_assets_css_points_to_editor_endpoint
     *
     * @return void 반환값 없음
     */
    public function test_editor_assets_css_points_to_editor_endpoint(): void
    {
        // 자산 URL 의 확장자 표기는 사이트 설정(general.asset_url_mode)이 정한다.
        // 이 테스트가 단언하는 것은 "편집기 전용 엔드포인트인가" 이므로, 설정을 명시해
        // 개발 사이트가 어느 모드를 쓰든 결과가 달라지지 않게 고정한다.
        config(['g7_settings.core.general.asset_url_mode' => 'extension']);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/admin/templates/sirsoft-basic/editor-assets');

        $response->assertStatus(200);
        $css = $response->json('data.css');
        if (! empty($css)) {
            $this->assertStringContainsString('/editor/component-styles.css', $css[0], 'CSS URL 은 편집기 전용 엔드포인트여야 한다');
        }
    }

    /**
     * private 메서드를 reflection 으로 호출하는 헬퍼 (순수 CSS 변환 로직 단위 검증용).
     *
     * @param  string  $method  메서드명
     * @param  array<int, mixed>  $args  인자
     * @return mixed 반환값
     */
    private function invokePrivate(string $method, array $args): mixed
    {
        $ctrl = app(AdminTemplateAssetController::class);
        $ref = new \ReflectionMethod($ctrl, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($ctrl, $args);
    }

    /**
     * 프리뷰 CSS 의 층 블록은 프리뷰 층(`g7-preview`)으로 모이고, 층 밖 규칙·`@property` 는 층 밖에 남으며 순서 선언은
     * 지워진다. 관리자 화면 머리는 템플릿 CSS 뒤에 `@layer g7-preview, g7-extension;` 을 선언해, 프리뷰 템플릿
     * 초기화(`*{border:0 solid}`)가 확장 의미 칸을 이기지 않게 한다(issue816 실측: 프리뷰 메모 카드 테두리 1px→0,
     * 제목 24px→13px). 트러블슈팅 `[case:backend-67]` 의 회귀 그물이다.
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_flatten_css_layers_merges_into_preview_layer(): void
    {
        $css = '@layer theme, base, utilities;@property --tw-x{syntax:"*";inherits:false}@layer base{*{border:0 solid}}@layer utilities{.p-4{padding:1rem}@layer inner{.q{top:0}}}.own{color:red}';
        $out = $this->invokePrivate('flattenCssLayers', [$css]);

        $this->assertSame('@property --tw-x{syntax:"*";inherits:false}@layer g7-preview{*{border:0 solid}}@layer g7-preview{.p-4{padding:1rem}.q{top:0}}.own{color:red}', $out);

        // 순서 선언은 인라인 `<style>` 이 아니라 코어 정적 파일(g7-layers-admin.css) 링크다 — 엄격한 스타일 정책에서
        // `<style>` 이 막히면 선언이 사라져 프리뷰 템플릿 초기화가 다시 확장 의미 칸을 이긴다(공개 #163)
        $blade = (string) file_get_contents(resource_path('views/admin.blade.php'));
        $links = strpos($blade, '@foreach($templateStylesheets');
        $order = strpos($blade, "@include('partials.core-styles', ['sheet' => 'layers-admin'])");
        $this->assertNotFalse($order, '관리자 화면 머리가 프리뷰 층을 확장 의미 칸 앞에 선언한다');
        $this->assertGreaterThan($links, $order, '층 순서 선언은 관리자 템플릿 CSS 링크 뒤에 온다');
        $this->assertStringNotContainsString('<style>@layer', $blade, '층 순서 선언을 인라인 <style> 로 두지 않는다');
        $this->assertStringContainsString(
            '@layer g7-preview, g7-extension;',
            (string) file_get_contents(public_path('assets/core/css/g7-layers-admin.css')),
            '정적 파일이 프리뷰 층을 확장 의미 칸 앞에 선언한다',
        );
    }

    /**
     * flattenCssLayers — 템플릿의 `@layer NAME { ... }` 층 이름을 프리뷰 층 하나로 모은다. cross-build 레이어
     * 우선순위 충돌 방지의 핵심 로직(결함). 중첩 레이어·짝 불일치 폴백·순서 선언 제거를 함께 가드.
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_flatten_css_layers_unwraps_blocks_preserves_rules(): void
    {
        $css = '@layer base{a{color:red}}@layer utilities{.x{top:0}.y{left:0}}';
        $out = $this->invokePrivate('flattenCssLayers', [$css]);

        $this->assertSame(0, preg_match('/@layer\s+(?!g7-preview\{)[^;{]*\{/', $out), '템플릿 층 이름은 모두 프리뷰 층으로 바뀐다');
        $this->assertStringContainsString('a{color:red}', $out, '내부 규칙은 보존');
        $this->assertStringContainsString('.x{top:0}', $out);
        $this->assertStringContainsString('.y{left:0}', $out);
    }

    /**
     * 중첩된 `@layer` 블록은 안쪽을 벗겨 프리뷰 층 안에 그대로 둔다.
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_flatten_css_layers_handles_nested_layers(): void
    {
        $css = '@layer outer{.a{top:0}@layer inner{.b{left:0}}.c{right:0}}';
        $out = $this->invokePrivate('flattenCssLayers', [$css]);

        $this->assertSame('@layer g7-preview{.a{top:0}.b{left:0}.c{right:0}}', $out, '중첩 층은 벗기고 바깥만 프리뷰 층');
    }

    /**
     * 블록 없는 `@layer a, b;` 순서 선언은 지운다 — 관리자 화면에서 그 이름이 확장 의미 칸 뒤에 새 층으로 생기지 않게.
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_flatten_css_layers_preserves_bare_layer_declaration(): void
    {
        $css = '@layer base, utilities;@layer base{.a{top:0}}';
        $out = $this->invokePrivate('flattenCssLayers', [$css]);

        $this->assertSame('@layer g7-preview{.a{top:0}}', $out, '순서 선언은 지우고 층 블록만 프리뷰 층으로');
    }

    /**
     * 중괄호 짝이 맞지 않는 CSS 는 평탄화를 포기하고 원문을 그대로 돌려준다(안전 폴백).
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_flatten_css_layers_unbalanced_brace_falls_back_safely(): void
    {
        // 짝 불일치(`}` 부족) — 평탄화 포기하고 원문 보존(프리뷰가 깨지지 않도록 안전 폴백).
        $css = '@layer base{.a{top:0}'; // 닫는 중괄호 1개 부족
        $out = $this->invokePrivate('flattenCssLayers', [$css]);

        $this->assertStringContainsString('.a{top:0}', $out, '폴백 시 내용 보존');
    }

    /**
     * `@layer` 가 없는 CSS 는 평탄화가 아무것도 바꾸지 않는다.
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_flatten_css_layers_noop_when_no_layers(): void
    {
        // @layer 비사용 CSS(예 Bootstrap)는 변형 없이 그대로(no-op).
        $css = '.btn{color:blue}[data-bs-theme=dark] .btn{color:white}';
        $out = $this->invokePrivate('flattenCssLayers', [$css]);

        $this->assertSame($css, $out, '@layer 가 없으면 변형하지 않는다');
    }

    /**
     * rewriteDarkSelectors — 다크 조상 셀렉터(`.dark` 후손 결합자/그룹 경계 앞)만 치환하고,
     * 유틸리티 클래스(`.dark\:bg-x` — 이스케이프 콜론)는 보존(라이브러리 중립 치환).
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_rewrite_dark_selectors_only_ancestor_not_utility(): void
    {
        $css = '.dark .foo{color:red}.dark\\:bg-x{background:blue}:where(.dark .dark\\:bg-y){top:0}';
        $out = $this->invokePrivate('rewriteDarkSelectors', [$css, '.dark', '.g7le-preview-dark']);

        // 조상 셀렉터(.dark 공백/그룹경계 앞)는 치환
        $this->assertStringContainsString('.g7le-preview-dark .foo{', $out);
        $this->assertStringContainsString(':where(.g7le-preview-dark .dark\\:bg-y)', $out);
        // 유틸리티 클래스(.dark\:)는 보존
        $this->assertStringContainsString('.dark\\:bg-x{background:blue}', $out);
        // 치환 후 조상 .dark 잔존 없음
        $this->assertSame(0, preg_match('/\.dark(?=[\s,){>~+])/', $out));
    }

    /**
     * darkMode.previewIsolation.flattenLayers 미선언 시 평탄화 옵트아웃 — 라이브러리 중립.
     *
     * resolveDarkPreviewIsolation 가 `flattenLayers` 를 반환하고, false 면 serveEditorCss 가
     * flattenCssLayers 를 호출하지 않아 @layer 가 보존됨을 검증. 디스크 fixture 대신 isolation
     * 분기 로직을 직접 호출해 가드(라이브러리 중립 핵심 분기).
     *
     * @effects editor_css_rewrites_dark_ancestor_and_flattens_layers
     *
     * @return void 반환값 없음
     */
    public function test_resolve_dark_preview_isolation_includes_flatten_flag(): void
    {
        // sirsoft-basic 은 editor-spec 에 flattenLayers:true 선언 — 반환값에 flag=true.
        $iso = $this->invokePrivate('resolveDarkPreviewIsolation', ['sirsoft-basic']);

        $this->assertIsArray($iso);
        $this->assertArrayHasKey('flattenLayers', $iso, '반환값에 flattenLayers 키 포함');
        $this->assertTrue($iso['flattenLayers'], 'sirsoft-basic 은 flattenLayers:true 옵트인');
        $this->assertSame('.dark', $iso['rewrite']);
        $this->assertSame('.g7le-preview-dark', $iso['replace']);
    }

    /**
     * **짝 `.json` 이 없는 소스만 있어도 편집기 트리에 나타난다** (S19 ⑦ · R16).
     *
     * 이 단언이 왜 필요한가 — 종전 트리 스캔은 `getExtension() !== 'json'` 으로 걸러
     * 마크업 전용 레이아웃을 **구조적으로 보지 못했다**. 그런데 현 코퍼스는 소스 전건이
     * 짝을 가지므로 **코퍼스만으로는 그 결손이 드러나지 않는다** — 짝이 대표해 화면이 멀쩡해
     * 보이고, 규약이 지켜져서가 아니라 가려져 있었을 뿐이다.
     *
     * 그래서 짝 없는 소스를 **일부러 만들어** 관측한다. 이것이 없으면 이 회차의 수정이
     * 실제로 무엇을 고쳤는지 아무 테스트도 증명하지 못한다.
     *
     * @effects editor_routes_collect_base_layouts_and_modals
     *
     * @return void 반환값 없음
     */
    public function test_serve_routes_includes_markup_only_layout_without_json_twin(): void
    {
        $layoutDir = base_path('templates/sirsoft-basic/layouts');
        $this->assertDirectoryExists($layoutDir, '활성 템플릿 레이아웃 디렉토리가 있어야 한다');

        $markupOnly = $layoutDir.DIRECTORY_SEPARATOR.'_s19_markup_only_probe.g7.html';
        $this->assertFileDoesNotExist(
            str_replace('.g7.html', '.json', $markupOnly),
            '탐침 소스의 짝이 미리 있으면 이 테스트가 증명하려는 상태가 아니다'
        );

        // `version` 은 필수이고 `is_base` 는 타입 리터럴(`:attr`)이라야 불리언으로 컴파일된다
        // — 무접두 `is_base="true"` 는 문자열이라 `=== true` 판정에 걸리지 않는다.
        file_put_contents($markupOnly, <<<'MARKUP'
        <layout name="_s19_markup_only_probe" version="1.0.0">
          <meta :is_base="true" editor_label="S19 마크업 전용 탐침"/>
          <div class="p-4">
            <span>probe</span>
          </div>
        </layout>
        MARKUP);

        try {
            $response = $this->withHeaders([
                'Authorization' => "Bearer {$this->adminToken}",
                'Accept' => 'application/json',
            ])->getJson('/api/admin/templates/sirsoft-basic/editor/routes.json');

            $response->assertStatus(200);

            $baseNames = array_column($response->json('data.base_layouts') ?? [], 'layout_name');
            $this->assertContains(
                '_s19_markup_only_probe',
                $baseNames,
                '짝 `.json` 없이 소스만 있는 레이아웃이 편집기 트리에 나타나야 한다 '
                .'(트리 스캔이 소스 SSoT 를 모집단으로 삼는가)'
            );
        } finally {
            @unlink($markupOnly);
        }
    }
}
