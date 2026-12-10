<?php

namespace App\Rules\Concerns;

use App\Support\LayoutMarkup\LayoutTraversalDepth;
use Closure;

/**
 * 레이아웃 저장 규칙이 트리를 재귀로 훑기 **전에** 중첩 깊이 상한을 확인하는 공통 관문.
 *
 * 같은 요청에 붙는 형제 규칙이 한 상한({@see LayoutTraversalDepth::MAX_DEPTH})을 공유해야 한쪽만 막히는 일이 없다.
 */
trait GuardsLayoutTraversalDepth
{
    /**
     * 값이 깊이 상한을 넘으면 실패를 알리고 true 를 돌려줍니다 — 호출부는 그 자리에서 순회를 멈춘다.
     *
     * @param  mixed  $value  검증 값
     * @param  Closure  $fail  검증 실패 콜백
     * @return bool 상한을 넘었으면 true
     */
    protected function rejectsExcessiveDepth(mixed $value, Closure $fail): bool
    {
        if (! is_array($value) || ! LayoutTraversalDepth::exceeds($value)) {
            return false;
        }

        $fail(__('validation.layout.max_traversal_depth_exceeded', ['max' => LayoutTraversalDepth::MAX_DEPTH]));

        return true;
    }
}
