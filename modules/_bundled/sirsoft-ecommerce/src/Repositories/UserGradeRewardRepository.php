<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Sirsoft\Ecommerce\Models\UserGradeReward;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRewardRepositoryInterface;

/**
 * 등급 보상 지급 기록 저장소 구현.
 */
class UserGradeRewardRepository implements UserGradeRewardRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function exists(int $userId, string $rewardKey): bool
    {
        return UserGradeReward::query()->where('user_id', $userId)->where('reward_key', $rewardKey)->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function record(array $data): ?UserGradeReward
    {
        try {
            return UserGradeReward::query()->create($data + ['created_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByUser(int $userId): int
    {
        return UserGradeReward::query()->where('user_id', $userId)->delete();
    }
}
