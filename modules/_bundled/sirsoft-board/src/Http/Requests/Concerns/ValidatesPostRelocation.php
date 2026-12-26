<?php

namespace Modules\Sirsoft\Board\Http\Requests\Concerns;

use Closure;
use Modules\Sirsoft\Board\Enums\RelocationAction;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 게시글 이동·복사 요청이 함께 쓰는 검증 규칙
 *
 * @since 1.3.3
 */
trait ValidatesPostRelocation
{
    /**
     * 글 번호 목록의 규칙 (일괄 삭제·블라인드·복원과 같은 상한).
     *
     * @return array<string, array<int, string>> 규칙
     */
    protected function postIdRules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * 대상 게시판 수의 규칙 — 이동은 한 곳, 복사는 다섯 곳까지.
     *
     * @return array<int, string> 규칙
     */
    protected function targetCountRules(): array
    {
        return ['min:1', 'max:'.$this->maxTargets()];
    }

    /**
     * 고를 수 있는 대상 게시판 수를 반환합니다.
     *
     * @return int 최대 개수
     */
    protected function maxTargets(): int
    {
        return $this->input('action') === RelocationAction::Copy->value ? (int) config('sirsoft-board.limits.relocate_copy_targets_max', 5) : 1;
    }

    /**
     * 원 게시판을 대상으로 고르지 못하게 합니다.
     *
     * @return Closure 검증 규칙
     */
    protected function notSourceBoardRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $source = app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug'));
            if ($source !== null && is_numeric($value) && (int) $value === (int) $source->id) {
                $fail(__('sirsoft-board::validation.post.relocate.targets.same_board'));
            }
        };
    }

    /**
     * 이동·복사 요청의 검증 실패 문구를 만듭니다.
     *
     * @param  string  $listKey  대상 목록 칸
     * @param  string  $itemKey  대상 게시판 번호 칸
     * @return array<string, string> 규칙별 문구
     */
    protected function relocationMessages(string $listKey, string $itemKey): array
    {
        $max = $this->maxTargets();

        return [
            'action.required' => __('sirsoft-board::validation.post.relocate.action'),
            'action.Illuminate\Validation\Rules\Enum' => __('sirsoft-board::validation.post.relocate.action'),
            'ids.required' => __('sirsoft-board::validation.post.bulk.ids.required'),
            'ids.array' => __('sirsoft-board::validation.post.bulk.ids.array'),
            'ids.min' => __('sirsoft-board::validation.post.bulk.ids.min'),
            'ids.max' => __('sirsoft-board::validation.post.bulk.ids.max', ['max' => 100]),
            'ids.*.integer' => __('sirsoft-board::validation.post.bulk.ids.integer'),
            'ids.*.distinct' => __('sirsoft-board::validation.post.bulk.ids.distinct'),
            "{$listKey}.required" => __('sirsoft-board::validation.post.relocate.targets.required'),
            "{$listKey}.array" => __('sirsoft-board::validation.post.relocate.targets.required'),
            "{$listKey}.min" => __('sirsoft-board::validation.post.relocate.targets.required'),
            "{$listKey}.max" => $max === 1
                ? __('sirsoft-board::validation.post.relocate.targets.move_one')
                : __('sirsoft-board::validation.post.relocate.targets.copy_max', ['max' => $max]),
            "{$itemKey}.required" => __('sirsoft-board::validation.post.relocate.targets.required'),
            "{$itemKey}.integer" => __('sirsoft-board::validation.post.relocate.targets.required'),
            "{$itemKey}.distinct" => __('sirsoft-board::validation.post.relocate.targets.distinct'),
            'targets.*.missing_category.string' => __('sirsoft-board::validation.post.relocate.missing_category.not_in_board'),
            'targets.*.missing_category.max' => __('sirsoft-board::validation.post.relocate.missing_category.not_in_board'),
        ];
    }
}
