<?php

namespace Modules\Sirsoft\Board\Services;

use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Repositories\Contracts\PostLinkRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardCounterDedupe;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 글 링크 클릭 집계 서비스
 *
 * 판정 순서: 게시판 활성·링크 사용 켜짐(아니면 404) → 글 조회 + 읽기 범위(아니면 403) → 본문 게이트(삭제·블라인드·
 * 잠긴 비밀글이면 403) → 링크가 그 글 소속(아니면 404) → 집계 제외(봇·SEO 렌더러·검수 런타임이면 세지 않고 200) →
 * 중복 판정(같은 사람·같은 링크는 창 안에 한 번) → 원자적 증가(updated_at 불변).
 */
class PostLinkService
{
    /**
     * @param  BoardService  $boardService  게시판 서비스
     * @param  PostService  $postService  게시글 서비스 (읽기 범위 검사 포함 조회)
     * @param  PostLinkRepositoryInterface  $postLinkRepository  글 링크 저장소
     * @param  BoardCounterDedupe  $dedupe  집계 제외·중복 판정
     * @param  PostContentGate  $contentGate  본문 게이트
     */
    public function __construct(
        private BoardService $boardService,
        private PostService $postService,
        private PostLinkRepositoryInterface $postLinkRepository,
        private BoardCounterDedupe $dedupe,
        private PostContentGate $contentGate,
    ) {}

    /**
     * 링크 클릭 한 번을 기록합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  int  $linkId  링크 ID
     * @param  Request  $request  HTTP 요청
     * @return array{counted: bool, click_count: int} 이번 요청이 셌는지와 지금 클릭 수
     *
     * @throws NotFoundHttpException 게시판이 없거나 링크를 쓰지 않거나, 링크가 그 글 소속이 아닌 경우
     * @throws AccessDeniedHttpException 읽기 범위 밖이거나 본문을 볼 수 없는 경우
     */
    public function recordClick(string $slug, int $postId, int $linkId, Request $request): array
    {
        $board = $this->boardService->getBoardBySlug($slug, checkScope: false);
        if (! $board || ! $board->is_active || ! $board->use_link) {
            throw new NotFoundHttpException;
        }

        // 읽기 범위(BoardReadScope)는 상세 조회와 같은 서비스 관문이 판정한다 — 범위 밖이면 AccessDeniedHttpException
        $post = $this->postService->getPost($slug, $postId, context: 'user');
        $post->setRelation('board', $board);

        if (! $this->contentGate->canReadBody($post, $request, $slug)) {
            throw new AccessDeniedHttpException;
        }

        $link = $this->postLinkRepository->findForPost($post->id, $linkId);
        if (! $link) {
            throw new NotFoundHttpException;
        }

        if ($this->dedupe->isExcluded($request) || ! $this->dedupe->claim('link', (int) $link->id, $request)) {
            return ['counted' => false, 'click_count' => (int) $link->click_count];
        }

        return ['counted' => true, 'click_count' => $this->postLinkRepository->incrementClick((int) $link->id)];
    }
}
