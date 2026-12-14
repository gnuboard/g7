<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionAfterEnd;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionStatus;

/**
 * 관리자 기획전 목록 요청
 */
class ExhibitionListRequest extends FormRequest
{
    /**
     * 권한은 라우트의 permission 미들웨어가 확인합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'status' => ['nullable', 'string', Rule::in(ExhibitionStatus::values())],
            'is_visible' => ['nullable', 'in:0,1,true,false'],
            'exhibition_category_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:200'],
            // 검색어를 찾을 칸 — all 은 제목·주소 이름 둘 다(기본)
            'search_field' => ['nullable', 'string', 'in:all,title,slug'],
            // 기간 필터 기준 칸(기본 등록일)과 날짜 범위 — 날짜는 목록이 그리는 사이트 시간대의 하루로 자른다
            'date_type' => ['nullable', 'string', 'in:created_at,starts_at,ends_at'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'after_end' => ['nullable', 'string', Rule::in(ExhibitionAfterEnd::values())],
            'sort_by' => ['nullable', 'string', 'in:created_at,starts_at,ends_at,view_count'],
            'sort_order' => ['nullable', 'string', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition.list_validation_rules', $rules, $this);
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.exhibition.attributes.'.$key);

        return [
            'status' => $a('status'),
            'is_visible' => $a('is_visible'),
            'exhibition_category_id' => $a('category'),
            'search' => $a('search'),
            'search_field' => $a('search_field'),
            'date_type' => $a('date_type'),
            'start_date' => $a('start_date'),
            'end_date' => $a('end_date'),
            'after_end' => $a('after_end'),
            'sort_by' => $a('sort_by'),
            'sort_order' => $a('sort_order'),
            'per_page' => $a('per_page'),
            'page' => $a('page'),
        ];
    }
}
