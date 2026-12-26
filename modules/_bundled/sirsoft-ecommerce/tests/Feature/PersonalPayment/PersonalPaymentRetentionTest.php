<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Privacy\PersonalPaymentRetentionHandler;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 보유기간(S22) — 처리 중 환불이 있으면 가리지 않고, 가릴 때 현금영수증 식별번호까지 지운다
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentRetentionTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    /**
     * 설정·보유기간 5년을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        $settings = app(EcommerceSettingsService::class);
        $retention = $settings->getSettings('privacy_retention');
        $retention['enabled'] = true;
        $retention['retention_years'] = 5;
        $settings->saveSettings(['privacy_retention' => $retention]);
    }

    /**
     * 6년 전에 결제 완료·부분 환불로 종결된 건을 만듭니다. (현금영수증 신청·발급 포함)
     *
     * @param  PersonalPaymentStatusEnum  $status  상태
     * @return PersonalPayment 개인결제
     */
    private function oldPaid(PersonalPaymentStatusEnum $status = PersonalPaymentStatusEnum::PAID): PersonalPayment
    {
        [$payment] = $this->makePersonalPayment(['recipient_email' => 'old930@example.com']);
        $transaction = PersonalPaymentTransaction::create([
            'personal_payment_id' => $payment->id, 'payment_method' => 'bank', 'pg_provider' => $this->pg,
            'status' => PersonalPaymentTransactionStatusEnum::PAID, 'amount' => 5000, 'pg_amount' => 5000, 'paid_at' => now()->subYears(6),
            'depositor_name' => '홍길동',
            'cash_receipt_request' => ['type' => 'income', 'identifier_type' => 'phone', 'identifier_masked' => '*******5678', 'identifier_encrypted' => encrypt('01012345678')],
        ]);
        PersonalPaymentCashReceipt::create([
            'personal_payment_id' => $payment->id, 'transaction_id' => $transaction->id, 'provider' => 'testcr', 'receipt_key' => 'RK-'.$payment->id,
            'transaction_type' => 'issue', 'receipt_type' => 'income', 'amount' => 5000, 'identifier_masked' => '*******5678',
            'issue_status' => 'COMPLETED', 'issued_at' => now()->subYears(6),
        ]);
        $payment->forceFill(['status' => $status, 'paid_amount' => 5000, 'paid_at' => now()->subYears(6)])->save();
        PersonalPayment::whereKey($payment->id)->update(['updated_at' => now()->subYears(6)]);

        return $payment->fresh();
    }

    /**
     * 처리 중(pending) 환불이 있는 건은 기간이 지나도 가리지 않는다 — 환불이 끝나면 다음 회차에 가린다 (S22)
     *
     * @scenario retention=pending_refund_kept
     *
     * @effects retention_skips_pending_refund
     *
     * @return void 반환값 없음
     */
    public function test_pending_refund_is_not_masked(): void
    {
        $payment = $this->oldPaid(PersonalPaymentStatusEnum::PARTIAL_REFUNDED);
        $refund = PersonalPaymentRefund::create([
            'personal_payment_id' => $payment->id, 'refund_number' => 'RF-PP930-'.$payment->id, 'amount' => 1000, 'pg_amount' => 1000,
            'method' => 'manual_transfer', 'status' => 'pending', 'refund_bank_account' => '111-222', 'refund_bank_holder' => '홍길동',
        ]);
        $handler = app(PersonalPaymentRetentionHandler::class);

        $this->assertSame(0, $handler->preview());
        $this->assertSame(0, $handler->process(false)['count']);
        $this->assertSame('홍길동', $payment->fresh()->recipient_name);
        $this->assertSame('111-222', $refund->fresh()->refund_bank_account);

        // 환불이 끝나면 가림 대상이 된다
        $refund->forceFill(['status' => 'completed', 'refunded_at' => now()->subYears(6)])->save();
        $this->assertSame(1, $handler->preview());
        $this->assertSame(1, $handler->process(false)['count']);
        $this->assertSame('***', $payment->fresh()->recipient_name);
        $this->assertNull($refund->fresh()->refund_bank_account);
    }

    /**
     * 가릴 때 현금영수증 식별번호(발급 행의 가린 번호·거래의 신청 원문)까지 지운다 (S22)
     *
     * @scenario retention=cash_receipt_identifier
     *
     * @effects retention_masks_cash_receipt_identifier
     *
     * @return void 반환값 없음
     */
    public function test_cash_receipt_identifier_is_masked(): void
    {
        $payment = $this->oldPaid();

        $this->assertSame(1, app(PersonalPaymentRetentionHandler::class)->process(false)['count']);

        $receipt = PersonalPaymentCashReceipt::where('personal_payment_id', $payment->id)->firstOrFail();
        $this->assertNull($receipt->identifier_masked);
        $transaction = PersonalPaymentTransaction::where('personal_payment_id', $payment->id)->firstOrFail();
        $this->assertNull($transaction->cash_receipt_request);
        $this->assertNull($transaction->depositor_name);
        $fresh = $payment->fresh();
        $this->assertSame('***', $fresh->recipient_name);
        $this->assertSame('', (string) $fresh->recipient_phone);
        $this->assertNull($fresh->recipient_email);
        $this->assertSame('RK-'.$payment->id, $receipt->receipt_key, '영수증 키(세무 대조)는 남긴다');
    }
}
