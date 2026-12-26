<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 개인결제 작성·수정 화면 기본값 요청 (`?copy=`·`?order=`·`?payment_number=`)
 *
 * 세 값 모두 번호 문자열이다. 없는 번호는 서비스가 채움 없이(빈 값으로) 넘긴다.
 */
class PersonalPaymentFormMetaRequest extends FormRequest
{
    /**
     * 권한은 라우트 미들웨어(`personal-payments.read`)가 본다.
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
     * @return array<string, array<int, string>> 규칙
     */
    public function rules(): array
    {
        return [
            'copy' => ['nullable', 'string', 'max:50'],
            'order' => ['nullable', 'string', 'max:50'],
            'payment_number' => ['nullable', 'string', 'max:50'],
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
            'copy' => __('sirsoft-ecommerce::validation.personal_payment.attributes.copy'),
            'order' => __('sirsoft-ecommerce::validation.personal_payment.attributes.order_number'),
            'payment_number' => __('sirsoft-ecommerce::validation.personal_payment.attributes.payment_number'),
        ];
    }
}
