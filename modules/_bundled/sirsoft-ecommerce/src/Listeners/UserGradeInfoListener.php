<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Helpers\PermissionHelper;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;

/**
 * 코어 회원 상세 응답에 현재 등급 요약을 싣는다. 등급 탭의 실적·이력은 `admin/member-grades/users/{id}` 가 준다.
 */
class UserGradeInfoListener implements HookListenerInterface
{
    /**
     * @param  MemberGradeService  $grades  등급 판정 서비스
     */
    public function __construct(private readonly MemberGradeService $grades) {}

    /**
     * 구독 훅.
     *
     * @return array<string, array<string, mixed>> 훅 정의
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.user.filter_resource_data' => ['method' => 'injectGrade', 'type' => 'filter', 'priority' => 20],
        ];
    }

    /**
     * method 매핑을 쓰므로 직접 호출되지 않는다.
     *
     * @param  mixed  ...$args  인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 현재 등급(이름·배지 색)을 싣는다. 등급 배정 조회 권한이 없으면 싣지 않는다.
     *
     * @param  array<string, mixed>  $data  응답 데이터
     * @param  User  $user  회원
     * @return array<string, mixed> 응답 데이터
     */
    public function injectGrade(array $data, User $user): array
    {
        if (! PermissionHelper::check(UserListGradeColumnListener::PERMISSION)) {
            return $data;
        }
        $grade = $this->grades->gradeOf((int) $user->id);
        $data['ecommerce_member_grade'] = $grade === null ? null : [
            'id' => (int) $grade->id,
            'name' => $grade->getLocalizedName(),
            'color' => $grade->badge_color,
            'icon_spec' => $grade->badgeIcon(),
        ];

        return $data;
    }
}
