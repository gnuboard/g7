<?php

namespace Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 게시판 그룹 폼 메타 요청 검증
 *
 * `mode`: create(새 그룹, 기본값) | edit(수정 화면 — 새 그룹 기본값을 싣지 않는다).
 * 폼 화면의 성공 처리는 응답만 볼 수 있어(데이터 소스 성공 문맥에 route 가 없다) 화면 갈래를 서버가 응답에 반영한다.
 */
class BoardGroupFormDataRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;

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
        return [
            'mode' => ['nullable', 'string', Rule::in(['create', 'edit'])],
        ];
    }

    /**
     * 수정 화면 요청인지.
     *
     * @return bool 수정 화면이면 true
     */
    public function isEdit(): bool
    {
        return $this->validated('mode') === 'edit';
    }
}
