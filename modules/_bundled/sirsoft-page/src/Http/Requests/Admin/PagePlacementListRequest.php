<?php

namespace Modules\Sirsoft\Page\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 화면 노출 관리 조회 요청 — 자리 목록, 자리별 항목 목록.
 *
 * 자리 키는 등록 여부를 보지 않는다. 등록되지 않은 자리(자리를 더한 확장을 껐을 때)의 남은 항목도 확인하고 뺄 수 있어야 한다.
 */
class PagePlacementListRequest extends FormRequest
{
    /**
     * 권한 체크는 라우트의 permission 미들웨어에서 수행됩니다.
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
            'position' => ['sometimes', 'nullable', 'string', 'max:50'],
            'page_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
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
            'page_id' => __('sirsoft-page::validation.attributes.placement.page_id'),
        ];
    }
}
