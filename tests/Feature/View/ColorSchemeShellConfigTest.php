<?php

namespace Tests\Feature\View;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * 셸이 싣는 템플릿 다크 방식(`G7Config.colorScheme`) 테스트
 *
 * 다크 방식 선언(`features.color_scheme`)이 없는 템플릿 — 선언이 생기기 전 기본 템플릿을 복사한 템플릿 — 을 켜도
 * 사용자 셸과 관리자 셸이 `.dark` 클래스 방식을 싣는다(공개 #166).
 */
class ColorSchemeShellConfigTest extends TestCase
{
    use CreatesTemplateSettingsFixtures;
    use RefreshDatabase;

    /**
     * 테스트가 만든 픽스처를 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->cleanUpTemplateSettingsFixtures();

        parent::tearDown();
    }

    /**
     * 선언이 없는 템플릿을 켠 두 셸의 화면 설정이 `.dark` 클래스 방식이다.
     *
     * @scenario case=color_decl_c05
     *
     * @effects color_scheme_undeclared_follows_dark_class
     *
     * @return void 반환값 없음
     */
    public function test_shells_ship_dark_class_scheme_for_undeclared_template(): void
    {
        $this->makeSettingsTemplate('qa434-usr', 'user');
        $this->makeSettingsTemplate('qa434-adm', 'admin');

        foreach (['/', '/admin/login'] as $path) {
            $html = (string) $this->get($path)->getContent();
            $this->assertSame(1, preg_match('#<script type="application/json" id="g7-config">(.*?)</script>#s', $html, $matches), $path);
            $config = json_decode($matches[1], true);
            $this->assertSame(['strategy' => 'ancestor-class', 'selector' => '.dark'], $config['colorScheme'] ?? null, $path);
        }
    }
}
