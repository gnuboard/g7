<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Modules\Sirsoft\Ecommerce\Models\UserGradeReward;

/**
 * 등급 보상 지급 기록 저장소 (주기 중복 방지·승급 축하 1회).
 */
interface UserGradeRewardRepositoryInterface
{
    /**
     * 같은 키로 이미 지급했는지.
     *
     * @param  int  $userId  회원 ID
     * @param  string  $rewardKey  보상 키
     * @return bool 지급 여부
     */
    public function exists(int $userId, string $rewardKey): bool;

    /**
     * 지급 기록을 남깁니다 (같은 키가 있으면 null).
     *
     * @param  array<string, mixed>  $data  값 (user_id, grade_id, reward_type, reward_key, ref_id)
     * @return UserGradeReward|null 기록
     */
    public function record(array $data): ?UserGradeReward;

    /**
     * 회원의 지급 기록을 모두 지웁니다 (탈퇴 파기 D26).
     *
     * @param  int  $userId  회원 ID
     * @return int 삭제 건수
     */
    public function deleteByUser(int $userId): int;
}
