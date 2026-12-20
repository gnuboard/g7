<?php

namespace Modules\Sirsoft\Board\Http\Middleware;

use App\Helpers\ResponseHelper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * 사용자 게시판 라우트(`{slug}`)의 그룹 접근 제한 미들웨어
 *
 * 게시판이 접근 제한 그룹에 들어 있으면 명단 밖 회원은 403, 비회원은 401 로 끝낸다. 판정은
 * `BoardGroupAccess::allowsSlug()` 하나다(계획 D1). 응답 모양은 권한 미들웨어(`permission:`)의 거부와 같게 해
 * 템플릿의 기존 오류 처리(로그인 유도·권한 없음 화면)가 그대로 동작한다.
 *
 * 부착은 모듈 `getMiddleware()` 선언(코어 self-gate, api 그룹 after_core)이다 — `EnsureBoardExists` 뒤에 돈다.
 * 대상은 사용자 API 의 `{slug}` 라우트 전부이고, 예외는 첨부 미리보기(`boards.attachment.preview`) 하나다
 * (`<img>` 요청이라 로그인 토큰이 실리지 않는다 — 계획 S15). 원장 테스트(`Security/BoardGroupGateLedgerTest`)가
 * 새 `{slug}` 라우트가 이 대상에서 빠지지 않게 막는다. 관리자 라우트(`admin.board.*`)는 대상이 아니다(S1).
 */
class EnsureBoardGroupAccess
{
    /**
     * 그룹 접근이 막힌 게시판이면 401/403 으로 응답합니다.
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

        $slug = $route->parameter('slug');

        if (! is_string($slug) || $slug === '') {
            return $next($request);
        }

        // 라우트의 `optional.sanctum` 보다 먼저 돌 수 있다(그룹 미들웨어 단계) — 토큰이 있으면 여기서 회원을 푼다.
        $user = Auth::user() ?? Auth::guard('sanctum')->user();

        if (BoardGroupAccess::allowsSlug($slug, $user)) {
            return $next($request);
        }

        // 권한 미들웨어(`permission:`) 거부와 같은 키·매개변수 — 템플릿의 기존 오류 처리(로그인 유도·권한 없음)가 그대로 돈다
        $params = ['required_permissions' => "sirsoft-board.{$slug}.posts.read"];

        return $user === null
            ? ResponseHelper::unauthorized('auth.guest_permission_denied', $params)
            : ResponseHelper::forbidden('auth.permission_denied', $params);
    }
}
