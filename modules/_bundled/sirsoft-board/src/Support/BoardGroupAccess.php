<?php

namespace Modules\Sirsoft\Board\Support;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupAccessRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupRepositoryInterface;

/**
 * 게시판 그룹 접근 판정 — 한 곳
 *
 * 그룹의 접근 제한(`use_access_restriction`)이 켜진 그룹의 게시판은 접근 명단의 회원·역할만 본다.
 * 판정 순서(계획 D1·S2·S3):
 * 1. 게시판에 그룹이 없거나 그 그룹의 접근 제한이 꺼져 있으면 통과.
 * 2. 비회원은 통과하지 못한다(제한 그룹은 비회원에게 절대 열리지 않는다 — RSS·사이트맵·SEO 에서 저절로 빠진다).
 * 3. 최고 관리자는 통과.
 * 4. 그 그룹의 그룹 관리자 역할, 또는 그 게시판의 관리자(`manager`)·스텝(`step`) 역할을 가졌으면 통과(명단과 무관).
 * 5. 접근 명단에 그 회원, 또는 그 회원이 가진 **사용 중인** 역할이 있으면 통과. 아니면 거부.
 *
 * 그룹의 사용 여부(`is_active`)는 이 판정에 쓰지 않는다 — 표시 토글로 보안 설정이 풀리지 않게 한다(S3).
 *
 * 이 판정은 게시판 권한(`posts.read` 등)과 **AND** 로 합쳐진다. 합치는 곳은 `BoardReadGate`·`ChecksBoardPermission`·
 * 라우트 미들웨어 `EnsureBoardGroupAccess` 다. 코어 `User::hasPermission()` 에는 결과를 바꾸는 훅이 없고 역할 권한은
 * 「여러 역할 중 하나면 통과」라서, 「명단 그리고 게시판 권한」을 역할 데이터만으로는 나타낼 수 없기 때문이다.
 *
 * 요청 단위 메모(`BoardPermissionCacheKeys::GROUP_ACCESS`)에 제한 그룹·소속 게시판·명단·회원별 역할을 담는다.
 * 제한 그룹이 하나도 없는 사이트(그룹을 쓰지 않는 사이트 포함)는 그룹 표 한 번 조회로 끝난다.
 */
final class BoardGroupAccess
{
    /** @var bool|null 그룹 테이블 존재 여부 (프로세스 단위 — 업데이트 도중 마이그레이션 전 요청 보호) */
    private static ?bool $ready = null;

    /**
     * 게시판의 그룹 접근을 판정합니다.
     *
     * @param  Board  $board  대상 게시판
     * @param  User|null  $user  판정 대상 (null 이면 비회원)
     * @return bool 통과하면 true
     */
    public static function allows(Board $board, ?User $user): bool
    {
        return self::allowsBoard((int) $board->getKey(), (string) $board->slug, $user);
    }

    /**
     * 게시판 slug 로 그룹 접근을 판정합니다 (모델을 들지 않은 경로 — 캐시 항목·라우트 미들웨어).
     *
     * @param  string  $slug  게시판 slug
     * @param  User|null  $user  판정 대상 (null 이면 비회원)
     * @return bool 통과하면 true
     */
    public static function allowsSlug(string $slug, ?User $user): bool
    {
        $state = self::state();

        if ($state['restricted'] === []) {
            return true;
        }

        $boardId = $state['boardIdBySlug'][$slug] ?? null;

        return $boardId === null || self::allowsBoard($boardId, $slug, $user);
    }

    /**
     * 여러 게시판 중 그룹 접근이 막힌 게시판 ID 를 돌려줍니다.
     *
     * @param  iterable<Board>  $boards  대상 게시판
     * @param  User|null  $user  판정 대상 (null 이면 비회원)
     * @return array<int, int> 막힌 게시판 ID
     */
    public static function deniedBoardIds(iterable $boards, ?User $user): array
    {
        if (self::state()['restricted'] === []) {
            return [];
        }

        $denied = [];
        foreach ($boards as $board) {
            if (! self::allows($board, $user)) {
                $denied[] = (int) $board->getKey();
            }
        }

        return $denied;
    }

    /**
     * 접근 제한 그룹에 든 게시판 ID 전부를 돌려줍니다 (비회원 관점 — 비회원은 제한 그룹을 절대 통과하지 못한다).
     *
     * @return array<int, int> 게시판 ID
     */
    public static function restrictedBoardIds(): array
    {
        return array_values(array_map('intval', array_keys(self::state()['groupByBoardId'])));
    }

    /**
     * 그룹 단위 접근(그룹 메인)을 판정합니다.
     *
     * 제한 그룹이면 비회원은 거부하고, 최고 관리자·그 그룹의 그룹 관리자·명단 회원(역할)·그 그룹 게시판의 관리자·스텝은 통과한다.
     * 게시판 단위의 예외(게시판 관리자·스텝)는 그 게시판만 보이므로, 응답의 게시판 목록은 다시 게시판마다 거른다.
     *
     * @param  BoardGroup  $group  대상 그룹
     * @param  User|null  $user  판정 대상
     * @return bool 통과하면 true
     */
    public static function allowsGroup(BoardGroup $group, ?User $user): bool
    {
        if (! $group->use_access_restriction) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $state = self::state();
        $roles = self::rolesOf($user);
        $groupId = (int) $group->getKey();

        if (in_array(BoardGroup::roleIdentifierFor($group->slug), $roles['identifiers'], true)) {
            return true;
        }

        if (self::inAccessList($groupId, $user, $roles)) {
            return true;
        }

        foreach ($state['groupByBoardId'] as $boardId => $gid) {
            if ($gid === $groupId) {
                $slug = $state['slugByBoardId'][$boardId] ?? '';
                if (self::isBoardStaff($slug, $roles)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 회원이 그룹 관리자 역할을 가진 그룹 ID 를 돌려줍니다 (제한 여부·사용 여부와 무관).
     *
     * 역할 식별자 `sirsoft-board.groups.{slug}.admin` 에서 slug 를 풀어 그룹 ID 로 바꾼다. 요청 단위로 메모한다.
     *
     * @param  User|null  $user  회원
     * @return array<int, int> 그룹 ID
     */
    public static function managedGroupIds(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $request = request();
        $state = self::state();
        $key = (int) $user->getKey();

        if (isset($state['managed'][$key])) {
            return $state['managed'][$key];
        }

        $slugs = [];
        foreach (self::rolesOf($user)['identifiers'] as $identifier) {
            $slug = BoardGroup::slugFromRoleIdentifier($identifier);
            if ($slug !== null) {
                $slugs[] = $slug;
            }
        }

        $ids = ($slugs === [] || ! self::$ready) ? [] : app(BoardGroupRepositoryInterface::class)->idsBySlugs($slugs);

        $state = $request->attributes->get(BoardPermissionCacheKeys::GROUP_ACCESS);
        $state['managed'][$key] = $ids;
        $request->attributes->set(BoardPermissionCacheKeys::GROUP_ACCESS, $state);

        return $ids;
    }

    /**
     * 게시판이 접근 제한 그룹에 들어 있는지 돌려줍니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return bool 제한 그룹 소속이면 true
     */
    public static function isRestrictedBoard(int $boardId): bool
    {
        return isset(self::state()['groupByBoardId'][$boardId]);
    }

    /**
     * 요청 단위 메모를 비웁니다 — 그룹·명단·소속·역할을 바꾼 뒤 같은 요청 안의 판정이 옛 값을 쓰지 않게.
     *
     * @return void 반환값 없음
     */
    public static function flush(): void
    {
        request()->attributes->remove(BoardPermissionCacheKeys::GROUP_ACCESS);
    }

    /**
     * 게시판 하나를 판정합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $slug  게시판 slug
     * @param  User|null  $user  판정 대상
     * @return bool 통과하면 true
     */
    private static function allowsBoard(int $boardId, string $slug, ?User $user): bool
    {
        $state = self::state();
        $groupId = $state['groupByBoardId'][$boardId] ?? null;

        // 그룹이 없거나 접근 제한이 꺼진 그룹
        if ($groupId === null) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $roles = self::rolesOf($user);
        $groupSlug = $state['restricted'][$groupId] ?? null;

        if ($groupSlug !== null && in_array(BoardGroup::roleIdentifierFor($groupSlug), $roles['identifiers'], true)) {
            return true;
        }

        if (self::isBoardStaff($slug, $roles)) {
            return true;
        }

        return self::inAccessList($groupId, $user, $roles);
    }

    /**
     * 게시판 관리자·스텝 역할 보유 여부.
     *
     * @param  string  $slug  게시판 slug
     * @param  array{identifiers: array<int, string>, active_ids: array<int, int>}  $roles  회원 역할
     * @return bool 보유하면 true
     */
    private static function isBoardStaff(string $slug, array $roles): bool
    {
        return $slug !== '' && (
            in_array("sirsoft-board.{$slug}.manager", $roles['identifiers'], true)
            || in_array("sirsoft-board.{$slug}.step", $roles['identifiers'], true)
        );
    }

    /**
     * 접근 명단에 회원 또는 회원의 사용 중인 역할이 있는지.
     *
     * @param  int  $groupId  그룹 ID
     * @param  User  $user  회원
     * @param  array{identifiers: array<int, string>, active_ids: array<int, int>}  $roles  회원 역할
     * @return bool 있으면 true
     */
    private static function inAccessList(int $groupId, User $user, array $roles): bool
    {
        $subjects = self::state()['subjects'][$groupId] ?? ['user' => [], 'role' => []];

        if (in_array((int) $user->getKey(), $subjects['user'], true)) {
            return true;
        }

        return array_intersect($roles['active_ids'], $subjects['role']) !== [];
    }

    /**
     * 회원의 역할(식별자 전부·사용 중인 역할 ID)을 요청 단위로 읽습니다.
     *
     * @param  User  $user  회원
     * @return array{identifiers: array<int, string>, active_ids: array<int, int>} 역할 요약
     */
    private static function rolesOf(User $user): array
    {
        $request = request();
        $state = $request->attributes->get(BoardPermissionCacheKeys::GROUP_ACCESS);
        $key = (int) $user->getKey();

        if (isset($state['users'][$key])) {
            return $state['users'][$key];
        }

        // 회원의 적재된 역할을 쓴다(계획 B-1) — 권한 판정이 이미 같은 관계를 읽어 대개 추가 조회가 없다
        $rows = $user->roles;

        $summary = [
            'identifiers' => $rows->pluck('identifier')->map(fn ($v) => (string) $v)->values()->all(),
            'active_ids' => $rows->filter(fn ($r) => (bool) $r->is_active)->pluck('id')->map(fn ($v) => (int) $v)->values()->all(),
        ];

        $state['users'][$key] = $summary;
        $request->attributes->set(BoardPermissionCacheKeys::GROUP_ACCESS, $state);

        return $summary;
    }

    /**
     * 요청 단위 판정 상태를 읽습니다.
     *
     * @return array{restricted: array<int, string>, groupByBoardId: array<int, int>, slugByBoardId: array<int, string>, boardIdBySlug: array<string, int>, subjects: array<int, array{user: array<int, int>, role: array<int, int>}>, users: array<int, array>} 상태
     */
    private static function state(): array
    {
        $request = request();
        $state = $request->attributes->get(BoardPermissionCacheKeys::GROUP_ACCESS);

        // 큐 작업자처럼 한 요청 객체를 오래 쓰는 프로세스는 메모가 낡는다 — 콘솔(테스트 제외)에서는 몇 초만 쓴다
        $stale = is_array($state) && isset($state['at']) && app()->runningInConsole() && ! app()->runningUnitTests()
            && (microtime(true) - $state['at']) > 5;

        if (is_array($state) && array_key_exists('restricted', $state) && ! $stale) {
            return $state;
        }

        $state = ['restricted' => [], 'groupByBoardId' => [], 'slugByBoardId' => [], 'boardIdBySlug' => [], 'subjects' => [], 'users' => $stale ? [] : ($state['users'] ?? []), 'managed' => [], 'at' => microtime(true)];

        if (self::$ready === null) {
            self::$ready = Schema::hasTable('board_groups') && Schema::hasColumn('boards', 'board_group_id');
        }

        if (self::$ready) {
            $groups = app(BoardGroupRepositoryInterface::class);
            $restricted = $groups->restrictedSlugsById();

            if ($restricted !== []) {
                $state['restricted'] = $restricted;

                foreach ($groups->boardRowsInGroups(array_keys($restricted)) as $row) {
                    $id = (int) $row->id;
                    $state['groupByBoardId'][$id] = (int) $row->board_group_id;
                    $state['slugByBoardId'][$id] = (string) $row->slug;
                    $state['boardIdBySlug'][(string) $row->slug] = $id;
                }

                $state['subjects'] = app(BoardGroupAccessRepositoryInterface::class)->subjectsForGroups(array_keys($restricted));
            }
        }

        $request->attributes->set(BoardPermissionCacheKeys::GROUP_ACCESS, $state);

        return $state;
    }

    /**
     * 테이블 존재 판정 메모를 비웁니다 (테스트에서 마이그레이션을 다시 돌린 뒤).
     *
     * @return void 반환값 없음
     */
    public static function resetReadiness(): void
    {
        self::$ready = null;
    }
}
