<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Exceptions\PermissionEscalationException;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sirsoft\Board\Exceptions\BoardCopyInProgressException;
use Modules\Sirsoft\Board\Exceptions\BoardGroupAttachDeniedException;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupAccessRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시판 그룹 서비스 (계획 D)
 *
 * 그룹 생성·수정·삭제·순서·접근 명단·그룹 관리자, 그리고 게시판의 소속 그룹 변경을 한 곳에서 한다.
 * 변경은 각각 트랜잭션이고, 노출 범위가 바뀌는 조작(제한 켜고 끔·명단·소속·삭제) 뒤에는 그룹 게시판마다
 * `sirsoft-board.permissions.read_roles_changed` 를 내 SEO 캐시·사이트맵이 기존 구독자 경로로 다시 만들어지게 하고,
 * 공용 캐시 태그(`board-menu`·`board-list`·`board-posts`)를 비운다(B-6).
 *
 * 권한 상한(S17): 그룹 관리자 지정은 그 역할을, 게시판을 그룹에 넣는 일은 그 게시판 권한 전부를 그 그룹 관리자에게
 * 주는 일이라 코어 `PermissionEscalationGuard` 상한을 받는다.
 *
 * 다른 확장의 차단(S14): 접근 제한 그룹에 게시판을 넣거나 그룹의 제한을 켤 때 `sirsoft-board.group.filter_restriction_block_reason`
 * (인자: 대상 게시판 컬렉션, 반환: null 또는 `{code,label}`)이 사유를 돌려주면 422 로 막는다.
 */
class BoardGroupService
{
    /**
     * @param  BoardGroupRepositoryInterface  $groupRepository  그룹 저장소
     * @param  BoardGroupAccessRepositoryInterface  $accessRepository  접근 명단 저장소
     * @param  BoardRepositoryInterface  $boardRepository  게시판 저장소
     * @param  BoardGroupRoleService  $roleService  그룹 관리자 역할 서비스
     * @param  RoleRepositoryInterface  $roleRepository  역할 저장소
     * @param  UserRepositoryInterface  $userRepository  회원 저장소
     * @param  CacheInterface  $cache  모듈 캐시
     */
    public function __construct(
        private BoardGroupRepositoryInterface $groupRepository,
        private BoardGroupAccessRepositoryInterface $accessRepository,
        private BoardRepositoryInterface $boardRepository,
        private BoardGroupRoleService $roleService,
        private RoleRepositoryInterface $roleRepository,
        private UserRepositoryInterface $userRepository,
        private CacheInterface $cache,
    ) {}

    // ─────────────────────────────────────────────────────────────
    // 조회
    // ─────────────────────────────────────────────────────────────

    /**
     * 관리자 그룹 목록 (「본인만」 범위 적용 — 그룹 관리자는 자기 그룹, 범위 확장은 BoardGroupScopeListener).
     *
     * @param  array<string, mixed>  $filters  필터 (search, is_active, use_access_restriction, per_page)
     * @return LengthAwarePaginator 그룹 목록
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        $query = $this->groupRepository->query();
        PermissionHelper::applyPermissionScope($query, 'sirsoft-board.board_groups.read');

        $page = $this->groupRepository->paginateForAdmin($query, $filters);

        // 그룹 관리자 수 — 그룹마다 역할 하나라 한 번에 센다
        $identifiers = $page->getCollection()->map(fn (BoardGroup $g) => $g->adminRoleIdentifier())->all();
        $counts = $identifiers === []
            ? collect()
            : $this->roleRepository->getByIdentifiers($identifiers)->loadCount('users')->pluck('users_count', 'identifier');

        $page->getCollection()->each(function (BoardGroup $g) use ($counts): void {
            $g->setAttribute('admins_count', (int) ($counts[$g->adminRoleIdentifier()] ?? 0));
        });

        return $page;
    }

    /**
     * 그룹 한 개에 목록 행과 같은 집계(게시판 수·명단 수·그룹 관리자 수)를 싣습니다.
     *
     * 만들기·수정 응답이 목록 행과 같은 숫자를 돌려주게 한다 — 싣지 않으면 0 으로 보여 방금 지정한 관리자가 없는 것처럼 읽힌다.
     *
     * @param  BoardGroup  $group  그룹
     * @return BoardGroup 집계를 실은 그룹
     */
    public function withAdminCounts(BoardGroup $group): BoardGroup
    {
        $group->loadCount(['boards', 'accessEntries']);
        $role = $this->roleRepository->getByIdentifiers([$group->adminRoleIdentifier()])->loadCount('users')->first();
        $group->setAttribute('admins_count', (int) ($role?->users_count ?? 0));

        return $group;
    }

    /**
     * 그룹 선택지 (사용 중·사용 안 함 모두, 순서대로).
     *
     * @return Collection<int, BoardGroup> 그룹
     */
    public function allOrdered(): Collection
    {
        return $this->groupRepository->allOrdered();
    }

    /**
     * 사용 중인 그룹 (순서대로).
     *
     * @return Collection<int, BoardGroup> 그룹
     */
    public function activeOrdered(): Collection
    {
        return $this->groupRepository->activeOrdered();
    }

    /**
     * 사이트맵에 싣는 그룹 — 사용 중이고 접근 제한이 없는 그룹(순서대로).
     *
     * @return Collection<int, BoardGroup> 그룹 목록
     */
    public function sitemapGroups(): Collection
    {
        return $this->activeOrdered()
            ->reject(fn (BoardGroup $group) => (bool) $group->use_access_restriction)
            ->values();
    }

    /**
     * 사용 중 그룹 가운데 이 사람이 접근할 수 있는 그룹(순서대로).
     *
     * 제한 그룹은 명단 밖 사람에게 이름조차 내보내지 않는다 — 「전체 게시판」의 구획 머리로 그 그룹이 있다는 것이 드러나지 않게.
     *
     * @param  User|null  $user  보는 사람 (비회원 null)
     * @return Collection<int, BoardGroup> 그룹 목록
     */
    public function activeOrderedVisibleTo(?User $user): Collection
    {
        return $this->activeOrdered()
            ->filter(fn (BoardGroup $group) => BoardGroupAccess::allowsGroup($group, $user))
            ->values();
    }

    /**
     * 그룹 메인 — 사용 중 그룹과 그 그룹에서 현재 회원이 읽을 수 있는 활성 게시판(표시 순서).
     *
     * 없는 그룹·사용 안 함 그룹은 null(404). 그룹 접근 판정은 호출자가 `BoardGroupAccess::allowsGroup` 으로 따로 한다.
     *
     * @param  string  $slug  그룹 slug
     * @return array{group: BoardGroup, boards: Collection<int, Board>}|null 그룹과 읽을 수 있는 게시판
     */
    public function publicGroupWithReadableBoards(string $slug): ?array
    {
        $group = $this->groupRepository->findBySlug($slug);

        if ($group === null || ! $group->is_active) {
            return null;
        }

        $boards = $group->boards()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        return [
            'group' => $group,
            // 그룹 메인은 게시판 이름·최근글 제목을 싣는다 — 목록 보기 판정(1.3.3)
            'boards' => BoardReadGate::filterListable($boards),
        ];
    }

    /**
     * 그룹 메인 최근글이 묶을 게시판 slug (사용 중 그룹·읽을 수 있는 게시판·표시 순서·상한 S11).
     *
     * @param  string  $slug  그룹 slug
     * @return array<int, string> 게시판 slug (없으면 빈 배열)
     */
    public function readableBoardSlugsForGroup(string $slug): array
    {
        $resolved = $this->publicGroupWithReadableBoards($slug);

        if ($resolved === null || ! BoardGroupAccess::allowsGroup($resolved['group'], Auth::user())) {
            return [];
        }

        return $resolved['boards']->take($this->groupMainBoardsMax())->pluck('slug')->map(fn ($s) => (string) $s)->values()->all();
    }

    /**
     * 그룹 메인 최근글이 한 번에 묶는 게시판 수 상한 (S11).
     *
     * @return int 상한 (1 이상)
     */
    public function groupMainBoardsMax(): int
    {
        return max(1, (int) config('sirsoft-board.limits.group_main_boards_max', 30));
    }

    /**
     * 접근 명단 역할 선택지 — 사용 중 역할만, 비회원 역할 제외(S2).
     *
     * @return Collection<int, array{id: int, identifier: string, name: string}> 선택지
     */
    public function accessRoleOptions(): Collection
    {
        return $this->roleRepository->getActiveRoles()
            ->reject(fn (Role $role) => $role->identifier === Role::GUEST_IDENTIFIER)
            ->map(fn (Role $role) => [
                'id' => (int) $role->id,
                'identifier' => (string) $role->identifier,
                'name' => $role->getLocalizedName(),
            ])->values()->toBase();
    }

    /**
     * ID 로 그룹을 찾습니다.
     *
     * @param  int  $id  그룹 ID
     * @return BoardGroup|null 그룹
     */
    public function find(int $id): ?BoardGroup
    {
        return $this->groupRepository->findById($id);
    }

    /**
     * slug 로 그룹을 찾습니다.
     *
     * @param  string  $slug  그룹 slug
     * @return BoardGroup|null 그룹
     */
    public function findBySlug(string $slug): ?BoardGroup
    {
        return $this->groupRepository->findBySlug($slug);
    }

    /**
     * 그룹 상세 (명단·관리자 포함) 데이터를 모읍니다.
     *
     * @param  BoardGroup  $group  그룹
     * @return array{group: BoardGroup, access_users: Collection<int, User>, access_role_ids: array<int, int>, admins: Collection<int, User>, boards: Collection<int, Board>} 상세
     */
    public function detail(BoardGroup $group): array
    {
        $subjects = $this->accessRepository->subjectsForGroups([(int) $group->id])[(int) $group->id] ?? ['user' => [], 'role' => []];

        return [
            'group' => $group,
            'access_users' => $this->userRepository->findManyByIdsKeyed($subjects['user'])->values(),
            'access_role_ids' => $subjects['role'],
            'admins' => $this->roleService->admins($group),
            'boards' => $group->boards()->orderBy('display_order')->orderBy('id')->get(['id', 'slug', 'name', 'is_active', 'board_group_id', 'display_order']),
        ];
    }

    /**
     * 삭제 미리보기 — 소속 게시판과 옮길 수 있는 다른 그룹.
     *
     * @param  BoardGroup  $group  그룹
     * @return array{boards: Collection<int, Board>, targets: Collection<int, BoardGroup>} 미리보기
     */
    public function deletePreview(BoardGroup $group): array
    {
        return [
            'boards' => $group->boards()->orderBy('display_order')->orderBy('id')->get(['id', 'slug', 'name', 'board_group_id']),
            'targets' => $this->groupRepository->allOrdered()->reject(fn (BoardGroup $g) => (int) $g->id === (int) $group->id)->values(),
        ];
    }

    /**
     * 「소속 게시판」 카드의 선택지 — 모든 게시판과 지금 소속 그룹(게시판 순서대로).
     *
     * 다른 그룹 소속 게시판을 고르면 저장할 때 그 그룹에서 옮겨 오므로, 화면이 「지금 소속」을 함께 보이도록 그룹 이름을 싣는다.
     *
     * @return Collection<int, array{id: int, slug: string, name: string, is_active: bool, board_group_id: int|null, group_name: string|null}> 선택지
     */
    public function boardOptions(): Collection
    {
        $groups = $this->groupRepository->allOrdered()->keyBy('id');

        return $this->boardRepository->query()
            ->orderBy('display_order')
            ->orderBy('id')
            ->get(['id', 'slug', 'name', 'is_active', 'board_group_id', 'display_order'])
            ->map(fn (Board $b) => [
                'id' => (int) $b->id,
                'slug' => (string) $b->slug,
                'name' => $b->getLocalizedName(),
                'is_active' => (bool) $b->is_active,
                'board_group_id' => $b->board_group_id !== null ? (int) $b->board_group_id : null,
                'group_name' => $b->board_group_id !== null ? $groups->get((int) $b->board_group_id)?->getLocalizedName() : null,
            ])
            ->values();
    }

    // ─────────────────────────────────────────────────────────────
    // 판정
    // ─────────────────────────────────────────────────────────────

    /**
     * 권한을 전체 범위로 가졌는지 (슈퍼관리자 포함).
     *
     * @param  string  $permission  권한 식별자
     * @param  User|null  $user  회원 (null 이면 현재 회원)
     * @return bool 전체 범위로 가지면 true
     */
    public function hasFullScope(string $permission, ?User $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasPermission($permission) && $user->getEffectiveScopeForPermission($permission) === null;
    }

    /**
     * 그룹 정보를 고칠 수 있는지 (board_groups.update + 범위).
     *
     * @param  BoardGroup  $group  그룹
     * @param  User|null  $user  회원
     * @return bool 가능하면 true
     */
    public function canUpdate(BoardGroup $group, ?User $user = null): bool
    {
        $user ??= Auth::user();

        return $user instanceof User
            && PermissionHelper::check('sirsoft-board.board_groups.update', $user)
            && PermissionHelper::checkScopeAccess($group, 'sirsoft-board.board_groups.update', $user);
    }

    /**
     * 그룹을 지울 수 있는지 (board_groups.delete + 범위).
     *
     * @param  BoardGroup  $group  그룹
     * @param  User|null  $user  회원
     * @return bool 가능하면 true
     */
    public function canDelete(BoardGroup $group, ?User $user = null): bool
    {
        $user ??= Auth::user();

        return $user instanceof User
            && PermissionHelper::check('sirsoft-board.board_groups.delete', $user)
            && PermissionHelper::checkScopeAccess($group, 'sirsoft-board.board_groups.delete', $user);
    }

    /**
     * 접근 명단을 고칠 수 있는지 — board_groups.update 전체 범위 또는 그 그룹의 그룹 관리자(D3).
     *
     * @param  BoardGroup  $group  그룹
     * @param  User|null  $user  회원
     * @return bool 가능하면 true
     */
    public function canManageAccess(BoardGroup $group, ?User $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user instanceof User) {
            return false;
        }

        return $this->hasFullScope('sirsoft-board.board_groups.update', $user)
            || in_array((int) $group->id, BoardGroupAccess::managedGroupIds($user), true);
    }

    /**
     * 그룹 관리자 명단을 고칠 수 있는지 — board_groups.update 전체 범위(D3).
     *
     * @param  User|null  $user  회원
     * @return bool 가능하면 true
     */
    public function canManageAdmins(?User $user = null): bool
    {
        return $this->hasFullScope('sirsoft-board.board_groups.update', $user);
    }

    /**
     * 게시판의 소속 그룹을 바꿀 수 있는지 — board_groups.update 전체 범위(D3, C-3).
     *
     * @param  User|null  $user  회원
     * @return bool 가능하면 true
     */
    public function canChangeBoardGroup(?User $user = null): bool
    {
        return $this->hasFullScope('sirsoft-board.board_groups.update', $user);
    }

    /**
     * 그룹 단위 능력 묶음 (목록·상세 응답의 abilities).
     *
     * @param  BoardGroup  $group  그룹
     * @return array<string, bool> 능력
     */
    public function abilitiesFor(BoardGroup $group): array
    {
        return [
            'can_update' => $this->canUpdate($group),
            'can_delete' => $this->canDelete($group),
            'can_manage_access' => $this->canManageAccess($group),
            'can_manage_admins' => $this->canManageAdmins(),
            'can_change_boards' => $this->canChangeBoardGroup(),
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // 변경
    // ─────────────────────────────────────────────────────────────

    /**
     * 그룹을 만듭니다 (+ 그룹 관리자 역할, 선택: 접근 명단·그룹 관리자).
     *
     * @param  array<string, mixed>  $data  검증된 입력 (access_user_uuids·access_role_ids·admin_uuids·board_ids 선택)
     * @return BoardGroup 만든 그룹
     *
     * @throws PermissionEscalationException 그룹 관리자 지정·게시판 편입이 상한을 넘을 때(S17)
     * @throws ValidationException 접근 제한 그룹에 넣을 수 없는 게시판이 있을 때(S14)
     */
    public function create(array $data): BoardGroup
    {
        HookManager::doAction('sirsoft-board.group.before_create', $data);
        $data = HookManager::applyFilters('sirsoft-board.group.filter_create_data', $data);

        $accessUsers = $data['access_user_uuids'] ?? null;
        $accessRoles = $data['access_role_ids'] ?? null;
        $adminUuids = $data['admin_uuids'] ?? null;
        $boardIds = $data['board_ids'] ?? null;
        unset($data['access_user_uuids'], $data['access_role_ids'], $data['admin_uuids'], $data['board_ids']);

        // 그룹 생성과 소속 게시판 편입은 한 트랜잭션이다 — 편입이 S14·S17 에 걸리면 그룹도 만들지 않는다
        $group = DB::transaction(function () use ($data, $accessUsers, $accessRoles, $adminUuids, $boardIds) {
            $data['display_order'] ??= $this->groupRepository->nextDisplayOrder();
            $data['created_by'] = Auth::id();
            $data['updated_by'] = Auth::id();

            $group = $this->groupRepository->create($data);
            $this->roleService->ensureRole($group);

            if ($accessUsers !== null || $accessRoles !== null) {
                $this->accessRepository->replace(
                    (int) $group->id,
                    $this->userRepository->getIdsByUuids(array_values((array) $accessUsers)),
                    array_map('intval', (array) $accessRoles),
                    Auth::id()
                );
            }

            if ($adminUuids !== null) {
                $this->roleService->syncAdmins($group, array_values((array) $adminUuids));
            }

            if ($boardIds !== null) {
                $this->syncBoards($group, (array) $boardIds);
            }

            return $group;
        });

        BoardGroupAccess::flush();
        HookManager::doAction('sirsoft-board.group.after_create', $group, $data);
        $this->flushPublicCaches();

        return $group;
    }

    /**
     * 그룹 정보를 고칩니다 (이름·설명·순서·사용 여부·제한 여부).
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<string, mixed>  $data  검증된 입력
     * @return BoardGroup 고친 그룹
     *
     * @throws ValidationException 제한을 켜려는데 다른 확장이 막을 때(S14)
     */
    public function update(BoardGroup $group, array $data): BoardGroup
    {
        HookManager::doAction('sirsoft-board.group.before_update', $group, $data);
        $data = HookManager::applyFilters('sirsoft-board.group.filter_update_data', $data, $group);

        unset($data['slug']);
        $snapshot = $group->toArray();
        $wasRestricted = (bool) $group->use_access_restriction;
        $willRestrict = array_key_exists('use_access_restriction', $data) ? (bool) $data['use_access_restriction'] : $wasRestricted;

        if (! $wasRestricted && $willRestrict) {
            $this->assertRestrictionAllowed($group->boards()->get(), 'use_access_restriction');
        }

        $data['updated_by'] = Auth::id();

        $updated = DB::transaction(function () use ($group, $data, $snapshot) {
            $updated = $this->groupRepository->update($group, $data);

            if (($snapshot['name'] ?? null) !== $updated->name) {
                $this->roleService->syncRoleName($updated);
            }

            return $updated;
        });

        BoardGroupAccess::flush();

        if ($wasRestricted !== $willRestrict) {
            $this->announceReadChange($updated->boards()->get());
        }

        HookManager::doAction('sirsoft-board.group.after_update', $updated, $data, $snapshot);
        $this->flushPublicCaches();

        return $updated;
    }

    /**
     * 그룹 정보와(실렸으면) 접근 명단·그룹 관리자를 한 트랜잭션으로 저장합니다.
     *
     * 수정 화면의 저장 한 번이 네 갈래(정보·명단·그룹 관리자·소속 게시판)를 함께 보낸다. 그룹 관리자 지정이나 게시판 편입이
     * 상한(S17)·차단(S14)에 걸리면 앞서 고친 정보까지 되돌린다 — 반만 저장된 그룹을 남기지 않는다.
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<string, mixed>  $data  검증된 입력 (access_user_uuids·access_role_ids·admin_uuids·board_ids 선택)
     * @return BoardGroup 저장된 그룹
     *
     * @throws PermissionEscalationException 그룹 관리자 지정·게시판 편입이 상한을 넘을 때(S17)
     * @throws ValidationException 접근 제한 그룹에 넣을 수 없는 게시판이 있을 때(S14)
     */
    public function updateWithMembers(BoardGroup $group, array $data): BoardGroup
    {
        $hasUsers = array_key_exists('access_user_uuids', $data);
        $hasRoles = array_key_exists('access_role_ids', $data);
        $hasAccess = $hasUsers || $hasRoles;
        $accessUsers = (array) ($data['access_user_uuids'] ?? []);
        $accessRoles = (array) ($data['access_role_ids'] ?? []);
        $adminUuids = array_key_exists('admin_uuids', $data) ? (array) $data['admin_uuids'] : null;
        $boardIds = array_key_exists('board_ids', $data) ? (array) $data['board_ids'] : null;
        unset($data['access_user_uuids'], $data['access_role_ids'], $data['admin_uuids'], $data['board_ids']);

        if (! $hasAccess && $adminUuids === null && $boardIds === null) {
            return $this->update($group, $data);
        }

        // 명단의 한쪽(회원 또는 역할)만 실려 오면 다른 쪽은 지금 값을 유지한다 — 실리지 않은 쪽을 비우지 않는다
        if ($hasAccess && ! ($hasUsers && $hasRoles)) {
            $current = $this->accessRepository->subjectsForGroups([(int) $group->id])[(int) $group->id] ?? ['user' => [], 'role' => []];

            if (! $hasUsers) {
                $accessUsers = $this->userRepository->findManyByIdsKeyed($current['user'])->pluck('uuid')->values()->all();
            }

            if (! $hasRoles) {
                $accessRoles = $current['role'];
            }
        }

        return DB::transaction(function () use ($group, $data, $hasAccess, $accessUsers, $accessRoles, $adminUuids, $boardIds) {
            // 순서가 S14 판정을 가른다. 같은 저장에서 제한을 끄면 정보를 먼저 고쳐 편입이 「제한 없는 그룹」 기준으로 판정되게 하고,
            // 그 밖에는 소속을 먼저 맞춰 제한을 켜는 update() 의 S14 검사가 새 소속까지 보고 뺀 게시판은 보지 않게 한다
            $turnsOff = (bool) $group->use_access_restriction
                && array_key_exists('use_access_restriction', $data)
                && ! (bool) $data['use_access_restriction'];

            if ($turnsOff) {
                $updated = $this->update($group, $data);
                if ($boardIds !== null) {
                    $this->syncBoards($updated, $boardIds);
                }
            } else {
                if ($boardIds !== null) {
                    $this->syncBoards($group, $boardIds);
                }
                $updated = $data === [] ? $group : $this->update($group, $data);
            }

            if ($hasAccess) {
                $this->saveAccess($updated, $accessUsers, $accessRoles);
            }

            if ($adminUuids !== null) {
                $this->saveAdmins($updated, array_values($adminUuids));
            }

            return $updated->refresh();
        });
    }

    /**
     * 접근 명단을 저장합니다 (회원 UUID·역할 ID).
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<int, string>  $userUuids  회원 UUID
     * @param  array<int, int>  $roleIds  역할 ID
     * @param  bool|null  $restrict  접근 제한 켜기·끄기 (null 이면 그대로)
     * @return array{before: array{user: array<int, int>, role: array<int, int>}, after: array{user: array<int, int>, role: array<int, int>}, use_access_restriction: bool} 이전·이후 명단과 저장 뒤 제한 여부
     */
    public function saveAccess(BoardGroup $group, array $userUuids, array $roleIds, ?bool $restrict = null): array
    {
        $groupId = (int) $group->id;
        $before = $this->accessRepository->subjectsForGroups([$groupId])[$groupId] ?? ['user' => [], 'role' => []];
        $wasRestricted = (bool) $group->use_access_restriction;
        $willRestrict = $restrict ?? $wasRestricted;

        if (! $wasRestricted && $willRestrict) {
            $this->assertRestrictionAllowed($group->boards()->get(), 'use_access_restriction');
        }

        $userIds = array_values(array_unique(array_map('intval', $this->userRepository->getIdsByUuids(array_values(array_unique($userUuids))))));
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));

        DB::transaction(function () use ($group, $groupId, $userIds, $roleIds, $wasRestricted, $willRestrict) {
            $this->accessRepository->replace($groupId, $userIds, $roleIds, Auth::id());

            if ($wasRestricted !== $willRestrict) {
                $this->groupRepository->update($group, ['use_access_restriction' => $willRestrict, 'updated_by' => Auth::id()]);
            }
        });

        $after = $this->accessRepository->subjectsForGroups([$groupId])[$groupId] ?? ['user' => [], 'role' => []];

        BoardGroupAccess::flush();

        if ($wasRestricted !== $willRestrict || ($willRestrict && $this->subjectsDiffer($before, $after))) {
            $this->announceReadChange($group->boards()->get());
        }

        if ($wasRestricted !== $willRestrict) {
            // 제한 토글은 그룹 수정 기록·SEO 무효화와 같은 길(after_update)로도 알린다 — 구독자가 한 훅만 봐도 놓치지 않게
            HookManager::doAction('sirsoft-board.group.after_update', $group->refresh(), ['use_access_restriction' => $willRestrict], ['use_access_restriction' => $wasRestricted] + $group->toArray());
        }

        HookManager::doAction('sirsoft-board.group.after_access_change', $group, $before, $after);
        $this->flushPublicCaches();

        return ['before' => $before, 'after' => $after, 'use_access_restriction' => $willRestrict];
    }

    /**
     * 그룹 관리자 명단을 저장합니다 (S17 상한).
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<int, string>  $userUuids  회원 UUID
     * @return array{before: array<int, int>, after: array<int, int>, changed: bool} 이전·이후
     *
     * @throws PermissionEscalationException 상한 위반 시
     */
    public function saveAdmins(BoardGroup $group, array $userUuids): array
    {
        $result = DB::transaction(fn () => $this->roleService->syncAdmins($group, $userUuids));

        if ($result['changed']) {
            HookManager::doAction('sirsoft-board.group.after_admins_change', $group, $result['before'], $result['after']);
            $this->flushPublicCaches();
        }

        return $result;
    }

    /**
     * 그룹 순서를 저장합니다 (전체 그룹 id 를 새 순서로).
     *
     * 순서는 그룹 전체에 걸친 값이라 board_groups.update 를 전체 범위로 가진 액터만 바꾼다.
     *
     * @param  array<int, int>  $ids  그룹 ID (새 순서)
     * @return void 반환값 없음
     *
     * @throws AccessDeniedHttpException 전체 범위가 아닐 때
     */
    public function reorder(array $ids): void
    {
        if (! $this->hasFullScope('sirsoft-board.board_groups.update')) {
            // 범위 판정(원장): 「본인만」 범위로는 전체 순서를 바꾸지 못한다 — getEffectiveScopeForPermission 로 판정
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        DB::transaction(fn () => $this->groupRepository->reorder(array_map('intval', $ids)));

        HookManager::doAction('sirsoft-board.group.after_reorder', $ids);
        $this->flushPublicCaches();
    }

    /**
     * 그룹을 지웁니다 — 소속 게시판은 그룹 해제(release) 또는 다른 그룹으로 옮기기(move)(D4). 게시판·글은 지우지 않는다.
     *
     * @param  BoardGroup  $group  그룹
     * @param  string  $boardsAction  release|move
     * @param  int|null  $targetGroupId  옮길 그룹 ID (move 일 때)
     * @return array<int, int> 영향 받은 게시판 ID
     *
     * @throws ValidationException 옮길 그룹이 제한 중인데 다른 확장이 막을 때(S14)
     * @throws PermissionEscalationException 옮길 그룹에 넣는 것이 상한을 넘을 때(S17)
     * @throws BoardCopyInProgressException 소속 게시판이 글 포함 복사로 채워지는 중일 때
     */
    public function delete(BoardGroup $group, string $boardsAction, ?int $targetGroupId = null): array
    {
        $boards = $group->boards()->get();
        $this->assertNoneCopying($boards);

        HookManager::doAction('sirsoft-board.group.before_delete', $group, $boardsAction, $targetGroupId);

        $target = $boardsAction === 'move' && $targetGroupId !== null ? $this->groupRepository->findById($targetGroupId) : null;

        if ($boardsAction === 'move' && ($target === null || (int) $target->id === (int) $group->id)) {
            throw ValidationException::withMessages([
                'target_group_id' => __('sirsoft-board::validation.board_group.target_group_invalid'),
            ]);
        }

        if ($target !== null && $target->use_access_restriction) {
            $this->assertRestrictionAllowed($boards, 'target_group_id');
        }

        $snapshot = $group->replicate()->forceFill(['id' => $group->id]);
        $boardIds = $boards->pluck('id')->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($group, $boards, $target) {
            foreach ($boards as $board) {
                $this->roleService->detachBoard($board, $group);

                if ($target !== null) {
                    $this->roleService->assertCanAttachBoard($board);
                }

                $this->boardRepository->update($board->id, ['board_group_id' => $target?->id]);
                $board->board_group_id = $target?->id;
                $board->unsetRelation('group');

                if ($target !== null) {
                    $this->roleService->attachBoard($board, $target);
                }
            }

            $this->accessRepository->deleteByGroup((int) $group->id);
            $this->roleService->deleteRole($group);
            $this->groupRepository->delete($group);
        });

        BoardGroupAccess::flush();

        foreach ($boards as $board) {
            HookManager::doAction('sirsoft-board.board.after_group_change', $board, (int) $snapshot->id, $target?->id);
        }

        if ($snapshot->use_access_restriction || ($target?->use_access_restriction ?? false)) {
            $this->announceReadChange($boards);
        }

        HookManager::doAction('sirsoft-board.group.after_delete', $snapshot, $boardsAction, $boardIds);
        $this->flushPublicCaches();

        return $boardIds;
    }

    /**
     * 게시판의 소속 그룹을 바꿉니다 (게시판 생성·수정·복사 경로에서 부른다, 트랜잭션 안).
     *
     * 옛 그룹 역할을 떼고 새 그룹 역할을 붙인다. 새 그룹이 있으면 S17 상한과, 새 그룹이 제한 중이면 S14 차단을 본다.
     * 훅 `sirsoft-board.board.after_group_change` 와 B-6 재색인은 커밋 뒤에 낸다.
     *
     * @param  Board  $board  게시판 (board_group_id 는 아직 옛 값이거나 이미 새 값일 수 있다)
     * @param  int|null  $fromGroupId  옛 그룹 ID
     * @param  int|null  $toGroupId  새 그룹 ID
     * @return void 반환값 없음
     *
     * @throws ValidationException 다른 확장이 막을 때(S14)
     * @throws PermissionEscalationException 상한 위반 시(S17)
     */
    public function changeBoardGroup(Board $board, ?int $fromGroupId, ?int $toGroupId): void
    {
        if ($fromGroupId === $toGroupId) {
            return;
        }

        $from = $fromGroupId !== null ? $this->groupRepository->findById($fromGroupId) : null;
        $to = $toGroupId !== null ? $this->groupRepository->findById($toGroupId) : null;

        if ($to !== null && $to->use_access_restriction) {
            $this->assertRestrictionAllowed(collect([$board]), 'board_group_id');
        }

        if ($to !== null) {
            $this->roleService->assertCanAttachBoard($board);
        }

        if ($from !== null) {
            $this->roleService->detachBoard($board, $from);
        }

        if ((int) ($board->board_group_id ?? 0) !== (int) ($toGroupId ?? 0)) {
            $this->boardRepository->update($board->id, ['board_group_id' => $toGroupId]);
            $board->board_group_id = $toGroupId;
        }
        $board->unsetRelation('group');

        if ($to !== null) {
            $this->roleService->attachBoard($board, $to);
        }

        BoardGroupAccess::flush();

        $restrictedChange = ($from?->use_access_restriction ?? false) || ($to?->use_access_restriction ?? false);

        DB::afterCommit(function () use ($board, $fromGroupId, $toGroupId, $restrictedChange): void {
            HookManager::doAction('sirsoft-board.board.after_group_change', $board, $fromGroupId, $toGroupId);

            if ($restrictedChange) {
                $this->announceReadChange(collect([$board]));
            }

            $this->flushPublicCaches();
        });
    }

    /**
     * 그룹의 소속 게시판을 주어진 목록으로 맞춥니다 (그룹 화면 「소속 게시판」 카드, 트랜잭션 안에서 부른다).
     *
     * 빠진 게시판은 그룹 해제, 새로 든 게시판은 편입(다른 그룹 소속이면 그 그룹에서 이동)이다. 게시판마다 게시판 화면과
     * 같은 경로({@see self::changeBoardGroup()})를 거치므로 그룹 역할 주입·제거, S14 차단, S17 상한, 훅
     * `sirsoft-board.board.after_group_change`(활동 로그·SEO), 읽기 범위 알림이 그대로 따라온다. 하나라도 막히면
     * 예외가 트랜잭션을 통째로 되돌린다(부분 반영 없음).
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<int, int|string>  $boardIds  소속시킬 게시판 ID 전체
     * @return array{added: array<int, int>, removed: array<int, int>} 편입·해제된 게시판 ID
     *
     * @throws BoardGroupAttachDeniedException 편입이 상한을 넘을 때(S17, 막힌 게시판 이름을 싣는다)
     * @throws ValidationException 접근 제한 그룹에 넣을 수 없는 게시판이 있을 때(S14)
     * @throws BoardCopyInProgressException 넣거나 빼는 게시판이 글 포함 복사로 채워지는 중일 때
     */
    public function syncBoards(BoardGroup $group, array $boardIds): array
    {
        $groupId = (int) $group->id;
        $wanted = array_values(array_unique(array_map('intval', $boardIds)));
        $current = $group->boards()->pluck('id')->map(fn ($id) => (int) $id)->all();

        $removed = array_values(array_diff($current, $wanted));
        $added = array_values(array_diff($wanted, $current));

        $changed = [...$removed, ...$added];
        if ($changed !== []) {
            $this->assertNoneCopying($this->boardRepository->query()->whereIn('id', $changed)->get(['id', 'name']));
        }

        foreach ($removed as $id) {
            $board = $this->boardRepository->find($id);
            if ($board instanceof Board) {
                $this->changeBoardGroup($board, $groupId, null);
            }
        }

        foreach ($added as $id) {
            $board = $this->boardRepository->find($id);
            if (! $board instanceof Board) {
                continue;
            }

            try {
                $this->changeBoardGroup($board, $board->board_group_id !== null ? (int) $board->board_group_id : null, $groupId);
            } catch (BoardGroupAttachDeniedException $e) {
                throw $e;
            } catch (PermissionEscalationException) {
                throw new BoardGroupAttachDeniedException($board->getLocalizedName());
            } catch (ValidationException $e) {
                // S14 사유는 게시판 화면 칸(board_group_id) 이름으로 온다 — 그룹 화면에서는 카드 칸(board_ids) 아래 보이게 옮긴다
                throw ValidationException::withMessages(['board_ids' => array_values(array_merge(...array_values($e->errors())))]);
            }
        }

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * 소속 그룹을 바꿀 게시판 중 글 포함 복사로 채워지는 중인 것이 있으면 막습니다.
     *
     * 게시판 수정은 복사가 끝날 때까지 그룹 칸까지 409 다. 그룹 화면의 저장·삭제도 같은 값을 바꾸므로 같이 막는다.
     *
     * @param  Collection<int, Board>  $boards  소속이 바뀔 게시판
     * @return void 막지 않으면 그대로 돌아온다
     *
     * @throws BoardCopyInProgressException 복사 중인 게시판이 있을 때 (게시판 이름을 싣는다)
     */
    private function assertNoneCopying(Collection $boards): void
    {
        $copyingIds = app(BoardCopyService::class)->copyingTargetIds($boards->pluck('id')->map(fn ($id) => (int) $id)->all());
        $copying = $boards->first(fn (Board $board) => in_array((int) $board->id, $copyingIds, true));

        if ($copying !== null) {
            throw new BoardCopyInProgressException(BoardCopyInProgressException::ACTION_GROUP, $copying->getLocalizedName());
        }
    }

    /**
     * 다른 확장이 「접근 제한 그룹에 이 게시판들」을 막는지 확인합니다 (S14).
     *
     * @param  Collection<int, Board>  $boards  대상 게시판
     * @param  string  $field  오류를 붙일 입력 이름
     * @return void 막지 않으면 그대로 돌아온다
     *
     * @throws ValidationException 막는 사유가 있을 때 (422)
     */
    public function assertRestrictionAllowed(Collection $boards, string $field): void
    {
        if ($boards->isEmpty()) {
            return;
        }

        $reason = HookManager::applyFilters('sirsoft-board.group.filter_restriction_block_reason', null, $boards);

        if (is_array($reason) && ($reason['label'] ?? '') !== '') {
            throw ValidationException::withMessages([$field => [(string) $reason['label']]]);
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 내부
    // ─────────────────────────────────────────────────────────────

    /**
     * 게시판마다 읽기 범위 변경을 알립니다 (SEO 캐시·사이트맵 재색인 — 기존 구독자 경로, B-6).
     *
     * @param  iterable<Board>  $boards  게시판
     * @return void 반환값 없음
     */
    private function announceReadChange(iterable $boards): void
    {
        foreach ($boards as $board) {
            DB::afterCommit(static function () use ($board): void {
                HookManager::doAction('sirsoft-board.permissions.read_roles_changed', $board);
            });
        }
    }

    /**
     * 공용 캐시 태그를 비웁니다 (사용자 무관 집합 + 응답 시점 게이트라 캐시 키에 그룹 축을 더하지 않는다 — B-6·⑧).
     *
     * @return void 반환값 없음
     */
    private function flushPublicCaches(): void
    {
        $this->cache->forget('boards:list');
        $this->cache->flushTags(['board-menu']);
        $this->cache->flushTags(['board-list']);
        $this->cache->flushTags(['board-posts']);
    }

    /**
     * 두 명단이 다른지.
     *
     * @param  array{user: array<int, int>, role: array<int, int>}  $a  명단
     * @param  array{user: array<int, int>, role: array<int, int>}  $b  명단
     * @return bool 다르면 true
     */
    private function subjectsDiffer(array $a, array $b): bool
    {
        foreach (['user', 'role'] as $type) {
            $x = $a[$type] ?? [];
            $y = $b[$type] ?? [];
            sort($x);
            sort($y);
            if ($x !== $y) {
                return true;
            }
        }

        return false;
    }
}
