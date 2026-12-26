<?php

namespace Modules\Sirsoft\Board\Http\Controllers\User;

use App\Extension\HookManager;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Http\Requests\User\ShowBoardGroupRequest;
use Modules\Sirsoft\Board\Http\Resources\PublicBoardGroupResource;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;

/**
 * 게시판 그룹 메인 컨트롤러 (사용자, 계획 D-4·S12)
 *
 * `GET boards/groups/{slug}` — 그룹 이름·설명과 읽을 수 있는 소속 게시판 목록(표시 순서).
 * 없는 그룹·사용 안 함 그룹은 404, 접근 제한에 걸리면 게시판과 같게 비회원 401·회원 403 이다.
 */
class BoardGroupController extends PublicBaseController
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
     * 그룹 메인 정보를 돌려줍니다.
     *
     * @param  ShowBoardGroupRequest  $request  그룹 메인 조회 요청
     * @param  string  $slug  그룹 slug
     * @return JsonResponse 그룹 + 읽을 수 있는 게시판
     */
    public function show(ShowBoardGroupRequest $request, string $slug): JsonResponse
    {
        $resolved = $this->groupService->publicGroupWithReadableBoards($slug);

        if ($resolved === null) {
            return $this->notFound();
        }

        $user = $request->user();

        if (! BoardGroupAccess::allowsGroup($resolved['group'], $user)) {
            $params = ['required_permissions' => "sirsoft-board.groups.{$slug}"];

            return $user === null
                ? $this->unauthorized('auth.guest_permission_denied', $params)
                : $this->forbidden('auth.permission_denied', $params);
        }

        $data = [
            ...(new PublicBoardGroupResource($resolved['group']))->resolve($request),
            'boards' => $resolved['boards']->values()->map(fn (Board $board, int $index) => [
                'id' => $board->id,
                'slug' => $board->slug,
                'name' => $board->getLocalizedName(),
                'description' => $board->getLocalizedDescription(),
                // 최근 글 묶음에 드는 게시판인지 — 상한 밖 게시판을 화면이 「글 없음」으로 그리지 않게 한다
                'recent_included' => $index < $this->groupService->groupMainBoardsMax(),
            ])->all(),
        ];

        $data = HookManager::applyFilters('sirsoft-board.group.filter_public_result', $data, $resolved['group']);

        return $this->success('common.success', $data);
    }
}
