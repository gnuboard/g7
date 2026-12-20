<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 타임세일 공개 목록 요청
 */
class TimeSaleListRequest extends FormRequest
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
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['ongoing', 'upcoming'])],
        ];
    }
}
