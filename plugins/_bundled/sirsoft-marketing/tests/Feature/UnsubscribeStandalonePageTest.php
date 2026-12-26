<?php

namespace Plugins\Sirsoft\Marketing\Tests\Feature;

use App\Extension\HookManager;
use App\Models\User;
use App\Seo\TemplateRouteResolver;
use App\Services\PluginSettingsService;
use App\Support\ScreenUrl;
use App\Support\TemplateCompat\ActiveTemplateRoutes;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Plugins\Sirsoft\Marketing\Models\MarketingConsent;
use Plugins\Sirsoft\Marketing\Models\MarketingConsentHistory;
use Plugins\Sirsoft\Marketing\Repositories\MarketingConsentRepository;
use Plugins\Sirsoft\Marketing\Services\MarketingConsentService;
use Plugins\Sirsoft\Marketing\Services\UnsubscribeService;
use Plugins\Sirsoft\Marketing\Support\HtmlPage;
use Plugins\Sirsoft\Marketing\Support\UnsubscribeSignature;
use Plugins\Sirsoft\Marketing\Tests\PluginTestCase;

/**
 * 광고 메일 수신 거부 단독 화면 (1.1.7)
 *
 * 수신거부 화면이 없는 템플릿(예전 기본 템플릿을 복사한 것)에서는 메일 본문 링크가 404 였다(공개 #166). 활성 템플릿에 `/unsubscribe` 가
 * 없으면 링크가 이 플러그인의 웹 화면으로 간다. GET 은 확인 화면(상태 변화 없음), POST 가 이메일 수신만 철회한다.
 */
class UnsubscribeStandalonePageTest extends PluginTestCase
{
    /** 단독 화면 경로 */
    private const URL = '/plugins/sirsoft-marketing/unsubscribe';

    /**
     * 동의 테이블이 있으면 테스트 DB 재생성 없이 트랜잭션으로 격리합니다.
     *
     * @return void 반환값 없음
     */
    public function refreshDatabase(): void
    {
        if (! Schema::hasTable('user_marketing_consents') || ! Schema::hasTable('user_marketing_consent_histories')) {
            parent::refreshDatabase();

            return;
        }

        $this->beginDatabaseTransaction();
    }

    /**
     * 사이트 주소와 채널 설정을 고정하고 실제 웹 라우트 파일을 등록합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://site.example.test',
            'core.public_link_url' => null,
            'g7_settings.core.general.user_screen_url' => '',
        ]);
        $this->withHeader('Accept-Language', 'ko');

        Route::prefix('plugins/sirsoft-marketing')
            ->name('web.plugins.sirsoft-marketing.')
            ->middleware('web')
            ->group(dirname(__DIR__, 2).'/src/routes/web.php');

        $channels = [['key' => 'email_subscription', 'label' => ['ko' => '광고성 이메일 수신', 'en' => 'Email Marketing'], 'page_slug' => '', 'enabled' => true, 'is_system' => true]];
        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturnCallback(
            static fn (string $id, string $key, mixed $default = null) => $key === 'channels' ? json_encode($channels) : ($default ?? true)
        );
        $this->app->instance(MarketingConsentService::class, new MarketingConsentService(new MarketingConsentRepository, $settings));
    }

    /**
     * 활성 템플릿에 수신거부 화면이 있는지를 정합니다.
     *
     * @param  bool  $exists  화면이 있으면 true
     * @return void 반환값 없음
     */
    private function templateHasScreen(bool $exists): void
    {
        $resolver = $this->createMock(TemplateRouteResolver::class);
        $resolver->method('routeExists')->willReturnCallback(static fn (string $path): bool => $path === '/unsubscribe' ? $exists : true);
        $this->app->instance(ActiveTemplateRoutes::class, new ActiveTemplateRoutes($resolver));
        $this->app->forgetInstance(UnsubscribeService::class);
    }

    /**
     * 마케팅 동의와 이메일 수신에 동의한 회원을 만듭니다.
     *
     * @return User 회원
     */
    private function consentingMember(): User
    {
        $user = User::factory()->create(['email' => 'member-'.uniqid().'@example.test']);
        app(MarketingConsentService::class)->updateConsents((int) $user->id, ['marketing_consent' => true, 'email_subscription' => true], 'register');

        return $user;
    }

    /**
     * 회원의 유효한 쿼리를 만듭니다.
     *
     * @param  User  $user  회원
     * @return array{u: string, c: string, sig: string} 쿼리
     */
    private function query(User $user): array
    {
        return ['u' => (string) $user->uuid, 'c' => 'email_subscription', 'sig' => UnsubscribeSignature::sign((string) $user->uuid, 'email_subscription')];
    }

    /**
     * 동의 상태를 읽습니다.
     *
     * @param  User  $user  회원
     * @param  string  $key  동의 항목 키
     * @return bool 동의 여부
     */
    private function consented(User $user, string $key): bool
    {
        return (bool) MarketingConsent::where('user_id', $user->id)->where('consent_key', $key)->value('is_consented');
    }

    /**
     * 템플릿에 화면이 없으면 본문 링크와 GET 이동이 단독 화면으로, 있으면 종전 화면으로 간다. 헤더 주소는 늘 API 다.
     *
     * @scenario case=link_target
     *
     * @effects unsubscribe_link_falls_back_to_standalone_page
     *
     * @return void 반환값 없음
     */
    public function test_link_points_to_standalone_page_only_when_template_has_no_screen(): void
    {
        $user = User::factory()->create();

        $this->templateHasScreen(false);
        $urls = app(UnsubscribeService::class)->urlsFor($user);
        $this->assertStringStartsWith('https://site.example.test'.self::URL.'?u='.$user->uuid.'&c=email_subscription&sig=', $urls['page']);
        $this->assertStringStartsWith('https://site.example.test/api/plugins/sirsoft-marketing/unsubscribe?', $urls['header']);
        $this->assertSame('https://site.example.test'.self::URL.'?'.http_build_query($this->query($user)), app(UnsubscribeService::class)->pageUrlForRedirect($this->query($user)));

        $this->templateHasScreen(true);
        $this->assertStringStartsWith('https://site.example.test/unsubscribe?', app(UnsubscribeService::class)->urlsFor($user)['page']);
        $this->assertStringStartsWith('https://site.example.test/unsubscribe?', app(UnsubscribeService::class)->pageUrlForRedirect($this->query($user)));
    }

    /**
     * 주소 필터나 「사용자 화면 URL」로 다른 화면을 쓰는 사이트는 템플릿에 화면이 없어도 그 주소를 그대로 쓴다.
     *
     * @scenario case=external_screen_untouched
     *
     * @effects unsubscribe_external_screen_is_not_replaced
     *
     * @return void 반환값 없음
     */
    public function test_external_screens_are_left_alone(): void
    {
        $user = User::factory()->create();
        $this->templateHasScreen(false);

        config(['g7_settings.core.general.user_screen_url' => 'https://front.example.test']);
        $this->assertStringStartsWith('https://front.example.test/unsubscribe?', app(UnsubscribeService::class)->urlsFor($user)['page']);

        config(['g7_settings.core.general.user_screen_url' => '']);
        HookManager::addFilter(ScreenUrl::FILTER, static fn (string $path, string $key) => $key === UnsubscribeService::SCREEN_KEY ? str_replace('/unsubscribe', '/mail/stop', $path) : $path, 10, 4);
        $this->assertStringStartsWith('https://site.example.test/mail/stop?', app(UnsubscribeService::class)->urlsFor($user)['page']);
    }

    /**
     * 확인 화면은 상태를 바꾸지 않고, 주소를 가려 보이며, 인라인 style·script 가 없고, 캐시·검색에 남지 않는다.
     *
     * @scenario case=standalone_confirm
     *
     * @effects standalone_unsubscribe_get_changes_nothing, standalone_unsubscribe_page_is_csp_safe
     *
     * @return void 반환값 없음
     */
    public function test_get_shows_confirm_page_without_change(): void
    {
        $user = $this->consentingMember();

        $response = $this->get(self::URL.'?'.http_build_query($this->query($user)))->assertOk();
        $html = (string) $response->getContent();

        $this->assertTrue($this->consented($user, 'email_subscription'), '링크를 여는 것만으로 철회되면 안 된다');
        $this->assertStringContainsString('광고 메일 수신 거부', $html);
        $this->assertStringContainsString(e('m•••'.strstr($user->email, '@')), $html);
        $this->assertStringNotContainsString(e($user->email), $html, '주소 전체를 보이지 않는다');
        $this->assertMatchesRegularExpression('/<form[^>]+method="post"/', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringNotContainsString('unsubscribe_page.', $html, '문구 키가 그대로 나왔다');

        $this->assertSame(0, preg_match('/<(style|script)\b|\sstyle\s*=|\son[a-z]+\s*=/i', $html), '인라인 style·script 가 있다');
        $this->assertStringContainsString(HtmlPage::STYLESHEET_PATH, $html);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertFileExists(dirname(__DIR__, 2).'/'.HtmlPage::STYLESHEET_PATH);
    }

    /**
     * 버튼(POST)은 이메일 수신만 철회하고 이력 출처를 남긴다. 다시 열거나 다시 눌러도 오류 없이 「이미 거부」다.
     *
     * @scenario case=standalone_submit
     *
     * @effects standalone_unsubscribe_revokes_once
     *
     * @return void 반환값 없음
     */
    public function test_post_revokes_email_only_and_repeat_is_harmless(): void
    {
        $user = $this->consentingMember();
        $query = $this->query($user);
        $histories = static fn (): int => MarketingConsentHistory::where('user_id', $user->id)->where('source', UnsubscribeService::SOURCE)->count();

        $this->post(self::URL, $query)->assertOk()->assertSee('수신 거부를 마쳤습니다.');
        $this->assertFalse($this->consented($user, 'email_subscription'));
        $this->assertTrue($this->consented($user, 'marketing_consent'), '마케팅 동의 전체는 그대로다');
        $this->assertSame(1, $histories());

        $this->post(self::URL, $query)->assertOk()->assertSee('이미 수신 거부된 주소입니다.');
        $this->get(self::URL.'?'.http_build_query($query))->assertOk()->assertSee('이미 수신 거부된 주소입니다.');
        $this->assertSame(1, $histories(), '반복은 이력을 남기지 않는다');
    }

    /**
     * 서명 불일치·형식 오류·없는 회원·탈퇴 회원은 GET 과 POST 모두 같은 403 화면이다.
     *
     * @scenario case=standalone_invalid
     *
     * @effects standalone_unsubscribe_invalid_pages_identical
     *
     * @return void 반환값 없음
     */
    public function test_invalid_links_show_the_same_page(): void
    {
        $user = $this->consentingMember();
        $withdrawn = $this->consentingMember();
        $withdrawn->forceFill(['withdrawn_at' => now()])->save();
        $ghost = new User(['email' => 'x@example.test']);
        $ghost->uuid = '00000000-0000-4000-8000-000000000000';

        $cases = [
            'sig' => array_merge($this->query($user), ['sig' => str_repeat('0', 64)]),
            'format' => array_merge($this->query($user), ['sig' => 'zz']),
            'missing' => [],
            'array' => ['u' => ['a'], 'c' => 'email_subscription', 'sig' => 'x'],
            'withdrawn' => $this->query($withdrawn),
            'ghost' => $this->query($ghost),
        ];

        $bodies = [];
        foreach ($cases as $name => $query) {
            $bodies[] = (string) $this->get(self::URL.'?'.http_build_query($query))->assertStatus(403)->assertSee('링크가 올바르지 않거나 만료되었습니다.')->getContent();
            $bodies[] = (string) $this->post(self::URL, $query)->assertStatus(403)->getContent();
            $this->assertTrue($this->consented($user, 'email_subscription'), $name);
        }
        $this->assertCount(1, array_unique($bodies), '실패 사유에 따라 화면이 다르면 회원 존재를 알 수 있다');
    }

    /**
     * 요청 제한은 이 화면만의 횟수다 — 같은 IP 가 다른 주소를 많이 불렀어도 첫 시도가 막히지 않고, 이 화면만 31번째에 막힌다.
     *
     * @scenario case=standalone_throttle
     *
     * @effects standalone_unsubscribe_has_its_own_limit
     *
     * @return void 반환값 없음
     */
    public function test_throttle_counts_this_page_only(): void
    {
        Route::middleware('throttle:600,1')->get('/qa166-elsewhere', static fn (): string => 'ok');
        for ($i = 0; $i < 40; $i++) {
            $this->get('/qa166-elsewhere')->assertOk();
        }

        $url = self::URL.'?'.http_build_query($this->query($this->consentingMember()));
        for ($i = 0; $i < 30; $i++) {
            $this->get($url)->assertOk();
        }
        $this->get($url)->assertStatus(429);
    }

    /**
     * 세 언어에 같은 문구 키가 있다 (ja 는 언어팩).
     *
     * @scenario case=standalone_locales
     *
     * @effects standalone_unsubscribe_texts_in_every_locale
     *
     * @return void 반환값 없음
     */
    public function test_texts_exist_in_every_locale(): void
    {
        $root = dirname(__DIR__, 2);
        $keys = static fn (string $file): array => array_keys((require $file)['unsubscribe_page'] ?? []);
        $ko = $keys($root.'/lang/ko/messages.php');

        $this->assertNotSame([], $ko);
        $this->assertSame($ko, $keys($root.'/lang/en/messages.php'));
        $this->assertSame($ko, $keys(base_path('lang-packs/_bundled/g7-plugin-sirsoft-marketing-ja/backend/ja/messages.php')));
    }
}
