<?php

namespace Modules\Sirsoft\Board\Http\Controllers\User;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Modules\Sirsoft\Board\Http\Requests\User\IndexBoardRequest;
use Modules\Sirsoft\Board\Http\Requests\User\PopularBoardsRequest;
use Modules\Sirsoft\Board\Http\Requests\User\PopularPostsRequest;
use Modules\Sirsoft\Board\Http\Requests\User\RecentPostsRequest;
use Modules\Sirsoft\Board\Http\Resources\BoardMenuResource;
use Modules\Sirsoft\Board\Http\Resources\BoardResource;
use Modules\Sirsoft\Board\Http\Resources\PublicBoardGroupResource;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Services\BoardService;

/**
 * 사용자용 게시판 컨트롤러
 *
 * - 비로그인 사용자도 접근 가능한 공개 API
 * - 활성화된 게시판 목록 조회
 * - 게시판 상세 정보 조회 (권한 체크 포함)
 */
class BoardController extends PublicBaseController
{
    /**
     * BoardController 생성자
     *
     * @param  BoardService  $boardService  게시판 서비스
     * @param  BoardGroupService  $boardGroupService  게시판 그룹 서비스
     */
    public function __construct(
        protected BoardService $boardService,
        protected BoardGroupService $boardGroupService
    ) {
        parent::__construct();
    }

    /**
     * 활성화된 게시판 목록 조회 (경량)
     *
     * 전체 게시판 목록 페이지에서 사용하는 경량 API입니다.
     * - id, name, slug, description, posts_count만 반환
     * - 각 게시판별 최신글 N개 포함 (답변글, 삭제, 블라인드 제외)
     * - limit 파라미터로 게시글 개수 조절 가능 (기본: 0, 최대: 10)
     *
     * @param  IndexBoardRequest  $request
     * @return JsonResponse
     */
    public function index(IndexBoardRequest $request): JsonResponse
    {
        // limit 파라미터 (0이면 최신글 미포함, 최대 10개)
        $recentPostsLimit = $request->recentPostsLimit();

        // 활성 게시판 중 호출자가 열람 가능한 게시판만 조회 — 디렉토리와 내장 최근글이
        // 비공개 게시판·글 제목의 우회 노출로가 되지 않게 한다 (최근글·인기글과 동일 기준).
        // 순서는 관리자가 정한 표시 순서이고, 조회 결과 훅이 적용된 목록에 최근글을 붙인다.
        $boards = $this->boardService->getPublicBoardList($recentPostsLimit);

        // toListArray() 메서드를 사용하여 경량 데이터 반환
        $data = $boards->map(function ($board) use ($recentPostsLimit) {
            $boardData = (new BoardResource($board))->toListArray();

            // limit가 0보다 크면 최신글 조회 (board_id 직접 전달로 slug 재조회 방지)
            if ($recentPostsLimit > 0) {
                $boardData['recent_posts'] = $this->boardService->getBoardRecentPostsById($board->id, $recentPostsLimit);
            }

            return $boardData;
        });

        $response = $this->success(
            'common.success',
            $data
        );

        // 사용 중 그룹(순서대로)을 응답 메타로 싣는다(1.3.4, D-4) — 화면이 그룹 구획 순서를 이것으로 정한다.
        // 그룹이 하나도 없는 사이트는 메타를 싣지 않아 응답 모양이 그룹 도입 전과 같다(수용 기준 1)
        $groups = $this->boardGroupService->activeOrderedVisibleTo($request->user());
        if ($groups->isNotEmpty()) {
            $payload = $response->getData(true);
            $payload['meta'] = [
                'groups' => PublicBoardGroupResource::collection($groups)->resolve($request),
            ];
            $response->setData($payload);
        }

        return $response;
    }

    /**
     * 특정 게시판 상세 정보 조회
     *
     * @param  string  $slug  게시판 슬러그
     * @return JsonResponse
     */
    public function show(string $slug): JsonResponse
    {
        $board = $this->boardService->getPublicBoardBySlug($slug);

        // 게시판이 없거나 비활성화된 경우 404 (보안: 존재 여부 숨김)
        if (! $board) {
            return $this->notFound();
        }

        // 인증 없이 열리는 응답이다 — 공개 모양만 싣는다(관리자 설정 키 제외)
        return $this->success(
            'common.success',
            (new BoardResource($board))->toPublicArray(request())
        );
    }

    /**
     * 네비게이션 메뉴용 게시판 목록 조회 (경량)
     *
     * 헤더 메뉴 등에서 사용할 최소한의 게시판 정보만 반환합니다.
     * - id, name, slug만 포함
     * - 활성화된 게시판 중 호출자가 열람할 수 있는 게시판만 (게시판 목록 화면과 같은 기준)
     * - 관리자가 정한 표시 순서 (같은 순서는 만든 순서)
     *
     * @return JsonResponse
     */
    public function boardMenu(): JsonResponse
    {
        $boards = $this->boardService->getMenuBoards();

        return $this->success(
            'common.success',
            BoardMenuResource::collection($boards)->resolve()
        );
    }

    /**
     * 게시판 관련 통계 조회
     *
     * 홈 페이지 등에서 표시할 게시판 관련 통계 정보를 반환합니다.
     * - 활성화된 게시판 수
     * - 전체 게시글 수
     * - 전체 댓글 수
     *
     * @return JsonResponse
     */
    public function stats(): JsonResponse
    {
        return $this->success('common.success', $this->boardService->getCachedStats());
    }

    /**
     * 최근 게시글 조회
     *
     * 모든 게시판의 최근 게시글을 통합하여 반환합니다.
     * - 기본 5개, 최대 50개까지 조회 가능 (초과는 클램프)
     * - `boards` 로 게시판을 지정하면 그 게시판만, `group=true` 면 게시판별 묶음으로 반환
     *
     * @param  RecentPostsRequest  $request
     * @return JsonResponse
     */
    public function recentPosts(RecentPostsRequest $request): JsonResponse
    {
        // 그룹 메인(S11): 그룹 slug 를 그 그룹에서 읽을 수 있는 활성 게시판(표시 순서)으로 푼다.
        // 없는 그룹·사용 안 함 그룹·읽을 수 있는 게시판이 없으면 빈 목록이다(그룹 메인 API 가 404·401·403 을 따로 알린다)
        $boardSlugs = $request->boardSlugs();
        $groupSlug = $request->boardGroup();
        if ($groupSlug !== null) {
            $boardSlugs = $this->boardGroupService->readableBoardSlugsForGroup($groupSlug);
            if ($boardSlugs === []) {
                return $this->success('common.success', []);
            }
        }

        return $this->success('common.success', $this->boardService->getCachedRecentPosts(
            $request->limit(),
            $boardSlugs,
            $request->grouped()
        ));
    }

    /**
     * 인기 게시글 조회 (조회수 기준)
     *
     * 조회수가 많은 순으로 게시글 목록을 반환합니다.
     * - 기본 20개, 최대 50개까지 조회 가능
     * - 기간별 필터링: today, week, month, year (기본: week)
     * - period=all은 하위 호환을 위해 year로 매핑
     *
     * @param  PopularPostsRequest  $request
     * @return JsonResponse
     */
    public function popular(PopularPostsRequest $request): JsonResponse
    {
        // period 의 all → year 매핑(하위 호환)은 FormRequest 접근자가 담당한다.
        return $this->success(
            'common.success',
            $this->boardService->getCachedPopularPosts($request->period(), $request->limit())
        );
    }

    /**
     * 인기 게시판 조회 (게시글 수 기준)
     *
     * 게시글 수가 많은 순으로 게시판 목록을 반환합니다.
     * - 기본 4개, 최대 20개까지 조회 가능
     *
     * @param  PopularBoardsRequest  $request
     * @return JsonResponse
     */
    public function popularBoards(PopularBoardsRequest $request): JsonResponse
    {
        return $this->success('common.success', $this->boardService->getCachedPopularBoards($request->limit()));
    }
}
