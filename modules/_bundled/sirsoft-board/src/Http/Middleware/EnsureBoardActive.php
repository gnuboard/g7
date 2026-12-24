<?php

namespace Modules\Sirsoft\Board\Http\Middleware;

use App\Helpers\ResponseHelper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * 비활성 게시판의 사용자 쓰기 요청을 404 로 끝내는 미들웨어
 *
 * 비활성 게시판은 사용자 화면에서 「없는 게시판」이다. 화면이 열린 채 비활성으로 바뀌거나 주소를 직접 부르면 글·댓글·반응·신고·
 * 스크랩·첨부가 그대로 저장되던 것을, 컨트롤러마다 검사를 더하지 않고 한 곳에서 막는다.
 *
 * 부착은 모듈 `getMiddleware()` 선언(코어 self-gate, api 그룹 after_core)이고 `EnsureBoardExists` 바로 뒤에 돈다. 로그인이 필요한
 * 라우트(반응·신고·스크랩)의 비회원은 `auth:sanctum` 이 먼저 돌아 지금처럼 401 이다. 관리자 API 는 대상이 아니다.
 *
 * 새 쓰기 라우트가 빠지지 않게 `Security/InactiveBoardWriteLedgerTest` 가 라우트 테이블 전수로 막는다.
 *
 * @since 1.3.4
 */
class EnsureBoardActive
{
    /**
     * EnsureBoardActive 생성자
     *
     * @param  BoardRepositoryInterface  $boardRepository  게시판 리포지토리
     */
    public function __construct(
        private BoardRepositoryInterface $boardRepository
    ) {}

    /**
     * 게시판이 비활성이면 404 로 응답하고, 활성이면 다음 단계로 넘깁니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Closure  $next  다음 미들웨어
     * @return Response HTTP 응답
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if (! $route instanceof Route || ! $route->hasParameter('slug')) {
            return $next($request);
        }

        if (! $this->boardRepository->findBySlug((string) $route->parameter('slug'))?->is_active) {
            return ResponseHelper::error('sirsoft-board::messages.boards.not_found', 404);
        }

        return $next($request);
    }
}
