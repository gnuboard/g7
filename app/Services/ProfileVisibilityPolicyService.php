<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * 프로필 공개 여부의 재변경 기간 정책 (환경설정 > 회원 > 프로필 공개).
 *
 * 회원이 공개 여부를 바꾼 뒤 설정한 날 수가 지나야 다시 바꿀 수 있다. 바꾼 기록(`profile_public_changed_at`)이
 * 없으면 제한이 없다. 판정은 닉네임 변경 주기({@see NicknamePolicyService})와 같은 방식이다.
 *
 * @since 7.2.2
 */
class ProfileVisibilityPolicyService
{
    /** 설정 키: 재변경 기간(일) */
    public const KEY_INTERVAL_DAYS = 'member.profile_visibility_change_interval_days';

    /**
     * 재변경 기간(일)을 반환합니다.
     *
     * @return int 일 수 (0 이면 제한 없음)
     */
    public function intervalDays(): int
    {
        return max(0, (int) g7_core_settings(self::KEY_INTERVAL_DAYS, 0));
    }

    /**
     * 본인이 공개 여부를 다시 바꿀 수 있는 시각을 반환합니다.
     *
     * @param  User  $user  회원
     * @return CarbonInterface|null 아직 못 바꾸면 그 시각, 바꿀 수 있으면 null
     */
    public function nextChangeableAt(User $user): ?CarbonInterface
    {
        $days = $this->intervalDays();
        if ($days === 0 || $user->profile_public_changed_at === null) {
            return null;
        }

        $next = $user->profile_public_changed_at->copy()->addDays($days);

        return $next->isFuture() ? $next : null;
    }

    /**
     * 본인이 지금 공개 여부를 바꿀 수 있는지 반환합니다.
     *
     * @param  User  $user  회원
     * @return bool 바꿀 수 있으면 true
     */
    public function canChange(User $user): bool
    {
        return $this->nextChangeableAt($user) === null;
    }
}
