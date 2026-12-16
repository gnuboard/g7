<?php

use App\Broadcasting\BroadcastChannelRegistrar;
use App\Http\Controllers\Api\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Api\Admin\AdminExtensionCustomAssetController;
use App\Http\Controllers\Api\Admin\AdminTemplateAssetController;
use App\Http\Controllers\Api\Admin\AdminTemplateLayoutAttachmentController;
// Admin Controllers
use App\Http\Controllers\Api\Admin\Analytics\ArchiveRunController as AdminAnalyticsArchiveRunController;
use App\Http\Controllers\Api\Admin\Analytics\CloudRangeController as AdminAnalyticsCloudRangeController;
use App\Http\Controllers\Api\Admin\Analytics\DataController as AdminAnalyticsDataController;
use App\Http\Controllers\Api\Admin\Analytics\DiagnosticsController as AdminAnalyticsDiagnosticsController;
use App\Http\Controllers\Api\Admin\Analytics\OptOutController as AdminAnalyticsOptOutController;
use App\Http\Controllers\Api\Admin\Analytics\OverviewController as AdminAnalyticsOverviewController;
use App\Http\Controllers\Api\Admin\Analytics\PrivacyController as AdminAnalyticsPrivacyController;
use App\Http\Controllers\Api\Admin\Analytics\RealtimeController as AdminAnalyticsRealtimeController;
use App\Http\Controllers\Api\Admin\Analytics\ReportController as AdminAnalyticsReportController;
use App\Http\Controllers\Api\Admin\Analytics\SettingsController as AdminAnalyticsSettingsController;
use App\Http\Controllers\Api\Admin\Analytics\VisitorController as AdminAnalyticsVisitorController;
use App\Http\Controllers\Api\Admin\AttachmentController as AdminAttachmentController;
use App\Http\Controllers\Api\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\Admin\BroadcastCatalogController;
use App\Http\Controllers\Api\Admin\CoreUpdateController as AdminCoreUpdateController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\ExtensionRecoveryController as AdminExtensionRecoveryController;
use App\Http\Controllers\Api\Admin\ExtensionTrustKeyController as AdminExtensionTrustKeyController;
use App\Http\Controllers\Api\Admin\FieldDefinitionController as AdminFieldDefinitionController;
use App\Http\Controllers\Api\Admin\FrontendConfigController as AdminFrontendConfigController;
use App\Http\Controllers\Api\Admin\GeoIpController as AdminGeoIpController;
use App\Http\Controllers\Api\Admin\Identity\AdminIdentityLogController;
use App\Http\Controllers\Api\Admin\Identity\AdminIdentityPolicyController;
use App\Http\Controllers\Api\Admin\Identity\AdminIdentityProviderController;
use App\Http\Controllers\Api\Admin\JobQueueController as AdminJobQueueController;
use App\Http\Controllers\Api\Admin\LanguagePackController as AdminLanguagePackController;
use App\Http\Controllers\Api\Admin\LayoutController as AdminLayoutController;
use App\Http\Controllers\Api\Admin\LayoutExtensionController as AdminLayoutExtensionController;
use App\Http\Controllers\Api\Admin\LicenseController as AdminLicenseController;
use App\Http\Controllers\Api\Admin\MemberFieldController as AdminMemberFieldController;
use App\Http\Controllers\Api\Admin\MemberNotificationController as AdminMemberNotificationController;
use App\Http\Controllers\Api\Admin\MenuController as AdminMenuController;
// Auth Controllers (Authenticated Users)
use App\Http\Controllers\Api\Admin\ModuleController as AdminModuleController;
use App\Http\Controllers\Api\Admin\NotificationChannelController as AdminNotificationChannelController;
// Identity Verification
use App\Http\Controllers\Api\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Api\Admin\NotificationDefinitionController as AdminNotificationDefinitionController;
use App\Http\Controllers\Api\Admin\NotificationLogController as AdminNotificationLogController;
use App\Http\Controllers\Api\Admin\NotificationTemplateController as AdminNotificationTemplateController;
// Public Controllers
use App\Http\Controllers\Api\Admin\PermissionController as AdminPermissionController;
use App\Http\Controllers\Api\Admin\PluginController as AdminPluginController;
use App\Http\Controllers\Api\Admin\PluginSettingsController as AdminPluginSettingsController;
use App\Http\Controllers\Api\Admin\PrivacyManualRunController as AdminPrivacyManualRunController;
use App\Http\Controllers\Api\Admin\PrivacyTargetController as AdminPrivacyTargetController;
use App\Http\Controllers\Api\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Api\Admin\ScheduleController as AdminScheduleController;
use App\Http\Controllers\Api\Admin\SeoBotPreviewController;
use App\Http\Controllers\Api\Admin\SeoCacheController as AdminSeoCacheController;
use App\Http\Controllers\Api\Admin\SeoCandidateController;
use App\Http\Controllers\Api\Admin\SeoOgPreviewController;
use App\Http\Controllers\Api\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\Admin\SystemExecutionController;
use App\Http\Controllers\Api\Admin\TemplateController as AdminTemplateController;
use App\Http\Controllers\Api\Admin\TemplateCustomTranslationController as AdminTemplateCustomTranslationController;
use App\Http\Controllers\Api\Admin\TemplateSettingsController as AdminTemplateSettingsController;
use App\Http\Controllers\Api\Admin\ThumbnailController as AdminThumbnailController;
use App\Http\Controllers\Api\Admin\UnplacedBundledNoticeController as AdminUnplacedBundledNoticeController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Admin\UserFieldFileController as AdminUserFieldFileController;
use App\Http\Controllers\Api\Auth\AuthController as UserAuthController;
use App\Http\Controllers\Api\Auth\AvailabilityController;
use App\Http\Controllers\Api\Auth\NotificationController as UserNotificationController;
use App\Http\Controllers\Api\Auth\ProfileController as UserProfileController;
use App\Http\Controllers\Api\Auth\ProfileFieldFileController as UserProfileFieldFileController;
use App\Http\Controllers\Api\Auth\SearchHistoryController;
use App\Http\Controllers\Api\Identity\IdentityVerificationController;
use App\Http\Controllers\Api\Public\AnalyticsCollectController;
use App\Http\Controllers\Api\Public\AnalyticsOnlineController;
use App\Http\Controllers\Api\Public\AnalyticsPingController;
use App\Http\Controllers\Api\Public\AnalyticsPopularSearchController;
use App\Http\Controllers\Api\Public\AnalyticsSummaryController;
use App\Http\Controllers\Api\Public\AssetProbeController;
use App\Http\Controllers\Api\Public\ConsentController;
use App\Http\Controllers\Api\Public\CspReportController;
use App\Http\Controllers\Api\Public\FaviconController as PublicFaviconController;
use App\Http\Controllers\Api\Public\FrontendConfigController as PublicFrontendConfigController;
use App\Http\Controllers\Api\Public\LayoutPreviewController;
use App\Http\Controllers\Api\Public\LocaleController as PublicLocaleController;
use App\Http\Controllers\Api\Public\PublicAttachmentController;
use App\Http\Controllers\Api\Public\PublicExtensionIconController;
use App\Http\Controllers\Api\Public\PublicLayoutController;
use App\Http\Controllers\Api\Public\PublicModuleController;
use App\Http\Controllers\Api\Public\PublicPluginController;
use App\Http\Controllers\Api\Public\PublicProfileController;
use App\Http\Controllers\Api\Public\PublicSearchController;
use App\Http\Controllers\Api\Public\PublicStorageController;
use App\Http\Controllers\Api\Public\PublicTemplateController;
use App\Http\Controllers\Api\Public\WebCronController;
use App\Http\Middleware\RefreshTokenExpiration;
use App\Models\IdentityVerificationLog;
use App\Support\LocaleTag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// 공개 API 라우트 (인증 불필요)
// 속도 제한은 서버가 요청마다 계산·캐시하는 데이터 응답(템플릿 라우트·설정·다국어·컴포넌트·편집기 스펙,
// 레이아웃)에만 건다 — 미인증 요청 폭주가 서버 캐시·연산을 소진시키는 경로다 (KVE-2026-2336).
// JS/CSS 번들·정적 자산·아이콘·첨부 파일은 제한하지 않는다: 캐시를 늘리지 않는 파일 서빙이고,
// 프록시 뒤에서 전 방문자가 IP 하나로 보일 때 여기가 막히면 화면 전체가 뜨지 않는다.
// 접두사(public_ext)는 필수 — 접두사 없는 throttle 은 비로그인 키를 다른 접두사 없는 라우트와 공유한다.
// 회귀 가드: tests/Feature/Api/Public/PublicTemplateCacheAmplificationTest.php
$publicDataThrottle = 'throttle:'.config('auth.throttle.public').',public_ext';

Route::group([], function () use ($publicDataThrottle) {
    // 방문자 통계 수집 비콘 — 브라우저가 페이지 이동·내려받기·외부 링크를 알려 온다.
    // optional.sanctum 을 두는 이유: 토큰이 있으면 회원·관리자 방문으로 가르고, 없으면
    // 비회원으로 센다. 응답은 언제나 204 이므로 스로틀에 걸려도 화면에 영향이 없다.
    Route::post('analytics/collect', [AnalyticsCollectController::class, 'store'])
        ->middleware(['throttle:120,1,analytics_collect', 'optional.sanctum', 'allow.pending_required_fields'])
        ->name('api.public.analytics.collect');

    // 살아 있음 신호 — 탭이 보이는 동안 1분마다. 열린 방문의 「마지막으로 본 시각」만 당긴다(현재 접속자 판정 전용).
    // 수집 비콘과 같은 방문자로 알아보려고 같은 미들웨어를 둔다. 응답은 언제나 204.
    Route::post('analytics/ping', [AnalyticsPingController::class, 'store'])
        ->middleware(['throttle:30,1,analytics_ping', 'optional.sanctum', 'allow.pending_required_fields'])
        ->name('api.public.analytics.ping');

    // 코어 CSP 위반 보고 (공개 #158) — 관리자 환경설정 > 보안의 CSP 모드가 '점검만'·'강제'일 때 정책의
    // `report-uri` 가 이 경로를 가리킨다. 비콘과 같이 잘못된 본문도 204(기록만 생략), 16KB 초과 413.
    Route::post('csp-report', [CspReportController::class, 'store'])
        ->middleware(['throttle:60,1,csp_report', 'allow.pending_required_fields'])
        ->name('api.public.csp_report');

    // 방문자 동의 스냅샷 — 코어 동의 런타임이 `_global.consent` 를 채운다. 운영자가 고른 동의 제공자에게
    // 묻으므로 브라우저는 동의를 관리하는 확장의 경로를 몰라도 된다. 회원 동의는 회원 번호로 찾으므로 optional.sanctum.
    Route::get('consent', [ConsentController::class, 'show'])
        ->middleware(['throttle:60,1,consent', 'optional.sanctum'])
        ->name('api.public.consent');

    // 사용자 화면 방문자 카운터가 읽는 요약 — 오늘·어제·최대·전체 네 숫자뿐이다.
    // 로그인 없이 누구나 부르므로 스로틀을 걸고, 응답은 컨트롤러가 짧게 캐시한다.
    Route::get('analytics/summary', [AnalyticsSummaryController::class, 'index'])
        ->middleware('throttle:60,1,analytics_summary')
        ->name('api.public.analytics.summary');

    // 사용자 화면 방문자 카운터의 「현재」 칸 — 숫자 하나뿐(누가 접속했는지는 싣지 않는다). 운영자가 켜야 열린다(꺼지면 404).
    Route::get('analytics/online', [AnalyticsOnlineController::class, 'index'])
        ->middleware('throttle:60,1,analytics_online')
        ->name('api.public.analytics.online');

    // 사용자 화면 인기검색어 위젯이 읽는 목록 — 검색어와 횟수 두 칸뿐이다(누가 찾았는지는 싣지 않는다).
    // 운영자가 수집과 표시를 모두 켜야 열린다(꺼지면 404). 노출 금지어를 적용한 뒤 상위 N 을 자른다.
    Route::get('analytics/popular-searches', [AnalyticsPopularSearchController::class, 'index'])
        ->middleware('throttle:60,1,analytics_popular_search')
        ->name('api.public.analytics.popular-searches');

    // 템플릿 라우트 정보 조회
    Route::prefix('templates')->group(function () use ($publicDataThrottle) {
        // 아래 dual* 매크로는 확장자 형태와 확장자 없는 형태를 동시에 등록한다.
        // 정적 최적화 블록(location ~* \.(js|css|json)$)이 있는 서버에서 동적 응답이
        // nginx 에 가로채이지 않도록 하기 위함. 상세: App\Support\Routing\DualExtensionRoute
        Route::dualSuffix('{identifier}/routes', 'json', [PublicTemplateController::class, 'getRoutes'])
            ->middleware($publicDataThrottle)
            ->name('api.public.templates.routes');

        // 템플릿 설정 파일 서빙 (error_config 등)
        Route::dualSuffix('{identifier}/config', 'json', [PublicTemplateController::class, 'serveConfig'])
            ->middleware($publicDataThrottle)
            ->name('api.public.templates.config');

        // 레이아웃 편집기 스펙 조회
        Route::get('{identifier}/editor-spec', [PublicTemplateController::class, 'serveEditorSpec'])
            ->middleware($publicDataThrottle)
            ->name('api.public.templates.editor_spec');

        // 레이아웃 편집기 스펙 묶음 조회 — 활성 모듈·플러그인 + 템플릿 editor-spec 을 한 요청으로.
        // 편집기가 확장마다 위 개별 엔드포인트를 부르던 것을 묶는다(개별 엔드포인트는 서드파티 호환용으로 유지).
        Route::get('{identifier}/editor-spec-bundle', [PublicTemplateController::class, 'serveEditorSpecBundle'])
            ->middleware($publicDataThrottle)
            ->name('api.public.templates.editor_spec_bundle');

        // 템플릿 정적 파일 서빙 (확장자 없는 형태는 ?file= 로 경로 수신)
        Route::dualAsset('assets/{identifier}', [PublicTemplateController::class, 'serveAsset'])
            ->name('api.public.templates.assets');

        // 컴포넌트 정의 파일 서빙
        Route::dualSuffix('{identifier}/components', 'json', [PublicTemplateController::class, 'serveComponents'])
            ->middleware($publicDataThrottle)
            ->name('api.public.templates.components');

        // 다국어 파일 서빙
        Route::dualSuffix('{identifier}/lang/{locale}', 'json', [PublicTemplateController::class, 'serveLanguage'])
            // 언어팩 설치 규칙(BCP 47)과 같은 형식 — fil·fil-PH·zh-Hant·es-419 (공개 #148)
            ->where('locale', LocaleTag::PATTERN_BODY)
            ->middleware($publicDataThrottle)
            ->name('api.public.templates.language');

        // 레이아웃 첨부 이미지 파일 서빙 — 발행된 배경 이미지는
        // 일반 방문자에게도 로드되어야 하므로 인증 불필요. 첨부는 비공개 디스크에 있어
        // 직접 URL 이 없으므로 본 라우트가 캐싱 헤더와 함께 스트림한다. serveFile 이
        // 첨부가 경로의 템플릿 소속인지 검증한다.
        Route::get('{identifier}/layout-attachments/{attachment}/file', [PublicTemplateController::class, 'serveFile'])
            ->where('attachment', '[0-9]+')
            ->name('api.public.templates.layout-attachment-file');
    });

    // 레이아웃 서빙 API (Optional Sanctum 인증 - 토큰 있으면 인증, 없으면 guest)
    Route::prefix('layouts')
        ->middleware(['optional.sanctum', $publicDataThrottle])
        ->group(function () {
            // 레이아웃 미리보기 서빙 (토큰 기반, 인증 불필요)
            // 주의: 일반 레이아웃 서빙보다 먼저 정의 (preview가 templateIdentifier로 매칭되는 것 방지)
            Route::dualSuffix('preview/{token}', 'json', [LayoutPreviewController::class, 'serve'])
                ->where('token', '[a-f0-9\-]{36}')
                ->name('api.public.layouts.preview.serve');

            // 주의: dualSuffix 는 확장자 형태를 먼저 등록한다. layoutName 정규식이 `.` 를
            // 포함해 greedy 하므로, 확장자 없는 형태가 먼저 등록되면 `.json` 요청까지 삼킨다.
            Route::dualSuffix('{templateIdentifier}/{layoutName}', 'json', [PublicLayoutController::class, 'serve'])
                ->where('layoutName', '[a-zA-Z0-9_/\.-]+')
                ->name('api.public.layouts.serve');
        });

    // 모듈 에셋 서빙 API
    Route::prefix('modules')->group(function () use ($publicDataThrottle) {
        // 활성 모듈 프론트엔드 IIFE/CSS 병합 번들 (개별 assets 라우트보다 위에 명시 등록)
        // 접미사가 js/css 를 구분하므로 제거 불가 — 세그먼트로 내린다 (bundle/js, bundle/css).
        Route::dualSuffixSegment('bundle', 'js', [PublicModuleController::class, 'serveBundleJs'])
            ->name('api.public.modules.bundle.js');
        Route::dualSuffixSegment('bundle', 'css', [PublicModuleController::class, 'serveBundleCss'])
            ->name('api.public.modules.bundle.css');

        Route::dualAsset('assets/{identifier}', [PublicModuleController::class, 'serveAsset'])
            ->name('api.public.modules.assets');

        // 레이아웃 편집기 스펙 조회
        Route::get('{identifier}/editor-spec', [PublicModuleController::class, 'serveEditorSpec'])
            ->middleware($publicDataThrottle)
            ->name('api.public.modules.editor_spec');

        // 컴포넌트 정의 파일 서빙 (module:build 산출물)
        Route::dualSuffix('{identifier}/components', 'json', [PublicModuleController::class, 'serveComponents'])
            ->middleware($publicDataThrottle)
            ->name('api.public.modules.components');
    });

    // 플러그인 에셋 서빙 API
    Route::prefix('plugins')->group(function () use ($publicDataThrottle) {
        // 활성 플러그인 프론트엔드 IIFE/CSS 병합 번들 (개별 assets 라우트보다 위에 명시 등록)
        Route::dualSuffixSegment('bundle', 'js', [PublicPluginController::class, 'serveBundleJs'])
            ->name('api.public.plugins.bundle.js');
        Route::dualSuffixSegment('bundle', 'css', [PublicPluginController::class, 'serveBundleCss'])
            ->name('api.public.plugins.bundle.css');

        Route::dualAsset('assets/{identifier}', [PublicPluginController::class, 'serveAsset'])
            ->name('api.public.plugins.assets');

        // 레이아웃 편집기 스펙 조회
        Route::get('{identifier}/editor-spec', [PublicPluginController::class, 'serveEditorSpec'])
            ->middleware($publicDataThrottle)
            ->name('api.public.plugins.editor_spec');

        // 컴포넌트 정의 파일 서빙 (plugin:build 산출물)
        Route::dualSuffix('{identifier}/components', 'json', [PublicPluginController::class, 'serveComponents'])
            ->middleware($publicDataThrottle)
            ->name('api.public.plugins.components');
    });

    // 사용자 공개 프로필 API
    // 게시글 관련 API는 게시판 모듈(sirsoft-board)에서 제공:
    // - GET /api/modules/sirsoft-board/users/{userId}/posts
    // - GET /api/modules/sirsoft-board/users/{userId}/posts/stats
    Route::prefix('users')->group(function () {
        // 보는 사람이 본인이면 비공개 프로필도 전부 보인다(7.2.2) — 토큰이 있으면 읽고 없어도 통과한다.
        Route::get('{user}/profile', [PublicProfileController::class, 'show'])
            ->middleware('optional.sanctum')
            ->name('api.public.users.profile');
    });

    // 활성 로케일 목록 — 언어팩 설치/활성화 직후 셀렉터 즉시 갱신용
    Route::get('locales/active', [PublicLocaleController::class, 'active'])
        ->name('api.public.locales.active');

    // 공개 설정 — G7 셸(window.G7Config)과 같은 값을 외부 화면(Next.js·HTML+jQuery·Blade)이 받는다.
    // 회원 토큰이 있으면 회원 맥락으로(로케일 등) 응답한다. 사용자 템플릿이 없어도 동작한다.
    Route::get('frontend-config', [PublicFrontendConfigController::class, 'show'])
        ->middleware(['optional.sanctum', $publicDataThrottle])
        ->name('api.public.frontend-config');

    // 확장 아이콘 서빙 — 미설치 번들 확장도 대상이라 DB 상태·인증을 보지 않는다.
    // 관리자 API 는 Bearer 토큰이라 <img src> 가 부를 수 없어 공개 lane 이다.
    // 응답은 <img> 전용(nosniff + SVG CSP). 규격 위반 아이콘은 404 → 화면은 유형 글리프.
    Route::get('extensions/{type}/{identifier}/icon', [PublicExtensionIconController::class, 'show'])
        ->where('type', 'module|plugin|template|language-pack')
        ->name('api.public.extensions.icon');

    // 자산 URL 모드 감지 프로브 — 정적 최적화 블록이 확장자 붙은 동적 응답을
    // 가로채는지 쌍으로 판정한다. 매크로 자기적용(확장자 형태 + 대조군).
    // DB 미접근·무인증·no-store. 상세: App\Http\Controllers\Api\Public\AssetProbeController
    Route::dualSuffix('system/asset-probe', 'js', [AssetProbeController::class, 'probe'])
        ->name('api.public.system.asset-probe');

    // 공개 스토리지(storage/app/public) 읽기 전용 서빙 (B-3) — public/storage 심볼릭
    // 링크를 만들 수 없는 호스팅의 대체 통로. 링크가 있으면 URL 생성기가 정적 경로
    // (/storage/...)를, 없으면 이 라우트를 자동 선택한다. 확장자로 끝나는 와일드카드
    // 자산 라우트이므로 dualAsset 이중 등록 의무 (R33).
    Route::dualAsset('system/public-storage', [PublicStorageController::class, 'serve'])
        ->name('api.public.system.public-storage');

    // 웹 크론 — 서버 크론을 걸 수 없는 호스팅의 예약 작업 진입점 (A-5).
    // 호스팅 제어판의 URL 호출형 예약 실행이나 외부 크론 서비스가 이 주소를 부른다.
    // 인증은 전용 호출 번호(상수 시간 비교) + 선택적 IP 제한이며, 통과하면 실행 건수와
    // 무관하게 언제나 200 이다 — 외부 서비스는 비-200 을 장애로 보고 알림을 쏟는다.
    // 주소가 정적 확장자로 끝나지 않으므로 이중 등록 헬퍼는 쓰지 않는다.
    Route::get('system/cron/run', [WebCronController::class, 'run'])
        ->name('api.public.system.cron.run');
});

// 브로드캐스팅 인증 (Sanctum 토큰 사용)
// allow.pending_required_fields: 추가 정보 입력 요구 관문 통과 표식 — 채널 인증은 사용자 콘텐츠 쓰기가 아닌 기술 요청이다
Route::middleware(['auth:sanctum', 'allow.pending_required_fields'])->post('broadcasting/auth', function (Request $request) {
    // 웹소켓 사용 OFF 시 채널 인증 거부 (전 계층 SSoT — 공개#50).
    // 변경 1(reverb.key 무력화)을 우회한 직접 연결 시도까지 차단한다.
    // broadcasting.default 는 applyWebsocketConfig 와 동일 SSoT.
    if (config('broadcasting.default') === 'null') {
        abort(403);
    }

    // 채널 인가 콜백(코어·활성 확장)은 부팅이 아니라 여기서 한 번 등록한다
    app(BroadcastChannelRegistrar::class)->ensureRegistered();

    return Broadcast::auth($request);
})->name('api.broadcasting.auth');

// 본인인증 (IdentityVerification) 공개 엔드포인트
// challenge 라우트 파라미터를 IdentityVerificationLog 모델로 자동 resolve — PermissionMiddleware 의 owner_key='user_id' scope 매칭 표준 메커니즘 활용
Route::model('challenge', IdentityVerificationLog::class);
// allow.inactive_user: 공통 회원 상태 관문(EnsureActiveUser) 통과 표식 — 가입 후 인증 대기 회원이 본인인증을 마쳐 활성화하는 경로다
// allow.pending_required_fields: 추가 정보 입력 요구 관문 통과 표식 — 추가 정보 입력 중에도 본인인증은 열어 둔다
Route::prefix('identity')->middleware(['allow.inactive_user', 'allow.pending_required_fields'])->group(function () {
    Route::get('providers', [IdentityVerificationController::class, 'providers'])
        ->name('api.identity.providers.index');

    Route::get('purposes', [IdentityVerificationController::class, 'purposes'])
        ->name('api.identity.purposes.index');

    Route::get('policies/resolve', [IdentityVerificationController::class, 'resolvePolicy'])
        ->middleware('optional.sanctum')
        ->name('api.identity.policies.resolve');

    // Challenge 요청 / 검증 / 취소는 로그인 상태와 비로그인 상태(Mode B 가입) 모두 허용 — guest 역할에 IDV 권한 부여
    // verify/cancel 은 로그인 사용자에 한해 PermissionMiddleware 의 scope=self 가드가 challenge.user_id 일치 여부 자동 검증
    // request 한도는 정상 회원가입 흐름(모달 만료 후 재전송 / 같은 NAT IP 게스트 다회 가입 시도)을 차단하지 않도록
    // verify(10) 보다 넉넉히 두고 cancel/show(30) 와 동일 수준 적용.
    // throttle 의 세 번째 인자(접두사)는 필수다 — 접두사 없는 `throttle:N,1` 은 비로그인 키를 `sha1(domain|ip)`
    // 하나로 만들어 경로와 무관하게 **모든** 접두사 없는 throttle 라우트와 횟수를 공유한다(`api/user/*` 600/분 등).
    // 그래서 화면 로드가 올린 횟수가 verify(10)의 상한을 앞질러 넘겨 인증번호 확인이 429 로 막혔다
    // (2단계 인증 E2E 직렬 실행에서 403 대신 429 로 재현). 라우트마다 자기 접두사를 둬 각자 자기 횟수만 센다 —
    // 회귀 가드: tests/Feature/Identity/IdentityVerifyThrottleIsolationTest.php
    Route::middleware(['throttle:30,1,identity_request', 'optional.sanctum', 'permission:user,core.identity.request'])
        ->post('challenges', [IdentityVerificationController::class, 'request'])
        ->name('api.identity.challenges.request');

    Route::middleware(['throttle:10,1,identity_verify', 'optional.sanctum', 'permission:user,core.identity.verify'])
        ->post('challenges/{challenge}/verify', [IdentityVerificationController::class, 'verify'])
        ->name('api.identity.challenges.verify');

    // 링크 방식 확인 결과 받아 가기 — 시작 화면이 링크를 연 쪽의 확인을 2~3초 간격으로 묻는다. 비밀값이 자격이다.
    Route::middleware(['throttle:60,1,identity_claim', 'optional.sanctum', 'permission:user,core.identity.verify'])
        ->post('challenges/{challenge}/claim', [IdentityVerificationController::class, 'claim'])
        ->name('api.identity.challenges.claim');

    Route::middleware(['throttle:30,1,identity_cancel', 'optional.sanctum', 'permission:user,core.identity.cancel'])
        ->post('challenges/{challenge}/cancel', [IdentityVerificationController::class, 'cancel'])
        ->name('api.identity.challenges.cancel');

    // 본인인증 채움값 — 확인을 마친 토큰이 가리키는 인증 값(이름, 휴대폰, 생년월일, 성별)과 그 값으로 채울 회원 항목
    Route::middleware(['throttle:30,1,identity_claims', 'optional.sanctum'])
        ->post('claims', [IdentityVerificationController::class, 'claims'])
        ->name('api.identity.claims');

    // 비동기 검증 인프라 (engine-v1.46.0+) — Stripe Identity / 토스인증 push / 외부 redirect 콜백 지원
    // 폴링 엔드포인트는 권한 가드 없음 (공개 안전 필드만 노출 — Service::getStatus 참조)
    Route::middleware(['throttle:30,1,identity_show', 'optional.sanctum'])
        ->get('challenges/{challenge}', [IdentityVerificationController::class, 'show'])
        ->name('api.identity.challenges.show');

    Route::middleware(['throttle:30,1,identity_callback', 'optional.sanctum'])
        ->post('callback/{providerId}', [IdentityVerificationController::class, 'callback'])
        ->name('api.identity.callback');
});

// 인증 관련 라우트 (인증 불필요 - 공개 API)
// start.api.session: 로그인 시 세션 생성 (/dev 대시보드 인증용)
// throttle:auth-login: per-IP brute-force 백업 방어 (보안 환경설정의 per-account 잠금과 2중 방어)
Route::prefix('auth')->group(function () {
    // 로그인 라우트 (세션 생성 필요)
    Route::middleware(['throttle:auth-login', 'start.api.session'])->group(function () {
        Route::post('login', [UserAuthController::class, 'login'])->name('api.auth.login');
        // 2단계 인증 확인 — 비밀번호 단계가 돌려준 challenge 로만 로그인이 완료된다.
        // 로그인과 같은 제한을 적용해 코드 대입 시도를 함께 억제한다.
        Route::post('login/two-factor', [UserAuthController::class, 'verifyTwoFactor'])
            ->name('api.auth.login.two-factor');
        // 인증번호 재발송 — 기존 challenge 를 취소하고 새로 발행한다.
        Route::post('login/two-factor/resend', [UserAuthController::class, 'resendTwoFactor'])
            ->name('api.auth.login.two-factor.resend');
        // 비밀번호 변경 단계 — 만료·관리자 지정 비밀번호는 로그인이 돌려준 변경 단계 식별자와 새 비밀번호로만
        // 로그인이 완료된다(연기는 '다음에 변경 허용' 모드의 만료만). 로그인과 같은 제한을 적용한다.
        Route::post('login/password-change', [UserAuthController::class, 'completePasswordChange'])
            ->name('api.auth.login.password-change');
        Route::post('login/password-change/postpone', [UserAuthController::class, 'postponePasswordChange'])
            ->name('api.auth.login.password-change.postpone');
        // 로그인 인계 — 외부 인증(소셜 로그인 등)이 본인 확인을 마친 회원에 대해 발급한 일회용 코드를 교환한다.
        // 응답은 `login` 과 같은 모양(인증 완료·2단계 인증·비밀번호 변경)이고, 로그인과 같은 제한을 적용한다.
        Route::post('login/handoff', [UserAuthController::class, 'loginHandoff'])
            ->name('api.auth.login.handoff');
    });

    // 로그인 진입 판정 — 이메일 칸을 벗어날 때 그 식별자의 로그인 수단(비밀번호 / 외부 수단)을 묻는다.
    // 응답은 회원 유무와 무관하게 같은 모양이고(확장이 도메인으로만 답한다), 로그인과 같은 제한을 적용한다.
    // 세션을 열지 않는다(관리자 경로도 같다) — 로그인과 거의 동시에 나가는 요청이라, 로그인 전 세션 쿠키를 실은 이 응답이
    // 로그인 응답보다 늦게 도착하면 로그인이 심은 세션 쿠키를 덮어 개발자 화면이 비회원으로 보인다.
    Route::post('login/discover', [UserAuthController::class, 'discover'])
        ->middleware('throttle:auth-login')
        ->name('api.auth.login.discover');

    // 공개 인증 라우트 (세션 불필요)
    // IDV 정책은 bootstrap/app.php 의 자동 매핑 미들웨어가 라우트 이름 기반으로 enforce.
    // 정책 DB 토글만으로 즉시 효과 — 라우트 코드 수정 불필요. 외부 모듈/플러그인이 자기 정책 키를
    // 강제하고 싶을 때만 ->middleware('identity.policy:KEY') 를 명시 사용.
    // 가입 화면이 그릴 회원 항목(운영자 설정 반영)과 정의 버전 — 비로그인 화면이 부른다
    Route::get('register/fields', [UserAuthController::class, 'registerFields'])->name('api.auth.register.fields');
    // 요청 제한(같은 IP·분당, 보안 환경설정): 가입 / 비밀번호 찾기 / 재설정·토큰 확인은 서로 따로 센다.
    // 가입도 세션을 연다 — 가입 직후 개발자 화면(custom)에서 로그인으로 보이도록 세션에 로그인·토큰 짝을 남긴다
    Route::post('register', [UserAuthController::class, 'register'])
        ->middleware('throttle:auth-register')
        ->middleware('start.api.session')
        ->name('api.auth.register');
    // 가입·정보 수정 화면의 실시간 중복 확인(7.2.2) — 토큰이 있으면 본인 값을 뺀다(선택 인증). 같은 IP 분당 보안 설정값만큼
    Route::post('availability', [AvailabilityController::class, 'check'])
        ->middleware(['throttle:auth-register-check', 'optional.sanctum'])
        ->name('api.auth.availability');
    Route::post('forgot-password', [UserAuthController::class, 'forgotPassword'])
        ->middleware('throttle:auth-password-reset')
        ->name('api.auth.forgot-password');
    Route::post('reset-password', [UserAuthController::class, 'resetPassword'])
        ->middleware('throttle:auth-password-reset-verify')
        ->name('api.auth.reset-password');
    Route::post('validate-reset-token', [UserAuthController::class, 'validateResetToken'])
        ->middleware('throttle:auth-password-reset-verify')
        ->name('api.auth.validate-reset-token');

    // 일반 사용자 인증 (인증 필요 - 공용 경로)
    // 본인 정보 조회(헤더·라우트 인증 판정이 부른다)는 비활성 상태 회원이라도 역할의 내 정보 조회 권한으로 허용한다
    // — 마이페이지가 계정 상태 배지·안내를 그릴 수 있어야 한다(결정 2026-10-07). 쓰기는 상태로 막는다.
    Route::get('user', [UserAuthController::class, 'user'])
        ->middleware(['auth:sanctum', 'check.user_status:core.profile.read'])
        ->name('api.auth.user');
    Route::middleware(['auth:sanctum', 'check.user_status'])->group(function () {
        Route::post('logout', [UserAuthController::class, 'logout'])->middleware(['start.api.session', 'allow.pending_required_fields'])->name('api.auth.logout');
    });

    // 관리자 인증 (로그인: 세션 생성 필요 + per-IP throttle)
    Route::prefix('admin')->group(function () {
        Route::post('login', [AdminAuthController::class, 'login'])
            ->middleware(['throttle:auth-login', 'start.api.session'])
            ->name('api.auth.admin.login');
        // 관리자 2단계 인증 확인·재발송 — 사용자 경로와 같은 제한을 적용한다.
        Route::post('login/two-factor', [AdminAuthController::class, 'verifyTwoFactor'])
            ->middleware(['throttle:auth-login', 'start.api.session'])
            ->name('api.auth.admin.login.two-factor');
        Route::post('login/two-factor/resend', [AdminAuthController::class, 'resendTwoFactor'])
            ->middleware(['throttle:auth-login', 'start.api.session'])
            ->name('api.auth.admin.login.two-factor.resend');
        // 관리자 비밀번호 변경 단계 — 사용자 경로와 같은 제한. 식별자는 발급 경로에 묶여 교차 사용이 422 다.
        Route::post('login/password-change', [AdminAuthController::class, 'completePasswordChange'])
            ->middleware(['throttle:auth-login', 'start.api.session'])
            ->name('api.auth.admin.login.password-change');
        Route::post('login/password-change/postpone', [AdminAuthController::class, 'postponePasswordChange'])
            ->middleware(['throttle:auth-login', 'start.api.session'])
            ->name('api.auth.admin.login.password-change.postpone');
        // 관리자 로그인 인계 — 외부 인증이 관리자 경로로 발급한 일회용 코드를 교환한다. 사용자 인계와 같은 제한·세션.
        Route::post('login/handoff', [AdminAuthController::class, 'loginHandoff'])
            ->middleware(['throttle:auth-login', 'start.api.session'])
            ->name('api.auth.admin.login.handoff');
        // 관리자 로그인 진입 판정 — 사용자 경로와 같은 응답 모양, 같은 이유로 세션을 열지 않는다
        Route::post('login/discover', [AdminAuthController::class, 'discover'])
            ->middleware('throttle:auth-login')
            ->name('api.auth.admin.login.discover');
    });
});

// 사용자 API (권한 기반 인증, 속도 제한 적용)
// optional.sanctum: Bearer 토큰이 있으면 인증, 없으면 guest로 통과
Route::prefix('user')->middleware(['optional.sanctum', 'check.user_status', 'throttle:'.config('auth.throttle.user'), RefreshTokenExpiration::class])->group(function () {
    // 사용자 인증 — 로그인한 본인의 토큰 갱신·조회·로그아웃이라 로그인만 요구한다(auth:sanctum). 공용 경로 `/api/auth/user`·`/api/auth/logout`,
    // 관리자 경로 `/api/admin/auth/*` 와 같은 보호다. 예전에는 역할 권한(core.auth.refresh·user·logout)을 요구했지만 그 권한은 코어가 선언한 적이
    // 없어 어떤 회원도 가질 수 없었다 — 갱신이 늘 403 이었다. 회원이 하지 못하게 막을 행위도 아니다.
    Route::prefix('auth')->middleware('auth:sanctum')->group(function () {
        Route::post('logout', [UserAuthController::class, 'logout'])
            ->middleware(['start.api.session', 'allow.pending_required_fields'])
            ->name('api.user.auth.logout');
        Route::post('logout-all-devices', [UserAuthController::class, 'logoutFromAllDevices'])
            ->middleware('allow.pending_required_fields')
            ->name('api.user.auth.logout-all-devices');
        Route::get('user', [UserAuthController::class, 'user'])
            ->name('api.user.auth.user');
        // 갱신도 세션을 연다 — 세션의 개발자 화면 짝 토큰을 새 토큰으로 바꾼다
        Route::post('refresh', [UserAuthController::class, 'refresh'])
            ->middleware(['start.api.session', 'allow.pending_required_fields'])
            ->name('api.user.auth.refresh');
    });

    // 사용자 알림 — 읽음, 삭제는 자기 알림 상태만 바꾸므로 추가 정보 입력 요구 관문을 통과시킨다
    Route::prefix('notifications')->middleware('allow.pending_required_fields')->group(function () {
        Route::get('/', [UserNotificationController::class, 'index'])
            ->middleware('permission:user,core.user-notifications.read')
            ->name('api.user.notifications.index');
        Route::get('unread-count', [UserNotificationController::class, 'unreadCount'])
            ->middleware('permission:user,core.user-notifications.read')
            ->name('api.user.notifications.unread-count');
        Route::patch('{notification}/read', [UserNotificationController::class, 'markAsRead'])
            ->middleware('permission:user,core.user-notifications.update')
            ->name('api.user.notifications.read');
        Route::post('read-batch', [UserNotificationController::class, 'markBatchAsRead'])
            ->middleware('permission:user,core.user-notifications.update')
            ->name('api.user.notifications.read-batch');
        Route::post('read-all', [UserNotificationController::class, 'markAllAsRead'])
            ->middleware('permission:user,core.user-notifications.update')
            ->name('api.user.notifications.read-all');
        Route::delete('all', [UserNotificationController::class, 'destroyAll'])
            ->middleware('permission:user,core.user-notifications.delete')
            ->name('api.user.notifications.destroy-all');
        Route::delete('{notification}', [UserNotificationController::class, 'destroy'])
            ->middleware('permission:user,core.user-notifications.delete')
            ->name('api.user.notifications.destroy');
    });

    // 사용자 프로필
    Route::prefix('profile')->group(function () {
        Route::get('/', [UserProfileController::class, 'show'])
            ->middleware('permission:user,core.profile.read')
            ->name('api.user.profile.show');
        Route::put('/', [UserProfileController::class, 'update'])
            ->middleware(['permission:user,core.profile.update', 'allow.pending_required_fields'])
            ->name('api.user.profile.update');
        Route::post('update-language', [UserProfileController::class, 'updateLanguage'])
            ->middleware('allow.pending_required_fields')
            ->name('api.user.profile.update-language');
        Route::get('activity-log', [UserProfileController::class, 'activityLog'])
            ->middleware('permission:user,core.profile.read')
            ->name('api.user.profile.activity-log');
    });
});

// 마이페이지 API (/api/me) - 프로필 관리용 단축 엔드포인트
// 본인 정보 조회만 비활성 상태 회원에게도 역할의 내 정보 조회 권한(core.profile.read)으로 연다 — 계정 상태 배지·안내를
// 마이페이지에 그리기 위함(결정 2026-10-07). 미들웨어 순서는 아래 묶음과 같게 둔다.
Route::get('me', [UserProfileController::class, 'show'])
    ->middleware(['auth:sanctum', 'check.user_status:core.profile.read', 'throttle:'.config('auth.throttle.user'), RefreshTokenExpiration::class])
    ->name('api.me.show');
// allow.pending_required_fields: 추가 정보 입력 요구 관문 통과 표식 — 내 정보, 추가 정보 저장, 비밀번호, 재확인, 탈퇴는 미입력 회원에게도 연다
Route::prefix('me')->middleware(['auth:sanctum', 'check.user_status', 'throttle:'.config('auth.throttle.user'), RefreshTokenExpiration::class, 'allow.pending_required_fields'])->group(function () {
    // 내 정보 수정·보기 화면이 그릴 회원 항목(운영자 설정, 잠금 반영)
    Route::get('fields', [UserProfileController::class, 'fields'])->name('api.me.fields');
    // 본인의 파일·이미지 항목 — 폼 저장과 따로 바로 올리고 지운다
    Route::post('fields/{key}/file', [UserProfileFieldFileController::class, 'store'])->where('key', '[a-z][a-z0-9_]{1,49}')->name('api.me.fields.file.store');
    Route::delete('fields/{key}/file', [UserProfileFieldFileController::class, 'destroy'])->where('key', '[a-z][a-z0-9_]{1,49}')->name('api.me.fields.file.destroy');
    Route::put('/', [UserProfileController::class, 'update'])->name('api.me.update');
    // 추가 정보 입력 화면의 저장 — 비어 있던 필수 항목만 받는다. 재확인을 요구하지 않는다
    Route::put('required-fields', [UserProfileController::class, 'completeRequiredFields'])->name('api.me.required-fields.update');
    Route::delete('/', [UserProfileController::class, 'destroy'])->name('api.me.destroy');
    // 프로필 이미지 올리기는 역할 권한으로 막는다(7.2.2). 지우기는 권한 없이 연다 — 권한을 뺀 회원도 자기 이미지는 지운다.
    Route::post('avatar', [UserProfileController::class, 'uploadAvatar'])
        ->middleware('permission:user,core.profile.avatar.upload')
        ->name('api.me.avatar.upload');
    Route::delete('avatar', [UserProfileController::class, 'deleteAvatar'])->name('api.me.avatar.delete');
    Route::post('verify-password', [UserProfileController::class, 'verifyPassword'])->name('api.me.verify-password');
    Route::put('password', [UserProfileController::class, 'changePassword'])->name('api.me.password');

    // 내 최근 검색어 (7.1.5) — 본인 전용이라 새 권한 없음. 범위(scope)는 코어·활성 확장 선언만 받는다.
    Route::get('search-history', [SearchHistoryController::class, 'index'])->name('api.me.search-history.index');
    Route::post('search-history', [SearchHistoryController::class, 'store'])->name('api.me.search-history.store');
    Route::post('search-history/merge', [SearchHistoryController::class, 'merge'])->name('api.me.search-history.merge');
    Route::put('search-history/settings', [SearchHistoryController::class, 'updateSettings'])->name('api.me.search-history.settings');
    Route::delete('search-history', [SearchHistoryController::class, 'destroyAll'])->name('api.me.search-history.destroy-all');
    Route::delete('search-history/{id}', [SearchHistoryController::class, 'destroy'])->whereNumber('id')->name('api.me.search-history.destroy');
});

// 첨부파일 다운로드 (공개 - 권한 정책에 따라 접근 제어)
Route::get('attachment/{hash}', [PublicAttachmentController::class, 'download'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->name('api.attachment.download');

// 업로드한 파비콘 (공개) — 파비콘 컬렉션 첨부만 이미지로 내보낸다(그 밖은 404). 다운로드 경로와 같은 해시 형식.
Route::get('favicon/{hash}', [PublicFaviconController::class, 'show'])
    ->where('hash', '[a-zA-Z0-9]{12}')
    ->name('api.favicon.show');

// 통합 검색 API (공개 — Bearer 토큰이 있으면 회원으로 해석해 게시판별 열람 권한을
// 검색 결과·available_boards 에 반영한다. 미들웨어가 없으면 $request->user() 가
// 항상 null 이라 인증 회원도 guest 수준으로 필터된다.)
Route::get('search', [PublicSearchController::class, 'search'])->middleware('optional.sanctum')->name('api.search');

// 관리자 API (인증 + 관리자 권한 필요, 속도 제한 적용)
Route::prefix('admin')->middleware(['auth:sanctum', 'check.user_status', 'admin', 'throttle:'.config('auth.throttle.admin')])->group(function () {
    // 관리자 인증
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AdminAuthController::class, 'logout'])->middleware('start.api.session')->name('api.admin.auth.logout');
        Route::get('user', [AdminAuthController::class, 'user'])->name('api.admin.auth.user');
        Route::post('refresh', [AdminAuthController::class, 'refresh'])->middleware('start.api.session')->name('api.admin.auth.refresh');
    });

    // IDV 관리자 라우트 (identity 정책/로그/프로바이더)
    Route::prefix('identity')->group(function () {
        Route::get('providers', [AdminIdentityProviderController::class, 'index'])
            ->middleware('permission:admin,core.admin.identity.providers.read')
            ->name('api.admin.identity.providers.index');

        Route::get('logs', [AdminIdentityLogController::class, 'index'])
            ->middleware('permission:admin,core.admin.identity.logs.read')
            ->name('api.admin.identity.logs.index');

        Route::post('logs/purge', [AdminIdentityLogController::class, 'purge'])
            ->middleware('permission:admin,core.admin.identity.logs.purge')
            ->name('api.admin.identity.logs.purge');

        // 「사용자 지정」 범위의 확장 지점 목록 (7.2.1) — 정책 목록과 같은 권한
        Route::get('checkpoints', [AdminIdentityPolicyController::class, 'checkpoints'])
            ->middleware('permission:admin,core.admin.identity.policies.read')
            ->name('api.admin.identity.checkpoints.index');

        Route::prefix('policies')->group(function () {
            Route::get('/', [AdminIdentityPolicyController::class, 'index'])
                ->middleware('permission:admin,core.admin.identity.policies.read')
                ->name('api.admin.identity.policies.index');
            Route::post('/', [AdminIdentityPolicyController::class, 'store'])
                ->middleware('permission:admin,core.admin.identity.policies.update')
                ->name('api.admin.identity.policies.store');
            Route::put('{id}', [AdminIdentityPolicyController::class, 'update'])
                ->whereNumber('id')
                ->middleware('permission:admin,core.admin.identity.policies.update')
                ->name('api.admin.identity.policies.update');
            Route::delete('{id}', [AdminIdentityPolicyController::class, 'destroy'])
                ->whereNumber('id')
                ->middleware('permission:admin,core.admin.identity.policies.update')
                ->name('api.admin.identity.policies.destroy');
            Route::post('{id}/reset-field', [AdminIdentityPolicyController::class, 'resetField'])
                ->whereNumber('id')
                ->middleware('permission:admin,core.admin.identity.policies.update')
                ->name('api.admin.identity.policies.reset-field');
        });

    });

    // 관리자 알림
    Route::prefix('notifications')->group(function () {
        Route::get('/', [AdminNotificationController::class, 'index'])
            ->middleware('permission:admin,core.notifications.read')
            ->name('api.admin.notifications.index');
        Route::get('unread-count', [AdminNotificationController::class, 'unreadCount'])
            ->middleware('permission:admin,core.notifications.read')
            ->name('api.admin.notifications.unread-count');
        Route::post('read-batch', [AdminNotificationController::class, 'markBatchAsRead'])
            ->middleware('permission:admin,core.notifications.update')
            ->name('api.admin.notifications.read-batch');
        Route::post('read-all', [AdminNotificationController::class, 'markAllAsRead'])
            ->middleware('permission:admin,core.notifications.update')
            ->name('api.admin.notifications.read-all');
        Route::patch('{notification}/read', [AdminNotificationController::class, 'markAsRead'])
            ->middleware('permission:admin,core.notifications.update')
            ->name('api.admin.notifications.read');
        Route::delete('all', [AdminNotificationController::class, 'destroyAll'])
            ->middleware('permission:admin,core.notifications.delete')
            ->name('api.admin.notifications.destroy-all');
        Route::delete('{notification}', [AdminNotificationController::class, 'destroy'])
            ->middleware('permission:admin,core.notifications.delete')
            ->name('api.admin.notifications.destroy');
    });

    // 대시보드 API
    Route::prefix('dashboard')->group(function () {
        Route::get('stats', [AdminDashboardController::class, 'stats'])
            ->middleware('permission:admin,core.dashboard.read')
            ->name('api.admin.dashboard.stats');
        // 회원 현황 그래프 — 회원 수를 다루므로 대시보드 권한에 더해 회원 조회 권한을 요구한다(목록과 같은 스코프).
        Route::get('user-graph', [AdminDashboardController::class, 'userGraph'])
            ->middleware('permission:admin,core.dashboard.read')
            ->middleware('permission:admin,core.users.read')
            ->name('api.admin.dashboard.user-graph');
        Route::get('resources', [AdminDashboardController::class, 'resources'])
            ->middleware('permission:admin,core.dashboard.resources')
            ->name('api.admin.dashboard.resources');
        Route::get('activities', [AdminDashboardController::class, 'activities'])
            ->middleware('permission:admin,core.dashboard.activities')
            ->name('api.admin.dashboard.activities');
        Route::get('alerts', [AdminDashboardController::class, 'alerts'])
            ->middleware('permission:admin,core.dashboard.alerts')
            ->name('api.admin.dashboard.alerts');
        Route::get('recent-notifications', [AdminDashboardController::class, 'recentNotifications'])
            ->middleware('permission:admin,core.notification-logs.read')
            ->name('api.admin.dashboard.recent-notifications');
    });

    // 코어 라이선스
    Route::get('license', [AdminLicenseController::class, 'core'])->name('api.admin.license');
    Route::get('changelog', [AdminLicenseController::class, 'changelog'])->name('api.admin.changelog');

    // 현재 사용자 정보 업데이트
    Route::patch('users/me/language', [AdminUserController::class, 'updateMyLanguage'])->name('api.admin.users.me.language');

    // 언어팩 관리
    Route::prefix('language-packs')->group(function () {
        Route::get('/', [AdminLanguagePackController::class, 'index'])
            ->middleware('permission:admin,core.language_packs.read')
            ->name('api.admin.language-packs.index');
        Route::post('check-updates', [AdminLanguagePackController::class, 'checkUpdates'])
            ->middleware('permission:admin,core.language_packs.update')
            ->name('api.admin.language-packs.check-updates');
        Route::post('refresh-cache', [AdminLanguagePackController::class, 'refreshCache'])
            ->middleware('permission:admin,core.language_packs.manage')
            ->name('api.admin.language-packs.refresh-cache');
        Route::post('manifest-preview', [AdminLanguagePackController::class, 'manifestPreview'])
            ->middleware('permission:admin,core.language_packs.install')
            ->name('api.admin.language-packs.manifest-preview');
        Route::post('install-from-file', [AdminLanguagePackController::class, 'installFromFile'])
            ->middleware('permission:admin,core.language_packs.install')
            ->middleware('deny.stage')->name('api.admin.language-packs.install-from-file');
        Route::post('install-from-github', [AdminLanguagePackController::class, 'installFromGithub'])
            ->middleware('permission:admin,core.language_packs.install')
            ->middleware('deny.stage')->name('api.admin.language-packs.install-from-github');
        Route::post('install-from-url', [AdminLanguagePackController::class, 'installFromUrl'])
            ->middleware('permission:admin,core.language_packs.install')
            ->middleware('deny.stage')->name('api.admin.language-packs.install-from-url');
        Route::post('install-from-bundled', [AdminLanguagePackController::class, 'installFromBundled'])
            ->middleware('permission:admin,core.language_packs.install')
            ->middleware('deny.stage')->name('api.admin.language-packs.install-from-bundled');
        // 요구사항 7: 호스트 확장 재활성화 시 cascade 비활성화됐던 언어팩 일괄 활성화
        Route::post('bulk-activate', [AdminLanguagePackController::class, 'bulkActivate'])
            ->middleware('permission:admin,core.language_packs.manage')
            ->middleware('deny.stage')->name('api.admin.language-packs.bulk-activate');
        // 미설치 번들 행은 DB id 가 없으므로 정수/문자열(번들 식별자) 모두 수용
        Route::get('{id}', [AdminLanguagePackController::class, 'show'])
            ->where('id', '[A-Za-z0-9_\-]+')
            ->middleware('permission:admin,core.language_packs.read')
            ->name('api.admin.language-packs.show');
        Route::get('{id}/changelog', [AdminLanguagePackController::class, 'changelog'])
            ->where('id', '[A-Za-z0-9_\-]+')
            ->middleware('permission:admin,core.language_packs.read')
            ->name('api.admin.language-packs.changelog');
        Route::post('{id}/activate', [AdminLanguagePackController::class, 'activate'])
            ->whereNumber('id')
            ->middleware('permission:admin,core.language_packs.manage')
            ->middleware('deny.stage')->name('api.admin.language-packs.activate');
        Route::post('{id}/deactivate', [AdminLanguagePackController::class, 'deactivate'])
            ->whereNumber('id')
            ->middleware('permission:admin,core.language_packs.manage')
            ->middleware('deny.stage')->name('api.admin.language-packs.deactivate');
        Route::post('{id}/update', [AdminLanguagePackController::class, 'performUpdate'])
            ->whereNumber('id')
            ->middleware('permission:admin,core.language_packs.update')
            ->middleware('deny.stage')->name('api.admin.language-packs.update');
        Route::delete('{id}', [AdminLanguagePackController::class, 'uninstall'])
            ->whereNumber('id')
            ->middleware('permission:admin,core.language_packs.manage')
            ->middleware('deny.stage')->name('api.admin.language-packs.uninstall');
    });

    // 모듈 관리
    Route::prefix('modules')->group(function () {
        Route::get('/', [AdminModuleController::class, 'index'])->middleware('permission:admin,core.modules.read|core.menus.read,false')->name('api.admin.modules.index');
        Route::get('installed', [AdminModuleController::class, 'installed'])->name('api.admin.modules.installed');
        Route::get('uninstalled', [AdminModuleController::class, 'uninstalled'])->middleware('permission:admin,core.modules.read')->name('api.admin.modules.uninstalled');
        Route::get('{moduleName}', [AdminModuleController::class, 'show'])->middleware('permission:admin,core.modules.read')->name('api.admin.modules.show');
        Route::get('{identifier}/dependent-templates', [AdminModuleController::class, 'dependentTemplates'])->middleware('permission:admin,core.modules.read')->name('api.admin.modules.dependent-templates');
        Route::get('{identifier}/changelog', [AdminModuleController::class, 'changelog'])->middleware('permission:admin,core.modules.read')->name('api.admin.modules.changelog');
        Route::get('{identifier}/license', [AdminModuleController::class, 'license'])->middleware('permission:admin,core.modules.read')->name('api.admin.modules.license');
        Route::get('{moduleName}/uninstall-info', [AdminModuleController::class, 'uninstallInfo'])->middleware('permission:admin,core.modules.uninstall')->name('api.admin.modules.uninstall-info');
        Route::get('{moduleName}/install-preview', [AdminModuleController::class, 'installPreview'])->middleware('permission:admin,core.modules.install')->name('api.admin.modules.install-preview');
        Route::post('install', [AdminModuleController::class, 'install'])->middleware('permission:admin,core.modules.install')->middleware('deny.stage')->name('api.admin.modules.install');
        Route::post('install-from-file', [AdminModuleController::class, 'installFromFile'])->middleware('permission:admin,core.modules.install')->middleware('deny.stage')->name('api.admin.modules.install-from-file');
        Route::post('manifest-preview', [AdminModuleController::class, 'manifestPreview'])->middleware('permission:admin,core.modules.install')->name('api.admin.modules.manifest-preview');
        Route::post('install-from-github', [AdminModuleController::class, 'installFromGithub'])->middleware('permission:admin,core.modules.install')->middleware('deny.stage')->name('api.admin.modules.install-from-github');
        Route::post('activate', [AdminModuleController::class, 'activate'])->middleware('permission:admin,core.modules.activate')->middleware('deny.stage')->name('api.admin.modules.activate');
        Route::post('deactivate', [AdminModuleController::class, 'deactivate'])->middleware('permission:admin,core.modules.activate')->middleware('deny.stage')->name('api.admin.modules.deactivate');
        Route::post('check-updates', [AdminModuleController::class, 'checkUpdates'])->middleware('permission:admin,core.modules.install')->name('api.admin.modules.check-updates');
        // 수동 ZIP 대기 폴더 목록 — 업데이트 창 「고급」의 ZIP 선택지(7.2.1 출시 전)
        Route::get('update-sources/manual-zip', [AdminModuleController::class, 'manualZipSources'])->middleware('permission:admin,core.modules.install')->name('api.admin.modules.update-sources.manual-zip');
        Route::get('{moduleName}/check-modified-layouts', [AdminModuleController::class, 'checkModifiedLayouts'])->middleware('permission:admin,core.modules.read')->name('api.admin.modules.check-modified-layouts');
        Route::post('{moduleName}/update', [AdminModuleController::class, 'performUpdate'])->middleware('permission:admin,core.modules.install')->middleware('deny.stage')->name('api.admin.modules.update');
        Route::post('{moduleName}/update/preview', [AdminModuleController::class, 'performUpdatePreview'])->middleware('permission:admin,core.modules.install')->middleware('deny.stage')->name('api.admin.modules.update.preview');
        Route::post('refresh-layouts', [AdminModuleController::class, 'refreshLayouts'])->middleware('permission:admin,core.modules.activate')->name('api.admin.modules.refresh-layouts');
        Route::post('refresh-layouts/preview', [AdminModuleController::class, 'refreshLayoutsPreview'])->middleware('permission:admin,core.modules.activate')->name('api.admin.modules.refresh-layouts.preview');
        Route::delete('uninstall', [AdminModuleController::class, 'uninstall'])->middleware('permission:admin,core.modules.uninstall')->middleware('deny.stage')->name('api.admin.modules.uninstall');
    });

    // 플러그인 관리
    Route::prefix('plugins')->group(function () {
        Route::get('/', [AdminPluginController::class, 'index'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.index');
        Route::get('installed', [AdminPluginController::class, 'installed'])->name('api.admin.plugins.installed');
        Route::get('{pluginName}', [AdminPluginController::class, 'show'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.show');
        Route::get('{identifier}/dependent-templates', [AdminPluginController::class, 'dependentTemplates'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.dependent-templates');
        Route::get('{identifier}/changelog', [AdminPluginController::class, 'changelog'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.changelog');
        Route::get('{identifier}/license', [AdminPluginController::class, 'license'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.license');
        Route::get('{pluginName}/install-preview', [AdminPluginController::class, 'installPreview'])->middleware('permission:admin,core.plugins.install')->name('api.admin.plugins.install-preview');
        Route::get('{pluginName}/uninstall-info', [AdminPluginController::class, 'uninstallInfo'])->middleware('permission:admin,core.plugins.uninstall')->name('api.admin.plugins.uninstall-info');
        Route::post('install', [AdminPluginController::class, 'install'])->middleware('permission:admin,core.plugins.install')->middleware('deny.stage')->name('api.admin.plugins.install');
        Route::post('install-from-file', [AdminPluginController::class, 'installFromFile'])->middleware('permission:admin,core.plugins.install')->middleware('deny.stage')->name('api.admin.plugins.install-from-file');
        Route::post('manifest-preview', [AdminPluginController::class, 'manifestPreview'])->middleware('permission:admin,core.plugins.install')->name('api.admin.plugins.manifest-preview');
        Route::post('install-from-github', [AdminPluginController::class, 'installFromGithub'])->middleware('permission:admin,core.plugins.install')->middleware('deny.stage')->name('api.admin.plugins.install-from-github');
        Route::post('activate', [AdminPluginController::class, 'activate'])->middleware('permission:admin,core.plugins.activate')->middleware('deny.stage')->name('api.admin.plugins.activate');
        Route::post('deactivate', [AdminPluginController::class, 'deactivate'])->middleware('permission:admin,core.plugins.activate')->middleware('deny.stage')->name('api.admin.plugins.deactivate');
        Route::post('check-updates', [AdminPluginController::class, 'checkUpdates'])->middleware('permission:admin,core.plugins.install')->name('api.admin.plugins.check-updates');
        // 수동 ZIP 대기 폴더 목록 — 업데이트 창 「고급」의 ZIP 선택지(7.2.1 출시 전)
        Route::get('update-sources/manual-zip', [AdminPluginController::class, 'manualZipSources'])->middleware('permission:admin,core.plugins.install')->name('api.admin.plugins.update-sources.manual-zip');
        Route::get('{pluginName}/check-modified-layouts', [AdminPluginController::class, 'checkModifiedLayouts'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.check-modified-layouts');
        Route::post('{pluginName}/update', [AdminPluginController::class, 'performUpdate'])->middleware('permission:admin,core.plugins.install')->middleware('deny.stage')->name('api.admin.plugins.update');
        Route::post('{pluginName}/update/preview', [AdminPluginController::class, 'performUpdatePreview'])->middleware('permission:admin,core.plugins.install')->middleware('deny.stage')->name('api.admin.plugins.update.preview');
        Route::post('refresh-layouts', [AdminPluginController::class, 'refreshLayouts'])->middleware('permission:admin,core.plugins.activate')->name('api.admin.plugins.refresh-layouts');
        Route::post('refresh-layouts/preview', [AdminPluginController::class, 'refreshLayoutsPreview'])->middleware('permission:admin,core.plugins.activate')->name('api.admin.plugins.refresh-layouts.preview');
        Route::delete('uninstall', [AdminPluginController::class, 'uninstall'])->middleware('permission:admin,core.plugins.uninstall')->middleware('deny.stage')->name('api.admin.plugins.uninstall');

        // 플러그인 설정
        Route::get('{identifier}/settings', [AdminPluginSettingsController::class, 'show'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.settings.show');
        Route::put('{identifier}/settings', [AdminPluginSettingsController::class, 'update'])->middleware('permission:admin,core.plugins.update')->name('api.admin.plugins.settings.update');
        Route::get('{identifier}/settings/layout', [AdminPluginSettingsController::class, 'layout'])->middleware('permission:admin,core.plugins.read')->name('api.admin.plugins.settings.layout');
    });

    // 확장 호환성 복구/조회/dismiss (코어 버전 비호환 자동 비활성화 → 원클릭 복구)
    Route::prefix('extensions')->group(function () {
        // 조회는 세 종류 중 하나의 활성화 권한이면 열리고, 컨트롤러가 권한 없는 종류를 비운다.
        Route::get('auto-deactivated', [AdminExtensionRecoveryController::class, 'autoDeactivated'])
            ->middleware('permission:admin,core.plugins.activate|core.modules.activate|core.templates.activate,false')
            ->name('api.admin.extensions.auto-deactivated');
        // 미배치 공식 번들 안내(공개 #146) — 조회는 네 종류 중 하나의 조회 권한이면 열리고, 컨트롤러가 권한 없는 종류를 비운다.
        Route::get('unplaced-bundled', [AdminUnplacedBundledNoticeController::class, 'index'])
            ->middleware('permission:admin,core.modules.read|core.plugins.read|core.templates.read|core.language_packs.read,false')
            ->name('api.admin.extensions.unplaced-bundled');
        // 닫기는 관리자별이며 그 종류의 조회 권한(core.{type}s.read)을 요구한다.
        Route::post('unplaced-bundled/{type}/dismiss', [AdminUnplacedBundledNoticeController::class, 'dismiss'])
            ->where('type', 'module|plugin|template|language_pack')
            ->middleware('permission:admin,core.{type}s.read')
            ->name('api.admin.extensions.unplaced-bundled.dismiss');
        // 복구·닫기는 그 확장 종류의 활성화 권한(core.{type}s.activate)을 요구한다. 복구는 확장을 다시 켜므로 검수 서버에서는 막는다(deny.stage).
        Route::post('{type}/{identifier}/recover', [AdminExtensionRecoveryController::class, 'recover'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.{type}s.activate')
            ->middleware('deny.stage')->name('api.admin.extensions.recover');
        Route::post('{type}/{identifier}/dismiss', [AdminExtensionRecoveryController::class, 'dismiss'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.{type}s.activate')
            ->name('api.admin.extensions.dismiss');

        // 사용자 추가 에셋(`custom/`) 관리 — 모듈·플러그인·템플릿 공통.
        //
        // 타입별로 나누면 같은 검증·문서·테스트가 세 벌로 갈리고, 그중 하나만 약해지면
        // 그 경로가 조용한 우회로가 된다. 권한도 하나(`core.extensions.custom_assets.manage`)다 —
        // 쪼개면 운영자가 셋을 다 부여해야 하고 "모듈 CSS 는 되는데 템플릿 CSS 는 안 되는"
        // 상태가 실질적 의미 없이 생긴다.
        //
        // 레이아웃 편집 권한과는 분리한다: 여기서 올린 스크립트는 그 레이아웃 한 장이 아니라
        // 사이트 전 화면에서 실행되므로, 레이아웃을 고칠 수 있다는 것이 곧 그 권한이 될 수 없다.
        Route::get('{type}/{identifier}/custom-assets', [AdminExtensionCustomAssetController::class, 'index'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.extensions.custom_assets.manage')
            ->name('api.admin.extensions.custom-assets.index');
        Route::get('{type}/{identifier}/custom-assets/content', [AdminExtensionCustomAssetController::class, 'show'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.extensions.custom_assets.manage')
            ->name('api.admin.extensions.custom-assets.show');
        Route::put('{type}/{identifier}/custom-assets/content', [AdminExtensionCustomAssetController::class, 'store'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.extensions.custom_assets.manage')
            ->name('api.admin.extensions.custom-assets.store');
        Route::post('{type}/{identifier}/custom-assets/upload', [AdminExtensionCustomAssetController::class, 'upload'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.extensions.custom_assets.manage')
            ->name('api.admin.extensions.custom-assets.upload');
        Route::post('{type}/{identifier}/custom-assets/rename', [AdminExtensionCustomAssetController::class, 'rename'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.extensions.custom_assets.manage')
            ->name('api.admin.extensions.custom-assets.rename');
        Route::get('{type}/{identifier}/custom-assets/search', [AdminExtensionCustomAssetController::class, 'search'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.extensions.custom_assets.manage')
            ->name('api.admin.extensions.custom-assets.search');
        Route::delete('{type}/{identifier}/custom-assets', [AdminExtensionCustomAssetController::class, 'destroy'])
            ->where('type', 'plugin|module|template')
            ->middleware('permission:admin,core.extensions.custom_assets.manage')
            ->name('api.admin.extensions.custom-assets.destroy');
    });

    // 개인정보 조치 대상 목록 — 설정 화면 「대상 N건」 옆 「더보기」 모달이 부른다.
    // 보유기간 명단의 권한은 대상 공급자가 선언한 「설정 읽기 + 도메인 읽기」를 컨트롤러가 요청 시점에
    // 검사한다 — 확장 핸들러는 필터 훅으로 동적으로 붙으므로 라우트가 그 권한을 정적으로 알 수 없다.
    // 휴면 명단은 권한이 고정(설정 읽기 + 회원 읽기)이라 라우트에 건다. 적용 범위(전체만 명단 허용)는
    // 두 경로 모두 컨트롤러가 본다.
    Route::prefix('privacy')->group(function () {
        Route::get('retention-targets/{handler}', [AdminPrivacyTargetController::class, 'retention'])->name('api.admin.privacy.retention-targets');
        Route::get('dormant-targets/{stage}', [AdminPrivacyTargetController::class, 'dormant'])->middleware('permission:admin,core.settings.read|core.users.read')->name('api.admin.privacy.dormant-targets');
        // 비밀번호 만료 대상 명단 — 휴면 명단과 같은 권한(설정 읽기 + 회원 읽기). 보안 탭이 같은 명단 창을 쓴다.
        Route::get('password-expiry-targets/{stage}', [AdminPrivacyTargetController::class, 'passwordExpiry'])->middleware('permission:admin,core.settings.read|core.users.read')->name('api.admin.privacy.password-expiry-targets');

        // 관리자 직권 실행 — 카드의 「지금 실행」. 대상(보유기간 핸들러·휴면 단계·확장 조치)은
        // 수집기가 키로 찾고, 실행 권한(설정 수정 + 도메인 수정, 전체 범위)은 대상이 선언해 컨트롤러가
        // 요청 시점에 검사한다. 접수는 큐에 넣고 202 로 끝나며 결과는 상태 조회가 돌려준다.
        Route::get('manual-runs', [AdminPrivacyManualRunController::class, 'index'])->name('api.admin.privacy.manual-runs.index');
        Route::get('manual-runs/{target}/preview', [AdminPrivacyManualRunController::class, 'preview'])->where('target', '[A-Za-z0-9:._-]+')->name('api.admin.privacy.manual-runs.preview');
        Route::post('manual-runs/{target}', [AdminPrivacyManualRunController::class, 'store'])->where('target', '[A-Za-z0-9:._-]+')->name('api.admin.privacy.manual-runs.store');
    });

    // 항목 집합(회원 가입 항목 등)의 항목 관리
    // 권한은 집합마다 다르다(회원 집합은 환경설정 권한, 확장 집합은 그 확장의 권한) — `field_set.permission`
    // 미들웨어가 `{set}` 으로 집합을 찾아 그 집합의 조회·수정 권한을 확인한다(집합이 없으면 404).
    // `{set}` 은 `core.user`, `sirsoft-board.guest_author` 같은 식별자다.
    Route::prefix('field-sets/{set}/fields')->where(['set' => '[A-Za-z0-9._-]+', 'field' => '[0-9]+'])->group(function () {
        Route::get('/', [AdminFieldDefinitionController::class, 'index'])->middleware('field_set.permission:read')->name('api.admin.field-sets.fields.index');
        Route::post('/', [AdminFieldDefinitionController::class, 'store'])->middleware('field_set.permission:manage')->name('api.admin.field-sets.fields.store');
        // `{field}` 와일드카드보다 먼저 등록한다.
        Route::put('order', [AdminFieldDefinitionController::class, 'reorder'])->middleware('field_set.permission:manage')->name('api.admin.field-sets.fields.reorder');
        Route::get('{field}', [AdminFieldDefinitionController::class, 'show'])->middleware('field_set.permission:read')->name('api.admin.field-sets.fields.show');
        Route::put('{field}', [AdminFieldDefinitionController::class, 'update'])->middleware('field_set.permission:manage')->name('api.admin.field-sets.fields.update');
        Route::delete('{field}', [AdminFieldDefinitionController::class, 'destroy'])->middleware('field_set.permission:manage')->name('api.admin.field-sets.fields.destroy');
        Route::get('{field}/missing-count', [AdminFieldDefinitionController::class, 'missingCount'])->middleware('field_set.permission:read')->name('api.admin.field-sets.fields.missing-count');
    });

    // 환경설정 회원 탭의 안내 값 — 닉네임 중복 금지를 켜기 전의 겹침 수, 켠 뒤 도는 중복 검사 준비의 진행 상태
    Route::prefix('member-fields')->middleware('permission:admin,core.settings.read')->group(function () {
        Route::get('nickname-duplicates', [AdminMemberFieldController::class, 'nicknameDuplicates'])->name('api.admin.member-fields.nickname-duplicates');
        Route::get('nickname-recompute-status', [AdminMemberFieldController::class, 'nicknameRecomputeStatus'])->name('api.admin.member-fields.nickname-recompute-status');
        // 표시 이름 구획 — 닉네임 종류를 고르기 전 안내(닉네임이 빈 회원 수)와 종류, 영역 목록
        Route::get('nickname-empty-count', [AdminMemberFieldController::class, 'nicknameEmptyCount'])->name('api.admin.member-fields.nickname-empty-count');
        Route::get('display-name-options', [AdminMemberFieldController::class, 'displayNameOptions'])->name('api.admin.member-fields.display-name-options');
    });

    // 환경설정 관리
    Route::prefix('settings')->group(function () {
        Route::get('/', [AdminSettingsController::class, 'index'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.index');
        Route::post('/', [AdminSettingsController::class, 'store'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.store');
        Route::get('system-info', [AdminSettingsController::class, 'systemInfo'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.system-info');
        // 읽기 전용 진단 (공개 #124). 값 편집 엔드포인트는 두지 않는다 — 편집은 .env 전용.
        // `{key}` 와일드카드보다 먼저 등록해야 그 라우트에 흡수되지 않는다.
        Route::get('trusted-proxy', [AdminSettingsController::class, 'trustedProxy'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.trusted-proxy');
        // 웹서버 파일 위임 실제 전송 확인 — 저장된 위임 설정으로 작은 JSON 파일을 내보내고, 화면이 본문 수신 여부로 판정한다.
        // `{key}` 와일드카드보다 먼저.
        Route::get('file-delegation-probe', [AdminSettingsController::class, 'fileDelegationProbe'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.file-delegation-probe');
        // 초기 화면 정적 파일(정적 게시) 상태 + 관리자 수동 복구. 상태는 `{key}` 와일드카드보다 먼저.
        Route::get('static-cache', [AdminSettingsController::class, 'staticCacheStatus'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.static-cache');
        Route::post('static-cache/republish', [AdminSettingsController::class, 'republishStaticCache'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.static-cache.republish');
        // 큐 워커 상태(연결·큐별 대기·워커 신호, 공개 #139) — 읽기 전용. `{key}` 와일드카드보다 먼저.
        Route::get('queue-status', [AdminSettingsController::class, 'queueStatus'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.queue-status');
        // 개인정보 보유기간·휴면 dry-run 건수 — 읽기 전용이라 settings.read 로 충분하다.
        Route::get('privacy-preview', [AdminSettingsController::class, 'privacyPreview'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.privacy-preview');
        // 「본문 콘텐츠」 외부 영상 서비스 추가 창의 예시 주소 확인 — 저장 없음, 저장 때와 같은 컴파일 규칙. `{key}` 와일드카드보다 먼저.
        Route::post('content/embed-preview', [AdminSettingsController::class, 'embedProviderPreview'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.content.embed-preview');
        // 비밀번호 만료 사전 안내·만료 처리 대상 건수 — 읽기 전용. `{key}` 와일드카드보다 먼저.
        Route::get('password-expiry-preview', [AdminSettingsController::class, 'passwordExpiryPreview'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.password-expiry-preview');
        Route::get('app-key', [AdminSettingsController::class, 'getAppKey'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.app-key');
        // 앱 키 재생성은 최고관리자(is_super)만 — 판정은 FormRequest 가 아니라 미들웨어가 한다(권한 로직 위치 규율).
        Route::post('regenerate-app-key', [AdminSettingsController::class, 'regenerateAppKey'])->middleware(['permission:admin,core.settings.update', 'super.admin'])->name('api.admin.settings.regenerate-app-key');
        Route::post('clear-cache', [AdminSettingsController::class, 'clearCache'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.clear-cache');
        Route::post('optimize-system', [AdminSettingsController::class, 'optimizeSystem'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.optimize-system');
        Route::post('backup-database', [AdminSettingsController::class, 'backupDatabase'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.backup-database');
        Route::post('backup', [AdminSettingsController::class, 'backup'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.backup');
        Route::post('restore', [AdminSettingsController::class, 'restore'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.restore');
        Route::post('test-mail', [AdminSettingsController::class, 'testMail'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.test-mail');
        Route::post('test-driver', [AdminSettingsController::class, 'testDriverConnection'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.test-driver');
        Route::post('test-outbound-proxy', [AdminSettingsController::class, 'testOutboundProxy'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.test-outbound-proxy');
        Route::post('test-trusted-proxy', [AdminSettingsController::class, 'testTrustedProxy'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.test-trusted-proxy');
        Route::post('geoip/update', [AdminGeoIpController::class, 'update'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.geoip.update');
        // 실행 방식·예약 작업 (W5) — `{key}` 와일드카드보다 **앞에** 둔다.
        // 뒤에 두면 `system/status` 가 설정 키 `system` 의 조회로 잡힌다.
        Route::prefix('system')->group(function () {
            Route::get('status', [SystemExecutionController::class, 'show'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.system.status');
            Route::post('detect', [SystemExecutionController::class, 'detect'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.system.detect');
            // 호출 번호는 인증 없는 실행 자격증명이라 조회에도 update 권한을 요구한다 (D20).
            Route::get('cron-token', [SystemExecutionController::class, 'cronToken'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.system.cron-token');
            Route::post('cron-token/rotate', [SystemExecutionController::class, 'rotateCronToken'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.system.cron-token.rotate');
            Route::post('cron/run', [SystemExecutionController::class, 'runSchedule'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.system.cron.run');
        });

        Route::get('{key}', [AdminSettingsController::class, 'show'])->middleware('permission:admin,core.settings.read')->name('api.admin.settings.show');
        Route::put('{key}', [AdminSettingsController::class, 'update'])->middleware('permission:admin,core.settings.update')->name('api.admin.settings.update');
    });

    // 확장 신뢰 키 (환경설정 > 보안 「확장 신뢰 키」, 7.2.0) — 추가·삭제는 탭 일괄 저장과 분리하고 같은 요청에서 본인을 다시 확인한다.
    Route::prefix('extension-trust-keys')->group(function () {
        Route::get('/', [AdminExtensionTrustKeyController::class, 'index'])->middleware('permission:admin,core.settings.read')->name('api.admin.extension-trust-keys.index');
        Route::post('/', [AdminExtensionTrustKeyController::class, 'store'])->middleware('permission:admin,core.settings.update')->name('api.admin.extension-trust-keys.store');
        Route::delete('{trustKey}', [AdminExtensionTrustKeyController::class, 'destroy'])->whereNumber('trustKey')->middleware('permission:admin,core.settings.update')->name('api.admin.extension-trust-keys.destroy');
    });

    // 관리자 공개 설정 — 관리자 셸(window.G7Config)과 같은 값. 관리자 그룹 인증만 요구한다
    // (관리자 셸은 모든 관리자에게 같은 설정을 내린다).
    Route::get('frontend-config', [AdminFrontendConfigController::class, 'show'])->name('api.admin.frontend-config');

    // 코어 업데이트
    Route::prefix('core-update')->group(function () {
        // 확인은 버전 정보를 읽기만 한다 — 정보 탭을 볼 수 있는 조회 권한으로 연다(제품 결정 2026-10-09).
        Route::post('check', [AdminCoreUpdateController::class, 'checkForUpdates'])
            ->middleware('permission:admin,core.settings.read')
            ->name('api.admin.core-update.check');
        Route::get('changelog', [AdminCoreUpdateController::class, 'changelog'])
            ->middleware('permission:admin,core.settings.read')
            ->name('api.admin.core-update.changelog');

        // 웹 단계 실행 (W6) — 적용 경로는 **별도 권한**을 요구한다 (D4). 설정을 고칠 수
        // 있다는 것과 코어를 갈아 끼울 수 있다는 것은 다른 등급이고, 이 권한이 없는
        // 관리자에게는 화면에서 영역 자체가 보이지 않는다.
        //
        // 이 세 경로의 URI 는 `MaintenanceModePage::MAINTENANCE_EXEMPT_URIS` 와 짝이다 —
        // 업데이트가 스스로 켠 점검 모드에 진행·되돌리기가 갇히면 안 되기 때문이다.
        // 한쪽만 바꾸면 진행이 503 으로 멈추므로 계약 테스트가 둘을 대조한다.
        Route::get('status', [AdminCoreUpdateController::class, 'status'])
            ->middleware('permission:admin,core.system.update')
            ->name('api.admin.core-update.status');
        Route::post('start', [AdminCoreUpdateController::class, 'start'])
            ->middleware('permission:admin,core.system.update')
            ->middleware('deny.stage')->name('api.admin.core-update.start');
        Route::post('advance', [AdminCoreUpdateController::class, 'advance'])
            ->middleware('permission:admin,core.system.update')
            ->middleware('deny.stage')->name('api.admin.core-update.advance');
        Route::post('dismiss', [AdminCoreUpdateController::class, 'dismiss'])
            ->middleware('permission:admin,core.system.update')
            ->middleware('deny.stage')->name('api.admin.core-update.dismiss');
        // 진행 중 선택 제출(7.2.1) — 번들 배치·번들 업데이트 항목. 점검 모드 중에 불리므로 면제 목록과 짝이다.
        Route::post('selection', [AdminCoreUpdateController::class, 'selection'])
            ->middleware('permission:admin,core.system.update')
            ->middleware('deny.stage')->name('api.admin.core-update.selection');
    });

    // 메뉴 관리
    Route::prefix('menus')->group(function () {
        Route::get('/', [AdminMenuController::class, 'index'])->middleware('permission:admin,core.menus.read')->name('api.admin.menus.index');
        Route::get('hierarchy', [AdminMenuController::class, 'hierarchy'])->middleware('permission:admin,core.menus.read')->name('api.admin.menus.hierarchy');
        // 사이드바 = 「내가 접근 가능한 메뉴」 조회. 메뉴 관리 권한(core.menus.read)을 요구하지 않고
        // 그룹의 admin 미들웨어만 둔다 — 응답은 컨트롤러가 내 역할에 지정된 메뉴로 좁힌다(roles/active 와 같은 구조).
        Route::get('active', [AdminMenuController::class, 'active'])->name('api.admin.menus.active');
        Route::post('/', [AdminMenuController::class, 'store'])->middleware('permission:admin,core.menus.create')->name('api.admin.menus.store');
        // 메뉴 아이콘 업로드 — 생성·수정 권한 중 하나면 된다(끝의 false = OR)
        Route::post('icon-upload', [AdminMenuController::class, 'uploadIcon'])->middleware('permission:admin,core.menus.create|core.menus.update,false')->name('api.admin.menus.icon-upload');
        Route::put('order', [AdminMenuController::class, 'updateOrder'])->middleware('permission:admin,core.menus.update')->name('api.admin.menus.update-order');
        Route::patch('bulk-roles', [AdminMenuController::class, 'bulkUpdateRoles'])->middleware('permission:admin,core.menus.update')->name('api.admin.menus.bulk-roles');
        Route::get('extension/{type}/{identifier}', [AdminMenuController::class, 'getByExtension'])->middleware('permission:admin,core.menus.read')->name('api.admin.menus.by-extension');
        Route::get('{menu}', [AdminMenuController::class, 'show'])->middleware('permission:admin,core.menus.read')->name('api.admin.menus.show');
        Route::put('{menu}', [AdminMenuController::class, 'update'])->middleware('permission:admin,core.menus.update')->name('api.admin.menus.update');
        Route::delete('{menu}', [AdminMenuController::class, 'destroy'])->middleware('permission:admin,core.menus.delete')->name('api.admin.menus.destroy');
        Route::patch('{menu}/toggle-status', [AdminMenuController::class, 'toggleStatus'])->middleware('permission:admin,core.menus.update')->name('api.admin.menus.toggle-status');
    });

    // 역할 관리
    Route::prefix('roles')->group(function () {
        Route::get('/', [AdminRoleController::class, 'index'])->middleware('permission:admin,core.permissions.read')->name('api.admin.roles.index');
        Route::get('active', [AdminRoleController::class, 'active'])->name('api.admin.roles.active');
        Route::post('/', [AdminRoleController::class, 'store'])->middleware('permission:admin,core.permissions.create')->name('api.admin.roles.store');
        Route::get('{role}', [AdminRoleController::class, 'show'])->middleware('permission:admin,core.permissions.read')->name('api.admin.roles.show');
        Route::put('{role}', [AdminRoleController::class, 'update'])->middleware('permission:admin,core.permissions.update')->name('api.admin.roles.update');
        Route::delete('{role}', [AdminRoleController::class, 'destroy'])->middleware('permission:admin,core.permissions.delete')->name('api.admin.roles.destroy');
        Route::patch('{role}/toggle-status', [AdminRoleController::class, 'toggleStatus'])->middleware('permission:admin,core.permissions.update')->name('api.admin.roles.toggle-status');
    });

    // 권한 목록 (역할 폼에서 사용)
    Route::prefix('permissions')->group(function () {
        Route::get('/', [AdminPermissionController::class, 'index'])->middleware('permission:admin,core.permissions.read')->name('api.admin.permissions.index');
    });

    // 활동 로그 조회/삭제
    Route::prefix('activity-logs')->group(function () {
        Route::get('/', [AdminActivityLogController::class, 'index'])->middleware('permission:admin,core.activities.read')->name('api.admin.activity-logs.index');
        Route::delete('/{activityLog}', [AdminActivityLogController::class, 'destroy'])->middleware('permission:admin,core.activities.delete')->name('api.admin.activity-logs.destroy');
        Route::post('/bulk-delete', [AdminActivityLogController::class, 'bulkDestroy'])->middleware('permission:admin,core.activities.delete')->name('api.admin.activity-logs.bulk-destroy');
    });

    // 첨부파일 관리
    Route::prefix('attachments')->group(function () {
        Route::post('/', [AdminAttachmentController::class, 'upload'])
            ->middleware('permission:admin,core.attachments.create')
            ->name('api.admin.attachments.upload');
        Route::post('batch', [AdminAttachmentController::class, 'uploadBatch'])
            ->middleware('permission:admin,core.attachments.create')
            ->name('api.admin.attachments.upload_batch');
        Route::delete('{attachment}', [AdminAttachmentController::class, 'destroy'])
            ->where('attachment', '[0-9]+')
            ->middleware('permission:admin,core.attachments.delete')
            ->name('api.admin.attachments.destroy');
        Route::patch('reorder', [AdminAttachmentController::class, 'reorder'])
            ->middleware('permission:admin,core.attachments.update')
            ->name('api.admin.attachments.reorder');
    });

    // 사용자 관리
    Route::prefix('users')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->middleware('permission:admin,core.users.read')->name('api.admin.users.index');
        Route::post('/', [AdminUserController::class, 'store'])->middleware('permission:admin,core.users.create')->name('api.admin.users.store');
        Route::get('statistics', [AdminUserController::class, 'statistics'])->middleware('permission:admin,core.users.read')->name('api.admin.users.statistics');
        Route::get('recent', [AdminUserController::class, 'recent'])->middleware('permission:admin,core.users.read')->name('api.admin.users.recent');
        Route::get('search', [AdminUserController::class, 'search'])->middleware('permission:admin,core.users.read')->name('api.admin.users.search');
        Route::post('check-email', [AdminUserController::class, 'checkEmail'])->middleware('permission:admin,core.users.read')->name('api.admin.users.check-email');
        Route::patch('bulk-status', [AdminUserController::class, 'bulkUpdateStatus'])->middleware('permission:admin,core.users.update')->name('api.admin.users.bulk-status');
        Route::patch('bulk-roles', [AdminUserController::class, 'bulkUpdateRoles'])->middleware('permission:admin,core.users.update')->name('api.admin.users.bulk-roles');
        // 회원 폼·상세가 그릴 회원 항목 — 추가 화면용(회원 없음)은 회원 추가 권한, 수정·상세용은 그 회원에 대한 조회 범위
        Route::get('form-fields', [AdminUserController::class, 'formFields'])->middleware('permission:admin,core.users.create')->name('api.admin.users.form-fields');
        Route::get('{user}/form-fields', [AdminUserController::class, 'formFields'])->middleware('permission:admin,core.users.read')->name('api.admin.users.form-fields.show');
        Route::get('{user}', [AdminUserController::class, 'show'])->middleware('permission:admin,core.users.read')->name('api.admin.users.show');
        Route::put('{user}', [AdminUserController::class, 'update'])->middleware('permission:admin,core.users.update')->name('api.admin.users.update');
        Route::delete('{user}', [AdminUserController::class, 'destroy'])->middleware('permission:admin,core.users.delete')->name('api.admin.users.destroy');
        // 계정 잠금 해제 — 영구 잠금(무한대) 계정의 유일한 복구 경로
        Route::post('{user}/unlock', [AdminUserController::class, 'unlock'])->middleware('permission:admin,core.users.update')->name('api.admin.users.unlock');
        // 모든 기기에서 로그아웃(강제) — 그 회원의 토큰을 전부 지운다. 하위 관리자는 최고관리자를 대상으로 하지 못한다(등급 가드)
        Route::post('{user}/sessions/revoke', [AdminUserController::class, 'revokeSessions'])->middleware('permission:admin,core.users.update')->name('api.admin.users.sessions.revoke');
        // 회원의 파일·이미지 항목 — 관리자 회원 폼이 바로 올리고 지운다
        Route::post('{user}/fields/{key}/file', [AdminUserFieldFileController::class, 'store'])->where('key', '[a-z][a-z0-9_]{1,49}')->middleware('permission:admin,core.users.update')->name('api.admin.users.fields.file.store');
        Route::delete('{user}/fields/{key}/file', [AdminUserFieldFileController::class, 'destroy'])->where('key', '[a-z][a-z0-9_]{1,49}')->middleware('permission:admin,core.users.update')->name('api.admin.users.fields.file.destroy');
    });

    // 스케줄 관리
    Route::prefix('schedules')->group(function () {
        Route::get('/', [AdminScheduleController::class, 'index'])->middleware('permission:admin,core.schedules.read')->name('api.admin.schedules.index');
        Route::post('/', [AdminScheduleController::class, 'store'])->middleware('permission:admin,core.schedules.create')->name('api.admin.schedules.store');
        Route::get('statistics', [AdminScheduleController::class, 'statistics'])->middleware('permission:admin,core.schedules.read')->name('api.admin.schedules.statistics');
        Route::patch('bulk-status', [AdminScheduleController::class, 'bulkUpdateStatus'])->middleware('permission:admin,core.schedules.update')->name('api.admin.schedules.bulk-status');
        Route::delete('bulk', [AdminScheduleController::class, 'bulkDelete'])->middleware('permission:admin,core.schedules.delete')->name('api.admin.schedules.bulk-delete');
        // 소유 필터 옵션·하트비트/큐 요약 — {schedule} 와일드카드보다 위에 둔다
        Route::get('owners', [AdminScheduleController::class, 'owners'])->middleware('permission:admin,core.schedules.read')->name('api.admin.schedules.owners');
        Route::get('status', [AdminScheduleController::class, 'status'])->middleware('permission:admin,core.schedules.read')->name('api.admin.schedules.status');
        // 실행 보안 유효 정책(읽기 전용) — 코어 config + 서버 관리자 덮어쓰기 파일
        Route::get('security', [AdminScheduleController::class, 'security'])->middleware('permission:admin,core.schedules.read')->name('api.admin.schedules.security');

        // 큐 관리 (대기·실패·처리 기록) — {schedule} 와일드카드보다 위에 둔다
        Route::prefix('queue')->group(function () {
            Route::get('status', [AdminJobQueueController::class, 'status'])->middleware('permission:admin,core.queue_jobs.read')->name('api.admin.schedules.queue.status');
            Route::get('pending', [AdminJobQueueController::class, 'pending'])->middleware('permission:admin,core.queue_jobs.read')->name('api.admin.schedules.queue.pending');
            Route::get('failed', [AdminJobQueueController::class, 'failed'])->middleware('permission:admin,core.queue_jobs.read')->name('api.admin.schedules.queue.failed');
            Route::post('failed/retry', [AdminJobQueueController::class, 'retryBulk'])->middleware('permission:admin,core.queue_jobs.retry')->name('api.admin.schedules.queue.failed.retry-bulk');
            Route::delete('failed', [AdminJobQueueController::class, 'destroyBulk'])->middleware('permission:admin,core.queue_jobs.delete')->name('api.admin.schedules.queue.failed.destroy-bulk');
            Route::get('failed/{uuid}', [AdminJobQueueController::class, 'showFailed'])->whereUuid('uuid')->middleware('permission:admin,core.queue_jobs.read')->name('api.admin.schedules.queue.failed.show');
            Route::post('failed/{uuid}/retry', [AdminJobQueueController::class, 'retry'])->whereUuid('uuid')->middleware('permission:admin,core.queue_jobs.retry')->name('api.admin.schedules.queue.failed.retry');
            Route::delete('failed/{uuid}', [AdminJobQueueController::class, 'destroy'])->whereUuid('uuid')->middleware('permission:admin,core.queue_jobs.delete')->name('api.admin.schedules.queue.failed.destroy');
            Route::get('logs', [AdminJobQueueController::class, 'logs'])->middleware('permission:admin,core.queue_jobs.read')->name('api.admin.schedules.queue.logs');
            Route::get('logs/{id}', [AdminJobQueueController::class, 'showLog'])->whereNumber('id')->middleware('permission:admin,core.queue_jobs.read')->name('api.admin.schedules.queue.logs.show');
        });

        Route::get('{schedule}', [AdminScheduleController::class, 'show'])->middleware('permission:admin,core.schedules.read')->name('api.admin.schedules.show');
        Route::put('{schedule}', [AdminScheduleController::class, 'update'])->middleware('permission:admin,core.schedules.update')->name('api.admin.schedules.update');
        Route::delete('{schedule}', [AdminScheduleController::class, 'destroy'])->middleware('permission:admin,core.schedules.delete')->name('api.admin.schedules.destroy');
        Route::post('{schedule}/run', [AdminScheduleController::class, 'run'])->middleware('permission:admin,core.schedules.run')->name('api.admin.schedules.run');
        Route::post('{schedule}/duplicate', [AdminScheduleController::class, 'duplicate'])->middleware('permission:admin,core.schedules.create')->name('api.admin.schedules.duplicate');
        Route::get('{schedule}/history', [AdminScheduleController::class, 'history'])->middleware('permission:admin,core.schedules.read')->name('api.admin.schedules.history');
        Route::delete('history/{historyId}', [AdminScheduleController::class, 'deleteHistory'])->whereNumber('historyId')->middleware('permission:admin,core.schedules.delete')->name('api.admin.schedules.delete-history');
    });

    // SEO 캐시 관리
    Route::prefix('seo')->group(function () {
        Route::get('stats', [AdminSeoCacheController::class, 'stats'])->middleware('permission:admin,core.settings.read')->name('api.admin.seo.stats');
        Route::post('clear-cache', [AdminSeoCacheController::class, 'clearCache'])->middleware('permission:admin,core.settings.update')->name('api.admin.seo.clear-cache');
        Route::post('warmup', [AdminSeoCacheController::class, 'warmup'])->middleware('permission:admin,core.settings.update')->name('api.admin.seo.warmup');
        Route::post('sitemap/regenerate', [AdminSeoCacheController::class, 'regenerateSitemap'])->middleware('permission:admin,core.settings.update')->middleware('deny.stage:sitemap')->name('api.admin.seo.sitemap.regenerate');
        Route::get('sitemap/status', [AdminSeoCacheController::class, 'sitemapStatus'])->middleware('permission:admin,core.settings.read')->name('api.admin.seo.sitemap.status');
        Route::get('cached-urls', [AdminSeoCacheController::class, 'cachedUrls'])->middleware('permission:admin,core.settings.read')->name('api.admin.seo.cached-urls');
    });

    // 이미지 썸네일 캐시 관리 (환경설정 > 업로드 탭 「저장 위치 · 캐시」)
    Route::prefix('thumbnails')->group(function () {
        Route::get('stats', [AdminThumbnailController::class, 'stats'])->middleware('permission:admin,core.settings.read')->name('api.admin.thumbnails.stats');
        Route::post('purge', [AdminThumbnailController::class, 'purge'])->middleware('permission:admin,core.settings.update')->name('api.admin.thumbnails.purge');
        // 원천별 비우기의 범위 선택칸·확인 모달 예상 개수 — 읽기 권한
        Route::get('scopes', [AdminThumbnailController::class, 'scopes'])->middleware('permission:admin,core.settings.read')->name('api.admin.thumbnails.scopes');
        Route::get('estimate', [AdminThumbnailController::class, 'estimate'])->middleware('permission:admin,core.settings.read')->name('api.admin.thumbnails.estimate');
        Route::post('pregenerate', [AdminThumbnailController::class, 'pregenerate'])->middleware('permission:admin,core.settings.update')->name('api.admin.thumbnails.pregenerate');
    });

    // 알림 정의 관리
    Route::prefix('notification-definitions')->group(function () {
        Route::get('/', [AdminNotificationDefinitionController::class, 'index'])->middleware('permission:admin,core.settings.read')->name('api.admin.notification-definitions.index');
        // 본인인증 정책별 문구 추가·삭제 (category=identity, 운영자 추가 정의만 삭제 가능)
        Route::post('/', [AdminNotificationDefinitionController::class, 'store'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-definitions.store');
        Route::get('{definition}', [AdminNotificationDefinitionController::class, 'show'])->middleware('permission:admin,core.settings.read')->name('api.admin.notification-definitions.show');
        Route::put('{definition}', [AdminNotificationDefinitionController::class, 'update'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-definitions.update');
        Route::delete('{definition}', [AdminNotificationDefinitionController::class, 'destroy'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-definitions.destroy');
        Route::patch('{definition}/toggle-active', [AdminNotificationDefinitionController::class, 'toggleActive'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-definitions.toggle-active');
        Route::post('{definition}/reset', [AdminNotificationDefinitionController::class, 'reset'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-definitions.reset');
    });

    // 알림 템플릿 관리
    Route::prefix('notification-templates')->group(function () {
        Route::put('{template}', [AdminNotificationTemplateController::class, 'update'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-templates.update');
        Route::patch('{template}/toggle-active', [AdminNotificationTemplateController::class, 'toggleActive'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-templates.toggle-active');
        Route::post('preview', [AdminNotificationTemplateController::class, 'preview'])->middleware('permission:admin,core.settings.read')->name('api.admin.notification-templates.preview');
        Route::post('{template}/reset', [AdminNotificationTemplateController::class, 'reset'])->middleware('permission:admin,core.settings.update')->name('api.admin.notification-templates.reset');
    });

    // 알림 채널 관리
    Route::get('notification-channels', [AdminNotificationChannelController::class, 'index'])->middleware('permission:admin,core.settings.read')->name('api.admin.notification-channels.index');

    // 회원 알림함 (in-app 수신함) — 발송 이력(무엇을 보냈나)과 다른 축이다.
    // `bulk-delete` 는 `{id}` 보다 먼저 선언해야 "bulk-delete" 가 uuid 로 잡히지 않는다.
    Route::prefix('member-notifications')->group(function () {
        Route::get('/', [AdminMemberNotificationController::class, 'index'])->middleware('permission:admin,core.member-notifications.read')->name('api.admin.member-notifications.index');
        Route::post('bulk-delete', [AdminMemberNotificationController::class, 'bulkDestroy'])->middleware('permission:admin,core.member-notifications.delete')->name('api.admin.member-notifications.bulk-destroy');
        Route::delete('{id}', [AdminMemberNotificationController::class, 'destroy'])->middleware('permission:admin,core.member-notifications.delete')->name('api.admin.member-notifications.destroy');
    });

    // 알림 발송 이력
    Route::prefix('notification-logs')->group(function () {
        Route::get('/', [AdminNotificationLogController::class, 'index'])->middleware('permission:admin,core.notification-logs.read')->name('api.admin.notification-logs.index');
        Route::delete('{notificationLog}', [AdminNotificationLogController::class, 'destroy'])->middleware('permission:admin,core.notification-logs.delete')->name('api.admin.notification-logs.destroy');
        Route::post('bulk-delete', [AdminNotificationLogController::class, 'bulkDestroy'])->middleware('permission:admin,core.notification-logs.delete')->name('api.admin.notification-logs.bulk-destroy');
    });

    Route::prefix('templates')->group(function () {
        // 레이아웃 편집기 자산 서빙 — 활성/비활성 무관
        // 권한 `core.templates.layouts.edit` 가드.
        // {templateName} 동적 라우트보다 위에 두어 매칭 우선순위 확보.
        Route::get('{identifier}/editor-assets', [AdminTemplateAssetController::class, 'getEditorAssets'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-assets');
        Route::dualSuffix('{identifier}/editor/components', 'json', [AdminTemplateAssetController::class, 'serveComponents'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-components');
        Route::dualSuffix('{identifier}/editor/routes', 'json', [AdminTemplateAssetController::class, 'serveRoutes'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-routes');
        // template.json — 공개 `templates/{id}/config.json` 은 꺼진 템플릿에 404 라, 편집기가 그 템플릿의
        // 오류 코드 목록·scroll_restoration 초깃값·최신 cache_version 을 못 읽었다(공개 #167 묶음 D2 잔여).
        Route::dualSuffix('{identifier}/editor/config', 'json', [AdminTemplateAssetController::class, 'serveConfig'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-config');
        Route::dualSuffix('{identifier}/editor/editor-spec', 'json', [AdminTemplateAssetController::class, 'serveEditorSpec'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-spec');
        // 병합된 레이아웃 문서 — 공개 `layouts/{템플릿}/{이름}` 은 꺼진 템플릿에 404 라, 다른 자원이 모두
        // 관리자 경로로 복구돼도 캔버스가 「레이아웃을 찾을 수 없습니다」로 끝나 편집이 성립하지 않았다.
        // `{name}` 은 `auth/login` 처럼 슬래시를 포함한다 — 형제 레이아웃 라우트와 같은 정규식을 쓴다.
        Route::dualSuffix('{identifier}/editor/layout/{name}', 'json', [AdminTemplateAssetController::class, 'serveLayout'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->where('name', '[a-zA-Z0-9_/\.\-]+')
            ->name('api.admin.templates.editor-layout');
        Route::dualSuffix('{identifier}/editor/lang/{locale}', 'json', [AdminTemplateAssetController::class, 'serveLanguage'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-lang');
        // 표시 권한 후보 — 코어 + 활성 확장 권한 (속성 모달 표시 권한 TagInput).
        // 편집 권한 가드 하에서만 노출(전역 G7Config 상시 노출 회피).
        Route::dualSuffix('{identifier}/editor/permission-candidates', 'json', [AdminTemplateAssetController::class, 'servePermissionCandidates'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-permission-candidates');
        // 편집기 프리뷰 전용 CSS — 다크 셀렉터를 프리뷰 마커(.g7le-preview-dark)로 치환해 서빙
        // 관리자 admin 의 html.dark 조상과 독립적으로 프리뷰 라이트/다크 격리.
        // URI 가 `components` 가 아니라 `component-styles` 인 이유: 확장자를 떼면
        // `editor/components.json` 의 확장자 없는 형태와 충돌한다.
        Route::dualSuffix('{identifier}/editor/component-styles', 'css', [AdminTemplateAssetController::class, 'serveEditorCss'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-css');

        // 페이지 설정 모달 — SEO 후보/미리보기 + 브로드캐스트 카탈로그.
        // 전부 편집 권한 가드 하 편집기 전용. {templateName} 동적 라우트보다 위에 둠.
        Route::dualSuffix('{identifier}/editor/seo-candidates', 'json', [SeoCandidateController::class, 'index'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-seo-candidates');
        Route::post('{identifier}/editor/seo-og-preview', [SeoOgPreviewController::class, 'show'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-seo-og-preview');
        Route::post('{identifier}/editor/seo-bot-preview', [SeoBotPreviewController::class, 'show'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-seo-bot-preview');
        Route::dualSuffix('{identifier}/editor/broadcast-catalog', 'json', [BroadcastCatalogController::class, 'index'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.editor-broadcast-catalog');

        // 레이아웃 첨부 파일 (배경 이미지 등). 권한 core.templates.layouts.edit.
        Route::get('{identifier}/layout-attachments', [AdminTemplateLayoutAttachmentController::class, 'index'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.layout-attachments.index');
        Route::post('{identifier}/layout-attachments', [AdminTemplateLayoutAttachmentController::class, 'store'])
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.layout-attachments.store');
        Route::delete('layout-attachments/{attachment}', [AdminTemplateLayoutAttachmentController::class, 'destroy'])
            ->where('attachment', '[0-9]+')
            ->middleware('permission:admin,core.templates.layouts.edit')
            ->name('api.admin.templates.layout-attachments.destroy');

        Route::get('/', [AdminTemplateController::class, 'index'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.index');
        Route::get('{templateName}', [AdminTemplateController::class, 'show'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.show');
        Route::get('{templateName}/install-preview', [AdminTemplateController::class, 'installPreview'])->middleware('permission:admin,core.templates.install')->name('api.admin.templates.install-preview');
        Route::post('install', [AdminTemplateController::class, 'install'])->middleware('permission:admin,core.templates.install')->middleware('deny.stage')->name('api.admin.templates.install');
        Route::post('install-from-file', [AdminTemplateController::class, 'installFromFile'])->middleware('permission:admin,core.templates.install')->middleware('deny.stage')->name('api.admin.templates.install-from-file');
        Route::post('manifest-preview', [AdminTemplateController::class, 'manifestPreview'])->middleware('permission:admin,core.templates.install')->name('api.admin.templates.manifest-preview');
        Route::post('install-from-github', [AdminTemplateController::class, 'installFromGithub'])->middleware('permission:admin,core.templates.install')->middleware('deny.stage')->name('api.admin.templates.install-from-github');
        Route::post('activate', [AdminTemplateController::class, 'activate'])->middleware('permission:admin,core.templates.activate')->middleware('deny.stage')->name('api.admin.templates.activate');
        Route::post('deactivate', [AdminTemplateController::class, 'deactivate'])->middleware('permission:admin,core.templates.activate')->middleware('deny.stage')->name('api.admin.templates.deactivate');
        Route::post('refresh-layouts', [AdminTemplateController::class, 'refreshLayouts'])->middleware('permission:admin,core.templates.activate')->name('api.admin.templates.refresh-layouts');
        Route::post('refresh-layouts/preview', [AdminTemplateController::class, 'refreshLayoutsPreview'])->middleware('permission:admin,core.templates.activate')->name('api.admin.templates.refresh-layouts.preview');
        Route::post('check-updates', [AdminTemplateController::class, 'checkUpdates'])->middleware('permission:admin,core.templates.install')->name('api.admin.templates.check-updates');
        // 수동 ZIP 대기 폴더 목록 — 업데이트 창 「고급」의 ZIP 선택지(7.2.1 출시 전)
        Route::get('update-sources/manual-zip', [AdminTemplateController::class, 'manualZipSources'])->middleware('permission:admin,core.templates.install')->name('api.admin.templates.update-sources.manual-zip');
        Route::get('{identifier}/changelog', [AdminTemplateController::class, 'changelog'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.changelog');
        // 지금 설치된 코어·확장과 맞는지 점검 (읽기 전용, 공개 #166)
        Route::get('{identifier}/compat-check', [AdminTemplateController::class, 'compatCheck'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.compat-check');
        Route::get('{identifier}/license', [AdminTemplateController::class, 'license'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.license');

        // 템플릿 환경설정 — 보기는 템플릿 조회 권한, 저장은 별도 권한(core.templates.settings)
        Route::get('{identifier}/settings', [AdminTemplateSettingsController::class, 'show'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.settings.show');
        Route::put('{identifier}/settings', [AdminTemplateSettingsController::class, 'update'])->middleware('permission:admin,core.templates.settings')->name('api.admin.templates.settings.update');
        Route::post('{identifier}/settings/reset', [AdminTemplateSettingsController::class, 'reset'])->middleware('permission:admin,core.templates.settings')->name('api.admin.templates.settings.reset');
        Route::get('{identifier}/settings/layout', [AdminTemplateSettingsController::class, 'layout'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.settings.layout');
        // 설정 화면 문구 — 그 템플릿 것만 `{템플릿id}.{묶음}` 으로 감싸 내준다 (공개 #167).
        // 종전에는 무인증 공개 다국어 응답에 설치된 전 템플릿분이 함께 실려 꺼진 템플릿의 존재와 문구가 밖으로 나갔다.
        // 로케일 형식은 언어팩 설치 규칙(BCP 47)과 같다 — 공개 다국어 라우트와 같은 패턴을 쓴다.
        Route::dualSuffix('{identifier}/settings/lang/{locale}', 'json', [AdminTemplateSettingsController::class, 'language'])
            ->where('locale', LocaleTag::PATTERN_BODY)
            ->middleware('permission:admin,core.templates.read')
            ->name('api.admin.templates.settings.lang');
        Route::get('{templateName}/check-modified-layouts', [AdminTemplateController::class, 'checkModifiedLayouts'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.check-modified-layouts');
        Route::post('{templateName}/update', [AdminTemplateController::class, 'performUpdate'])->middleware('permission:admin,core.templates.install')->middleware('deny.stage')->name('api.admin.templates.update');
        Route::post('{templateName}/update/preview', [AdminTemplateController::class, 'performUpdatePreview'])->middleware('permission:admin,core.templates.install')->middleware('deny.stage')->name('api.admin.templates.update.preview');
        Route::get('{templateName}/uninstall-info', [AdminTemplateController::class, 'uninstallInfo'])->middleware('permission:admin,core.templates.uninstall')->name('api.admin.templates.uninstall-info');
        Route::delete('uninstall', [AdminTemplateController::class, 'uninstall'])->middleware('permission:admin,core.templates.uninstall')->middleware('deny.stage')->name('api.admin.templates.uninstall');

        // 레이아웃 관리
        Route::get('{templateName}/layouts', [AdminLayoutController::class, 'index'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layouts.index');

        // 레이아웃 파일 생성 — 이름은 FormRequest 가 세그먼트 규칙으로 검증한다(경로 파라미터가 아니다)
        Route::post('{templateName}/layouts', [AdminLayoutController::class, 'store'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.layouts.store');

        // 레이아웃 파일명·본문 검색 ({name} 범용보다 먼저 — 안 그러면 'search' 가 레이아웃 이름으로 잡힌다)
        Route::get('{templateName}/layouts/search', [AdminLayoutController::class, 'search'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layouts.search');

        // 레이아웃 버전 관리 (show보다 먼저 등록 — {name}의 / 허용으로 인한 라우트 충돌 방지)
        Route::get('{templateName}/layouts/{name}/versions', [AdminLayoutController::class, 'versions'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layouts.versions.index')->where('name', '[a-zA-Z0-9_/\.\-]+');
        Route::get('{templateName}/layouts/{name}/versions/{version}', [AdminLayoutController::class, 'showVersion'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layouts.versions.show')->where('name', '[a-zA-Z0-9_/\.\-]+')->whereNumber('version');
        Route::post('{templateName}/layouts/{name}/versions/{versionId}/restore', [AdminLayoutController::class, 'restoreVersion'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.layouts.versions.restore')->where('name', '[a-zA-Z0-9_/\.\-]+')->whereNumber('versionId');

        // 레이아웃 미리보기
        Route::post('{templateName}/layouts/{name}/preview', [AdminLayoutController::class, 'storePreview'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layouts.preview.store')->where('name', '[a-zA-Z0-9_/\.\-]+');

        // 레이아웃 마크업(.g7.html) 변환 — 저장 없음, 코드 편집기 JSON 뷰 갱신용 (권한 read)
        Route::post('{templateName}/layouts/{name}/markup-compile', [AdminLayoutController::class, 'compileMarkup'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layouts.markup-compile')->where('name', '[a-zA-Z0-9_/\.\-]+');

        // 레이아웃 이름변경 (범용 {name} 보다 먼저 — 'x/rename' 이 레이아웃 이름으로 잡히지 않게)
        Route::patch('{templateName}/layouts/{name}/rename', [AdminLayoutController::class, 'rename'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.layouts.rename')->where('name', '[a-zA-Z0-9_/\.\-]+');

        // 레이아웃 CRUD (범용 {name} 라우트 — 가장 마지막에 등록)
        Route::get('{templateName}/layouts/{name}', [AdminLayoutController::class, 'show'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layouts.show')->where('name', '[a-zA-Z0-9_/\.\-]+');
        Route::put('{templateName}/layouts/{name}', [AdminLayoutController::class, 'update'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.layouts.update')->where('name', '[a-zA-Z0-9_/\.\-]+');
        Route::delete('{templateName}/layouts/{name}', [AdminLayoutController::class, 'destroy'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.layouts.destroy')->where('name', '[a-zA-Z0-9_/\.\-]+');

        // 레이아웃 확장 관리 (별도 prefix — 일반 레이아웃 {name} 정규식 충돌 회피)
        Route::get('{templateName}/layout-extensions', [AdminLayoutExtensionController::class, 'index'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layout-extensions.index');

        // 레이아웃 확장 버전 관리 (show 보다 먼저 등록)
        Route::get('{templateName}/layout-extensions/{extensionId}/versions', [AdminLayoutExtensionController::class, 'versions'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layout-extensions.versions.index')->whereNumber('extensionId');
        Route::get('{templateName}/layout-extensions/{extensionId}/versions/{version}', [AdminLayoutExtensionController::class, 'showVersion'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layout-extensions.versions.show')->whereNumber('extensionId')->whereNumber('version');
        Route::post('{templateName}/layout-extensions/{extensionId}/versions/{versionId}/restore', [AdminLayoutExtensionController::class, 'restoreVersion'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.layout-extensions.versions.restore')->whereNumber('extensionId')->whereNumber('versionId');

        // 레이아웃 확장 미리보기
        Route::post('{templateName}/layout-extensions/{extensionId}/preview', [AdminLayoutExtensionController::class, 'storePreview'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layout-extensions.preview.store')->whereNumber('extensionId');

        // 레이아웃 확장 마크업(.g7.html) 변환 — 저장 없음 (권한 read)
        Route::post('{templateName}/layout-extensions/{extensionId}/markup-compile', [AdminLayoutExtensionController::class, 'compileMarkup'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layout-extensions.markup-compile')->whereNumber('extensionId');

        // 레이아웃 확장 CRUD (범용 {extensionId} 라우트 — 마지막에 등록)
        Route::get('{templateName}/layout-extensions/{extensionId}', [AdminLayoutExtensionController::class, 'show'])->middleware('permission:admin,core.templates.read')->name('api.admin.templates.layout-extensions.show')->whereNumber('extensionId');
        Route::put('{templateName}/layout-extensions/{extensionId}', [AdminLayoutExtensionController::class, 'update'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.layout-extensions.update')->whereNumber('extensionId');

        // 커스텀 다국어 키 관리
        Route::get('{templateName}/custom-translations', [AdminTemplateCustomTranslationController::class, 'index'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.custom-translations.index');
        Route::post('{templateName}/custom-translations', [AdminTemplateCustomTranslationController::class, 'store'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.custom-translations.store');
        // 일괄 삭제 (body: ids[]) — {id} 라우트보다 먼저 등록 (id 없는 경로)
        Route::delete('{templateName}/custom-translations', [AdminTemplateCustomTranslationController::class, 'bulkDestroy'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.custom-translations.bulk-destroy');
        Route::put('{templateName}/custom-translations/{id}', [AdminTemplateCustomTranslationController::class, 'update'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.custom-translations.update')->whereNumber('id');
        Route::delete('{templateName}/custom-translations/{id}', [AdminTemplateCustomTranslationController::class, 'destroy'])->middleware('permission:admin,core.templates.layouts.edit')->name('api.admin.templates.custom-translations.destroy')->whereNumber('id');
    });

    /*
    | 방문자 통계 관리자 API
    |
    | 권한 셋으로 갈린다 — read 는 숫자를 보는 것, update 는 설정·집계·삭제처럼 상태를
    | 바꾸는 것, privacy 는 개별 방문자를 들여다보는 것이다. 한 화면 안에서도 갈린다:
    | 현재 접속자 목록은 read 로 보이되 그 IP 는 privacy 가 있어야 채워진다.
    */
    Route::prefix('analytics')->group(function () {
        // 조회 (read)
        // 집계 표를 읽는 조회는 권한 확인 뒤 오래된 집계를 다시 계산하고 응답에 신선도를 싣는다
        // (`analytics.archive_on_view`). 원장을 직접 읽는 실시간·방문자·유입 주소에는 붙이지 않는다.
        Route::get('overview', [AdminAnalyticsOverviewController::class, 'index'])
            ->middleware(['permission:admin,core.analytics.read', 'analytics.archive_on_view'])->name('api.admin.analytics.overview');
        Route::get('series', [AdminAnalyticsReportController::class, 'series'])
            ->middleware(['permission:admin,core.analytics.read', 'analytics.archive_on_view'])->name('api.admin.analytics.series');
        Route::get('patterns', [AdminAnalyticsReportController::class, 'patterns'])
            ->middleware(['permission:admin,core.analytics.read', 'analytics.archive_on_view'])->name('api.admin.analytics.patterns');
        Route::get('bots', [AdminAnalyticsReportController::class, 'bots'])
            ->middleware(['permission:admin,core.analytics.read', 'analytics.archive_on_view'])->name('api.admin.analytics.bots');
        Route::get('realtime', [AdminAnalyticsRealtimeController::class, 'index'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.realtime');
        Route::get('diagnostics', [AdminAnalyticsDiagnosticsController::class, 'index'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.diagnostics');
        Route::get('collect-failures', [AdminAnalyticsDiagnosticsController::class, 'failures'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.collect-failures');
        Route::get('archive-runs', [AdminAnalyticsArchiveRunController::class, 'index'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.archive-runs.index');
        Route::get('archive-runs/{run}', [AdminAnalyticsArchiveRunController::class, 'show'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.archive-runs.show')->whereNumber('run');
        Route::get('data', [AdminAnalyticsDataController::class, 'show'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.data.show');

        // 상태 변경 (update)
        Route::post('archive-runs', [AdminAnalyticsArchiveRunController::class, 'store'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.archive-runs.store');
        Route::get('settings', [AdminAnalyticsSettingsController::class, 'show'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.settings.show');
        Route::put('settings', [AdminAnalyticsSettingsController::class, 'update'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.settings.update');
        Route::get('opt-out', [AdminAnalyticsOptOutController::class, 'show'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.opt-out.show');
        Route::post('opt-out', [AdminAnalyticsOptOutController::class, 'store'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.opt-out.store');
        Route::delete('opt-out', [AdminAnalyticsOptOutController::class, 'destroy'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.opt-out.destroy');
        Route::delete('data', [AdminAnalyticsDataController::class, 'destroy'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.data.destroy');
        Route::post('privacy/anonymize', [AdminAnalyticsPrivacyController::class, 'anonymize'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.privacy.anonymize');
        Route::post('cloud-ranges/refresh', [AdminAnalyticsCloudRangeController::class, 'refresh'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.cloud-ranges.refresh');

        // 개별 방문자 열람 (privacy)
        // 목록 → 단건 두 걸음이다. 단건은 방문자 키를 경로에 받으므로 목록보다 뒤에 둔다.
        Route::get('visitors', [AdminAnalyticsVisitorController::class, 'index'])
            ->middleware('permission:admin,core.analytics.privacy')->name('api.admin.analytics.visitors.index');
        Route::get('visitors/{visitorKey}', [AdminAnalyticsVisitorController::class, 'show'])
            ->middleware('permission:admin,core.analytics.privacy')->name('api.admin.analytics.visitors.show');
        Route::get('privacy/subjects', [AdminAnalyticsPrivacyController::class, 'subjects'])
            ->middleware('permission:admin,core.analytics.privacy')->name('api.admin.analytics.privacy.subjects');
        Route::post('privacy/subjects/export', [AdminAnalyticsPrivacyController::class, 'export'])
            ->middleware('permission:admin,core.analytics.privacy')->name('api.admin.analytics.privacy.subjects.export');
        Route::delete('privacy/subjects', [AdminAnalyticsPrivacyController::class, 'deleteSubject'])
            ->middleware('permission:admin,core.analytics.privacy')->name('api.admin.analytics.privacy.subjects.destroy');

        // 유입처 한 곳의 전체 유입 주소. 집계표에는 호스트까지만 쌓여 이 한 갈래만 원장을 직접 읽는다.
        Route::get('referrer-urls', [AdminAnalyticsReportController::class, 'referrerUrls'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.referrer-urls');

        // 리포트는 차원 이름을 경로로 받는다 — 고정 경로들보다 뒤에 등록해야 가로채지 않는다.
        Route::get('registered', [AdminAnalyticsReportController::class, 'registered'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.registered');
        // 삭제 확인 창이 보일 「지워질 집계 행 수」 — 아무것도 지우지 않아 읽기 권한이다.
        Route::get('reports/{report}/labels/count', [AdminAnalyticsReportController::class, 'countLabels'])
            ->middleware('permission:admin,core.analytics.read')->name('api.admin.analytics.reports.labels.count');
        // 검색어 한 건 삭제 — `reports/{report}` 보다 앞에 둬야 `{report}` 가 `labels` 를 먹지 않는다.
        Route::delete('reports/{report}/labels', [AdminAnalyticsReportController::class, 'destroyLabels'])
            ->middleware('permission:admin,core.analytics.update')->name('api.admin.analytics.reports.labels.destroy');
        // 한 항목의 날짜별 추이 — `reports/{report}` 보다 앞에 둔다.
        Route::get('reports/{report}/series', [AdminAnalyticsReportController::class, 'rowSeries'])
            ->middleware(['permission:admin,core.analytics.read', 'analytics.archive_on_view'])->name('api.admin.analytics.reports.series');
        Route::get('reports/{report}', [AdminAnalyticsReportController::class, 'show'])
            ->middleware(['permission:admin,core.analytics.read', 'analytics.archive_on_view'])->name('api.admin.analytics.reports.show');
    });
});
