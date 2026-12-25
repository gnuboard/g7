<?php

use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Page\Http\Controllers\Admin\PageAttachmentController;
use Modules\Sirsoft\Page\Http\Controllers\Admin\PageContentMediaController;
use Modules\Sirsoft\Page\Http\Controllers\Admin\PageController;
use Modules\Sirsoft\Page\Http\Controllers\Admin\PagePlacementController;
use Modules\Sirsoft\Page\Http\Controllers\User\PublicPageAttachmentController;
use Modules\Sirsoft\Page\Http\Controllers\User\PublicPageContentMediaController;
use Modules\Sirsoft\Page\Http\Controllers\User\PublicPageController;
use Modules\Sirsoft\Page\Http\Controllers\User\PublicPagePlacementController;

/*
|--------------------------------------------------------------------------
| Sirsoft Page Module API Routes
|--------------------------------------------------------------------------
|
| 페이지 모듈의 API 라우트입니다.
|
| 주의: ModuleRouteServiceProvider가 자동으로 prefix를 적용합니다.
| - URL prefix: 'api/modules/sirsoft-page'
| - Name prefix: 'api.modules.sirsoft-page.'
| 최종 URL 예시: /api/modules/sirsoft-page/admin/pages
| 최종 Name 예시: api.modules.sirsoft-page.admin.pages.index
|
*/

/*
|--------------------------------------------------------------------------
| Admin Page Routes (페이지 관리)
|--------------------------------------------------------------------------
|
| 관리자만 접근 가능한 페이지 관리 API입니다.
|
*/
Route::prefix('admin/pages')->middleware(['auth:sanctum', 'throttle:600,1'])->name('admin.pages.')->group(function () {
    // 슬러그 중복 확인 (/{page} 보다 먼저 등록) — 등록 화면과 수정 화면 모두 쓰므로 등록·수정 어느 권한으로도(OR)
    Route::post('/check-slug', [PageController::class, 'checkSlug'])
        ->middleware('permission:admin,sirsoft-page.pages.create|sirsoft-page.pages.update,false')
        ->name('check-slug');

    // 일괄 발행/미발행 (/{page} 보다 먼저 등록)
    Route::patch('/bulk-publish', [PageController::class, 'bulkPublish'])
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('bulk-publish');

    // 페이지 목록 조회
    Route::get('/', [PageController::class, 'index'])
        ->middleware('permission:admin,sirsoft-page.pages.read')
        ->name('index');

    // 페이지 생성
    Route::post('/', [PageController::class, 'store'])
        ->middleware('permission:admin,sirsoft-page.pages.create')
        ->name('store');

    // 버전 이력 조회 (/{page} 보다 먼저 등록 불가하나, /versions 패턴이므로 정상 동작)
    Route::get('/{page}/versions', [PageController::class, 'versions'])
        ->whereNumber('page')
        ->middleware('permission:admin,sirsoft-page.pages.read')
        ->name('versions.index');

    // 버전 상세 조회
    Route::get('/{page}/versions/{versionId}', [PageController::class, 'showVersion'])
        ->whereNumber(['page', 'versionId'])
        ->middleware('permission:admin,sirsoft-page.pages.read')
        ->name('versions.show');

    // 버전 복원
    Route::post('/{page}/versions/{versionId}/restore', [PageController::class, 'restoreVersion'])
        ->whereNumber(['page', 'versionId'])
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('versions.restore');

    // 발행/미발행 토글
    Route::patch('/{page}/publish', [PageController::class, 'publish'])
        ->whereNumber('page')
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('publish');

    // 페이지 수정 화면의 자리 지정 일괄 저장 — 보낸 자리는 올리거나 설정을 고치고, 보내지 않은 등록된 자리에서는 뺀다
    Route::put('/{page}/placements', [PagePlacementController::class, 'syncForPage'])
        ->whereNumber('page')
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('placements.sync');

    // 페이지 상세 조회
    Route::get('/{page}', [PageController::class, 'show'])
        ->whereNumber('page')
        ->middleware('permission:admin,sirsoft-page.pages.read')
        ->name('show');

    // 페이지 수정
    Route::put('/{page}', [PageController::class, 'update'])
        ->whereNumber('page')
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('update');

    // 페이지 삭제
    Route::delete('/{page}', [PageController::class, 'destroy'])
        ->whereNumber('page')
        ->middleware('permission:admin,sirsoft-page.pages.delete')
        ->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Admin Placement Routes (화면 노출 관리)
|--------------------------------------------------------------------------
|
| 페이지를 사이트 화면의 자리(사용자 템플릿 확장점)에 올리고 순서와 표시 설정을 바꾼다.
| 새 권한을 만들지 않고 페이지 조회·수정 권한을 그대로 쓴다.
|
*/
Route::prefix('admin/placements')->middleware(['auth:sanctum', 'throttle:600,1'])->name('admin.placements.')->group(function () {
    // 등록된 자리 목록 (/{placement} 보다 먼저 등록)
    Route::get('/positions', [PagePlacementController::class, 'positions'])
        ->middleware('permission:admin,sirsoft-page.pages.read')
        ->name('positions');

    // 자리 안 순서 일괄 변경 (/{placement} 보다 먼저 등록)
    Route::patch('/reorder', [PagePlacementController::class, 'reorder'])
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('reorder');

    // 자리별 항목 목록 (page_id 를 주면 그 페이지가 올라가 있는 항목)
    Route::get('/', [PagePlacementController::class, 'index'])
        ->middleware('permission:admin,sirsoft-page.pages.read')
        ->name('index');

    // 항목 추가
    Route::post('/', [PagePlacementController::class, 'store'])
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('store');

    // 고른 항목 일괄 변경 (켜기·끄기·빼기)
    Route::patch('/', [PagePlacementController::class, 'bulk'])
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('bulk');

    // 항목 표시 설정 수정
    Route::put('/{placement}', [PagePlacementController::class, 'update'])
        ->whereNumber('placement')
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('update');

    // 항목 제거
    Route::delete('/{placement}', [PagePlacementController::class, 'destroy'])
        ->whereNumber('placement')
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Admin Attachment Routes (첨부파일 관리)
|--------------------------------------------------------------------------
|
| 관리자만 접근 가능한 첨부파일 관리 API입니다.
|
*/
Route::prefix('admin/attachments')->middleware(['auth:sanctum', 'throttle:600,1'])->name('admin.attachments.')->group(function () {
    // 첨부 상한·허용 형식 (화면 전용 경량 조회 — 신규 작성 화면에는 읽을 상세가 없다)
    // `/{id}` 보다 먼저 등록한다: 세그먼트가 하나로 같아 순서가 뒤면 삭제 라우트가 가로챈다.
    Route::get('/settings', [PageAttachmentController::class, 'settings'])
        ->middleware('permission:admin,sirsoft-page.pages.read')
        ->name('settings');

    // 첨부파일 업로드 — 등록 화면(임시 첨부)과 수정 화면(page_id) 모두 쓰므로 등록·수정 어느 권한으로도(OR).
    // page_id 를 붙이면 서비스가 그 페이지의 수정 권한·스코프를 다시 본다
    Route::post('/', [PageAttachmentController::class, 'upload'])
        ->middleware('permission:admin,sirsoft-page.pages.create|sirsoft-page.pages.update,false')
        ->name('upload');

    // 첨부파일 순서 변경
    Route::patch('/reorder', [PageAttachmentController::class, 'reorder'])
        ->middleware('permission:admin,sirsoft-page.pages.update')
        ->name('reorder');

    // 첨부파일 삭제 — 등록 화면의 임시 첨부(올린 사람만)와 수정 화면의 연결 첨부(수정 권한 + 부모 페이지 스코프)를
    // 서비스가 갈라 판정하므로 라우트는 등록·수정 어느 권한으로도(OR)
    Route::delete('/{id}', [PageAttachmentController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware('permission:admin,sirsoft-page.pages.create|sirsoft-page.pages.update,false')
        ->name('destroy');
});

// 본문 미디어 업로드 — 관리자 페이지 편집기 본문 이미지·동영상·오디오. 등록·수정 화면이 같이 쓰므로 어느 권한으로도(OR)
Route::prefix('admin/content-media')->middleware(['auth:sanctum', 'throttle:60,1,sirsoft-page.content-media-upload'])->name('admin.content-media.')->group(function () {
    Route::post('/', [PageContentMediaController::class, 'upload'])
        ->middleware('permission:admin,sirsoft-page.pages.create|sirsoft-page.pages.update,false')
        ->name('upload');
});

// 편집기 본문 미디어 업로드 계약 — 표준 계약 엔드포인트. 폼을 열 때마다 받으므로 조회 상한은 일반 관리자 조회와 같게 둔다.
// 권한은 업로드와 같다(등록·수정 어느 쪽이든). 옛 길 `GET admin/attachments/settings` 의 `content_media` 도 같은 값을 싣는다
Route::prefix('admin/content-media')->middleware(['auth:sanctum', 'throttle:600,1'])->name('admin.content-media.')->group(function () {
    Route::get('/target', [PageContentMediaController::class, 'target'])
        ->middleware('permission:admin,sirsoft-page.pages.create|sirsoft-page.pages.update,false')
        ->name('target');
});

/*
|--------------------------------------------------------------------------
| Public Page Routes (공개 페이지 조회)
|--------------------------------------------------------------------------
|
| 비로그인 사용자도 접근 가능한 공개 API입니다.
| - 발행된 페이지를 슬러그로 조회합니다.
|
*/
// optional.sanctum: Bearer 토큰이 있으면 인증, 없으면 guest로 통과
Route::prefix('pages')->middleware(['optional.sanctum', 'throttle:600,1'])->name('pages.')->group(function () {
    // 첨부 다운로드 (해시 기반, 발행 상태에 따라 컨트롤러에서 접근 제어) - /{slug} 보다 먼저 등록
    Route::get('/attachment/{hash}', [PublicPageAttachmentController::class, 'download'])
        ->where('hash', '[a-zA-Z0-9]{12}')
        ->name('attachment.download');

    // 첨부 이미지 미리보기 (해시 기반, 발행 상태에 따라 컨트롤러에서 접근 제어 — download 와 동일 게이트)
    Route::get('/attachment/{hash}/preview', [PublicPageAttachmentController::class, 'preview'])
        ->where('hash', '[a-zA-Z0-9]{12}')
        ->name('attachment.preview');

    // 본문 미디어 서빙 — 게이트는 「발행 또는 열람권 또는 서명」. /{slug} 보다 먼저 등록
    Route::get('/content-media/{hash}', [PublicPageContentMediaController::class, 'show'])
        ->where('hash', '[a-zA-Z0-9]{12}')
        ->name('content-media.show');

    // 발행된 페이지 조회 (슬러그 기반)
    Route::get('/{slug}', [PublicPageController::class, 'show'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('show');
});

/*
|--------------------------------------------------------------------------
| Public Placement Routes (화면 노출 공개 조회)
|--------------------------------------------------------------------------
|
| 운영자가 자리에 골라 올린 페이지만 돌려준다 — 페이지를 두루 훑는 목록이 아니다.
|
*/
Route::prefix('placements')->middleware(['optional.sanctum', 'throttle:600,1'])->name('placements.')->group(function () {
    // 그 자리에 올라온 항목 (본문 포함, 발행된 페이지만)
    Route::get('/', [PublicPagePlacementController::class, 'index'])
        ->name('index');

    // 주소 목록의 열람 가능 여부 — 템플릿이 문서 링크를 숨길지 판정한다. 페이지 조회 묶음(pages/{slug}) 밖에 두어
    // `availability` 라는 약어의 페이지를 가리지 않는다
    Route::get('/availability', [PublicPagePlacementController::class, 'availability'])
        ->name('availability');
});
