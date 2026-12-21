<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 개인결제 단건 동작 요청 (보내기·메모·입금 확인·환불·현금영수증·로그)
 *
 * 라우트 이름 끝(`send`·`memo`·`confirm-deposit`·`refunds`·`cash-receipt`·`logs`)으로 규칙을 고른다.
 */
class PersonalPaymentActionRequest extends FormRequest
{
    /**
     * 권한은 라우트 미들웨어가 본다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        $name = (string) ($this->route()?->getName() ?? '');

        return match (true) {
            str_ends_with($name, '.send') => [
                'channels' => ['required', 'array', 'min:1'],
                'channels.*' => ['string', Rule::in(['mail', 'sms', 'alimtalk'])],
                'is_updated' => ['nullable', 'boolean'],
            ],
            str_ends_with($name, '.memo') => [
                'admin_memo' => ['nullable', 'string', 'max:2000'],
            ],
            str_ends_with($name, '.confirm-deposit') => [
                'depositor_name' => ['nullable', 'string', 'max:100'],
                'amount' => ['required', 'numeric', 'min:0'],
            ],
            str_ends_with($name, '.refunds.store') => [
                'amount' => ['required', 'numeric', 'min:1'],
                'mileage_restore_amount' => ['nullable', 'numeric', 'min:0'],
                'reason' => ['nullable', 'string', 'max:500'],
                'method' => ['nullable', Rule::in(['pg', 'manual_transfer'])],
                'refund_bank_name' => ['nullable', 'string', 'max:50'],
                'refund_bank_account' => ['nullable', 'string', 'max:50'],
                'refund_bank_holder' => ['nullable', 'string', 'max:100'],
                'confirm_transferred' => ['nullable', 'boolean'],
            ],
            str_ends_with($name, '.cash-receipt.store') => [
                'type' => ['required', Rule::in(['income', 'expense'])],
                'identifier' => ['nullable', 'string', 'max:20'],
                'identifier_type' => ['nullable', Rule::in(['phone', 'business', 'card'])],
            ],
            str_ends_with($name, '.logs') => [
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'sort_order' => ['nullable', Rule::in(['asc', 'desc'])],
                'page' => ['nullable', 'integer', 'min:1'],
            ],
            default => [],
        };
    }

    /**
     * 사용자 정의 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'channels' => __('sirsoft-ecommerce::validation.personal_payment.attributes.channels'),
            'channels.*' => __('sirsoft-ecommerce::validation.personal_payment.attributes.channels'),
            'is_updated' => __('sirsoft-ecommerce::validation.personal_payment.attributes.is_updated'),
            'admin_memo' => __('sirsoft-ecommerce::validation.personal_payment.attributes.admin_memo'),
            'depositor_name' => __('sirsoft-ecommerce::validation.personal_payment.attributes.depositor_name'),
            'amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.amount'),
            'mileage_restore_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.mileage_restore_amount'),
            'reason' => __('sirsoft-ecommerce::validation.personal_payment.attributes.reason'),
            'method' => __('sirsoft-ecommerce::validation.personal_payment.attributes.method'),
            'refund_bank_name' => __('sirsoft-ecommerce::validation.personal_payment.attributes.refund_bank_name'),
            'refund_bank_account' => __('sirsoft-ecommerce::validation.personal_payment.attributes.refund_bank_account'),
            'refund_bank_holder' => __('sirsoft-ecommerce::validation.personal_payment.attributes.refund_bank_holder'),
            'confirm_transferred' => __('sirsoft-ecommerce::validation.personal_payment.attributes.confirm_transferred'),
            'identifier' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier'),
            'identifier_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier_type'),
            'sort_order' => __('sirsoft-ecommerce::validation.personal_payment.attributes.sort_order'),
        ];
    }
}
