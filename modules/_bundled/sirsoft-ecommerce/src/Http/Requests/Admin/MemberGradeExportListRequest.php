<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 회원 등급 현황 내보내기 조건 — 「회원등급 > 현황」 탭 목록과 같은 조건.
 */
class MemberGradeExportListRequest extends FormRequest
{
    /**
     * 권한은 내보내기 유형의 읽기 권한으로 판정한다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙.
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return HookManager::applyFilters('sirsoft-ecommerce.member_grade.export_list_validation_rules', [
            'grade_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'locked' => ['nullable', 'boolean'],
        ], $this);
    }

    /**
     * 검증 오류 문구에 쓰는 필드 라벨을 반환합니다.
     *
     * @return array<string, string> 필드 키 => 라벨
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.attributes.member_grade.'.$key);

        return [
            'grade_id' => $a('grade_id'),
            'search' => $a('search'),
            'locked' => $a('locked'),
        ];
    }
}
