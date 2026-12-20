<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use App\Extension\HookManager;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 게시판 그룹 정보 수정 요청 검증 (이름·설명·순서·사용 여부·제한 여부)
 *
 * slug 는 받지 않는다(만든 뒤 바꿀 수 없다). 제한을 켤 때 다른 확장의 차단(S14)은 서비스가 본다.
 * 권한은 라우트 `permission:admin,sirsoft-board.board_groups.update`(+ `{board_group}` 범위)가 본다.
 */
class UpdateBoardGroupRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;
    use ValidatesBoardGroupFields;

    /**
     * 요청 권한을 확인합니다 (라우트 미들웨어가 판정).
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 정의합니다 (Store 와 같은 칸 규칙 — slug 제외).
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['sometimes', 'required', new LocaleRequiredTranslatable(maxLength: 255)],
            'description' => ['sometimes', 'nullable', 'array', new TranslatableField(maxLength: 2000)],
            'description.*' => ['nullable', 'string', 'not_regex:/<[^>]+>/'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
            'use_access_restriction' => ['sometimes', 'boolean'],
            // 수정 화면은 한 번의 저장으로 기본 정보·명단·그룹 관리자·소속 게시판을 함께 보낸다(전체 권한 관리자). 그룹 관리자는 명단 전용 API 를 쓴다
            ...$this->accessRules(),
            ...$this->adminRules(),
            ...$this->boardRules(),
        ];

        return HookManager::applyFilters('sirsoft-board.group.update_validation_rules', $rules, $this);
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
            'description.*' => __('sirsoft-board::validation.attributes.board_group.description'),
            'display_order' => __('sirsoft-board::validation.attributes.board_group.display_order'),
            'is_active' => __('sirsoft-board::validation.attributes.board_group.is_active'),
            'use_access_restriction' => __('sirsoft-board::validation.attributes.board_group.use_access_restriction'),
        ] + $this->groupAttributes();
    }
}
