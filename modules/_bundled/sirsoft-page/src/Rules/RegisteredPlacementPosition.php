<?php

namespace Modules\Sirsoft\Page\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Sirsoft\Page\Services\PlacementPositionRegistry;

/**
 * 등록된 노출 자리인지 확인한다 — 자리를 더한 확장이 꺼져 등록에서 빠진 자리에는 새로 올리거나 순서를 바꿀 수 없다.
 */
class RegisteredPlacementPosition implements ValidationRule
{
    /**
     * 검증을 실행합니다.
     *
     * @param  string  $attribute  속성 이름
     * @param  mixed  $value  자리 키
     * @param  Closure  $fail  실패 콜백
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! app(PlacementPositionRegistry::class)->isRegistered($value)) {
            $fail(__('sirsoft-page::validation.placement.position_unregistered'));
        }
    }
}
