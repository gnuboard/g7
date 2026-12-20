<?php

namespace Modules\Sirsoft\Board\Support;

use App\Helpers\PermissionHelper;
use App\Models\User;
use App\Providers\AuthServiceProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Models\Board;

/**
 * 게시판 읽기·쓰기 판정 — 한 지점
 *
 * 사용자 유형 게시판 권한(`posts.*`·`comments.*`·`attachments.*`·`manager`)은 「그룹 접근 판정
 * ({@see BoardGroupAccess}) **그리고** 게시판 권한(`PermissionHelper::check`)」으로 판정한다(계획 D1·S1).
 * 관리자 유형 키(`admin.*`)는 그룹 접근 제한을 받지 않는다 — 관리자 화면은 운영자의 영역이고 관리자 유형 키를 가진
 * 역할은 운영자가 명시적으로 준 것이다.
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
        if ($slug === '') {
            return false;
        }

        $blocked = $boardId !== null
            ? BoardGroupAccess::isRestrictedBoard($boardId)
            : ! BoardGroupAccess::allowsSlug($slug, null);

        if ($blocked) {
            return false;
        }

        return AuthServiceProvider::checkGuestPermission("sirsoft-board.{$slug}.posts.read") === true;
    }
}
