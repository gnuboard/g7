<?php

namespace Tests\Feature\Documentation;

use Tests\TestCase;

/**
 * API 레퍼런스 문서의 「빈 맵 실측」 응답 필드 타입 계약
 *
 * PHP 는 빈 연관 배열을 JSON `[]` 로 내보낸다. 실측 표본이 비어 있던 응답 필드는 생성기가 타입 `array`·표본 `[]` 로 적었지만,
 * 코드가 실제로 내는 값은 객체(맵)이거나 객체 목록이다. 아래 필드는 코드 근거로 고친 타입을 지켜야 한다 —
 * 생성기는 빈 표본 `[]` 로 사람이 적은 `object`·`object[]` 를 되돌리지 않는다(`ApiDocScaffolder` 응답 필드 유지 조건).
 *
 * 근거: `UserResource`(동의 정보·추가 항목), `ChallengeResource`(공개 페이로드), `PluginManager`(설정 맵·의존 확장 목록 `DependencyEnricher`),
 * `SeoCandidateService::collectVars()`(변수 후보 목록), 이커머스 `BrandResource`·`ShippingCarrierResource`·`ClaimReasonResource`(등록자·수정자),
 * `HasMultiCurrencyPrices::formatStoredMultiCurrency()`(다통화 맵), `TimeSaleResource`(다국어 값), 팝업 `PopupResource`(다국어 값),
 * 소셜 로그인 `AccountLinkService`(해제 가능 여부 맵)·`ProviderAdminService::webhookUrls()`(웹훅 종류별 주소 맵), 플러그인 `getMetadata()`(부가 메타데이터 맵).
 * 이커머스 주문 상세의 `mc_*` 다중 통화 금액도 `formatStoredMultiCurrency()` 맵이다(24차에서 같은 문서의 object 실측 행과 대조해 모집단을 넓힘).
 */
class ApiDocEmptyMapFieldTypeTest extends TestCase
{
    /**
     * 파일 => [[필드, 기대 타입, 행 수]]. 같은 이름이라도 다른 엔드포인트의 행(공개 응답의 로케일 문자열, 요청 파라미터 등)은
     * 모양이 다르므로, 기대 타입으로 적힌 응답 필드 행의 개수를 본다 — 재생성이 `array` 로 되돌리면 개수가 줄어 실패한다.
     *
     * @var array<string, array<int, array{0: string, 1: string, 2: int}>>
     */
    private const EXPECTED = [
        'docs/backend/api/modules.md' => [['dependencies', 'object[]', 3]],
        'docs/backend/api/plugins.md' => [['dependencies', 'object[]', 2], ['config', 'object', 3], ['metadata', 'object', 1]],
        'docs/backend/api/templates.md' => [['vars', 'object[]', 1]],
        'docs/backend/api/auth.md' => [['terms_consent', 'object\\|null', 1], ['privacy_consent', 'object\\|null', 1]],
        'docs/backend/api/me.md' => [['custom_fields', 'object', 1]],
        'docs/backend/api/profile.md' => [['custom_fields', 'object', 1]],
        'docs/backend/api/users.md' => [['custom_fields', 'object', 2]],
        'docs/backend/api/identity.md' => [['public_payload', 'object', 2]],
        'modules/_bundled/sirsoft-ecommerce/docs/api/brands.md' => [['creator', 'object', 2], ['updater', 'object', 2]],
        'modules/_bundled/sirsoft-ecommerce/docs/api/shipping-carriers.md' => [['creator', 'object', 3], ['updater', 'object', 3]],
        'modules/_bundled/sirsoft-ecommerce/docs/api/claim-reasons.md' => [['creator', 'object', 4], ['updater', 'object', 4]],
        'modules/_bundled/sirsoft-ecommerce/docs/api/guest.md' => [['mc_claim_additional_paid_total', 'object', 1]],
        'modules/_bundled/sirsoft-ecommerce/docs/api/orders.md' => [
            ['mc_claim_additional_paid_total', 'object', 3],
            ['mc_subtotal_amount', 'object', 3],
            ['mc_total_discount_amount', 'object', 3],
            ['mc_total_shipping_amount', 'object', 4],
            ['mc_total_amount', 'object', 4],
            ['mc_total_product_coupon_discount_amount', 'object', 3],
            ['mc_total_order_coupon_discount_amount', 'object', 3],
            ['mc_total_coupon_discount_amount', 'object', 3],
            ['mc_total_code_discount_amount', 'object', 3],
            ['mc_total_points_used_amount', 'object', 3],
            ['mc_total_deposit_used_amount', 'object', 3],
        ],
        'modules/_bundled/sirsoft-ecommerce/docs/api/time-sales.md' => [['description', 'object\\|null', 2], ['badge_text', 'object\\|null', 2]],
        'plugins/_bundled/sirsoft-popup/docs/api/popups.md' => [['image_alt', 'object', 1], ['body_html', 'object', 1]],
        'plugins/_bundled/sirsoft-social_login/docs/api/accounts.md' => [['can_unlink', 'object', 1]],
        'plugins/_bundled/sirsoft-social_login/docs/api/providers.md' => [['webhook_urls', 'object', 1]],
    ];

    /**
     * 빈 맵 실측으로 `array`·`[]` 가 되었던 응답 필드가 코드가 내는 실제 모양(객체·객체 목록)으로 적혀 있다.
     *
     * @scenario stage=empty_map_field_type_contract
     *
     * @effects api_docs_type_empty_maps_as_object
     *
     * @return void 반환값 없음
     */
    public function test_empty_map_response_fields_are_typed_as_their_real_shape(): void
    {
        $wrong = [];
        foreach (self::EXPECTED as $file => $fields) {
            $path = base_path($file);
            $this->assertFileExists($path, "사전 조건: {$file}");
            $doc = (string) file_get_contents($path);
            foreach ($fields as [$field, $type, $count]) {
                // 응답 필드 행(`| 필드 | 타입 | 예시 | 설명 |`)만 센다 — 요청 파라미터 행은 둘째 칸이 위치(body·query)다.
                $actual = substr_count($doc, "\n| {$field} | {$type} | `");
                if ($actual !== $count) {
                    $wrong[] = "{$file} {$field} — `{$type}` 응답 필드 행 기대 {$count}, 실제 {$actual}";
                }
            }
        }

        $this->assertSame([], $wrong, "빈 맵 실측 타입이 남은(또는 되돌아간) 응답 필드:\n".implode("\n", $wrong));
    }

    /**
     * 타임세일 관리자 목록의 다국어 설명 필드는 로케일별 값 객체다 (같은 문서의 다른 `description` 행과 구분해 그 행만 본다).
     *
     * @scenario stage=empty_map_field_type_contract
     *
     * @effects api_docs_type_empty_maps_as_object
     *
     * @return void 반환값 없음
     */
    public function test_time_sale_admin_description_is_localized_object(): void
    {
        $doc = (string) file_get_contents(base_path('modules/_bundled/sirsoft-ecommerce/docs/api/time-sales.md'));

        $this->assertStringNotContainsString('| description | array | `[]` |', $doc, '다국어 설명이 빈 맵 실측 타입으로 남았다');
        $this->assertStringContainsString('| description | object\|null |', $doc, '관리자 목록 설명은 로케일별 값 객체여야 한다');
    }
}
