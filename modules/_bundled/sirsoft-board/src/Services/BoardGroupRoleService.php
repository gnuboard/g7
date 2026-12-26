<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Repositories\MenuRepositoryInterface;
use App\Contracts\Repositories\PermissionRepositoryInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\ExtensionOwnerType;
use App\Enums\MenuPermissionType;
use App\Exceptions\PermissionEscalationException;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionEscalationGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Support\BoardAdminNotificationPermissions;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;

/**
 * 게시판 그룹 관리자 역할 서비스 (계획 C)
 *
 * 그룹마다 동적 역할 `sirsoft-board.groups.{slug}.admin` 을 둔다(S6). 이 역할을
 * - 그룹 게시판마다 게시판 권한 전부(`board_permission_definitions` 의 키, S4)에 범위 없이(전체) 붙이고
 * - 모듈 권한 `boards.read`·`boards.update`·`board_groups.read` 에 「본인만」 범위로 붙인다(S7 — 범위 확장은
 *   `BoardGroupScopeListener` 가 한다).
 *
 * 그러면 모든 권한 판정(미들웨어·`ChecksBoardPermission`·관리자 글 목록)이 이미 역할을 읽으므로 위임이 따라온다.
 * 게시판 권한 저장(게시판 수정 화면·일괄 적용)은 이 역할을 보호 역할로 보고 붙이거나 떼지 않는다 — 이 역할의
 * 연결은 이 서비스만 바꾼다(`BoardPermissionService::assignRolesToPermission`).
 */
class BoardGroupRoleService
{
    /**
     * 그룹 관리자에게 보일 관리자 사이드바 메뉴 slug (module.php getAdminMenus 의 묶음·목록·그룹).
     *
     * @var array<int, string>
     */
    public const ADMIN_MENU_SLUGS = ['sirsoft-board', 'sirsoft-board-list', 'sirsoft-board-groups'];

    /**
     * 그룹 관리자 역할에 「본인만」 범위로 붙는 모듈 권한 (S7)
     *
     * @var array<int, string>
     */
    public const SELF_SCOPED_MODULE_PERMISSIONS = [
        'sirsoft-board.boards.read',
        'sirsoft-board.boards.update',
        'sirsoft-board.board_groups.read',
    ];

    /**
     * @param  MenuRepositoryInterface  $menuRepository  메뉴 저장소
     * @param  RoleRepositoryInterface  $roleRepository  역할 저장소
     * @param  PermissionRepositoryInterface  $permissionRepository  권한 저장소
     * @param  UserRepositoryInterface  $userRepository  회원 저장소
     */
    public function __construct(
        private MenuRepositoryInterface $menuRepository,
        private RoleRepositoryInterface $roleRepository,
        private PermissionRepositoryInterface $permissionRepository,
        private UserRepositoryInterface $userRepository,
    ) {}

    /**
     * 그룹 관리자 역할을 찾거나 만들고, 모듈 권한(「본인만」)을 붙입니다.
     *
     * @param  BoardGroup  $group  그룹
     * @return Role 그룹 관리자 역할
     */
    public function ensureRole(BoardGroup $group): Role
    {
        $identifier = $group->adminRoleIdentifier();

        $role = $this->roleRepository->findByIdentifier($identifier)
            ?? $this->roleRepository->create([
                'identifier' => $identifier,
                'name' => $this->roleName($group),
                'description' => $this->roleDescription($group),
                'extension_type' => ExtensionOwnerType::Module,
                'extension_identifier' => 'sirsoft-board',
            ]);

        foreach (self::SELF_SCOPED_MODULE_PERMISSIONS as $permissionIdentifier) {
            $permission = $this->permissionRepository->findByIdentifier($permissionIdentifier);
            if ($permission === null) {
                continue;
            }

            $this->roleRepository->attachPermission($role, (int) $permission->id, [
                'granted_at' => now(),
                'granted_by' => Auth::id(),
                'scope_type' => 'self',
            ]);
        }

        $this->attachAdminMenus($role);

        // 그룹 관리자는 새 글 관리자 알림을 받을 수 있다 — 관리자 화면 종 아이콘으로 보도록 알림 조회·읽음 권한을 붙인다
        BoardAdminNotificationPermissions::grant($role);

        return $role;
    }

    /**
     * 그룹 관리자 역할에 관리자 사이드바 메뉴(「게시판 관리」 묶음·「게시판 목록」·「게시판 그룹」)의 읽기를 붙입니다.
     *
     * 관리자 사이드바는 권한이 아니라 역할↔메뉴 연결(role_menus)로 보인다 — 붙이지 않으면 그룹 관리자가
     * 화면에 들어와도 사이드바가 비어 「접근 가능한 메뉴가 없습니다」가 된다(브라우저 실측 T9-b). 이미 붙은 메뉴는 그대로 둔다.
     *
     * @param  Role  $role  그룹 관리자 역할
     * @return void 반환값 없음
     */
    private function attachAdminMenus(Role $role): void
    {
        $menuIds = [];
        foreach (self::ADMIN_MENU_SLUGS as $slug) {
            $menu = $this->menuRepository->findBySlug($slug);
            if ($menu !== null) {
                $menuIds[(int) $menu->id] = ['permission_type' => MenuPermissionType::Read->value];
            }
        }

        if ($menuIds !== []) {
            $role->menus()->syncWithoutDetaching($menuIds);
        }
    }

    /**
     * 그룹 이름이 바뀌면 역할 이름·설명을 맞춥니다.
     *
     * @param  BoardGroup  $group  그룹
     * @return void 반환값 없음
     */
    public function syncRoleName(BoardGroup $group): void
    {
        $role = $this->roleRepository->findByIdentifier($group->adminRoleIdentifier());

        if ($role !== null) {
            $this->roleRepository->update($role, [
                'name' => $this->roleName($group),
                'description' => $this->roleDescription($group),
            ]);
        }
    }

    /**
     * 그룹 관리자 역할을 지웁니다 (권한·회원·메뉴 연결을 먼저 뗀다).
     *
     * @param  BoardGroup  $group  그룹
     * @return void 반환값 없음
     */
    public function deleteRole(BoardGroup $group): void
    {
        $role = $this->roleRepository->findByIdentifier($group->adminRoleIdentifier());

        if ($role !== null) {
            $this->roleRepository->deleteWithRelations($role);
        }

        BoardGroupAccess::flush();
    }

    /**
     * 그룹 관리자 역할을 게시판의 권한 전부에 붙입니다 (범위 없음 — 게시판 `manager` 역할과 같은 범위).
     *
     * 이미 붙어 있는 키는 그대로 둔다(멱등). 게시판 권한이 아직 없으면(생성 도중) 있는 키만 붙인다.
     *
     * @param  Board  $board  게시판
     * @param  BoardGroup  $group  그룹
     * @return int 새로 붙인 권한 수
     */
    public function attachBoard(Board $board, BoardGroup $group): int
    {
        $role = $this->ensureRole($group);
        $attached = 0;

        foreach ($this->boardPermissionIds($board) as $permissionId) {
            $exists = $role->permissions()->whereKey($permissionId)->exists();
            if ($exists) {
                continue;
            }

            $this->roleRepository->attachPermission($role, $permissionId, [
                'granted_at' => now(),
                'granted_by' => Auth::id(),
                'scope_type' => null,
            ]);
            $attached++;
        }

        BoardGroupAccess::flush();

        return $attached;
    }

    /**
     * 그룹 관리자 역할을 게시판의 권한 전부에서 뗍니다.
     *
     * @param  Board  $board  게시판
     * @param  BoardGroup  $group  그룹
     * @return void 반환값 없음
     */
    public function detachBoard(Board $board, BoardGroup $group): void
    {
        $role = $this->roleRepository->findByIdentifier($group->adminRoleIdentifier());

        if ($role === null) {
            return;
        }

        foreach ($this->boardPermissionIds($board) as $permissionId) {
            $this->roleRepository->detachPermission($role, $permissionId);
        }

        BoardGroupAccess::flush();
    }

    /**
     * 게시판을 그룹에 넣는 것이 액터의 권한 부여 상한 안인지 확인합니다 (S17).
     *
     * 게시판을 그룹에 넣으면 그 그룹 관리자들에게 그 게시판 권한 전부(범위 없음)를 주는 것과 같다 —
     * 그래서 액터가 그 게시판의 권한 전부를 전체 범위로 가져야 한다. 슈퍼관리자·내부 경로는 통과한다.
     *
     * @param  Board  $board  게시판
     * @return void 상한 안이면 그대로 돌아온다
     *
     * @throws PermissionEscalationException 상한 위반 시
     */
    public function assertCanAttachBoard(Board $board): void
    {
        $grants = array_map(
            static fn (int $id) => ['id' => $id, 'scope_type' => null],
            $this->boardPermissionIds($board)
        );

        app(PermissionEscalationGuard::class)->assertGrantWithinActorCeiling($grants);
    }

    /**
     * 그룹 관리자 명단을 저장합니다 (S5 여러 명, S17 상한).
     *
     * 명단이 바뀌지 않으면 검사도 저장도 하지 않는다. 바뀌면 그 역할을 주고 빼는 것이므로 코어 역할 배정과 같은
     * 상한(`assertRoleAssignmentWithinActorCeiling`)을 받는다.
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<int, string>  $userUuids  그룹 관리자 회원 UUID
     * @return array{before: array<int, int>, after: array<int, int>, changed: bool} 이전·이후 회원 ID
     *
     * @throws PermissionEscalationException 상한 위반 시
     */
    public function syncAdmins(BoardGroup $group, array $userUuids): array
    {
        $role = $this->ensureRole($group);

        $before = $role->users()->pluck('users.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $after = collect($this->userRepository->getIdsByUuids(array_values(array_unique($userUuids))))
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($before === $after) {
            return ['before' => $before, 'after' => $after, 'changed' => false];
        }

        $actor = Auth::user();
        if ($actor instanceof User) {
            $actor->flushPermissionCaches();
            $actor->unsetRelation('roles');
        }

        app(PermissionEscalationGuard::class)->assertRoleAssignmentWithinActorCeiling([(int) $role->id]);

        $role->users()->sync($after);
        BoardGroupAccess::flush();

        return ['before' => $before, 'after' => $after, 'changed' => true];
    }

    /**
     * 그룹 관리자 회원 목록을 돌려줍니다.
     *
     * @param  BoardGroup  $group  그룹
     * @return Collection<int, User> 회원
     */
    public function admins(BoardGroup $group): Collection
    {
        return $this->roleRepository->getUsersByIdentifier($group->adminRoleIdentifier());
    }

    /**
     * 게시판 권한(정의 키 전부)의 ID 를 돌려줍니다.
     *
     * @param  Board  $board  게시판
     * @return array<int, int> 권한 ID
     */
    private function boardPermissionIds(Board $board): array
    {
        $ids = [];

        foreach (array_keys(config('sirsoft-board.board_permission_definitions', [])) as $key) {
            $permission = $this->permissionRepository->findByIdentifier("sirsoft-board.{$board->slug}.{$key}");
            if ($permission !== null) {
                $ids[] = (int) $permission->id;
            }
        }

        return $ids;
    }

    /**
     * 역할 이름(다국어)을 만듭니다.
     *
     * @param  BoardGroup  $group  그룹
     * @return array<string, string> 다국어 이름
     */
    private function roleName(BoardGroup $group): array
    {
        $name = is_array($group->name) ? $group->name : [];
        $ko = $name['ko'] ?? $name['en'] ?? $group->slug;
        $en = $name['en'] ?? $name['ko'] ?? $group->slug;

        return ['ko' => "{$ko} 그룹 관리자", 'en' => "{$en} Group Admin"];
    }

    /**
     * 역할 설명(다국어)을 만듭니다.
     *
     * @param  BoardGroup  $group  그룹
     * @return array<string, string> 다국어 설명
     */
    private function roleDescription(BoardGroup $group): array
    {
        $name = is_array($group->name) ? $group->name : [];
        $ko = $name['ko'] ?? $name['en'] ?? $group->slug;
        $en = $name['en'] ?? $name['ko'] ?? $group->slug;

        return [
            'ko' => "{$ko} 그룹 게시판 전체를 관리하는 역할",
            'en' => "Manages every board in the {$en} group",
        ];
    }
}
