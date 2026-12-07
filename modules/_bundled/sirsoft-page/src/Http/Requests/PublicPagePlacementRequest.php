<?php

namespace Modules\Sirsoft\Page\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 공개 화면 노출 조회 요청 — 자리 키 하나를 받는다. 등록되지 않은 자리 키는 오류가 아니라 빈 목록이다.
 */
class PublicPagePlacementRequest extends FormRequest
{
    /**
     * 누구나 조회할 수 있습니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'position' => ['required', 'string', 'max:50'],
        ];
    }

    /**
     * 검증 오류 메시지
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'position.required' => __('sirsoft-page::validation.placement.position_required'),
        ];
    }

    /**
     * 검증 오류에 사용할 사용자 친화적 필드명
     *
     * @return array<string, string> 필드명 → 표시 이름
     */
    public function attributes(): array
    {
        return [
            'position' => __('sirsoft-page::validation.attributes.placement.position'),
        ];
    }
}
