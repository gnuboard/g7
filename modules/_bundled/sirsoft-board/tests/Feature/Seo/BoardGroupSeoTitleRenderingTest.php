<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Seo;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Enums\ExtensionStatus;
use App\Extension\TemplateManager;
use App\Models\Module;
use App\Models\Plugin;
use App\Seo\SeoCacheManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 그룹 메인 SEO 제목·설명 — 봇 렌더 실제 HTTP 경로(SeoMiddleware → SeoRenderer → 데이터 API) 회귀(B-1).
 *
 * 봇 UA 로 `/boards/group/{slug}` 를 열면 `<title>` 에 그룹 이름(ko)이, description 에 그룹 설명이 실린다.
 * 제목·설명은 모듈 설정 `seo.meta_board_group_title`·`meta_board_group_description`(기본 `{group_name}`·`{group_description}`)을 따른다.
 *
 * 셋업은 PostSeoOgImageRenderingTest 와 같다: 의존 확장 행 등록 + sirsoft-basic 활성화 + 봇 렌더의 내부 API 호출(Http)을
 * 같은 프로세스 커널로 돌려 시험 트랜잭션 안의 그룹이 보이게 한다. 렌더 로직 자체는 실제 코드다.
 */
class BoardGroupSeoTitleRenderingTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const GROUP_NAME_KO = 'GR941 봇제목 그룹';

    private const GROUP_NAME_EN = 'GR941 Bot Title Group';

    private const GROUP_DESCRIPTION_KO = 'GR941 그룹 소개 문장';

    private BoardGroup $group;

    /**
     * 의존 확장을 등록하고 사용자 템플릿을 활성화한 뒤, 봇 렌더가 부르는 내부 API 를 같은 프로세스로 돌리고 그룹을 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        foreach ([
            ['sirsoft-board', 'sirsoft', '게시판', 'Board'],
            ['sirsoft-ecommerce', 'sirsoft', '이커머스', 'Ecommerce'],
            ['sirsoft-page', 'sirsoft', '페이지', 'Page'],
        ] as [$id, $vendor, $ko, $en]) {
            $manifestVersion = json_decode((string) @file_get_contents(base_path("modules/_bundled/{$id}/module.json")), true)['version'] ?? '1.0.0';
            Module::updateOrCreate(['identifier' => $id], [
                'vendor' => $vendor, 'name' => ['ko' => $ko, 'en' => $en], 'status' => ExtensionStatus::Active->value,
                'version' => $manifestVersion, 'config' => [],
            ]);
        }
        Plugin::firstOrCreate(['identifier' => 'sirsoft-daum_postcode'], [
            'vendor' => 'sirsoft', 'name' => ['ko' => '다음 우편번호', 'en' => 'Daum Postcode'],
            'status' => ExtensionStatus::Active->value, 'version' => '1.0.0', 'config' => [],
        ]);

        $templates = app(TemplateManager::class);
        try {
            $templates->installTemplate('sirsoft-basic');
        } catch (\Throwable) {
        }
        try {
            $templates->activateTemplate('sirsoft-basic');
        } catch (\Throwable) {
        }

        try {
            app(SeoCacheManager::class)->clearAll();
        } catch (\Throwable) {
        }

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $query = parse_url($request->url(), PHP_URL_QUERY);
            $internal = $this->call($request->method(), $path.($query ? '?'.$query : ''), [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'ko']);

            return Http::response($internal->getContent(), $internal->getStatusCode(), $internal->headers->all());
        });

        config([
            'g7_settings.core.seo.bot_detection_enabled' => true,
            'g7_settings.core.seo.bot_detection_library_enabled' => true,
            'g7_settings.modules.sirsoft-board.seo.seo_boards' => true,
        ]);

        $this->group = $this->makeGroup('gr941-seo', [
            'name' => ['ko' => self::GROUP_NAME_KO, 'en' => self::GROUP_NAME_EN],
            'description' => ['ko' => self::GROUP_DESCRIPTION_KO, 'en' => 'GR941 group intro'],
        ]);
        $this->putBoardInGroup($this->makeBoard('gr941-seo-board'), $this->group);
    }

    /**
     * 기본 설정(`{group_name}`·`{group_description}`)으로 봇 렌더의 `<title>` 에 그룹 이름(ko), description 에 그룹 설명이 실린다.
     *
     * @scenario surface=group_main
     *
     * @effects group_main_seo_settings
     *
     * @return void 반환값 없음
     */
    public function test_bot_render_title_and_description_follow_group(): void
    {
        config([
            'g7_settings.modules.sirsoft-board.seo.meta_board_group_title' => '{group_name}',
            'g7_settings.modules.sirsoft-board.seo.meta_board_group_description' => '{group_description}',
        ]);

        $body = $this->renderAsBot();

        $this->assertMatchesRegularExpression('#<title>[^<]*'.preg_quote(self::GROUP_NAME_KO, '#').'[^<]*</title>#u', $body, '<title> 에 그룹 이름(ko)이 없다');
        $this->assertMatchesRegularExpression('#<meta name="description" content="[^"]*'.preg_quote(self::GROUP_DESCRIPTION_KO, '#').'#u', $body, 'description 이 그룹 설명이 아니다');
    }

    /**
     * 설정을 주입하지 않고 모듈 기본값(`config/settings/defaults.json`)만으로도 `<title>`·description 이 그룹을 따른다.
     * 위 시험들은 설정을 직접 넣어 기본값을 되돌려도 초록이었다(부채 D15). 여기서는 설정 미러를 기본값으로 다시 채운다.
     *
     * @scenario surface=group_main
     *
     * @effects group_main_seo_settings
     *
     * @return void 반환값 없음
     */
    public function test_bot_render_uses_shipped_defaults_without_injection(): void
    {
        config(['g7_settings.modules.sirsoft-board' => []]);
        g7_refresh_module_settings_config('sirsoft-board');

        $defaults = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/config/settings/defaults.json'), true);
        $this->assertSame($defaults['defaults']['seo']['meta_board_group_title'] ?? null, g7_module_settings('sirsoft-board', 'seo.meta_board_group_title'), '전제 — 설정 미러가 기본값을 읽었다');
        config(['g7_settings.modules.sirsoft-board.seo.seo_boards' => true]);

        $body = $this->renderAsBot();

        $this->assertMatchesRegularExpression('#<title>[^<]*'.preg_quote(self::GROUP_NAME_KO, '#').'[^<]*</title>#u', $body, '기본 제목 틀이 그룹 이름을 싣지 않는다');
        $this->assertMatchesRegularExpression('#<meta name="description" content="[^"]*'.preg_quote(self::GROUP_DESCRIPTION_KO, '#').'#u', $body, '기본 설명 틀이 그룹 설명을 싣지 않는다');
    }

    /**
     * 대조군 — 제목 설정을 고정 문자열로 바꾸면 `<title>` 이 그 문자열을 따르고 그룹 이름은 빠진다(제목이 설정을 거친다는 증거).
     *
     * @scenario surface=group_main
     *
     * @effects group_main_seo_settings
     *
     * @return void 반환값 없음
     */
    public function test_bot_render_title_uses_configured_template(): void
    {
        config(['g7_settings.modules.sirsoft-board.seo.meta_board_group_title' => 'GR941 고정 제목']);

        $body = $this->renderAsBot();

        $this->assertMatchesRegularExpression('#<title>[^<]*GR941 고정 제목[^<]*</title>#u', $body);
        $this->assertDoesNotMatchRegularExpression('#<title>[^<]*'.preg_quote(self::GROUP_NAME_KO, '#').'#u', $body);
    }

    /**
     * Googlebot UA 로 그룹 메인을 요청해 HTML 을 받습니다.
     *
     * @return string 응답 본문
     */
    private function renderAsBot(): string
    {
        $response = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Accept-Language' => 'ko',
        ])->get("/boards/group/{$this->group->slug}");

        $response->assertOk();

        return (string) $response->getContent();
    }
}
