<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 개인결제 링크 화면 데이터 요청
 *
 * 입력을 받지 않는다 — 링크 토큰 확인은 서비스가 한다(무효면 404).
 */
class ShowPersonalPaymentRequest extends FormRequest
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
     * @return array<string, array<int, string>> 규칙 (입력 없음)
     */
    public function rules(): array
    {
        return [];
    }
}
