<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Admin;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentMethodEnum;
use Modules\Sirsoft\Ecommerce\Models\ClaimPayment;
use Modules\Sirsoft\Ecommerce\Services\ClaimPaymentService;
use Modules\Sirsoft\Ecommerce\Services\OrderReturnService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 추가결제 환급 결과 불명 처리 API — `POST admin/claim-payments/{paymentNumber}/resolve-refund-result` (B2-2)
 *
 * PG 가 환급 결과를 알려 주지 않은 결제 건은 어떤 경로의 환급도 PG 를 다시 부르지 않는다. 운영자가 PG 관리 화면에서
 * 확인한 뒤 이 API 로 「장부만 확정」(시도 금액을 환급으로 기록) 또는 「다시 환불」(표식만 지움)을 고른다.
 *
 * 시나리오 매니페스트: `tests/scenarios/claim-refund-pg-result-unknown.yaml`
 */
class ClaimPaymentRefundResultResolutionTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;

    /**
     * 환불 실행 권한 관리자
     */
    protected User $admin;

    /**
     * 통화·사유와 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setupTestCurrencySettings();
        $this->seedClaimReasons();
        $this->admin = $this->createAdminUser([
            'sirsoft-ecommerce.claims.read',
            'sirsoft-ecommerce.claims.execute-refund',
        ]);
    }

    /**
     * 테스트 통화 설정을 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->clearTestCurrencySettings();
        parent::tearDown();
    }

    /**
     * 카드로 결제를 마치고 환급 결과 불명 표식이 남은 추가결제 건을 만듭니다.
     *
     * @return ClaimPayment 결제 건
     */
    private function unknownRefundPayment(): ClaimPayment
    {
        $this->registerTestPgProvider();
        $this->fakeClaimPaymentApprove(true);
        $order = $this->deliveredClaimOrder();
        $return = app(OrderReturnService::class)->requestReturn($order, [
            'items' => [['order_option_id' => $order->options->first()->id, 'quantity' => 1]],
            'reason_code' => 'changed_mind',
            'charge_method' => ClaimChargeMethodEnum::PAY_ON_REQUEST,
            'requested_by' => $order->user_id,
        ]);
        $service = app(ClaimPaymentService::class);
        $payment = $service->initiateForRequest($return, PaymentMethodEnum::CARD->value);
        $service->approvePgPayment($payment, []);

        $paid = $payment->fresh();
        $paid->forceFill([
            'pg_error_code' => 'PG_RESULT_UNKNOWN',
            'raw_response' => ['refund_result_unknown' => ['amount' => (float) $paid->getTotalAmount()]],
        ])->save();

        return $paid->fresh();
    }

    /**
     * 「장부만 확정」은 시도 금액을 환급으로 기록하고 표식을 지운다. 두 값 밖·표식 없는 건·권한 없는 관리자는 거절한다.
     *
     * @scenario case=claim_payment_resolution
     *
     * @effects claim_payment_refund_result_unknown_resolution
     *
     * @return void 반환값 없음
     */
    public function test_operator_resolves_an_unknown_claim_payment_refund(): void
    {
        $payment = $this->unknownRefundPayment();
        $url = "/api/modules/sirsoft-ecommerce/admin/claim-payments/{$payment->payment_number}/resolve-refund-result";

        $this->actingAs($this->admin)->postJson($url, ['resolution' => 'maybe'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('resolution');

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.claims.read']))
            ->postJson($url, ['resolution' => 'settled'])
            ->assertStatus(403);

        $this->actingAs($this->admin)->postJson($url, ['resolution' => 'settled'])
            ->assertStatus(200)
            ->assertJsonPath('data.claim_payment.pg_error_code', null);

        $fresh = $payment->fresh();
        $this->assertSame(ClaimPaymentStatusEnum::REFUNDED, $fresh->payment_status);
        $this->assertSame((float) $payment->getTotalAmount(), (float) $fresh->refunded_amount);

        $this->actingAs($this->admin)->postJson($url, ['resolution' => 'settled'])
            ->assertStatus(422)
            ->assertJsonPath('message', __('sirsoft-ecommerce::exceptions.claim_payment_refund_result_not_unknown'));

        $this->actingAs($this->admin)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/claim-payments/CP-NO-SUCH/resolve-refund-result', ['resolution' => 'settled'])
            ->assertStatus(404);
    }
}
