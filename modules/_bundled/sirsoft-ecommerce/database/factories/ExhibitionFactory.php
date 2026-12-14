<?php

namespace Modules\Sirsoft\Ecommerce\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;

/**
 * 기획전 팩토리 — 기본은 진행 중·노출 켬·종료 표시로 남김
 */
class ExhibitionFactory extends Factory
{
    protected $model = Exhibition::class;

    /**
     * 기본 상태를 정의합니다.
     *
     * @return array<string, mixed> 속성
     */
    public function definition(): array
    {
        return [
            'slug' => 'ex-'.Str::lower(Str::random(10)),
            'title' => ['ko' => '기획전 '.$this->faker->word(), 'en' => 'Exhibition '.$this->faker->word()],
            'subtitle' => ['ko' => '부제', 'en' => 'Subtitle'],
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'after_end' => 'show_ended',
            'is_visible' => true,
            'view_count' => 0,
            'style_version' => 0,
        ];
    }

    /**
     * 시작 전(예정) 상태
     *
     * @return static 팩토리
     */
    public function scheduled(): static
    {
        return $this->state(fn () => ['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(10)]);
    }

    /**
     * 종료(종료 표시로 남김) 상태
     *
     * @return static 팩토리
     */
    public function ended(): static
    {
        return $this->state(fn () => ['starts_at' => now()->subDays(10), 'ends_at' => now()->subDay(), 'after_end' => 'show_ended']);
    }

    /**
     * 노출 끔 상태
     *
     * @return static 팩토리
     */
    public function hidden(): static
    {
        return $this->state(fn () => ['is_visible' => false]);
    }

    /**
     * 종료 후 숨김 상태 (종료됨)
     *
     * @return static 팩토리
     */
    public function hideAfterEnd(): static
    {
        return $this->state(fn () => ['starts_at' => now()->subDays(10), 'ends_at' => now()->subDay(), 'after_end' => 'hide']);
    }
}
