<?php

namespace Modules\Sirsoft\Board\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sirsoft\Board\Models\BoardGroup;

/**
 * 게시판 그룹 팩토리
 *
 * 테스트용 게시판 그룹 데이터 생성. 그룹 관리자 역할은 만들지 않는다 — 역할까지 필요한 테스트는
 * `BoardGroupService::createGroup()` 을 거친다.
 */
class BoardGroupFactory extends Factory
{
    /**
     * 모델 클래스
     */
    protected $model = BoardGroup::class;

    /**
     * 모델 기본 상태 정의
     *
     * @return array<string, mixed> 기본 속성
     */
    public function definition(): array
    {
        return [
            'slug' => $this->faker->unique()->lexify('test-group-??????'),
            'name' => [
                'ko' => $this->faker->words(2, true),
                'en' => $this->faker->words(2, true),
            ],
            'description' => null,
            'display_order' => 0,
            'is_active' => true,
            'use_access_restriction' => false,
        ];
    }

    /**
     * 접근 제한을 켠 상태
     *
     * @return static 팩토리
     */
    public function restricted(): static
    {
        return $this->state(fn () => ['use_access_restriction' => true]);
    }
}
