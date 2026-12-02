<?php

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Sirsoft\Board\Http\Controllers\Public\BoardFeedController;

/*
|--------------------------------------------------------------------------
| Board Web Routes (RSS 피드)
|--------------------------------------------------------------------------
|
| 최종 URL 예시: /modules/sirsoft-board/rss.xml · /modules/sirsoft-board/rss/free.xml
| 최종 Name 예시: web.modules.sirsoft-board.rss · web.modules.sirsoft-board.rss.board
|
| 이 자리에 두는 이유 — 코어 화면 catch-all 이 `modules` 프리픽스를 예약 제외해 두었고,
| `routes/web.php` 의 그 주석이 "향후 모듈이 web GET 라우트를 소유할 때" 를 위해 비워 둔
| 자리라고 적고 있다. `xml` 은 정적 확장자 제외 목록에 없어 더 짧은 주소(`/rss.xml`)는 코어
| 라우트 추가가 필요한데, 패치 버전에 코어 공개 표면을 늘리지 않는다.
|
| `dualSuffix` 가 아니라 `dualSuffixSegment` 인 이유는 사이트맵과 같다 — 접미사를 뗀
| `/modules/sirsoft-board/rss` 가 맨 이름을 선점하면 안 된다(`rss.xml` 과 `rss/{slug}.xml` 이
| 접미사를 떼면 충돌한다).
|
| **세션·쿠키·CSRF 를 뺀다.** 사이트맵과 같은 사유다: `public, max-age` 응답에 `Set-Cookie` 가
| 실리면 공유 캐시(CDN·프록시)가 저장을 거부하거나, 더 나쁘게는 한 방문자의 세션 쿠키를 다른
| 방문자에게 재사용한다. 피드는 인증을 보지 않으므로 세션이 필요 없다.
|
| throttle 에 접두사를 반드시 준다 — 접두사 없는 제한기는 비로그인 키를 다른 라우트와 공유해
| 피드를 긁는 리더가 사이트의 다른 공개 API 한도를 함께 먹는다.
|
*/

$withoutSession = [
    StartSession::class,
    ShareErrorsFromSession::class,
    AddQueuedCookiesToResponse::class,
    ValidateCsrfToken::class,
];

// 전체 통합 피드 — RSS 를 켠, 비회원이 읽을 수 있는 게시판만 합친다
Route::dualSuffixSegment('/rss', 'xml', [BoardFeedController::class, 'all'])
    ->withoutMiddleware($withoutSession)
    ->middleware('throttle:120,1,sirsoft-board.rss')
    ->name('rss');

// 게시판별 피드
Route::dualSuffixSegment('/rss/{slug}', 'xml', [BoardFeedController::class, 'board'])
    ->withoutMiddleware($withoutSession)
    ->middleware('throttle:120,1,sirsoft-board.rss')
    ->where('slug', '[A-Za-z0-9_-]{1,50}')
    ->name('rss.board');
