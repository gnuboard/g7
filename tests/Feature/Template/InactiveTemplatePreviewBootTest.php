<?php

namespace Tests\Feature\Template;

use App\Contracts\Extension\TemplateManagerInterface;
use App\Enums\ExtensionStatus;
use App\Models\Template;
use App\Models\TemplateLayoutPreview;
use App\Services\TemplatePreviewGrantService as TemplatePreviewGrant;
use App\Support\CoreNecessaryStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 비활성 템플릿 레이아웃 미리보기는 미리보는 템플릿 기준으로 부팅한다
 *
 * 레이아웃 편집기에서 비활성 사용자 템플릿 레이아웃을 「미리보기」 하면 새 창이 **활성 템플릿**(번들·언어 파일)으로 부팅해
 * `user.header.home_link` 같은 번역 키를 그대로 보였다. 미리보기 셸(`/preview/{token}`·`/admin/preview/{token}`)은 토큰이
 * 가리키는 템플릿으로 셸을 짜고, 그 창이 부르는 템플릿 자원(라우트·설정·부품 정의·언어·번들)은 **그 템플릿을 가리키는 유효한
 * 미리보기 토큰 쿠키가 있을 때만** 비활성이어도 내준다. 토큰 없는 공개 요청의 비활성 차단은 그대로이고, 미리보기로 내준 응답은
 * 캐시에 남기지 않는다(뒤이은 토큰 없는 요청이 캐시로 받지 못하게).
 */
class InactiveTemplatePreviewBootTest extends TestCase
{
    use RefreshDatabase;

    private const ACTIVE = 'test-q16_active';

    private const INACTIVE = 'test-q16_inactive';

    /**
     * 엔진 빌드가 있을 때만 셸을 그릴 수 있다 — 고정 템플릿 둘(활성·비활성)을 설치합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (! file_exists(public_path('build/core/template-engine.min.js'))) {
            $this->markTestSkipped('Core template engine not built.');
        }

        $this->deleteFixtures();
        $this->makeFixture(self::ACTIVE);
        $this->makeFixture(self::INACTIVE);

        $manager = app(TemplateManagerInterface::class);
        $manager->loadTemplates();
        $manager->installTemplate(self::ACTIVE);
        $manager->activateTemplate(self::ACTIVE, true);
        $manager->installTemplate(self::INACTIVE);
    }

    /**
     * 고정 템플릿 디렉터리를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->deleteFixtures();
        parent::tearDown();
    }

    /**
     * 고정 템플릿 디렉터리를 지웁니다.
     *
     * @return void 반환값 없음
     */
    private function deleteFixtures(): void
    {
        foreach ([self::ACTIVE, self::INACTIVE] as $id) {
            if (File::exists(base_path("templates/{$id}"))) {
                File::deleteDirectory(base_path("templates/{$id}"));
            }
        }
    }

    /**
     * 최소 사용자 템플릿 한 벌을 디스크에 만듭니다.
     *
     * @param  string  $id  템플릿 식별자
     * @return void 반환값 없음
     */
    private function makeFixture(string $id): void
    {
        $root = base_path("templates/{$id}");
        File::makeDirectory($root.'/dist/js', 0755, true);
        File::makeDirectory($root.'/layouts/errors', 0755, true);
        File::makeDirectory($root.'/lang', 0755, true);
        File::put($root.'/template.json', json_encode([
            'identifier' => $id, 'vendor' => 'test', 'name' => ['ko' => $id, 'en' => $id], 'version' => '1.0.0', 'license' => 'MIT',
            'description' => ['ko' => 'q16', 'en' => 'q16'], 'type' => 'user', 'locales' => ['ko', 'en'],
            'dependencies' => ['modules' => [], 'plugins' => []], 'assets' => ['css' => [], 'js' => ['dist/js/components.iife.js']],
            'components' => ['basic' => [], 'composite' => [], 'layout' => []],
            'error_config' => ['layouts' => ['404' => 'errors/404', '403' => 'errors/403', '500' => 'errors/500']],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        File::put($root.'/components.json', json_encode(['components' => []]));
        File::put($root.'/routes.json', json_encode(['routes' => [['path' => '/', 'layout' => 'home', 'auth_required' => false]]]));
        File::put($root.'/layouts/home.json', json_encode(['version' => '1.0.0', 'layout_name' => 'home', 'meta' => ['title' => 'Home'], 'components' => []]));
        foreach (['404', '403', '500'] as $code) {
            File::put($root.'/layouts/errors/'.$code.'.json', json_encode(['version' => '1.0.0', 'layout_name' => 'error_template', 'meta' => ['title' => 'Error']]));
        }
        File::put($root.'/lang/ko.json', json_encode(['home' => ['welcome_title' => $id.' 환영']], JSON_UNESCAPED_UNICODE));
        File::put($root.'/lang/en.json', json_encode(['home' => ['welcome_title' => $id.' welcome']]));
        File::put($root.'/dist/js/components.iife.js', '// '.$id.' bundle');
    }

    /**
     * 비활성 템플릿 레이아웃의 미리보기 토큰을 만듭니다.
     *
     * @param  int  $minutes  남은 유효 시간(음수면 만료)
     * @return string 토큰
     */
    private function previewToken(int $minutes = 30): string
    {
        $template = Template::where('identifier', self::INACTIVE)->firstOrFail();

        return TemplateLayoutPreview::create([
            'token' => (string) Str::uuid(),
            'template_id' => $template->id,
            'layout_name' => 'home',
            'content' => ['version' => '1.0.0', 'layout_name' => 'home', 'components' => []],
            'admin_id' => 1,
            'expires_at' => now()->addMinutes($minutes),
        ])->token;
    }

    /**
     * 미리보기 셸은 토큰의 (비활성) 템플릿으로 부팅하고, 그 창의 자원 요청에 쓸 쿠키를 `/api/templates` 경로로 굽는다.
     *
     * @scenario case=shell_boot
     *
     * @effects inactive_template_preview_boots_with_previewed_template
     *
     * @return void 반환값 없음
     */
    public function test_preview_shell_boots_with_previewed_template_and_sets_scoped_cookie(): void
    {
        $token = $this->previewToken();

        $response = $this->get("/preview/{$token}");
        $html = $response->getContent();

        $this->assertStringContainsString('data-template-id="'.self::INACTIVE.'"', $html);
        $this->assertStringContainsString('templates/assets/'.self::INACTIVE.'/js/components.iife.js', $html);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === TemplatePreviewGrant::COOKIE);
        $this->assertNotNull($cookie, '미리보기 쿠키가 없다');
        $this->assertSame($token, $cookie->getValue());
        $this->assertSame('/api/templates', $cookie->getPath());
        $this->assertTrue($cookie->isHttpOnly());

        // 일반 화면은 그대로 활성 템플릿이다
        $this->assertStringContainsString('data-template-id="'.self::ACTIVE.'"', $this->get('/')->getContent());
    }

    /**
     * 토큰 쿠키가 있으면 비활성 템플릿의 라우트·설정·부품 정의·언어·번들을 내주고 캐시 금지로 응답한다.
     *
     * @scenario case=resource_grant
     *
     * @effects inactive_template_preview_boots_with_previewed_template
     *
     * @return void 반환값 없음
     */
    public function test_preview_cookie_unlocks_inactive_template_resources_without_caching(): void
    {
        $token = $this->previewToken();
        $base = '/api/templates/'.self::INACTIVE;

        foreach (["{$base}/routes.json", "{$base}/config.json", "{$base}/components.json", "{$base}/lang/ko.json", '/api/templates/assets/'.self::INACTIVE.'/js/components.iife.js'] as $url) {
            $this->forgetCookies();
            $this->get($url)->assertNotFound();

            $response = $this->withUnencryptedCookie(TemplatePreviewGrant::COOKIE, $token)->get($url);
            $response->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $url);

            // 캐시 오염 금지 — 쿠키 없이 다시 부르면 여전히 404
            $this->forgetCookies();
            $this->get($url)->assertNotFound();
        }

        $this->forgetCookies();
        $lang = $this->withUnencryptedCookie(TemplatePreviewGrant::COOKIE, $token)->get("{$base}/lang/ko.json")->json();
        $this->assertSame(self::INACTIVE.' 환영', $lang['home']['welcome_title'] ?? null, '미리보는 템플릿의 언어 파일이다');
    }

    /**
     * 다음 요청에 실을 시험 쿠키를 비웁니다.
     *
     * @return void 반환값 없음
     */
    private function forgetCookies(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    }

    /**
     * 만료된 토큰이나 다른 템플릿을 가리키는 토큰으로는 비활성 템플릿 자원을 받지 못한다.
     *
     * @scenario case=token_rejected
     *
     * @effects inactive_template_preview_boots_with_previewed_template
     *
     * @return void 반환값 없음
     */
    public function test_expired_or_foreign_token_does_not_unlock(): void
    {
        $expired = $this->previewToken(-5);
        $this->withUnencryptedCookie(TemplatePreviewGrant::COOKIE, $expired)->get('/api/templates/'.self::INACTIVE.'/components.json')->assertNotFound();

        $this->withUnencryptedCookie(TemplatePreviewGrant::COOKIE, (string) Str::uuid())->get('/api/templates/'.self::INACTIVE.'/components.json')->assertNotFound();
    }

    /**
     * 관리자 템플릿 미리보기는 관리자 셸 경로에서만 그 템플릿으로 부팅하고, 종류가 다른 셸 경로에서는 무시한다.
     *
     * @scenario case=admin_shell
     *
     * @effects inactive_template_preview_boots_with_previewed_template
     *
     * @return void 반환값 없음
     */
    public function test_admin_preview_shell_resolves_only_on_admin_path(): void
    {
        $admin = Template::factory()->create(['identifier' => 'test-q16_admin', 'type' => 'admin', 'status' => ExtensionStatus::Inactive->value]);
        $token = TemplateLayoutPreview::create([
            'token' => (string) Str::uuid(), 'template_id' => $admin->id, 'layout_name' => 'home',
            'content' => ['version' => '1.0.0', 'layout_name' => 'home', 'components' => []], 'admin_id' => 1, 'expires_at' => now()->addMinutes(30),
        ])->token;
        $grant = app(TemplatePreviewGrant::class);

        $this->assertSame('test-q16_admin', $grant->shellTemplateFor(Request::create("/admin/preview/{$token}"), 'admin'));
        $this->assertNull($grant->shellTemplateFor(Request::create("/preview/{$token}"), 'user'), '사용자 셸은 관리자 템플릿 토큰을 무시한다');
        $this->assertNull($grant->shellTemplateFor(Request::create('/admin/users'), 'admin'), '미리보기 경로가 아니면 활성 템플릿');
    }

    /**
     * 미리보기 쿠키는 코어 필수 저장 키로 선언된다 — 쿠키 동의 플러그인이 동의 전 방문자 응답에서 지우면 미리보기 창이 깨진다(실측).
     *
     * @scenario case=consent_necessary
     *
     * @effects inactive_template_preview_boots_with_previewed_template
     *
     * @return void 반환값 없음
     */
    public function test_preview_cookie_is_declared_core_necessary(): void
    {
        $this->assertContains(TemplatePreviewGrant::COOKIE, CoreNecessaryStorage::keys()['cookie']);
    }
}
