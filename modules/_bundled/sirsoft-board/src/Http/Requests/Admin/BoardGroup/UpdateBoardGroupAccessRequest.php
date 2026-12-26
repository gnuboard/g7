<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 게시판 그룹 접근 명단 저장 요청 검증
 *
 * 회원 UUID 최대 500, 사용 중 역할 ID(비회원 역할 제외, S2). 권한은 board_groups.update 전체 범위 또는 그 그룹의
 * 그룹 관리자(D3) — 라우트(`board_groups.read` + 범위)가 그룹을 볼 수 있는지까지 보고, `EnsureBoardGroupActorAbility:access` 가 명단 관리 권한을 본다.
 */
class UpdateBoardGroupAccessRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;
    use ValidatesBoardGroupFields;

    /**
     * 권한은 라우트 미들웨어(`permission:` + `EnsureBoardGroupActorAbility:access`)가 봅니다.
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
        // 제한 켜기·끄기는 명단과 한 카드다(5-0 시안) — 그룹 관리자는 그룹 수정 권한 없이 이 길로만 토글한다
        return [
            ...$this->accessRules(required: true),
            'use_access_restriction' => ['sometimes', 'boolean'],
        ];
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
        return [
            'use_access_restriction' => __('sirsoft-board::validation.attributes.board_group.use_access_restriction'),
        ] + $this->groupAttributes();
    }
}
