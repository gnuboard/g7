<?php

namespace Modules\Sirsoft\Board\Support;

use App\Models\User;
use App\Providers\AuthServiceProvider;
use Modules\Sirsoft\Board\Listeners\SeoBoardCacheListener;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;

/**
 * 사이트맵에 실을 수 있는 게시판인지 판정하는 공유 지점
 *
 * 사이트맵은 검색엔진(비로그인)이 읽으므로 판정 기준을 **비회원 고정**으로 둔다 — 회원 기준으로
 * 재면 로그인해야 보이는 글이 실리고, 증분 색인은 관리자가 로그인한 요청 안에서 돌기 때문에
 * `PermissionHelper::check()` 처럼 현재 사용자로 떨어지는 판정을 쓰면 관리자만 읽을 수 있는
 * 게시판의 글 URL 이 들어간다.
 *
 * 전수 재적재({@see BoardSitemapContributor})와 증분 색인
 * ({@see SeoBoardCacheListener})이 같은 판정을 써야 한다 —
 * 어긋나면 한쪽으로 들어온 URL 이 사이트맵에 남는다.
 */
final class BoardSitemapVisibility
{
    /**
     * 비회원이 그 게시판의 글을 읽을 수 있는지 판정합니다.
     *
     * 비회원 역할에 그 읽기 권한이 **부여돼 있을 때만** true 다. 어느 역할에도 연결되지 않은
     * 권한은 거부다 — 관리 화면의 역할 목록이 비어 있으면 「전체 허용」으로 보이지만 그것은
     * 표시용이고({@see Board::permissions()}), 실제 읽기 집행은
     * 회원·비회원 양쪽 모두 미연결 권한을 거부한다({@see User::hasPermission()},
     * {@see AuthServiceProvider::checkGuestPermission()}). 그래서 그런 게시판은
     * 사이트맵에서 빠지고, 그것이 비회원이 실제로 읽을 수 있는 범위와 같다.
     *
     * @param  string  $slug  게시판 slug
     * @return bool 비회원이 읽을 수 있으면 true
     */
    public static function readableByGuest(string $slug): bool
    {
        // 접근 제한 그룹 게시판은 비회원에게 절대 열리지 않는다(계획 S2) — 판정은 BoardReadGate 한 곳
        return BoardReadGate::guestCanReadSlug($slug);
    }

    /**
     * 비회원이 그 게시판의 글 목록을 볼 수 있는지 판정합니다 (1.3.3, posts.list).
     *
     * 사이트맵의 **게시판 주소**가 쓴다. 글 주소는 {@see readableByGuest}(글 읽기)로 따로 판정한다 — 목록만 공개한
     * 게시판은 게시판 주소만 싣고 글 주소는 싣지 않는다.
     *
     * @param  string  $slug  게시판 slug
     * @return bool 비회원이 목록을 볼 수 있으면 true
     */
    public static function listableByGuest(string $slug): bool
    {
        return BoardReadGate::guestCanListSlug($slug);
    }
}
