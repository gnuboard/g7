<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\ActivityLog\ChangeDetector;
use App\ActivityLog\Traits\ResolvesActivityLogType;
use App\Contracts\Extension\HookListenerInterface;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupAccessRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;

/**
 * 게시판 그룹 수명 주기 리스너 (계획 D-5·D-6)
 *
 * - 활동 로그(S18): 그룹 생성·수정·삭제, 접근 명단 변경, 그룹 관리자 변경, 게시판 소속 그룹 변경.
 *   게시판 모듈의 다른 활동 로그(`BoardActivityLogListener`)와 같은 방식으로 `Log::channel('activity')` 에 남긴다.
 * - 회원·역할 삭제 정리: 접근 명단(`board_group_access`)은 다형 열이라 외래키를 걸 수 없다 — 코어 회원·역할 삭제
 *   훅(삭제 트랜잭션 안, 동기)을 받아 그 회원·역할의 명단 행을 지운다.
 */
class BoardGroupLifecycleListener implements HookListenerInterface
{
    use ResolvesActivityLogType;

    /**
     * @param  BoardGroupAccessRepositoryInterface  $accessRepository  접근 명단 저장소
     * @param  BoardGroupRepositoryInterface  $groupRepository  그룹 저장소
     */
    public function __construct(
        private BoardGroupAccessRepositoryInterface $accessRepository,
        private BoardGroupRepositoryInterface $groupRepository,
    ) {}

    /**
     * 구독할 훅 목록을 반환합니다.
     *
     * @return array<string, array<string, mixed>> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // ─── 활동 로그 ───
            'sirsoft-board.group.after_create' => ['method' => 'handleGroupAfterCreate', 'priority' => 20],
            'sirsoft-board.group.after_update' => ['method' => 'handleGroupAfterUpdate', 'priority' => 20],
            'sirsoft-board.group.after_delete' => ['method' => 'handleGroupAfterDelete', 'priority' => 20],
            'sirsoft-board.group.after_access_change' => ['method' => 'handleGroupAfterAccessChange', 'priority' => 20],
            'sirsoft-board.group.after_admins_change' => ['method' => 'handleGroupAfterAdminsChange', 'priority' => 20],
            'sirsoft-board.board.after_group_change' => ['method' => 'handleBoardAfterGroupChange', 'priority' => 20],

            // ─── 명단 정리 (삭제 트랜잭션 안에서 함께 지운다) ───
            'core.user.before_delete' => ['method' => 'handleUserBeforeDelete', 'priority' => 20, 'sync' => true],
            'core.role.before_delete' => ['method' => 'handleRoleBeforeDelete', 'priority' => 20, 'sync' => true],
        ];
    }

    /**
     * 기본 핸들러 (개별 메서드에서 처리).
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 그룹 생성 로그.
     *
     * @param  BoardGroup  $group  만든 그룹
     * @param  array<string, mixed>  $data  입력
     * @return void 반환값 없음
     */
    public function handleGroupAfterCreate(BoardGroup $group, array $data = []): void
    {
        $this->logActivity('board_group.create', [
            'loggable' => $group,
            'description_key' => 'sirsoft-board::activity_log.description.board_group_create',
            'description_params' => ['group_name' => $group->getLocalizedName()],
            'properties' => ['name' => $group->name, 'slug' => $group->slug],
        ]);
    }

    /**
     * 그룹 수정 로그.
     *
     * @param  BoardGroup  $group  고친 그룹
     * @param  array<string, mixed>  $data  입력
     * @param  array<string, mixed>|null  $snapshot  수정 전 값
     * @return void 반환값 없음
     */
    public function handleGroupAfterUpdate(BoardGroup $group, array $data = [], ?array $snapshot = null): void
    {
        $this->logActivity('board_group.update', [
            'loggable' => $group,
            'description_key' => 'sirsoft-board::activity_log.description.board_group_update',
            'description_params' => ['group_name' => $group->getLocalizedName()],
            'changes' => ChangeDetector::detect($group, $snapshot),
        ]);
    }

    /**
     * 그룹 삭제 로그.
     *
     * @param  BoardGroup  $group  지운 그룹 (스냅숏)
     * @param  string  $boardsAction  소속 게시판 처리 (release|move)
     * @param  array<int, int>  $boardIds  영향 받은 게시판 ID
     * @return void 반환값 없음
     */
    public function handleGroupAfterDelete(BoardGroup $group, string $boardsAction = 'release', array $boardIds = []): void
    {
        $this->logActivity('board_group.delete', [
            'loggable' => $group,
            'description_key' => 'sirsoft-board::activity_log.description.board_group_delete',
            'description_params' => ['group_name' => $group->getLocalizedName()],
            'properties' => [
                'name' => $group->name,
                'slug' => $group->slug,
                'boards_action' => $boardsAction,
                'board_ids' => $boardIds,
            ],
        ]);
    }

    /**
     * 접근 명단 변경 로그.
     *
     * @param  BoardGroup  $group  그룹
     * @param  array{user: array<int, int>, role: array<int, int>}  $before  이전 명단
     * @param  array{user: array<int, int>, role: array<int, int>}  $after  이후 명단
     * @return void 반환값 없음
     */
    public function handleGroupAfterAccessChange(BoardGroup $group, array $before = [], array $after = []): void
    {
        $this->logActivity('board_group.access_change', [
            'loggable' => $group,
            'description_key' => 'sirsoft-board::activity_log.description.board_group_access_change',
            'description_params' => ['group_name' => $group->getLocalizedName()],
            'properties' => ['before' => $before, 'after' => $after],
        ]);
    }

    /**
     * 그룹 관리자 변경 로그.
     *
     * @param  BoardGroup  $group  그룹
     * @param  array<int, int>  $before  이전 관리자 ID
     * @param  array<int, int>  $after  이후 관리자 ID
     * @return void 반환값 없음
     */
    public function handleGroupAfterAdminsChange(BoardGroup $group, array $before = [], array $after = []): void
    {
        $this->logActivity('board_group.admins_change', [
            'loggable' => $group,
            'description_key' => 'sirsoft-board::activity_log.description.board_group_admins_change',
            'description_params' => ['group_name' => $group->getLocalizedName()],
            'properties' => ['before' => $before, 'after' => $after],
        ]);
    }

    /**
     * 게시판 소속 그룹 변경 로그.
     *
     * @param  Board  $board  게시판
     * @param  int|null  $fromGroupId  옛 그룹 ID
     * @param  int|null  $toGroupId  새 그룹 ID
     * @return void 반환값 없음
     */
    public function handleBoardAfterGroupChange(Board $board, ?int $fromGroupId = null, ?int $toGroupId = null): void
    {
        $names = $this->groupRepository->findByIds(array_values(array_filter([$fromGroupId, $toGroupId])));

        $this->logActivity('board.group_change', [
            'loggable' => $board,
            'description_key' => 'sirsoft-board::activity_log.description.board_group_change',
            'description_params' => [
                'board_name' => $board->name ?? '',
                'from' => $fromGroupId !== null ? ($names->get($fromGroupId)?->getLocalizedName() ?? (string) $fromGroupId) : '-',
                'to' => $toGroupId !== null ? ($names->get($toGroupId)?->getLocalizedName() ?? (string) $toGroupId) : '-',
            ],
            'properties' => ['from_group_id' => $fromGroupId, 'to_group_id' => $toGroupId],
        ]);
    }

    /**
     * 회원 삭제 직전 그 회원의 접근 명단 행을 지웁니다.
     *
     * @param  User  $user  지울 회원
     * @return void 반환값 없음
     */
    public function handleUserBeforeDelete(User $user): void
    {
        $this->accessRepository->deleteBySubject('user', (int) $user->getKey());
        BoardGroupAccess::flush();
    }

    /**
     * 역할 삭제 직전 그 역할의 접근 명단 행을 지웁니다.
     *
     * @param  Role  $role  지울 역할
     * @return void 반환값 없음
     */
    public function handleRoleBeforeDelete(Role $role): void
    {
        $this->accessRepository->deleteBySubject('role', (int) $role->getKey());
        BoardGroupAccess::flush();
    }
}
