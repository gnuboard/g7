<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 개인결제 결제 시작 요청 (공개 — 링크 토큰이 권한이다)
 */
class PayPersonalPaymentRequest extends FormRequest
{
    /**
     * 링크 토큰 확인은 서비스가 한다.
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
        return [
            'payment_method' => ['nullable', 'string', 'max:50'],
            'expected_amount' => ['required', 'numeric', 'min:0'],
            'mileage_amount' => ['nullable', 'integer', 'min:0'],
            'cash_receipt' => ['nullable', 'array'],
            'cash_receipt.type' => ['nullable', Rule::in(['income', 'expense'])],
            'cash_receipt.identifier_type' => ['nullable', Rule::in(['phone', 'business', 'card'])],
            'cash_receipt.identifier' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\-]*$/'],
            'depositor_name' => ['nullable', 'string', 'max:100'],
            'bank_account' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * 사용자 정의 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'payment_method' => __('sirsoft-ecommerce::validation.personal_payment.attributes.payment_method'),
            'expected_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.expected_amount'),
            'mileage_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.mileage_amount'),
            'cash_receipt' => __('sirsoft-ecommerce::validation.personal_payment.attributes.cash_receipt'),
            'cash_receipt.type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.receipt_type'),
            'cash_receipt.identifier_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier_type'),
            'cash_receipt.identifier' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier'),
            'depositor_name' => __('sirsoft-ecommerce::validation.personal_payment.attributes.depositor_name'),
            'bank_account' => __('sirsoft-ecommerce::validation.personal_payment.attributes.bank_account'),
        ];
    }
}
