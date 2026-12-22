<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 타임세일 노출 스위치 요청 — 목록 행의 노출 스위치 한 건.
 */
class TimeSaleVisibilityRequest extends FormRequest
{
    /**
     * 권한 판정은 라우트 미들웨어(time-sales.update)가 한다.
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
            'is_visible' => ['required', 'boolean'],
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 라벨을 반환합니다.
     *
     * @return array<string, string> 필드 키 => 라벨
     */
    public function attributes(): array
    {
        return [
            'is_visible' => __('sirsoft-ecommerce::validation.attributes.time_sale.is_visible'),
        ];
    }
}
