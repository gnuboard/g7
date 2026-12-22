<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Helpers\PermissionHelper;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;

/**
 * 코어 회원 목록에 「등급」 열 값을 싣는다 — 행 없는 회원은 가입 등급.
 */
class UserListGradeColumnListener implements HookListenerInterface
{
    public const ROW_KEY = 'ecommerce_grade';

    public const PERMISSION = 'sirsoft-ecommerce.member-grade-assignments.read';

    /**
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소
     */
    public function __construct(
        private readonly UserGradeRepositoryInterface $userGrades,
        private readonly MemberGradeRepositoryInterface $grades,
    ) {}

    /**
     * 구독 훅.
     *
     * @return array<string, array<string, mixed>> 훅 정의
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.user.filter_list_rows' => ['method' => 'addColumn', 'type' => 'filter', 'priority' => 30, 'sync' => true],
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
     * 목록 행에 등급(이름·배지 색)을 싣는다.
     *
     * @param  array<int|string, mixed>  $rows  목록 행
     * @param  Collection|null  $users  같은 순서의 회원 모델
     * @return array<int|string, mixed> 행
     */
    public function addColumn(array $rows, ?Collection $users = null): array
    {
        if ($users === null || $users->isEmpty() || ! PermissionHelper::check(self::PERMISSION)) {
            return $rows;
        }

        $ids = $users->map(fn ($user) => (int) $user->getKey())->values()->all();
        $assigned = $this->userGrades->findManyByUsers($ids)->keyBy('user_id');
        $grades = $this->grades->all()->keyBy('id');
        $signupId = $this->grades->signupDefault()?->id;

        $keys = array_keys($rows);
        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row) || array_key_exists(self::ROW_KEY, $row)) {
                continue;
            }
            $gradeId = (int) ($assigned->get($ids[$index] ?? 0)?->grade_id ?? $signupId ?? 0);
            $grade = $grades->get($gradeId);
            $rows[$keys[$index]][self::ROW_KEY] = $grade === null ? null : [
                'id' => (int) $grade->id,
                'name' => $grade->getLocalizedName(),
                'color' => $grade->badge_color,
                'icon_spec' => $grade->badgeIcon(),
                'locked' => (bool) ($assigned->get($ids[$index] ?? 0)?->locked ?? false),
            ];
        }

        return $rows;
    }
}
