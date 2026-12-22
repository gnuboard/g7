<?php

namespace Modules\Sirsoft\Board\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Symfony\Component\HttpFoundation\Response;

/**
 * 게시판 목록·글 상세의 회원 403 응답에 게시판 문구를 싣습니다 (계획 D18·S7).
 *
 * 라우트의 권한 미들웨어(`permission:`)는 코어 공통 문구(「접근 권한이 없습니다」)로 거부한다. 1.3.4 에서 목록 보기와 글 읽기가
 * 나뉘어 「목록은 보이는데 글은 열리지 않는」 회원이 생기므로, 상세 거부는 「글을 읽을 권한이 없습니다」
 * (`messages.permission.posts_read_denied`), 목록 거부는 `messages.permission.posts_list_denied` 로 바꾼다. 상세 거부 응답에는
 * 그 회원이 목록만 볼 수 있을 때(글 읽기 없음)만 `errors.list_only: true` 를 싣는다 — 화면이 둘째 줄 「이 게시판은 목록만 볼 수 있습니다.」를 그린다.
 *
 * 응답 코드는 바꾸지 않는다(비회원 401 로그인 안내·회원 403 — 존재 노출 정책). 비회원 401 은 그대로 둔다.
 * 이 미들웨어는 그룹 단계(after_core)에서 돌아 라우트의 권한 미들웨어 «바깥»에 있으므로 그 거부 응답을 받아 고친다.
 * 게시판 그룹의 접근 제한({@see EnsureBoardGroupAccess})보다 먼저 선언해 그 거부에도 같은 문구가 실린다.
 */
class RewriteBoardReadDenial
{
    /** 라우트 이름 접미 → [메시지 키, 목록 권한 표식 여부] */
    private const ROUTES = [
        'boards.posts.show' => ['sirsoft-board::messages.permission.posts_read_denied', true],
        'boards.posts.index' => ['sirsoft-board::messages.permission.posts_list_denied', false],
    ];

    /**
     * @param  BoardRepositoryInterface  $boardRepository  게시판 저장소
     */
    public function __construct(private readonly BoardRepositoryInterface $boardRepository) {}

    /**
     * 요청을 처리하고, 회원 403 응답이면 게시판 문구로 바꿉니다.
     *
     * @param  Request  $request  HTTP 요청
     * @param  Closure  $next  다음 미들웨어
     * @return Response 응답
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 403 || ! $response instanceof JsonResponse) {
            return $response;
        }

        $route = $request->route();
        $entry = $route instanceof Route ? $this->entryFor((string) $route->getName()) : null;

        if ($entry === null) {
            return $response;
        }

        [$messageKey, $withListOnly] = $entry;
        $data = $response->getData(true);

        if (! is_array($data)) {
            return $response;
        }

        $data['message'] = __($messageKey);

        if ($withListOnly && Auth::check()) {
            $slug = $route->parameter('slug');
            $board = is_string($slug) ? $this->boardRepository->findBySlug($slug) : null;

            // 읽기 권한은 있고 범위(본인 글만 등)에서 막힌 회원은 자기 글을 읽을 수 있어 「목록만 볼 수 있습니다」가 맞지 않는다
            if ($board !== null && BoardReadGate::canList($board) && ! BoardReadGate::canRead($board)) {
                $data['errors'] = array_merge(is_array($data['errors'] ?? null) ? $data['errors'] : [], ['list_only' => true]);
            }
        }

        $response->setData($data);

        return $response;
    }

    /**
     * 라우트 이름으로 바꿀 문구 항목을 찾습니다.
     *
     * @param  string  $routeName  라우트 이름 (api.modules.sirsoft-board.… 접두 포함)
     * @return array{0: string, 1: bool}|null 항목, 대상이 아니면 null
     */
    private function entryFor(string $routeName): ?array
    {
        foreach (self::ROUTES as $suffix => $entry) {
            if (str_ends_with($routeName, $suffix)) {
                return $entry;
            }
        }

        return null;
    }
}
