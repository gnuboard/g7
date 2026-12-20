<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Listeners;

use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Plugins\Sirsoft\PayKginicis\Listeners\RegisterCashReceiptProviderListener;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 개인결제(PP) 현금영수증 필터 테스트
 *
 * `personal_payment.cash_receipt_issue`·`cash_receipt_cancel` 이 다른 공급자 요청은 그대로 넘기고, 이니시스 요청은 주문과 같은
 * 발급·취소 API 본문(`/v2/pg/receipt`·`/v2/pg/refund`)으로 보내며 구매자는 payload 의 받는 사람 스냅숏을 쓰는지 검증한다.
 */
class PersonalPaymentCashReceiptTest extends PluginTestCase
{
    /**
     * KG 테스트 자격증명을 주입합니다. (발급 식별번호 AES 암호화에 INIAPI 키·IV 가 필요하다)
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn([
            'is_test_mode' => true,
            'test_mid' => 'INIpayTest',
            'test_sign_key' => 'SU5JTElURV9UUklQTEVERVNfS0VZU1RS',
            'test_iniapi_key' => 'ItEQKi3rY7uvDS8l',
            'test_iniapi_iv' => 'HYb3yQ4f65QL89==',
        ]);

        $this->app->instance(PluginSettingsService::class, $settings);
        $this->app->forgetInstance(KgInicisApiService::class);
    }

    /**
     * 모듈이 넘기는 개인결제 발급 payload (주문용과 같은 키, order_number 자리에 PP 번호)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<string, mixed> 발급 payload
     */
    private function payload(PersonalPayment $payment): array
    {
        return [
            'type' => 'income',
            'identifier' => '01012345678',
            'identifier_type' => 'phone',
            'amount' => 5000,
            'tax_free_amount' => 0,
            'order_name' => '개인결제',
            'order_number' => $payment->payment_number,
            'issue_sequence' => 1,
            'buyer_name' => '김받는',
            'buyer_email' => 'pp@example.com',
            'buyer_phone' => '01055556666',
        ];
    }

    /**
     * 다른 공급자의 개인결제 발급·취소 요청은 PG 를 부르지 않고 앞선 결과를 그대로 넘긴다
     *
     * @scenario cash_receipt=other_provider
     *
     * @effects pp_cash_receipt_other_provider_passthrough
     *
     * @return void 반환값 없음
     */
    public function test_other_provider_requests_pass_through(): void
    {
        Http::fake();
        $payment = PersonalPayment::factory()->create();
        $listener = app(RegisterCashReceiptProviderListener::class);
        $prior = ['success' => false, 'error_code' => 'NO_PROVIDER_HANDLED'];

        $this->assertSame($prior, $listener->issueForPersonalPayment($prior, $payment, 'tosspayments', $this->payload($payment)));
        $this->assertSame($prior, $listener->cancelForPersonalPayment($prior, $payment, 'tosspayments', 'CR_TID_1'));
        Http::assertNothingSent();
    }

    /**
     * 이니시스 개인결제 발급은 주문과 같은 발급 API 로 나가고, 구매자는 payload 의 받는 사람 스냅숏이다
     *
     * @scenario cash_receipt=issue
     *
     * @effects pp_cash_receipt_issue_uses_order_issue_body
     *
     * @return void 반환값 없음
     */
    public function test_issue_calls_receipt_api_with_recipient_snapshot(): void
    {
        Http::fake([
            '*/v2/pg/receipt' => Http::response(['resultCode' => '00', 'resultMsg' => '정상', 'tid' => 'CR_PP_TID', 'authNo' => 'AUTH_PP'], 200),
        ]);
        $payment = PersonalPayment::factory()->create();

        $result = app(RegisterCashReceiptProviderListener::class)->issueForPersonalPayment(
            ['success' => false], $payment, 'kginicis', $this->payload($payment)
        );

        $this->assertTrue($result['success']);
        $this->assertSame('CR_PP_TID', $result['receipt_key']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/pg/receipt')
            && ($request->data()['data']['buyerName'] ?? null) === '김받는'
            && ($request->data()['data']['buyerTel'] ?? null) === '01055556666'
            && ($request->data()['data']['price'] ?? null) === '5000');
    }

    /**
     * 이니시스 개인결제 취소는 영수증 거래번호로 취소 API 를 부르고, PG 거절은 실패 결과로 돌려준다
     *
     * @scenario cash_receipt=cancel
     *
     * @effects pp_cash_receipt_cancel_uses_order_cancel_body
     *
     * @return void 반환값 없음
     */
    public function test_cancel_calls_refund_api_with_receipt_tid(): void
    {
        Http::fake([
            '*/v2/pg/refund' => Http::sequence()
                ->push(['resultCode' => '00', 'resultMsg' => '정상', 'cshrCancelNum' => 'CANCEL_PP'], 200)
                ->push(['resultCode' => '01', 'resultMsg' => '이미 취소된 거래'], 200),
        ]);
        $payment = PersonalPayment::factory()->create();
        $listener = app(RegisterCashReceiptProviderListener::class);

        $ok = $listener->cancelForPersonalPayment(['success' => false], $payment, 'kginicis', 'CR_PP_TID');
        $this->assertTrue($ok['success']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/pg/refund')
            && ($request->data()['data']['tid'] ?? null) === 'CR_PP_TID');

        $rejected = $listener->cancelForPersonalPayment(['success' => false], $payment, 'kginicis', 'CR_PP_TID');
        $this->assertFalse($rejected['success']);
        $this->assertNotEmpty($rejected['error_code']);
    }

    /**
     * 휴대폰만 있는 받는 사람(이메일 없음)은 상점 연락 이메일 → 사이트 관리자 이메일 순으로 구매자 이메일을 채운다
     * (이니시스 발급 API 는 구매자 이메일이 비면 ER0102 로 거절한다 — 검증 3회차 테스트 모드 실측)
     *
     * @scenario cash_receipt=issue
     *
     * @effects pp_cash_receipt_issue_uses_order_issue_body
     *
     * @return void 반환값 없음
     */
    public function test_phone_only_recipient_uses_shop_then_admin_email(): void
    {
        Http::fake([
            '*/v2/pg/receipt' => Http::response(['resultCode' => '00', 'resultMsg' => '정상', 'tid' => 'CR_PP_TID'], 200),
        ]);
        $payment = PersonalPayment::factory()->create();
        $listener = app(RegisterCashReceiptProviderListener::class);
        $payload = ['buyer_email' => ''] + $this->payload($payment);

        Config::set('g7_settings.modules.sirsoft-ecommerce.basic_info.email', 'shop@example.com');
        Config::set('g7_settings.core.general.admin_email', 'admin@example.com');
        $this->assertTrue($listener->issueForPersonalPayment(['success' => false], $payment, 'kginicis', $payload)['success']);
        Http::assertSent(fn ($request) => ($request->data()['data']['buyerEmail'] ?? null) === 'shop@example.com');

        Config::set('g7_settings.modules.sirsoft-ecommerce.basic_info.email', '');
        $this->assertTrue($listener->issueForPersonalPayment(['success' => false], $payment, 'kginicis', $payload)['success']);
        Http::assertSent(fn ($request) => ($request->data()['data']['buyerEmail'] ?? null) === 'admin@example.com');
    }

    /**
     * 받는 사람·상점·관리자 이메일이 모두 없으면 PG 를 부르지 않고 BUYER_EMAIL_REQUIRED 로 실패한다
     *
     * @scenario cash_receipt=issue
     *
     * @effects pp_cash_receipt_issue_uses_order_issue_body
     *
     * @return void 반환값 없음
     */
    public function test_no_email_anywhere_fails_without_calling_pg(): void
    {
        Http::fake();
        $payment = PersonalPayment::factory()->create();
        Config::set('g7_settings.modules.sirsoft-ecommerce.basic_info.email', '');
        Config::set('g7_settings.core.general.admin_email', '');

        $result = app(RegisterCashReceiptProviderListener::class)->issueForPersonalPayment(
            ['success' => false], $payment, 'kginicis', ['buyer_email' => ''] + $this->payload($payment)
        );

        $this->assertFalse($result['success']);
        $this->assertSame('BUYER_EMAIL_REQUIRED', $result['error_code']);
        $this->assertStringNotContainsString('cash_receipt_buyer_email_required', (string) $result['error_message']);
        Http::assertNothingSent();
    }
}
