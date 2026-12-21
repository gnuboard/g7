<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 개인결제 관리자 조회 요청 (상세·원 주문의 연결 개인결제)
 *
 * 입력을 받지 않는다 — 대상은 경로의 결제 번호·주문이 정한다.
 */
class PersonalPaymentShowRequest extends FormRequest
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
     * @return array<string, array<int, string>> 규칙 (입력 없음)
     */
    public function rules(): array
    {
        return [];
    }
}
