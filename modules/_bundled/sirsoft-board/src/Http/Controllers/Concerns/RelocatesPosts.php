<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Enums\RelocationAction;
use Modules\Sirsoft\Board\Http\Requests\RelocatePostsRequest;
use Modules\Sirsoft\Board\Http\Requests\RelocatePreflightRequest;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시글 이동·복사 엔드포인트 본문 — 관리자와 사용자 컨트롤러가 함께 쓴다 (권한 판정의 화면 구분만 다르다)
 *
 * 권한이 없는 게시판이 하나라도 섞였으면 전부 거절한다(403, 아무 글도 처리하지 않음). 본인인증이 필요하다는 예외(428)와
 * 검증 실패(422)는 코어가 응답을 만들도록 그대로 넘긴다.
 *
 * @since 1.3.3
 */
trait RelocatesPosts
{
    /**
     * 이동·복사 서비스를 반환합니다.
     *
     * @return PostRelocationService 서비스
     */
    abstract protected function relocationService(): PostRelocationService;

    /**
     * 권한 판정에 쓸 화면 구분을 반환합니다.
     *
     * @return string PostRelocationService::CONTEXT_ADMIN | CONTEXT_USER
     */
    abstract protected function relocationContext(): string;

    /**
     * 대상으로 고를 수 있는 게시판 목록을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 게시판 목록 (관리 권한이 있는 활성 게시판만, 이 게시판 제외)
     */
    public function targets(string $slug): JsonResponse
    {
        try {
            return $this->success('sirsoft-board::messages.posts_relocate.targets_success', [
                'boards' => $this->relocationService()->targetsFor($slug, $this->relocationContext()),
            ]);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        }
    }

    /**
     * 옮기거나 복사하면 어떻게 되는지 미리 점검합니다 (아무것도 바꾸지 않는다).
     *
     * @param  RelocatePreflightRequest  $request  검증된 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 대상 게시판별 처리 예정 수·건너뛸 글·알림·없는 분류
     */
    public function preflight(RelocatePreflightRequest $request, string $slug): JsonResponse
    {
        $data = $request->validated();

        try {
            return $this->success('sirsoft-board::messages.posts_relocate.preflight_success', [
                'targets' => $this->relocationService()->preflight(
                    $slug,
                    RelocationAction::from($data['action']),
                    array_map('intval', $data['ids']),
                    array_map('intval', array_values($data['target_board_ids'])),
                    $this->relocationContext(),
                ),
            ]);
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        }
    }

    /**
     * 고른 글을 옮기거나 복사합니다.
     *
     * @param  RelocatePostsRequest  $request  검증된 요청
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse 대상 게시판별 처리 결과
     */
    public function store(RelocatePostsRequest $request, string $slug): JsonResponse
    {
        $data = $request->validated();
        $ids = array_map('intval', $data['ids']);
        $targets = array_map(fn (array $target) => [
            'board_id' => (int) $target['board_id'],
            'missing_category' => $target['missing_category'] ?? null,
        ], array_values($data['targets']));

        try {
            $results = $data['action'] === RelocationAction::Move->value
                ? $this->relocationService()->move($slug, $ids, $targets[0], $this->relocationContext())
                : $this->relocationService()->copy($slug, $ids, $targets, $this->relocationContext());
        } catch (AccessDeniedHttpException $e) {
            return $this->error('auth.scope_denied', 403);
        }

        return $this->success("sirsoft-board::messages.posts_relocate.{$data['action']}_success", ['targets' => $results], 200, [
            'count' => array_sum(array_column($results, 'affected_count')),
            'skipped' => array_sum(array_map(fn (array $result) => count($result['skipped']), $results)),
        ]);
    }
}
