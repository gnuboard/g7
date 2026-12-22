<?php

namespace Modules\Sirsoft\Board\Support;

use App\Helpers\PermissionHelper;
use App\Models\User;
use App\Providers\AuthServiceProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;

/**
 * 게시판 읽기·쓰기 판정 — 한 지점
 *
 * 사용자 유형 게시판 권한(`posts.*`·`comments.*`·`attachments.*`·`manager`)은 「그룹 접근 판정
 * ({@see BoardGroupAccess}) **그리고** 게시판 권한(`PermissionHelper::check`)」으로 판정한다(계획 D1·S1).
 * 관리자 유형 키(`admin.*`)는 그룹 접근 제한을 받지 않는다 — 관리자 화면은 운영자의 영역이고 관리자 유형 키를 가진
 * 역할은 운영자가 명시적으로 준 것이다.
 *
 * 목록과 읽기는 1.3.4 에서 나뉘었다 — 게시판 이름·글 제목처럼 목록에 보이는 것은 {@see canList}(`posts.list`),
 * 본문·미리보기·썸네일·첨부·댓글처럼 글을 열어야 보이는 것은 {@see canRead}(`posts.read`)·{@see canReadBodyOf} 로 판정한다.
 *
 * 게시판 읽기·쓰기 판정을 새로 만들면 이 클래스를 쓴다. `PermissionHelper::check()` 에 `.posts.read`·`.comments.read`·
 * `.attachments.download` 를 직접 넘기면 그룹 제한이 빠진다 — 원장 테스트(`Security/BoardGroupGateLedgerTest`)가 막는다.
 */
final class BoardReadGate
{
    /**
     * 사용자 유형 게시판 권한 키인지 판정합니다 (`admin.` 으로 시작하지 않는 정의 키).
     *
     * 키 목록은 `board_permission_definitions` 를 따른다 — 키가 늘면 저절로 따라간다(S4).
     *
     * @param  string  $key  권한 키 (예: posts.read)
     * @return bool 사용자 유형이면 true
     */
    public static function isUserTypeKey(string $key): bool
    {
        return ! str_starts_with($key, 'admin.');
    }

    /**
     * 게시판 권한을 그룹 접근 제한까지 곱해 판정합니다.
     *
     * @param  Board  $board  대상 게시판
     * @param  string  $key  권한 키 (예: posts.read)
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원, 없으면 비회원)
     * @return bool 통과하면 true
     */
    public static function can(Board $board, string $key, ?User $user = null): bool
    {
        $user ??= Auth::user();

        if (self::isUserTypeKey($key) && ! BoardGroupAccess::allows($board, $user)) {
            return false;
        }

        return PermissionHelper::check("sirsoft-board.{$board->slug}.{$key}", $user);
    }

    /**
     * 게시판 slug 로 판정합니다 (모델을 들지 않은 캐시 항목용).
     *
     * @param  string  $slug  게시판 slug
     * @param  string  $key  권한 키
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원)
     * @return bool 통과하면 true
     */
    public static function canSlug(string $slug, string $key, ?User $user = null): bool
    {
        $user ??= Auth::user();

        if (self::isUserTypeKey($key) && ! BoardGroupAccess::allowsSlug($slug, $user)) {
            return false;
        }

        return PermissionHelper::check("sirsoft-board.{$slug}.{$key}", $user);
    }

    /**
     * 글 읽기 판정.
     *
     * @param  Board  $board  대상 게시판
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원)
     * @return bool 읽을 수 있으면 true
     */
    public static function canRead(Board $board, ?User $user = null): bool
    {
        return self::can($board, 'posts.read', $user);
    }

    /**
     * 목록 보기 판정 (게시판 이름·글 제목 노출).
     *
     * @param  Board  $board  대상 게시판
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원)
     * @return bool 목록을 볼 수 있으면 true
     */
    public static function canList(Board $board, ?User $user = null): bool
    {
        return self::can($board, 'posts.list', $user);
    }

    /**
     * 글 한 건의 본문(미리보기·썸네일·추가 항목 값 포함)을 현재 회원이 볼 수 있는지 판정합니다.
     *
     * 게시판 읽기 권한 + 읽기 범위(본인 글만 등) + 기존 본문 게이트(삭제·블라인드·비밀글)를 모두 통과해야 한다.
     * 목록·새글 모음·검색·위젯처럼 제목과 본문을 한 응답에 싣는 경로가 이 판정 하나를 쓴다(D2·D3).
     *
     * @param  Board  $board  글이 속한 게시판
     * @param  Post  $post  대상 글
     * @return bool 본문을 볼 수 있으면 true
     */
    public static function canReadBodyOf(Board $board, Post $post): bool
    {
        if (! self::canOpen($board, $post)) {
            return false;
        }

        return app(PostContentGate::class)->canReadBody($post, request(), (string) $board->slug);
    }

    /**
     * 글 한 건을 현재 회원이 글 읽기 권한과 그 범위로 열 수 있는지 판정합니다 (본문 게이트 제외).
     *
     * 게시판 읽기 권한 + 읽기 범위(본인 글만·소유역할)만 본다. 비밀글·블라인드·삭제 판정은 호출 경로가 따로 하는 곳
     * (첨부 내려받기 등 — 비밀번호 확인·작성자 예외를 자기 규칙으로 판정)에서 쓴다.
     *
     * @param  Board  $board  글이 속한 게시판
     * @param  Post  $post  대상 글
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원, 없으면 비회원)
     * @return bool 열 수 있으면 true
     */
    public static function canOpen(Board $board, Post $post, ?User $user = null): bool
    {
        $user ??= Auth::user();

        if (! self::canRead($board, $user)) {
            return false;
        }

        return $user === null || PermissionHelper::checkScopeAccess($post, "sirsoft-board.{$board->slug}.posts.read", $user);
    }

    /**
     * 댓글 한 건을 글 읽기·댓글 조회 권한과 그 범위로 볼 수 있는지 판정합니다 (비밀·블라인드·삭제 판정 제외).
     *
     * 글을 열 수 있고({@see canOpen}), 댓글 조회 권한이 있고, 그 범위(본인 댓글만·소유역할) 안의 댓글이어야 한다 — 글 상세의
     * 댓글 목록과 같은 규칙이다. 새글 모음·내 반응·내 신고·알림처럼 댓글 본문을 글 밖에 싣는 경로가 이 판정 하나를 쓴다.
     *
     * @param  Board  $board  댓글이 속한 게시판
     * @param  Post  $post  댓글이 달린 글
     * @param  Comment  $comment  대상 댓글
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원, 없으면 비회원)
     * @return bool 볼 수 있으면 true
     */
    public static function canOpenComment(Board $board, Post $post, Comment $comment, ?User $user = null): bool
    {
        if (! self::canOpen($board, $post, $user) || ! self::can($board, 'comments.read', $user)) {
            return false;
        }

        $user ??= Auth::user();

        return $user === null || PermissionHelper::checkScopeAccess($comment, "sirsoft-board.{$board->slug}.comments.read", $user);
    }

    /**
     * 여러 게시판 중 목록을 볼 수 있는 것만 남깁니다.
     *
     * @param  iterable<Board>  $boards  대상 게시판
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원)
     * @return Collection<int, Board> 목록을 볼 수 있는 게시판
     */
    public static function filterListable(iterable $boards, ?User $user = null): Collection
    {
        return self::filterReadable($boards, $user, 'posts.list');
    }

    /**
     * 여러 게시판 중 읽을 수 있는 것만 남깁니다.
     *
     * @param  iterable<Board>  $boards  대상 게시판
     * @param  User|null  $user  판정 대상 (null 이면 현재 로그인 회원)
     * @param  string  $key  권한 키 (기본 posts.read)
     * @return Collection<int, Board> 읽을 수 있는 게시판
     */
    public static function filterReadable(iterable $boards, ?User $user = null, string $key = 'posts.read'): Collection
    {
        $user ??= Auth::user();

        return collect($boards)->filter(fn (Board $board) => self::can($board, $key, $user))->values();
    }

    /**
     * 비회원 관점 고정 판정 (RSS·사이트맵·SEO) — 제한 그룹 게시판이면 항상 false.
     *
     * 로그인한 사람이 열어도 같은 결과여야 하므로 현재 사용자를 보지 않는다.
     *
     * @param  Board  $board  대상 게시판
     * @return bool 비회원이 읽을 수 있으면 true
     */
    public static function guestCanRead(Board $board): bool
    {
        return self::guestCanReadSlug((string) $board->slug, (int) $board->getKey());
    }

    /**
     * 비회원 관점 고정 판정 (slug 판).
     *
     * @param  string  $slug  게시판 slug
     * @param  int|null  $boardId  게시판 ID (알면 넘긴다)
     * @return bool 비회원이 읽을 수 있으면 true
     */
    public static function guestCanReadSlug(string $slug, ?int $boardId = null): bool
    {
        return self::guestCan($slug, 'posts.read', $boardId);
    }

    /**
     * 비회원 관점 목록 판정 (RSS 채널·게시판 사이트맵·RSS head 링크) — 제한 그룹 게시판이면 항상 false.
     *
     * @param  Board  $board  대상 게시판
     * @return bool 비회원이 목록을 볼 수 있으면 true
     */
    public static function guestCanList(Board $board): bool
    {
        return self::guestCanListSlug((string) $board->slug, (int) $board->getKey());
    }

    /**
     * 비회원 관점 목록 판정 (slug 판).
     *
     * @param  string  $slug  게시판 slug
     * @param  int|null  $boardId  게시판 ID (알면 넘긴다)
     * @return bool 비회원이 목록을 볼 수 있으면 true
     */
    public static function guestCanListSlug(string $slug, ?int $boardId = null): bool
    {
        return self::guestCan($slug, 'posts.list', $boardId);
    }

    /**
     * 비회원 관점 고정 판정의 공통부.
     *
     * @param  string  $slug  게시판 slug
     * @param  string  $key  권한 키 (posts.list·posts.read)
     * @param  int|null  $boardId  게시판 ID (알면 넘긴다)
     * @return bool 비회원이 통과하면 true
     */
    private static function guestCan(string $slug, string $key, ?int $boardId): bool
    {
        if ($slug === '') {
            return false;
        }

        $blocked = $boardId !== null
            ? BoardGroupAccess::isRestrictedBoard($boardId)
            : ! BoardGroupAccess::allowsSlug($slug, null);

        if ($blocked) {
            return false;
        }

        return AuthServiceProvider::checkGuestPermission("sirsoft-board.{$slug}.{$key}") === true;
    }
}
