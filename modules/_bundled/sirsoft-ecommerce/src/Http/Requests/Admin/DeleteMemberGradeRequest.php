<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;

/**
 * 회원 등급 삭제 요청 — 소속 회원이 있으면 옮길 등급이 필요하다(서비스가 판정).
 */
class DeleteMemberGradeRequest extends FormRequest
{
    /**
     * 권한은 라우트의 permission 미들웨어에서 확인한다.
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
            'move_to_grade_id' => ['nullable', 'integer', 'exists:'.(new MemberGrade)->getTable().',id'],
        ];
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
            'move_to_grade_id' => $a('move_to_grade_id'),
        ];
    }
}
