<?php

namespace Plugins\Sirsoft\PayNicepayments\Tests\Feature\PersonalPayment;

use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\MockInterface;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Plugins\Sirsoft\PayNicepayments\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 가상계좌 입금 통보 기능 테스트
 *
 * 통보에는 서명이 없다 — 주문 경로와 같이 PG 거래 조회로 입금이 확인될 때만 `recordPersonalPaymentDeposit` 으로 넘기고,
 * 확인되지 않으면 FAIL 로 재통보를 받는다. 입금완료(4110) 밖의 통보는 넘기지 않는다.
 */
class PersonalPaymentVbankWebhookTest extends PluginTestCase
{
    private const PP_NUMBER = 'PP20261220000001';

    private const QUERY_URL = 'webapi.nicepay.co.kr/webapi/inquery/trans_status.jsp';

    /**
     * 통보 픽스처
     *
     * @param  array<string, mixed>  $overrides  바꿀 값
     * @return array<string, mixed> 통보 본문
     */
    private function notify(array $overrides = []): array
    {
        return array_merge([
            'PG' => 'nicepay',
            'PayMethod' => 'VBANK',
            'MID' => 'nicepay00m',
            'MOID' => self::PP_NUMBER,
            'TID' => 'nicepay00m03012612200000000077',
            'Amt' => 5000,
            'ResultCode' => '4110',
            'ResultMsg' => '입금완료',
            'AuthDate' => now()->format('YmdHis'),
            'VbankNum' => '1234567890',
            'VbankName' => '국민은행',
            'VbankInputName' => '홍길동',
            'FnCd' => '004',
        ], $overrides);
    }

    /**
     * PP 번호를 개인결제로 판정하는 결제 계약 목
     *
     * @return MockInterface 목
     */
    private function bridge(): MockInterface
    {
        $bridge = Mockery::mock(PaymentGatewayBridge::class);
        $bridge->shouldReceive('isPersonalPaymentNumber')->with(self::PP_NUMBER)->andReturn(true);
        $bridge->shouldNotReceive('findOrderByNumber');
        $this->app->instance(PaymentGatewayBridge::class, $bridge);

        return $bridge;
    }

    /**
     * 거래 조회가 입금(승인)을 확인하면 통보 금액·거래번호·입금자명을 모듈 입금 기록으로 넘긴다
     *
     * @scenario case=notify_deposit_confirmed
     *
     * @effects pp_nice_vbank_notify_records_deposit
     *
     * @return void 반환값 없음
     */
    public function test_confirmed_deposit_is_recorded(): void
    {
        Http::fake([self::QUERY_URL => Http::response(['ResultCode' => '0000', 'TID' => 'nicepay00m03012612200000000077', 'Status' => '0'], 200)]);
        $this->bridge()->shouldReceive('recordPersonalPaymentDeposit')->once()
            ->with(self::PP_NUMBER, 'nicepayments', 5000.0, 'nicepay00m03012612200000000077', '홍길동')
            ->andReturn(true);

        $response = $this->post('/plugins/sirsoft-pay_nicepayments/payment/vbank-notify', $this->notify());

        $response->assertOk();
        $this->assertSame('OK', $response->getContent());
    }

    /**
     * 거래 조회가 입금을 확인하지 못하면(거래 없음) 기록하지 않고 FAIL 로 재통보를 받는다 — 서명 없는 통보만으로 결제 완료가 되지 않는다
     *
     * @scenario case=notify_deposit_unconfirmed
     *
     * @effects pp_nice_vbank_notify_requires_pg_confirmation
     *
     * @return void 반환값 없음
     */
    public function test_unconfirmed_deposit_is_not_recorded(): void
    {
        Http::fake([self::QUERY_URL => Http::response(['ResultCode' => '0000', 'TID' => 'nicepay00m03012612200000000077', 'Status' => '9'], 200)]);
        $this->bridge()->shouldNotReceive('recordPersonalPaymentDeposit');

        $response = $this->post('/plugins/sirsoft-pay_nicepayments/payment/vbank-notify', $this->notify());

        $response->assertOk();
        $this->assertSame('FAIL', $response->getContent());
    }

    /**
     * 입금완료가 아닌 통보(계좌 발급·취소)는 넘기지 않고 PG 도 부르지 않는다
     *
     * @scenario case=notify_other
     *
     * @effects pp_nice_vbank_notify_ignores_non_deposit
     *
     * @return void 반환값 없음
     */
    public function test_non_deposit_notify_is_ignored(): void
    {
        Http::fake();
        $this->bridge()->shouldNotReceive('recordPersonalPaymentDeposit');

        $response = $this->post('/plugins/sirsoft-pay_nicepayments/payment/vbank-notify', $this->notify(['ResultCode' => '4100', 'ResultMsg' => '계좌발급']));

        $response->assertOk();
        $this->assertSame('OK', $response->getContent());
        Http::assertNothingSent();
    }
}
