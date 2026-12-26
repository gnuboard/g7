<?php

use Illuminate\Support\Facades\Route;
use Plugins\Sirsoft\Marketing\Http\Controllers\UnsubscribePageController;

/*
|--------------------------------------------------------------------------
| 마케팅 동의 플러그인 웹 라우트
|--------------------------------------------------------------------------
|
| 프리픽스: /plugins/sirsoft-marketing (자동 적용) · 이름 접두: web.plugins.sirsoft-marketing.
| 미들웨어: web (자동 적용)
|
*/

// 광고 메일 수신 거부 단독 화면 — 사이트 템플릿에 /unsubscribe 화면이 없을 때 메일 링크가 여기로 온다.
// 요청 제한은 전용 이름으로 센다 — 이름이 없으면 같은 IP 의 다른 주소와 횟수를 나눠 써, 사이트를 둘러본 회원이 첫 시도에 429 를 본다.
// GET 은 확인 화면(상태 변화 없음), POST 가 철회(폼에 CSRF 토큰). 서명(u, c, sig)이 권한이라 로그인은 필요 없다.
Route::middleware(['throttle:30,1,sirsoft-marketing.unsubscribe-page', 'allow.pending_required_fields'])->group(function () {
    Route::get('/unsubscribe', [UnsubscribePageController::class, 'show'])->name('unsubscribe.show');
    Route::post('/unsubscribe', [UnsubscribePageController::class, 'store'])->name('unsubscribe.store');
});
