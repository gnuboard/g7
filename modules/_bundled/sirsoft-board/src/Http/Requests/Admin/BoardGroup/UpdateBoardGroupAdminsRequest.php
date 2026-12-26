<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 게시판 그룹 관리자 명단 저장 요청 검증
 *
 * board_groups.update 를 전체 범위로 가진 액터만(D3). 역할을 주고 빼는 상한(S17)은 서비스가 본다.
 */
class UpdateBoardGroupAdminsRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;
    use ValidatesBoardGroupFields;

    /**
     * 권한은 라우트 미들웨어(`permission:` + `EnsureBoardGroupActorAbility:admins`)가 봅니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 정의합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        return $this->adminRules(required: true);
    }

    /**
     * 검증 메시지를 반환합니다.
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return $this->groupMessages();
    }

    /**
     * 검증 항목 표시 이름을 반환합니다.
     *
     * @return array<string, string> 필드 → 표시 이름
     */
    public function attributes(): array
    {
        return $this->groupAttributes();
    }
}
