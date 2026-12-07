<?php

namespace Modules\Sirsoft\Page\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sirsoft\Page\Enums\PlacementEmptyLocale;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Models\PagePlacement;

/**
 * 페이지 화면 노출 배치 팩토리 — 테스트용 배치 데이터 생성
 */
class PagePlacementFactory extends Factory
{
    /**
     * 모델 클래스
     */
    protected $model = PagePlacement::class;

    /**
     * 모델 기본 상태 정의
     *
     * @return array<string, mixed> 기본 속성 값
     */
    public function definition(): array
    {
        return [
            'position' => 'home_content_top',
            'page_id' => Page::factory()->published(),
            'sort_order' => 1,
            'is_active' => true,
            'show_title' => false,
            'show_more_link' => false,
            'max_height' => null,
            'empty_locale' => PlacementEmptyLocale::Hide->value,
            'created_by' => null,
            'updated_by' => null,
        ];
    }
}
