<?php

namespace App\Http\Controllers\Api\Public;

use App\Contracts\Extension\CacheInterface;
use App\Extension\Traits\ClearsTemplateCaches;
use App\Helpers\InlineMediaPolicy;
use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Http\Controllers\Concerns\ServesRewritableCssAssets;
use App\Http\Requests\Public\Template\ServeEditorSpecBundleRequest;
use App\Http\Requests\Public\Template\ServeTemplateAssetRequest;
use App\Models\TemplateLayoutAttachment;
use App\Services\EditorSpecBundleService;
use App\Services\TemplateLayoutAttachmentService;
use App\Services\TemplateService;
use App\Support\LayoutMarkup\EmptyMap;
use App\Thumbnails\Providers\LayoutAttachmentSourceProvider;
use App\Thumbnails\ThumbnailResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * 공개 템플릿 API 컨트롤러
 */
class PublicTemplateController extends PublicBaseController
{
    use ClearsTemplateCaches;
    use ServesRewritableCssAssets;

    /**
     * PublicTemplateController 생성자
     *
     * @param  TemplateService  $templateService  템플릿 서비스
     * @param  TemplateLayoutAttachmentService  $layoutAttachmentService  레이아웃 첨부 서비스
     * @param  ThumbnailResponder  $thumbnails  썸네일 응답기 (size·w 요청을 원본 응답보다 먼저 받는다)
     * @param  EditorSpecBundleService  $editorSpecBundleService  편집기 스펙 묶음 서비스
     */
    public function __construct(
        private TemplateService $templateService,
        private TemplateLayoutAttachmentService $layoutAttachmentService,
        private ThumbnailResponder $thumbnails,
        private EditorSpecBundleService $editorSpecBundleService,
    ) {
        parent::__construct();
    }

    /**
     * 템플릿 라우트 정보 조회 (활성화된 모듈의 routes 포함)
     *
     * @param  string  $identifier  템플릿 식별자 (vendor-name 형식)
     * @return JsonResponse|Response 라우트 정보 응답 (`?v` 명시 + If-None-Match 일치 시 304)
     */
    public function getRoutes(string $identifier): JsonResponse|Response
    {
        // API 사용량 기록
        $this->logApiUsage('templates.routes', ['identifier' => $identifier]);

        // 비활성 템플릿은 캐시를 읽기 전에 막는다 — 미리보기 허가로만 내주는 응답은 캐시에 남기지도 읽지도 않는다(Q16)
        if ($this->templateService->blocksPublicServing($identifier)) {
            return $this->notFound(__('templates.errors.not_found', ['template' => $identifier]));
        }
        $previewOnly = $this->templateService->servesOnlyByPreviewGrant($identifier);

        // 서버 캐시 키는 **서버 현재** 확장 캐시 버전으로만 조립한다 (레이아웃 서빙과 같은 규율).
        // 클라이언트 `?v` 를 키에 넣으면 미인증 요청이 `?v=1,2,3,…` 로 서버 캐시 엔트리를 무한히
        // 늘려 디스크를 고갈시킨다 (KVE-2026-2336). `?v` 는 아래 HTTP 캐시 정책 판단에만 쓴다.
        $rawVersion = request()->query('v');
        $cacheVersion = self::getExtensionCacheVersion();

        // 확장 업데이트 중에는 활성 디렉토리가 잠시 비어 그 모듈의 라우트가 통째로 빠진다.
        // 그 순간의 응답을 버전 키에 캐시하면 업데이트가 끝난 뒤에도 캐시가 만료될 때까지
        // 해당 모듈의 모든 화면이 404 로 남는다 — 버전은 이미 올라간 뒤라 스스로 회복되지 않는다.
        // 따라서 열화 스냅샷은 그대로 응답하되 캐시에 남기지 않는다.
        $buildRoutes = function () use ($identifier) {
            // 응답 전용 — routes.json 의 빈 맵 `{}` 를 보존한다
            $result = $this->templateService->getRoutesDataWithModules($identifier, preserveEmptyMaps: true);

            if (! $result['success']) {
                return ['error' => $result['error']];
            }

            return ['success' => true, 'data' => $result['data']];
        };

        $cacheKey = "template.routes.{$identifier}.v{$cacheVersion}";
        $cache = app(CacheInterface::class);
        $routesData = $previewOnly ? null : $cache->get($cacheKey);

        if ($routesData === null) {
            $routesData = $buildRoutes();

            if ($previewOnly) {
                // 미리보기 허가로만 내주는 비활성 템플릿 — 캐시하지 않는다
            } elseif ($this->templateService->lastRouteMergeWasDegraded()) {
                Log::warning('라우트 병합이 열화 상태여서 캐시하지 않습니다 (확장 업데이트 진행 중 추정)', [
                    'template' => $identifier,
                    'cache_version' => $cacheVersion,
                ]);
            } elseif (! isset($routesData['error'])) {
                // 에러 결과(미존재 식별자 등)는 캐시하지 않는다 — cached() 헬퍼와 같은 규율.
                // 임의 식별자 요청이 에러 스텁 엔트리를 쌓지 않고, 일시적 상태의 에러가 박제되지 않는다.
                $cache->put($cacheKey, $routesData, 3600);
            }
        }

        // 에러 응답 처리
        if (isset($routesData['error'])) {
            return match ($routesData['error']) {
                'template_not_found' => $this->notFound(
                    __('templates.errors.not_found', ['template' => $identifier])
                ),
                'routes_not_found' => $this->notFound(
                    __('templates.errors.routes_not_found')
                ),
                'invalid_json' => $this->error(
                    __('templates.errors.invalid_json'),
                    500
                ),
                default => $this->error(__('templates.errors.unknown_error'), 500),
            };
        }

        // data 키 누락 시 기본 구조 반환 (캐시 오류 방어)
        if (! isset($routesData['data'])) {
            return $this->error(__('templates.errors.invalid_cache_data'), 500);
        }

        // 버전 키드 URL(`?v` 명시)은 bump 시 URL 자체가 바뀌므로 조건부 공개 캐시가 안전하다.
        // 무버전 요청(핸드셰이크 폴백 등)은 종전대로 캐시 헤더 없이 신선 응답 (공개 #122 작업 D).
        // 열화 스냅샷은 공개 캐시 금지 — 서버측 캐시 회피와 동일 규율로, 같은 `?v`
        // URL 에 public max-age 가 붙으면 브라우저/CDN 이 열화 응답을 1시간 박제한다
        // (버전은 이미 올라간 뒤라 스스로 회복되지 않음. 정적 게시의 열화 제외와 대칭).
        if ($previewOnly) {
            return $this->previewOnlyResponse($this->success(__('templates.messages.routes_retrieved'), $routesData['data']));
        }

        if ($rawVersion !== null && ! $this->templateService->lastRouteMergeWasDegraded()) {
            return $this->successWithCache('templates.messages.routes_retrieved', $routesData['data'], 3600);
        }

        return $this->success(
            __('templates.messages.routes_retrieved'),
            $routesData['data']
        );
    }

    /**
     * 템플릿 정적 파일 서빙
     *
     * @param  ServeTemplateAssetRequest  $request  요청 (FormRequest 검증, 파일 경로 `path` 포함)
     * @param  string  $identifier  템플릿 식별자
     * @return BinaryFileResponse|JsonResponse|Response 파일 응답 또는 에러
     */
    public function serveAsset(ServeTemplateAssetRequest $request, string $identifier): BinaryFileResponse|JsonResponse|Response
    {
        // 파일 경로는 FormRequest 에서 받는다 — 확장자 모드는 `{path}` 라우트 세그먼트,
        // 확장자 없는 모드는 `?file=` 쿼리로 오며 prepareForValidation() 이 이를 흡수한다.
        $path = (string) $request->validated('path');

        // FormRequest에서 이미 보안 검증 완료
        // API 사용량 기록
        $this->logApiUsage('templates.assets', ['identifier' => $identifier, 'path' => $path]);

        // Service에서 파일 경로 조회 (검증은 FormRequest에서 완료됨)
        $result = $this->templateService->getAssetFilePath($identifier, $path);

        // 에러 처리
        if (! $result['success']) {
            return match ($result['error']) {
                'template_not_found' => $this->notFound(__('templates.errors.not_found', ['template' => $identifier])),
                'file_not_found' => $this->notFound(__('templates.errors.file_not_found')),
                'file_type_not_allowed' => $this->forbidden(__('templates.errors.file_type_not_allowed')),
                default => $this->error(__('templates.errors.unknown_error'), 500),
            };
        }

        // 파일 반환 (ETag 및 환경별 캐싱 헤더 포함).
        // CSS 는 안의 상대 참조를 절대 자산 URL 로 치환해 내보낸다 — 확장자 없는 모드에서
        // 상대 해석이 어긋나 글꼴·아이콘이 404 가 되기 때문이다.
        // 미리보기 허가로만 내주는 비활성 템플릿 자원은 공유·장기 캐시에 남기지 않는다
        return $this->previewAwareResponse($identifier, $this->rewritableAssetResponse(
            $result['filePath'],
            $result['mimeType'],
            'templates',
            $identifier,
            $path,
            31536000
        ));
    }

    /**
     * 컴포넌트 정의 파일 서빙
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse|Response 컴포넌트 정의 응답 (If-None-Match 일치 시 304)
     */
    public function serveComponents(string $identifier): JsonResponse|Response
    {
        // API 사용량 기록
        $this->logApiUsage('templates.components', ['identifier' => $identifier]);

        // Service에서 파일 경로 조회 및 검증
        $result = $this->templateService->getComponentsFilePath($identifier);

        // 에러 처리
        if (! $result['success']) {
            return match ($result['error']) {
                'template_not_found' => $this->notFound(__('templates.errors.not_found', ['template' => $identifier])),
                'components_not_found' => $this->notFound(__('templates.errors.components_not_found')),
                default => $this->error(__('templates.errors.unknown_error'), 500),
            };
        }

        // JSON 파싱 및 반환
        // props 매니페스트의 빈 맵을 `{}` 로 응답하도록 보존해 읽는다
        $components = EmptyMap::decodePreserving((string) file_get_contents($result['componentsPath']));

        if ($this->templateService->servesOnlyByPreviewGrant($identifier)) {
            // audit:allow response-helper-bypass reason: 부품 정의는 봉투 없는 원형 JSON 계약(아래 cachedJsonResponse 와 같은 모양) — 미리보기 허가 응답만 캐시 금지
            return $this->previewOnlyResponse(response()->json($components));
        }

        return $this->cachedJsonResponse($components, 3600);
    }

    /**
     * 템플릿 설정 파일 서빙 (template.json)
     *
     * error_config 등 템플릿 메타데이터를 프론트엔드에 제공합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse 템플릿 설정 응답
     */
    public function serveConfig(string $identifier): JsonResponse
    {
        // API 사용량 기록
        $this->logApiUsage('templates.config', ['identifier' => $identifier]);

        // 캐싱된 template.json 읽기 (1시간 유효) — 셸 인라인(`expose`)과 같은 캐시를 쓰도록 서비스 한 곳에 둔다
        $configData = $this->templateService->getTemplateConfigData($identifier);

        // 에러 응답 처리
        if (isset($configData['error'])) {
            return match ($configData['error']) {
                'template_not_found' => $this->notFound(
                    __('templates.errors.not_found', ['template' => $identifier])
                ),
                'config_not_found' => $this->notFound(
                    __('templates.errors.template_json_not_found')
                ),
                'invalid_json' => $this->error(
                    __('templates.errors.invalid_json'),
                    500
                ),
                default => $this->error(__('templates.errors.unknown_error'), 500),
            };
        }

        // 캐시 버전을 응답에 포함하여 프론트엔드가 API 호출 시 사용하도록 함
        $responseData = $configData['data'];
        $responseData['cache_version'] = self::getExtensionCacheVersion();

        $response = $this->success(
            __('templates.messages.config_retrieved'),
            $responseData
        );

        return $this->templateService->servesOnlyByPreviewGrant($identifier) ? $this->previewOnlyResponse($response) : $response;
    }

    /**
     * 템플릿 다국어 파일 서빙 (활성화된 모듈의 다국어 데이터 포함)
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $locale  로케일 (ko, en 등)
     * @return JsonResponse|Response 다국어 데이터 응답 (If-None-Match 일치 시 304)
     */
    public function serveLanguage(string $identifier, string $locale): JsonResponse|Response
    {
        // API 사용량 기록
        $this->logApiUsage('templates.language', [
            'identifier' => $identifier,
            'locale' => $locale,
        ]);

        // 서버 캐시 키는 서버 현재 확장 캐시 버전으로만 조립한다 (getRoutes 와 동일 — KVE-2026-2336).
        // 클라이언트 `?v` 는 브라우저 HTTP 캐시 좌표일 뿐 서버 키의 근거가 아니다.
        $cacheVersion = self::getExtensionCacheVersion();

        // 비활성 템플릿은 캐시를 읽기 전에 막는다 — 미리보기 허가로만 내주는 응답은 캐시에 남기지도 읽지도 않는다(Q16)
        if ($this->templateService->blocksPublicServing($identifier)) {
            return $this->notFound(__('templates.errors.not_found', ['template' => $identifier]));
        }
        $previewOnly = $this->templateService->servesOnlyByPreviewGrant($identifier);

        $build = function () use ($identifier, $locale) {
            // Service에서 템플릿 + 모듈 다국어 데이터 병합 조회
            $result = $this->templateService->getLanguageDataWithModules($identifier, $locale);

            // 에러 처리
            if (! $result['success']) {
                return ['error' => $result['error']];
            }

            return ['success' => true, 'data' => $result['data']];
        };

        // 캐싱된 응답 반환 (1시간 유효)
        $languageData = $previewOnly
            ? $build()
            : $this->cached("template.language.{$identifier}.{$locale}.v{$cacheVersion}", $build, 3600);

        // 에러 응답 처리
        if (isset($languageData['error'])) {
            return match ($languageData['error']) {
                'template_not_found' => $this->notFound(
                    __('templates.errors.not_found', ['template' => $identifier])
                ),
                // 형식 위반(invalid_locale)도 "지원하지 않는 언어" 로 404 — 500 이 아니다 (공개 #148)
                'locale_not_supported', 'invalid_locale' => $this->notFound(
                    __('templates.errors.locale_not_supported', [
                        'template' => $identifier,
                        'locale' => $locale,
                    ])
                ),
                'file_not_found' => $this->notFound(
                    __('templates.errors.language_file_not_found', ['locale' => $locale])
                ),
                'invalid_json' => $this->error(
                    __('templates.errors.invalid_json'),
                    500
                ),
                default => $this->error(__('templates.errors.unknown_error'), 500),
            };
        }

        if ($previewOnly) {
            // audit:allow response-helper-bypass reason: 언어 데이터는 봉투 없는 원형 JSON 계약(아래 cachedJsonResponse 와 같은 모양) — 미리보기 허가 응답만 캐시 금지
            return $this->previewOnlyResponse(response()->json($languageData['data']));
        }

        // 성공 응답 (JSON 데이터 직접 반환, 래핑 없음)
        return $this->cachedJsonResponse($languageData['data'], 3600);
    }

    /**
     * 편집기 스펙 조회 — 템플릿 editor-spec.json 파일 반환
     *
     * Phase 3 S5a-1 에서 `nesting` 블록이 추가되었다. 본 엔드포인트는
     * 설치본의 editor-spec.json 만 읽어 반환한다(배포 원본 폴백 없음).
     * 파일 미존재 시 spec=null 로 폴백 (편집기는 spec 미제공 안내).
     *
     * @param  string  $identifier  템플릿 식별자
     * @return JsonResponse 편집기 스펙 응답
     */
    public function serveEditorSpec(string $identifier): JsonResponse
    {
        $this->logApiUsage('templates.editor_spec', ['identifier' => $identifier]);

        // 분할 editor-spec.json 은 manifest + `$include` 블록으로 구성된다.
        // 활성 디렉토리만 기준으로 합본한 단일 spec 을 반환한다(_bundled 폴백 없음).
        // 합본 결과는 분할 전 단일 파일과 동일 형태(프론트엔드 로더 무영향).
        // 미분할 파일은 원본 반환(하위 호환), 미존재 시 null.
        // 묶음 엔드포인트(serveEditorSpecBundle)와 같은 판정 메서드를 쓴다 — 두 경로의 내용이 갈라지지 않게.
        //
        // 설치되어 있고 **켜진** 템플릿만 낸다 (공개 #167). 종전에는 상태를 아예 보지 않아 설치된 모든 템플릿의
        // 편집기 명세가 무인증으로 공개됐고(모듈·플러그인은 활성만 내준다 — 같은 자리의 비대칭), 없는 식별자도
        // 200 이라 「설치돼 있지만 명세 없음」과 「아예 없음」이 구별되지 않았다. 꺼진 템플릿 명세는 관리자 인증
        // 경로(`api.admin.templates.editor-spec`)가 낸다.
        $result = $this->editorSpecBundleService->publicTemplateEditorSpec($identifier);

        if (! $result['success']) {
            return $this->notFound(__('templates.errors.not_found', ['template' => $identifier]));
        }

        $spec = $result['spec'];

        $message = $spec === null
            ? __('templates.messages.editor_spec_empty')
            : __('templates.messages.editor_spec_retrieved');

        return $this->success(
            $message,
            [
                'identifier' => $identifier,
                'spec' => $spec,
            ]
        );
    }

    /**
     * 편집기 스펙 묶음 조회 — 활성 모듈·플러그인과 템플릿의 editor-spec 을 한 응답으로 반환
     *
     * 레이아웃 편집기가 확장마다 개별 엔드포인트를 부르던 것을 한 요청으로 묶는다. 항목마다
     * 개별 엔드포인트와 같은 판정을 한다(모듈·플러그인은 활성만, 설치본만 읽기, 템플릿은 설치본만).
     * 한 항목이 실패해도 나머지는 낸다 — 항목의 `status`(200·404·500)와 `error` 로 부분 실패를 표시하고
     * 응답 자체는 200 이다. 개별 엔드포인트(`{identifier}/editor-spec`)는 서드파티 호환을 위해 그대로 둔다.
     *
     * @param  ServeEditorSpecBundleRequest  $request  검증된 요청 (`modules[]`·`plugins[]`)
     * @param  string  $identifier  편집 대상 템플릿 식별자
     * @return JsonResponse 편집기 스펙 묶음 응답 (`data.items`)
     */
    public function serveEditorSpecBundle(ServeEditorSpecBundleRequest $request, string $identifier): JsonResponse
    {
        $moduleIds = $request->moduleIdentifiers();
        $pluginIds = $request->pluginIdentifiers();

        $this->logApiUsage('templates.editor_spec_bundle', [
            'identifier' => $identifier,
            'modules' => count($moduleIds),
            'plugins' => count($pluginIds),
        ]);

        $items = $this->editorSpecBundleService->buildBundle($identifier, $moduleIds, $pluginIds);

        return $this->success(
            __('templates.messages.editor_spec_retrieved'),
            [
                'identifier' => $identifier,
                'items' => $items,
            ]
        );
    }

    /**
     * 레이아웃 첨부 이미지 파일 서빙.
     *
     * 발행된 배경 이미지는 일반 사이트 방문자에게도 로드되어야 하므로 인증 불필요한
     * 공개 엔드포인트로 둔다. 첨부는 비공개 `attachments` 디스크에 저장되므로 직접
     * 공개 URL 이 없어, 본 라우트가 파일을 캐싱 헤더와 함께 인라인 스트림한다.
     * 첨부가 경로의 템플릿 소속이 아니거나 파일이 없으면 404.
     *
     * `?size={규격}`·`?w={숫자}` 가 붙으면 래스터 이미지는 썸네일로 낸다(완전 공개 원본 — 공개 썸네일 디스크).
     * 낼 수 없으면 원본에 `X-G7-Thumbnail: bypass:{사유}` 를 붙인다.
     *
     * @param  Request  $request  요청 (`size`·`w`)
     * @param  string  $identifier  템플릿 식별자
     * @param  TemplateLayoutAttachment  $attachment  라우트 모델 바인딩된 첨부
     * @return SymfonyResponse|JsonResponse 파일·썸네일 응답(200·304·302) 또는 404
     */
    // audit:allow controller-base-request-injection reason: 썸네일 파라미터(size·w)를 원문 쿼리로 판정한다(중복 키·배열 키 거부)
    public function serveFile(Request $request, string $identifier, TemplateLayoutAttachment $attachment): SymfonyResponse|JsonResponse
    {
        $serveInfo = $this->layoutAttachmentService->getServableResponse($identifier, $attachment);

        if ($serveInfo === null) {
            return $this->notFound('templates.layout_attachments.errors.not_found');
        }

        // 게이트(템플릿 소속 확인)를 지난 뒤, 원본 응답 바로 앞
        if ($thumbnail = $this->thumbnails->respond($request, LayoutAttachmentSourceProvider::sourceFor($attachment))) {
            return $thumbnail;
        }

        // 캐싱 헤더와 함께 응답 (레이아웃 캐시 TTL, 기본 24시간).
        // PublicAttachmentController 의 이미지 서빙과 동일한 streamedFileResponse(ETag/Cache-Control) 사용
        // — 행 disk 를 따르는 스토리지 스트림이라 S3 등 원격 디스크 행에서도 성립한다 (공개 #99).
        //
        // 수정 시각을 함께 넘긴다 — ETag 를 쓰지 않고 `If-Modified-Since` 로만 재검증하는
        // 프록시는 `Last-Modified` 가 없으면 매 요청 전문을 받아 간다. 값은 ETag 소스와
        // 같은 행 메타(`updated_at`)라 파일 stat 없이 결정적이다.
        //
        // 세 인자를 **명시**한다 — 형제 아홉 통로는 전부 넘기는데 이 통로만 생략하고 있었다
        // 셋 다 없어도 동작하는 축이라 오류로 드러나지 않는다:
        //  - `immutable: false` — 이 주소는 행 id 라 서버가 버전을 발급하지 않는다. 생략하면
        //    요청자가 붙인 `?v=1` 로 사용자 업로드물이 1년 immutable 로 나간다.
        //  - `mimeType` — 근거는 행 메타(`mime_type`)다. 스토리지 어댑터의 추정은 사본이다.
        //  - `skipCompression: true` — 사용자 업로드물이라 크기·건수가 유계가 아니다.
        //
        // 키 검증은 코어 헬퍼(`streamedFileResponseFromMeta()`)가 한다 — 서비스는 확장에 열려
        // 있어 「지금 구현이 채운다」는 방어가 아니다. `last_modified`·
        // `mime_type` 은 서비스 메타가 아니라 **행 메타**에서 직접 채운다 — ETag 소스와 같은
        // 행(`updated_at`)이라 파일 stat 없이 결정적이고, 스토리지 어댑터의 MIME 추정은 사본이다.
        //
        // 인라인은 래스터 이미지만, 그 외(SVG 등)는 다운로드로 — 파일 응답에 nosniff (KVE-2026-2366).
        // 메타 누락 500(JSON)은 그대로 둔다.
        $response = $this->streamedFileResponseFromMeta(
            [
                ...$serveInfo,
                'last_modified' => $attachment->updated_at?->getTimestamp(),
                'mime_type' => (string) $attachment->mime_type,
            ],
            (int) g7_core_settings('cache.layout_ttl', 86400),
            immutable: false,
            skipCompression: true,
            logContext: ['template' => $identifier, 'attachment_id' => $attachment->id]
        );

        if ($response instanceof JsonResponse) {
            return $response;
        }

        return ThumbnailResponder::markBypass(
            InlineMediaPolicy::harden($response, $attachment->mime_type, $attachment->original_name),
            $request
        );
    }

    /**
     * 그 템플릿이 미리보기 허가로만 내주는 비활성 템플릿이면 응답을 캐시 금지로 바꾸고, 아니면 그대로 돌려줍니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  SymfonyResponse  $response  자원 응답
     * @return SymfonyResponse 그대로이거나 캐시 금지 머리를 단 응답
     */
    private function previewAwareResponse(string $identifier, SymfonyResponse $response): SymfonyResponse
    {
        return $this->templateService->servesOnlyByPreviewGrant($identifier)
            ? $this->previewOnlyResponse($response)
            : $response;
    }

    /**
     * 미리보기 허가로만 내주는 비활성 템플릿 응답을 공유·장기 캐시에서 뺍니다.
     *
     * 공개 자원 응답은 `public, max-age` 로 나간다 — 같은 주소를 토큰 없는 방문자가 공유 캐시로 받지 않게 한다.
     *
     * @param  SymfonyResponse  $response  응답
     * @return SymfonyResponse 캐시 금지 머리를 단 응답
     */
    private function previewOnlyResponse(SymfonyResponse $response): SymfonyResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->remove('ETag');
        $response->headers->remove('Expires');

        return $response;
    }
}
