<?php

namespace Modules\Sirsoft\Board\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 그룹 메인 조회(`GET boards/groups/{slug}`) 요청을 검증합니다.
 *
 * 받는 쿼리 인자가 없다 — 그룹은 경로의 slug 로 정해지고, 접근 판정(비회원 401·회원 403)은 컨트롤러가
 * `BoardGroupAccess::allowsGroup()` 으로 한다(계획 S12).
 */
class ShowBoardGroupRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;

    /**
     * 요청 권한 — 공개 엔드포인트이므로 true 고정.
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
     * @return array<string, mixed> 검증 규칙(없음)
     */
    public function rules(): array
    {
        return [];
    }
}
