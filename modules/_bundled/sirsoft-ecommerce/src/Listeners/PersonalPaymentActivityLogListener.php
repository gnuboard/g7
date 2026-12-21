<?php

declare(strict_types=1);

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\ActivityLog\Traits\ResolvesActivityLogType;
use App\Contracts\Extension\HookListenerInterface;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;

/**
 * 개인결제 활동 로그 (S21)
 *
 * 생성·수정(바뀐 칸 전→후)·링크 재발급·발송(채널)·취소·삭제·결제 시작·결제 완료·입금 확인·환불·현금영수증 발급/취소·
 * 메모 수정·만료·승인 취소를 `Log::channel('activity')` 로 남긴다. 행위자는 코어가 `Auth::id()` 로 채운다.
 *
 * 모두 동기 구독이다 — 관리자 상세는 처리 직후 로그 표를 다시 부르므로, 큐로 돌면 방금 한 일이 표에 없다.
 * 금액·상태 같은 값은 properties 에 원값으로 두고, 문구에는 번호만 담는다(표시 로케일은 볼 때 정한다).
 */
class PersonalPaymentActivityLogListener implements HookListenerInterface
{
    use ResolvesActivityLogType;

    /** 설명 키 접두사 */
    private const PREFIX = 'sirsoft-ecommerce::activity_log.description.personal_payment_';

    /**
     * 구독 훅
     *
     * @return array<string, array<string, mixed>> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        $hook = fn (string $method) => ['method' => $method, 'priority' => 20, 'sync' => true];

        return [
            'sirsoft-ecommerce.personal_payment.after_create' => $hook('handleCreated'),
            'sirsoft-ecommerce.personal_payment.after_update' => $hook('handleUpdated'),
            'sirsoft-ecommerce.personal_payment.after_update_memo' => $hook('handleMemoUpdated'),
            'sirsoft-ecommerce.personal_payment.after_regenerate_link' => $hook('handleLinkRegenerated'),
            'sirsoft-ecommerce.personal_payment.after_send' => $hook('handleSent'),
            'sirsoft-ecommerce.personal_payment.after_cancel' => $hook('handleCancelled'),
            'sirsoft-ecommerce.personal_payment.after_delete' => $hook('handleDeleted'),
            'sirsoft-ecommerce.personal_payment.after_payment_start' => $hook('handlePaymentStarted'),
            'sirsoft-ecommerce.personal_payment.after_deposit_awaiting' => $hook('handleDepositAwaiting'),
            'sirsoft-ecommerce.personal_payment.after_payment_complete' => $hook('handlePaid'),
            'sirsoft-ecommerce.personal_payment.after_confirm_deposit' => $hook('handleDepositConfirmed'),
            'sirsoft-ecommerce.personal_payment.after_deposit_after_close' => $hook('handleDepositAfterClose'),
            'sirsoft-ecommerce.personal_payment.after_void_approval' => $hook('handleVoided'),
            'sirsoft-ecommerce.personal_payment.after_refund' => $hook('handleRefunded'),
            'sirsoft-ecommerce.personal_payment.after_refund_failed' => $hook('handleRefundFailed'),
            'sirsoft-ecommerce.personal_payment.after_cash_receipt' => $hook('handleCashReceipt'),
            'sirsoft-ecommerce.personal_payment.after_expire' => $hook('handleExpired'),
        ];
    }

    /**
     * 기본 핸들러 (미사용)
     *
     * @param  mixed  ...$args  인수
     * @return void
     */
    public function handle(...$args): void {}

    /**
     * 생성
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function handleCreated(PersonalPayment $payment): void
    {
        $this->write($payment, 'create', [
            'amount' => (float) $payment->amount,
            'recipient_type' => $payment->user_id !== null ? 'member' : 'guest',
            'order_id' => $payment->order_id,
            'allowed_payment_methods' => $payment->allowed_payment_methods,
        ]);
    }

    /**
     * 수정 (바뀐 칸 전→후 — 휴대폰·이메일은 가린 값으로 들어온다)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<int, array{field: string, old: mixed, new: mixed}>  $changes  바뀐 칸
     * @return void
     */
    public function handleUpdated(PersonalPayment $payment, array $changes = []): void
    {
        $this->write($payment, 'update', ['changes' => $changes], [
            'changes' => array_map(fn (array $c) => [
                'field' => $c['field'],
                'label_key' => 'sirsoft-ecommerce::activity_log.fields.personal_payment.'.$c['field'],
                'old' => is_scalar($c['old']) || $c['old'] === null ? $c['old'] : json_encode($c['old']),
                'new' => is_scalar($c['new']) || $c['new'] === null ? $c['new'] : json_encode($c['new']),
                'type' => 'text',
            ], $changes),
        ]);
    }

    /**
     * 메모 수정
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function handleMemoUpdated(PersonalPayment $payment): void
    {
        $this->write($payment, 'memo_update');
    }

    /**
     * 링크 재발급
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function handleLinkRegenerated(PersonalPayment $payment): void
    {
        $this->write($payment, 'regenerate_link');
    }

    /**
     * 발송
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<int, array<string, mixed>>  $results  채널별 결과
     * @param  bool  $isUpdated  수정 뒤 재발송인지
     * @return void
     */
    public function handleSent(PersonalPayment $payment, array $results = [], bool $isUpdated = false): void
    {
        $this->write($payment, 'send', ['results' => $results, 'is_updated' => $isUpdated], [
            'channels' => implode(', ', array_map(fn ($r) => $r['channel'].':'.$r['status'], $results)),
        ]);
    }

    /**
     * 결제 전 취소
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function handleCancelled(PersonalPayment $payment): void
    {
        $this->write($payment, 'cancel');
    }

    /**
     * 삭제
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function handleDeleted(PersonalPayment $payment): void
    {
        $this->write($payment, 'delete');
    }

    /**
     * 결제 시작
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  시도
     * @return void
     */
    public function handlePaymentStarted(PersonalPayment $payment, PersonalPaymentTransaction $transaction): void
    {
        // 비회원 개인결제는 동의해야 결제를 시작할 수 있다(결제 시작 요청 검증) — 동의한 글의 해시를 남긴다(비회원 주문의 order_meta 기록과 같은 값). 시각은 로그 시각이다
        $consentText = app(PersonalPaymentCheckoutService::class)->guestPrivacyConsentText($payment);

        $this->write($payment, 'payment_start', [
            'payment_method' => $transaction->payment_method,
            'pg_provider' => $transaction->pg_provider,
            'pg_amount' => (float) $transaction->pg_amount,
            'mileage_amount' => (float) $transaction->mileage_amount,
        ] + ($consentText !== null ? ['guest_privacy_consent' => ['text_hash' => hash('sha256', $consentText)]] : []));
    }

    /**
     * 입금 대기
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  시도
     * @return void
     */
    public function handleDepositAwaiting(PersonalPayment $payment, PersonalPaymentTransaction $transaction): void
    {
        $this->write($payment, 'deposit_awaiting', ['payment_method' => $transaction->payment_method, 'pg_amount' => (float) $transaction->pg_amount]);
    }

    /**
     * 결제 완료
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @param  array<string, mixed>  $extra  부가
     * @return void
     */
    public function handlePaid(PersonalPayment $payment, PersonalPaymentTransaction $transaction, array $extra = []): void
    {
        $this->write($payment, 'paid', [
            'payment_method' => $transaction->payment_method,
            'pg_provider' => $transaction->pg_provider,
            'transaction_id' => $transaction->transaction_id,
            'amount' => (float) $transaction->amount,
            'mileage_amount' => (float) $transaction->mileage_amount,
            'mileage_earned' => $extra['mileage_earned'] ?? 0,
            'mileage_earn_skipped_reason' => $extra['mileage_earn_skipped_reason'] ?? null,
        ]);
    }

    /**
     * 무통장 입금 확인
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @return void
     */
    public function handleDepositConfirmed(PersonalPayment $payment, PersonalPaymentTransaction $transaction): void
    {
        $this->write($payment, 'deposit_confirm', ['depositor_name' => $transaction->depositor_name, 'amount' => (float) $transaction->pg_amount]);
    }

    /**
     * 기한·취소 뒤 입금
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $info  입금 정보
     * @return void
     */
    public function handleDepositAfterClose(PersonalPayment $payment, array $info = []): void
    {
        $this->write($payment, 'deposit_after_close', $info, ['amount' => (string) ($info['amount'] ?? '')]);
    }

    /**
     * 승인 취소 (이중 승인·금액 불일치)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @param  bool  $success  취소 성공 여부
     * @param  string|null  $transactionId  취소한 승인
     * @return void
     */
    public function handleVoided(PersonalPayment $payment, PersonalPaymentTransaction $transaction, bool $success = false, ?string $transactionId = null): void
    {
        $this->write($payment, $success ? 'void' : 'void_failed', ['transaction_id' => $transactionId, 'pg_provider' => $transaction->pg_provider]);
    }

    /**
     * 환불
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentRefund  $refund  환불
     * @param  array<string, mixed>  $extra  부가
     * @return void
     */
    public function handleRefunded(PersonalPayment $payment, PersonalPaymentRefund $refund, array $extra = []): void
    {
        $this->write($payment, 'refund', [
            'refund_number' => $refund->refund_number,
            'amount' => (float) $refund->amount,
            'pg_amount' => (float) $refund->pg_amount,
            'mileage_restore_amount' => (float) $refund->mileage_restore_amount,
            'method' => $refund->method?->value,
            'mileage_reclaimed' => $extra['mileage_reclaimed'] ?? 0,
            'mileage_reclaim_shortfall' => $extra['mileage_reclaim_shortfall'] ?? 0,
        ], ['refund_number' => $refund->refund_number]);
    }

    /**
     * 환불 실패
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentRefund  $refund  환불
     * @return void
     */
    public function handleRefundFailed(PersonalPayment $payment, PersonalPaymentRefund $refund): void
    {
        $this->write($payment, 'refund_failed', ['refund_number' => $refund->refund_number, 'error_code' => $refund->pg_error_code], ['refund_number' => $refund->refund_number]);
    }

    /**
     * 현금영수증 발급·취소
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentCashReceipt  $receipt  이력
     * @param  string  $kind  issue·cancel
     * @param  bool  $success  성공 여부
     * @return void
     */
    public function handleCashReceipt(PersonalPayment $payment, PersonalPaymentCashReceipt $receipt, string $kind = 'issue', bool $success = false): void
    {
        $this->write($payment, 'cash_receipt_'.$kind.($success ? '' : '_failed'), [
            'amount' => (float) $receipt->amount,
            'provider' => $receipt->provider,
            'error_code' => $receipt->error_code,
        ]);
    }

    /**
     * 만료
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function handleExpired(PersonalPayment $payment): void
    {
        $this->write($payment, 'expire');
    }

    /**
     * 로그 한 줄을 씁니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string  $event  사건 (설명 키 꼬리)
     * @param  array<string, mixed>  $properties  원값
     * @param  array<string, mixed>  $params  문구 치환 값 (번호는 자동)
     * @return void
     */
    private function write(PersonalPayment $payment, string $event, array $properties = [], array $params = []): void
    {
        $this->logActivity('personal_payment.'.$event, [
            'loggable' => $payment,
            'description_key' => self::PREFIX.$event,
            'description_params' => array_filter(['payment_number' => $payment->payment_number] + $params, fn ($v) => ! is_array($v)),
            'properties' => ['payment_number' => $payment->payment_number, 'status' => $payment->status?->value] + $properties,
            'changes' => $params['changes'] ?? null,
        ]);
    }
}
