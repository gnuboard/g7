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
 * 대상은 사용자 API 의 `{slug}` 라우트 전부이고, 예외는 첨부 미리보기 라우트 하나다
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

        // 권한 미들웨어(`permission:`) 거부와 같은 키·매개변수 — 템플릿의 기존 오류 처리(로그인 유도·권한 없음)가 그대로 돈다.
        // 안내하는 권한은 그 라우트가 실제로 요구하는 키다(목록=posts.list, 상세=posts.read, 댓글=comments.read …) — 결함 ⑬
        $params = ['required_permissions' => implode(', ', self::requiredPermissions($route, $slug))];

        return $user === null
            ? ResponseHelper::unauthorized('auth.guest_permission_denied', $params)
            : ResponseHelper::forbidden('auth.permission_denied', $params);
    }

    /**
     * `permission:` 미들웨어 없이 다른 곳이 판정하는 라우트(이름 끝)와 그 판정이 보는 권한 키.
     *
     * - 글 저장·폼 데이터·폼 메타: 새 글=posts.write, 답변=posts.write-reply 또는 회원 원글 작성자 예외(EnsurePostWriteOrReply·컨트롤러, D4·S12)
     * - 글 수정·삭제·수정용 비밀번호 확인: posts.write·manager, 답변글은 posts.write-reply 또는 작성자 예외도(EnsurePostWriteOrReply)
     * - 이동·복사: 게시판 관리(PostRelocationService — 사용자 manager 또는 관리자 admin.manage)
     * - 본문 미디어: 글 읽기(BoardContentMediaStore::canView)
     *
     * @var array<string, array<int, string>>
     */
    private const JUDGED_ELSEWHERE = [
        '.boards.posts.store' => ['posts.write', 'posts.write-reply'],
        '.boards.posts.update' => ['posts.write', 'posts.write-reply', 'manager'],
        '.boards.posts.destroy' => ['posts.write', 'posts.write-reply', 'manager'],
        '.boards.posts.verify-password-for-modify' => ['posts.write', 'posts.write-reply', 'manager'],
        '.boards.posts.form-data' => ['posts.write', 'posts.write-reply'],
        '.boards.posts.form-meta' => ['posts.write', 'posts.write-reply'],
        '.boards.posts.relocate' => ['manager'],
        '.boards.posts.relocate-preflight' => ['manager'],
        '.boards.posts.relocate-targets' => ['manager'],
        '.boards.content-media.show' => ['posts.read'],
    ];

    /**
     * 라우트가 요구하는 게시판 권한 식별자를 라우트의 `permission:` 미들웨어에서 읽습니다.
     *
     * 권한 미들웨어가 없는 라우트는 그 라우트를 판정하는 곳이 보는 키(JUDGED_ELSEWHERE)로, 그 밖(그룹 접근만 보는 게시판 정보)은
     * 목록 보기 권한으로 안내한다.
     *
     * @param  Route  $route  현재 라우트
     * @param  string  $slug  게시판 slug
     * @return array<int, string> 권한 식별자
     */
    public static function requiredPermissions(Route $route, string $slug): array
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                continue;
            }

            $parts = explode(',', substr($middleware, strlen('permission:')));
            $identifiers = explode('|', $parts[1] ?? '');

            return array_values(array_filter(array_map(
                fn (string $id) => str_replace('{slug}', $slug, trim($id)),
                $identifiers,
            )));
        }

        // `permission:` 없이 컨트롤러·모듈 미들웨어·서비스가 판정하는 라우트는 그 판정이 보는 키로 안내한다(결함 ⑬ — 라우트별 실제 키)
        $name = (string) $route->getName();
        foreach (self::JUDGED_ELSEWHERE as $suffix => $keys) {
            if (str_ends_with($name, $suffix)) {
                return array_map(fn (string $key) => "sirsoft-board.{$slug}.{$key}", $keys);
            }
        }

        return ["sirsoft-board.{$slug}.posts.list"];
    }
}
