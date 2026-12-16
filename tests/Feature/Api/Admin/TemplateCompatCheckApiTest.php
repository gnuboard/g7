<?php

namespace Tests\Feature\Api\Admin;

use App\Services\TemplateCompat\TemplateCompatibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Helpers\CreatesTemplateSettingsFixtures;
use Tests\TestCase;

/**
 * `GET /api/admin/templates/{identifier}/compat-check` — 관리자 상세 창의 호환성 점검 (공개 #166).
 */
class TemplateCompatCheckApiTest extends TestCase
{
    use CreatesTemplateSettingsFixtures;
    use RefreshDatabase;

    /** 점검 주소 */
    private const URL = '/api/admin/templates/qa434-compat/compat-check';

    /**
     * 만든 템플릿과 캐시를 정리합니다.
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
     * 템플릿 조회 권한이 있는 관리자는 꺼진 템플릿도 점검하고, 요약은 항목 수와 같다.
     *
     * @scenario case=api_defect
     *
     * @effects api_returns_check_result
     *
     * @return void 반환값 없음
     */
    public function test_returns_check_result(): void
    {
        $this->makeSettingsTemplate('qa434-compat', 'user', 'inactive', null, false);
        Sanctum::actingAs($this->makeAdmin(['core.templates.read']));

        $data = $this->getJson(self::URL)->assertOk()->json('data');

        $this->assertSame('qa434-compat', $data['template']['identifier']);
        $this->assertNull($data['template']['base_core'], 'g7_version 이 없는 템플릿');
        $this->assertSame(['error', 'warning', 'notice', 'review'], array_keys($data['summary']));
        $this->assertSame(array_sum($data['summary']), count($data['items']));
        $this->assertContains('manifest.color_scheme_default', array_column($data['items'], 'code'));
        $this->assertGreaterThan(0, $data['summary']['review'], '하한을 모르면 확인 필요 목록을 전부 보인다');
    }

    /**
     * 비로그인 401, 권한 없는 관리자 403, 설치되지 않은 식별자 404.
     *
     * @scenario case=api_not_installed
     *
     * @effects api_denies_without_permission, api_returns_404_for_unknown_template
     *
     * @return void 반환값 없음
     */
    public function test_denied_and_unknown(): void
    {
        $this->makeSettingsTemplate('qa434-compat', 'user', 'inactive', null, false);

        $this->getJson(self::URL)->assertStatus(401);

        Sanctum::actingAs($this->makeAdmin(['core.users.read']));
        $this->getJson(self::URL)->assertStatus(403);

        Sanctum::actingAs($this->makeAdmin(['core.templates.read']));
        $this->getJson('/api/admin/templates/qa434-none/compat-check')->assertStatus(404)->assertJsonPath('success', false);
    }

    /**
     * 점검 중 예외는 500 이 아니라 422 와 안내 문구다.
     *
     * @scenario case=api_failed
     *
     * @effects api_reports_failure_as_422
     *
     * @return void 반환값 없음
     */
    public function test_failure_is_reported_as_422(): void
    {
        $service = $this->createMock(TemplateCompatibilityService::class);
        $service->method('check')->willThrowException(new \RuntimeException('components.json 을 읽을 수 없습니다'));
        $this->app->instance(TemplateCompatibilityService::class, $service);
        Sanctum::actingAs($this->makeAdmin(['core.templates.read']));

        $message = $this->getJson(self::URL)->assertStatus(422)->json('message');

        $this->assertNotSame('', $message);
        $this->assertStringNotContainsString('template_compat.', $message);
    }

    /**
     * 운영 모드에서는 DB 오류 원문(SQL·접속 정보)이 응답 어디에도 실리지 않는다.
     *
     * @scenario case=api_failed
     *
     * @effects api_failure_hides_internal_error
     *
     * @return void 반환값 없음
     */
    public function test_failure_hides_internal_error_in_production(): void
    {
        config(['app.debug' => false]);
        $service = $this->createMock(TemplateCompatibilityService::class);
        $service->method('check')->willThrowException(new \PDOException('SQLSTATE[HY000] secret-host select * from users'));
        $this->app->instance(TemplateCompatibilityService::class, $service);
        Sanctum::actingAs($this->makeAdmin(['core.templates.read']));

        $body = (string) $this->getJson(self::URL)->assertStatus(422)->getContent();

        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('secret-host', $body);
    }
}
