<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Admin;

use App\Exceptions\PermissionEscalationException;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Exceptions\BoardCopyInProgressException;
use Modules\Sirsoft\Board\Exceptions\BoardGroupAttachDeniedException;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\BoardGroupFormDataRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\DestroyBoardGroupRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\IndexBoardGroupRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\ReorderBoardGroupsRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\StoreBoardGroupRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\UpdateBoardGroupAccessRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\UpdateBoardGroupAdminsRequest;
use Modules\Sirsoft\Board\Http\Requests\Admin\BoardGroup\UpdateBoardGroupRequest;
use Modules\Sirsoft\Board\Http\Resources\BoardGroupResource;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시판 그룹 관리 컨트롤러 (관리자, 계획 D-2)
 *
 * 권한: 라우트 미들웨어(`board_groups.*` + `{board_group}` 범위). 접근 명단은 그룹 관리자도(D3), 그룹 관리자 명단·
 * 순서는 board_groups.update 전체 범위만 — 요청 클래스·서비스가 본다.
 */
class BoardGroupController extends AdminBaseController
{
    /**
     * @param  BoardGroupService  $groupService  그룹 서비스
     */
    public function __construct(
        private BoardGroupService $groupService,
    ) {
        parent::__construct();
    }

    /**
     * 그룹 목록.
     *
     * @param  IndexBoardGroupRequest  $request  검증된 요청
     * @return JsonResponse 목록 + 쪽나눔 + 화면 abilities
     */
    public function index(IndexBoardGroupRequest $request): JsonResponse
    {
        $page = $this->groupService->paginateForAdmin($request->validated());

        return $this->success('sirsoft-board::messages.board_group.fetch_success', [
            'data' => BoardGroupResource::collection($page->getCollection())->resolve($request),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'has_more_pages' => $page->hasMorePages(),
            ],
            'abilities' => [
                'can_create' => $request->user()?->hasPermission('sirsoft-board.board_groups.create') ?? false,
                'can_reorder' => $this->groupService->hasFullScope('sirsoft-board.board_groups.update'),
                'can_manage_admins' => $this->groupService->canManageAdmins(),
            ],
        ]);
    }

    /**
     * 새 그룹·수정 폼 초기값 (역할 선택지는 사용 중 역할만, 비회원 제외 — S2).
     *
     * 「소속 게시판」 카드의 선택지(모든 게시판과 지금 소속 그룹)는 게시판의 소속 그룹을 바꿀 수 있는 액터(D3: board_groups.update
     * 전체 범위)에게만 싣는다 — 그 밖의 액터는 카드가 읽기 전용이라 선택지가 필요 없고, 다른 그룹 구성을 보일 이유도 없다.
     *
     * @param  BoardGroupFormDataRequest  $request  검증된 요청 (`mode=edit` 이면 새 그룹 기본값을 싣지 않는다)
     * @return JsonResponse 폼 데이터
     */
    public function formData(BoardGroupFormDataRequest $request): JsonResponse
    {
        $roles = $this->groupService->accessRoleOptions();
        $canChangeBoards = $this->groupService->canChangeBoardGroup();

        return $this->success('sirsoft-board::messages.board_group.fetch_success', [
            // 수정 화면(mode=edit)에는 새 그룹 기본값을 싣지 않는다 — 다시 받아도 수정 폼을 덮지 않게(부채 D23)
            'defaults' => $request->isEdit() ? null : [
                'slug' => '',
                'name' => [],
                'description' => [],
                'is_active' => true,
                'use_access_restriction' => false,
                'access_user_uuids' => [],
                'access_role_ids' => [],
                'admin_uuids' => [],
                'board_ids' => [],
            ],
            'roles' => $roles,
            'board_options' => $canChangeBoards ? $this->groupService->boardOptions() : [],
            'abilities' => [
                'can_manage_admins' => $this->groupService->canManageAdmins(),
                'can_change_boards' => $canChangeBoards,
                // 명단·관리자 칸의 회원 찾기는 회원 목록 API 를 쓴다 — 권한이 없으면 화면이 까닭을 보인다
                'can_search_users' => $request->user()?->hasPermission('core.users.read') ?? false,
            ],
        ]);
    }

    /**
     * 그룹 생성.
     *
     * @param  StoreBoardGroupRequest  $request  검증된 요청
     * @return JsonResponse 만든 그룹
     */
    public function store(StoreBoardGroupRequest $request): JsonResponse
    {
        try {
            $group = $this->groupService->create($request->validated());
        } catch (BoardCopyInProgressException $e) {
            // 소속이 바뀔 게시판이 글 포함 복사로 채워지는 중이다(S17) — 끝난 뒤 다시 시도하도록 충돌로 돌려준다
            return $this->error($e->getMessageKey(), 409, null, $e->getMessageParams());
        } catch (BoardGroupAttachDeniedException $e) {
            return $this->forbidden('sirsoft-board::messages.board_group.boards_escalation_denied', ['board' => $e->boardName]);
        } catch (PermissionEscalationException) {
            return $this->forbidden('sirsoft-board::messages.board_group.escalation_denied');
        }

        return $this->successWithResource('sirsoft-board::messages.board_group.created', new BoardGroupResource($this->groupService->withAdminCounts($group)), 201);
    }

    /**
     * 그룹 상세 (명단·관리자·소속 게시판 포함).
     *
     * @param  BoardGroup  $boardGroup  라우트 바인딩 그룹 (`{board_group}`)
     * @return JsonResponse 상세
     */
    public function show(BoardGroup $boardGroup): JsonResponse
    {
        $detail = $this->groupService->detail($boardGroup);

        return $this->success('sirsoft-board::messages.board_group.fetch_success', [
            ...(new BoardGroupResource($this->groupService->withAdminCounts($boardGroup)))->resolve(request()),
            'access_users' => $detail['access_users']->map(fn ($u) => ['uuid' => $u->uuid, 'name' => $u->name, 'email' => $u->email])->values(),
            'access_user_uuids' => $detail['access_users']->pluck('uuid')->values(),
            'access_role_ids' => array_values($detail['access_role_ids']),
            'admins' => $detail['admins']->map(fn ($u) => ['uuid' => $u->uuid, 'name' => $u->name, 'email' => $u->email])->values(),
            'admin_uuids' => $detail['admins']->pluck('uuid')->values(),
            'board_ids' => $detail['boards']->pluck('id')->map(fn ($id) => (int) $id)->values(),
            'boards' => $detail['boards']->map(fn (Board $b) => [
                'id' => $b->id,
                'slug' => $b->slug,
                'name' => $b->getLocalizedName(),
                'is_active' => (bool) $b->is_active,
            ])->values(),
        ]);
    }

    /**
     * 그룹 정보 수정.
     *
     * @param  UpdateBoardGroupRequest  $request  검증된 요청
     * @param  BoardGroup  $boardGroup  라우트 바인딩 그룹
     * @return JsonResponse 고친 그룹
     */
    public function update(UpdateBoardGroupRequest $request, BoardGroup $boardGroup): JsonResponse
    {
        try {
            $group = $this->groupService->updateWithMembers($boardGroup, $request->validated());
        } catch (BoardCopyInProgressException $e) {
            // 소속이 바뀔 게시판이 글 포함 복사로 채워지는 중이다(S17) — 끝난 뒤 다시 시도하도록 충돌로 돌려준다
            return $this->error($e->getMessageKey(), 409, null, $e->getMessageParams());
        } catch (BoardGroupAttachDeniedException $e) {
            return $this->forbidden('sirsoft-board::messages.board_group.boards_escalation_denied', ['board' => $e->boardName]);
        } catch (PermissionEscalationException) {
            return $this->forbidden('sirsoft-board::messages.board_group.escalation_denied');
        }

        return $this->successWithResource('sirsoft-board::messages.board_group.updated', new BoardGroupResource($this->groupService->withAdminCounts($group)));
    }

    /**
     * 접근 명단 저장.
     *
     * @param  UpdateBoardGroupAccessRequest  $request  검증된 요청
     * @param  BoardGroup  $boardGroup  라우트 바인딩 그룹
     * @return JsonResponse 저장 결과
     */
    public function updateAccess(UpdateBoardGroupAccessRequest $request, BoardGroup $boardGroup): JsonResponse
    {
        $data = $request->validated();
        $result = $this->groupService->saveAccess(
            $boardGroup,
            (array) ($data['access_user_uuids'] ?? []),
            (array) ($data['access_role_ids'] ?? []),
            array_key_exists('use_access_restriction', $data) ? (bool) $data['use_access_restriction'] : null,
        );

        return $this->success('sirsoft-board::messages.board_group.access_saved', [
            'use_access_restriction' => $result['use_access_restriction'],
            'access_user_count' => count($result['after']['user']),
            'access_role_count' => count($result['after']['role']),
        ]);
    }

    /**
     * 그룹 관리자 명단 저장.
     *
     * @param  UpdateBoardGroupAdminsRequest  $request  검증된 요청
     * @param  BoardGroup  $boardGroup  라우트 바인딩 그룹
     * @return JsonResponse 저장 결과
     */
    public function updateAdmins(UpdateBoardGroupAdminsRequest $request, BoardGroup $boardGroup): JsonResponse
    {
        try {
            $result = $this->groupService->saveAdmins($boardGroup, (array) ($request->validated()['admin_uuids'] ?? []));
        } catch (PermissionEscalationException) {
            return $this->forbidden('sirsoft-board::messages.board_group.escalation_denied');
        }

        return $this->success('sirsoft-board::messages.board_group.admins_saved', [
            'admins_count' => count($result['after']),
            'changed' => $result['changed'],
        ]);
    }

    /**
     * 그룹 순서 저장.
     *
     * @param  ReorderBoardGroupsRequest  $request  검증된 요청
     * @return JsonResponse 결과
     */
    public function reorder(ReorderBoardGroupsRequest $request): JsonResponse
    {
        try {
            $this->groupService->reorder((array) $request->validated()['group_ids']);
        } catch (AccessDeniedHttpException) {
            return $this->forbidden('sirsoft-board::messages.board_group.reorder_forbidden');
        }

        return $this->success('sirsoft-board::messages.board_group.reordered');
    }

    /**
     * 삭제 미리보기 — 소속 게시판과 옮길 수 있는 다른 그룹.
     *
     * @param  BoardGroup  $boardGroup  라우트 바인딩 그룹
     * @return JsonResponse 미리보기
     */
    public function deletePreview(BoardGroup $boardGroup): JsonResponse
    {
        $preview = $this->groupService->deletePreview($boardGroup);

        return $this->success('sirsoft-board::messages.board_group.fetch_success', [
            'group' => [
                'id' => $boardGroup->id,
                'slug' => $boardGroup->slug,
                'name' => $boardGroup->getLocalizedName(),
                'use_access_restriction' => (bool) $boardGroup->use_access_restriction,
            ],
            'boards' => $preview['boards']->map(fn (Board $b) => ['id' => $b->id, 'slug' => $b->slug, 'name' => $b->getLocalizedName()])->values(),
            'targets' => $preview['targets']->map(fn (BoardGroup $g) => [
                'id' => $g->id,
                'name' => $g->getLocalizedName(),
                'use_access_restriction' => (bool) $g->use_access_restriction,
            ])->values(),
        ]);
    }

    /**
     * 그룹 삭제 (D4: release|move).
     *
     * @param  DestroyBoardGroupRequest  $request  검증된 요청
     * @param  BoardGroup  $boardGroup  라우트 바인딩 그룹
     * @return JsonResponse 결과
     */
    public function destroy(DestroyBoardGroupRequest $request, BoardGroup $boardGroup): JsonResponse
    {
        $data = $request->validated();

        try {
            $boardIds = $this->groupService->delete($boardGroup, (string) $data['boards_action'], isset($data['target_group_id']) ? (int) $data['target_group_id'] : null);
        } catch (BoardCopyInProgressException $e) {
            // 소속이 바뀔 게시판이 글 포함 복사로 채워지는 중이다(S17) — 끝난 뒤 다시 시도하도록 충돌로 돌려준다
            return $this->error($e->getMessageKey(), 409, null, $e->getMessageParams());
        } catch (PermissionEscalationException) {
            return $this->forbidden('sirsoft-board::messages.board_group.escalation_denied');
        }

        return $this->success('sirsoft-board::messages.board_group.deleted', ['board_ids' => $boardIds]);
    }
}
