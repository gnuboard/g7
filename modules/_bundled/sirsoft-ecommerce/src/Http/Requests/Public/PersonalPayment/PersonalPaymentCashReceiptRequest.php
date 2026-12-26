<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 결제 완료 뒤 고객 현금영수증 신청 요청
 */
class PersonalPaymentCashReceiptRequest extends FormRequest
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
            'type' => ['required', Rule::in(['income', 'expense'])],
            'identifier_type' => ['nullable', Rule::in(['phone', 'business', 'card'])],
            'identifier' => ['required', 'string', 'max:20', 'regex:/^[0-9\-]+$/'],
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 표시명을 반환합니다.
     *
     * @return array<string, string> 필드 키 → 표시명
     */
    public function attributes(): array
    {
        return [
            'type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.receipt_type'),
            'identifier_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier_type'),
            'identifier' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier'),
        ];
    }
}
