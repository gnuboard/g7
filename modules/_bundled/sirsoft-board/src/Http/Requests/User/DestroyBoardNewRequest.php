<?php

namespace Modules\Sirsoft\Board\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Board\Http\Requests\Concerns\ProvidesFallbackRuleMessages;
use Modules\Sirsoft\Board\Services\BoardNewService;

/**
 * 새글 모음 「골라 지우기」 요청 검증
 *
 * **`exists` 규칙을 두지 않는다.** 목록이 살짝 낡아 이미 지워진 항목이 섞였다는 이유로 정상 항목까지
 * 422 로 막지 않고, 서비스가 건너뛰며 사유를 응답에 싣는다(글 일괄 삭제 선례와 같은 설계).
 *
 * 글과 댓글은 id 를 각자 쓰므로 항목마다 `type` 과 `board` 를 함께 받는다 — id 만 받으면 유형이
 * 겹쳐 다른 대상이 지워질 수 있다.
 */
class DestroyBoardNewRequest extends FormRequest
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
     * 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.BoardNewService::DELETE_MAX],
            'items.*.type' => ['required', 'string', 'in:post,comment'],
            'items.*.board' => ['required', 'string', 'max:50'],
            'items.*.id' => ['required', 'integer', 'min:1'],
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
            'items' => __('sirsoft-board::validation.attributes.board_new.items'),
            'items.*.type' => __('sirsoft-board::validation.attributes.board_new.item_type'),
            'items.*.board' => __('sirsoft-board::validation.attributes.board_new.board'),
            'items.*.id' => __('sirsoft-board::validation.attributes.board_new.item_id'),
        ];
    }
}
