<?php

namespace Plugins\Sirsoft\Tosspayments\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Plugins\Sirsoft\Tosspayments\Listeners\RegisterCashReceiptProviderListener;
use Plugins\Sirsoft\Tosspayments\Tests\PluginTestCase;

/**
 * 개인결제(PP 채번) 현금영수증 필터 테스트
 *
 * `personal_payment.cash_receipt_issue`·`cash_receipt_cancel` 이 주문과 같은 발급·취소 본문(토스 API·멱등 키)을 쓰고,
 * orderId 자리에 PP 번호(+회차)를 싣고, 다른 공급자 요청은 그대로 넘기는지 고정한다.
 */
class PersonalPaymentCashReceiptTest extends PluginTestCase
{
    /**
     * 발급 필터 기본 결과 (모듈 PersonalPaymentCashReceiptService 와 같은 모양)
     *
     * @return array<string, mixed> 기본 결과
     */
    private function defaultIssue(): array
    {
        return ['success' => false, 'error_code' => 'NO_PROVIDER_HANDLED', 'error_message' => 'no provider', 'receipt_key' => null, 'receipt_url' => null, 'issue_number' => null, 'raw_response' => null];
    }

    /**
     * 취소 필터 기본 결과
     *
     * @return array<string, mixed> 기본 결과
     */
    private function defaultCancel(): array
    {
        return ['success' => false, 'error_code' => 'NO_PROVIDER_HANDLED', 'error_message' => 'no provider', 'receipt_key' => null, 'raw_response' => null];
    }

    /**
     * 모듈이 넘기는 발급 페이로드 (order_number 자리에 PP 번호)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  int  $sequence  발급 회차
     * @return array<string, mixed> 페이로드
     */
    private function payload(PersonalPayment $payment, int $sequence = 1): array
    {
        return [
            'type' => 'income', 'identifier' => '01012345678', 'identifier_type' => 'phone', 'amount' => 5000, 'tax_free_amount' => 0,
            'order_name' => '개인결제', 'order_number' => $payment->payment_number, 'issue_sequence' => $sequence,
        ];
    }

    /**
     * 발급 — 토스 발급 API 를 PP 번호 orderId·멱등 키로 부르고 영수증 키·번호·주소를 돌려준다
     *
     * @scenario case=cash_receipt_issue
     *
     * @effects pp_cash_receipt_issue_uses_shared_issue_body
     *
     * @return void 반환값 없음
     */
    public function test_issue_for_personal_payment(): void
    {
        Http::fake(['api.tosspayments.com/v1/cash-receipts' => Http::response(['receiptKey' => 'RK_PP', 'receiptUrl' => 'https://receipt.test/RK_PP', 'issueNumber' => 'NO_1'])]);
        $payment = PersonalPayment::factory()->create();

        $result = (new RegisterCashReceiptProviderListener)->issueForPersonalPayment($this->defaultIssue(), $payment, 'tosspayments', $this->payload($payment, 2));

        $this->assertTrue($result['success']);
        $this->assertSame('RK_PP', $result['receipt_key']);
        $this->assertSame('NO_1', $result['issue_number']);
        $this->assertSame('https://receipt.test/RK_PP', $result['receipt_url']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/cash-receipts')
            && str_starts_with((string) $r['orderId'], $payment->payment_number)
            && (int) $r['amount'] === 5000
            && ($r->header('Idempotency-Key')[0] ?? '') !== '');
    }

    /**
     * 취소 — 토스 취소 API 를 영수증 키로 전액 취소하고, 결과 키는 취소된 영수증의 키다
     *
     * @scenario case=cash_receipt_cancel
     *
     * @effects pp_cash_receipt_cancel_uses_shared_cancel_body
     *
     * @return void 반환값 없음
     */
    public function test_cancel_for_personal_payment(): void
    {
        Http::fake(['api.tosspayments.com/*' => Http::response(['receiptKey' => 'c_RK_PP'])]);
        $payment = PersonalPayment::factory()->create();

        $result = (new RegisterCashReceiptProviderListener)->cancelForPersonalPayment($this->defaultCancel(), $payment, 'tosspayments', 'RK_PP');

        $this->assertTrue($result['success']);
        $this->assertSame('RK_PP', $result['receipt_key']);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/cash-receipts/RK_PP/cancel')
            && ($r->header('Idempotency-Key')[0] ?? null) === 'cr-cancel-RK_PP'
            && ! array_key_exists('amount', $r->data()));
    }

    /**
     * 다른 공급자의 발급·취소 요청은 손대지 않고 넘긴다
     *
     * @scenario case=cash_receipt_other_provider
     *
     * @effects pp_cash_receipt_other_provider_passes_through
     *
     * @return void 반환값 없음
     */
    public function test_other_provider_passes_through(): void
    {
        Http::fake();
        $payment = PersonalPayment::factory()->create();
        $listener = new RegisterCashReceiptProviderListener;

        $this->assertSame($this->defaultIssue(), $listener->issueForPersonalPayment($this->defaultIssue(), $payment, 'kginicis', $this->payload($payment)));
        $this->assertSame($this->defaultCancel(), $listener->cancelForPersonalPayment($this->defaultCancel(), $payment, 'kginicis', 'RK_PP'));
        Http::assertNothingSent();
    }

    /**
     * 구독 — 개인결제 현금영수증 필터 2개를 filter 로 건다
     *
     * @effects pp_cash_receipt_filters_subscribed
     *
     * @return void 반환값 없음
     */
    public function test_subscribes_personal_payment_cash_receipt_filters(): void
    {
        $hooks = RegisterCashReceiptProviderListener::getSubscribedHooks();

        $this->assertSame('issueForPersonalPayment', $hooks['sirsoft-ecommerce.personal_payment.cash_receipt_issue']['method']);
        $this->assertSame('cancelForPersonalPayment', $hooks['sirsoft-ecommerce.personal_payment.cash_receipt_cancel']['method']);
    }
}
