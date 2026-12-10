<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ExtensionStatus;
use App\Extension\Cache\CacheDriverFactory;
use App\Extension\Cache\CoreCacheDriver;
use App\Extension\Helpers\EditorSpecAssembler;
use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Http\Controllers\Api\Public\PublicLayoutController;
use App\Services\ExtensionStaticCacheService;
use App\Services\LayoutService;
use App\Services\PermissionService;
use App\Services\TemplateService;
use App\Support\AssetUrl;
use App\Support\CssLayerFlattener;
use App\Support\LayoutEmptyObjects;
use App\Support\LayoutMarkup\EmptyMap;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * 레이아웃 편집기용 어드민 템플릿 자산 서빙 컨트롤러
 *
 * 설치돼 있으나 비활성 상태인 템플릿도 편집할 수 있어야 한다.
 * `PublicTemplateController` 의 모든 서빙 메서드는 비활성 템플릿을 차단하므로,
 * 편집기 부팅용 admin 경로를 별도 제공한다.
 *
 * 엔드포인트 — 모두 admin 권한 가드 (`core.templates.layouts.edit`):
 *  - getEditorAssets: 자산 매니페스트 (IIFE/CSS URL) — 편집기(`useEditorTemplateAssets`)가 받아 주입
 *  - serveComponents: components.json (활성 상태 무관)
 *  - serveConfig: template.json + cache_version (활성 상태 무관)
 *  - serveLayout: 병합된 레이아웃 문서 + 출처 메타 (활성 상태 무관) — 캔버스용
 *  - serveRoutes: routes.json (활성 상태 무관)
 *  - serveEditorSpec: editor-spec.json (활성 상태 무관)
 *  - serveLanguage: 다국어 데이터 (활성 상태 무관)
 *  - servePermissionCandidates·serveEditorCss: 편집기 보조 (활성 상태 무관)
 *
 * **정의 파일은 활성/비활성 무관 200 이다. 다만 `getEditorAssets` 가 내주는 부품 번들(JS) 주소는
 * 꺼진 템플릿에서 빈 목록이다** (공개 #167 묶음 D3). 그 주소가 가리키는 공개 자산 라우트는 꺼진 템플릿에
 * 규약 2파일만 내주고 `templates/{식별자}/dist/js/components.iife.js` 는 반드시 404 이기 때문이다
 * ({@see TemplateService::getAssetFilePath()}). 종전에는 그 404 날 주소를 내주어, 편집기가
 * `<script src>` 로 주입하고 실패해 캔버스에 원인과 무관한 네트워크 오류가 떴다. `<script src>` 는
 * Authorization 헤더를 실을 수 없어 JS 를 관리자 인증 경로로 옮길 수는 없다.
 *
 * public 경로(`PublicTemplateController`) 는 종전대로 활성만 허용한다(일반 사이트 보안 유지).
 */
class AdminTemplateAssetController extends AdminBaseController
{
    /** 편집기 프리뷰 CSS 를 담는 층 — 관리자 화면 머리(`admin.blade.php`)가 `g7-extension` 앞에 순서를 선언한다 */
    public const PREVIEW_LAYER = 'g7-preview';

    /**
     * 편집기 자산 서빙 컨트롤러를 만든다.
     *
     * @param  TemplateService  $templateService  템플릿 라우트 병합 서비스
     * @param  PermissionService  $permissionService  표시 권한 후보 조회 서비스
     * @param  LayoutService  $layoutService  레이아웃 병합·출처 메타 서비스 (공개 경로와 같은 산출)
     */
    public function __construct(
        private TemplateService $templateService,
        private PermissionService $permissionService,
        private LayoutService $layoutService,
    ) {
        parent::__construct();
    }

    /**
     * 편집 자산 매니페스트 — IIFE / CSS URL 목록 반환.
     *
     * 편집기(`useEditorTemplateAssets`)가 받아 CSS 는 런타임 시트로 주입하고, **JS 는 꺼진 템플릿에서
     * 빈 목록**이라 주입할 것이 없다(아래 공개 #167 묶음 D3 설명). 활성 템플릿은 코어 일반 부팅이
     * 이미 자산을 로드하므로 본 엔드포인트는 비활성 템플릿 케이스에서 주로 쓰인다.
     * `bootstrap.ts` 는 이 응답을 쓰지 않는다 — 소비자는 편집기 훅 하나다.
     *
     * 빌드 산출물은 설치본(`templates/{id}/dist/`)에서만 찾는다. 설치본에 IIFE 가 없으면
     * 배포 원본(`_bundled`)을 대신 읽지 않고 `manifest_present=false` 와 재업데이트 안내
     * 메시지로 응답한다 — 편집기가 실제로 돌아가는 설치본과 다른 코드를 부팅하지 않게 한다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse 편집기 자산 매니페스트 응답
     */
    public function getEditorAssets(string $identifier): JsonResponse
    {
        // 빌드 결과물 위치 — 설치본만 본다(배포 원본 폴백 없음).
        // 실제 IIFE/CSS 는 `php artisan template:build` 가 `dist/js/components.iife.js` /
        // `dist/css/components.css` 에 산출하며, JS 는 `/api/templates/assets/{id}/...`
        // 라우트(설치본 `dist/` 만 서빙)로, CSS 는 편집기 전용 엔드포인트로 내려간다.
        //
        // **꺼진 템플릿의 JS 주소는 내지 않는다** (공개 #167 묶음 D3).
        //
        // 그 공개 자산 라우트는 꺼진 템플릿에 규약 2파일(`settings/settings.{css,iife.js}`)만 내주고
        // `templates/{식별자}/dist/js/components.iife.js` 는 **반드시 404** 다({@see \App\Services\TemplateService::getAssetFilePath()}).
        // 그런데 여기서 그 주소를 만들어 주어, 편집기가 받아 `<script src>` 로 주입하고 404 로 실패했다.
        // 실패는 편집기 캔버스에 **원인과 무관한 영문 네트워크 오류**로 떴다(실측 2026-12-01:
        // 「Failed to load the page / Your network connection may be unstable」).
        //
        // 주소를 내지 않아도 편집기는 멈추지 않는다 — 아래 성공 응답 주석대로 정의 파일(관리자 인증 경로의
        // `components.json`·`lang`·`editor-spec`·`config`)로 화면을 그린다. 빌드가 **있는** 꺼진 템플릿은
        // `manifest_present` 가 그대로 `true` 이고 `js` 만 빈 목록이다(`manifest_present=false` 는 빌드 자체가
        // 없을 때의 「편집기 자산 없음」 분기다 — 아래 `! $jsBuilt` 참조).
        // `<script src>` 는 Authorization 헤더를 실을 수 없어 JS 는 관리자 인증 경로로 옮길 수 없다 — 그래서
        // 「내주지 않는다」가 이 통로의 결론이다(2026-12-01 프로젝트 결정). 정의 파일(components.json·lang·editor-spec)은
        // 관리자 인증 경로가 내주고 편집기가 그쪽으로 폴백한다.
        $template = $this->templateService->findByIdentifier($identifier);
        $scriptServable = $template !== null && $template->status === ExtensionStatus::Active->value;

        $jsBuilt = file_exists($this->installedTemplatePath($identifier, 'dist/js/components.iife.js'));
        $cssAvailable = file_exists($this->installedTemplatePath($identifier, 'dist/css/components.css'));
        $jsAvailable = $jsBuilt && $scriptServable;

        if (! $jsBuilt) {
            return $this->success(
                __('templates.messages.editor_assets_missing'),
                ['identifier' => $identifier, 'js' => [], 'css' => [], 'manifest_present' => false],
            );
        }

        // 확장 캐시 버전은 트레이트 게터로만 읽는다 — 원시 키 읽기는 `cache:clear` 직후 0 을
        // 돌려주어 버전 없는 URL 을 만들고, 컨테이너 바인딩은 확장 네임스페이스로 누수될 수 있다.
        // 게터는 키 부재 시 재생성하므로 항상 유효 버전이다 (`AssetUrl::staticExtBase` 와 동형).
        $version = ExtensionStaticCacheService::getExtensionCacheVersion();

        return $this->success(
            __('templates.messages.editor_assets_retrieved'),
            [
                'identifier' => $identifier,
                // 꺼진 템플릿에는 빈 목록 — 그 주소는 반드시 404 라 편집기가 받아도 쓸 수 없다(공개 #167 묶음 D3).
                // 편집기는 부품 번들 없이도 정의 파일(관리자 인증 경로의 components.json·lang·editor-spec)로
                // 화면을 그린다. CSS 는 관리자 전용 엔드포인트라 꺼진 템플릿도 그대로 내준다.
                'js' => $jsAvailable
                    ? [AssetUrl::templateAsset($identifier, 'js/components.iife.js', $version)]
                    : [],
                // CSS 는 편집기 전용 엔드포인트로 — 다크 셀렉터를 프리뷰 마커로 치환해 서빙
                // 일반 자산 서빙은 원본.
                // URI 가 `components` 가 아니라 `component-styles` 인 이유: 확장자를 떼면
                // `editor/components.json` 의 확장자 없는 형태와 충돌한다.
                'css' => $cssAvailable
                    ? [AssetUrl::suffixed("/api/admin/templates/{$identifier}/editor/component-styles", 'css', $version)]
                    : [],
                'manifest_present' => true,
            ],
        );
    }

    /**
     * components.json 서빙 (활성/비활성 무관).
     *
     * 설치본(`templates/{id}/components.json`)만 읽는다. 설치본에 파일이 없거나 JSON 이
     * 깨져 있으면 배포 원본(`_bundled`)으로 대신하지 않고 재업데이트 안내와 함께 404 를 준다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse 컴포넌트 정의 응답 (설치본 파일 부재 시 404)
     */
    public function serveComponents(string $identifier): JsonResponse
    {
        $path = $this->installedTemplatePath($identifier, 'components.json');

        if (file_exists($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            if (is_array($data)) {
                return $this->success(__('templates.messages.config_retrieved'), $data);
            }
        }

        return $this->error(
            __('templates.messages.installed_file_missing', ['file' => 'components.json']),
            404
        );
    }

    /**
     * template.json 서빙 (활성/비활성 무관) — 편집기의 템플릿 메타 조회용.
     *
     * 공개 `GET /api/templates/{id}/config.json` 은 꺼진 템플릿에 404 다
     * (`TemplateService::getTemplateConfigData()` 의 Active 게이트). 편집기는 꺼진 템플릿도
     * 열 수 있어야 하는데(관리자가 켜기 전에 화면을 다듬는다) 그 404 가 조용히 삼켜져
     * **원인 표시 없이 기능만 비었다** — 페이지 설정 창의 템플릿 출처 오류 코드 목록이 빈 배열로,
     * 제작자가 선언한 `scroll_restoration` 초깃값이 미정의로, 인라인 편집 뒤 문구 재적재가
     * 옛 `cache_version` 에 갇혀 방금 만든 키를 못 받는 모양으로 나타났다(공개 #167 묶음 D2 잔여).
     *
     * 응답 모양은 공개 경로와 같다 — `template.json` 전문 + `cache_version`. 호출부가 두 경로를
     * 같은 코드로 읽는다. 상태 가드는 없고 편집 권한(`core.templates.layouts.edit`)이 게이트다
     * (`serveComponents`·`serveEditorSpec` 와 같은 규칙). 설치본만 읽고 배포 원본으로 대신하지 않는다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse 템플릿 설정 응답 (설치본 template.json 부재 시 404)
     */
    public function serveConfig(string $identifier): JsonResponse
    {
        $path = $this->installedTemplatePath($identifier, 'template.json');

        if (! file_exists($path)) {
            return $this->error(
                __('templates.messages.installed_file_missing', ['file' => 'template.json']),
                404
            );
        }

        // 빈 객체 보존 — `errorHandling: {}` 같은 빈 맵이 배열로 바뀌면 호출부의 객체 판정이 깨진다.
        $data = EmptyMap::decodePreserving((string) file_get_contents($path));

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
            return $this->error(__('templates.errors.invalid_json'), 422);
        }

        // `getEditorAssets` 와 같은 게터 — 원시 키 읽기는 `cache:clear` 직후 0 을 돌려줘 버전 없는 값이 된다.
        $data['cache_version'] = ExtensionStaticCacheService::getExtensionCacheVersion();

        return $this->success(__('templates.messages.config_retrieved'), $data);
    }

    /**
     * 병합된 레이아웃 문서 서빙 (활성/비활성 무관) — 편집기 캔버스용.
     *
     * 공개 경로 `GET /api/layouts/{템플릿}/{이름}` 은 꺼진 템플릿에 404 다
     * ({@see PublicLayoutController::show()}). 그래서 꺼 둔 템플릿을
     * 편집기로 열면 다른 자원(부품·문구·명세·설정값)이 모두 관리자 경로로 복구되어도 캔버스가
     * 「레이아웃을 찾을 수 없습니다」로 끝나 편집 자체가 성립하지 않았다.
     *
     * **응답 모양을 공개 경로와 같게 유지한다** — `getLayout($id, $name, withSourceMeta: true)` 로
     * 병합·확장 적용·출처 메타를 한 번에 만들고 빈 맵 섹션을 `{}` 로 되살린다. 출처 메타가 빠지면
     * 주입 조각·공통 레이아웃 노드가 「잠금 없음」으로 판정돼 편집기가 드래그 핸들과 속성 편집을
     * 열어 버린다. 관리자 `LayoutController::show()` 는 `LayoutResource` 를 내 메타가 없으므로
     * 그 라우트로 대신할 수 없다.
     *
     * 라우트 가드는 공개 경로가 출처 메타에 요구하는 것과 같은 `core.templates.layouts.edit` 다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $name  레이아웃 이름 (`auth/login` 처럼 슬래시를 포함할 수 있다)
     * @return JsonResponse 병합된 레이아웃 (미설치·레이아웃 부재 시 404)
     *
     * @since 7.2.2
     */
    public function serveLayout(string $identifier, string $name): JsonResponse
    {
        if ($this->templateService->findByIdentifier($identifier) === null) {
            return $this->notFound('common.not_found');
        }

        try {
            $merged = $this->layoutService->getLayoutForEditor($identifier, $name);
        } catch (ModelNotFoundException $e) {
            // 예외 문장은 로그로만 보낸다 — 응답에는 번역 **키**를 준다. 공개 경로 선례
            // (`PublicLayoutController::serve()`)는 `$e->getMessage()` 를 그대로 싣는데, 그러면
            // `notFound($messageKey)` 의 키 자리에 이미 번역된 문장이 들어가 `trans()` 가 키를 못 찾고
            // 원문을 통과시킨다 — 운영자에게는 내부 문장이, 번역에는 빈칸이 남는다.
            logger()->warning('Editor layout serve failed', [
                'identifier' => $identifier,
                'layout' => $name,
                'reason' => $e->getMessage(),
            ]);

            return $this->notFound('exceptions.layout.not_found', ['name' => $name]);
        }

        return $this->success(
            __('templates.messages.layout_served'),
            LayoutEmptyObjects::restoreRootMapSections($merged)
        );
    }

    /**
     * routes.json 서빙 (활성/비활성 무관) — 편집기 라우트 트리용.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse 라우트 정의 응답 (설치본 routes.json 부재 시 404)
     */
    public function serveRoutes(string $identifier): JsonResponse
    {
        // 편집기 라우트 트리는 각 라우트의 `source`(`{kind, identifier}`) 태깅에 의존한다
        // (useRouteTree.buildRouteTree 가 `route.source.kind` 로 그룹핑). raw routes.json
        // 을 그대로 반환하면 source 가 없어 클라이언트가 `undefined.kind` 접근에서 throw →
        // 라우트 트리 전체가 network 에러로 무너진다. public getRoutes 와 동일한 source
        // 태깅 + 모듈/플러그인 병합을 활성/비활성 무관으로 수행한다. routes.json 은 설치본만
        // 읽으며, 설치본에 없으면 배포 원본으로 대신하지 않고 재업데이트 안내와 함께 404 를 준다.
        $result = $this->templateService->getEditorRoutesDataWithModules($identifier);

        if (! $result['success']) {
            return match ($result['error']) {
                'invalid_json' => $this->error(__('templates.errors.invalid_json'), 422),
                default => $this->error(
                    __('templates.messages.installed_file_missing', ['file' => 'routes.json']),
                    404
                ),
            };
        }

        return $this->success(__('templates.messages.routes_retrieved'), $result['data']);
    }

    /**
     * 편집기 스펙 서빙 — editor-spec.json 파일 반환 (활성/비활성 무관).
     *
     * 설치본의 editor-spec.json 만 읽어 반환한다(배포 원본 폴백 없음).
     * Phase 4 S6-1 부터 응답에 sampleData/sampleGlobal/states 등 전 블록이 포함된다
     * ("골격 → 정식 응답" 이행). 파일 미작성 시 spec=null 폴백.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse 편집기 스펙 응답
     */
    public function serveEditorSpec(string $identifier): JsonResponse
    {
        // 분할 editor-spec.json 은 manifest + `$include` 블록으로 구성된다.
        // 활성 디렉토리만 기준으로 합본한 단일 spec 을 반환한다(_bundled 폴백 없음).
        // 비활성 템플릿도 편집 가능하므로 status 가드는 없다. 미분할 파일은
        // 원본 반환(하위 호환), 미존재 시 null.
        $spec = EditorSpecAssembler::assemble(
            base_path("templates/{$identifier}/editor-spec.json")
        );

        $message = $spec === null
            ? __('templates.messages.editor_spec_empty')
            : __('templates.messages.editor_spec_retrieved');

        return $this->success($message, ['identifier' => $identifier, 'spec' => $spec]);
    }

    /**
     * 편집기 프리뷰 전용 CSS 서빙 — 다크 셀렉터를 프리뷰 마커로 치환.
     *
     * 관리자 admin 환경이 다크 테마면 `<html class="dark">` 가 조상으로 남아, 프리뷰
     * 프레임에서 `.dark` 를 빼도(라이트 토글) Tailwind `.dark &` 가 활성돼 프리뷰가
     * 라이트로 격리되지 않는다. 이를 해소하기 위해, 편집기 진입 시에만 components.css 의
     * 다크 조상 셀렉터(`.dark`)를 프리뷰 전용 마커(`.g7le-preview-dark`)로 치환해 서빙한다.
     * 일반 사용자 페이지 CSS(public serveAsset)는 원본 그대로 → 사용자 페이지 100% 무영향.
     *
     * 치환 규칙은 템플릿 editor-spec 의 `darkMode.previewIsolation`(rewriteSelector →
     * replaceWith)에서 가져온다(라이브러리 중립). 미선언/`strategy:none` 이면 원본 그대로.
     * 변환 결과는 템플릿+확장 캐시 버전 키로 캐시(대용량 CSS 매요청 재가공 방지). 치환 실패
     * 또는 CSS 부재 시 원본/빈 응답으로 안전 폴백한다. CSS·editor-spec 은 설치본만 읽는다 —
     * 설치본에 CSS 가 없으면 배포 원본(`_bundled`)을 대신 서빙하지 않고 빈 CSS 로 응답한다
     * (편집기 부팅은 계속되고 프리뷰만 스타일 없이 보인다).
     *
     * @param  string  $identifier  템플릿 식별자
     * @return Response 변환된 CSS 응답 (text/css)
     */
    public function serveEditorCss(string $identifier)
    {
        // 설치본 CSS 만 본다 — 설치본에 없으면 배포 원본으로 대신하지 않고 빈 CSS 로 응답한다.
        $cssPath = $this->installedTemplatePath($identifier, 'dist/css/components.css');
        if (! file_exists($cssPath)) {
            $cssPath = null;
        }

        if ($cssPath === null) {
            // CSS 부재 — 빈 CSS 폴백(편집기 부팅이 실패하지 않도록 200).
            return $this->inlineContentResponse('', 'text/css; charset=UTF-8');
        }

        // 코어 소유 키(`template.*`)는 CoreCacheDriver 직접 생성으로 다룬다 — `app(CacheInterface)`
        // 바인딩은 확장 컨텍스트로 누수될 수 있어(메모리 feedback_core_cache_no_container_binding)
        // 코어 캐시 store 를 빗나갈 수 있다.
        $cache = CacheDriverFactory::core();
        $cacheVersion = ExtensionStaticCacheService::getExtensionCacheVersion();
        // 캐시 키 — 템플릿 + 확장 캐시 버전 + 파일 mtime(빌드 변경 즉시 무효화).
        // mtime 을 읽지 못하면 키를 만들지 않고 캐시를 **거치지 않는다** (아래 헬퍼 참조).
        $cacheKey = $this->editorCssCacheKey($identifier, $cacheVersion, $cssPath);

        if ($cacheKey !== null) {
            $cached = $cache->get($cacheKey);
            if (is_string($cached)) {
                return $this->inlineContentResponse($cached, 'text/css; charset=UTF-8');
            }
        }

        $css = (string) file_get_contents($cssPath);

        // editor-spec 의 darkMode.previewIsolation 로 치환 규칙 해석.
        $isolation = $this->resolveDarkPreviewIsolation($identifier);
        if ($isolation !== null) {
            $css = $this->rewriteDarkSelectors($css, $isolation['rewrite'], $isolation['replace']);
            // @layer 평탄화 — CSS cascade-layer 를 쓰는 라이브러리(예 Tailwind v4)에서, 편집기
            // 프리뷰 CSS 가 어드민 호스트 CSS 와 같은 `@layer` 이름을 공유하면 cross-build 레이어
            // 우선순위 충돌로 프리뷰의 다크 규칙이 적용되지 않는다(브라우저 실측 확인). 편집기 CSS 는
            // 프리뷰 전용 + 마지막 로드이므로, 레이어 래퍼를 제거해 전부 unlayered(최고 우선순위,
            // 파일 내 소스 순서 보존)로 만들어 호스트 레이어드 규칙을 확실히 이긴다. 라이브러리
            // 특성이므로 템플릿이 `previewIsolation.flattenLayers: true` 로 명시 옵트인할 때만 수행한다
            // (라이브러리 중립 — @layer 비사용 CSS 는 평탄화 불필요).
            if ($isolation['flattenLayers']) {
                $css = $this->flattenCssLayers($css);
            }
        }

        // 변환 결과 캐시(실패해도 원본을 그대로 캐시 — 매요청 재가공 방지).
        if ($cacheKey !== null) {
            $cache->put($cacheKey, $css, 3600);
        }

        // 세 응답 모두 코어 헬퍼를 지난다 — 파일 서빙 응답 계약(유형 선언 + `nosniff`)은 그
        // 한 곳이 붙인다. 종전에는 `response()->header()` 로 직접 만들어 이 통로만 `nosniff`
        // 가 빠져 있었다.
        return $this->inlineContentResponse($css, 'text/css; charset=UTF-8');
    }

    /**
     * 편집기 CSS 변환 결과의 캐시 키를 만듭니다. mtime 을 읽지 못하면 `null` 입니다.
     *
     * 종전에는 `(int) @filemtime()` 이라 조회 실패(`false`)가 `m0` 으로 접혔다. 그러면
     * 실패한 요청들이 **하나의 키**를 공유해, 어느 시점의 변환 결과든 그 키에 한 번
     * 들어가면 빌드가 바뀌어도 1시간 동안 그대로 나간다 — mtime 을 키에 넣은 이유
     * (빌드 변경 즉시 무효화)가 그 자리에서 사라진다. 오류도 로그도 없다. 조회 실패는
     * 키를 만들지 않아 호출부가 캐시를 읽지도 쓰지도 않게 한다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  int  $cacheVersion  확장 캐시 버전
     * @param  string  $cssPath  CSS 파일 절대 경로
     * @return string|null 캐시 키, mtime 조회 실패 시 null
     */
    protected function editorCssCacheKey(string $identifier, int $cacheVersion, string $cssPath): ?string
    {
        $mtime = @filemtime($cssPath);

        if ($mtime === false) {
            return null;
        }

        return "template.editor_css.{$identifier}.v{$cacheVersion}.m{$mtime}";
    }

    /**
     * 템플릿 editor-spec 의 `darkMode.previewIsolation` 치환 규칙 해석.
     *
     * 설치본 editor-spec.json 만 읽는다. 설치본에 파일이 없거나 JSON 이 깨져 있으면
     * 배포 원본을 대신 읽지 않고 null(치환 없음)을 돌려준다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array{rewrite: string, replace: string, flattenLayers: bool}|null 치환 규칙, 미선언/none 이면 null
     */
    private function resolveDarkPreviewIsolation(string $identifier): ?array
    {
        // 설치본 editor-spec.json 만 본다 — 없으면 치환 규칙 미선언과 같게 취급(원본 CSS 그대로).
        $path = $this->installedTemplatePath($identifier, 'editor-spec.json');
        if (! file_exists($path)) {
            return null;
        }

        $spec = json_decode((string) file_get_contents($path), true);
        if (! is_array($spec)) {
            return null;
        }
        $dark = $spec['darkMode'] ?? null;
        if (! is_array($dark)) {
            return null;
        }
        $strategy = $dark['strategy'] ?? null;
        if ($strategy === 'none') {
            return null;
        }
        $iso = $dark['previewIsolation'] ?? null;
        if (! is_array($iso)) {
            return null;
        }
        $rewrite = $iso['rewriteSelector'] ?? null;
        $replace = $iso['replaceWith'] ?? null;
        if (is_string($rewrite) && $rewrite !== '' && is_string($replace) && $replace !== '') {
            return [
                'rewrite' => $rewrite,
                'replace' => $replace,
                // @layer 평탄화는 라이브러리 특성(CSS @layer cascade-layer 사용 시 cross-build
                // 우선순위 충돌)이라 템플릿이 명시 옵트인할 때만 수행한다(라이브러리 중립).
                'flattenLayers' => ($iso['flattenLayers'] ?? false) === true,
            ];
        }

        return null;
    }

    /**
     * CSS 텍스트의 다크 조상 셀렉터를 프리뷰 마커로 안전 치환.
     *
     * 조상 셀렉터(`.dark` 가 후손 결합자/그룹 경계 앞)만 치환하고, 유틸리티 클래스
     * 자체(`.dark\:bg-x` — 이스케이프 콜론)는 건드리지 않는다. 경계 = 공백/`,`/`)`/`{`/`>`/`~`/`+`.
     *
     * @param  string  $css  원본 CSS
     * @param  string  $rewrite  원본 다크 셀렉터(예 `.dark`)
     * @param  string  $replace  치환 마커(예 `.g7le-preview-dark`)
     * @return string 치환된 CSS (치환 실패 시 원본)
     */
    private function rewriteDarkSelectors(string $css, string $rewrite, string $replace): string
    {
        // `.dark` 다음에 셀렉터 경계 문자(공백/조합자/그룹 경계)가 오는 경우만 치환.
        // `.dark\:` (유틸리티 클래스 — 이스케이프된 콜론)는 lookahead 가 `\` 라 매칭 안 됨.
        $pattern = '/'.preg_quote($rewrite, '/').'(?=[\s,){>~+])/';
        $result = preg_replace($pattern, $replace, $css);

        // preg 실패(null) 시 원본 폴백 — 프리뷰가 깨지지 않도록.
        return is_string($result) ? $result : $css;
    }

    /**
     * CSS 의 `@layer NAME { ... }` 층 이름을 프리뷰 층 `g7-preview` 하나로 모은다.
     *
     * Tailwind v4 는 규칙을 `@layer theme/base/components/utilities` 로 감싼다. 편집기
     * 프리뷰 CSS 와 어드민 호스트 CSS 가 같은 레이어 이름을 쓰면 cross-build 레이어 우선순위
     * 충돌로 프리뷰 규칙이 적용되지 않을 수 있다. 그래서 프리뷰의 층 이름을 관리자 화면에 없는 이름 하나로
     * 합친다. 규칙 자체와 소스 순서는 보존하므로 파일 내 cascade 는 불변.
     *
     * 층 래퍼를 벗겨 층 없는 규칙으로 두면 템플릿 초기화(`*{border:0 solid}`·`h1{font-size:inherit}`)가 확장 CSS 의
     * 의미 칸(`@layer g7-extension`)까지 이겨 프리뷰의 확장 화면 테두리·제목 크기가 사라진다(issue816 실측:
     * 메모 카드 테두리 1px→0, 제목 24px→13px). 관리자 화면 머리가 템플릿 CSS 뒤에
     * `@layer g7-preview, g7-extension;` 으로 순서를 정하므로, 이 층은 어드민 호스트의 층 규칙보다 위·확장 의미
     * 칸보다 아래에 놓인다. 층 밖에 있던 템플릿 규칙은 층 밖에 그대로 남아, 사용자 화면처럼 확장 의미 칸을 이긴다.
     * 순서 선언(`@layer a, b;`)은 지운다 — 남기면 관리자 화면에 없는 이름이 확장 의미 칸 뒤에 새 층으로 생긴다.
     *
     * @param  string  $css  치환 완료된 CSS
     * @return string 층 이름을 프리뷰 층으로 모은 CSS
     */
    private function flattenCssLayers(string $css): string
    {
        // 층 스캔은 확장 CSS 서빙과 같은 구현을 쓴다(주석·문자열·이스케이프를 건너뛴다).
        return CssLayerFlattener::mergeInto($css, self::PREVIEW_LAYER);
    }

    /**
     * 다국어 데이터 서빙 (활성/비활성 무관).
     *
     * `TemplateService::getLanguageDataWithModules` 는 활성 검증이 있으므로,
     * 편집기 admin 경로는 본 메서드에서 활성 검증을 우회해 설치본 lang 파일을 직접 읽는다.
     * 설치본에 해당 로케일 파일이 없으면 배포 원본(`_bundled`)을 대신 읽지 않고 빈 객체로
     * 응답한다 — 로케일 파일 부재는 그 로케일을 제공하지 않는 템플릿의 정상 상태다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $locale  로케일
     * @return JsonResponse 다국어 데이터 응답 (파일 부재 시 빈 객체)
     */
    public function serveLanguage(string $identifier, string $locale): JsonResponse
    {
        $path = $this->installedTemplatePath($identifier, "lang/{$locale}.json");

        if (file_exists($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            if (is_array($data)) {
                return $this->success(__('templates.messages.language_retrieved'), $data);
            }
        }

        // 다국어 파일 부재 — 빈 객체 폴백
        return $this->success(__('templates.messages.language_empty'), []);
    }

    /**
     * 레이아웃 편집기 표시 권한 후보 서빙.
     *
     * 코어 + 활성 확장 권한 전체를 `{key, name}` 목록으로 반환한다. 편집기 진입 권한
     * (`core.templates.layouts.edit`) 가드 하에서만 노출되므로, 권한 카탈로그가 모든
     * admin 페이지에 상시 노출되던 종전 방식(`G7Config.permissions`)보다 노출 범위가
     * 편집기로 한정된다. 후보 미존재/조회 실패 시 빈 목록 → TagInput "+ 추가" 디그레이드.
     *
     * @param  string  $identifier  템플릿 식별자 (라우트 일관성용 — 후보는 전역 권한)
     * @return JsonResponse 권한 후보 목록 응답
     */
    public function servePermissionCandidates(string $identifier): JsonResponse
    {
        $candidates = $this->permissionService->getPermissionCandidates(app()->getLocale());

        return $this->success(
            __('templates.messages.config_retrieved'),
            ['identifier' => $identifier, 'permissions' => $candidates],
        );
    }

    /**
     * 템플릿 설치본 안의 파일 절대 경로를 만든다.
     *
     * 편집기 서빙은 설치본(`templates/{id}`)만 읽는다 — 배포 원본(`templates/_bundled/{id}`)은
     * 설치·업데이트의 입력일 뿐 편집 대상이 아니다. 경로 조립을 한 곳에 모아 서빙 메서드마다
     * 원본 후보를 덧붙이는 폴백이 다시 생기지 않게 한다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $relative  설치본 루트 기준 상대 경로 (예: 'dist/css/components.css' → `templates/{id}/dist/css/components.css`)
     * @return string 설치본 파일 절대 경로
     */
    private function installedTemplatePath(string $identifier, string $relative): string
    {
        return base_path("templates/{$identifier}/{$relative}");
    }
}
