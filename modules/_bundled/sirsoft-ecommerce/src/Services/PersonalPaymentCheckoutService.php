<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use App\Models\User;
use App\Support\LocalizedValue;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTaxTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\MileageValidationException;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\GuestPurchasePolicy;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentNotificationData;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentRedirect;

/**
 * 개인결제 고객 결제 흐름 서비스
 *
 * 링크 화면 데이터 → 결제 시작(`pay`) → PG 승인(`approve`, 필터 `personal_payment.approve`) 또는
 * 가상계좌 입금 통보(`recordDeposit`) 또는 무통장 입금 확인(`confirmManualDeposit`) → 결제 완료(`complete`).
 *
 * 결제 완료는 거래·요청 상태와 누적액, 현금영수증 자동 발급, 개인결제 마일리지 적립, 훅
 * `personal_payment.after_payment_complete` 만 한다. 재고·쿠폰·장바구니·주문 훅·주문 마일리지는 부르지 않는다(D1).
 *
 * 이중 결제 방어(S16): 결제 시작은 행 잠금 + `payment_started_at`, 승인은 금액·번호·상태 대조, 이미 결제된 건에
 * 두 번째 승인이 오면 `personal_payment.void_approval` 로 그 승인을 취소한다. 거래 `transaction_id` 는 UNIQUE 다.
 */
class PersonalPaymentCheckoutService
{
    /** 현금영수증 대상 수단 */
    public const CASH_RECEIPT_METHODS = ['bank', 'vbank', 'dbank'];

    /**
     * @param  PersonalPaymentRepositoryInterface  $repository  개인결제 저장소
     * @param  PersonalPaymentService  $paymentService  관리 서비스 (열린 거래 닫기·기본 통화)
     * @param  PersonalPaymentMethodPolicy  $methodPolicy  결제수단 거르기
     * @param  EcommerceSettingsService  $settings  쇼핑몰 설정
     * @param  OrderProcessingService  $orderProcessing  PG 제공자 판정
     * @param  UserMileageService  $mileageService  마일리지
     * @param  PersonalPaymentCashReceiptService  $cashReceipts  현금영수증
     * @param  CurrencyConversionService  $currency  통화 자릿수
     */
    public function __construct(
        private PersonalPaymentRepositoryInterface $repository,
        private PersonalPaymentService $paymentService,
        private PersonalPaymentMethodPolicy $methodPolicy,
        private EcommerceSettingsService $settings,
        private OrderProcessingService $orderProcessing,
        private UserMileageService $mileageService,
        private PersonalPaymentCashReceiptService $cashReceipts,
        private CurrencyConversionService $currency,
    ) {}

    /**
     * 링크 토큰으로 개인결제를 찾습니다. (없거나 삭제·재발급으로 무효면 null — 존재 여부를 흘리지 않는다)
     *
     * @param  string  $token  링크 토큰
     * @return PersonalPayment|null 개인결제
     */
    public function findByToken(string $token): ?PersonalPayment
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }

        return $this->repository->findByTokenHash(hash('sha256', $token));
    }

    /**
     * 결제 화면 데이터를 만듭니다. (S13 — 받는 사람은 가린 이름만, 휴대폰·이메일·메모·원 주문 번호는 내보내지 않는다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  User|null  $viewer  로그인한 회원 (없으면 null)
     * @return array<string, mixed> 화면 데이터
     */
    public function publicView(PersonalPayment $payment, ?User $viewer): array
    {
        $payment->loadMissing(['transactions', 'refunds', 'cashReceipts']);
        $status = $payment->status;
        $isOpen = $status === PersonalPaymentStatusEnum::PENDING && ! $payment->isPastDue();
        $paid = $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid());
        $waiting = $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->status === PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT);
        $methods = $isOpen ? $this->methodPolicy->payableIds($payment) : [];
        $methodMeta = $this->methodPolicy->displayMeta($methods);
        $provider = $this->settings->getCashReceiptProvider();

        return [
            'shop_name' => (string) ($this->settings->getSetting('basic_info.shop_name') ?: config('app.name')),
            'payment_number' => $payment->payment_number,
            'title' => $payment->title,
            'content' => $payment->content,
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'tax_type' => $payment->tax_type?->value,
            'status' => $status->value,
            'status_label' => $status->label(),
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'is_expired' => $status === PersonalPaymentStatusEnum::EXPIRED || ($status->isOpen() && $payment->isPastDue()),
            'can_pay' => $isOpen,
            'recipient_name_masked' => PersonalPaymentNotificationData::maskName((string) $payment->recipient_name),
            'payment_methods' => array_map(fn (string $id) => [
                'id' => $id,
                'name' => $this->methodPolicy->label($id),
                // 수단 카드 모양을 주문서와 맞추는 표시 정보(아이콘·브랜드 마크·설명) — 주문서와 같은 공개 결제 설정 값
                'icon' => $methodMeta[$id]['icon'] ?? 'circle-question',
                'brand_mark' => $methodMeta[$id]['brand_mark'] ?? null,
                'description' => $methodMeta[$id]['description'] ?? null,
                // iOS 전용 수단(애플페이) — 화면이 주문서와 같이 iOS 가 아닌 기기에서 뺀다
                'requires_ios' => $methodMeta[$id]['requires_ios'] ?? false,
                'cash_receipt' => in_array($id, self::CASH_RECEIPT_METHODS, true),
            ], $methods),
            'bank_accounts' => $isOpen && in_array('dbank', $methods, true) ? $this->bankAccounts() : [],
            'cash_receipt' => [
                'available' => $provider !== null,
                'self_issue' => (bool) $this->settings->getSetting('order_settings.cash_receipt_self_issue', false),
            ],
            'mileage' => $this->mileageView($payment, $viewer),
            // 비회원 개인결제의 개인정보 수집·이용 동의 — 비회원 주문과 같은 문구·같은 조건(운영자가 문구를 적은 상점). 결제할 수 있을 때만 싣는다
            'guest_privacy_consent' => $isOpen && ($consentText = $this->guestPrivacyConsentText($payment)) !== null
                ? ['required' => true, 'text' => $consentText]
                : null,
            'paid' => $paid instanceof PersonalPaymentTransaction ? [
                'payment_method' => $paid->payment_method,
                'payment_method_label' => $this->methodPolicy->label((string) $paid->payment_method),
                'paid_at' => $paid->paid_at?->toIso8601String(),
                'pg_amount' => (float) $paid->pg_amount,
                'mileage_amount' => (float) $paid->mileage_amount,
                'receipt_url' => $paid->receipt_url,
                'card_name' => $paid->card_name,
                'card_number_masked' => $paid->card_number_masked,
                'installment_months' => $paid->installment_months,
            ] : null,
            'deposit' => $waiting instanceof PersonalPaymentTransaction && $status === PersonalPaymentStatusEnum::WAITING_DEPOSIT ? [
                'payment_method' => $waiting->payment_method,
                'bank_name' => $waiting->vbank_name ?? ($waiting->deposit_bank_account['bank_name'] ?? null),
                'account_number' => $waiting->vbank_number ?? ($waiting->deposit_bank_account['account_number'] ?? null),
                'account_holder' => $waiting->vbank_holder ?? ($waiting->deposit_bank_account['account_holder'] ?? null),
                'due_at' => ($waiting->vbank_due_at ?? $payment->expires_at)?->toIso8601String(),
                'amount' => (float) $waiting->pg_amount,
                'depositor_name' => $waiting->depositor_name,
            ] : null,
            'refunded_amount' => (float) $payment->refunded_amount,
            'cash_receipt_issued' => $this->cashReceipts->summary($payment),
            'can_request_cash_receipt' => $this->cashReceipts->canSelfRequest($payment),
        ];
    }

    /**
     * 이 개인결제가 결제 전에 받아야 하는 개인정보 수집·이용 동의 문구를 반환합니다. (요청 언어)
     *
     * 비회원 주문과 같은 규칙이다 — 받는 사람이 비회원인 개인결제에서, 운영자가 「비회원 주문 개인정보 수집·이용 동의」 문구를
     * 적어 둔 상점만 받는다. 회원 개인결제는 회원 가입 때 동의를 받았으므로 묻지 않는다(결제 동의 문구만 보인다).
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return string|null 동의 문구 (받지 않으면 null)
     */
    public function guestPrivacyConsentText(PersonalPayment $payment): ?string
    {
        return $payment->user_id === null ? GuestPurchasePolicy::privacyConsentText() : null;
    }

    /**
     * 결제 화면의 마일리지 칸 데이터를 만듭니다. (D14 — 받는 사람 본인으로 로그인했을 때만 잔액)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  User|null  $viewer  로그인 회원
     * @return array<string, mixed> 마일리지 칸
     */
    private function mileageView(PersonalPayment $payment, ?User $viewer): array
    {
        $enabled = (bool) $this->settings->getSetting('mileage.enabled', false);
        $allowed = $enabled && $payment->user_id !== null && (bool) $payment->allow_mileage_use;
        $isOwner = $viewer !== null && $payment->user_id !== null && (int) $viewer->id === (int) $payment->user_id;

        $view = [
            'enabled' => $enabled,
            'allowed' => $allowed,
            'login_required' => $allowed && $viewer === null,
            'other_account' => $allowed && $viewer !== null && ! $isOwner,
            'earn_amount' => $enabled && $payment->user_id !== null ? (float) $payment->mileage_earn_amount : 0.0,
        ];

        if ($allowed && $isOwner) {
            $view += $this->mileageService->personalPaymentUsage((int) $viewer->id, (int) round((float) $payment->amount));
        }

        return $view;
    }

    /**
     * 결제를 시작합니다. (S4·S8·S16·D14)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $input  검증된 입력 (payment_method·expected_amount·mileage_amount·cash_receipt·depositor_name·bank_account)
     * @param  User|null  $viewer  로그인 회원
     * @return array<string, mixed> 결제 시작 결과
     *
     * @throws PersonalPaymentException 409 상태·금액 바뀜 / 410 기한 / 422 수단·마일리지 / 403 마일리지 불허
     */
    public function pay(PersonalPayment $payment, array $input, ?User $viewer): array
    {
        $result = DB::transaction(function () use ($payment, $input, $viewer) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;

            if ($locked->status->isSettled()) {
                throw PersonalPaymentException::of('already_paid', 409, [], ['status' => $locked->status->value]);
            }

            if ($locked->status !== PersonalPaymentStatusEnum::PENDING) {
                if ($locked->status === PersonalPaymentStatusEnum::EXPIRED) {
                    throw PersonalPaymentException::of('expired', 410);
                }

                throw PersonalPaymentException::of('not_payable', 409, [], ['status' => $locked->status->value]);
            }

            // 기한 판정은 상태가 아니라 시각으로 한다 — 만료 스케줄이 아직 돌지 않았어도 결제할 수 없다(S6).
            if ($locked->isPastDue()) {
                throw PersonalPaymentException::of('expired', 410);
            }

            $expected = $input['expected_amount'] ?? null;
            if ($expected !== null && round((float) $expected, 2) !== round((float) $locked->amount, 2)) {
                throw PersonalPaymentException::of('amount_changed', 409, [], ['amount' => (float) $locked->amount]);
            }

            $amount = (float) $locked->amount;
            $mileage = (int) ($input['mileage_amount'] ?? 0);

            if ($mileage > 0) {
                $isOwner = $viewer !== null && $locked->user_id !== null && (int) $viewer->id === (int) $locked->user_id;
                if (! $locked->allow_mileage_use || ! $isOwner || ! (bool) $this->settings->getSetting('mileage.enabled', false)) {
                    throw PersonalPaymentException::of('mileage_not_allowed', 403);
                }
            }

            $charge = round($amount - $mileage, 2);
            if ($charge < 0) {
                throw PersonalPaymentException::of('mileage_invalid', 422, ['message' => ''], ['field' => 'mileage_amount']);
            }

            $method = $charge <= 0 ? 'mileage' : (string) ($input['payment_method'] ?? '');

            if ($method !== 'mileage' && ! in_array($method, $this->methodPolicy->payableIds($locked, $charge), true)) {
                throw PersonalPaymentException::of('payment_method_not_allowed', 422, ['method' => $method], ['field' => 'payment_method']);
            }

            // 앞선 시도(결제창을 연 채 떠난 것)는 새 시도로 대체한다 — 보류 마일리지를 돌려준다.
            $this->paymentService->closeOpenTransactions($locked, PersonalPaymentTransactionStatusEnum::CANCELLED, 'window_closed');

            $provider = match ($method) {
                'mileage' => 'none',
                'dbank' => 'manual',
                default => $this->orderProcessing->determinePgProvider($method),
            };

            if (! in_array($method, ['mileage', 'dbank'], true) && in_array($provider, ['none', 'internal', 'manual'], true)) {
                throw PersonalPaymentException::of('payment_provider_unavailable', 422, [], ['field' => 'payment_method']);
            }

            $transaction = $this->repository->createTransaction([
                'personal_payment_id' => $locked->id,
                'payment_method' => $method,
                'pg_provider' => $provider,
                'status' => $method === 'dbank' ? PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT : PersonalPaymentTransactionStatusEnum::IN_PROGRESS,
                'amount' => $amount,
                'pg_amount' => max(0.0, $charge),
                'mileage_amount' => $mileage,
                'depositor_name' => $method === 'dbank' ? trim((string) ($input['depositor_name'] ?? '')) ?: $locked->recipient_name : null,
                'deposit_bank_account' => $method === 'dbank' ? $this->pickBankAccount($input['bank_account'] ?? null) : null,
                'cash_receipt_request' => $this->cashReceiptRequest($method, $input['cash_receipt'] ?? null),
            ]);

            if ($mileage > 0) {
                try {
                    $this->mileageService->deductForPersonalPayment((int) $locked->user_id, $mileage, $locked, (int) $transaction->id);
                } catch (MileageValidationException $e) {
                    throw PersonalPaymentException::of('mileage_invalid', 422, ['message' => $e->getMessage()], ['field' => 'mileage_amount', 'message' => $e->getMessage()]);
                }

                $locked = $this->repository->update($locked, ['mileage_used_amount' => (float) $locked->mileage_used_amount + $mileage]);
            }

            $locked = $this->repository->update($locked, [
                'payment_started_at' => $method === 'dbank' || $method === 'mileage' ? null : now(),
                'status' => $method === 'dbank' ? PersonalPaymentStatusEnum::WAITING_DEPOSIT : PersonalPaymentStatusEnum::PENDING,
            ]);

            return ['payment' => $locked, 'transaction' => $transaction, 'method' => $method, 'provider' => $provider];
        });

        /** @var PersonalPayment $payment */
        $payment = $result['payment'];
        /** @var PersonalPaymentTransaction $transaction */
        $transaction = $result['transaction'];

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_payment_start', $payment, $transaction);

        if ($result['method'] === 'mileage') {
            $this->complete($payment, $transaction, ['transaction_id' => null]);

            return [
                'status' => PersonalPaymentStatusEnum::PAID->value,
                'requires_pg_payment' => false,
                'pg_provider' => null,
                'pg_payment_handler' => null,
                'pg_payment_data' => null,
            ];
        }

        if ($result['method'] === 'dbank') {
            HookManager::doAction('sirsoft-ecommerce.personal_payment.after_deposit_awaiting', $payment, $transaction);

            return [
                'status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT->value,
                'requires_pg_payment' => false,
                'pg_provider' => null,
                'pg_payment_handler' => null,
                'pg_payment_data' => null,
                'deposit' => [
                    'bank_name' => $transaction->deposit_bank_account['bank_name'] ?? null,
                    'account_number' => $transaction->deposit_bank_account['account_number'] ?? null,
                    'account_holder' => $transaction->deposit_bank_account['account_holder'] ?? null,
                    'due_at' => $payment->expires_at?->toIso8601String(),
                    'amount' => (float) $transaction->pg_amount,
                ],
            ];
        }

        return [
            'status' => PersonalPaymentStatusEnum::PENDING->value,
            'requires_pg_payment' => true,
            'pg_provider' => 'sirsoft-'.$result['provider'],
            'pg_payment_handler' => $this->resolvePgPaymentHandler((string) $result['provider']),
            'pg_payment_data' => $this->buildPgPaymentData($payment, $transaction),
        ];
    }

    /**
     * PG 결제창 진입 데이터를 만듭니다. (주문 `buildPgPaymentData` 와 같은 키 + `payment_context`·`return_url`)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  이번 시도
     * @return array<string, mixed> 결제창 데이터
     */
    public function buildPgPaymentData(PersonalPayment $payment, PersonalPaymentTransaction $transaction): array
    {
        $minor = $this->minorUnitAmount($payment, (float) $transaction->pg_amount);
        $isTaxFree = $payment->tax_type === PersonalPaymentTaxTypeEnum::TAX_FREE;
        $user = $payment->user_id !== null ? $payment->user : null;

        $data = [
            'order_number' => $payment->payment_number,
            'order_name' => mb_substr((string) $payment->title, 0, 100),
            'amount' => $minor,
            'currency' => (string) $payment->currency,
            // 면세 건은 결제액 전부가 면세다(S10). 과세 건은 PG 결제분(마일리지를 뺀 몫) 전부가 과세다 — 키 의미는 주문
            // (HandlesOrderCreation::buildPgPaymentData)과 같다: tax_amount = 부가세 포함 과세 합계, vat_amount = 그 안의 부가세.
            // 부가세는 S10 대로 결제액/11 의 원 단위 버림.
            'tax_free_amount' => $isTaxFree ? $minor : null,
            'tax_amount' => $isTaxFree ? 0 : $minor,
            'vat_amount' => $isTaxFree ? 0 : intdiv($minor, 11),
            'customer_name' => (string) $payment->recipient_name,
            'customer_email' => (string) ($payment->recipient_email ?? $user?->email ?? ''),
            'customer_phone' => preg_replace('/\D/', '', (string) $payment->recipient_phone),
            'customer_key' => $payment->user_id !== null ? 'user_'.$payment->user_id : 'pp_'.substr(sha1((string) $payment->payment_number), 0, 20),
            'payment_method' => (string) $transaction->payment_method,
            'escrow_products' => [],
            // 플러그인 결제창 핸들러가 개인결제임을 알고, 결제창을 닫거나 실패했을 때 돌아갈 주소 — 서버가 만든다.
            // 결제를 시작한 브라우저(토큰 보유)에게 주는 응답이므로 표 검사 없이 결제 링크다(첫 시도엔 표가 아직 요청에 없다).
            'payment_context' => 'personal_payment',
            'return_url' => PersonalPaymentRedirect::cancelledForPayStarter($payment),
            // 결제창을 닫았을 때 시도만 닫는 보고 주소(링크 토큰 범위, G7Core.api 경로 — /api 접두사 없음) — 결제창 스크립트가 복귀 전에 부른다
            'close_report_url' => '/modules/sirsoft-ecommerce/personal-payments/'.rawurlencode((string) $payment->link_token_encrypted).'/window-closed',
        ];

        if ($transaction->payment_method === 'vbank') {
            $data['vbank_due_at'] = $this->vbankDueAt($payment)->copy()->setTimezone('Asia/Seoul')->toIso8601String();
        }

        return $data;
    }

    /**
     * 가상계좌 입금 기한 = min(개인결제 기한, 지금 + 주문 설정 입금 기한) (S7)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return Carbon 기한 (UTC)
     */
    public function vbankDueAt(PersonalPayment $payment): Carbon
    {
        $days = (int) ($this->settings->getSetting('order_settings.auto_cancel_days', 3) ?: 3);
        $byOrderRule = now()->addDays(max(1, $days));
        $expires = $payment->expires_at?->copy() ?? $byOrderRule;

        return $expires->lt($byOrderRule) ? $expires : $byOrderRule;
    }

    /**
     * 결제 통화 최소 단위 정수 금액을 계산합니다. (KRW 1 → 1, USD 1.00 → 100)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  float  $amount  금액
     * @return int 최소 단위 금액
     */
    public function minorUnitAmount(PersonalPayment $payment, float $amount): int
    {
        $places = $this->currency->getDecimalPlaces((string) ($payment->currency ?: 'KRW'));

        return (int) round($amount * (10 ** $places));
    }

    /**
     * PG 승인 콜백을 처리합니다. (필터 `sirsoft-ecommerce.personal_payment.approve` 위임)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $callback  PG 콜백 파라미터
     * @param  bool  $voidOnReject  승인 뒤 거절 시 `void_approval` 로 되돌릴지
     * @return PersonalPayment 결과 개인결제 (결제 완료 또는 입금 대기)
     *
     * @throws PersonalPaymentException 결제 실패·금액 불일치·이미 결제됨
     */
    public function approve(PersonalPayment $payment, array $callback, bool $voidOnReject = true): PersonalPayment
    {
        // 최신 행을 읽는 잠금이다 — PG 호출을 트랜잭션 안에 넣지 않는다(외부 응답을 기다리는 동안 행을 잠그지 않는다).
        [$locked, $transaction] = DB::transaction(function () use ($payment) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;
            $transaction = $this->repository->openTransactions((int) $locked->id)
                ->first(fn (PersonalPaymentTransaction $t) => $t->status === PersonalPaymentTransactionStatusEnum::IN_PROGRESS);

            return [$locked, $transaction];
        });

        if ($locked->status->isSettled()) {
            $paid = $this->repository->paidTransaction((int) $locked->id);
            $incoming = (string) ($callback['paymentKey'] ?? $callback['tid'] ?? $callback['tno'] ?? $callback['TxTid'] ?? '');

            // 같은 승인의 재전송(새로고침)은 그대로 성공으로 돌려준다. 다른 승인이면 이중 결제다 — 되돌린다(S16).
            if ($paid !== null && $incoming !== '' && $paid->transaction_id === $incoming) {
                return $locked;
            }

            if ($voidOnReject && $transaction instanceof PersonalPaymentTransaction) {
                $this->voidApproval($locked, $transaction, $callback, ['transaction_id' => $incoming !== '' ? $incoming : null]);
                $this->releaseVoidedAttempt($locked, $transaction);
            }

            throw PersonalPaymentException::of('already_paid', 409);
        }

        if ($locked->status !== PersonalPaymentStatusEnum::PENDING || ! $transaction instanceof PersonalPaymentTransaction) {
            throw PersonalPaymentException::of('not_payable', 409, [], ['status' => $locked->status->value]);
        }

        $result = HookManager::applyFilters(
            'sirsoft-ecommerce.personal_payment.approve',
            [
                'handled' => false, 'success' => false, 'status' => null, 'transaction_id' => null, 'paid_amount' => null,
                'approval_number' => null, 'card_name' => null, 'card_number_masked' => null, 'installment_months' => null,
                'vbank' => null, 'receipt_url' => null, 'raw_response' => null, 'error_code' => null, 'error_message' => null,
            ],
            $locked,
            $transaction,
            $callback,
        );

        if (empty($result['handled'])) {
            throw PersonalPaymentException::of('payment_provider_unavailable', 422);
        }

        if (empty($result['success'])) {
            $this->failTransaction($locked, $transaction, (string) ($result['error_code'] ?? 'unknown'), $result['error_message'] ?? null, $result['raw_response'] ?? null);

            throw PersonalPaymentException::of('payment_failed', 422, [], ['error' => (string) ($result['error_code'] ?? 'unknown')]);
        }

        $expected = $this->minorUnitAmount($locked, (float) $transaction->pg_amount);
        if (! isset($result['paid_amount']) || ! is_numeric($result['paid_amount']) || (int) $result['paid_amount'] !== $expected) {
            Log::warning('[personal_payment] 승인 금액 불일치', [
                'payment_number' => $locked->payment_number,
                'paid_amount' => $result['paid_amount'] ?? null,
                'expected' => $expected,
            ]);

            if ($voidOnReject) {
                $this->voidApproval($locked, $transaction, $callback, $result);
            }

            $this->failTransaction($locked, $transaction, 'AMOUNT_MISMATCH', null, $result['raw_response'] ?? null);

            throw PersonalPaymentException::of('amount_mismatch', 422, [], ['error' => 'amount_mismatch']);
        }

        if (($result['status'] ?? null) === 'waiting_deposit') {
            return $this->markVbankIssued($locked, $transaction, $result);
        }

        $completed = $this->complete($locked, $transaction, $result);

        if ($completed === null) {
            // 그사이 다른 승인이 먼저 결제를 끝냈다 — 이 승인은 되돌린다(S16).
            if ($voidOnReject) {
                $this->voidApproval($locked, $transaction, $callback, $result);
                $this->releaseVoidedAttempt($locked, $transaction);
            }

            throw PersonalPaymentException::of('already_paid', 409);
        }

        return $completed;
    }

    /**
     * 가상계좌 발급을 기록합니다. (입금 대기)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @param  array<string, mixed>  $result  승인 결과 (vbank: bank_name·account_number·account_holder·due_at)
     * @return PersonalPayment 입금 대기 개인결제
     */
    private function markVbankIssued(PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $result): PersonalPayment
    {
        $vbank = is_array($result['vbank'] ?? null) ? $result['vbank'] : [];

        $updated = DB::transaction(function () use ($payment, $transaction, $result, $vbank) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;

            $this->repository->updateTransaction($transaction, [
                'status' => PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT,
                'transaction_id' => $result['transaction_id'] ?? null,
                'vbank_name' => $vbank['bank_name'] ?? null,
                'vbank_number' => $vbank['account_number'] ?? null,
                'vbank_holder' => $vbank['account_holder'] ?? null,
                'vbank_due_at' => isset($vbank['due_at']) && $vbank['due_at'] ? Carbon::parse((string) $vbank['due_at'])->utc() : $this->vbankDueAt($locked),
                'raw_response' => $this->sanitize($result['raw_response'] ?? null),
            ]);

            return $this->repository->update($locked, [
                'status' => PersonalPaymentStatusEnum::WAITING_DEPOSIT,
                'payment_started_at' => null,
            ]);
        });

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_deposit_awaiting', $updated, $transaction->refresh());

        return $updated;
    }

    /**
     * 결제를 완료합니다. (거래·요청 상태와 누적액 → 현금영수증 자동 발급 → 마일리지 적립 → 훅)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  결제 완료할 거래
     * @param  array<string, mixed>  $result  승인 결과
     * @param  bool  $depositAfterClose  기한·취소 뒤 들어온 입금인지 (관리자 알림 변수)
     * @return PersonalPayment|null 결제 완료 개인결제 (다른 거래가 먼저 완료했으면 null)
     */
    public function complete(PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $result, bool $depositAfterClose = false): ?PersonalPayment
    {
        $completed = DB::transaction(function () use ($payment, $transaction, $result) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;

            if ($locked->status->isSettled()) {
                return null;
            }

            // 완료 직전 확장 지점 — 잠금 안에서 이번 완료가 확정된 뒤(이미 결제된 건은 여기 오지 않는다) 한 번 발행한다.
            // 구독자가 예외를 던지면 완료 전체가 되돌아간다.
            HookManager::doAction('sirsoft-ecommerce.personal_payment.before_payment_complete', $locked, $transaction, $result);

            $this->repository->updateTransaction($transaction, [
                'status' => PersonalPaymentTransactionStatusEnum::PAID,
                'transaction_id' => $result['transaction_id'] ?? $transaction->transaction_id,
                'approval_number' => $result['approval_number'] ?? null,
                'card_name' => $result['card_name'] ?? null,
                'card_number_masked' => $result['card_number_masked'] ?? null,
                'installment_months' => $result['installment_months'] ?? null,
                'receipt_url' => $result['receipt_url'] ?? null,
                'raw_response' => $this->sanitize($result['raw_response'] ?? null),
                'pg_error_code' => null,
                'pg_error_message' => null,
                'paid_at' => now(),
            ]);

            return $this->repository->update($locked, [
                'status' => PersonalPaymentStatusEnum::PAID,
                'paid_amount' => (float) $transaction->amount,
                'paid_at' => now(),
                'payment_started_at' => null,
            ]);
        });

        if ($completed === null) {
            return null;
        }

        $transaction->refresh();

        // PG 결제창이 스스로 발급했으면 기록만 하고 자동 발급은 건너뛴다(4-F, 이중 발급 방지).
        $pgReceipt = is_array($result['cash_receipt'] ?? null) ? $result['cash_receipt'] : null;
        if ($pgReceipt !== null && ! empty($pgReceipt['issued_by_pg'])) {
            $this->cashReceipts->recordIssuedByPg($completed, $transaction, $pgReceipt);
        } else {
            $this->cashReceipts->issueOnPaid($completed, $transaction);
        }

        $earn = $this->mileageService->earnForPersonalPayment($completed, (string) $transaction->payment_method, (float) $transaction->mileage_amount);
        $earnedTx = $earn['transaction'] ?? null;
        if ($earnedTx !== null) {
            $completed = $this->repository->update($completed, ['mileage_earned_amount' => (float) $earnedTx->amount]);
        }

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_payment_complete', $completed, $transaction, [
            'deposit_after_close' => $depositAfterClose,
            'mileage_earned' => $earnedTx !== null ? (float) $earnedTx->amount : 0.0,
            'mileage_earn_skipped_reason' => $earn['skipped_reason'] ?? null,
        ]);

        return $completed;
    }

    /**
     * 승인 뒤 거절한 결제를 PG 에서 취소합니다. (`personal_payment.void_approval` — 실패해도 흐름은 멈추지 않는다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @param  array<string, mixed>  $callback  콜백
     * @param  array<string, mixed>  $approveResult  승인 결과
     * @return void
     */
    public function voidApproval(PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $callback, array $approveResult): void
    {
        try {
            $void = HookManager::applyFilters(
                'sirsoft-ecommerce.personal_payment.void_approval',
                ['handled' => false, 'success' => false, 'error_code' => null, 'error_message' => null],
                $payment,
                $transaction,
                $callback,
                $approveResult,
            );
        } catch (\Throwable $e) {
            $void = ['handled' => true, 'success' => false, 'error_code' => 'exception'];
        }

        $ok = ! empty($void['handled']) && ! empty($void['success']);

        if (! $ok) {
            Log::error('[personal_payment] 승인 취소(void) 실패 — PG 관리 화면에서 직접 취소해야 합니다', [
                'payment_number' => $payment->payment_number,
                'transaction_id' => $approveResult['transaction_id'] ?? null,
                'error_code' => $void['error_code'] ?? null,
            ]);
        }

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_void_approval', $payment, $transaction, $ok, $approveResult['transaction_id'] ?? null);
    }

    /**
     * 이중 승인으로 취소(void)한 시도를 닫고 그 시도에 보류한 마일리지를 돌려줍니다. (D14 — 1회만)
     *
     * 이미 결제된 건에 들어온 두 번째 승인은 PG 에서 취소되므로 그 시도는 결제가 아니다. 시도가 아직 진행 중일 때만
     * 닫으므로(잠금 안에서 다시 읽는다) 같은 콜백이 다시 와도 두 번 돌려주지 않는다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  취소한 시도
     * @return void
     */
    private function releaseVoidedAttempt(PersonalPayment $payment, PersonalPaymentTransaction $transaction): void
    {
        DB::transaction(function () use ($payment, $transaction) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;
            $fresh = $transaction->refresh();

            if ($fresh->status !== PersonalPaymentTransactionStatusEnum::IN_PROGRESS) {
                return;
            }

            $this->repository->updateTransaction($fresh, [
                'status' => PersonalPaymentTransactionStatusEnum::CANCELLED,
                'pg_error_code' => 'DUPLICATE_APPROVAL_VOIDED',
                'cancelled_at' => now(),
            ]);

            if ((float) $fresh->mileage_amount > 0 && $locked->user_id !== null) {
                $this->mileageService->restoreForPersonalPayment((int) $locked->user_id, (float) $fresh->mileage_amount, $locked, null, 'void');
            }
        });
    }

    /**
     * 시도를 실패로 기록하고 보류 마일리지를 돌려줍니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @param  string  $code  오류 코드
     * @param  string|null  $message  오류 문구 (관리자 진단용)
     * @param  mixed  $raw  원응답
     * @return void
     */
    private function failTransaction(PersonalPayment $payment, PersonalPaymentTransaction $transaction, string $code, ?string $message, mixed $raw): void
    {
        DB::transaction(function () use ($payment, $transaction, $code, $message, $raw) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;
            $fresh = $transaction->refresh();

            if ($fresh->status !== PersonalPaymentTransactionStatusEnum::IN_PROGRESS) {
                return;
            }

            $this->repository->updateTransaction($fresh, [
                'status' => PersonalPaymentTransactionStatusEnum::FAILED,
                'pg_error_code' => mb_substr($code, 0, 100),
                'pg_error_message' => $message,
                'raw_response' => $this->sanitize($raw),
                'cancelled_at' => now(),
            ]);

            if ((float) $fresh->mileage_amount > 0 && $locked->user_id !== null) {
                $this->mileageService->restoreForPersonalPayment((int) $locked->user_id, (float) $fresh->mileage_amount, $locked, null, 'failed');
            }

            $this->repository->update($locked, ['payment_started_at' => null]);
        });
    }

    /**
     * 결제창 닫힘·실패 보고를 기록합니다. (상태를 바꾸지 않고 시도만 닫는다 — 결제 대기로 남아 다시 결제할 수 있다)
     *
     * @param  string  $paymentNumber  번호
     * @param  string  $provider  PG id
     * @param  string|null  $code  닫힘 코드
     * @return bool 기록했으면 true
     */
    public function markWindowClosed(string $paymentNumber, string $provider, ?string $code): bool
    {
        $payment = $this->repository->findByNumber($paymentNumber);

        if ($payment === null || $payment->status !== PersonalPaymentStatusEnum::PENDING) {
            return false;
        }

        return DB::transaction(function () use ($payment, $provider, $code) {
            $locked = $this->repository->findForUpdate((int) $payment->id) ?? $payment;
            $closed = false;

            foreach ($this->repository->openTransactions((int) $locked->id) as $transaction) {
                if ($transaction->status !== PersonalPaymentTransactionStatusEnum::IN_PROGRESS || $transaction->pg_provider !== $provider) {
                    continue;
                }

                $this->repository->updateTransaction($transaction, [
                    'status' => PersonalPaymentTransactionStatusEnum::CANCELLED,
                    'pg_error_code' => $code !== null ? mb_substr($code, 0, 100) : 'WINDOW_CLOSED',
                    'cancelled_at' => now(),
                ]);

                if ((float) $transaction->mileage_amount > 0 && $locked->user_id !== null) {
                    $this->mileageService->restoreForPersonalPayment((int) $locked->user_id, (float) $transaction->mileage_amount, $locked, null, 'window_closed');
                }

                $closed = true;
            }

            if ($closed) {
                $this->repository->update($locked, ['payment_started_at' => null]);
            }

            return $closed;
        });
    }

    /**
     * 진행 중인 시도를 닫습니다. (결제 링크 토큰으로 들어온 결제창 닫힘 보고 — PG 를 가리지 않는다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $code  닫힘 코드
     * @return bool 닫았으면 true
     */
    public function closeOpenAttempt(PersonalPayment $payment, string $code): bool
    {
        $latest = $this->repository->openTransactions((int) $payment->id)
            ->first(fn (PersonalPaymentTransaction $t) => $t->status === PersonalPaymentTransactionStatusEnum::IN_PROGRESS);

        if ($latest === null || $payment->status !== PersonalPaymentStatusEnum::PENDING) {
            return false;
        }

        return $this->markWindowClosed((string) $payment->payment_number, (string) $latest->pg_provider, $code);
    }

    /**
     * 가상계좌 입금 통보를 반영합니다.
     *
     * @param  string  $paymentNumber  번호
     * @param  string  $provider  PG id
     * @param  float  $amount  입금액 (기준 통화)
     * @param  string|null  $transactionId  PG 거래 ID
     * @param  string|null  $depositorName  입금자명
     * @return bool 반영했거나 이미 반영돼 있으면 true
     */
    public function recordDeposit(string $paymentNumber, string $provider, float $amount, ?string $transactionId, ?string $depositorName): bool
    {
        $payment = $this->repository->findByNumber($paymentNumber);

        if ($payment === null) {
            return false;
        }

        if ($payment->status->isSettled()) {
            $paid = $this->repository->paidTransaction((int) $payment->id);

            // 같은 통보의 재전송은 변화 없이 성공으로 돌려준다(멱등).
            return $paid !== null && ($transactionId === null || $paid->transaction_id === $transactionId);
        }

        // 기한 판정은 상태가 아니라 시각으로 한다(S6) — 만료 명령이 아직 돌지 않은 입금 대기 건도 기한 뒤 입금이면 같은 길(S7).
        if (in_array($payment->status, [PersonalPaymentStatusEnum::EXPIRED, PersonalPaymentStatusEnum::CANCELLED], true) || $payment->isPastDue()) {
            return $this->recordDepositAfterClose($paymentNumber, $provider, $amount, $transactionId, $depositorName);
        }

        $transaction = $this->repository->openTransactions((int) $payment->id)
            ->first(fn (PersonalPaymentTransaction $t) => $t->status === PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT
                && $t->pg_provider === $provider
                && ($transactionId === null || $t->transaction_id === null || $t->transaction_id === $transactionId));

        if (! $transaction instanceof PersonalPaymentTransaction) {
            Log::warning('[personal_payment] 입금 통보에 맞는 입금 대기 거래가 없습니다', ['payment_number' => $paymentNumber, 'provider' => $provider]);

            return false;
        }

        if (round($amount, 2) !== round((float) $transaction->pg_amount, 2)) {
            Log::warning('[personal_payment] 입금액이 청구액과 다릅니다', ['payment_number' => $paymentNumber, 'amount' => $amount, 'expected' => (float) $transaction->pg_amount]);

            return false;
        }

        if ($depositorName !== null && $depositorName !== '') {
            $this->repository->updateTransaction($transaction, ['depositor_name' => mb_substr($depositorName, 0, 100)]);
        }

        return $this->complete($payment, $transaction, ['transaction_id' => $transactionId ?? $transaction->transaction_id]) !== null;
    }

    /**
     * 기한이 지났거나 취소·닫힌 뒤 들어온 입금을 기록합니다. (S7 — 결제 완료로 바꾸지 않고 관리자에게 알린다)
     *
     * @param  string  $paymentNumber  번호
     * @param  string  $provider  PG id
     * @param  float  $amount  입금액
     * @param  string|null  $transactionId  PG 거래 ID
     * @param  string|null  $depositorName  입금자명
     * @return bool 기록했으면 true
     */
    public function recordDepositAfterClose(string $paymentNumber, string $provider, float $amount, ?string $transactionId, ?string $depositorName): bool
    {
        $payment = $this->repository->findByNumber($paymentNumber);

        if ($payment === null) {
            return false;
        }

        Log::warning('[personal_payment] 닫힌 개인결제에 입금이 들어왔습니다 — 운영자 확인 필요', [
            'payment_number' => $paymentNumber,
            'provider' => $provider,
            'amount' => $amount,
            'transaction_id' => $transactionId,
        ]);

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_deposit_after_close', $payment, [
            'provider' => $provider,
            'amount' => $amount,
            'transaction_id' => $transactionId,
            'depositor_name' => $depositorName,
        ]);

        return true;
    }

    /**
     * 무통장 입금을 관리자가 확인합니다. (입금액 대조 — 주문 confirmDeposit 선례)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string|null  $depositorName  실제 입금자명
     * @param  float  $amount  실제 입금액
     * @param  int|null  $adminId  관리자 ID
     * @return PersonalPayment 결제 완료 개인결제
     *
     * @throws PersonalPaymentException 입금 대기 무통장이 아님·입금액 불일치
     */
    public function confirmManualDeposit(PersonalPayment $payment, ?string $depositorName, float $amount, ?int $adminId): PersonalPayment
    {
        $transaction = $this->repository->openTransactions((int) $payment->id)
            ->first(fn (PersonalPaymentTransaction $t) => $t->status === PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT && $t->payment_method === 'dbank');

        if ($payment->status !== PersonalPaymentStatusEnum::WAITING_DEPOSIT || ! $transaction instanceof PersonalPaymentTransaction) {
            throw PersonalPaymentException::of('not_waiting_deposit', 409);
        }

        if (round($amount, 2) !== round((float) $transaction->pg_amount, 2)) {
            throw PersonalPaymentException::of('deposit_amount_mismatch', 422, ['amount' => ecommerce_format_price((float) $transaction->pg_amount, (string) $payment->currency)], ['field' => 'amount', 'expected' => (float) $transaction->pg_amount]);
        }

        if ($depositorName !== null && trim($depositorName) !== '') {
            $this->repository->updateTransaction($transaction, ['depositor_name' => mb_substr(trim($depositorName), 0, 100)]);
        }

        $completed = $this->complete($payment, $transaction, ['transaction_id' => null]);

        if ($completed === null) {
            throw PersonalPaymentException::of('already_paid', 409);
        }

        HookManager::doAction('sirsoft-ecommerce.personal_payment.after_confirm_deposit', $completed, $transaction, $adminId);

        return $completed;
    }

    /**
     * 사용할 수 있는 입금 계좌를 반환합니다. (무통장)
     *
     * @return array<int, array{bank_name: string, account_number: string, account_holder: string, is_default: bool}> 계좌
     */
    public function bankAccounts(): array
    {
        $public = $this->settings->getPublicPaymentSettings();
        $accounts = [];

        foreach ((array) ($public['bank_accounts'] ?? []) as $account) {
            if (empty($account['is_active']) || trim((string) ($account['account_number'] ?? '')) === '') {
                continue;
            }

            $name = $account['bank_name'] ?? '';
            $accounts[] = [
                'bank_name' => is_array($name) ? (string) (LocalizedValue::pick($name, app()->getLocale()) ?? '') : (string) $name,
                'account_number' => (string) $account['account_number'],
                'account_holder' => (string) ($account['account_holder'] ?? ''),
                'is_default' => (bool) ($account['is_default'] ?? false),
            ];
        }

        return $accounts;
    }

    /**
     * 고객이 고른 입금 계좌의 스냅숏을 만듭니다. (고르지 않았으면 기본 계좌 → 첫 계좌)
     *
     * @param  mixed  $accountNumber  고른 계좌 번호
     * @return array<string, mixed> 계좌 스냅숏
     *
     * @throws PersonalPaymentException 쓸 수 있는 계좌가 없거나 고른 계좌가 목록에 없을 때
     */
    private function pickBankAccount(mixed $accountNumber): array
    {
        $accounts = $this->bankAccounts();

        if ($accounts === []) {
            throw PersonalPaymentException::of('payment_method_not_allowed', 422, ['method' => 'dbank'], ['field' => 'payment_method']);
        }

        if (is_string($accountNumber) && $accountNumber !== '') {
            foreach ($accounts as $account) {
                if ($account['account_number'] === $accountNumber) {
                    return $account;
                }
            }

            // 화면을 연 사이 상점이 그 계좌를 지웠다 — 고르지 않은 계좌로 바꿔 접수하면 고객은 옛 계좌로 입금한다.
            throw new PersonalPaymentException('bank_account_not_available', 422, 'validation.order.dbank_account_not_registered', [], ['field' => 'bank_account']);
        }

        foreach ($accounts as $account) {
            if ($account['is_default']) {
                return $account;
            }
        }

        return $accounts[0];
    }

    /**
     * 현금영수증 신청을 거래에 둘 모양으로 만듭니다. (현금성 수단·공급자 있음·신청 입력이 있을 때만)
     *
     * @param  string  $method  결제수단
     * @param  mixed  $input  신청 입력 {type: income|expense, identifier_type, identifier}
     * @return array<string, mixed>|null 신청 (없으면 null)
     */
    private function cashReceiptRequest(string $method, mixed $input): ?array
    {
        if (! in_array($method, self::CASH_RECEIPT_METHODS, true) || ! is_array($input) || $this->settings->getCashReceiptProvider() === null) {
            return null;
        }

        $identifier = preg_replace('/\D/', '', (string) ($input['identifier'] ?? '')) ?? '';
        $type = in_array($input['type'] ?? null, ['income', 'expense'], true) ? $input['type'] : null;

        if ($type === null || $identifier === '') {
            return null;
        }

        return [
            'type' => $type,
            'identifier_type' => in_array($input['identifier_type'] ?? null, ['phone', 'business', 'card'], true) ? $input['identifier_type'] : ($type === 'expense' ? 'business' : 'phone'),
            'identifier_masked' => str_repeat('*', max(0, strlen($identifier) - 4)).substr($identifier, -4),
            'identifier_encrypted' => encrypt($identifier),
        ];
    }

    /**
     * PG 제공자의 결제창 진입 핸들러를 찾습니다.
     *
     * @param  string  $provider  PG id
     * @return string|null 핸들러 이름
     */
    private function resolvePgPaymentHandler(string $provider): ?string
    {
        foreach ($this->settings->getRegisteredPgProviders() as $entry) {
            if (($entry['id'] ?? null) === $provider) {
                $handler = $entry['payment_handler'] ?? null;

                return is_string($handler) && $handler !== '' ? $handler : null;
            }
        }

        return null;
    }

    /**
     * 원응답에서 민감 값(카드·계좌 원문·비밀 키)을 뺍니다.
     *
     * @param  mixed  $raw  원응답
     * @return array<string, mixed>|null 정리한 응답
     */
    private function sanitize(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $sensitive = ['secret', 'cardNumber', 'card_number', 'accountNumber', 'account_number', 'customerIdentityNumber', 'identifier', 'billingKey'];

        array_walk_recursive($raw, function (&$value, $key) use ($sensitive) {
            if (is_string($key) && in_array($key, $sensitive, true) && is_string($value) && strlen($value) > 4) {
                $value = str_repeat('*', strlen($value) - 4).substr($value, -4);
            }
        });

        return $raw;
    }
}
