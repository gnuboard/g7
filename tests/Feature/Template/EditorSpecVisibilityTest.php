<?php

namespace Tests\Feature\Template;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * 편집기 스펙 공개 범위 테스트 (공개 #167 묶음 D2)
 *
 * 종전에는 공개 라우트(`GET /api/templates/{id}/editor-spec`·`editor-spec-bundle`)가 템플릿 상태를 **아예 보지
 * 않아** 설치된 모든 템플릿(꺼진 것 포함)의 편집기 명세가 무인증으로 공개됐다. 모듈·플러그인은 같은 자리에서
 * 활성만 내주므로 이 통로만 비대칭이었다. 없는 식별자도 200(`spec: null`)이라 「설치돼 있지만 명세가 없다」와
 * 「아예 없다」가 밖에서 구별되지 않았다.
 *
 * 꺼진 템플릿 명세는 관리자 인증 경로(`GET /api/admin/templates/{id}/editor/editor-spec.json`)가 낸다 —
 * 편집기는 꺼진 템플릿을 편집할 때 그 경로를 쓴다.
 */
class EditorSpecVisibilityTest extends TestCase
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
     * 편집기 명세를 가진 템플릿을 만듭니다.
     *
     * @param  string  $identifier  식별자
     * @param  string  $status  상태 (active|inactive)
     * @return void 반환값 없음
     */
    private function makeWithSpec(string $identifier, string $status): void
    {
        $this->makeSettingsTemplate($identifier, 'user', $status);

        File::put(base_path('templates/'.$identifier.'/editor-spec.json'), json_encode([
            'templateId' => $identifier,
            'version' => '1.0.0',
            'nesting' => ['Div' => ['accepts' => ['*']]],
        ]));
    }

    /**
     * 공개 라우트는 켜진 템플릿만 낸다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_public_editor_spec_serves_active_template_only(): void
    {
        $this->makeWithSpec('qa167-on', 'active');
        $this->makeWithSpec('qa167-off', 'inactive');

        $this->getJson('/api/templates/qa167-on/editor-spec')
            ->assertStatus(200)
            ->assertJsonPath('data.spec.templateId', 'qa167-on');

        $this->getJson('/api/templates/qa167-off/editor-spec')->assertStatus(404);
    }

    /**
     * 설치되지 않은 식별자도 404 — 종전에는 200(`spec: null`)이라 설치 여부가 밖에서 드러났다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_public_editor_spec_rejects_uninstalled_identifier(): void
    {
        $this->getJson('/api/templates/qa167-missing/editor-spec')->assertStatus(404);
    }

    /**
     * 묶음 라우트도 같은 규칙 — 템플릿 항목의 `status` 가 갈린다(응답 자체는 200, 부분 실패 표시).
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_editor_spec_bundle_applies_the_same_gate(): void
    {
        $this->makeWithSpec('qa167-on', 'active');
        $this->makeWithSpec('qa167-off', 'inactive');

        $on = $this->getJson('/api/templates/qa167-on/editor-spec-bundle')->assertStatus(200)->json('data.items');
        $onItem = collect($on)->firstWhere('kind', 'template');
        $this->assertSame(200, $onItem['status']);
        $this->assertSame('qa167-on', $onItem['spec']['templateId'] ?? null);

        $off = $this->getJson('/api/templates/qa167-off/editor-spec-bundle')->assertStatus(200)->json('data.items');
        $offItem = collect($off)->firstWhere('kind', 'template');
        $this->assertSame(404, $offItem['status'], '꺼진 템플릿 명세가 묶음으로 새어 나갔다');
        $this->assertNull($offItem['spec']);

        $missing = $this->getJson('/api/templates/qa167-missing/editor-spec-bundle')->assertStatus(200)->json('data.items');
        $this->assertSame(404, collect($missing)->firstWhere('kind', 'template')['status']);
    }

    /**
     * 꺼진 템플릿 명세는 관리자 인증 경로가 낸다 — 편집기가 그 경로를 쓴다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_admin_route_serves_inactive_template_spec(): void
    {
        $this->makeWithSpec('qa167-off', 'inactive');

        $admin = $this->makeAdmin(['core.templates.layouts.edit']);

        $this->actingAs($admin)
            ->getJson('/api/admin/templates/qa167-off/editor/editor-spec.json')
            ->assertStatus(200)
            ->assertJsonPath('data.spec.templateId', 'qa167-off');
    }

    /**
     * 관리자 경로는 비인증·권한 없음을 막는다.
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_admin_route_requires_edit_permission(): void
    {
        $this->makeWithSpec('qa167-off', 'inactive');

        $this->getJson('/api/admin/templates/qa167-off/editor/editor-spec.json')->assertStatus(401);

        $this->actingAs($this->makeAdmin(['core.templates.read']))
            ->getJson('/api/admin/templates/qa167-off/editor/editor-spec.json')
            ->assertForbidden();
    }

    /**
     * 공개 라우트에 상태 게이트가 생겨도 켜진 사용자 템플릿 화면 경로는 그대로다 (회귀 축).
     *
     * @scenario case=settings_bundle_load
     *
     * @effects settings_assets_served_for_inactive_template
     *
     * @return void 반환값 없음
     */
    public function test_active_template_public_surfaces_unchanged(): void
    {
        $this->makeWithSpec('qa167-on', 'active');

        $this->getJson('/api/templates/qa167-on/editor-spec')->assertStatus(200);
        $this->getJson('/api/templates/qa167-on/lang/ko.json')->assertStatus(200);
    }
}
