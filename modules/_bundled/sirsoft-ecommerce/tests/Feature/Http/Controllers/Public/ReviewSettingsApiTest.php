<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 공개 리뷰 설정 API 테스트 (A6)
 *
 * GET /api/modules/sirsoft-ecommerce/settings/review 가 리뷰 정책(최대 개수/용량/작성기한)을
 * 프론트로 전달하는지 검증.
 */
class ReviewSettingsApiTest extends ModuleTestCase
{
    private const ENDPOINT = '/api/modules/sirsoft-ecommerce/settings/review';

    /**
     * 공개 응답이 후기 설정 값들을 싣는다.
     *
     * @scenario step=public
     *
     * @effects public_review_settings_payload
     *
     * @return void 반환값 없음
     */
    public function test_returns_review_settings_payload(): void
    {
        $response = $this->getJson(self::ENDPOINT);

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'review_settings' => [
                    'max_images',
                    'max_image_size_mb',
                    'write_deadline_days',
                    'require_approval',
                ],
            ],
        ]);
    }

    /**
     * 저장한 적이 없으면 기본값이 나오고, 승인 뒤 노출은 꺼져 있다.
     *
     * @scenario step=public
     *
     * @effects review_approval_off_by_default
     *
     * @return void 반환값 없음
     */
    public function test_review_settings_defaults_present(): void
    {
        $response = $this->getJson(self::ENDPOINT);

        $response->assertOk();
        $reviewSettings = $response->json('data.review_settings');

        // 기본값 (defaults.json) 노출 확인
        $this->assertSame(5, $reviewSettings['max_images']);
        $this->assertSame(10, $reviewSettings['max_image_size_mb']);
        $this->assertSame(90, $reviewSettings['write_deadline_days']);
        $this->assertFalse($reviewSettings['require_approval']);
        // 서비스는 활성 설치본의 기본값을 읽으므로 배포되는 선언 자체도 본다
        $this->assertFalse(json_decode((string) file_get_contents(dirname(__DIR__, 5).'/config/settings/defaults.json'), true)['defaults']['review_settings']['require_approval']);
    }

    /**
     * 로그인하지 않아도 후기 설정을 읽는다.
     *
     * @scenario step=public
     *
     * @effects public_review_settings_payload
     *
     * @return void 반환값 없음
     */
    public function test_accessible_without_authentication(): void
    {
        // 공개 API — 비회원도 접근 가능
        $this->getJson(self::ENDPOINT)->assertOk();
    }
}
