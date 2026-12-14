<?php

namespace Tests\Feature\Api\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Seo\Editor\SeoBotPreviewService;
use App\Seo\TemplateRouteResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Tests\TestCase;

/**
 * 편집기 봇 미리보기가 편집 중인 라우트의 레이아웃 이름으로 모듈·플러그인 식별자를 채우는지 테스트
 *
 * 편집기는 모듈 화면을 미리 볼 때도 `module_id` 를 보내지 않아, 모듈 설정 기반 제목 틀·토글이
 * 빠진 채 운영 봇 응답과 다른 결과를 보여 줬다. 편집기는 이제 라우트의 레이아웃 전체 이름
 * (`layout_name`)을 보내고, 서버가 운영 봇 렌더와 같은 해석기로 식별자를 채운다 (공개#154).
 */
class SeoBotPreviewControllerTest extends TestCase
{
    use DatabaseTransactions;

    private string $adminToken;

    private User $admin;

    /**
     * 레이아웃 편집 권한을 가진 관리자 토큰을 준비합니다.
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

        $admin = User::factory()->create();
        $admin->roles()->syncWithoutDetaching([$role->id]);
        $this->admin = $admin;
        $this->adminToken = $admin->createToken('admin')->plainTextToken;
    }

    /**
     * 미리보기 서비스를 목으로 바꾸고, render 가 받은 모듈·플러그인 식별자를 기록하게 합니다.
     *
     * @param  array<string, mixed>  $captured  호출 인자를 담을 배열(참조)
     * @return void 반환값 없음
     */
    private function captureServiceCall(array &$captured): void
    {
        $service = Mockery::mock(SeoBotPreviewService::class);
        $service->shouldReceive('render')
            ->once()
            ->andReturnUsing(function (...$args) use (&$captured) {
                $captured = [
                    'moduleId' => $args[5] ?? null,
                    'pluginId' => $args[6] ?? null,
                    'routeTitle' => $args[8] ?? null,
                    'storedLayoutName' => $args[9] ?? null,
                ];

                return '<html><title>메모 목록</title></html>';
            });
        // 계산하지 못한 식 진단 — 이 시험들은 식이 모두 계산되는 화면이다(7.2.3 응답 warnings)
        $service->shouldReceive('lastDiagnostics')->andReturn([]);
        $this->app->instance(SeoBotPreviewService::class, $service);
    }

    /**
     * 미리보기 요청을 보냅니다.
     *
     * @param  array<string, mixed>  $extra  요청 본문에 더할 키
     * @return \Illuminate\Testing\TestResponse 응답
     */
    private function postPreview(array $extra)
    {
        return $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ])->postJson('/api/admin/templates/sirsoft-basic/editor/seo-bot-preview', array_merge([
            'layout' => ['meta' => ['seo' => ['enabled' => true]], 'components' => []],
            'url' => '/memos',
            'locale' => 'ko',
        ], $extra));
    }

    /**
     * layout_name 만 보내면 그 이름의 확장 접두사로 모듈 식별자를 채워 서비스를 부릅니다.
     *
     * @scenario surface=preview_from_layout_name
     *
     * @effects bot_preview_fills_extension_from_layout_name
     *
     * @return void 반환값 없음
     */
    public function test_layout_name_fills_module_identifier(): void
    {
        $captured = [];
        $this->captureServiceCall($captured);

        $this->postPreview(['layout_name' => 'gnuboard7-hello_module.user_memo_list'])
            ->assertStatus(200)
            ->assertJsonPath('data.enabled', true);

        $this->assertSame('gnuboard7-hello_module', $captured['moduleId']);
        $this->assertNull($captured['pluginId']);
    }

    /**
     * 명시한 module_id 가 있으면 layout_name 보다 명시값이 우선합니다.
     *
     * @scenario surface=preview_explicit_wins
     *
     * @effects bot_preview_fills_extension_from_layout_name
     *
     * @return void 반환값 없음
     */
    public function test_explicit_module_id_wins_over_layout_name(): void
    {
        $captured = [];
        $this->captureServiceCall($captured);

        $this->postPreview([
            'layout_name' => 'gnuboard7-hello_module.user_memo_list',
            'module_id' => 'sirsoft-board',
        ])->assertStatus(200);

        $this->assertSame('sirsoft-board', $captured['moduleId']);
    }

    /**
     * 점 없는 템플릿 레이아웃 이름이면 식별자를 채우지 않습니다.
     *
     * @scenario surface=preview_template_layout
     *
     * @effects bot_preview_fills_extension_from_layout_name
     *
     * @return void 반환값 없음
     */
    public function test_template_layout_name_leaves_identifiers_empty(): void
    {
        $captured = [];
        $this->captureServiceCall($captured);

        $this->postPreview(['layout_name' => 'home'])->assertStatus(200);

        $this->assertNull($captured['moduleId']);
        $this->assertNull($captured['pluginId']);
    }

    /**
     * layout_name 으로 찾은 라우트의 meta.title 을 미리보기 렌더에 넘깁니다 — 운영 봇 렌더가 다른 제목 단계가
     * 모두 빌 때 라우트 제목을 쓰는 것과 같게 한다. 사이트 첫 화면(`/`)은 운영과 같이 넘기지 않습니다 (공개#154).
     *
     * @scenario surface=preview_route_title
     *
     * @effects bot_preview_uses_route_meta_title_like_production
     *
     * @return void 반환값 없음
     */
    public function test_layout_name_passes_route_meta_title_to_preview(): void
    {
        $this->mockRouteResolver();

        $captured = [];
        $this->captureServiceCall($captured);
        $this->postPreview(['layout_name' => 'gnuboard7-hello_module.user_memo_list'])->assertStatus(200);
        $this->assertSame('$t:gnuboard7-hello_module.user.memos.index.title', $captured['routeTitle']);
        $this->assertSame('gnuboard7-hello_module.user_memo_list', $captured['storedLayoutName']);
    }

    /**
     * 사이트 첫 화면(`/`) 라우트는 운영과 같이 라우트 제목(「홈」)을 미리보기에 넘기지 않습니다.
     *
     * @scenario surface=preview_route_title
     *
     * @effects bot_preview_uses_route_meta_title_like_production
     *
     * @return void 반환값 없음
     */
    public function test_home_route_title_is_not_passed_to_preview(): void
    {
        $this->mockRouteResolver();

        $captured = [];
        $this->captureServiceCall($captured);
        $this->postPreview(['layout_name' => 'home'])->assertStatus(200);

        $this->assertNull($captured['routeTitle'], '사이트 첫 화면은 라우트 제목을 쓰지 않는다');
    }

    /**
     * 라우트 해석기를 목으로 바꿉니다 — 메모 목록(`/memos`)과 홈(`/`) 두 라우트만 안다.
     *
     * @return void 반환값 없음
     */
    private function mockRouteResolver(): void
    {
        $this->mock(TemplateRouteResolver::class, function ($mock) {
            $mock->shouldReceive('describeRouteLayout')
                ->andReturnUsing(fn (string $name) => str_contains($name, '.')
                    ? ['layoutName' => explode('.', $name, 2)[1], 'storedLayoutName' => $name, 'moduleIdentifier' => explode('.', $name, 2)[0], 'pluginIdentifier' => null]
                    : ['layoutName' => $name, 'storedLayoutName' => $name, 'moduleIdentifier' => null, 'pluginIdentifier' => null]);
            $mock->shouldReceive('findRouteByLayout')
                ->with('gnuboard7-hello_module.user_memo_list')
                ->andReturn(['path' => '/memos', 'meta' => ['title' => '$t:gnuboard7-hello_module.user.memos.index.title']]);
            $mock->shouldReceive('findRouteByLayout')
                ->with('home')
                ->andReturn(['path' => '/', 'meta' => ['title' => '홈']]);
        });
    }

    /**
     * 실제 렌더 서비스로 미리보기를 요청합니다 (공개 #168 — 계산하지 못한 식 경고).
     *
     * @param  array<string, mixed>  $seo  meta.seo 선언
     * @param  string  $locale  요청 언어
     * @return \Illuminate\Testing\TestResponse 응답
     */
    private function postRealPreview(array $seo, string $locale = 'ko')
    {
        return $this->withHeaders([
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
            'Accept-Language' => $locale,
        ])->postJson('/api/admin/templates/sirsoft-basic/editor/seo-bot-preview', [
            'layout' => ['layout_name' => 'board/boards', 'meta' => ['seo' => array_merge(['enabled' => true, 'title' => '미리보기 제목'], $seo)], 'components' => []],
            'url' => '/boards',
            'locale' => $locale,
            'seed_context' => ['boards' => ['data' => [['name' => 'Free'], ['name' => 'QnA']]]],
        ]);
    }

    /**
     * 계산하지 못한 식이 있어도 미리보기는 200 으로 나가고, 경고 줄이 항목 이름표·식·번역된 문장을 싣습니다.
     *
     * 종전에는 같은 식이 HTTP 500(「Server Error」 한 줄)이었다.
     *
     * @scenario surface=preview_expression_warnings
     *
     * @effects bot_preview_reports_failed_expressions
     *
     * @return void 반환값 없음
     */
    public function test_failing_expression_returns_preview_with_warning(): void
    {
        $response = $this->postRealPreview(['structured_data' => ['@type' => 'WebSite', 'name' => "{{'a'.repeat(-1)}}"]]);

        $response->assertStatus(200)
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.warnings.0.source', 'structured_data.name')
            ->assertJsonPath('data.warnings.0.expression', "{{'a'.repeat(-1)}}");
        $this->assertStringContainsString('미리보기 제목', (string) $response->json('data.html'));
        $this->assertSame(
            __('seo.preview.expression_failed', ['source' => 'structured_data.name', 'expression' => "{{'a'.repeat(-1)}}"], 'ko'),
            $response->json('data.warnings.0.message'),
        );
        $this->assertCount(1, $response->json('data.warnings'));
    }

    /**
     * 경고 문장은 요청 언어(en)로 나갑니다.
     *
     * @scenario surface=preview_expression_warnings
     *
     * @effects bot_preview_reports_failed_expressions
     *
     * @return void 반환값 없음
     */
    public function test_warning_message_follows_request_locale(): void
    {
        // 관리자 응답 언어는 계정 언어가 먼저다(SetLocale) — 영어 사용자로 요청한다
        $this->admin->update(['language' => 'en']);

        $response = $this->postRealPreview(['vars' => ['probe' => "{{'a'.repeat(-1)}}"]], 'en');

        $response->assertStatus(200)->assertJsonPath('data.warnings.0.source', 'vars.probe');
        $this->assertSame(
            __('seo.preview.expression_failed', ['source' => 'vars.probe', 'expression' => "{{'a'.repeat(-1)}}"], 'en'),
            $response->json('data.warnings.0.message'),
        );
    }

    /**
     * 계산하지 못한 식이 없으면 warnings 는 빈 배열이고, 종전 500 이던 `String(배열)` 은 쉼표로 이은 값이 됩니다.
     *
     * @scenario surface=preview_expression_warnings
     *
     * @effects bot_preview_reports_failed_expressions
     *
     * @return void 반환값 없음
     */
    public function test_string_of_array_previews_without_warnings(): void
    {
        $response = $this->postRealPreview(['structured_data' => ['@type' => 'WebSite', 'name' => '{{String(boards.data.map(b => b.name))}}']]);

        $response->assertStatus(200)->assertJsonPath('data.warnings', []);
        $this->assertStringContainsString('"name": "Free,QnA"', (string) $response->json('data.html'));
    }
}
