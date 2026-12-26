<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\User\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 회원 마이페이지 개인결제 목록 요청 (`?status=`·`?per_page=`)
 *
 * 본인 것만 보이는 범위는 컨트롤러가 로그인 회원으로 정한다.
 */
class MyPersonalPaymentListRequest extends FormRequest
{
    /**
     * 인증은 라우트 미들웨어가 본다.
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
            'status' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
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
            'status' => __('sirsoft-ecommerce::validation.personal_payment.attributes.status'),
        ];
    }
}
