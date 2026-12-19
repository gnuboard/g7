<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentGatewayBridge;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\PaymentLookup;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderPayment;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Plugins\Sirsoft\PayNhnkcp\Concerns\DescribesKcpFailure;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpResultUnknownException;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;

class PaymentRefundListener implements HookListenerInterface
{
    use DescribesKcpFailure;

    /** 보낸 뒤 결과를 단정할 수 없는 환불의 오류 코드 — 이커머스 실패 로그의 error_code 로 남는다 */
    private const PG_RESULT_UNKNOWN = 'PG_RESULT_UNKNOWN';

    private const PG_PROVIDER_ID = 'nhnkcp';

    /**
     * 이커머스 결제 조회 계약을 주입받습니다.
     *
     * @param  PaymentLookup  $payments  이커머스 결제 조회 계약 (결제 판정 값, 과세 분리 금액)
     */
    public function __construct(
        private readonly PaymentLookup $payments,
    ) {}

    /**
     * 구독할 훅 매핑 반환
     *
     * @return array<string, array<string, mixed>> 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.payment.refund' => [
                'method' => 'processRefund',
                'type' => 'filter',
                'priority' => 10,
            ],
            // 부분취소 지원 여부 선언(P-D7) — 결제사가 거절할 부분취소를 접수 단계에서 먼저 알린다.
            'sirsoft-ecommerce.payment.supports_partial_cancel' => [
                'method' => 'supportsPartialCancel',
                'type' => 'filter',
                'priority' => 10,
            ],
            // 입금 전에 취소된 주문의 가상계좌 발급 취소(P-D1) — 이커머스가 취소 커밋 뒤 부른다.
            'sirsoft-ecommerce.payment.close_vbank' => [
                'method' => 'closeVbank',
                'type' => 'filter',
                'priority' => 10,
            ],
        ];
    }

    /**
     * 기본 핸들러 (미사용 — 개별 메서드에서 처리)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 이 결제가 부분취소를 지원하는지 판정합니다. (P-D7)
     *
     * NHN KCP 공개 문서(developer.kcp.co.kr guide/mobile-payment·reference/escrow·guide/account)의 제약:
     * - 휴대폰 결제는 결제한 달에만 취소된다 — 한국 시간으로 달이 바뀐 결제는 false(토스와 같은 판정).
     * - 에스크로 결제는 구매확인 전 부분취소 금액 필드가 없어 일반 부분취소를 막는다.
     * - 입금된 가상계좌는 이 플러그인이 자동 환불하지 않는다(`processRefund` 참고) — 부분취소도 막는다.
     *
     * @param  bool  $supported  현재까지의 판정
     * @param  OrderPayment|null  $payment  결제행
     * @return bool 부분취소 지원 여부
     */
    public function supportsPartialCancel(bool $supported, $payment = null): bool
    {
        if (! $supported || ! $payment instanceof OrderPayment || $payment->pg_provider !== self::PG_PROVIDER_ID) {
            return $supported;
        }

        if ((bool) $payment->is_escrow || $this->isSettledVirtualAccount($payment)) {
            return false;
        }

        $method = $payment->payment_method instanceof \BackedEnum ? $payment->payment_method->value : (string) $payment->payment_method;
        if ($method === 'phone' && $payment->paid_at !== null) {
            // 휴대폰 결제 환불의 「같은 달」은 PG·통신사 정산 월 규칙이라 한국 시간으로 판정한다(D4).
            // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
            return $payment->paid_at->copy()->timezone('Asia/Seoul')->format('Y-m')
                // audit:allow datetime-display-user-timezone reason: PG·통신사 정산 월 — Asia/Seoul 고정(D4)
                === now()->copy()->timezone('Asia/Seoul')->format('Y-m');
        }

        return true;
    }

    /**
     * 입금이 끝난 가상계좌 결제인지 판정합니다.
     *
     * 코어는 환불 훅 전에 결제 상태를 바꾸므로 입금 여부는 `paid_at`(입금 확인 시 기록)으로 본다.
     *
     * @param  OrderPayment  $payment  결제행
     * @return bool 입금된 가상계좌면 true
     */
    private function isSettledVirtualAccount(OrderPayment $payment): bool
    {
        return ($this->payments->describePayment($payment)->isVirtualAccount || $payment->vbank_number !== null) && $payment->paid_at !== null;
    }

    /**
     * 복합과세(TG03) 승인 결제의 부분취소 과세 분리 금액을 계산합니다. (P-D8)
     *
     * 환불 기록에 취소 전후 세금 값이 있으면 그 차이가 이번에 취소한 상품의 과세 구성이다. 주문 세금 컬럼은 환불 훅 전에
     * 잔여값으로 줄어 있어, 그 값으로 나누면 과세 상품 취소가 비과세로 나간다. 차이를 구할 수 없을 때만 주문의
     * 비과세:과세 비율로 나눈다. 세 금액의 합은 취소 금액과 같다.
     *
     * @param  Order  $order  주문
     * @param  OrderPayment  $payment  대상 결제 정보 (승인 때 남긴 과세 구분을 읽는다)
     * @param  int  $cancelAmt  이번 부분취소 금액
     * @param  OrderRefund|null  $refund  이번 환불 기록
     * @return array<string, string> {tax_flag, mod_tax_mny, mod_vat_mny, mod_free_mny} (복합과세가 아니면 빈 배열)
     */
    private function buildPartialTaxFields(Order $order, OrderPayment $payment, int $cancelAmt, ?OrderRefund $refund = null): array
    {
        if ($cancelAmt <= 0) {
            return [];
        }

        $before = $refund?->original_calculation_snapshot;
        $after = $refund?->recalculated_snapshot;
        if (is_array($before) && is_array($after)) {
            if (! $this->wasApprovedAsMixedTax($order, $payment, $before)) {
                return [];
            }

            $taxFree = max(0, $this->snapshotTaxFree($before) - $this->snapshotTaxFree($after));
            $taxable = max(0, $this->snapshotTaxable($before) - $this->snapshotTaxable($after));
            $vatTotal = max(0, (int) round((float) ($before['total_vat_amount'] ?? 0)) - (int) round((float) ($after['total_vat_amount'] ?? 0)));

            if ($taxFree + $taxable > 0) {
                return $this->splitTaxFields($cancelAmt, $taxFree, $taxable, $vatTotal);
            }
        }

        // 승인 때와 같은 분류 — 면세 = 면세 + 영세, 과세 = 영세를 뺀 과세 합계(이커머스 1.3.3).
        // 세 값은 이커머스 계약이 훅이 넘긴 주문(그 값 그대로)으로 계산한다.
        $taxSplit = $this->payments->pgTaxSplit($order);
        $taxFree = (int) round($taxSplit->taxFree);
        if ($taxFree <= 0) {
            return [];
        }

        return $this->splitTaxFields(
            $cancelAmt,
            $taxFree,
            (int) round($taxSplit->taxable),
            (int) round($taxSplit->vat),
        );
    }

    /**
     * 취소 금액을 비과세·과세 합계의 비율로 나누고 과세분의 부가세를 뗍니다.
     *
     * @param  int  $cancelAmt  이번 부분취소 금액
     * @param  int  $taxFree  비과세 합계
     * @param  int  $taxable  과세 합계(부가세 포함)
     * @param  int  $vatTotal  과세 합계의 부가세
     * @return array<string, string> {tax_flag, mod_tax_mny, mod_vat_mny, mod_free_mny}
     */
    private function splitTaxFields(int $cancelAmt, int $taxFree, int $taxable, int $vatTotal): array
    {
        $freeShare = min($cancelAmt, (int) round($cancelAmt * $taxFree / ($taxFree + $taxable)));
        $taxablePart = $cancelAmt - $freeShare;
        $vat = $taxablePart > 0 && $taxable > 0 && $vatTotal > 0
            ? min($taxablePart, (int) round($taxablePart * $vatTotal / $taxable))
            : 0;

        return [
            'tax_flag' => 'TG03',
            'mod_tax_mny' => (string) ($taxablePart - $vat),
            'mod_vat_mny' => (string) $vat,
            'mod_free_mny' => (string) $freeShare,
        ];
    }

    /**
     * 이 결제가 복합과세(TG03)로 승인됐는지 판정합니다.
     *
     * 결제창은 면세분이 있는 주문을 TG03 으로 승인한다. 근거는 승인 때 payment_meta 에 남긴 `kcp_mixed_tax` 다.
     * 그 값이 없는 옛 승인분은 세금 값을 담은 가장 이른 환불 기록의 취소 전 값(이커머스 계약
     * `PaymentLookup::earliestRefundTaxSplit()`)으로 판정해, 면세분을 먼저 모두
     * 취소한 뒤의 회차도 TG03 으로 본다. 교환 차액 환불 기록은 세금 값을 싣지 않으므로 건너뛴다 — 그것을 첫
     * 기록으로 읽으면 면세분이 0 으로 보여 TG03 승인 건의 부분취소가 과세 분리 없이 나간다.
     *
     * @param  Order  $order  주문
     * @param  OrderPayment  $payment  대상 결제 정보 (훅이 넘긴 결제 행 — 속성만 읽는다)
     * @param  array<string, mixed>  $before  이번 환불의 취소 전 세금 값
     * @return bool 복합과세 승인이면 true
     */
    private function wasApprovedAsMixedTax(Order $order, OrderPayment $payment, array $before): bool
    {
        $meta = $payment->payment_meta;
        $recorded = (is_array($meta) ? $meta : [])['kcp_mixed_tax'] ?? null;
        if (is_bool($recorded)) {
            return $recorded;
        }

        // 옛 승인분 — 세금 값을 담은 가장 이른 환불의 취소 전 값(이커머스 결제 조회 계약, 교환 차액 환불 기록은 건너뜀)
        $earliest = $this->payments->earliestRefundTaxSplit($order);
        if ($earliest !== null) {
            return (int) round($earliest->taxFree) > 0;
        }

        return $this->snapshotTaxFree($before) > 0;
    }

    /**
     * 세금 스냅샷의 결제사 면세 금액(면세 + 영세)을 읽습니다.
     *
     * @param  array<string, mixed>  $snapshot  취소 전 또는 취소 후 세금 값
     * @return int 면세 + 영세
     */
    private function snapshotTaxFree(array $snapshot): int
    {
        return (int) round((float) ($snapshot['total_tax_free_amount'] ?? 0) + (float) ($snapshot['total_zero_rated_amount'] ?? 0));
    }

    /**
     * 세금 스냅샷의 결제사 과세 금액(영세를 뺀 과세 합계, 부가세 포함)을 읽습니다.
     *
     * @param  array<string, mixed>  $snapshot  취소 전 또는 취소 후 세금 값
     * @return int 과세 합계(영세 제외)
     */
    private function snapshotTaxable(array $snapshot): int
    {
        return (int) round(max(0.0, (float) ($snapshot['total_tax_amount'] ?? 0) - (float) ($snapshot['total_zero_rated_amount'] ?? 0)));
    }

    /**
     * 자기 결제의 미입금 가상계좌를 발급 취소합니다. (P-D1)
     *
     * KCP 는 입금 전 가상계좌도 전체 취소(`STSC`)로 발급을 취소한다 — 클레임 결제의 발급 취소
     * (`ClaimPaymentApproveListener::cancelIssuedQuietly()`)와 같은 호출이다. 입금 전이라 환불계좌는 싣지 않는다.
     * 에스크로 가상계좌는 STSC 를 받지 않아 에스크로 발급계좌해지(STE5)로 닫는다.
     *
     * @param  array  $result  결과 {handled, success, error_message}
     * @param  Order  $order  취소된 주문
     * @param  OrderPayment  $payment  결제행
     * @param  int  $issuedAmount  발급 금액 (결제 통화 최소 단위)
     * @return array 결과 (자기 결제면 handled=true)
     */
    public function closeVbank(array $result, Order $order, OrderPayment $payment, int $issuedAmount = 0): array
    {
        if ($payment->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $tno = (string) $payment->transaction_id;
        if ($tno === '' || $issuedAmount <= 0) {
            return ['handled' => true, 'success' => false, 'error_message' => $tno === '' ? 'missing_tno' : 'missing_amount'];
        }

        try {
            $apiService = app(NhnKcpApiService::class);
            $this->restorePaymentCredentials($apiService, $payment);

            // 에스크로 가상계좌는 일반 전체취소를 받지 않는다 — 에스크로 발급계좌해지(STE5)로 닫는다.
            if ((bool) $payment->is_escrow) {
                $apiService->closeEscrowAccount($tno, (string) $order->order_number, __('sirsoft-pay_nhnkcp::messages.vbank_close_reason'));
            } else {
                $apiService->cancelPayment($tno, (string) $order->order_number, $issuedAmount, __('sirsoft-pay_nhnkcp::messages.vbank_close_reason'), false, $issuedAmount, null);
            }

            return ['handled' => true, 'success' => true, 'error_message' => null];
        } catch (\Throwable $e) {
            Log::warning('KCP: 가상계좌 발급 취소 실패', [
                'order_id' => $order->id,
                'tno' => $tno,
                'error' => $e->getMessage(),
            ]);

            return ['handled' => true, 'success' => false, 'error_message' => $e->getMessage()];
        }
    }

    /**
     * 환불 처리 훅 핸들러 (sirsoft-ecommerce.payment.refund 필터)
     *
     * KCP 결제 건 (pg_provider=nhnkcp) 만 처리. before_cancel/after_cancel
     * 액션 훅을 발행하여 외부 확장 지점 제공.
     *
     * @param  array  $result  이전 필터 누적 결과
     * @param  Order  $order  대상 주문
     * @param  OrderPayment  $payment  대상 결제 정보
     * @param  float  $refundAmount  환불 금액
     * @param  string|null  $reason  환불 사유 (없으면 기본 메시지)
     * @param  OrderRefund|null  $refund  이번 환불 기록 (복합과세 과세 분리의 근거)
     * @return array success / error_code / error_message / transaction_id
     */
    public function processRefund(
        array $result,
        Order $order,
        OrderPayment $payment,
        float $refundAmount,
        ?string $reason = null,
        ?OrderRefund $refund = null,
    ): array {
        if ($payment->pg_provider !== self::PG_PROVIDER_ID) {
            return $result;
        }

        $tno = $payment->transaction_id;
        if (! $tno) {
            return [
                'success' => false,
                'handled' => true,
                'error_code' => 'MISSING_TNO',
                'error_message' => __('sirsoft-pay_nhnkcp::messages.refund.missing_tid'),
                'transaction_id' => null,
            ];
        }

        // 입금된 가상계좌 환불(P-D9): 이 플러그인이 싣던 환불계좌 필드는 공개 사양 어디와도 맞지 않고, 전체취소(STSC)는
        // 입금된 가상계좌를 환불하지 않는다. 결제사로 보내지 않고 계좌 환불로 처리하라고 돌려준다(NICE 와 같은 방식).
        if ($this->isSettledVirtualAccount($payment)) {
            return [
                'success' => false,
                'handled' => true,
                'error_code' => 'VBANK_REQUIRES_BANK_TRANSFER',
                'error_message' => __('sirsoft-pay_nhnkcp::messages.refund.vbank_requires_bank_transfer'),
                'transaction_id' => null,
            ];
        }

        try {
            $lock = Cache::lock('nhnkcp:refund:'.$payment->id, RestKcpTransport::LOCK_TTL_SECONDS);
            if (! $lock->get()) {
                return [
                    'success' => false,
                    'handled' => true,
                    'error_code' => 'REFUND_IN_PROGRESS',
                    'error_message' => __('sirsoft-pay_nhnkcp::messages.refund.in_progress'),
                    'transaction_id' => null,
                ];
            }

            try {
                $apiService = app(NhnKcpApiService::class);
                $this->restorePaymentCredentials($apiService, $payment);

                $cancelMsg = $reason ?? __('sirsoft-pay_nhnkcp::messages.refund.default_reason');
                // 결제 통화 실환불액을 최소 단위로 반올림한다(P-D10) — 잘라 내면 소수 환산 주문에서 1원 적게 돌려준다(토스와 같은 규칙).
                $cancelAmt = (int) round($refundAmount);
                $ordrIdxx = (string) $order->order_number;

                // $refundAmount 는 코어가 결제 통화(order_currency)로 환산해 전달한 실환불액이다.
                // 누적 취소액도 결제 통화 기준(mc_cancelled_amount[order_currency])으로 맞춰야
                // base≠결제통화 주문에서 부분취소 판정·총액이 어긋나 PG 실환불이 잘못 전송되지 않는다.
                $paidAmount = (int) $payment->paid_amount_local;
                $cumulativeCancelled = (int) round((float) $this->cancelledLocalAmount($payment));
                $previousCancelled = max(0, $cumulativeCancelled - $cancelAmt);
                $totalAmt = max($cancelAmt, $paidAmount - $previousCancelled);
                $isPartial = $previousCancelled > 0 || $cancelAmt < $paidAmount;

                // 에스크로 거래는 상태변경으로 취소한다 — 배송 전 STE2, 배송 등록 뒤 STE3→STE4(KCP 「에스크로 상태변경」).
                // 부분취소는 supportsPartialCancel 이 막지만, 그래도 들어오면 보내지 않는다(전액 취소만 있다).
                if ((bool) $payment->is_escrow) {
                    if ($isPartial) {
                        return [
                            'success' => false,
                            'handled' => true,
                            'error_code' => 'ESCROW_PARTIAL_NOT_SUPPORTED',
                            'error_message' => __('sirsoft-pay_nhnkcp::messages.refund.escrow_partial_not_supported'),
                            'transaction_id' => null,
                        ];
                    }

                    $response = $apiService->cancelEscrow(
                        $tno,
                        $ordrIdxx,
                        $cancelMsg,
                        filled(($payment->payment_meta ?? [])['escrow_delivery']['registered_at'] ?? null),
                    );

                    Log::info('KCP: escrow refund success', [
                        'order_id' => $order->id,
                        'tno' => $tno,
                        'cancel_amt' => $cancelAmt,
                    ]);

                    return [
                        'success' => true,
                        'handled' => true,
                        'error_code' => null,
                        'error_message' => null,
                        'transaction_id' => (string) ($response['tno'] ?? $tno),
                    ];
                }

                $response = $apiService->cancelPayment(
                    $tno,
                    $ordrIdxx,
                    $cancelAmt,
                    $cancelMsg,
                    $isPartial,
                    $totalAmt,
                    // 입금된 가상계좌는 위에서 돌려보냈다 — 여기 오는 결제는 환불계좌가 필요 없다.
                    null,
                    $isPartial ? $this->buildPartialTaxFields($order, $payment, $cancelAmt, $refund) : [],
                );

                Log::info('KCP: refund success', [
                    'order_id' => $order->id,
                    'tno' => $tno,
                    'cancel_amt' => $cancelAmt,
                ]);

                return [
                    'success' => true,
                    'handled' => true,
                    'error_code' => null,
                    'error_message' => null,
                    // 부분취소 응답의 tno 는 원거래 번호다 — 회차는 부분취소 일련번호(mod_pcan_seq_no)로만 구분된다(P-D11).
                    'transaction_id' => $this->refundTransactionId($response, (string) $tno, $isPartial),
                ];
            } finally {
                $lock->release();
            }
        } catch (\Exception $e) {
            Log::error('KCP: refund failed', [
                'order_id' => $order->id,
                'tno' => $tno,
                'cancel_amt' => (int) round($refundAmount),
                'error' => $e->getMessage(),
            ]);

            if ($e instanceof KcpResultUnknownException) {
                $this->recordRefundResultUnknown($order, (int) round($refundAmount), $refund);
            }

            return [
                'success' => false,
                'handled' => true,
                // 보낸 뒤 결과를 단정할 수 없으면(시간 초과·응답 대조 불일치) 일반 실패와 다른 코드로 알린다 —
                // 이커머스는 실패로 롤백하고, 이 코드는 그 실패 로그(error_code)에 남는다.
                'error_code' => $e instanceof KcpResultUnknownException ? self::PG_RESULT_UNKNOWN : 'PG_API_ERROR',
                // 이 사유는 쇼핑몰이 관리자 응답의 「PG 환불 처리에 실패했습니다. (…)」 안내에 끼운다(회원·비회원 면은
                // 쇼핑몰이 일반 문구로 바꾼다) — 거절·결과 불명·보내지 않음 사유만 그대로 싣고 통신·내부 오류 원문은 위 로그에만 남긴다.
                'error_message' => $this->kcpFailureReason($e, 'refund.pg_failed'),
                'transaction_id' => null,
            ];
        }
    }

    /**
     * KCP 취소 결과를 알 수 없게 끝난 환불의 흔적을 결제 정보에 남깁니다.
     *
     * 이 필터는 이커머스 환불 트랜잭션 안에서 불리고, 실패를 돌려주면 그 트랜잭션은 롤백된다. 그래서 기록은 열린
     * 트랜잭션이 모두 끝난 뒤에 쓴다 — 안에서 쓰면 함께 지워진다. 관리자 주문 상세의 KCP 거래
     * 정보가 이 값으로 「KCP 상점관리자에서 확인」 안내를 띄운다. 다시 환불해도 KCP 가 남은 금액(`rem_mny`) 대조·이미
     * 취소된 거래 거절로 이중 취소를 막으므로, 남는 위험은 장부가 KCP 와 어긋나는 것이다.
     *
     * @param  Order  $order  주문
     * @param  int  $amount  요청한 취소 금액
     * @param  OrderRefund|null  $refund  이번 환불 기록
     * @return void 반환값 없음
     */
    private function recordRefundResultUnknown(Order $order, int $amount, ?OrderRefund $refund): void
    {
        $record = [
            // audit:allow datetime-display-user-timezone reason: ISO8601(오프셋 포함) 기계값 — 표시는 관리자 조회가 보는 사람 시간대로 바꾼다
            'at' => now()->toIso8601String(),
            'amount' => $amount,
            'refund_number' => $refund?->refund_number,
        ];

        Log::critical('KCP: refund result unknown — reconcile in the KCP admin before refunding again', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
        ] + $record);

        $orderNumber = (string) $order->order_number;
        $write = function () use ($orderNumber, $record, $order): void {
            try {
                // 이커머스 결제 계약이 잠금 아래 최신 결제 meta 에 병합한다(롤백 뒤 남은 값 기준, 다른 meta 키는 그대로)
                app(PaymentGatewayBridge::class)->mergePaymentMeta($orderNumber, self::PG_PROVIDER_ID, [
                    'kcp_refund_result_unknown' => $record,
                ]);
            } catch (\Throwable $markerFailure) {
                Log::error('KCP: failed to record refund result unknown', [
                    'order_id' => $order->id,
                    'error' => $markerFailure->getMessage(),
                ]);
            }
        };

        $this->writeAfterTransactions($write);
    }

    /**
     * 열린 트랜잭션이 모두 끝난 뒤 한 번 씁니다. (롤백이든 커밋이든)
     *
     * 롤백 뒤 콜백은 그 트랜잭션을 연 바깥 트랜잭션 안에서 돈다 — 자동 전이처럼 트랜잭션이 겹쳐 있으면 바깥이 다시
     * 롤백하며 기록을 지운다. 그래서 끝날 때마다 다시 미루고, 남은 트랜잭션이 없으면 `afterCommit` 이 즉시 실행한다.
     *
     * @param  callable(): void  $write  쓰기
     * @return void 반환값 없음
     */
    private function writeAfterTransactions(callable $write): void
    {
        $done = false;
        $once = function () use (&$done, $write): void {
            if (! $done) {
                $done = true;
                $write();
            }
        };
        $defer = function () use (&$defer, $once): void {
            DB::afterRollBack($defer);
            DB::afterCommit($once);
        };

        $defer();
    }

    /**
     * 환불 결과에 남길 거래 ID 를 정합니다.
     *
     * @param  array  $response  KCP 취소 응답
     * @param  string  $tno  원거래 번호
     * @param  bool  $isPartial  부분취소 여부
     * @return string 거래 ID (부분취소면 `{tno}-{mod_pcan_seq_no}`)
     */
    private function refundTransactionId(array $response, string $tno, bool $isPartial): string
    {
        $responseTno = (string) ($response['tno'] ?? $tno);
        $seq = trim((string) ($response['mod_pcan_seq_no'] ?? ''));

        return $isPartial && $seq !== '' ? $responseTno.'-'.$seq : $responseTno;
    }

    /**
     * 결제 시점의 사이트 자격증명으로 API 서비스를 맞춥니다.
     *
     * @param  NhnKcpApiService  $apiService  KCP API 서비스
     * @param  OrderPayment  $payment  결제행
     * @return void 반환값 없음
     */
    private function restorePaymentCredentials(NhnKcpApiService $apiService, OrderPayment $payment): void
    {
        $meta = $payment->payment_meta ?? [];
        if (! array_key_exists('is_test_mode', $meta) || empty($meta['site_cd'])) {
            return;
        }

        $apiService->useStoredCredentials((bool) $meta['is_test_mode'], (string) $meta['site_cd']);
    }

    /**
     * 결제 통화(order_currency) 기준 누적 취소액을 반환합니다.
     *
     * 코어가 결제 통화로 누적한 mc_cancelled_amount[order_currency] 를 우선 사용하고,
     * 없으면(레거시 결제) base 누적 cancelled_amount 로 폴백합니다.
     *
     * @param  OrderPayment  $payment  결제 레코드
     * @return float 결제 통화 기준 누적 취소액
     */
    private function cancelledLocalAmount(OrderPayment $payment): float
    {
        $currency = $payment->currency;
        $mc = $payment->mc_cancelled_amount ?? [];

        if ($currency !== null && isset($mc[$currency])) {
            return (float) $mc[$currency];
        }

        return (float) $payment->cancelled_amount;
    }
}
