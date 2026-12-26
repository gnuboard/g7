<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Admin;

use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Http\Resources\BoardCopyJobResource;
use Modules\Sirsoft\Board\Services\BoardCopyService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시판 글 포함 복사 컨트롤러 (1.3.3, 계획 C-2)
 *
 * 복사 확인 창의 규모 조회, 관리자 게시판 목록의 진행·실패 작업 조회, 실패 띠 닫기를 맡는다. 복사 시작은 게시판 만들기
 * 요청(`copy_mode=with_posts`)이 한다.
 */
class BoardCopyController extends AdminBaseController
{
    /**
     * @param  BoardCopyService  $copyService  복사 서비스
     */
    public function __construct(private readonly BoardCopyService $copyService)
    {
        parent::__construct();
    }

    /**
     * 복사할 원본 게시판의 규모(글·댓글·첨부 수와 용량)와 sync 큐 여부, 글 포함 복사 가능 여부를 반환합니다.
     *
     * @param  int  $board  원본 게시판 ID
     * @return JsonResponse 규모 응답
     */
    public function summary(int $board): JsonResponse
    {
        try {
            return $this->success('sirsoft-board::messages.boards.copy_summary_retrieved', $this->copyService->summaryFor($board));
        } catch (ModelNotFoundException) {
            return $this->notFound('sirsoft-board::messages.boards.error_404');
        } catch (AccessDeniedHttpException) {
            return $this->error('auth.scope_denied', 403);
        }
    }

    /**
     * 진행 중 복사 작업과 닫지 않은 최근 실패 작업을 반환합니다 (30분 넘게 멈춘 작업은 실패로 정리한 뒤).
     *
     * @return JsonResponse 작업 목록 응답
     */
    public function index(): JsonResponse
    {
        $jobs = $this->copyService->activeJobs();

        return $this->success('sirsoft-board::messages.boards.copy_jobs_retrieved', [
            'jobs' => BoardCopyJobResource::collection($jobs)->resolve(),
            // 대기·진행 중 작업이 있으면 화면이 5초마다 다시 받는다(끝나면 멈춘다) — 판정을 서버 값 하나로 둔다(이커머스 내보내기 목록과 같다)
            'has_active' => $jobs->contains(fn ($job) => $job->isActive()),
        ]);
    }

    /**
     * 실패 띠를 닫습니다.
     *
     * @param  int  $copyJob  작업 ID
     * @return JsonResponse 결과 응답
     */
    public function dismiss(int $copyJob): JsonResponse
    {
        if (! $this->copyService->dismiss($copyJob)) {
            return $this->notFound('sirsoft-board::messages.boards.copy_job_not_found');
        }

        return $this->success('sirsoft-board::messages.boards.copy_job_dismissed');
    }
}
