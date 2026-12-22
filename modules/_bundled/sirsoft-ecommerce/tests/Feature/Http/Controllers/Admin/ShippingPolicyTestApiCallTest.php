<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Database\Seeders\ShippingTypeSeeder;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Support\CurrencySettingsCache;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 배송정책 계산 API 테스트 호출 엔드포인트 테스트 (MP12)
 *
 * 권한 경계 + 토큰 비노출 + 요청 미리보기/응답 반환.
 */
class ShippingPolicyTestApiCallTest extends ModuleTestCase
{
    private string $url = '/api/modules/sirsoft-ecommerce/admin/shipping-policies/test-api-call';

    private User $adminUser;

    /**
     * 배송 유형을 시드하고 관리자 계정·테스트 호출 주소를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        // 운영자 PC 의 환경설정(storage/app/settings)이 부팅 config 로 새어 들어와 내부 주소 허용이 켜질 수 있다 — 기본값으로 못박는다
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', false);
        $this->seed(ShippingTypeSeeder::class);
        $this->adminUser = $this->createAdminUser([
            'sirsoft-ecommerce.shipping-policies.update',
        ]);
    }

    /**
     * 달러 기준 상점의 테스트 호출은 실제 주문처럼 센트까지 읽는다.
     *
     * @scenario case=dollar_base_shipping_test_call
     *
     * @effects dollar_base_shipping_test_call
     *
     * @return void 반환값 없음
     */
    public function test_test_call_reads_fee_in_base_currency_decimals(): void
    {
        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('language_currency.default_currency', 'USD');
        $settings->setSetting('language_currency.currencies', [['code' => 'USD', 'name' => ['ko' => 'USD', 'en' => 'USD'], 'exchange_rate' => null, 'rounding_unit' => '0.01', 'rounding_method' => 'floor', 'decimal_places' => 2, 'is_default' => true]]);
        CurrencySettingsCache::clear();
        Http::fake(['*' => Http::response(['shipping_fee' => 4.75], 200)]);

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'https://shipping.example.com/calc',
            'request_fields' => ['policy_id'],
            'config' => ['http_method' => 'POST', 'response_type' => 'json', 'response_path' => 'shipping_fee'],
        ])->assertOk();

        $this->assertContains(4.75, Arr::flatten($response->json('data')));
    }

    /**
     * 정상 테스트 호출 — 요청 미리보기 + 응답 + 추출 배송비 반환.
     *
     * @effects test_call_returns_preview_and_fee
     *
     * @return void 반환값 없음
     */
    public function test_successful_test_call_returns_preview_and_extracted_fee(): void
    {
        Http::fake(['*' => Http::response(['shipping_fee' => 4800], 200)]);

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'https://shipping.example.com/calc',
            'request_fields' => ['policy_id', 'group_total'],
            'config' => [
                'http_method' => 'POST',
                'response_type' => 'json',
                'response_path' => 'shipping_fee',
            ],
            'sample' => ['group_total' => 20000, 'total_quantity' => 2],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.ok', true);
        $response->assertJsonPath('data.extracted_fee', 4800);
        $response->assertJsonPath('data.request.method', 'POST');
        // 요청 본문 미리보기가 항상 포함된다
        $this->assertNotEmpty($response->json('data.request.body'));
        $response->assertJsonPath('data.response.status', 200);
    }

    /**
     * HTTP 오류 응답(4xx/5xx)도 요청 미리보기 + 응답 상태·본문을 반환한다 (진단).
     *
     * @effects test_call_reports_failure_diagnostics
     *
     * @return void 반환값 없음
     */
    public function test_http_error_response_still_returns_request_and_response(): void
    {
        Http::fake(['*' => Http::response('Internal Server Error', 500)]);

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'https://shipping.example.com/calc',
            'config' => ['http_method' => 'POST'],
        ]);

        $response->assertOk();
        // HTTP 응답은 도달했으므로 request + response 가 모두 채워진다
        $response->assertJsonPath('data.response.status', 500);
        $this->assertStringContainsString('Internal Server Error', $response->json('data.response.body'));
        $this->assertNotEmpty($response->json('data.request.body'));
        // 배송비 추출은 실패 → null
        $this->assertNull($response->json('data.extracted_fee'));
    }

    /**
     * 연결 실패·타임아웃 시에도 요청 미리보기 + 에러 메시지를 반환한다 (진단).
     *
     * @effects test_call_reports_failure_diagnostics
     *
     * @return void 반환값 없음
     */
    public function test_connection_failure_still_returns_request_preview_and_error(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('Connection refused')]);

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'https://unreachable.example.com/calc',
            'config' => ['http_method' => 'GET'],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.ok', false);
        $response->assertJsonPath('data.reason', 'request_failed');
        $response->assertJsonPath('data.request.method', 'GET');
        // 요청 본문 + 에러 메시지가 진단용으로 제공된다
        $this->assertNotEmpty($response->json('data.request.body'));
        $this->assertNotEmpty($response->json('data.error'));
    }

    /**
     * 인증 토큰은 응답에 평문 노출되지 않는다.
     *
     * @effects auth_token_masked_in_response
     *
     * @return void 반환값 없음
     */
    public function test_auth_token_is_not_exposed_in_response(): void
    {
        Http::fake(['*' => Http::response(['shipping_fee' => 3000], 200)]);

        $secret = 'super-secret-token-xyz';
        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'https://shipping.example.com/calc',
            'config' => [
                'auth_type' => 'bearer',
                'auth_token' => $secret,
            ],
        ]);

        $response->assertOk();
        $this->assertStringNotContainsString($secret, $response->getContent());
    }

    /**
     * update 권한 없는 계정은 차단.
     *
     * @effects test_call_requires_update_permission
     *
     * @return void 반환값 없음
     */
    public function test_without_update_permission_is_forbidden(): void
    {
        $readOnly = $this->createAdminUser(['sirsoft-ecommerce.shipping-policies.read']);

        $response = $this->actingAs($readOnly)->postJson($this->url, [
            'endpoint' => 'https://shipping.example.com/calc',
        ]);

        $response->assertForbidden();
    }

    /**
     * endpoint 누락 시 422.
     *
     * @effects test_call_requires_endpoint
     *
     * @return void 반환값 없음
     */
    public function test_missing_endpoint_returns_422(): void
    {
        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'config' => ['http_method' => 'POST'],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('endpoint');
    }

    /**
     * 내부 네트워크 주소는 422 로 거부되고 요청이 전송되지 않는다 (SSRF 차단).
     *
     * @effects test_call_blocks_internal_endpoint
     *
     * @param  string  $endpoint  내부망을 가리키는 엔드포인트
     * @return void 반환값 없음
     */
    #[DataProvider('internalEndpointProvider')]
    public function test_internal_endpoint_is_rejected_and_no_request_is_sent(string $endpoint): void
    {
        Http::fake(['*' => Http::response(['shipping_fee' => 1], 200)]);

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => $endpoint,
            'config' => ['http_method' => 'GET'],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('endpoint');
        Http::assertNothingSent();
    }

    /**
     * userinfo(@) 로 목적지를 위장한 URL 도 거부한다.
     *
     * @effects test_call_blocks_internal_endpoint
     *
     * @return void 반환값 없음
     */
    public function test_userinfo_disguised_endpoint_is_rejected(): void
    {
        Http::fake(['*' => Http::response(['shipping_fee' => 1], 200)]);

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'https://shipping.example.com@127.0.0.1/calc',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('endpoint');
        Http::assertNothingSent();
    }

    /**
     * 내부 주소 허용 설정을 켜면 사내 주소 호출이 가능하다 (운영 옵트인).
     *
     * @effects test_call_allows_internal_endpoint_when_opted_in
     *
     * @return void 반환값 없음
     */
    public function test_internal_endpoint_is_allowed_when_setting_is_enabled(): void
    {
        Http::fake(['*' => Http::response(['shipping_fee' => 2500], 200)]);
        $this->enableInternalOutboundUrls();

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'http://192.168.0.10/calc',
            'config' => ['http_method' => 'POST', 'response_path' => 'shipping_fee'],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.extracted_fee', 2500);
    }

    /**
     * 내부 주소를 허용해도 userinfo 위장은 계속 거부한다.
     *
     * @effects test_call_blocks_internal_endpoint
     *
     * @return void 반환값 없음
     */
    public function test_userinfo_disguise_is_rejected_even_when_internal_is_allowed(): void
    {
        Http::fake(['*' => Http::response(['shipping_fee' => 1], 200)]);
        $this->enableInternalOutboundUrls();

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => 'https://shipping.example.com@127.0.0.1/calc',
        ]);

        $response->assertStatus(422);
        Http::assertNothingSent();
    }

    /**
     * 내부 네트워크 엔드포인트 목록.
     *
     * @return array<string, array{string}> 사례 이름 → [내부망 엔드포인트]
     */
    public static function internalEndpointProvider(): array
    {
        return [
            '클라우드 메타데이터' => ['http://169.254.169.254/latest/meta-data/'],
            '루프백' => ['http://127.0.0.1:8080/calc'],
            'localhost' => ['http://localhost/calc'],
            '사설 IP' => ['http://192.168.0.10/calc'],
            '내부 도메인' => ['http://vault.internal/calc'],

            // 점 동등 유니코드 문자(U+3002·U+FF0E·U+FF61)와 전각 슬래시(U+FF0F)는 연결
            // 계층의 UTS#46 정규화에서 ASCII 로 바뀐다. 게이트가 원문 host 로만 판정하면
            // 검증 시점과 접속 시점의 목적지가 달라져 내부망 조회가 열린다.
            'U+3002 로 감춘 localhost' => ["http://localhost\u{3002}/calc"],
            'U+FF0E 로 감춘 localhost' => ["http://localhost\u{FF0E}/calc"],
            'U+FF61 로 감춘 localhost' => ["http://localhost\u{FF61}/calc"],
            'U+3002 로 감춘 루프백 IP' => ["http://127\u{3002}0\u{3002}0\u{3002}1/calc"],
            'U+FF0E 로 감춘 메타데이터' => ["http://169\u{FF0E}254\u{FF0E}169\u{FF0E}254/latest/meta-data/"],
            'U+3002 로 감춘 내부 도메인' => ["http://vault\u{3002}internal/calc"],
            '전각 슬래시로 감춘 루프백' => ["http://127.0.0.1\u{FF0F}.example.com/calc"],
            '후행 점 localhost' => ['http://localhost./calc'],
        ];
    }

    /**
     * 정규화가 정상 외부 API 엔드포인트까지 막지는 않는다 (회귀 방지).
     *
     * @effects test_call_returns_preview_and_fee
     *
     * @param  string  $endpoint  정상 호출 가능한 엔드포인트
     * @return void 반환값 없음
     */
    #[DataProvider('legitimateEndpointProvider')]
    public function test_public_endpoint_is_still_callable(string $endpoint): void
    {
        Http::fake(['*' => Http::response(['shipping_fee' => 3000], 200)]);

        $response = $this->actingAs($this->adminUser)->postJson($this->url, [
            'endpoint' => $endpoint,
            'method' => 'GET',
            'response_format' => 'json',
            'response_path' => 'shipping_fee',
        ]);

        $response->assertOk();
        Http::assertSentCount(1);
    }

    /**
     * 정규화 후에도 통과해야 하는 정상 엔드포인트 목록.
     *
     * @return array<string, array{string}> 사례 이름 → [정상 엔드포인트]
     */
    public static function legitimateEndpointProvider(): array
    {
        return [
            '공개 도메인' => ['https://api.example.com/shipping/fee'],
            '비표준 포트' => ['https://api.example.com:8443/shipping/fee'],
            '국제화 도메인' => ["https://\u{4F8B}\u{3048}.jp/shipping/fee"],
            'punycode 도메인' => ['https://xn--r8jz45g.jp/shipping/fee'],
        ];
    }

    /**
     * 관리자 환경설정에서 내부 주소 호출 허용을 켠다.
     *
     * @return void 반환값 없음
     */
    private function enableInternalOutboundUrls(): void
    {
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', true);
    }
}
