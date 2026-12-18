<?php

namespace Modules\Sirsoft\Ecommerce\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 희망배송일이 주문서에서 고를 수 있는 날짜 범위 안인지 검증합니다 (양 끝 포함).
 *
 * 범위는 주문서 응답에 실은 것과 같은 식으로 구한다(`OrderContactFields::desiredDeliveryRange()`).
 *
 * @since 1.4.3
 */
class DesiredDeliveryDateInRange implements ValidationRule
{
    /**
     * @param  string  $minDate  고를 수 있는 첫날 (Y-m-d)
     * @param  string  $maxDate  고를 수 있는 끝날 (Y-m-d)
     */
    public function __construct(
        private readonly string $minDate,
        private readonly string $maxDate,
    ) {}

    /**
     * 값이 범위 안인지 검증합니다.
     *
     * @param  string  $attribute  요청 속성 이름
     * @param  mixed  $value  고른 날짜 (형식 규칙을 먼저 통과한 `Y-m-d` 글자)
     * @param  Closure  $fail  실패를 알리는 콜백
     * @return void
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value < $this->minDate || $value > $this->maxDate) {
            $fail(__('sirsoft-ecommerce::validation.order.desired_delivery_date_out_of_range', [
                'min' => $this->minDate,
                'max' => $this->maxDate,
            ]));
        }
    }
}
