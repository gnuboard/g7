<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\LanguagePackScope;
use App\Enums\LayoutSyncMode;
use App\Exceptions\ExtensionOperationLockException;
use App\Exceptions\ModuleOperationException;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Helpers\IntegrationNotices;
use App\Extension\Layout\LayoutInstallSourceScope;
use App\Extension\Layout\LayoutSyncSummary;
use App\Extension\Settings\SettingsSyncSummary;
use App\Extension\Vendor\VendorMode;
use App\Helpers\PermissionHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use App\Http\Controllers\Concerns\HandlesExtensionUpdatePreview;
use App\Http\Controllers\Concerns\InjectsExtensionLanguagePacks;
use App\Http\Controllers\Concerns\OrchestratesCascadeInstall;
use App\Http\Controllers\Concerns\RebuildsSearchIndexOnDemand;
use App\Http\Controllers\Concerns\RespondsWithExtensionUpdateReport;
use App\Http\Controllers\Concerns\RespondsWithIntegrationNotices;
use App\Http\Requests\Extension\ChangelogRequest;
use App\Http\Requests\Module\ActivateModuleRequest;
use App\Http\Requests\Module\DeactivateModuleRequest;
use App\Http\Requests\Module\IndexModuleRequest;
use App\Http\Requests\Module\InstallModuleFromFileRequest;
use App\Http\Requests\Module\InstallModuleFromGithubRequest;
use App\Http\Requests\Module\InstallModuleRequest;
use App\Http\Requests\Module\PerformModuleUpdateRequest;
use App\Http\Requests\Module\PreviewModuleManifestRequest;
use App\Http\Requests\Module\RefreshModuleLayoutsRequest;
use App\Http\Requests\Module\UninstallModuleRequest;
use App\Http\Resources\ModuleCollection;
use App\Http\Resources\ModuleResource;
use App\Services\Extension\ExtensionInstallPreviewBuilder;
use App\Services\LanguagePack\LanguagePackBundledRegistrar;
use App\Services\LicenseService;
use App\Services\ModuleService;
use App\Services\TemplateService;
use App\Support\SafeExceptionMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;

/**
 * 관리자용 모듈 관리 컨트롤러
 *
 * 관리자가 시스템 모듈을 설치, 활성화, 비활성화, 제거할 수 있는 기능을 제공합니다.
 */
class ModuleController extends AdminBaseController
{
    use HandlesExtensionUpdatePreview;
    use InjectsExtensionLanguagePacks;
    use OrchestratesCascadeInstall;
    use RebuildsSearchIndexOnDemand;
    use RespondsWithExtensionUpdateReport;
    use RespondsWithIntegrationNotices;

    /**
     * 모듈 관리 API 컨트롤러를 생성합니다.
     *
     * @param  ModuleService  $moduleService  모듈 서비스
     * @param  TemplateService  $templateService  템플릿 서비스
     * @param  LicenseService  $licenseService  라이선스 서비스
     */
    public function __construct(
        private ModuleService $moduleService,
        private TemplateService $templateService,
        private LicenseService $licenseService
    ) {
        parent::__construct();
    }

    /**
     * 모든 모듈 목록을 조회합니다 (설치된 모듈과 미설치 모듈 포함).
     *
     * 페이지네이션 및 다중 검색 조건을 지원합니다.
     * - search: 단일 검색어 (이름, 식별자, 설명, 벤더 OR 검색)
     * - filters: 다중 검색 조건 (AND 조건)
     * - with[]: 추가 데이터 포함 (예: custom_menus)
     *
     * @param  IndexModuleRequest  $request  모듈 목록 조회 요청
     * @return JsonResponse 모듈 목록을 포함한 JSON 응답
     */
    public function index(IndexModuleRequest $request): JsonResponse
    {
        try {
            $responseData = $this->moduleService->getIndexData(
                $request->validated(),
                $request->hasWithOption('custom_menus')
            );

            // ModuleCollection 변환 (전체 모듈 목록 반환 시에만)
            $collection = new ModuleCollection(collect($responseData['data'] ?? []));
            if (! empty($responseData['data'])) {
                $responseData['data'] = $collection->toArray($request)['data'];
                $responseData['meta'] = $collection->with($request)['meta'];
            }
            // 권한은 결과 건수와 무관하다 — 0건(검색·필터 결과 없음)에도 실어야 머리말의 「수동 설치」·
            // 「업데이트 확인」이 권한자에게 잠기지 않는다(플러그인·템플릿 목록과 같은 계약).
            $responseData['abilities'] = $collection->resolveCollectionAbilities($request) + [
                // 카드 「언어팩 관리」는 다른 화면(언어팩)으로 가는 이동이라 그 화면의 조회 권한을 따로 싣는다 —
                // 목록 리소스의 abilityMap 에 섞으면 능력 플래그가 서로 다른 리소스를 가리키게 된다.
                'can_view_language_packs' => PermissionHelper::check('core.language_packs.read', $request->user()),
            ];

            return $this->success('module.fetch_success', $responseData);
        } catch (\Exception $e) {
            return $this->error('module.fetch_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 설치된 모듈만 조회합니다.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return JsonResponse 설치된 모듈 목록을 포함한 JSON 응답
     */
    // audit:allow controller-base-request-injection reason: GET 목록 조회. ModuleCollection::toArray($request)/with($request) 전달용
    public function installed(Request $request): JsonResponse
    {
        try {
            $modules = $this->moduleService->getInstalledModulesOnly();

            $collection = new ModuleCollection(collect($modules));

            return $this->success('module.fetch_success', [
                'data' => $collection->toArray($request)['data'],
                'meta' => $collection->with($request)['meta'],
            ]);
        } catch (\Exception $e) {
            return $this->error('module.fetch_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 미설치 모듈만 조회합니다.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return JsonResponse 미설치 모듈 목록을 포함한 JSON 응답
     */
    // audit:allow controller-base-request-injection reason: GET 목록 조회. ModuleCollection::toArray($request)/with($request) 전달용
    public function uninstalled(Request $request): JsonResponse
    {
        try {
            $modules = $this->moduleService->getUninstalledModulesOnly();

            $collection = new ModuleCollection(collect($modules));

            return $this->success('module.fetch_success', [
                'data' => $collection->toArray($request)['data'],
                'meta' => $collection->with($request)['meta'],
            ]);
        } catch (\Exception $e) {
            return $this->error('module.fetch_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 특정 모듈의 상세 정보를 조회합니다.
     *
     * @param  Request  $request  HTTP 요청 (attachLanguagePacks 의 Request 인자 전달용)
     * @param  string  $moduleName  모듈 식별자
     * @return JsonResponse 모듈 정보를 포함한 JSON 응답
     */
    // audit:allow controller-base-request-injection reason: GET 상세 조회. attachLanguagePacks($detail, scope, name, $request) 전달용
    public function show(Request $request, string $moduleName): JsonResponse
    {
        try {
            $moduleInfo = $this->moduleService->getModuleInfo($moduleName);

            if (! $moduleInfo) {
                return $this->error('module.not_found', 404, null, ['module' => $moduleName]);
            }

            // 상세 정보는 toDetailArray() 메서드 사용 + 지원 언어팩 주입
            $resource = new ModuleResource($moduleInfo);
            $detail = $this->attachLanguagePacks(
                $resource->toDetailArray(),
                LanguagePackScope::Module,
                $moduleName,
                $request,
            );

            return $this->success('module.fetch_success', $detail);
        } catch (\Exception $e) {
            return $this->error('module.fetch_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈 설치 cascade 프리뷰를 반환합니다 (의존 확장 + 동반 가능 번들 언어팩).
     *
     * 인스톨 모달 오픈 시 호출되어 사용자가 선택할 cascade 후보 트리를 노출합니다.
     * `manifest-preview` (POST + ZIP 업로드) 와는 다른 목적의 GET 식별자 기반 API.
     *
     * @param  string  $moduleName  모듈 식별자
     * @param  ExtensionInstallPreviewBuilder  $builder  프리뷰 빌더
     * @return JsonResponse cascade 프리뷰 응답
     */
    public function installPreview(string $moduleName, ExtensionInstallPreviewBuilder $builder): JsonResponse
    {
        try {
            $preview = $builder->build(LanguagePackScope::Module, $moduleName);

            return $this->success('module.fetch_success', $preview);
        } catch (\Exception $e) {
            return $this->error('module.fetch_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈을 시스템에 설치합니다.
     *
     * @param  InstallModuleRequest  $request  모듈 설치 요청 데이터
     * @return JsonResponse 설치된 모듈 정보를 포함한 JSON 응답
     */
    public function install(InstallModuleRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $moduleName = $validated['module_name'];
            $vendorMode = VendorMode::fromStringOrAuto(
                $validated['vendor_mode'] ?? null
            );

            // 동반 설치 항목마다 그 종류의 설치·활성화 권한을 먼저 확인한다 (설치 창 can_select 와 같은 판정)
            // 함께 고른 선택 연동 확장(7.1.4)도 같은 판정을 거친다 — 설치 창 연동 목록의 can_select 와 같다
            $denied = $this->findUnauthorizedCascadeSelection(
                array_merge($validated['dependencies'] ?? [], $validated['integrations'] ?? []),
                $validated['language_packs'] ?? []
            );
            if ($denied !== null) {
                return $this->forbidden('extensions.errors.cascade_permission_denied', [
                    'type' => __('extensions.cascade_types.'.$denied['type']),
                    'identifier' => $denied['identifier'],
                ]);
            }

            // cascade 1단계: 사용자가 선택한 의존 확장 사전 설치 (실패 시 abort)
            // 관리자 창 '고급 설정'의 레이아웃 설치 소스 — 이 요청 동안만 설정을 덮고 끝나면 되돌린다(CLI --layout-source 와 같은 자리).
            // 의존·연동·본체가 각자 작업 잠금을 잡았다 놓으며 캐시를 다시 구웠다 — 요청 전체에서 캐시마다 한 번만 굽는다.
            $module = LayoutInstallSourceScope::run($request->validated('layout_source'), function () use ($validated, $moduleName, $vendorMode, &$installFailureReason, &$integrationFailures) {
                return $this->withCoalescedCacheRebuilds(function () use ($validated, $moduleName, $vendorMode, &$installFailureReason, &$integrationFailures) {
                    $this->installSelectedDependencies($validated['dependencies'] ?? [], $vendorMode, 'module', $moduleName);

                    // cascade 1.5단계: 고른 선택 연동 확장을 의존 다음·본체 이전에 설치·활성화 (실패해도 본체는 계속, 7.1.4 D9)
                    $integrationFailures = $this->installSelectedIntegrations($validated['integrations'] ?? []);

                    // 불완전 설치 복구 재설치(force) — 터미널 install --force 와 같다. 생략하면 false(지금 동작)
                    return $this->moduleService->installModule($moduleName, $vendorMode, (bool) ($validated['force'] ?? false), $installFailureReason);
                });
            });

            if ($module) {
                // cascade 2단계: 동반 번들 언어팩 best-effort 설치
                $lpFailures = $this->installSelectedLanguagePacks($validated['language_packs'] ?? [], $lpAwaitingHost);

                $payload = (new ModuleResource($module))->toArray($request);
                $payload['language_pack_failures'] = $lpFailures;
                // 꺼진 채 설치돼 이 확장을 켤 때 함께 켜질 언어팩 — 화면이 안내 토스트로 알린다.
                $payload['language_packs_awaiting_host'] = $lpAwaitingHost;

                return $this->withIntegrationNotices(
                    $this->success('module.install_success', $payload, 201),
                    $this->buildIntegrationNotices('module', $moduleName, $integrationFailures ?? []),
                );
            } else {
                return $this->error('module.install_failed', 400, null, [
                    'error' => $this->withKeptDependencies($installFailureReason ?? __('modules.errors.unknown_error')),
                ]);
            }
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            // Service에서 이미 번역된 메시지를 errors에 포함하므로
            // 첫 번째 에러를 top-level message로 직접 사용 (이중 래핑 방지)
            $firstError = collect($e->errors())->flatten()->first()
                ?? __('module.install_failed', ['error' => SafeExceptionMessage::for($e)]);

            // 의존 버전 미달처럼 검증 예외로 끝나도 앞서 설치·활성화해 남긴 의존 확장을 함께 알린다 (D14)
            return $this->validationError($e->errors(), 'common.failure_reason', ['reason' => $this->withKeptDependencies($firstError)]);
        } catch (\Exception $e) {
            return $this->error('modules.installation_failed', 500, $e->getMessage(), [
                'error' => $this->withKeptDependencies(SafeExceptionMessage::for($e)),
            ]);
        }
    }

    /**
     * 모듈을 활성화합니다.
     *
     * force 파라미터가 없고 필요한 의존성이 충족되지 않은 경우 경고를 반환합니다.
     *
     * @param  ActivateModuleRequest  $request  모듈 활성화 요청 데이터
     * @return JsonResponse 활성화된 모듈 정보를 포함한 JSON 응답
     */
    public function activate(ActivateModuleRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $moduleName = $validated['module_name'];
            $force = $validated['force'] ?? false;

            $result = $this->moduleService->activateModule($moduleName, $force);

            // 경고 응답인 경우 (필요 의존성 미충족) - 활성화 실패로 처리
            if (isset($result['warning']) && $result['warning'] === true) {
                return $this->error('modules.activate_warning', 409, [
                    'warning' => true,
                    'missing_modules' => $result['missing_modules'] ?? [],
                    'missing_plugins' => $result['missing_plugins'] ?? [],
                    'message' => $result['message'],
                ]);
            }

            if ($result['success']) {
                $moduleInfo = $result['module_info'] ?? null;

                // 요구사항 7: 재활성화 시 cascade 비활성화됐던 언어팩 목록 응답에 포함 (요구사항 8: 빈 배열이면 모달 표시 안 함)
                $pendingLanguagePacks = app(LanguagePackBundledRegistrar::class)
                    ->getPendingForReactivation('module', $moduleName);

                if ($moduleInfo) {
                    return $this->withIntegrationNotices($this->success('module.activate_success', [
                        'module' => (new ModuleResource($moduleInfo))->resolve(),
                        'pending_language_packs' => $pendingLanguagePacks,
                        // 7.0 JSON 레이아웃의 깨진 조각 참조를 빈 자리로 등록한 경고 — 화면이 경고 토스트로 알린다
                        'layout_warnings' => $result['layout_warnings'] ?? [],
                    ]), IntegrationNotices::forExtension('module', $moduleName));
                }

                return $this->withIntegrationNotices($this->success('module.activate_success', array_merge($result, [
                    'pending_language_packs' => $pendingLanguagePacks,
                    'layout_warnings' => $result['layout_warnings'] ?? [],
                ])), IntegrationNotices::forExtension('module', $moduleName));
            } else {
                return $this->error('module.activate_failed', 400, null, [
                    'error' => $result['reason'] ?? __('modules.errors.unknown_error'),
                ]);
            }
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            // 서비스가 이미 번역·포장한 문구를 그대로 쓴다 (이중 래핑 방지)
            return $this->validationError(
                $e->errors(),
                collect($e->errors())->flatten()->first() ?? __('module.activate_failed', ['error' => SafeExceptionMessage::for($e)])
            );
        } catch (\Exception $e) {
            return $this->error('module.activate_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈을 비활성화합니다.
     *
     * force 파라미터가 없고 의존하는 확장이 있는 경우 경고를 반환합니다.
     *
     * @param  DeactivateModuleRequest  $request  모듈 비활성화 요청 데이터
     * @return JsonResponse 비활성화된 모듈 정보를 포함한 JSON 응답
     */
    public function deactivate(DeactivateModuleRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $moduleName = $validated['module_name'];
            $force = $validated['force'] ?? false;

            $result = $this->moduleService->deactivateModule($moduleName, $force);

            // 경고 응답인 경우 (의존 확장 존재) - 비활성화 실패로 처리
            if (isset($result['warning']) && $result['warning'] === true) {
                return $this->error('modules.deactivate_warning', 409, [
                    'warning' => true,
                    'dependent_templates' => $result['dependent_templates'] ?? [],
                    'dependent_modules' => $result['dependent_modules'] ?? [],
                    'dependent_plugins' => $result['dependent_plugins'] ?? [],
                    'message' => $result['message'],
                ]);
            }

            if ($result['success']) {
                $moduleInfo = $result['module_info'] ?? null;

                if ($moduleInfo) {
                    return $this->withIntegratedBy($this->successWithResource(
                        'module.deactivate_success',
                        new ModuleResource($moduleInfo)
                    ), 'module', $moduleName);
                }

                return $this->withIntegratedBy($this->success('module.deactivate_success', $result), 'module', $moduleName);
            } else {
                return $this->error('module.deactivate_failed', 400, null, [
                    'error' => $result['reason'] ?? __('modules.errors.unknown_error'),
                ]);
            }
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            // 서비스가 이미 번역·포장한 문구를 그대로 쓴다 (이중 래핑 방지)
            return $this->validationError(
                $e->errors(),
                collect($e->errors())->flatten()->first() ?? __('module.deactivate_failed', ['error' => SafeExceptionMessage::for($e)])
            );
        } catch (\Exception $e) {
            return $this->error('module.deactivate_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈에 의존하는 템플릿 목록을 조회합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return JsonResponse 의존 템플릿 목록을 포함한 JSON 응답
     */
    public function dependentTemplates(string $identifier): JsonResponse
    {
        try {
            $dependentTemplates = $this->templateService->getTemplatesDependingOnModule($identifier);

            return $this->success('module.dependent_templates_success', [
                'data' => $dependentTemplates,
                'total' => count($dependentTemplates),
            ]);
        } catch (\Exception $e) {
            return $this->error('module.dependent_templates_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈 삭제 시 삭제될 데이터 정보를 조회합니다.
     *
     * @param  string  $moduleName  모듈명
     * @return JsonResponse 삭제 정보를 포함한 JSON 응답
     */
    public function uninstallInfo(string $moduleName): JsonResponse
    {
        try {
            $uninstallInfo = $this->moduleService->getModuleUninstallInfo($moduleName);

            if (! $uninstallInfo) {
                return $this->error('module.not_found', 404, null, ['module' => $moduleName]);
            }

            return $this->success('module.uninstall_info_success', $uninstallInfo);
        } catch (\Exception $e) {
            return $this->error('module.uninstall_info_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈을 시스템에서 제거합니다.
     *
     * @param  UninstallModuleRequest  $request  모듈 제거 요청 데이터
     * @return JsonResponse 제거 결과 JSON 응답
     */
    public function uninstall(UninstallModuleRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $moduleName = $validated['module_name'];
            $deleteData = $validated['delete_data'] ?? false;

            $result = $this->moduleService->uninstallModule(
                $moduleName,
                $deleteData,
                $uninstallFailureReason,
                $preservedBackups
            );

            if ($result) {
                // 운영자가 넣은 `custom/` 은 삭제 전에 사본을 남긴다 — 그 경로를 응답에 실어
                // 알리지 않으면 로그를 뒤지지 않는 한 사본의 존재를 알 수 없다.
                return $this->withIntegratedBy($this->success('module.uninstall_success', [
                    'preserved_backups' => $preservedBackups ?? [],
                ]), 'module', $moduleName);
            } else {
                return $this->error('module.uninstall_failed', 400, null, [
                    'error' => $uninstallFailureReason ?? __('modules.errors.unknown_error'),
                ]);
            }
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            // Service 가 이미 「…제거에 실패했습니다: 사유」로 감싸 두었으므로 첫 사유를 그대로 쓴다 — 같은 문구로 한 번 더
            // 감싸면 「…실패했습니다: …실패했습니다: …」가 된다(공개 #138 실측 ① 후속, performUpdate 와 같은 처리)
            $firstError = collect($e->errors())->flatten()->first()
                ?? __('module.uninstall_failed', ['module' => '', 'error' => '']);

            return $this->validationError($e->errors(), 'common.failure_reason', ['reason' => $firstError]);
        } catch (\Exception $e) {
            return $this->error('module.uninstall_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 업로드된 ZIP 의 manifest 와 검증 결과만 추출합니다 (실제 설치 X).
     *
     * 사용자가 모듈 설치 전 module.json 검증 실패 사유를 미리 확인할 수 있도록 합니다.
     *
     * @param  PreviewModuleManifestRequest  $request  미리보기 요청
     * @return JsonResponse manifest + validation 결과
     */
    public function manifestPreview(PreviewModuleManifestRequest $request): JsonResponse
    {
        try {
            $result = $this->moduleService->previewManifest($request->file('file'));

            return $this->success('module.preview_success', $result);
        } catch (\Throwable $e) {
            return $this->error('module.preview_failed', 422, null, ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * ZIP 파일에서 모듈을 설치합니다.
     *
     * @param  InstallModuleFromFileRequest  $request  파일 설치 요청 데이터
     * @return JsonResponse 설치된 모듈 정보를 포함한 JSON 응답
     */
    public function installFromFile(InstallModuleFromFileRequest $request): JsonResponse
    {
        try {
            $file = $request->file('file');
            $module = $this->moduleService->installFromZipFile($file, $request->packageIntegrityOptions());

            // 파일·GitHub 설치도 일반 설치와 같이 연동 안내를 싣는다
            return $this->withIntegrationNotices(
                $this->successWithResource('module.install_success', new ModuleResource($module), 201),
                $this->buildIntegrationNotices('module', (string) data_get($module, 'identifier', ''))
            );
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409, 「미서명으로 계속」 가능 여부 포함)·서명 불일치·미신뢰 키(422) — 7.2.0
            return $this->packageIntegrityError($e);
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ModuleOperationException $e) {
            // 원본 키와 파라미터를 보존해 넘긴다 — 이미 번역된 getMessage() 를 키 자리에
            // 넘기면 키 해석에 실패해 그 문장이 그대로 나간다 (상태코드는 기존 계약 유지).
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (\Exception $e) {
            return $this->error('module.install_failed', 500, null, ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * GitHub 저장소에서 모듈을 설치합니다.
     *
     * @param  InstallModuleFromGithubRequest  $request  GitHub 설치 요청 데이터
     * @return JsonResponse 설치된 모듈 정보를 포함한 JSON 응답
     */
    public function installFromGithub(InstallModuleFromGithubRequest $request): JsonResponse
    {
        try {
            $githubUrl = $request->validated()['github_url'];
            $module = $this->moduleService->installFromGithub($githubUrl, $request->packageIntegrityOptions());

            // 파일·GitHub 설치도 일반 설치와 같이 연동 안내를 싣는다
            return $this->withIntegrationNotices(
                $this->successWithResource('module.install_success', new ModuleResource($module), 201),
                $this->buildIntegrationNotices('module', (string) data_get($module, 'identifier', ''))
            );
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409, 「미서명으로 계속」 가능 여부 포함)·서명 불일치·미신뢰 키(422) — 7.2.0
            return $this->packageIntegrityError($e);
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ModuleOperationException $e) {
            // 원본 키와 파라미터를 보존해 넘긴다 — 이미 번역된 getMessage() 를 키 자리에
            // 넘기면 키 해석에 실패해 그 문장이 그대로 나간다 (상태코드는 기존 계약 유지).
            return $this->error($e->errorKey, 422, null, $e->params);
        } catch (\Exception $e) {
            return $this->error('module.install_failed', 500, null, ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 설치된 모든 모듈의 업데이트를 확인합니다.
     *
     * @return JsonResponse 업데이트 확인 결과 JSON 응답
     */
    public function checkUpdates(): JsonResponse
    {
        try {
            $result = $this->moduleService->checkForUpdates();

            return $this->success('modules.check_updates_success', $result);
        } catch (ValidationException $e) {
            // 서비스가 이미 번역·포장한 문구를 그대로 쓴다 (이중 래핑 방지)
            return $this->validationError(
                $e->errors(),
                collect($e->errors())->flatten()->first() ?? __('modules.check_updates_failed', ['error' => SafeExceptionMessage::for($e)])
            );
        } catch (\Exception $e) {
            return $this->error('modules.check_updates_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 특정 모듈의 수정된 레이아웃을 확인합니다.
     *
     * 업데이트 전 사용자가 수정한 레이아웃이 있는지 확인하여
     * 레이아웃 전략(overwrite/keep) 선택에 참고할 수 있도록 합니다.
     *
     * @param  string  $moduleName  모듈 식별자
     * @return JsonResponse 수정된 레이아웃 정보를 포함한 JSON 응답
     */
    public function checkModifiedLayouts(string $moduleName): JsonResponse
    {
        try {
            // 미존재 식별자는 404 로 구분한다. 존재 확인 없이 조회하면 레이아웃 0건과
            // 모듈 부재가 똑같이 "수정된 레이아웃 없음" 으로 보고되어, 오타·제거된 모듈이
            // 조용히 "수정 없음" 으로 통과한다 (show/uninstall-info 와 동일 규약).
            if (! $this->moduleService->getModuleInfo($moduleName)) {
                return $this->error('module.not_found', 404, null, ['module' => $moduleName]);
            }

            $result = $this->moduleService->checkModifiedLayouts($moduleName);

            return $this->success('modules.check_modified_layouts_success', $result);
        } catch (ValidationException $e) {
            // 서비스가 이미 번역·포장한 문구를 그대로 쓴다 (이중 래핑 방지)
            return $this->validationError(
                $e->errors(),
                collect($e->errors())->flatten()->first() ?? __('modules.check_modified_layouts_failed', ['error' => SafeExceptionMessage::for($e)])
            );
        } catch (\Exception $e) {
            return $this->error('modules.check_modified_layouts_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 업데이트를 미리 봅니다 — 업데이트하지 않고 화면별 레이아웃 판정과 지워질 선언 항목을 계산합니다.
     *
     * GitHub 소스면 새 판을 `_pending` 에 내려받고 `pending_token` 을 돌려준다 — 이어지는 업데이트 요청이 그 토큰을 넘기면
     * 같은 파일을 다시 쓴다.
     *
     * @param  PerformModuleUpdateRequest  $request  업데이트 요청 (layout_strategy·decisions·layout_source)
     * @param  string  $moduleName  식별자
     * @return JsonResponse 미리보기 응답
     */
    public function performUpdatePreview(PerformModuleUpdateRequest $request, string $moduleName): JsonResponse
    {
        return $this->respondUpdatePreview($request, 'module', $moduleName);
    }

    /**
     * 수동 ZIP 대기 폴더에 올라온 업데이트 ZIP 목록을 조회합니다 (업데이트 창 「고급」의 ZIP 선택지, 7.2.1 출시 전).
     *
     * @return JsonResponse ZIP 파일 목록 (name·size·modified_at)
     */
    public function manualZipSources(): JsonResponse
    {
        return $this->manualZipSourcesResponse();
    }

    /**
     * 특정 모듈을 업데이트합니다.
     *
     * layout_strategy 파라미터로 레이아웃 처리 방식을 결정합니다:
     * - overwrite: 모든 레이아웃을 새 버전으로 교체
     * - keep: 사용자가 수정한 레이아웃을 유지
     *
     * @param  PerformModuleUpdateRequest  $request  업데이트 요청 데이터
     * @param  string  $moduleName  업데이트할 모듈 identifier
     * @return JsonResponse 업데이트 결과 JSON 응답
     */
    public function performUpdate(PerformModuleUpdateRequest $request, string $moduleName): JsonResponse
    {
        try {
            $validated = $request->validated();
            $vendorMode = VendorMode::fromStringOrAuto(
                $validated['vendor_mode'] ?? null
            );
            $layoutStrategy = $validated['layout_strategy'] ?? 'overwrite';
            $force = (bool) ($validated['force'] ?? false);
            // 업데이트 소스(auto|bundled|github)·수동 ZIP(대기 폴더의 파일 이름) — 터미널 --source·--zip 과 같은 자리(7.2.1 출시 전)
            $sourceArgs = $this->extensionUpdateSourceArgs($validated);
            // 관리자 창 '고급 설정'의 레이아웃 설치 소스 — 이 요청 동안만 설정을 덮고 끝나면 되돌린다(CLI --layout-source 와 같은 자리).
            $result = LayoutInstallSourceScope::run(
                $validated['layout_source'] ?? null,
                fn () => $this->withUpdatePreviewContext($validated, fn () => $this->moduleService->updateModule($moduleName, $vendorMode, $layoutStrategy, $force, $request->packageIntegrityOptions(), ...$sourceArgs))
            );

            // 검색 인덱스 재생성은 운영자가 체크했을 때만 수행한다 — 인덱스 잠금·재색인 비용이
            // 있어 운영 중인 사이트에서 업데이트만으로 발생해서는 안 된다.
            $searchIndex = $this->rebuildSearchIndexIfRequested(
                (bool) ($validated['rebuild_search_index'] ?? false)
            );

            $moduleInfo = $result['module_info'] ?? null;

            // 업데이트할 것이 없었으면(success=false) 「업데이트되었습니다」가 아니라 「업데이트할 내용이 없습니다」로 답한다(공개 #138 실측 ④)
            $messageKey = ($result['success'] ?? true) === false ? 'modules.no_update_available' : 'modules.update_success';

            // 메시지 치환 파라미터를 반드시 전달한다 — 누락 시 ":module"/":version"
            // 플레이스홀더가 그대로 사용자에게 노출된다.
            $messageParams = [
                'module' => $moduleName,
                'version' => (string) ($result['to_version'] ?? data_get($moduleInfo, 'version') ?? ''),
            ];

            // 레이아웃 처리 결과(D2) — 운영자가 고친 화면이 있으면 성공 문구 뒤에 요약 한 줄, data.layout_sync 에 상세.
            $layoutSync = $result['layout_sync'] ?? null;
            [$messageKey, $messageParams] = LayoutSyncSummary::messageFor($messageKey, $messageParams, $result);
            // 설정 병합 결과 — 새 판 기본값이 저장된 설정에 반영됐거나 운영자 값과 겹쳤으면 요약 한 줄, data.settings_sync 에 상세.
            [$messageKey, $messageParams] = SettingsSyncSummary::messageFor($messageKey, $messageParams, $result);

            if ($moduleInfo) {
                $data = (new ModuleResource($moduleInfo))->resolve($request);
                if ($layoutSync !== null) {
                    $data['layout_sync'] = $layoutSync;
                }
                if (is_array($result['settings_sync'] ?? null)) {
                    $data['settings_sync'] = $result['settings_sync'];
                }
                // 7.0 JSON 레이아웃의 깨진 조각 참조를 빈 자리로 등록한 경고
                $data['layout_warnings'] = $result['layout_warnings'] ?? [];

                // 새 판 manifest 기준 연동 안내도 싣는다 — 매니저 결과에만 있고 화면에 닿지 않았다
                return $this->withExtensionUpdateReport($this->withIntegrationNotices($this->successWithResource(
                    $messageKey,
                    (new JsonResource($data))->additional(['search_index' => $searchIndex]),
                    200,
                    $messageParams
                ), $result['integration_notices'] ?? []), $result);
            }

            return $this->withExtensionUpdateReport($this->withIntegrationNotices($this->success(
                $messageKey,
                $result + ['search_index' => $searchIndex],
                200,
                $messageParams
            ), $result['integration_notices'] ?? []), $result);
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409, 「미서명으로 계속」 가능 여부 포함)·서명 불일치·미신뢰 키(422) — 7.2.0
            return $this->packageIntegrityError($e);
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장에 다른 작업이 진행 중(409, operation_in_progress)이거나 잠금 저장소 오류(503, operation_lock_unavailable) — 공개 #161
            return $this->operationLockError($e);
        } catch (ValidationException $e) {
            // 실패 뒤 상태(outcome)·경고·재실행 명령을 data 에 싣는다 — 422 오류 모양은 그대로(7.2.1 출시 전)
            return $this->extensionUpdateFailure($e, __('modules.errors.update_failed', ['module' => $moduleName, 'error' => '']));
        } catch (\Exception $e) {
            return $this->error('modules.errors.update_failed', 500, $e->getMessage(), [
                'module' => $moduleName,
                'error' => SafeExceptionMessage::for($e),
            ]);
        }
    }

    /**
     * 레이아웃 갱신을 미리 봅니다 — 화면별 판정만 계산하고 DB 는 그대로 둡니다.
     *
     * @param  RefreshModuleLayoutsRequest  $request  레이아웃 갱신 요청 (module_name·layout_strategy·decisions·layout_source)
     * @return JsonResponse `{entries, summary, has_conflicts, conflict_screens, strategy}` 응답
     */
    public function refreshLayoutsPreview(RefreshModuleLayoutsRequest $request): JsonResponse
    {
        try {
            $moduleName = $request->validated()['module_name'];
            $mode = LayoutSyncMode::from($request->validated('layout_strategy') ?? LayoutSyncMode::Keep->value);
            $preview = LayoutInstallSourceScope::run(
                $request->validated('layout_source'),
                fn () => $this->moduleService->previewModuleLayoutRefresh($moduleName, $mode, (array) ($request->validated('decisions') ?? []))
            );

            return $this->success('module.refresh_layouts_preview_success', $preview);
        } catch (ValidationException $e) {
            return $this->validationError(
                $e->errors(),
                collect($e->errors())->flatten()->first() ?? __('module.refresh_layouts_failed', ['error' => SafeExceptionMessage::for($e)])
            );
        } catch (\Exception $e) {
            return $this->error('module.refresh_layouts_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈의 레이아웃을 파일에서 다시 읽어 갱신합니다.
     *
     * 기본은 keep(운영자가 고친 화면 보존), `layout_strategy=overwrite` 면 파일 판으로 덮는다. `decisions` 로 화면별로 고른다.
     *
     * @param  RefreshModuleLayoutsRequest  $request  레이아웃 갱신 요청 데이터
     * @return JsonResponse 갱신된 모듈 정보를 포함한 JSON 응답
     */
    public function refreshLayouts(RefreshModuleLayoutsRequest $request): JsonResponse
    {
        try {
            $moduleName = $request->validated()['module_name'];
            $mode = LayoutSyncMode::from($request->validated('layout_strategy') ?? LayoutSyncMode::Keep->value);
            $decisions = (array) ($request->validated('decisions') ?? []);
            // 관리자 창 '고급 설정'의 레이아웃 설치 소스 — 이 요청 동안만 설정을 덮고 끝나면 되돌린다(CLI --layout-source 와 같은 자리).
            $module = LayoutInstallSourceScope::run(
                $request->validated('layout_source'),
                fn () => $this->moduleService->refreshModuleLayouts($moduleName, $mode, $decisions)
            );

            if ($module) {
                return $this->successWithResource(
                    'module.refresh_layouts_success',
                    new ModuleResource($module)
                );
            } else {
                return $this->error('module.refresh_layouts_failed', 400, null, [
                    'error' => __('modules.errors.unknown_error'),
                ]);
            }
        } catch (ValidationException $e) {
            // 서비스가 이미 번역·포장한 문구를 그대로 쓴다 (이중 래핑 방지)
            return $this->validationError(
                $e->errors(),
                collect($e->errors())->flatten()->first() ?? __('module.refresh_layouts_failed', ['error' => SafeExceptionMessage::for($e)])
            );
        } catch (\Exception $e) {
            return $this->error('module.refresh_layouts_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 특정 모듈의 변경 내역(changelog)을 조회합니다.
     *
     * @param  ChangelogRequest  $request  검증된 요청
     * @param  string  $identifier  모듈 식별자
     * @return JsonResponse 변경 내역을 포함한 JSON 응답
     */
    public function changelog(ChangelogRequest $request, string $identifier): JsonResponse
    {
        try {
            $validated = $request->validated();
            $changelog = $this->moduleService->getModuleChangelog(
                $identifier,
                $validated['source'] ?? null,
                $validated['from_version'] ?? null,
                $validated['to_version'] ?? null,
            );

            return $this->success('module.fetch_success', ['changelog' => $changelog]);
        } catch (\Exception $e) {
            return $this->error('module.fetch_failed', 500, $e->getMessage(), ['error' => SafeExceptionMessage::for($e)]);
        }
    }

    /**
     * 모듈의 라이선스 파일 내용을 반환합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return JsonResponse 라이선스 내용 응답
     */
    public function license(string $identifier): JsonResponse
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/', $identifier)) {
            return $this->error('module.license_not_found', 404);
        }

        $content = $this->licenseService->getExtensionLicense('modules', $identifier);

        if ($content === null) {
            return $this->error('module.license_not_found', 404);
        }

        return $this->success('module.fetch_success', [
            'content' => $content,
        ]);
    }
}
