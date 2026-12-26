<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Requests;

use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreEcommerceSettingsRequest;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * StoreEcommerceSettingsRequest SEO 필드 검증 테스트
 *
 * 코어로 이관된 SEO 필드가 제거되었는지, 이커머스 고유 SEO 필드가 유지되는지 검증합니다.
 *
 * @scenario-manifest tests/scenarios/exhibition-admin.yaml
 */
class StoreEcommerceSettingsRequestSeoTest extends ModuleTestCase
{
    private StoreEcommerceSettingsRequest $request;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->request = new StoreEcommerceSettingsRequest;
        $this->request->merge(['_tab' => 'seo']);
    }

    /**
     * 요청 인스턴스의 검증 규칙 키 배열을 반환합니다.
     *
     * @return array<string> 규칙 키 목록
     */
    private function getRuleKeys(): array
    {
        return array_keys($this->request->rules());
    }

    // ========================================
    // 코어로 이관된 필드 제거 확인 테스트
    // ========================================

    /**
     * seo.meta_main_title 규칙이 제거되었는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_main_title_has_no_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayNotHasKey('seo.meta_main_title', $rules);
    }

    /**
     * seo.meta_main_description 규칙이 제거되었는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_main_description_has_no_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayNotHasKey('seo.meta_main_description', $rules);
    }

    /**
     * seo.seo_site_main 규칙이 제거되었는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_seo_site_main_has_no_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayNotHasKey('seo.seo_site_main', $rules);
    }

    /**
     * seo.seo_user_agents 규칙이 제거되었는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_seo_user_agents_has_no_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayNotHasKey('seo.seo_user_agents', $rules);
        $this->assertArrayNotHasKey('seo.seo_user_agents.*', $rules);
    }

    /**
     * 코어 이관 대상 4개 필드가 모두 제거되었는지 한번에 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_all_removed_fields_have_no_rules(): void
    {
        $rules = $this->request->rules();

        $removedFields = [
            'seo.meta_main_title',
            'seo.meta_main_description',
            'seo.seo_site_main',
            'seo.seo_user_agents',
            'seo.seo_user_agents.*',
        ];

        foreach ($removedFields as $field) {
            $this->assertArrayNotHasKey($field, $rules, "{$field} 규칙이 아직 남아있습니다.");
        }
    }

    // ========================================
    // 이커머스 고유 SEO 필드 유지 확인 테스트
    // ========================================

    /**
     * seo.meta_category_title 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_category_title_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.meta_category_title', $rules);
    }

    /**
     * seo.meta_category_description 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_category_description_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.meta_category_description', $rules);
    }

    /**
     * seo.meta_product_title 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_product_title_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.meta_product_title', $rules);
    }

    /**
     * seo.meta_product_description 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_product_description_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.meta_product_description', $rules);
    }

    /**
     * 라벨 상품 목록 SEO 키 규칙과 오류 문구용 이름이 있는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_label_seo_keys_have_rules(): void
    {
        $rules = $this->request->rules();
        $attributes = $this->request->attributes();

        $this->assertContains('max:500', $rules['seo.meta_label_title']);
        $this->assertContains('max:1000', $rules['seo.meta_label_description']);
        $this->assertContains('boolean', $rules['seo.seo_label']);
        foreach (['seo.meta_label_title', 'seo.meta_label_description', 'seo.seo_label'] as $key) {
            $this->assertStringNotContainsString('settings_attributes', (string) $attributes[$key]);
        }
    }

    /**
     * 기획전 SEO 키(제목·설명 형식, 제공 토글) 규칙이 있는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_exhibition_seo_keys_have_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.meta_exhibition_title', $rules);
        $this->assertArrayHasKey('seo.meta_exhibition_description', $rules);
        $this->assertContains('boolean', $rules['seo.seo_exhibition']);
    }

    /**
     * seo.seo_category 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_seo_category_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.seo_category', $rules);
    }

    /**
     * seo.seo_product_detail 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_seo_product_detail_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.seo_product_detail', $rules);
    }

    /**
     * seo.seo_search_result 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_seo_search_result_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.seo_search_result', $rules);
    }

    /**
     * seo.meta_search_title 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_search_title_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.meta_search_title', $rules);
    }

    /**
     * seo.meta_search_description 규칙이 유지되는지 검증
     *
     * @scenario case=seo_settings
     *
     * @effects seo_settings_rules_declared
     *
     * @return void 반환값 없음
     */
    public function test_meta_search_description_has_rules(): void
    {
        $rules = $this->request->rules();

        $this->assertArrayHasKey('seo.meta_search_description', $rules);
    }
}
