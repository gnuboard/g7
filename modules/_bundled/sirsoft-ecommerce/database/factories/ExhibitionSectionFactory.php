<?php

namespace Modules\Sirsoft\Ecommerce\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;

/**
 * 기획전 구역 팩토리 — 기본은 공통 위치의 상품 묶음
 */
class ExhibitionSectionFactory extends Factory
{
    protected $model = ExhibitionSection::class;

    /**
     * 기본 상태를 정의합니다.
     *
     * @return array<string, mixed> 속성
     */
    public function definition(): array
    {
        return [
            'exhibition_id' => Exhibition::factory(),
            'exhibition_tab_id' => null,
            'type' => 'products',
            'sort_order' => 0,
            'title' => ['ko' => '묶음', 'en' => 'Group'],
            'scope_key' => Str::lower(Str::random(12)),
            'initial_count' => 10,
            'link_new_window' => false,
        ];
    }

    /**
     * 본문 구역
     *
     * @param  string  $html  본문 HTML (모든 로케일에 같은 값)
     * @return static 팩토리
     */
    public function content(string $html = '<p>본문</p>'): static
    {
        return $this->state(fn () => ['type' => 'content', 'title' => null, 'content' => ['ko' => $html, 'en' => $html]]);
    }

    /**
     * 이미지 구역
     *
     * @return static 팩토리
     */
    public function image(): static
    {
        return $this->state(fn () => ['type' => 'image', 'title' => null]);
    }

    /**
     * 상품 묶음 구역
     *
     * @return static 팩토리
     */
    public function products(): static
    {
        return $this->state(fn () => ['type' => 'products']);
    }

    /**
     * 쿠폰 구역
     *
     * @return static 팩토리
     */
    public function coupons(): static
    {
        return $this->state(fn () => ['type' => 'coupons', 'title' => null]);
    }
}
