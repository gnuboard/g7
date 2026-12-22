<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Repositories\PermissionRepositoryInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Enums\ExtensionOwnerType;
use App\Enums\PermissionType;
use App\Exceptions\PermissionEscalationException;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\User;
use App\Support\LocalizedValue;
use App\Support\PermissionEscalationGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardPermissionRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 게시판 권한 관리 서비스
 *
 * 게시판별 동적 권한 생성/삭제를 담당합니다.
 * 계층 구조: sirsoft-board (루트) → sirsoft-board.{slug} (카테고리) → sirsoft-board.{slug}.{action} (액션)
 */
class BoardPermissionService
{
    use ChecksBoardPermission;

    /**
     * 모듈 identifier
     *
     * @var string
     */
    private const MODULE_IDENTIFIER = 'sirsoft-board';

    /** 권한 문구 묶음에서 게시판 묶음(부모 권한) 문구의 키 — `:name` 자리에 게시판 이름이 들어간다 */
    private const BOARD_TEXT_KEY = 'board';

    /**
     * 권한 저장소
     */
    private PermissionRepositoryInterface $permissionRepository;

    /**
     * 역할 저장소
     */
    private RoleRepositoryInterface $roleRepository;

    /**
     * 게시판 저장소
     */
    private BoardRepositoryInterface $boardRepository;

    /**
     * 게시판 동적 권한 저장소
     */
    private BoardPermissionRepositoryInterface $boardPermissionRepository;

    /**
     * 생성자
     *
     * 인자 없이 만드는 호출처(API 문서 표본 생성 등)가 있어 저장소는 컨테이너에서 기본값을 받는다.
     *
     * @param  PermissionRepositoryInterface|null  $permissionRepository  권한 저장소
     * @param  RoleRepositoryInterface|null  $roleRepository  역할 저장소
     * @param  BoardRepositoryInterface|null  $boardRepository  게시판 저장소
     * @param  BoardPermissionRepositoryInterface|null  $boardPermissionRepository  게시판 동적 권한 저장소
     */
    public function __construct(
        ?PermissionRepositoryInterface $permissionRepository = null,
        ?RoleRepositoryInterface $roleRepository = null,
        ?BoardRepositoryInterface $boardRepository = null,
        ?BoardPermissionRepositoryInterface $boardPermissionRepository = null
    ) {
        $this->permissionRepository = $permissionRepository ?? app(PermissionRepositoryInterface::class);
        $this->roleRepository = $roleRepository ?? app(RoleRepositoryInterface::class);
        $this->boardRepository = $boardRepository ?? app(BoardRepositoryInterface::class);
        $this->boardPermissionRepository = $boardPermissionRepository ?? app(BoardPermissionRepositoryInterface::class);
    }

    /**
     * 게시판 권한을 생성하거나 업데이트합니다.
     *
     * 계층 구조:
     * - 1단계: sirsoft-board (모듈 루트, parent_id=null)
     * - 2단계: sirsoft-board.{slug} (게시판 카테고리, parent_id=모듈 루트 ID)
     * - 3단계: sirsoft-board.{slug}.{action} (개별 권한, parent_id=카테고리 ID)
     *
     * @param  Board  $board  대상 게시판
     * @param  array  $permissions  사용자가 설정한 권한 (프론트엔드에서 전달)
     * @param  array<string>|null  $onlyKeys  null이면 전체 적용, 지정 시 해당 키만 역할 업데이트
     * @return void
     */
    public function ensureBoardPermissions(Board $board, array $permissions = [], ?array $onlyKeys = null): void
    {
        // 1. 모듈 루트 권한 생성 (최초 1회, 이미 존재하면 skip)
        $moduleRootPermission = $this->permissionRepository->findByIdentifier(self::MODULE_IDENTIFIER)
            ?? $this->permissionRepository->create([
                'identifier' => self::MODULE_IDENTIFIER,
                'name' => ['ko' => '게시판', 'en' => 'Board'],
                'description' => ['ko' => '게시판 모듈', 'en' => 'Board module'],
                'extension_type' => ExtensionOwnerType::Module,
                'extension_identifier' => self::MODULE_IDENTIFIER,
                'type' => PermissionType::Admin,
                'parent_id' => null,
            ]);

        // 이름·설명은 활성 언어팩의 번역까지 담는다(역할 관리 화면이 관리자 언어로 보인다)
        $texts = $this->permissionTexts();

        // 2. 게시판 카테고리 권한 생성 (부모)
        $categoryPermission = $this->permissionRepository->updateOrCreate(
            ['identifier' => self::MODULE_IDENTIFIER.".{$board->slug}"],
            [
                'name' => $this->fillBoardName($texts[self::BOARD_TEXT_KEY]['name'], $board),
                'description' => $this->fillBoardName($texts[self::BOARD_TEXT_KEY]['description'], $board),
                'extension_type' => ExtensionOwnerType::Module,
                'extension_identifier' => self::MODULE_IDENTIFIER,
                'type' => PermissionType::Admin,
                'parent_id' => $moduleRootPermission->id,
            ]
        );

        // 3. 액션 권한 생성 (자식)
        $permissionDefinitions = config('sirsoft-board.board_permission_definitions');
        $basicDefaults = g7_module_settings('sirsoft-board', 'basic_defaults', []);
        $defaultPermissions = $basicDefaults['default_board_permissions'] ?? [];

        // 설정을 읽지 못하면 게시판 생성 쪽(BoardService::injectBoardRolesToPermissions)과 같이 권한
        // 정의 키마다 빈 역할로 채운다. 그래야 아래에서 주입하는 게시판 자기 관리자·스텝 역할이 기본
        // ACL 로 분류돼, 「요청이 더 얹은 역할」로 권한 부여 상한 검사를 받지 않는다.
        if (empty($defaultPermissions)) {
            $defaultPermissions = array_fill_keys(array_keys($permissionDefinitions), []);
        }

        // 게시판 생성/수정 시($onlyKeys=null)에만 manager/step 자동주입
        // 일괄적용 시($onlyKeys 지정)에는 해당 게시판의 기존 manager/step을 건드리지 않음
        if ($onlyKeys === null) {
            $defaultPermissions = $this->injectBoardRoles($defaultPermissions, $board->slug);
        }

        foreach ($permissionDefinitions as $key => $definition) {
            // 권한 identifier 생성 (3단계: sirsoft-board.{slug}.{action})
            $identifier = self::MODULE_IDENTIFIER.".{$board->slug}.{$key}";

            // 권한 타입 결정: admin.*로 시작하면 Admin, 아니면 User
            $permissionType = str_starts_with($key, 'admin.')
                ? PermissionType::Admin
                : PermissionType::User;

            // 권한 생성 또는 업데이트
            $attributes = [
                'name' => $texts[$key]['name'],
                'description' => $texts[$key]['description'],
                'extension_type' => ExtensionOwnerType::Module,
                'extension_identifier' => self::MODULE_IDENTIFIER,
                'type' => $permissionType,
                'parent_id' => $categoryPermission->id,
            ];

            // scope 메타데이터가 정의된 경우 resource_route_key/owner_key 설정
            if (isset($definition['scope'])) {
                $attributes['resource_route_key'] = $definition['scope']['resource_route_key'];
                $attributes['owner_key'] = $definition['scope']['owner_key'];
            }

            $permission = $this->permissionRepository->updateOrCreate(
                ['identifier' => $identifier],
                $attributes
            );

            // 4. 역할 할당
            // $onlyKeys가 지정된 경우 해당 키만 역할 업데이트 (부분 적용), 나머지는 건너뜀
            if ($onlyKeys !== null && ! in_array($key, $onlyKeys, true)) {
                continue;
            }
            $this->assignRolesToPermission(
                $permission,
                $key,
                $board,
                $permissions,
                $defaultPermissions,
                $onlyKeys !== null,
                $permission->wasRecentlyCreated
            );
        }

        // 그룹에 든 게시판이면 그룹 관리자 역할을 이 게시판의 권한 전부에 붙인다 — 권한 정의에 키가 늘어난 뒤
        // (S4 등) 저장·업그레이드가 새 키를 만들면 그 키에도 붙는다. 이미 붙은 키는 건드리지 않는다(멱등)
        if ($board->board_group_id !== null && $board->group !== null) {
            app(BoardGroupRoleService::class)->attachBoard($board, $board->group);
        }
    }

    /**
     * 게시판 권한의 이름·설명을 활성 언어팩 번역까지 담아 반환합니다.
     *
     * 게시판마다 생기는 권한은 식별자에 게시판 주소가 들어가 언어팩의 권한 시드(`permissions.json`, 고정 식별자)로는
     * 번역할 수 없다. 권한 키로 찾는 시드(`board_permissions.json`)를 따로 둔다.
     *
     * @return array<string, array{key: string, name: array<string, string>, description: array<string, string>}> 권한 키 => 문구
     */
    private function permissionTexts(): array
    {
        $entries = [[
            'key' => self::BOARD_TEXT_KEY,
            'name' => ['ko' => ':name 게시판', 'en' => ':name board'],
            'description' => ['ko' => ':name 게시판 권한', 'en' => ':name board permissions'],
        ]];

        foreach ((array) config('sirsoft-board.board_permission_definitions', []) as $key => $definition) {
            $entries[] = ['key' => $key, 'name' => $definition['name'], 'description' => $definition['description']];
        }

        return array_column(HookManager::applyFilters('seed.sirsoft-board.board_permissions.translations', $entries), null, 'key');
    }

    /**
     * 문구의 `:name` 자리에 그 언어의 게시판 이름을 넣습니다.
     *
     * @param  array<string, string>  $texts  언어별 문구
     * @param  Board  $board  게시판
     * @return array<string, string> 언어별 문구
     */
    private function fillBoardName(array $texts, Board $board): array
    {
        foreach ($texts as $locale => $text) {
            $texts[$locale] = str_replace(':name', (string) (LocalizedValue::pick($board->name, $locale) ?? ''), $text);
        }

        return $texts;
    }

    /**
     * 이미 있는 게시판 권한의 이름·설명을 지금 켜진 언어팩 기준으로 다시 씁니다.
     *
     * 언어팩을 켜거나 끌 때 시더(`BoardPermissionNameSeeder`)가 부른다. 역할 연결과 범위는 건드리지 않는다.
     *
     * @return int 고친 권한 수
     */
    public function refreshPermissionTexts(): int
    {
        $texts = $this->permissionTexts();
        $boards = $this->boardRepository->all();
        $updated = 0;

        foreach ($texts as $key => $text) {
            if ($key === self::BOARD_TEXT_KEY) {
                foreach ($boards as $board) {
                    $updated += $this->boardPermissionRepository->updateTexts(
                        [self::MODULE_IDENTIFIER.".{$board->slug}"],
                        $this->fillBoardName($text['name'], $board),
                        $this->fillBoardName($text['description'], $board),
                    );
                }

                continue;
            }

            $updated += $this->boardPermissionRepository->updateTexts(
                $boards->map(fn (Board $board) => self::MODULE_IDENTIFIER.".{$board->slug}.{$key}")->all(),
                $text['name'],
                $text['description'],
            );
        }

        return $updated;
    }

    /**
     * 권한에 역할을 할당합니다.
     *
     * 역할을 붙이거나 떼는 것은 그 역할의 회원 전원에게 이 권한을 주거나 빼는 것이라, 액터가
     * 이 권한을 가진 범위 안에서만 허용한다(권한 부여 상한 — PermissionEscalationGuard). 이
     * 검사가 없어 게시판 수정 권한만 가진 위임 관리자가 자기 역할을 admin.manage·비밀글 열람에
     * 붙여 스스로 올라가던 전례가 있다(KVE-2026-2367). 게시판을 새로 만들 때 설정 기본값이 정한
     * 역할(기본 ACL)은 액터와 무관한 시스템 기준이라 검사하지 않고, 그 위에 요청이 더 얹는
     * 역할만 기본 ACL 이 붙은 뒤의 액터 권한으로 판정한다.
     *
     * @param  Permission  $permission  대상 권한
     * @param  string  $key  권한 키 (posts.list 등)
     * @param  Board  $board  게시판
     * @param  array  $permissions  사용자 설정 권한
     * @param  array  $defaultPermissions  기본 권한 설정
     * @param  bool  $isBulkApply  일괄 적용 여부 (게시판 manager/step 역할 해제 보호)
     * @param  bool  $isNewPermission  이번 호출에서 새로 만든 권한인지 (게시판 생성)
     * @return void 반환값 없음
     *
     * @throws PermissionEscalationException 액터가 이 권한을 가진 범위를 넘어 역할을 바꾸려 할 때
     */
    private function assignRolesToPermission(
        Permission $permission,
        string $key,
        Board $board,
        array $permissions,
        array $defaultPermissions,
        bool $isBulkApply = false,
        bool $isNewPermission = false
    ): void {
        // 프론트엔드에서는 posts_list 형식으로 전송되므로 변환하여 찾기
        $frontendKey = str_replace('.', '_', $key);
        $permissionData = $permissions[$frontendKey] ?? $permissions[$key] ?? null;

        // 최종 할당할 역할 배열 계산
        if ($permissionData !== null) {
            $targetRoles = $permissionData['roles'] ?? [];
        } else {
            // 사용자 설정이 없으면 config 기본값 사용 (null이면 전체 허용 → 빈 배열)
            $defaultRoles = $defaultPermissions[$key] ?? null;
            $targetRoles = is_array($defaultRoles) ? $defaultRoles : [];
        }

        // diff 계산: 추가/제거분만 처리하여 granted_at 보존
        $currentIdentifiers = $permission->roles()->pluck('identifier')->toArray();
        $toAdd = array_diff($targetRoles, $currentIdentifiers);
        $toRemove = array_diff($currentIdentifiers, $targetRoles);

        // 그룹 관리자 역할(`sirsoft-board.groups.{slug}.admin`)은 개별 수정·일괄 적용 모두에서 보호한다 — 게시판 폼은
        // 이 역할을 보내지 않으므로(보호 역할로 표시만 한다) 보호하지 않으면 저장할 때마다 그룹 관리자 위임이 지워진다.
        // 이 역할의 연결은 BoardGroupRoleService(그룹 소속 변경·그룹 삭제)만 바꾼다(계획 C-2)
        $toAdd = array_values(array_filter($toAdd, fn ($identifier) => BoardGroup::slugFromRoleIdentifier((string) $identifier) === null));
        $toRemove = array_values(array_filter($toRemove, fn ($identifier) => BoardGroup::slugFromRoleIdentifier((string) $identifier) === null));

        // 일괄적용 시에만 manager/step 보호 — 개별 게시판 수정 시에는 그대로 반영
        if ($isBulkApply) {
            $protectedRoles = [
                "sirsoft-board.{$board->slug}.manager",
                "sirsoft-board.{$board->slug}.step",
            ];
            $toRemove = array_values(array_diff($toRemove, $protectedRoles));
        }

        if (empty($toAdd) && empty($toRemove)) {
            return;
        }

        if ($isNewPermission) {
            // 새 권한은 붙어 있던 역할이 없어 떼는 쪽이 없다. 기본 ACL 먼저 붙이고, 요청이 더 얹는
            // 역할만 그 뒤의 액터 권한으로 판정한다 — 기본 ACL 로 이 권한을 갖게 된 액터(admin 역할
            // 등)가 생성과 동시에 역할을 더 얹는 정상 흐름을 막지 않기 위해서다.
            $defaultRoles = is_array($defaultPermissions[$key] ?? null) ? $defaultPermissions[$key] : [];
            $baseline = array_values(array_intersect($toAdd, $defaultRoles));
            $extras = array_values(array_diff($toAdd, $defaultRoles));

            if (! empty($baseline)) {
                $this->attachRoles($permission, $baseline, $board, $key);
            }

            if (! empty($extras)) {
                $this->assertRoleChangeWithinActorCeiling($permission);
                $this->attachRoles($permission, $extras, $board, $key);
            }

            return;
        }

        $this->assertRoleChangeWithinActorCeiling($permission);

        if (! empty($toRemove)) {
            $removeIds = $this->roleRepository->getByIdentifiers($toRemove)->pluck('id')->toArray();
            $permission->roles()->detach($removeIds);
        }

        if (! empty($toAdd)) {
            $this->attachRoles($permission, $toAdd, $board, $key);
        }

        // 목록 보기·글 읽기 권한의 역할이 바뀌면 비회원이 이 게시판 목록(게시판 주소)·글(글 주소)을 볼 수 있는지가 달라질 수
        // 있다 — 사이트맵 색인이 따라가야 한다(S6). 코어 역할 관리는 `core.role.after_sync_permissions` 로 알리지만 이 경로(게시판
        // 수정 화면·일괄 적용)는 역할-권한 행을 직접 맞추므로 따로 알린다. 저장이 확정된 뒤에 알린다(묶인 트랜잭션이 되돌려지면 알리지 않는다).
        if ($key === 'posts.read' || $key === 'posts.list') {
            DB::afterCommit(static function () use ($board): void {
                HookManager::doAction('sirsoft-board.permissions.read_roles_changed', $board);
            });
        }
    }

    /**
     * 이 권한에 붙은 역할을 바꾸는 것이 액터의 권한 부여 상한 안인지 확인합니다.
     *
     * 역할-권한 매핑을 바꾸는 것은 그 권한을 부여·회수하는 것과 같으므로 코어 역할 편집과 같은
     * 상한(보유 + 범위)을 받는다. 부여되는 행은 범위 없이(전체) 붙으므로 액터도 이 권한을 전체
     * 범위로 가져야 한다. 슈퍼관리자와 인증 액터가 없는 내부 경로(설치·시드·업그레이드)는
     * 가드가 그대로 통과시킨다.
     *
     * @param  Permission  $permission  역할이 바뀌는 권한
     * @return void 반환값 없음
     *
     * @throws PermissionEscalationException 액터가 이 권한을 전체 범위로 갖지 않았을 때
     */
    private function assertRoleChangeWithinActorCeiling(Permission $permission): void
    {
        // 같은 요청 안에서 앞선 키의 매핑이 바뀌었을 수 있다 — 요청 시작 때 읽어 둔 액터 권한이
        // 아니라 지금 저장된 권한으로 판정한다.
        $actor = Auth::user();
        if ($actor instanceof User) {
            $actor->flushPermissionCaches();
            $actor->unsetRelation('roles');
        }

        app(PermissionEscalationGuard::class)->assertGrantWithinActorCeiling([
            ['id' => $permission->id, 'scope_type' => null],
        ]);
    }

    /**
     * 원본 게시판의 역할 권한 범위(본인 글만·소유역할)를 복사본에 옮깁니다 (1.3.4 D11).
     *
     * 게시판 폼은 역할 이름만 싣고 범위는 싣지 않는다. 옮기지 않으면 원본에서 「본인 글만」이던 역할이 복사본에서는 전체로
     * 풀려, 글 포함 복사 뒤 남의 글이 열린다. 폼에서 뺀 역할은 붙이지 않고, 이미 붙은 연결의 범위만 좁힌다.
     * 게시판 관리자·스텝 역할은 게시판마다 따로라 역할 번호가 다르다 — 원본의 것을 복사본의 같은 자리 역할로 바꿔 옮긴다.
     *
     * @param  Board  $source  원본 게시판
     * @param  Board  $target  복사본 게시판
     * @return void 반환값 없음
     */
    public function copyRoleScopes(Board $source, Board $target): void
    {
        $boardRoleIds = [];
        foreach (['manager', 'step'] as $suffix) {
            $sourceRole = $this->roleRepository->findByIdentifier(self::MODULE_IDENTIFIER.".{$source->slug}.{$suffix}");
            $targetRole = $this->roleRepository->findByIdentifier(self::MODULE_IDENTIFIER.".{$target->slug}.{$suffix}");
            if ($sourceRole !== null && $targetRole !== null) {
                $boardRoleIds[(int) $sourceRole->id] = (int) $targetRole->id;
            }
        }

        foreach (array_keys((array) config('sirsoft-board.board_permission_definitions', [])) as $key) {
            $from = $this->permissionRepository->findByIdentifier(self::MODULE_IDENTIFIER.".{$source->slug}.{$key}");
            $to = $this->permissionRepository->findByIdentifier(self::MODULE_IDENTIFIER.".{$target->slug}.{$key}");
            if ($from === null || $to === null) {
                continue;
            }

            foreach ($from->roles()->withPivot('scope_type')->wherePivotNotNull('scope_type')->get() as $role) {
                $to->roles()->updateExistingPivot($boardRoleIds[(int) $role->id] ?? $role->id, ['scope_type' => $role->pivot->scope_type]);
            }
        }

        PermissionHelper::clearPermissionScopeCache();
    }

    /**
     * 권한에 역할들을 attach합니다.
     *
     * @param  Permission  $permission  대상 권한
     * @param  array  $roleIdentifiers  역할 identifier 배열
     * @param  Board  $board  게시판
     * @param  string  $key  권한 키
     * @return void 반환값 없음
     */
    private function attachRoles(Permission $permission, array $roleIdentifiers, Board $board, string $key): void
    {
        $existingRoles = $this->roleRepository->getByIdentifiers($roleIdentifiers);

        if ($existingRoles->isEmpty()) {
            Log::warning("게시판 '{$board->slug}' 권한 '{$key}': 설정된 역할이 존재하지 않습니다.", [
                'board_slug' => $board->slug,
                'permission_key' => $key,
                'requested_roles' => $roleIdentifiers,
            ]);

            return;
        }

        foreach ($existingRoles as $role) {
            $permission->roles()->attach($role->id, [
                'granted_at' => now(),
                'granted_by' => Auth::id(),
            ]);
        }
    }

    /**
     * 게시판의 모든 권한을 삭제합니다.
     *
     * 카테고리 권한(`sirsoft-board.{slug}`)과 그 하위 권한을 깊은 자식부터 명시적으로 지운다(DB CASCADE 비의존).
     * 권한마다 역할 부여(`role_permissions`)를 떼고 훅 매핑(`permission_hooks`)을 지운 뒤 권한 행을 지운다.
     *
     * 지울 대상은 두 갈래로 모은다 — 카테고리의 `parent_id` 사슬로 이어진 하위 트리, 그리고 사슬에서 떨어져
     * `parent_id` 가 비어 있어도 식별자가 이 게시판의 액션 권한(`sirsoft-board.{slug}.{action}`, 권한 정의 키 기준)인 행.
     * 식별자 접두로 넓게 훑지 않는 것은 다른 게시판·모듈 고정 권한을 건드리지 않기 위해서다.
     *
     * @param  Board  $board  대상 게시판
     * @return void 반환값 없음
     */
    public function removeBoardPermissions(Board $board): void
    {
        $categoryIdentifier = self::MODULE_IDENTIFIER.".{$board->slug}";

        /** @var array<int, array{permission: Permission, depth: int}> $nodes 권한 ID → 권한·깊이 */
        $nodes = [];

        $categoryPermission = $this->permissionRepository->findByIdentifier($categoryIdentifier);

        if ($categoryPermission) {
            $queue = [[$categoryPermission, 0]];

            while ($queue !== []) {
                [$node, $depth] = array_shift($queue);

                if (isset($nodes[$node->id])) {
                    continue;
                }

                $nodes[$node->id] = ['permission' => $node, 'depth' => $depth];

                foreach ($this->boardPermissionRepository->getChildren($node) as $child) {
                    $queue[] = [$child, $depth + 1];
                }
            }
        }

        // parent_id 사슬에서 떨어진 이 게시판의 액션 권한
        foreach (array_keys(config('sirsoft-board.board_permission_definitions', [])) as $key) {
            $permission = $this->permissionRepository->findByIdentifier("{$categoryIdentifier}.{$key}");

            if ($permission && ! isset($nodes[$permission->id])) {
                $nodes[$permission->id] = ['permission' => $permission, 'depth' => PHP_INT_MAX];
            }
        }

        // 깊은 자식부터 지운다 — 부모가 먼저 지워지면 외래키 연쇄가 자식을 지워 역할·훅 정리를 건너뛴다
        uasort($nodes, fn (array $a, array $b) => $b['depth'] <=> $a['depth']);

        $this->boardPermissionRepository->deleteWithRelations(array_column($nodes, 'permission'));
    }

    /**
     * 게시판의 권한을 업데이트합니다.
     *
     * permissions 테이블은 유지하고, role_permissions만 동기화합니다.
     *
     * @param  Board  $board  대상 게시판
     * @param  array  $permissions  사용자가 설정한 권한 (프론트엔드에서 전달)
     * @param  array<string>|null  $onlyKeys  null이면 전체 적용, 지정 시 해당 키만 역할 업데이트
     * @return void
     */
    public function updateBoardPermissions(Board $board, array $permissions, ?array $onlyKeys = null): void
    {
        // ensureBoardPermissions가 updateOrCreate를 사용하므로
        // 권한 업데이트도 동일한 메서드 사용
        $this->ensureBoardPermissions($board, $permissions, $onlyKeys);
    }

    /**
     * 게시판별 관리자/스텝 역할을 기본 권한 설정에 주입합니다.
     *
     * 관리자 역할: 모든 권한에 추가
     * 스텝 역할: admin.manage, manager 제외한 모든 권한에 추가
     *
     * @param  array  $defaultPermissions  기본 권한 설정
     * @param  string  $slug  게시판 슬러그
     * @return array 게시판별 역할이 추가된 권한 설정
     */
    private function injectBoardRoles(array $defaultPermissions, string $slug): array
    {
        $managerIdentifier = "sirsoft-board.{$slug}.manager";
        $stepIdentifier = "sirsoft-board.{$slug}.step";

        // 스텝 역할이 제외되는 권한 키
        $stepExcludedKeys = ['admin.manage', 'manager'];

        foreach ($defaultPermissions as $key => $roles) {
            if (! is_array($roles)) {
                continue;
            }

            // 관리자 역할: 모든 권한에 추가
            $roles[] = $managerIdentifier;

            // 스텝 역할: admin.manage, manager 제외
            if (! in_array($key, $stepExcludedKeys)) {
                $roles[] = $stepIdentifier;
            }

            $defaultPermissions[$key] = $roles;
        }

        return $defaultPermissions;
    }

    /**
     * 권한이 "전체" 허용인지 확인합니다.
     *
     * role_permissions 테이블에 해당 권한 레코드가 없으면 전체 허용으로 판단합니다.
     *
     * @param  Permission  $permission  확인할 권한
     * @return bool 붙은 역할이 없어 전체 허용이면 true
     */
    public function isPublicPermission(Permission $permission): bool
    {
        return $permission->roles()->count() === 0;
    }

    /**
     * 모듈 레벨 권한에 역할을 재할당합니다.
     *
     * role_permissions 테이블에 granted_at, granted_by 컬럼이 존재하므로
     * sync() 대신 detach() + attach() 패턴을 사용합니다.
     *
     * @param  array  $permissionRoleMap  권한 identifier => 역할 identifier 배열 매핑
     * @return void
     */
    public function syncModulePermissionRoles(array $permissionRoleMap): void
    {
        // 한 키라도 상한 밖이면 아무것도 바꾸지 않는다 — 쓰기 전에 전 키를 먼저 판정한다.
        $this->assertModulePermissionRolesChangeAllowed($permissionRoleMap);

        foreach ($permissionRoleMap as $identifier => $roleIdentifiers) {
            $permission = $this->permissionRepository->findByIdentifier($identifier);
            if (! $permission) {
                continue;
            }

            $currentIdentifiers = $permission->roles()->pluck('identifier')->toArray();

            $toAdd = array_diff($roleIdentifiers, $currentIdentifiers);
            $toRemove = array_diff($currentIdentifiers, $roleIdentifiers);

            if (empty($toAdd) && empty($toRemove)) {
                continue;
            }

            if (! empty($toRemove)) {
                $removeIds = $this->roleRepository->getByIdentifiers($toRemove)->pluck('id')->toArray();
                $permission->roles()->detach($removeIds);
            }

            if (! empty($toAdd)) {
                $roles = $this->roleRepository->getByIdentifiers($toAdd);
                foreach ($roles as $role) {
                    $permission->roles()->attach($role->id, [
                        'granted_at' => now(),
                        'granted_by' => Auth::id(),
                    ]);
                }
            }
        }
    }

    /**
     * 모듈 레벨 권한의 역할 재할당이 액터의 권한 부여 상한 안인지 확인합니다.
     *
     * 역할이 실제로 바뀌는 권한만 판정한다 — 설정 화면은 저장할 때마다 현재 역할 목록을 그대로
     * 다시 보내므로, 바뀌지 않은 키까지 검사하면 이 권한을 갖지 않은 설정 관리자의 다른 설정
     * 저장까지 막힌다. 신고 관리 권한에 자기 역할을 붙여 신고 처리 권한을 스스로 얻던 경로를
     * 게시판 권한 저장(KVE-2026-2367)과 같은 상한으로 막는다.
     *
     * @param  array<string, array<int, string>>  $permissionRoleMap  권한 identifier => 역할 identifier 배열
     * @return void 반환값 없음
     *
     * @throws PermissionEscalationException 바뀌는 권한 중 하나라도 액터가 전체 범위로 갖지 않았을 때
     */
    public function assertModulePermissionRolesChangeAllowed(array $permissionRoleMap): void
    {
        foreach ($permissionRoleMap as $identifier => $roleIdentifiers) {
            $permission = $this->permissionRepository->findByIdentifier($identifier);
            if (! $permission) {
                continue;
            }

            $currentIdentifiers = $permission->roles()->pluck('identifier')->toArray();
            $roleIdentifiers = is_array($roleIdentifiers) ? $roleIdentifiers : [];

            if (array_diff($roleIdentifiers, $currentIdentifiers) === [] && array_diff($currentIdentifiers, $roleIdentifiers) === []) {
                continue;
            }

            $this->assertRoleChangeWithinActorCeiling($permission);
        }
    }

    /**
     * 환경설정의 게시판 기본 권한 변경이 액터의 권한 부여 상한 안인지 확인합니다.
     *
     * 기본 권한은 앞으로 만들 게시판에 그대로 붙는 역할 목록이라, 역할을 넣고 빼는 것은 새 게시판의
     * 그 권한을 주고 빼는 것과 같다. 게시판을 만들 때는 기본 권한을 시스템 기준으로 보고 검사하지
     * 않으므로, 이 자리에서 막지 않으면 설정 수정 권한만 있는 계정이 자기 역할을 「게시판 관리」
     * 기본값에 넣고 게시판을 만들어 그 권한을 얻는다(KVE-2026-2367 의 잔여 경로). 역할이 바뀌는
     * 키마다, 액터가 **기존 모든 게시판에서** 그 권한을 전체 범위로 가져야 한다 — 어디서도 갖지
     * 않은 권한을 앞으로의 게시판에 나눠 줄 수 없다. 게시판이 하나도 없으면 비교할 권한이 없으므로
     * 최고관리자·내부 경로만 바꿀 수 있다. 바뀌지 않은 키는 검사하지 않는다(설정 화면은 저장할
     * 때마다 현재 값을 그대로 다시 보낸다).
     *
     * @param  array<string, array<int, string>>  $newDefaults  저장하려는 기본 권한 (권한 키 => 역할 식별자 목록)
     * @param  array<string, array<int, string>>  $currentDefaults  현재 저장된 기본 권한
     * @return void 반환값 없음
     *
     * @throws PermissionEscalationException 바뀌는 키를 액터가 모든 게시판에서 전체 범위로 갖지 않았을 때
     */
    public function assertDefaultBoardPermissionsChangeAllowed(array $newDefaults, array $currentDefaults): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || $actor->isSuperAdmin()) {
            return;
        }

        $changedKeys = [];
        foreach (array_unique(array_merge(array_keys($newDefaults), array_keys($currentDefaults))) as $key) {
            $next = is_array($newDefaults[$key] ?? null) ? $newDefaults[$key] : [];
            $prev = is_array($currentDefaults[$key] ?? null) ? $currentDefaults[$key] : [];
            if (array_diff($next, $prev) !== [] || array_diff($prev, $next) !== []) {
                $changedKeys[] = (string) $key;
            }
        }

        if ($changedKeys === []) {
            return;
        }

        $slugs = $this->boardRepository->all()->pluck('slug')->all();
        if ($slugs === []) {
            throw new PermissionEscalationException;
        }

        $identifiers = [];
        foreach ($slugs as $slug) {
            foreach ($changedKeys as $key) {
                $identifiers[] = self::MODULE_IDENTIFIER.".{$slug}.{$key}";
            }
        }

        $permissions = $this->permissionRepository
            ->getByExtension(ExtensionOwnerType::Module, self::MODULE_IDENTIFIER)
            ->whereIn('identifier', $identifiers)
            ->map(static fn (Permission $permission) => ['id' => $permission->id, 'scope_type' => null])
            ->values()
            ->all();

        $actor->flushPermissionCaches();
        $actor->unsetRelation('roles');

        app(PermissionEscalationGuard::class)->assertGrantWithinActorCeiling($permissions);
    }

    /**
     * 모듈 레벨 권한에 현재 할당된 역할 identifier 배열을 반환합니다.
     *
     * 'sirsoft-board.reports.view' → 'view_roles' 키로 변환합니다.
     *
     * @param  array  $identifiers  조회할 권한 identifier 목록
     * @return array { view_roles: [...], manage_roles: [...] } 형태
     */
    public function getModulePermissionRoles(array $identifiers): array
    {
        $result = [];
        foreach ($identifiers as $identifier) {
            $permission = $this->permissionRepository->findByIdentifier($identifier);
            // 'sirsoft-board.reports.view' → 'view_roles'
            $key = str_replace('sirsoft-board.reports.', '', $identifier).'_roles';
            $result[$key] = $permission
                ? $permission->roles()->pluck('identifier')->toArray()
                : [];
        }

        return $result;
    }

    /**
     * 사용자가 특정 게시판의 특정 권한을 가지고 있는지 확인합니다.
     *
     * @param  string  $slug  게시판 slug
     * @param  string  $action  권한 액션 (예: 'posts.create')
     * @return bool 권한 보유 여부
     */
    public function hasPermission(string $slug, string $action): bool
    {
        if (! Auth::check()) {
            return false;
        }

        $identifier = self::MODULE_IDENTIFIER.".{$slug}.{$action}";

        return $this->checkPermissionByIdentifier($identifier);
    }
}
