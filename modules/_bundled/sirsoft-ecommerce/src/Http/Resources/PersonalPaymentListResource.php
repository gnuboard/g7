<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentNotificationData;

/**
 * 개인결제 관리자 목록 행
 *
 * 목록에서는 연락처를 가린 값으로만 싣는다(상세에서 원문). 행 메뉴의 상태별 노출은 `abilities` 가 정한다.
 *
 * @mixin PersonalPayment
 */
class PersonalPaymentListResource extends BaseApiResource
{
    /**
     * 행 배열을 만듭니다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 행
     */
    public function toArray(Request $request): array
    {
        /** @var PersonalPayment $payment */
        $payment = $this->resource;
        $status = $payment->status;
        $settled = $payment->relationLoaded('transactions')
            ? $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid())
                ?? $payment->transactions->sortByDesc('id')->first(fn (PersonalPaymentTransaction $t) => $t->status->value === 'waiting_deposit')
            : null;
        $resolver = app(PaymentMethodResolver::class);
        $service = app(PersonalPaymentService::class);
        $user = $request->user();

        $canUpdate = PermissionHelper::check('sirsoft-ecommerce.personal-payments.update', $user);
        $canDelete = PermissionHelper::check('sirsoft-ecommerce.personal-payments.delete', $user);
        $editBlock = $service->editBlockReason($payment);
        $deleteBlock = $service->deleteBlockReason($payment);

        return [
            'id' => $payment->id,
            'payment_number' => $payment->payment_number,
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_variant' => $status->variant(),
            'title' => $payment->title,
            'amount' => (float) $payment->amount,
            'amount_formatted' => ecommerce_format_price((float) $payment->amount, (string) $payment->currency),
            'currency' => $payment->currency,
            'tax_type' => $payment->tax_type?->value,
            'tax_type_label' => $payment->tax_type?->label(),
            'recipient' => [
                'type' => $payment->user_id !== null ? 'member' : 'guest',
                'name' => $payment->recipient_name,
                'phone_masked' => PersonalPaymentNotificationData::maskPhone((string) $payment->recipient_phone),
                'email_masked' => $payment->recipient_email ? PersonalPaymentNotificationData::maskEmail((string) $payment->recipient_email) : null,
                'user_uuid' => $payment->user?->uuid,
                'user_name' => $payment->user?->name,
            ],
            'order' => $payment->order !== null ? ['order_number' => $payment->order->order_number] : null,
            'created_at' => $this->formatDateTimeStringForUser($payment->created_at),
            'expires_at' => $this->formatDateTimeStringForUser($payment->expires_at),
            'is_past_due' => $payment->isPastDue(),
            'paid_at' => $this->formatDateTimeStringForUser($payment->paid_at),
            'payment_method' => $settled?->payment_method,
            'payment_method_label' => $settled !== null ? $resolver->label((string) $settled->payment_method) : null,
            'pg_provider' => $settled?->pg_provider,
            'transaction_id' => $settled?->transaction_id,
            'refunded_amount' => (float) $payment->refunded_amount,
            'refunded_amount_formatted' => ecommerce_format_price((float) $payment->refunded_amount, (string) $payment->currency),
            'mileage_used_amount' => (float) $payment->mileage_used_amount,
            'mileage_earn_amount' => (float) $payment->mileage_earn_amount,
            'creator_name' => $payment->creator?->name,
            'allowed_payment_methods' => array_map(fn ($id) => ['id' => $id, 'name' => $resolver->label((string) $id)], (array) $payment->allowed_payment_methods),
            'edit_block_reason' => $editBlock,
            'abilities' => [
                'can_edit' => $canUpdate && $editBlock === null,
                'can_copy' => $canUpdate,
                'can_send' => $canUpdate && $status === PersonalPaymentStatusEnum::PENDING,
                'can_copy_link' => $status->isOpen(),
                'can_extend' => $canUpdate && $status === PersonalPaymentStatusEnum::PENDING && ! $payment->isPastDue(),
                'can_cancel' => $canUpdate && $status->isOpen() && ! $payment->isPaymentInProgress(),
                'can_delete' => $canDelete && $deleteBlock === null,
            ],
        ];
    }
}
