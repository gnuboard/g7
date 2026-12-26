<?php

use Illuminate\Support\Facades\Route;
use Plugins\Sirsoft\Marketing\Http\Controllers\MarketingAdminController;
use Plugins\Sirsoft\Marketing\Http\Controllers\MarketingSettingsController;
use Plugins\Sirsoft\Marketing\Http\Controllers\UnsubscribeController;

/*
 * 마케팅 플러그인 공개 API 라우트
 * URL prefix 자동 적용: /api/plugins/sirsoft-marketing/
 */

Route::get('/settings', [MarketingSettingsController::class, 'settings'])
    ->name('settings');

/*
 * 메일 수신거부 (인증 없음, 서명이 권한) — 최종 URL: /api/plugins/sirsoft-marketing/unsubscribe
 * POST: 철회(메일 앱의 헤더 원클릭 RFC 8058, 확인 화면의 버튼). GET: 상태를 바꾸지 않고 확인 화면으로 302.
 * throttle:30,1 — 공개 쓰기 경로라 IP 단위로 묶되 메일 앱의 재시도 몇 번은 통과시킨다.
 * allow.pending_required_fields — 로그인한 채 링크를 연 회원이 추가 정보 입력 중이어도 수신거부는 막지 않는다.
 */
Route::middleware(['throttle:30,1,sirsoft-marketing.unsubscribe', 'allow.pending_required_fields'])->group(function () {
    Route::post('/unsubscribe', [UnsubscribeController::class, 'store'])
        ->name('unsubscribe.store');
    Route::get('/unsubscribe', [UnsubscribeController::class, 'redirect'])
        ->name('unsubscribe.redirect');
});

/*
 * 마케팅 플러그인 관리자 API 라우트
 * 자동 prefix 적용 후 최종 URL: /api/plugins/sirsoft-marketing/admin/channels
 * 인증은 AdminBaseController 미들웨어에서 처리
 *
 * 채널 저장은 코어 `PUT plugins/{identifier}/settings` 와 같은 plugin_settings 를 덮어쓰는
 * 우회 경로이므로 동일 권한(core.plugins.update)으로 게이트한다. `admin` 미들웨어는
 * type=admin 보유 여부만 판정하므로 그것만으로는 업무 권한 없는 관리자도 도달한다.
 */
Route::prefix('admin')->name('admin.')->middleware('permission:admin,core.plugins.update')->group(function () {
    Route::put('/channels', [MarketingAdminController::class, 'updateChannels'])
        ->name('channels.update');
});
