<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;

/**
 * 그룹 관리자의 「본인만」 범위를 자기 그룹까지 넓히는 리스너 (계획 C-3·S7)
 *
 * 그룹 관리자 역할은 `sirsoft-board.boards.read`·`boards.update`·`board_groups.read` 를 「본인만」 범위로 받는다.
 * 코어 `PermissionHelper` 가 「본인만」 갈래에서 내는 두 필터를 구독해
 * - 게시판(`boards.read|update`): 내가 그룹 관리자인 그룹의 게시판
 * - 그룹(`board_groups.read`): 내가 그룹 관리자인 그룹
 * 까지 넓힌다. 목록(`filter_self_scope_query`)과 행 판정(`filter_self_scope_access`)을 함께 걸어 목록과 상세가 어긋나지
 * 않게 한다. `boards.create`·`delete`·`board_groups.update|delete` 는 넓히지 않는다(D3).
 */
class BoardGroupScopeListener implements HookListenerInterface
{
    /**
     * 게시판 행 범위를 넓히는 권한
     *
     * @var array<int, string>
     */
    private const BOARD_PERMISSIONS = [
        'sirsoft-board.boards.read',
        'sirsoft-board.boards.update',
    ];

    /**
     * 그룹 행 범위를 넓히는 권한
     *
     * @var array<int, string>
     */
    private const GROUP_PERMISSIONS = [
        'sirsoft-board.board_groups.read',
    ];

    /**
     * 구독할 훅 목록을 반환합니다.
     *
     * @return array<string, array<string, mixed>> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.permission.filter_self_scope_query' => ['method' => 'extendQuery', 'priority' => 10, 'type' => 'filter'],
            'core.permission.filter_self_scope_access' => ['method' => 'allows', 'priority' => 10, 'type' => 'filter'],
        ];
    }

    /**
     * 훅 이벤트를 처리합니다 (개별 메서드에서 처리).
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 「본인만」 목록 범위를 자기 그룹 게시판·그룹으로 넓힙니다.
     *
     * @param  Builder  $scoped  「본인만」 조건 묶음 (제자리에서 고친다)
     * @param  string  $permission  권한 식별자
     * @param  User  $user  대상 관리자
     * @return Builder 받은 묶음
     */
    public function extendQuery(Builder $scoped, string $permission, User $user): Builder
    {
        $column = $this->columnFor($scoped->getModel(), $permission);

        if ($column === null) {
            return $scoped;
        }

        $groupIds = BoardGroupAccess::managedGroupIds($user);

        if ($groupIds !== []) {
            $scoped->orWhereIn($scoped->getModel()->qualifyColumn($column), $groupIds);
        }

        return $scoped;
    }

    /**
     * 「본인만」 행 판정을 자기 그룹 게시판·그룹으로 넓힙니다.
     *
     * @param  bool  $allowed  앞선 판정
     * @param  Model  $model  대상 행
     * @param  string  $permission  권한 식별자
     * @param  User  $user  대상 관리자
     * @return bool 허용 여부
     */
    public function allows(bool $allowed, Model $model, string $permission, User $user): bool
    {
        if ($allowed) {
            return true;
        }

        $column = $this->columnFor($model, $permission);

        if ($column === null) {
            return false;
        }

        $value = $model->getAttribute($column);

        return $value !== null && in_array((int) $value, BoardGroupAccess::managedGroupIds($user), true);
    }

    /**
     * 모델·권한 조합에서 비교할 그룹 ID 열을 고릅니다.
     *
     * @param  Model  $model  대상 모델
     * @param  string  $permission  권한 식별자
     * @return string|null 열 이름 (넓히지 않는 조합이면 null)
     */
    private function columnFor(Model $model, string $permission): ?string
    {
        if ($model instanceof Board && in_array($permission, self::BOARD_PERMISSIONS, true)) {
            return 'board_group_id';
        }

        if ($model instanceof BoardGroup && in_array($permission, self::GROUP_PERMISSIONS, true)) {
            return 'id';
        }

        return null;
    }
}
