<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;

/**
 * 회원 등급 수동 지정 요청
 */
class AssignMemberGradeRequest extends FormRequest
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
            'user_ids' => ['required', 'array', 'min:1', 'max:'.(int) config('sirsoft-ecommerce.limits.member_grade_assign_max', 500)],
            'user_ids.*' => ['integer', 'distinct', 'exists:'.(new User)->getTable().',id'],
            'grade_id' => ['required', 'integer', 'exists:'.(new MemberGrade)->getTable().',id'],
            'lock' => ['boolean'],
            'locked_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'min:1', 'max:500'],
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
            'user_ids' => $a('user_ids'),
            'user_ids.*' => $a('user_id'),
            'grade_id' => $a('grade_id'),
            'lock' => $a('lock'),
            'locked_until' => $a('locked_until'),
            'reason' => $a('reason'),
        ];
    }
}
