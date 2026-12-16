<?php

namespace Tests\Feature\Template;

use App\Extension\Support\LifecycleWarnings;
use App\Extension\TemplateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * 템플릿 설치·업데이트 검증 경고 테스트 (공개 #167 묶음 C)
 *
 * 두 판정을 **경고로만** 낸다 — 설치는 성공시킨다. 기존 사이트가 업데이트 뒤 템플릿을 못 쓰게 되는 쪽이 더 나쁘다.
 * 저장소가 배포하는 번들 템플릿은 하네스(`check-template-settings-css-scope.cjs` · audit
 * `template-settings-css-scope`)가 차단하고, 설치본·제3자 템플릿은 이 경고가 본다.
 *
 * ① 설정 화면 CSS 가 화면 뿌리 밖 규칙을 냄 — 관리자 화면 반응형 규칙을 덮는다(공개 #167 의 기전).
 * ② 사용자 템플릿이 `@layer` 를 쓰는데 `editor-spec.json` 에 `previewIsolation.flattenLayers` 가 없음 —
 *    편집기 미리보기에서 같은 기전이 성립한다.
 */
class TemplateValidationWarningsTest extends TestCase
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
     * 설정 CSS 를 갖춘 템플릿을 만듭니다.
     *
     * @param  string  $identifier  식별자
     * @param  string  $settingsCss  설정 CSS(템플릿 뿌리의 dist/settings/settings.css) 내용 (빈 문자열이면 만들지 않는다)
     * @param  array<string, mixed>|null  $editorSpec  `editor-spec.json` 내용 (null 이면 만들지 않는다)
     * @param  string  $componentsCss  부품 CSS(템플릿 뿌리의 dist/css/components.css) 내용 (빈 문자열이면 만들지 않는다)
     * @param  string  $type  템플릿 종류 (user|admin)
     * @return array<string, mixed> template.json 데이터
     */
    private function makeTemplate(
        string $identifier,
        string $settingsCss = '',
        ?array $editorSpec = null,
        string $componentsCss = '',
        string $type = 'user',
    ): array {
        $this->makeSettingsTemplate($identifier, $type, 'inactive');

        $root = base_path('templates/'.$identifier);

        if ($settingsCss !== '') {
            File::ensureDirectoryExists($root.'/dist/settings');
            File::put($root.'/dist/settings/settings.css', $settingsCss);
        }

        if ($componentsCss !== '') {
            File::ensureDirectoryExists($root.'/dist/css');
            File::put($root.'/dist/css/components.css', $componentsCss);
        }

        if ($editorSpec !== null) {
            File::put($root.'/editor-spec.json', json_encode($editorSpec));
        }

        return json_decode((string) File::get($root.'/template.json'), true) ?: [];
    }

    /**
     * 설정 CSS 가 뿌리 밖 규칙을 내면 경고 1건을 낸다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_unscoped_settings_css_reports_one_warning(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-unscoped',
            '@layer utilities{.grid-cols-2{grid-template-columns:repeat(2,1fr)}.dark .dark\:bg-gray-800{background:#1f2937}}'
        );

        $warnings = TemplateManager::settingsCssScopeWarnings('qa167-unscoped', $manifest);

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('.qa167-unscoped-settings', $warnings[0]);
        $this->assertStringContainsString('grid-cols-2', $warnings[0]);
    }

    /**
     * 규약을 지키는 템플릿은 경고 0.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_scoped_settings_css_reports_no_warning(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-scoped',
            '@layer utilities{.qa167-scoped-settings .grid-cols-2{grid-template-columns:repeat(2,1fr)}}'
            .'@layer components{.dark :is(.qa167-scoped-settings .card){background:#111}}'
        );

        $this->assertSame([], TemplateManager::settingsCssScopeWarnings('qa167-scoped', $manifest));
    }

    /**
     * `assets.settings_scope` 선언이 있으면 그 값으로 판정한다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_declared_scope_is_used(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-declared',
            '@layer utilities{.my-own-scope .grid-cols-2{grid-template-columns:repeat(2,1fr)}}'
        );
        // 선언은 `assets.css` 안이 아니라 그 형제 자리다 — `assets.css` 는 CSS 경로 **배열**로
        // 소비되므로(`CollectsTemplateStylesheets`) 거기에 키를 넣어 객체로 만들면 그 템플릿의
        // 스타일시트 선언이 통째로 사라진다. 그래서 경로 배열과 **함께** 선언할 수 있어야 한다.
        $manifest['assets'] = ['css' => ['dist/css/components.css'], 'settings_scope' => '.my-own-scope'];

        $this->assertSame([], TemplateManager::settingsCssScopeWarnings('qa167-declared', $manifest));

        unset($manifest['assets']['settings_scope']);
        $this->assertCount(1, TemplateManager::settingsCssScopeWarnings('qa167-declared', $manifest), '선언을 빼면 규약 기본값으로 판정한다 — CSS 경로 배열은 그대로 남는다');
        $this->assertSame(['dist/css/components.css'], $manifest['assets']['css'], '선언 자리가 CSS 경로 배열을 덮지 않는다');

        unset($manifest['assets']);
        $this->assertCount(1, TemplateManager::settingsCssScopeWarnings('qa167-declared', $manifest), '선언이 없으면 규약 기본값으로 판정한다');
    }

    /**
     * 전역이어야 동작하는 규칙·다른 레이어·설정 CSS 부재는 경고 대상이 아니다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_global_rules_and_missing_css_are_not_warned(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-global',
            '@layer theme{:root{--spacing:0.25rem}}@layer base{*{margin:0}}'
            .'@layer utilities{:root,:host{--a:1}html{line-height:1.5}@keyframes spin{to{transform:rotate(360deg)}}}'
            .'.vendor__thing{position:absolute}'
        );

        $this->assertSame([], TemplateManager::settingsCssScopeWarnings('qa167-global', $manifest));

        $noCss = $this->makeTemplate('qa167-nocss');
        $this->assertSame([], TemplateManager::settingsCssScopeWarnings('qa167-nocss', $noCss), '설정 CSS 가 없으면 볼 것이 없다');
    }

    /**
     * `@layer` 없는 손글씨 CSS 는 한 `-settings` 접두를 공유하면 통과한다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_hand_written_css_with_shared_prefix_passes(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-hand',
            '.hello-settings{padding:1rem}.hello-settings__title{font-size:1.25rem}.dark .hello-settings__card{background:#111}'
        );

        $this->assertSame([], TemplateManager::settingsCssScopeWarnings('qa167-hand', $manifest));

        File::put(
            base_path('templates/qa167-hand/dist/settings/settings.css'),
            '.hello-settings{padding:1rem}.grid-cols-2{grid-template-columns:repeat(2,1fr)}'
        );

        $this->assertNotSame([], TemplateManager::settingsCssScopeWarnings('qa167-hand', $manifest), '접두가 섞이면 잡는다');
    }

    /**
     * `@layer` 를 쓰는 사용자 템플릿이 `previewIsolation.flattenLayers` 를 선언하지 않으면 경고 1건.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_missing_preview_isolation_reports_one_warning(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-nopreview',
            '@layer utilities{.qa167-nopreview-settings .a{color:red}}',
            ['templateId' => 'qa167-nopreview', 'version' => '1.0.0'],
        );

        $warnings = TemplateManager::previewIsolationWarnings('qa167-nopreview', $manifest);

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('previewIsolation', $warnings[0]);
    }

    /**
     * 선언이 있으면 경고 0 — 판정은 **실제로 평탄화가 도는 조건과 같다**.
     *
     * 편집기 CSS 서빙(`AdminTemplateAssetController::resolveDarkPreviewIsolation()`)은 `darkMode` 안의
     * `previewIsolation` 에 비어 있지 않은 `rewriteSelector`·`replaceWith` 가 있고 `strategy` 가
     * `none` 이 아닐 때만 치환·평탄화를 한다. 경고가 그보다 느슨하면 「경고도 없고 평탄화도 안 되는」
     * 템플릿이 통과한다(fail-open).
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_declared_preview_isolation_reports_no_warning(): void
    {
        $css = '@layer utilities{.qa167-preview-settings .a{color:red}}';
        $declared = ['rewriteSelector' => '.dark', 'replaceWith' => '.g7le-preview-dark', 'flattenLayers' => true];

        $nested = $this->makeTemplate('qa167-preview', $css, [
            'templateId' => 'qa167-preview',
            'darkMode' => ['previewIsolation' => $declared],
        ]);
        $this->assertSame([], TemplateManager::previewIsolationWarnings('qa167-preview', $nested));

        // 최상위 `previewIsolation` 은 스키마가 아니다 — 서빙이 보지 않으므로 선언으로 인정하지 않는다
        $top = $this->makeTemplate('qa167-preview-top', $css, [
            'templateId' => 'qa167-preview-top',
            'previewIsolation' => ['flattenLayers' => true],
        ]);
        $this->assertCount(
            1,
            TemplateManager::previewIsolationWarnings('qa167-preview-top', $top),
            '최상위 선언은 평탄화를 돌리지 못하므로 경고 대상이다'
        );

        // 치환 셀렉터가 비면 서빙이 null 을 돌려 평탄화가 돌지 않는다
        $noRewrite = $this->makeTemplate('qa167-preview-norw', $css, [
            'templateId' => 'qa167-preview-norw',
            'darkMode' => ['previewIsolation' => ['flattenLayers' => true]],
        ]);
        $this->assertCount(1, TemplateManager::previewIsolationWarnings('qa167-preview-norw', $noRewrite));

        // `strategy: none` 은 치환 자체를 건너뛴다
        $none = $this->makeTemplate('qa167-preview-none', $css, [
            'templateId' => 'qa167-preview-none',
            'darkMode' => ['strategy' => 'none', 'previewIsolation' => $declared],
        ]);
        $this->assertCount(1, TemplateManager::previewIsolationWarnings('qa167-preview-none', $none));
    }

    /**
     * 명세를 `$include` 로 조각낸 템플릿도 선언을 읽는다 — 거짓 경고가 나지 않는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_split_editor_spec_declaration_is_read(): void
    {
        $css = '@layer utilities{.qa167-split-settings .a{color:red}}';
        $manifest = $this->makeTemplate('qa167-split', $css, [
            'templateId' => 'qa167-split',
            '$include' => ['darkMode' => 'editor-spec/dark-mode.json'],
        ]);

        $root = base_path('templates/qa167-split');
        File::ensureDirectoryExists($root.'/editor-spec');
        File::put($root.'/editor-spec/dark-mode.json', json_encode([
            'strategy' => 'ancestor-class',
            'previewIsolation' => [
                'rewriteSelector' => '.dark',
                'replaceWith' => '.g7le-preview-dark',
                'flattenLayers' => true,
            ],
        ]));

        $this->assertSame(
            [],
            TemplateManager::previewIsolationWarnings('qa167-split', $manifest),
            '조각으로 나눈 선언을 못 읽으면 거짓 경고가 난다'
        );
    }

    /**
     * `@layer` 를 쓰지 않는 템플릿·관리자 템플릿은 경고 대상이 아니고, 명세 파일 부재는 미선언으로 본다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_preview_isolation_scope(): void
    {
        $noLayer = $this->makeTemplate('qa167-nolayer', '.qa167-nolayer-settings{padding:1rem}', ['templateId' => 'qa167-nolayer']);
        $this->assertSame([], TemplateManager::previewIsolationWarnings('qa167-nolayer', $noLayer), '@layer 를 쓰지 않으면 가공할 것이 없다');

        $noSpec = $this->makeTemplate('qa167-nospec', '@layer utilities{.qa167-nospec-settings .a{color:red}}');
        $this->assertCount(
            1,
            TemplateManager::previewIsolationWarnings('qa167-nospec', $noSpec),
            '명세 파일을 아예 두지 않은 것도 미선언이다 — 편집기는 그 CSS 를 평탄화 없이 싣는다'
        );

        $admin = $this->makeTemplate(
            'qa167-adm',
            '@layer utilities{.a{color:red}}',
            ['templateId' => 'qa167-adm'],
            '',
            'admin',
        );
        $this->assertSame([], TemplateManager::previewIsolationWarnings('qa167-adm', $admin), '관리자 템플릿은 미리보기 대상이 아니다');
    }

    /**
     * 화면 CSS(`components.css`)가 `@layer` 를 쓰면 설정 CSS 가 없어도 미리보기 경고를 낸다 — 편집기가 싣는 것은 그 CSS 다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_preview_isolation_looks_at_components_css_too(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-maincss',
            '',
            ['templateId' => 'qa167-maincss'],
            '@layer utilities{.grid-cols-2{grid-template-columns:repeat(2,1fr)}}',
        );

        $this->assertCount(1, TemplateManager::previewIsolationWarnings('qa167-maincss', $manifest));
    }

    /**
     * 설치는 경고가 있어도 성공한다 — 판정이 운영자 사이트를 막지 않는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_bundles_loaded_on_admin
     *
     * @return void 반환값 없음
     */
    public function test_warnings_do_not_block_install(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-warn-install',
            '@layer utilities{.grid-cols-2{grid-template-columns:repeat(2,1fr)}}',
            ['templateId' => 'qa167-warn-install'],
        );

        $this->assertNotSame([], TemplateManager::settingsCssScopeWarnings('qa167-warn-install', $manifest, reportWarnings: true));
        $this->assertNotSame([], TemplateManager::previewIsolationWarnings('qa167-warn-install', $manifest, reportWarnings: true));

        // 경고를 남긴 뒤에도 그 템플릿 행은 그대로 쓸 수 있다(설치 흐름을 중단시키지 않는다)
        $this->assertDatabaseHas('templates', ['identifier' => 'qa167-warn-install']);
    }

    /**
     * 두 판정은 실패가 아니라 안내로 실린다 — 명령은 성공(종료코드 0)으로 끝나고 「실패」라고 말하지 않는다.
     *
     * 둘 다 템플릿 개발자가 고칠 선언을 알릴 뿐, 설치가 버리거나 건너뛴 것이 없다. 실패 수준으로 실으면 명령줄
     * 설치·업데이트가 「일부 항목이 실패했습니다」와 종료코드 1 로 끝나 자동화가 끝난 설치를 실패로 본다.
     * 고칠 주체가 템플릿 개발자라는 표지(`cause=declaration`)는 그대로 둔다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects template_css_advisories_are_notices_not_failures
     *
     * @return void 반환값 없음
     */
    public function test_css_advisories_are_reported_as_notices_not_failures(): void
    {
        $manifest = $this->makeTemplate(
            'qa167-advisory',
            '@layer utilities{.grid-cols-2{grid-template-columns:repeat(2,1fr)}}',
            ['templateId' => 'qa167-advisory'],
        );

        $warnings = LifecycleWarnings::current();
        $mark = $warnings->mark();

        TemplateManager::settingsCssScopeWarnings('qa167-advisory', $manifest, reportWarnings: true);
        TemplateManager::previewIsolationWarnings('qa167-advisory', $manifest, reportWarnings: true);

        $added = $warnings->since($mark);

        $this->assertSame(['settings_css_scope', 'preview_isolation'], array_column($added, 'step'));
        $this->assertFalse(
            LifecycleWarnings::hasFailures($added),
            '안내 둘만으로 명령이 종료코드 1 과 「일부 항목이 실패했습니다」로 끝난다',
        );
        foreach ($added as $item) {
            $this->assertSame(LifecycleWarnings::LEVEL_NOTICE, $item['level']);
            $this->assertTrue(LifecycleWarnings::isDeclarationError($item), '템플릿 개발자가 고칠 일이라는 표지가 빠졌다');
        }

        // 정말 버린 선언(형식 오류)은 종전대로 실패로 센다
        $warnings->declaration('search_scopes', 'qa167-advisory', 'x');
        $this->assertTrue(LifecycleWarnings::hasFailures($warnings->since($mark)));
    }

    /**
     * 사이트 점검이 쓰는 선언 진단은 설치 때의 경고와 같은 사유를 같은 순서로 내고, 생명주기 경고 목록에는 남기지 않는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects declaration_diagnostics_match_install_warnings
     *
     * @return void 반환값 없음
     */
    public function test_declaration_diagnostics_match_install_warnings(): void
    {
        $manifest = $this->makeTemplate(
            'qa166-diagnostics',
            '@layer utilities{.grid-cols-2{grid-template-columns:repeat(2,1fr)}}',
            null,
            '@layer utilities{.p-4{padding:1rem}}'
        );
        $manifest['necessary_storage'] = ['nowhere' => ['a'], 'cookie' => [1]];
        $manifest['expose'] = 'not an identifier!';

        LifecycleWarnings::current()->clear();
        TemplateManager::normalizeNecessaryStorage($manifest['necessary_storage'], 'qa166-diagnostics', true);
        $installed = array_column(LifecycleWarnings::current()->all(), 'message');
        LifecycleWarnings::current()->clear();

        $diagnostics = TemplateManager::declarationDiagnostics('qa166-diagnostics', $manifest);
        $byCheck = [];
        foreach ($diagnostics as $diagnostic) {
            $byCheck[$diagnostic['check']][] = $diagnostic['reason'];
        }

        $this->assertSame($installed, [implode(' / ', $byCheck['necessary_storage'])]);
        $this->assertSame(array_map('strval', TemplateManager::settingsCssScopeWarnings('qa166-diagnostics', $manifest)), $byCheck['settings_css_scope']);
        $this->assertSame(array_map('strval', TemplateManager::previewIsolationWarnings('qa166-diagnostics', $manifest)), $byCheck['preview_isolation']);
        $this->assertNotEmpty($byCheck['expose'] ?? []);
        $this->assertTrue(LifecycleWarnings::current()->isEmpty(), '진단은 경고 목록에 남기지 않는다');

        $clean = $this->makeTemplate('qa166-diagnostics-clean');
        $this->assertSame([], TemplateManager::declarationDiagnostics('qa166-diagnostics-clean', $clean));
    }
}
