<?php

namespace Plugins\Sirsoft\HeroSection\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Plugins\Sirsoft\HeroSection\Services\BannerMetricsService;

/**
 * 배너 성과 카드 조회 요청 — 기간(프리셋 또는 시작·종료일)과 단위(day·month).
 */
class BannerMetricsRequest extends FormRequest
{
    /**
     * 권한 확인 — 라우트의 permission 미들웨어가 판정합니다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 유효성 검사 규칙
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'period' => ['nullable', 'string', 'in:'.implode(',', array_keys(BannerMetricsService::PERIODS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'unit' => ['nullable', 'string', 'in:day,month'],
        ];

        return HookManager::applyFilters('sirsoft-hero_section.banner.metrics_validation_rules', $rules, $this);
    }

    /**
     * 기간 상한(3660일)을 검사합니다.
     *
     * @param  Validator  $validator  검증기
     * @return void 반환값 없음
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('from')) {
                return;
            }

            $to = $this->input('to') ?: $this->input('from');

            if (Carbon::parse($this->input('from'))->diffInDays(Carbon::parse($to)) + 1 > BannerMetricsService::MAX_RANGE_DAYS) {
                $validator->errors()->add('from', __('sirsoft-hero_section::validation.metrics.range_too_long', ['days' => BannerMetricsService::MAX_RANGE_DAYS]));
            }
        });
    }

    /**
     * 검증 필드 라벨
     *
     * @return array<string, string> 필드 => 라벨
     */
    public function attributes(): array
    {
        return [
            'period' => __('sirsoft-hero_section::validation.attributes.metrics_period'),
            'from' => __('sirsoft-hero_section::validation.attributes.metrics_from'),
            'to' => __('sirsoft-hero_section::validation.attributes.metrics_to'),
            'unit' => __('sirsoft-hero_section::validation.attributes.metrics_unit'),
        ];
    }
}