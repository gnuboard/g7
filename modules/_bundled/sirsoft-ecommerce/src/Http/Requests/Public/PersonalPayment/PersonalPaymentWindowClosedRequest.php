<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 개인결제 결제창 닫힘 보고 요청 (`code` 선택)
 *
 * 코드 값은 컨트롤러가 영숫자·`_.-` 만 남기고 50자로 자른다 — 여기서는 문자열인지만 본다.
 */
class PersonalPaymentWindowClosedRequest extends FormRequest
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
     * @return array<string, array<int, string>> 규칙
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string'],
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
            'code' => __('sirsoft-ecommerce::validation.personal_payment.attributes.close_code'),
        ];
    }
}
