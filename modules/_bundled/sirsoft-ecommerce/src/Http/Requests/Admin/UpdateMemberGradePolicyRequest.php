<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 회원등급 정책 저장 요청
 *
 * 등급 정책은 권한이 `member-grades.update` 라 쇼핑몰 설정 저장 API 와 분리한 전용 API 로 받는다(이력 문서 C-7).
 */
class UpdateMemberGradePolicyRequest extends FormRequest
{
    /**
     * 권한은 라우트의 permission 미들웨어에서 확인한다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'amount_basis' => ['sometimes', Rule::in(['discounted', 'paid', 'list'])],
            'min_order_amount_for_count' => ['sometimes', 'numeric', 'min:0', 'max:'.(float) config('sirsoft-ecommerce.limits.amount_max', 999999999)],
            'period' => ['sometimes', 'array'],
            'period.type' => ['sometimes', Rule::in(['lifetime', 'rolling', 'calendar'])],
            'period.rolling_value' => ['sometimes', 'integer', 'min:1', 'max:'.(int) config('sirsoft-ecommerce.limits.grade_period_rolling_max', 3650)],
            'period.rolling_unit' => ['sometimes', Rule::in(['day', 'month'])],
            'period.calendar_unit' => ['sometimes', Rule::in(['year', 'half', 'quarter', 'month'])],
            'timing' => ['sometimes', Rule::in(['promote_immediately', 'periodic_only'])],
            'schedule' => ['sometimes', 'array'],
            'schedule.cycle' => ['sometimes', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'schedule.weekday' => ['sometimes', 'integer', 'min:1', 'max:7'],
            'schedule.day' => ['sometimes', 'integer', 'min:1', 'max:28'],
            'schedule.month' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'demotion_mode' => ['sometimes', Rule::in(['direct', 'step'])],
            'min_hold_months' => ['sometimes', 'integer', 'min:0', 'max:'.(int) config('sirsoft-ecommerce.limits.min_hold_months_max', 120)],
            'demotion_requires_approval' => ['sometimes', 'boolean'],
            'demotion_notice_days' => ['sometimes', 'integer', 'min:0', 'max:'.(int) config('sirsoft-ecommerce.limits.demotion_notice_days_max', 60)],
            'earn_bonus_on_option_value' => ['sometimes', 'boolean'],
            'show_grade_price' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 라벨을 반환합니다.
     *
     * @return array<string, string> 필드 키 => 라벨
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.attributes.member_grade_policy.'.$key);

        return [
            'amount_basis' => $a('amount_basis'),
            'min_order_amount_for_count' => $a('min_order_amount_for_count'),
            'period' => $a('period'),
            'period.type' => $a('period_type'),
            'period.rolling_value' => $a('period_rolling_value'),
            'period.rolling_unit' => $a('period_rolling_unit'),
            'period.calendar_unit' => $a('period_calendar_unit'),
            'timing' => $a('timing'),
            'schedule' => $a('schedule'),
            'schedule.cycle' => $a('schedule_cycle'),
            'schedule.weekday' => $a('schedule_weekday'),
            'schedule.day' => $a('schedule_day'),
            'schedule.month' => $a('schedule_month'),
            'demotion_mode' => $a('demotion_mode'),
            'min_hold_months' => $a('min_hold_months'),
            'demotion_requires_approval' => $a('demotion_requires_approval'),
            'demotion_notice_days' => $a('demotion_notice_days'),
            'earn_bonus_on_option_value' => $a('earn_bonus_on_option_value'),
            'show_grade_price' => $a('show_grade_price'),
        ];
    }
}
