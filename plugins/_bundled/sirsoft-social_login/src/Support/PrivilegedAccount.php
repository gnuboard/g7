<?php

namespace Plugins\Sirsoft\SocialLogin\Support;

use App\Models\User;

/**
 * 관리자 계정 판정.
 *
 * 소셜 로그인 설정을 맡은 일반 관리자가 다른 관리자 계정의 로그인 수단을 바꾸지 못하게 하는 규칙(자동 연결 제외, 2단계 인증
 * 유지, 제공자 신원 칸 잠금)이 모두 이 판정을 쓴다. 최고관리자는 역할과 권한이 하나도 없어도 관리자다.
 *
 * @since 1.0.3
 */
final class PrivilegedAccount
{
    /**
     * 관리자 계정인지 확인합니다.
     *
     * @param  User  $user  회원
     * @return bool 최고관리자이거나 관리 권한이 하나라도 있으면 true
     */
    public static function is(User $user): bool
    {
        return $user->is_super === true || $user->isAdmin();
    }
}
