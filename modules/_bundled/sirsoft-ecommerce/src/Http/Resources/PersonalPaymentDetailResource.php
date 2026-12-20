<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Helpers\PermissionHelper;
use App\Helpers\TimezoneHelper;
use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCashReceiptService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;

/**
 * 개인결제 관리자 상세 (수정 화면도 이 응답을 쓴다)
 *
 * 결제 링크 주소(`link_url`)는 이 응답에서만 싣는다. 낙관적 잠금용 `updated_at_raw`(UTC ISO)를 함께 준다.
 *
 * @mixin PersonalPayment
 */
class PersonalPaymentDetailResource extends BaseApiResource
{
    /**
     * 상세 배열을 만듭니다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 상세
     */
    public function toArray(Request $request): array
    {
        /** @var PersonalPayment $payment */
        $payment = $this->resource;
        $service = app(PersonalPaymentService::class);
        $resolver = app(PaymentMethodResolver::class);
        $user = $request->user();
        $status = $payment->status;
        $currency = (string) $payment->currency;

        $canUpdate = PermissionHelper::check('sirsoft-ecommerce.personal-payments.update', $user);
        $canDelete = PermissionHelper::check('sirsoft-ecommerce.personal-payments.delete', $user);
        $canRefund = PermissionHelper::check('sirsoft-ecommerce.personal-payments.refund', $user);
        $editBlock = $service->editBlockReason($payment);
        $deleteBlock = $service->deleteBlockReason($payment);

        $paid = $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid());
        $waiting = $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->status === PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT);
        $current = $paid ?? $waiting;
        $cashReceipts = app(PersonalPaymentCashReceiptService::class);
        $hasCashMethod = $paid !== null && in_array($paid->payment_method, PersonalPaymentCashReceiptService::METHODS, true);
        $activeReceipt = $cashReceipts->summary($payment);
        // 관리자 상세 응답만 이 Resource 를 쓴다 — 게이트는 관리자 컨트롤러 도달·본인 열람일 때만 true
        $canExposeEmail = $this->canExposeMemberEmail($request, $payment->user_id !== null ? (int) $payment->user_id : null);

        return [
            'id' => $payment->id,
            'payment_number' => $payment->payment_number,
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_variant' => $status->variant(),
            'title' => $payment->title,
            'content' => $payment->content,
            'amount' => (float) $payment->amount,
            'amount_formatted' => ecommerce_format_price((float) $payment->amount, $currency),
            'currency' => $currency,
            'tax_type' => $payment->tax_type?->value,
            'tax_type_label' => $payment->tax_type?->label(),
            'expires_at' => $this->formatDateTimeStringForUser($payment->expires_at),
            'expires_at_site' => $this->formatDateTimeStringForSite($payment->expires_at),
            'is_past_due' => $payment->isPastDue(),
            'is_in_progress' => $payment->isPaymentInProgress(),
            'created_at' => $this->formatDateTimeStringForUser($payment->created_at),
            'updated_at' => $this->formatDateTimeStringForUser($payment->updated_at),
            'updated_at_raw' => $payment->updated_at?->copy()->utc()->toIso8601String(),
            'paid_at' => $this->formatDateTimeStringForUser($payment->paid_at),
            'refunded_at' => $this->formatDateTimeStringForUser($payment->refunded_at),
            'cancelled_at' => $this->formatDateTimeStringForUser($payment->cancelled_at),
            'creator_name' => $payment->creator?->name,
            'recipient' => [
                'type' => $payment->user_id !== null ? 'member' : 'guest',
                'name' => $payment->recipient_name,
                'phone' => $payment->recipient_phone,
                'email' => $canExposeEmail ? $payment->recipient_email : null,
                'locale' => $payment->recipient_locale,
                'user_uuid' => $payment->user?->uuid,
                'user_name' => $payment->user?->name,
                'user_email' => $canExposeEmail ? $payment->user?->email : null,
            ],
            'order' => $payment->order !== null ? [
                'order_number' => $payment->order->order_number,
                'orderer_name' => $payment->order->getOrdererName(),
                'total_amount' => (float) $payment->order->total_amount,
                'total_amount_formatted' => ecommerce_format_price((float) $payment->order->total_amount, $currency),
                'order_status' => $payment->order->order_status?->value,
                'order_status_label' => $payment->order->order_status?->label(),
                'ordered_at' => $this->formatDateTimeStringForUser($payment->order->ordered_at),
            ] : null,
            'allowed_payment_methods' => array_map(fn ($id) => ['id' => $id, 'name' => $resolver->label((string) $id)], (array) $payment->allowed_payment_methods),
            'admin_memo' => $payment->admin_memo,
            'link_url' => $service->linkUrl($payment),
            'paid_amount' => (float) $payment->paid_amount,
            'paid_amount_formatted' => ecommerce_format_price((float) $payment->paid_amount, $currency),
            'refunded_amount' => (float) $payment->refunded_amount,
            'refunded_amount_formatted' => ecommerce_format_price((float) $payment->refunded_amount, $currency),
            'refundable_amount' => $payment->refundableAmount(),
            'refundable_amount_formatted' => ecommerce_format_price($payment->refundableAmount(), $currency),
            'payment' => $current !== null ? $this->transactionArray($current, $resolver, $currency) : null,
            'transactions' => $payment->transactions->sortByDesc('id')->values()->map(fn (PersonalPaymentTransaction $t) => $this->transactionArray($t, $resolver, $currency))->all(),
            'refunds' => $payment->refunds->sortByDesc('id')->values()->map(fn (PersonalPaymentRefund $r) => [
                'refund_number' => $r->refund_number,
                'amount' => (float) $r->amount,
                'amount_formatted' => ecommerce_format_price((float) $r->amount, $currency),
                'pg_amount' => (float) $r->pg_amount,
                'mileage_restore_amount' => (float) $r->mileage_restore_amount,
                'mileage_earn_reclaim_amount' => (float) $r->mileage_earn_reclaim_amount,
                'reason' => $r->reason,
                'method' => $r->method?->value,
                'method_label' => $r->method?->label(),
                'status' => $r->status?->value,
                'status_label' => $r->status?->label(),
                'pg_error_code' => $r->pg_error_code,
                'pg_error_message' => $r->pg_error_message,
                'processor_name' => $r->processor?->name,
                'refunded_at' => $this->formatDateTimeStringForUser($r->refunded_at),
                'created_at' => $this->formatDateTimeStringForUser($r->created_at),
            ])->all(),
            'cash_receipt' => [
                'provider_available' => $cashReceipts->provider() !== null,
                'eligible' => $hasCashMethod,
                'active' => $activeReceipt,
                'request' => $paid !== null && is_array($paid->cash_receipt_request) ? [
                    'type' => $paid->cash_receipt_request['type'] ?? null,
                    'identifier_type' => $paid->cash_receipt_request['identifier_type'] ?? null,
                    'identifier_masked' => $paid->cash_receipt_request['identifier_masked'] ?? null,
                ] : null,
                'history' => $payment->cashReceipts->sortByDesc('id')->values()->map(fn (PersonalPaymentCashReceipt $c) => [
                    'transaction_type' => $c->transaction_type?->value,
                    'receipt_type' => $c->receipt_type?->value,
                    'amount' => (float) $c->amount,
                    'amount_formatted' => ecommerce_format_price((float) $c->amount, $currency),
                    'identifier_masked' => $c->identifier_masked,
                    'issue_status' => $c->issue_status?->value,
                    'issue_number' => $c->issue_number,
                    'receipt_url' => $c->receipt_url,
                    'error_code' => $c->error_code,
                    'error_message' => $c->error_message,
                    'issued_at' => $this->formatDateTimeStringForUser($c->issued_at),
                    'created_at' => $this->formatDateTimeStringForUser($c->created_at),
                ])->all(),
            ],
            'mileage' => $this->mileageArray($payment, $paid),
            'edit_block_reason' => $editBlock,
            'delete_block_reason' => $deleteBlock,
            'abilities' => [
                'can_edit' => $canUpdate && $editBlock === null,
                'can_update' => $canUpdate,
                'can_copy' => $canUpdate,
                'can_send' => $canUpdate && $status->isOpen(),
                'can_regenerate_link' => $canUpdate && $status->isOpen(),
                'can_cancel' => $canUpdate && $status->isOpen() && ! $payment->isPaymentInProgress(),
                'can_delete' => $canDelete && $deleteBlock === null,
                'can_confirm_deposit' => $canUpdate && $status === PersonalPaymentStatusEnum::WAITING_DEPOSIT && $waiting?->payment_method === 'dbank',
                'can_refund' => $canRefund && $status->isRefundable() && $payment->refundableAmount() > 0,
                'can_issue_cash_receipt' => $canUpdate && $status->isRefundable() && $hasCashMethod && $activeReceipt === null && $cashReceipts->provider() !== null,
                'can_cancel_cash_receipt' => $canUpdate && $activeReceipt !== null,
                'can_reissue_cash_receipt' => $canUpdate && $activeReceipt !== null,
            ],
        ];
    }

    /**
     * 거래 한 건을 배열로 만듭니다.
     *
     * @param  PersonalPaymentTransaction  $t  거래
     * @param  PaymentMethodResolver  $resolver  결제수단 이름
     * @param  string  $currency  통화
     * @return array<string, mixed> 거래
     */
    private function transactionArray(PersonalPaymentTransaction $t, PaymentMethodResolver $resolver, string $currency): array
    {
        return [
            'payment_method' => $t->payment_method,
            'payment_method_label' => $t->payment_method === 'mileage' ? __('sirsoft-ecommerce::messages.personal_payment.mileage_payment') : $resolver->label((string) $t->payment_method),
            'pg_provider' => $t->pg_provider,
            'status' => $t->status->value,
            'status_label' => $t->status->label(),
            'amount' => (float) $t->amount,
            'pg_amount' => (float) $t->pg_amount,
            'pg_amount_formatted' => ecommerce_format_price((float) $t->pg_amount, $currency),
            'mileage_amount' => (float) $t->mileage_amount,
            'transaction_id' => $t->transaction_id,
            'approval_number' => $t->approval_number,
            'card_name' => $t->card_name,
            'card_number_masked' => $t->card_number_masked,
            'installment_months' => $t->installment_months,
            'vbank_name' => $t->vbank_name ?? ($t->deposit_bank_account['bank_name'] ?? null),
            'vbank_number' => $t->vbank_number ?? ($t->deposit_bank_account['account_number'] ?? null),
            'vbank_holder' => $t->vbank_holder ?? ($t->deposit_bank_account['account_holder'] ?? null),
            'vbank_due_at' => $this->formatDateTimeStringForUser($t->vbank_due_at),
            'depositor_name' => $t->depositor_name,
            'receipt_url' => $t->receipt_url,
            'pg_error_code' => $t->pg_error_code,
            'paid_at' => $this->formatDateTimeStringForUser($t->paid_at),
            'created_at' => $this->formatDateTimeStringForUser($t->created_at),
        ];
    }

    /**
     * 마일리지 카드 값을 만듭니다. (N-3)
     *
     * - `use_status`: 쓴 마일리지의 상태 — 결제 전·입금 대기 중에는 차감해 둔 「보류」(`held`), 결제가 끝나면 「확정」(`confirmed`),
     *   결제 없이 전부 돌려줬으면 「복원」(`restored`). 쓰지 않았으면 null.
     * - `earn_skipped_reason`: 결제가 끝났는데 적립 예정분을 적립하지 않은 사유 — `no_earn_payment_method`(적립 제외 수단)·
     *   `points_used`(마일리지 사용 건 적립 제외). 판정 결과는 활동 로그에만 남으므로 결제 완료 때와 같은 규칙
     *   (`UserMileageService::earnForPersonalPayment`)으로 지금 다시 판정한다 — 적립이 이미 있으면 null.
     * - 거래마다 `category`(회원 마일리지 내역 화면의 유형 필터 값)·`date`(보는 사람 시간대 날짜)를 실어 그 화면을 이 거래로 걸러 연다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction|null  $paid  결제 완료 거래
     * @return array<string, mixed> 마일리지 카드
     */
    private function mileageArray(PersonalPayment $payment, ?PersonalPaymentTransaction $paid): array
    {
        $ledger = $payment->user_id !== null ? app(UserMileageService::class)->personalPaymentLedger($payment) : collect();
        $used = (float) $payment->mileage_used_amount;
        $restored = (float) $payment->mileage_use_restored_amount;

        $useStatus = null;
        if ($used > 0) {
            $useStatus = $paid !== null ? 'confirmed' : ($restored >= $used ? 'restored' : 'held');
        }

        return [
            'is_member' => $payment->user_id !== null,
            'user_id' => $payment->user_id,
            'allow_use' => (bool) $payment->allow_mileage_use,
            'earn_amount' => (float) $payment->mileage_earn_amount,
            'used_amount' => $used,
            'use_status' => $useStatus,
            'earned_amount' => (float) $payment->mileage_earned_amount,
            'earn_skipped_reason' => $this->earnSkippedReason($payment, $paid),
            'earn_reclaimed_amount' => (float) $payment->mileage_earn_reclaimed_amount,
            'use_restored_amount' => $restored,
            'transactions' => $ledger->map(fn ($tx) => [
                'id' => $tx->id,
                'type' => $tx->type?->value,
                'type_label' => $tx->type?->label(),
                'category' => $tx->type?->userDisplayCategory(),
                'amount' => (float) $tx->amount,
                'description' => $tx->description,
                'date' => TimezoneHelper::toUserDateString($tx->created_at),
                'created_at' => $this->formatDateTimeStringForUser($tx->created_at),
            ])->values()->all(),
        ];
    }

    /**
     * 결제 완료 건의 적립 제외 사유를 판정합니다. (결제 완료 때의 `earnForPersonalPayment` 와 같은 규칙)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction|null  $paid  결제 완료 거래
     * @return string|null 사유 (`no_earn_payment_method`·`points_used`) — 제외되지 않았거나 판정 대상이 아니면 null
     */
    private function earnSkippedReason(PersonalPayment $payment, ?PersonalPaymentTransaction $paid): ?string
    {
        if ($paid === null || $payment->user_id === null || (float) $payment->mileage_earn_amount <= 0 || (float) $payment->mileage_earned_amount > 0) {
            return null;
        }

        $settings = app(EcommerceSettingsService::class);
        if (in_array((string) $paid->payment_method, (array) $settings->getSetting('mileage.no_earn_payment_methods', []), true)) {
            return 'no_earn_payment_method';
        }

        if ((float) $paid->mileage_amount > 0 && (bool) $settings->getSetting('mileage.no_earn_when_points_used', false)) {
            return 'points_used';
        }

        return null;
    }
}
