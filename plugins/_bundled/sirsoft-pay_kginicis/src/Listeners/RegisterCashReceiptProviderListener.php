<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\OrderAccess;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptType;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Plugins\Sirsoft\PayKginicis\Concerns\DescribesRefundFailure;
use Plugins\Sirsoft\PayKginicis\Concerns\SanitizesPgResponse;
use Plugins\Sirsoft\PayKginicis\Services\KgInicisApiService;

/**
 * 현금영수증 발급 프로바이더 리스너
 *
 * 이커머스 모듈의 공용 현금영수증 훅 축(등록/발급/취소)을 구독해 KG이니시스
 * 현금영수증 API 로 위임합니다. PG 결제사와 독립적으로 선택할 수 있으므로
 * 토스로 결제하면서 영수증만 KG로 발급하는 구성도 가능합니다.
 */
class RegisterCashReceiptProviderListener implements HookListenerInterface
{
    use DescribesRefundFailure;
    use SanitizesPgResponse;

    /**
     * 현금영수증 프로바이더 식별자
     */
    private const PROVIDER_ID = 'kginicis';

    /**
     * 발급/취소 PG 응답에서 보존할 필드
     */
    private const RESPONSE_KEYS = [
        'resultCode',
        'resultMsg',
        'tid',
        'TID',
        'authNo',
        'authNumber',
        'authDate',
        'authTime',
        'authPrice',
        'cshrCancelNum',
        'mid',
        'MID',
    ];

    /**
     * RegisterCashReceiptProviderListener 생성자
     *
     * @param  OrderAccess  $orders  이커머스 공개 주문 계약(구매자 연락처 조회)
     */
    public function __construct(
        private readonly OrderAccess $orders,
    ) {}

    /**
     * 구독할 훅 매핑 반환
     *
     * @return array<string, array<string, mixed>> 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.cash_receipt.registered_providers' => [
                'method' => 'registerProvider',
                'type' => 'filter',
                'priority' => 10,
            ],
            'sirsoft-ecommerce.cash_receipt.issue' => [
                'method' => 'issue',
                'type' => 'filter',
                'priority' => 10,
            ],
            'sirsoft-ecommerce.cash_receipt.cancel' => [
                'method' => 'cancel',
                'type' => 'filter',
                'priority' => 10,
            ],
            // 개인결제 현금영수증 — 발급·취소 본문은 주문과 같다
            'sirsoft-ecommerce.personal_payment.cash_receipt_issue' => [
                'method' => 'issueForPersonalPayment',
                'type' => 'filter',
                'priority' => 10,
            ],
            'sirsoft-ecommerce.personal_payment.cash_receipt_cancel' => [
                'method' => 'cancelForPersonalPayment',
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
     * 현금영수증 프로바이더 목록에 KG이니시스를 등록합니다.
     *
     * @param  array  $providers  기존 프로바이더 목록
     * @return array KG이니시스가 추가된 목록
     */
    public function registerProvider(array $providers): array
    {
        $providers[] = [
            'id' => self::PROVIDER_ID,
            'name' => 'KG이니시스',
            'name_key' => 'sirsoft-pay_kginicis::messages.cash_receipt.provider_name',
            'icon' => 'receipt',
            'supports' => [
                CashReceiptType::INCOME->value,
                CashReceiptType::EXPENSE->value,
            ],
        ];

        return $providers;
    }

    /**
     * 현금영수증을 발급합니다.
     *
     * @param  array  $result  이전 필터 누적 결과
     * @param  Order  $order  주문
     * @param  string  $providerId  발급 대상 프로바이더 ID
     * @param  array  $payload  발급 페이로드 (코어가 조립)
     * @return array 발급 결과 {success, error_code, error_message, receipt_key, receipt_url, issue_number, raw_response}
     */
    public function issue(array $result, Order $order, string $providerId, array $payload): array
    {
        if ($providerId !== self::PROVIDER_ID) {
            return $result;
        }

        // 훅이 넘긴 주문 Model 은 읽기 전용이다 — 관계(결제 행, 배송지)를 읽지 않고 공개 계약으로 구매자 연락처를 받는다.
        $buyer = $this->orders->findBuyerContact((string) $order->order_number);

        return $this->requestIssue($payload, [
            'name' => (string) ($buyer?->name ?? ''),
            'email' => (string) ($buyer?->email ?? ''),
            'phone' => (string) ($buyer?->phone ?? ''),
        ], ['order_id' => $order->id]);
    }

    /**
     * 개인결제 현금영수증을 발급합니다. (`personal_payment.cash_receipt_issue` — 구매자는 payload 의 받는 사람 스냅숏)
     *
     * @param  array  $result  이전 필터 누적 결과
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $providerId  프로바이더 ID
     * @param  array  $payload  발급 페이로드
     * @return array 발급 결과
     */
    public function issueForPersonalPayment(array $result, PersonalPayment $payment, string $providerId, array $payload): array
    {
        if ($providerId !== self::PROVIDER_ID) {
            return $result;
        }

        // 이니시스 발급 API 는 구매자 이메일이 필수다(빈 값이면 ER0102) — 휴대폰만 있는 비회원 개인결제는
        // 상점 연락 이메일 → 사이트 관리자 이메일 순으로 채우고, 셋 다 없으면 PG 를 부르지 않고 사유를 돌려준다.
        $buyerEmail = $this->resolvePersonalPaymentBuyerEmail((string) ($payload['buyer_email'] ?? ''));

        if ($buyerEmail === null) {
            Log::warning('KG Inicis: personal payment cash receipt skipped — no buyer email', ['personal_payment' => $payment->payment_number]);

            return [
                'success' => false,
                'error_code' => 'BUYER_EMAIL_REQUIRED',
                'error_message' => __('sirsoft-pay_kginicis::messages.errors.cash_receipt_buyer_email_required'),
                'receipt_key' => null,
                'receipt_url' => null,
                'issue_number' => null,
                'raw_response' => null,
            ];
        }

        return $this->requestIssue($payload, [
            'name' => (string) ($payload['buyer_name'] ?? ''),
            'email' => $buyerEmail,
            'phone' => (string) ($payload['buyer_phone'] ?? ''),
        ], ['personal_payment' => $payment->payment_number]);
    }

    /**
     * 개인결제 현금영수증의 구매자 이메일을 정합니다. (받는 사람 → 상점 연락 이메일 → 사이트 관리자 이메일)
     *
     * @param  string  $recipientEmail  받는 사람 이메일 스냅숏
     * @return string|null 쓸 수 있는 이메일, 없으면 null
     */
    private function resolvePersonalPaymentBuyerEmail(string $recipientEmail): ?string
    {
        foreach ([
            $recipientEmail,
            (string) g7_module_settings('sirsoft-ecommerce', 'basic_info.email', ''),
            (string) g7_core_settings('general.admin_email', ''),
        ] as $candidate) {
            $candidate = trim($candidate);

            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * 현금영수증 발급 본문 (주문·개인결제 공용)
     *
     * @param  array  $payload  발급 페이로드
     * @param  array{name: string, email: string, phone: string}  $buyer  구매자
     * @param  array  $logContext  로그 문맥
     * @return array 발급 결과
     */
    private function requestIssue(array $payload, array $buyer, array $logContext): array
    {
        $amount = (int) ($payload['amount'] ?? 0);
        $taxFree = (int) ($payload['tax_free_amount'] ?? 0);
        $vat = isset($payload['vat_amount']) ? (int) $payload['vat_amount'] : null;
        [$supplyPrice, $tax] = $this->splitSupplyAndTax($amount, $taxFree, $vat);

        try {
            $response = app(KgInicisApiService::class)->issueCashReceipt([
                'issueType' => $this->resolveIssueType($payload['type'] ?? null),
                'issueNumber' => (string) ($payload['identifier'] ?? ''),
                'price' => $amount,
                'supplyPrice' => $supplyPrice,
                'tax' => $tax,
                'goodName' => (string) ($payload['order_name'] ?? ''),
                'buyerName' => $buyer['name'],
                'buyerEmail' => $buyer['email'],
                'buyerTel' => $buyer['phone'],
            ]);

            $resultCode = $response['resultCode'] ?? '';

            if ($resultCode !== '00') {
                Log::warning('KG Inicis: cash receipt issue failed', $logContext + [
                    'result_code' => $resultCode,
                    'result_msg' => $response['resultMsg'] ?? '',
                ]);

                return [
                    'success' => false,
                    'error_code' => $resultCode !== '' ? $resultCode : 'PG_API_ERROR',
                    'error_message' => $response['resultMsg']
                        ?? __('sirsoft-pay_kginicis::messages.errors.cash_receipt_issue_failed'),
                    'receipt_key' => null,
                    'receipt_url' => null,
                    'issue_number' => null,
                    'raw_response' => $this->sanitizePgResponse($response, self::RESPONSE_KEYS),
                ];
            }

            Log::info('KG Inicis: cash receipt issued', $logContext + [
                'tid' => $response['tid'] ?? null,
            ]);

            return [
                'success' => true,
                'error_code' => null,
                'error_message' => null,
                // INIAPI 발급 응답의 tid = "현금영수증발급 거래번호". 취소 시 이 값을 쓴다.
                'receipt_key' => $response['tid'] ?? ($response['TID'] ?? null),
                // KG 는 영수증 URL 을 내려주지 않는다 (토스와 달리 조회 링크 부재).
                'receipt_url' => null,
                'issue_number' => $response['authNo'] ?? ($response['authNumber'] ?? null),
                'raw_response' => $this->sanitizePgResponse($response, self::RESPONSE_KEYS),
            ];
        } catch (\Exception $e) {
            Log::error('KG Inicis: cash receipt issue exception', $logContext + [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error_code' => 'PG_API_ERROR',
                // 이 사유는 현금영수증 이력에 남아 관리자 주문 상세 결제 정보·구매자 응답에 그대로 보인다 —
                // 결제대행사 거절 사유만 그대로 싣고 통신·내부 오류 원문은 위 로그에만 남긴다.
                'error_message' => $this->pgFailureReason($e, 'cash_receipt.pg_failed'),
                'receipt_key' => null,
                'receipt_url' => null,
                'issue_number' => null,
                'raw_response' => null,
            ];
        }
    }

    /**
     * 현금영수증을 전액취소합니다.
     *
     * KG 는 부분취소를 지원하지 않는다 — 전체취소 후 잔액 재발행이 규약이며,
     * 코어의 재발급 전략과 일치한다.
     *
     * @param  array  $result  이전 필터 누적 결과
     * @param  Order  $order  주문
     * @param  string  $providerId  발급 프로바이더 ID
     * @param  string  $receiptKey  발급 시 받은 현금영수증 TID
     * @return array 취소 결과 {success, error_code, error_message, receipt_key, raw_response}
     */
    public function cancel(array $result, Order $order, string $providerId, string $receiptKey): array
    {
        if ($providerId !== self::PROVIDER_ID) {
            return $result;
        }

        return $this->requestCancel($receiptKey, ['order_id' => $order->id]);
    }

    /**
     * 개인결제 현금영수증을 취소합니다. (`personal_payment.cash_receipt_cancel`)
     *
     * @param  array  $result  이전 필터 누적 결과
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $providerId  프로바이더 ID
     * @param  string  $receiptKey  영수증 TID
     * @return array 취소 결과
     */
    public function cancelForPersonalPayment(array $result, PersonalPayment $payment, string $providerId, string $receiptKey): array
    {
        if ($providerId !== self::PROVIDER_ID) {
            return $result;
        }

        return $this->requestCancel($receiptKey, ['personal_payment' => $payment->payment_number]);
    }

    /**
     * 현금영수증 취소 본문 (주문·개인결제 공용)
     *
     * @param  string  $receiptKey  영수증 TID
     * @param  array  $logContext  로그 문맥
     * @return array 취소 결과
     */
    private function requestCancel(string $receiptKey, array $logContext): array
    {
        try {
            $response = app(KgInicisApiService::class)->cancelCashReceipt($receiptKey);

            Log::info('KG Inicis: cash receipt cancelled', $logContext + [
                'tid' => $receiptKey,
                'cancel_num' => $response['cshrCancelNum'] ?? null,
            ]);

            return [
                'success' => true,
                'error_code' => null,
                'error_message' => null,
                'receipt_key' => $receiptKey,
                'raw_response' => $this->sanitizePgResponse($response, self::RESPONSE_KEYS),
            ];
        } catch (\Exception $e) {
            Log::error('KG Inicis: cash receipt cancel failed', $logContext + [
                'tid' => $receiptKey,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error_code' => 'PG_API_ERROR',
                // 이 사유는 현금영수증 이력에 남아 관리자 주문 상세 결제 정보·구매자 응답에 그대로 보인다 —
                // 결제대행사 거절 사유만 그대로 싣고 통신·내부 오류 원문은 위 로그에만 남긴다.
                'error_message' => $this->pgFailureReason($e, 'cash_receipt.pg_failed'),
                'receipt_key' => $receiptKey,
                'raw_response' => null,
            ];
        }
    }

    /**
     * 코어 발급 용도(income/expense)를 KG issueType(0/1) 으로 변환합니다.
     *
     * @param  string|null  $type  코어 enum 값
     * @return string KG issueType ('0'=소득공제, '1'=지출증빙)
     */
    private function resolveIssueType(?string $type): string
    {
        return CashReceiptType::fromLegacy($type) === CashReceiptType::EXPENSE ? '1' : '0';
    }

    /**
     * 발급 금액을 공급가액과 부가세로 나눕니다.
     *
     * 면세분(면세 + 영세)은 부가세 계산에서 제외하고 공급가액에 포함시킨다. 부가세는 이커머스가 주문 부가세를
     * 과세 몫 비율로 나눠 실은 값(`vat_amount`, 이커머스 1.3.3)을 그대로 쓴다 — 5% 세율 상품이나 영세가 섞인
     * 주문에서 과세 몫/11 은 부가세를 과다 신고한다. 값이 없으면(구버전 이커머스) 종전대로 과세 몫/11.
     * 반올림 잔차는 공급가액에 귀속시켜 총액(price = supplyPrice + tax)을 보존한다.
     *
     * @param  int  $amount  발급 총액
     * @param  int  $taxFreeAmount  면세 금액 (영세 포함)
     * @param  int|null  $vatAmount  이커머스가 계산한 부가세 (없으면 null)
     * @return array{0: int, 1: int} [공급가액, 부가세]
     */
    private function splitSupplyAndTax(int $amount, int $taxFreeAmount, ?int $vatAmount = null): array
    {
        $taxFree = max(0, min($taxFreeAmount, $amount));
        $taxable = $amount - $taxFree;

        $tax = $vatAmount !== null
            ? max(0, min($vatAmount, $taxable))
            : (int) round($taxable / 11);
        $supplyPrice = $amount - $tax;

        return [$supplyPrice, $tax];
    }
}
