<?php

namespace Modules\Sirsoft\Page\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Modules\Sirsoft\Page\Enums\PlacementEmptyLocale;
use Modules\Sirsoft\Page\Models\PagePlacement;

/**
 * 화면 노출 항목의 표시 설정 검증 규칙 — 올리기, 설정 수정, 페이지 수정 화면의 일괄 저장이 함께 쓴다.
 */
trait PlacementOptionRules
{
    /**
     * 표시 설정 규칙을 반환합니다.
     *
     * @param  string  $prefix  필드 이름 앞글자(중첩 배열이면 `placements.*.`)
     * @return array<string, array<int, mixed>> 규칙
     */
    protected function placementOptionRules(string $prefix = ''): array
    {
        return [
            $prefix.'is_active' => ['sometimes', 'boolean'],
            $prefix.'show_title' => ['sometimes', 'boolean'],
            $prefix.'show_more_link' => ['sometimes', 'boolean'],
            $prefix.'max_height' => ['sometimes', 'nullable', 'integer', 'min:'.PagePlacement::MAX_HEIGHT_MIN, 'max:'.PagePlacement::MAX_HEIGHT_MAX],
            $prefix.'empty_locale' => ['sometimes', Rule::enum(PlacementEmptyLocale::class)],
        ];
    }

    /**
     * 표시 설정 검증 오류 메시지를 반환합니다.
     *
     * @param  string  $prefix  필드 이름 앞글자
     * @return array<string, string> 메시지
     */
    protected function placementOptionMessages(string $prefix = ''): array
    {
        return [
            $prefix.'max_height.integer' => __('sirsoft-page::validation.placement.max_height_range', ['min' => PagePlacement::MAX_HEIGHT_MIN, 'max' => PagePlacement::MAX_HEIGHT_MAX]),
            $prefix.'max_height.min' => __('sirsoft-page::validation.placement.max_height_range', ['min' => PagePlacement::MAX_HEIGHT_MIN, 'max' => PagePlacement::MAX_HEIGHT_MAX]),
            $prefix.'max_height.max' => __('sirsoft-page::validation.placement.max_height_range', ['min' => PagePlacement::MAX_HEIGHT_MIN, 'max' => PagePlacement::MAX_HEIGHT_MAX]),
            $prefix.'empty_locale.enum' => __('sirsoft-page::validation.placement.empty_locale_in'),
            $prefix.'empty_locale.Illuminate\Validation\Rules\Enum' => __('sirsoft-page::validation.placement.empty_locale_in'),
        ];
    }
}
