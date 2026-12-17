<?php

namespace Modules\Sirsoft\Board\Http\Requests\Concerns;

use App\Models\FieldDefinition;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Board\Enums\BoardOrderBy;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 게시판 기본 정렬(`order_by`, `order_field_key`)의 검증 규칙을 만듭니다.
 *
 * 정렬 기준이 글 추가 항목(`field`)이면 어느 항목인지(`order_field_key`)가 그 게시판의 정렬 가능 항목이어야 한다. 항목이
 * 없는 게시판에서는 `field` 자체를 받지 않는다. 게시판 등록과 수정이 같은 규칙을 쓴다.
 */
trait ValidatesBoardOrder
{
    /**
     * 정렬 기준이 글 추가 항목이 아니면 항목 키를 비웁니다 (앞서 고른 항목이 남지 않게).
     *
     * @param  array<string, mixed>  $data  요청 데이터
     * @return array<string, mixed> 정리한 요청 데이터
     */
    protected function clearUnusedOrderField(array $data): array
    {
        if (array_key_exists('order_by', $data) && $data['order_by'] !== BoardOrderBy::Field->value) {
            $data['order_field_key'] = null;
        }

        return $data;
    }

    /**
     * 정렬 기준과 항목 키의 규칙을 반환합니다.
     *
     * @param  string  $presence  존재 규칙 (등록 `required`, 부분 수정 `sometimes`)
     * @param  Board|null  $board  항목을 가진 게시판 (없으면 글 추가 항목 정렬을 받지 않는다)
     * @return array<string, array<int, mixed>> 검증 규칙
     */
    protected function boardOrderRules(string $presence, ?Board $board): array
    {
        $fieldKeys = $board === null
            ? []
            : app(PostFields::class)->sortableDefinitions($board)->map(fn (FieldDefinition $definition) => $definition->key)->all();

        $allowed = array_values(array_filter(
            BoardOrderBy::values(),
            fn (string $value) => $value !== BoardOrderBy::Field->value || $fieldKeys !== [],
        ));

        return [
            'order_by' => [...($presence === 'sometimes' ? ['sometimes'] : []), 'required', Rule::in($allowed)],
            // 항목 정렬이 아니면 값은 위에서 비워져 있다 — 그때는 항목 목록과 대조하지 않는다
            'order_field_key' => ['nullable', 'required_if:order_by,'.BoardOrderBy::Field->value, 'string', 'max:50', Rule::in($fieldKeys)],
        ];
    }

    /**
     * 항목 키의 오류 문구를 반환합니다.
     *
     * @return array<string, string> 규칙별 문구
     */
    protected function boardOrderMessages(): array
    {
        return [
            'order_field_key.required_if' => __('sirsoft-board::validation.order_field_key.required_if'),
            'order_field_key.in' => __('sirsoft-board::validation.order_field_key.in'),
        ];
    }

    /**
     * 복사로 만드는 요청의 원본 게시판을 반환합니다.
     *
     * @return Board|null 원본 게시판 (복사가 아니면 null)
     */
    protected function copySourceBoard(): ?Board
    {
        $id = $this->input('copy_from_board_id');

        return is_numeric($id) ? app(BoardRepositoryInterface::class)->find((int) $id) : null;
    }

    /**
     * 수정 요청이 가리키는 게시판을 반환합니다.
     *
     * @return Board|null 수정할 게시판
     */
    protected function targetBoard(): ?Board
    {
        $board = $this->route('board');
        if ($board instanceof Board) {
            return $board;
        }

        return is_numeric($board)
            ? app(BoardRepositoryInterface::class)->find((int) $board)
            : (is_string($board) ? app(BoardRepositoryInterface::class)->findBySlug($board) : null);
    }
}
