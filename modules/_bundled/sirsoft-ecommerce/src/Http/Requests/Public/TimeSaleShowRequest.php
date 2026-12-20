<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 타임세일 공개 상세 요청 — 쿼리 입력이 없다. ID 는 라우트 파라미터로 받는다.
 */
class TimeSaleShowRequest extends FormRequest
{
    /**
     * 공개 API.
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
     * @return array<string, mixed> 규칙 (받는 입력 없음)
     */
    public function rules(): array
    {
        return [];
    }
}
