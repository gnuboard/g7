<?php

namespace Modules\Sirsoft\Board\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sirsoft\Board\Models\PostTemplate;

/**
 * 게시판 양식 팩토리
 *
 * 테스트용 글쓰기 양식 데이터 생성
 */
class PostTemplateFactory extends Factory
{
    /**
     * 모델 클래스
     */
    protected $model = PostTemplate::class;

    /**
     * 모델 기본 상태 정의
     */
    public function definition(): array
    {
        return [
            'name' => [
                'ko' => $this->faker->words(2, true),
                'en' => $this->faker->words(2, true),
            ],
            'content' => $this->faker->sentence(),
            'content_mode' => 'text',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * 기본 양식 상태
     *
     * @return static
     */
    public function default(): static
    {
        return $this->state(fn () => ['is_default' => true]);
    }

    /**
     * 사용하지 않는 양식 상태
     *
     * @return static
     */
    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /**
     * HTML 양식 상태
     *
     * @return static
     */
    public function html(): static
    {
        return $this->state(fn () => [
            'content_mode' => 'html',
            'content' => '<p>'.$this->faker->sentence().'</p>',
        ]);
    }
}
