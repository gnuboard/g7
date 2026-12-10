<?php

namespace Modules\Sirsoft\Board\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;

/**
 * 새글 모음 목록 질의 검증
 *
 * 필터·쪽나눔 상태는 URL 질의에 있다 — 공유·뒤로가기가 되어야 하는 공개 화면이기 때문이다.
 * 모르는 값은 기본값으로 떨어뜨리고, **적용된 값을 응답 `query` 에 되돌려준다**(화면이 무엇으로
 * 떨어졌는지 알 수 있게 — 내 활동 API 선례).
 */
class IndexBoardNewRequest extends FormRequest
{
    use ProvidesFallbackRuleMessages;

    /**
     * 권한은 라우트 미들웨어에서 검증합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 전에 빈 문자열을 null 로 정규화합니다.
     *
     * 화면이 필터를 비울 때 `?board=` 처럼 빈 값을 보낸다 — 빈 문자열을 그대로 두면 `exists`·`in`
     * 류 규칙이 걸려 정상 조작이 422 가 된다.
     *
     * @return void 반환값 없음
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['view', 'board', 'user', 'from', 'to'] as $key) {
            if ($this->input($key) === '') {
                $normalized[$key] = null;
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            // 모르는 값은 서비스가 'all' 로 떨어뜨리므로 in 규칙으로 막지 않고 받아만 둔다 —
            // 공개 화면의 주소를 손으로 고친 방문자에게 422 를 보여 줄 이유가 없다.
            'view' => ['nullable', 'string', 'max:20'],
            // 게시판 슬러그 형식만 본다 — 존재·열람 가능 여부는 서비스가 판정하고, 없는 게시판은
            // 「검색 결과 없음」으로 끝난다(존재 여부를 응답으로 알려 주지 않는다).
            'board' => ['nullable', 'string', 'max:50'],
            // 회원 필터는 uuid 다 — 숫자 id 는 남의 활동을 순서대로 뒤지는 단서가 된다
            'user' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * 검증 문구의 항목 이름
     *
     * @return array<string, string> 필드명 → 표시명
     */
    public function attributes(): array
    {
        return [
            'view' => __('sirsoft-board::validation.attributes.board_new.view'),
            'board' => __('sirsoft-board::validation.attributes.board_new.board'),
            'user' => __('sirsoft-board::validation.attributes.board_new.user'),
            'from' => __('sirsoft-board::validation.attributes.board_new.from'),
            'to' => __('sirsoft-board::validation.attributes.board_new.to'),
            'page' => __('sirsoft-board::validation.attributes.board_new.page'),
            'per_page' => __('sirsoft-board::validation.attributes.board_new.per_page'),
        ];
    }
}
