<?php

namespace Modules\Sirsoft\Board\Http\Controllers\User;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Http\Requests\User\DestroyBoardNewRequest;
use Modules\Sirsoft\Board\Http\Requests\User\IndexBoardNewRequest;
use Modules\Sirsoft\Board\Services\BoardNewService;

/**
 * 새글 모음 (사용자 화면)
 *
 * 전체 게시판의 새 글과 댓글을 한 목록으로 내주고, 권한자에게 골라 지우기를 제공한다.
 * 비회원도 열 수 있는 공개 목록이라 `optional.sanctum` 으로 들어온다 — 열람자에 따라 보이는
 * 게시판 집합이 달라지므로 응답을 캐시하지 않는다.
 */
class BoardNewController extends PublicBaseController
{
    /**
     * @param  BoardNewService  $boardNewService  새글 모음 서비스
     */
    public function __construct(
        private readonly BoardNewService $boardNewService
    ) {}

    /**
     * 새글 모음 목록을 조회합니다.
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
     * 고른 글·댓글을 지웁니다.
     *
     * 권한은 라우트의 `permission:admin,sirsoft-board.new.manage` 가 본다. 관리자 영역 진입 게이트
     * (`admin` 미들웨어)는 **걸지 않는다** — 이 호출은 사용자 화면에서 나가므로 그 게이트를 걸면
     * 관리자가 사용자 화면에서 누른 버튼이 막힌다. 권한 type 이 `admin` 인 것은 「관리 동작」이라는
     * 뜻이고 호출 위치와는 다른 축이다.
     *
     * @param  DestroyBoardNewRequest  $request  검증된 요청
     * @return JsonResponse 삭제 결과 (건너뜀 사유 포함)
     */
    public function destroy(DestroyBoardNewRequest $request): JsonResponse
    {
        try {
            return $this->success(
                'sirsoft-board::messages.board_new.delete_success',
                $this->boardNewService->deleteMany($request->validated()['items'], $request->user())
            );
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            // 게시판 단위 스코프 밖이 섞이면 아무것도 지우지 않고 전량 거부한다(일괄 처리 선례)
            return $this->error('sirsoft-board::messages.permission.denied', 403, $e->getMessage());
        } catch (\Exception $e) {
            return $this->error('sirsoft-board::messages.board_new.delete_failed', 500, $e->getMessage());
        }
    }
}
