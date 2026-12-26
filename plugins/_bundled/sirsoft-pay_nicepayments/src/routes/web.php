<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Plugins\Sirsoft\PayNicepayments\Controllers\PaymentCallbackController;

/*
|--------------------------------------------------------------------------
| NicePayments Plugin Web Routes
|--------------------------------------------------------------------------
|
| 프리픽스: /plugins/sirsoft-pay_nicepayments (PluginRouteServiceProvider 자동 적용)
| 미들웨어: web (PluginRouteServiceProvider 자동 적용)
|
| 나이스페이먼츠는 브라우저 POST 콜백 방식이므로 CSRF 미들웨어를 제외합니다.
|
*/

Route::withoutMiddleware([ValidateCsrfToken::class])
    ->group(function () {
        // 결제 승인 콜백 (나이스페이먼츠 → 브라우저 POST)
        Route::post('/payment/callback', [PaymentCallbackController::class, 'authCallback'])
            ->name('payment.callback');

        // 가상계좌 입금 통보 (나이스페이먼츠 서버 → 우리 서버 POST)
        // IP 화이트리스트(VbankNotifyIpWhitelist)는 코어 self-gate 로 이관 —
        // Plugin::getMiddleware() 가 payment.vbank-notify 라우트명에만 타게팅 (callback 제외).
        Route::post('/payment/vbank-notify', [PaymentCallbackController::class, 'vbankNotify'])
            ->name('payment.vbank-notify');
    });

// SignData 생성: 비회원 결제도 결제창 진입 직전에 호출하므로 로그인을 강제하지 않는다.
// 대신 컨트롤러에서 주문번호, 결제 전 상태, 나이스페이 결제 레코드, 청구 금액을 모두 검증한다.
// 실패 주문을 결제대기로 되살리는 재결제 복구는 주문 소유자(회원 로그인 / 비회원 조회 토큰)만 할 수 있어
// optional.sanctum 으로 Bearer 토큰을 회원으로 인식시킨다 (KVE-2026-2434).
// throttle 의 세 번째 인자(접두사)는 필수 — 없으면 다른 화면 요청과 횟수를 함께 세어 쇼핑몰을 둘러본 구매자의 결제가 막힌다.
Route::withoutMiddleware([ValidateCsrfToken::class])
    ->middleware(['throttle:30,1,sirsoft-pay_nicepayments.sign-data', 'optional.sanctum'])
    ->group(function () {
        Route::post('/payment/sign-data', [PaymentCallbackController::class, 'signData'])
            ->name('payment.sign-data');
    });
