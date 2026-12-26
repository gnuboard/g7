<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use App\Extension\HookManager;
use App\Rules\LocaleRequiredTranslatable;
use App\Rules\TranslatableField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Models\BoardGroup;

/**
 * 게시판 그룹 생성 요청 검증
 *
 * slug 는 게시판과 같은 형식(S8, 50자)이고 만든 뒤 바꿀 수 없다. 이름은 사이트 기본 언어 필수·각 255자, 설명은 각
 * 2,000자이고 HTML 을 허용하지 않는다. 접근 명단·그룹 관리자·소속 게시판은 선택(새 그룹 화면이 한 번에 저장한다 —
 * 편입이 막히면 그룹도 만들지 않는다).
 * 권한은 라우트 `permission:admin,sirsoft-board.board_groups.create` 가 본다.
 */
class StoreBoardGroupRequest extends FormRequest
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
     * 검증 규칙을 정의합니다.
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = array_merge([
            'slug' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9-]*$/', Rule::unique(BoardGroup::class, 'slug')],
            'name' => ['required', new LocaleRequiredTranslatable(maxLength: 255)],
            'description' => ['nullable', 'array', new TranslatableField(maxLength: 2000)],
            'description.*' => ['nullable', 'string', 'not_regex:/<[^>]+>/'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
            'use_access_restriction' => ['sometimes', 'boolean'],
        ], $this->accessRules(), $this->adminRules(), $this->boardRules());

        return HookManager::applyFilters('sirsoft-board.group.create_validation_rules', $rules, $this);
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
