<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Http\Requests\User\DestroyBoardNewRequest;
use Modules\Sirsoft\Board\Http\Requests\User\IndexBoardNewRequest;
use Modules\Sirsoft\Board\Services\BoardNewService;

/**
 * 새글 모음 (관리자 화면)
 *
 * 사용자 화면과 **같은 서비스**를 쓴다 — 목록 모양과 삭제 동작이 갈리면 같은 권한자가 화면에 따라
 * 다른 결과를 본다. 다른 것은 권한 키(`new.view`·`new.manage`)와 관리자 영역 진입 게이트,
 * 그리고 작성자 입력칸을 두는 필터 구성(사용자 화면은 작성자 이름 클릭만 허용)이다.
 *
 * 교차 게시판 자원이라 게시판별 권한이 아니라 모듈 레벨 권한을 쓴다(스크랩 관리 선례와 같다).
 */
class BoardNewController extends AdminBaseController
{
    /**
     * @param  BoardNewService  $boardNewService  새글 모음 서비스
     */
    public function __construct(
        private readonly BoardNewService $boardNewService
    ) {}

    /**
     * 새글 모음 목록을 조회합니다 (관리자).
     *
     * @param  IndexBoardNewRequest  $request  검증된 질의
     * @return JsonResponse 목록 응답
     */
    public function index(IndexBoardNewRequest $request): JsonResponse
    {
        try {
            return $this->success(
                'sirsoft-board::messages.board_new.fetch_success',
                $this->boardNewService->list($request->validated(), $request->user())
            );
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.board_new.fetch_failed', 500, $e->getMessage());
        }
    }

    /**
     * 고른 글·댓글을 일괄 삭제합니다 (관리자).
     *
     * @param  DestroyBoardNewRequest  $request  검증된 요청
     * @return JsonResponse 삭제 결과 (건너뜀 사유 포함)
     */
    public function bulkDestroy(DestroyBoardNewRequest $request): JsonResponse
    {
        try {
            return $this->success(
                'sirsoft-board::messages.board_new.delete_success',
                $this->boardNewService->deleteMany($request->validated()['items'], $request->user())
            );
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            return $this->error('sirsoft-board::messages.permission.denied', 403, $e->getMessage());
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.board_new.delete_failed', 500, $e->getMessage());
        }
    }
}
