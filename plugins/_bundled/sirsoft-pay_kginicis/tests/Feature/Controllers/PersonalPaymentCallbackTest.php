<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Controllers;

use App\Extension\HookListenerRegistrar;
use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentReturnTicket;
use Plugins\Sirsoft\PayKginicis\Listeners\PersonalPaymentApproveListener;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 콜백 분기 테스트
 *
 * PG 콜백·결제창 닫힘 보고·서명 발급의 주문번호 자리에 PP 번호가 실려 오면 주문 조회로 빠지지 않고 개인결제로 처리하는지
 * 검증한다 — 성공은 `PersonalPaymentCallback`(승인 필터 → 이 플러그인 승인 리스너) 경유로 결제 링크 화면, 사용자 취소·실패는
 * 그 시도를 닫고 결제 링크 화면, 닫힘 보고는 `markPersonalPaymentWindowClosed`, 서명은 시도 청구액 대조, 해외(CBT) 콜백은
 * 승인·사용자 취소·인증 실패 모두 「미지원」 실패.
 */
class PersonalPaymentCallbackTest extends PluginTestCase
{
    private const PC_AUTH_URL = 'https://fcstdpay.inicis.com/api/payAuth';

    /**
     * 승인 리스너를 실제 등록 경로로 걸고 테스트 자격증명을 주입합니다.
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

        HookListenerRegistrar::clear();
        HookListenerRegistrar::register(PersonalPaymentApproveListener::class, 'sirsoft-pay_kginicis');
    }

    /**
     * 이 PG 로 결제 진행 중인 개인결제를 만듭니다.
     *
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 진행 중 시도]
     */
    private function inProgress(): array
    {
        $payment = PersonalPayment::factory()->create(['amount' => 5000, 'payment_started_at' => now()]);
        $tx = PersonalPaymentTransaction::factory()->create([
            'personal_payment_id' => $payment->id,
            'payment_method' => 'card',
            'pg_provider' => 'kginicis',
            'status' => PersonalPaymentTransactionStatusEnum::IN_PROGRESS,
            'amount' => 5000,
            'pg_amount' => 5000,
        ]);

        return [$payment, $tx];
    }

    /**
     * 결제를 시작한 브라우저의 복귀 표(쿠키)를 싣습니다. — 모듈은 표가 있는 요청만 시도를 닫는다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void 반환값 없음
     */
    private function holdReturnTicket(PersonalPayment $payment): void
    {
        $this->withUnencryptedCookie(PersonalPaymentReturnTicket::COOKIE, Crypt::encryptString(json_encode([
            'n' => (string) $payment->payment_number,
            't' => 'link-token',
            'e' => now()->addMinutes(30)->getTimestamp(),
        ])));
    }

    /**
     * 리다이렉트 주소가 개인결제 결과 쿼리를 싣고 있는지 확인합니다.
     *
     * @param  TestResponse  $response  응답
     * @param  string  $query  기대 쿼리 조각
     * @return void 반환값 없음
     */
    private function assertPersonalPaymentRedirect($response, string $query): void
    {
        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString($query, $location);
        $this->assertStringNotContainsString('/checkout', $location, '체크아웃(주문) 실패 화면으로 빠지면 안 된다');
    }

    /**
     * PC 성공 콜백은 승인 리스너로 승인해 결제를 완료하고 결제 링크 성공 화면으로 보낸다
     *
     * @scenario surface=pc_callback, outcome=success
     *
     * @effects pp_pc_callback_success_approves_via_personal_payment_callback
     *
     * @return void 반환값 없음
     */
    public function test_pc_success_callback_approves_the_personal_payment(): void
    {
        [$payment] = $this->inProgress();
        Http::fake([self::PC_AUTH_URL => Http::response([
            'resultCode' => '0000', 'tid' => 'PP-CB-TID-1', 'payMethod' => 'Card', 'TotPrice' => '5000', 'MOID' => $payment->payment_number,
        ], 200)]);

        $response = $this->post('/plugins/sirsoft-pay_kginicis/payment/callback', [
            'resultCode' => '0000', 'MOID' => $payment->payment_number, 'authToken' => 'tok', 'authUrl' => self::PC_AUTH_URL, 'idc_name' => 'fc',
        ]);

        $this->assertPersonalPaymentRedirect($response, 'pp_result=success');
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);
    }

    /**
     * PC 사용자 취소·실패 콜백은 시도를 닫고 결제 링크 화면(취소/실패)으로 보낸다
     *
     * @scenario surface=pc_callback, outcome=cancel, outcome=failure
     *
     * @effects pp_pc_callback_cancel_and_failure_close_the_attempt
     *
     * @return void 반환값 없음
     */
    public function test_pc_cancel_and_failure_callbacks_close_the_attempt(): void
    {
        Http::fake();
        [$payment, $tx] = $this->inProgress();
        $this->holdReturnTicket($payment);

        $cancel = $this->post('/plugins/sirsoft-pay_kginicis/payment/callback', [
            'resultCode' => 'V801', 'resultMsg' => '사용자 취소', 'MOID' => $payment->payment_number,
        ]);
        $this->assertPersonalPaymentRedirect($cancel, 'pp_result=cancelled');
        $this->assertSame(PersonalPaymentTransactionStatusEnum::CANCELLED, $tx->fresh()->status);

        [$second, $secondTx] = $this->inProgress();
        $this->holdReturnTicket($second);
        $fail = $this->post('/plugins/sirsoft-pay_kginicis/payment/callback', [
            'resultCode' => 'R201', 'resultMsg' => 'card declined', 'MOID' => $second->payment_number,
        ]);
        $this->assertPersonalPaymentRedirect($fail, 'pp_result=failed');
        $this->assertStringContainsString('error=R201', (string) $fail->headers->get('Location'));
        $this->assertSame(PersonalPaymentTransactionStatusEnum::CANCELLED, $secondTx->fresh()->status);
        Http::assertNothingSent();
    }

    /**
     * 모바일 성공·실패 콜백도 개인결제로 처리한다 (승인 → 성공 화면, 인증 실패 → 실패 화면)
     *
     * @scenario surface=mobile_callback, outcome=success, outcome=failure
     *
     * @effects pp_mobile_callback_routes_to_personal_payment
     *
     * @return void 반환값 없음
     */
    public function test_mobile_callbacks_route_to_the_personal_payment(): void
    {
        [$payment] = $this->inProgress();
        $reqUrl = (new \ReflectionClass(KgInicisApiService::class))->getConstant('IDC_MOBILE_AUTH_URLS')['fc'];
        Http::fake([$reqUrl => Http::response(http_build_query([
            'P_STATUS' => '00', 'P_TID' => 'PP-MX-TID-1', 'P_AMT' => '5000', 'P_TYPE' => 'CARD', 'P_OID' => $payment->payment_number,
        ]), 200)]);

        $success = $this->post('/plugins/sirsoft-pay_kginicis/payment/mobile/callback', [
            'P_STATUS' => '00', 'P_OID' => $payment->payment_number, 'P_TID' => 'PP-MX-TID-1', 'P_REQ_URL' => $reqUrl, 'idc_name' => 'fc',
        ]);
        $this->assertPersonalPaymentRedirect($success, 'pp_result=success');
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $payment->fresh()->status);

        [$second] = $this->inProgress();
        $fail = $this->post('/plugins/sirsoft-pay_kginicis/payment/mobile/callback', [
            'P_STATUS' => '01', 'P_RMESG1' => 'auth failed', 'P_OID' => $second->payment_number,
        ]);
        $this->assertPersonalPaymentRedirect($fail, 'pp_result=failed');
    }

    /**
     * 결제창 닫힘 보고는 주문 조회 없이 그 시도만 닫는다
     *
     * @scenario surface=close_report, outcome=closed
     *
     * @effects pp_close_report_marks_window_closed
     *
     * @return void 반환값 없음
     */
    public function test_close_report_closes_the_attempt(): void
    {
        [$payment, $tx] = $this->inProgress();
        $this->holdReturnTicket($payment);

        $response = $this->withCredentials()->postJson('/api/plugins/sirsoft-pay_kginicis/payment/close-report', [
            'oid' => $payment->payment_number, 'price' => 5000, 'payment_method' => 'card', 'reason' => 'closed',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.reason', 'personal_payment')
            ->assertJsonPath('data.recorded', true);
        $this->assertSame(PersonalPaymentTransactionStatusEnum::CANCELLED, $tx->fresh()->status);
    }

    /**
     * PC·모바일 서명 발급은 개인결제 청구액으로 대조한다 (불일치 422, 일치 발급)
     *
     * @scenario surface=signature, outcome=amount_mismatch, outcome=success
     *
     * @effects pp_signature_validates_against_personal_payment_charge
     *
     * @return void 반환값 없음
     */
    public function test_signatures_validate_against_the_personal_payment_charge(): void
    {
        [$payment] = $this->inProgress();
        $timestamp = (string) round(microtime(true) * 1000);

        $this->postJson('/api/plugins/sirsoft-pay_kginicis/payment/signature', [
            'oid' => $payment->payment_number, 'price' => 4000, 'timestamp' => $timestamp,
        ])->assertStatus(422)
            ->assertJsonPath('message', __('sirsoft-pay_kginicis::messages.responses.claim_amount_mismatch'));

        $this->postJson('/api/plugins/sirsoft-pay_kginicis/payment/signature', [
            'oid' => $payment->payment_number, 'price' => 5000, 'timestamp' => $timestamp,
        ])->assertOk()->assertJsonStructure(['data' => ['signature', 'verification', 'mKey']]);

        $this->postJson('/api/plugins/sirsoft-pay_kginicis/payment/mobile/signature', [
            'oid' => $payment->payment_number, 'price' => 4000, 'timestamp' => $timestamp,
        ])->assertStatus(422);
    }

    /**
     * 해외(CBT) 콜백은 승인·사용자 취소·인증 실패 모두 승인 없이 「미지원」 실패로 결제 링크 화면에 돌려보낸다 (S9)
     *
     * @scenario surface=cbt_callback, outcome=success, outcome=cancel, outcome=failure
     *
     * @effects pp_cbt_callback_is_unsupported_at_every_stage
     *
     * @return void 반환값 없음
     */
    public function test_cbt_callback_is_unsupported_at_every_stage(): void
    {
        $api = \Mockery::mock(KgInicisApiService::class)->makePartial();
        $api->shouldReceive('getJapanMid')->andReturn(KgInicisApiService::JAPAN_TEST_MID);
        $api->shouldNotReceive('approveCbtPayment');
        $this->app->instance(KgInicisApiService::class, $api);

        $cases = [
            'approve' => ['sid' => 'SID-PP-1', 'resultCode' => 'OK'],
            'user_cancel' => ['sid' => 'SID-PP-2', 'resultCode' => '2001', 'resultMsg' => 'ユーザーキャンセル'],
            'auth_failed' => ['sid' => 'SID-PP-3', 'resultCode' => 'E100', 'resultMsg' => 'auth error'],
        ];

        foreach ($cases as $label => $query) {
            [$payment] = $this->inProgress();

            $response = $this->get('/plugins/sirsoft-pay_kginicis/payment/cbt/callback?'.http_build_query(['oid' => $payment->payment_number] + $query));

            $response->assertRedirect();
            $location = (string) $response->headers->get('Location');
            $this->assertStringContainsString('pp_result=failed', $location, "CBT {$label}");
            $this->assertStringContainsString('error=cbt_not_supported', $location, "CBT {$label}");
            $this->assertSame(PersonalPaymentStatusEnum::PENDING, $payment->fresh()->status, "CBT {$label}");
        }
    }
}
