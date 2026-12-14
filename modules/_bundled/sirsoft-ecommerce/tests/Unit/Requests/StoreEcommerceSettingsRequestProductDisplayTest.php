<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Requests;

use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 환경설정 「상품 진열」의 관련상품 채우기 방식 검증·저장
 *
 * @scenario-manifest tests/scenarios/product-manual-relations.yaml
 */
class StoreEcommerceSettingsRequestProductDisplayTest extends ModuleTestCase
{
    /**
     * 시험 전 상품 진열 설정 — 끝나면 되돌린다.
     *
     * @var array<string, mixed>
     */
    private array $previousDisplay = [];

    /**
     * 설정을 보존해 둔다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->previousDisplay = (array) (app(EcommerceSettingsService::class)->getSetting('product_display') ?? []);
        $this->beforeApplicationDestroyed(function (): void {
            app(EcommerceSettingsService::class)->setSetting('product_display', $this->previousDisplay);
        });
    }

    /**
     * 설정 저장 요청을 보낸다.
     *
     * @param  mixed  $mode  채우기 방식 값
     * @return TestResponse 응답
     */
    private function saveFillMode(mixed $mode): TestResponse
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.settings.read', 'sirsoft-ecommerce.settings.update']);

        return $this->actingAs($admin)->putJson('/api/modules/sirsoft-ecommerce/admin/settings', [
            '_tab' => 'product_display',
            'product_display' => ['related_order' => 'random', 'related_cache_hours' => 24, 'related_fill_mode' => $mode],
        ]);
    }

    /**
     * 두 허용값은 저장되고 그 밖의 값은 422
     *
     * @scenario case=fill_mode_validation
     *
     * @effects related_fill_mode_validated
     *
     * @return void 반환값 없음
     */
    public function test_related_fill_mode_allowed_and_rejected_values(): void
    {
        $this->saveFillMode('manual_only')->assertOk();
        $this->assertSame('manual_only', app(EcommerceSettingsService::class)->getSetting('product_display')['related_fill_mode'] ?? null);

        $this->saveFillMode('manual_then_auto')->assertOk();

        $this->saveFillMode('auto_only')->assertStatus(422)->assertJsonValidationErrors(['product_display.related_fill_mode']);
    }

    /**
     * 기본값은 「직접 고른 것 먼저 + 남은 칸 자동」이다 (기설치 사이트도 defaults 로 채워진다)
     *
     * @scenario case=fill_mode_default
     *
     * @effects related_fill_mode_validated
     *
     * @return void 반환값 없음
     */
    public function test_default_is_manual_then_auto(): void
    {
        $defaults = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/config/settings/defaults.json'), true);

        $this->assertSame('manual_then_auto', $defaults['defaults']['product_display']['related_fill_mode'] ?? null);
    }
}
