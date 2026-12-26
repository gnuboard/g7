<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Tests\Feature\Listeners;

use App\Services\PluginSettingsService;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Plugins\Sirsoft\PayKginicis\Listeners\PersonalPaymentListener;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;
use Plugins\Sirsoft\PayKginicis\Tests\PluginTestCase;

/**
 * 개인결제(PP) 환불 리스너 테스트 (`personal_payment.refund`)
 *
 * 결제 시도의 PG 몫 기준으로 전액(`/v2/pg/refund`, 금액 없음)·부분(`/v2/pg/partialRefund`, price·confirmPrice)을 가르고,
 * 다른 PG 시도는 넘기며, 실패 사유는 결제대행사 거절만 싣고 통신 오류 원문은 싣지 않는지 검증한다.
 */
class PersonalPaymentRefundListenerTest extends PluginTestCase
{
    /**
     * KG 테스트 자격증명을 주입합니다. (취소 API 해시에 INIAPI 키가 필요하다)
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
     * 결제 완료된 이니시스 개인결제와 그 거래를 만듭니다.
     *
     * @param  string  $provider  PG 식별자
     * @return array{0: PersonalPayment, 1: PersonalPaymentTransaction} [개인결제, 결제 완료 거래]
     */
    private function paid(string $provider = 'kginicis'): array
    {
        $payment = PersonalPayment::factory()->paid()->create(['amount' => 5000]);
        $tx = PersonalPaymentTransaction::factory()->paid()->create([
            'personal_payment_id' => $payment->id,
            'payment_method' => 'card',
            'pg_provider' => $provider,
            'amount' => 5000,
            'pg_amount' => 5000,
            'transaction_id' => 'StdpayCARDINIpayTest20261220000000001',
            'raw_response' => ['payMethod' => 'Card', 'mid' => 'INIpayTest'],
        ]);

        return [$payment, $tx];
    }

    /**
     * 다른 PG 시도는 앞선 결과를 그대로 넘긴다
     *
     * @scenario refund=other_provider
     *
     * @effects pp_refund_other_provider_passthrough
     *
     * @return void 반환값 없음
     */
    public function test_other_provider_passes_through(): void
    {
        Http::fake();
        [$payment, $tx] = $this->paid('tosspayments');
        $prior = ['handled' => false, 'success' => false];

        $this->assertSame($prior, app(PersonalPaymentListener::class)->processRefund($prior, $payment, $tx, 5000, null, 'RF1'));
        Http::assertNothingSent();
    }

    /**
     * PG 몫 전액 환불은 금액 없는 전액 취소(`/v2/pg/refund`)로 나간다
     *
     * @scenario refund=full
     *
     * @effects pp_refund_full_uses_refund_endpoint
     *
     * @return void 반환값 없음
     */
    public function test_full_refund_calls_refund_endpoint_without_price(): void
    {
        Http::fake(['*/v2/pg/refund' => Http::response(['resultCode' => '00', 'resultMsg' => '정상', 'tid' => 'REFUND-TID-1'], 200)]);
        [$payment, $tx] = $this->paid();

        $result = app(PersonalPaymentListener::class)->processRefund([], $payment, $tx, 5000, '고객 요청', 'RF1');

        $this->assertTrue($result['handled']);
        $this->assertTrue($result['success']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/pg/refund')
            && $request->data()['type'] === 'refund'
            && ($request->data()['data']['tid'] ?? null) === 'StdpayCARDINIpayTest20261220000000001'
            && ! array_key_exists('price', $request->data()['data']));
    }

    /**
     * PG 몫보다 작은 환불은 부분 취소(`/v2/pg/partialRefund`)로 나가고 남는 금액(confirmPrice)을 싣는다
     *
     * @scenario refund=partial
     *
     * @effects pp_refund_partial_uses_partial_endpoint
     *
     * @return void 반환값 없음
     */
    public function test_partial_refund_calls_partial_endpoint_with_confirm_price(): void
    {
        Http::fake(['*/v2/pg/partialRefund' => Http::response(['resultCode' => '00', 'resultMsg' => '정상', 'prtcTid' => 'PRTC-1'], 200)]);
        [$payment, $tx] = $this->paid();

        $result = app(PersonalPaymentListener::class)->processRefund([], $payment, $tx, 2000, null, 'RF2');

        $this->assertTrue($result['success']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/pg/partialRefund')
            && $request->data()['type'] === 'partialRefund'
            && ($request->data()['data']['price'] ?? null) === '2000'
            && ($request->data()['data']['confirmPrice'] ?? null) === '3000');
    }

    /**
     * 결제대행사 거절은 그 사유를, 통신 오류는 원문 대신 일반 문구를 싣는다
     *
     * @scenario refund=pg_failure
     *
     * @effects pp_refund_failure_reason_hides_transport_error
     *
     * @return void 반환값 없음
     */
    public function test_failure_reason_carries_only_pg_rejection(): void
    {
        config(['app.debug' => false]);
        Http::fake(['*/v2/pg/refund' => Http::sequence()
            ->push(['resultCode' => '01', 'resultMsg' => '취소 가능 기간이 지났습니다'], 200)
            ->push('upstream down', 500)]);
        [$payment, $tx] = $this->paid();
        $listener = app(PersonalPaymentListener::class);

        $rejected = $listener->processRefund([], $payment, $tx, 5000, null, 'RF3');
        $this->assertFalse($rejected['success']);
        $this->assertSame('PG_API_ERROR', $rejected['error_code']);
        $this->assertSame('취소 가능 기간이 지났습니다', $rejected['error_message']);

        $transport = $listener->processRefund([], $payment, $tx, 5000, null, 'RF4');
        $this->assertFalse($transport['success']);
        $this->assertStringNotContainsString('HTTP 500', (string) $transport['error_message']);
        $this->assertSame(__('sirsoft-pay_kginicis::messages.refund.pg_failed'), $transport['error_message']);
    }
}
