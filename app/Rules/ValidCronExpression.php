<?php

namespace App\Rules;

use Closure;
use Cron\CronExpression;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 스케줄러가 해석할 수 있는 Cron 식인지 검증하는 Custom Rule.
 *
 * 해석할 수 없는 식은 실행 시각을 계산할 때 예외가 되어 그 분의 예약 작업 전체를 멈추므로 저장 시점에 막는다.
 * 빈 값은 통과시킨다 — 필수 여부는 FormRequest 의 다른 규칙이 정한다.
 *
 * @since 7.2.3
 */
class ValidCronExpression implements ValidationRule
{
    /**
     * Cron 식을 검증합니다.
     *
     * @param  string  $attribute  검증 중인 필드명
     * @param  mixed  $value  Cron 식
     * @param  Closure  $fail  실패 콜백
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        if (! CronExpression::isValidExpression($value)) {
            $fail(__('schedule.validation.expression_invalid'));
        }
    }
}
