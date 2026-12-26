<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 개인결제 기본 적립 마일리지 미리보기 요청 (`?amount=`)
 */
class PersonalPaymentMileagePreviewRequest extends FormRequest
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
     * 검증 규칙 (음수는 컨트롤러가 0 으로 본다)
     *
     * @return array<string, array<int, string>> 규칙
     */
    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'numeric'],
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
            'amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.amount'),
        ];
    }
}
