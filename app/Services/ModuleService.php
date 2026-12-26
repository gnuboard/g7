<?php

namespace App\Services;

use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Repositories\ModuleRepositoryInterface;
use App\Enums\ExtensionStatus;
use App\Enums\LayoutSyncMode;
use App\Exceptions\ExtensionOperationLockException;
use App\Exceptions\ExtensionUpdateRequestFailedException;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Exceptions\ModuleOperationException;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Helpers\ChangelogParser;
use App\Extension\Helpers\EditorSpecAssembler;
use App\Extension\Helpers\ExtensionOperationLock;
use App\Extension\Helpers\GithubHelper;
use App\Extension\Helpers\ZipInstallHelper;
use App\Extension\HookManager;
use App\Extension\Integrity\ExtensionIntegrityRecorder;
use App\Extension\Integrity\PackageAcquirer;
use App\Extension\Integrity\PackageExpectation;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\Layout\LayoutSyncOptions;
use App\Extension\Support\ExtensionUpdateReport;
use App\Extension\Vendor\VendorMode;
use App\Helpers\PermissionHelper;
use App\Models\Module;
use App\Rules\AllowedModuleFileType;
use App\Services\Concerns\ResolvesExtensionAssetType;
use App\Services\Concerns\SecuresExtensionAssetPath;
use App\Services\Extension\ExtensionIconResolver;
use App\Support\DiskSpace\DiskSpaceGuard;
use App\Support\LocalizedValue;
use App\Support\SafeExceptionMessage;
use App\Support\UploadedFileName;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

class ModuleService
{
    use ResolvesExtensionAssetType;
    use SecuresExtensionAssetPath;

    /**
     * 검색 가능한 필드 목록
     */
    private const SEARCHABLE_FIELDS = ['name', 'identifier', 'description', 'vendor'];

    /**
     * 모듈 서비스를 생성합니다.
     *
     * @param  ModuleRepositoryInterface  $moduleRepository  모듈 저장소
     * @param  ModuleManagerInterface  $moduleManager  모듈 매니저
     */
    public function __construct(
        private ModuleRepositoryInterface $moduleRepository,
        private ModuleManagerInterface $moduleManager
    ) {}

    /**
     * 모든 모듈 목록을 조회합니다 (설치된 모듈과 미설치 모듈 포함).
     *
     * @return array 모든 모듈 목록
     */
    public function getAllModules(): array
    {
        // ModuleManager 초기화
        $this->moduleManager->loadModules();

        // 설치된 모듈과 미설치 모듈을 분리하여 반환
        $installedModules = $this->moduleManager->getInstalledModulesWithDetails();
        $uninstalledModules = $this->moduleManager->getUninstalledModules();

        return [
            'installed' => array_values($installedModules),
            'uninstalled' => array_values($uninstalledModules),
            'total' => count($installedModules) + count($uninstalledModules),
        ];
    }

    /**
     * 설치된 모듈만 조회합니다.
     *
     * @return array 설치된 모듈 목록
     */
    public function getInstalledModulesOnly(): array
    {
        $this->moduleManager->loadModules();

        return array_values($this->moduleManager->getInstalledModulesWithDetails());
    }

    /**
     * 미설치 모듈만 조회합니다.
     *
     * @return array 미설치 모듈 목록
     */
    public function getUninstalledModulesOnly(): array
    {
        $this->moduleManager->loadModules();

        return array_values($this->moduleManager->getUninstalledModules());
    }

    /**
     * 특정 모듈의 상세 정보를 조회합니다.
     *
     * @param  string  $moduleName  모듈명
     * @return array|null 모듈 정보 또는 null
     */
    public function getModuleInfo(string $moduleName): ?array
    {
        $this->moduleManager->loadModules();

        return $this->moduleManager->getModuleInfo($moduleName);
    }

    /**
     * 설치·의존 판정용 모듈 정보를 조회합니다 — 미설치 모듈은 진입 파일을 실행하지 않고 manifest 만 읽습니다.
     *
     * 같은 프로세스에서 이어서 설치할 때 쓴다(명령줄·연쇄 설치, 설치 미리보기). 상세 화면은 {@see getModuleInfo()}.
     *
     * @param  string  $moduleName  모듈명
     * @return array<string, mixed>|null 모듈 정보 또는 null
     */
    public function getModuleManifestInfo(string $moduleName): ?array
    {
        $this->moduleManager->loadModules();

        return $this->moduleManager->getModuleManifestInfo($moduleName);
    }

    /**
     * 모듈 삭제 시 삭제될 데이터 정보를 조회합니다.
     *
     * @param  string  $moduleName  모듈명
     * @return array|null 삭제 정보 (테이블 목록, 스토리지 디렉토리 목록, 용량) 또는 null
     */
    public function getModuleUninstallInfo(string $moduleName): ?array
    {
        $this->moduleManager->loadModules();

        return $this->moduleManager->getModuleUninstallInfo($moduleName);
    }

    /**
     * 설치된 모듈 목록을 조회합니다.
     *
     * @return Collection 설치된 모듈 목록
     */
    public function getInstalledModules()
    {
        return $this->moduleRepository->getInstalled();
    }

    /**
     * 마켓플레이스에서 이용 가능한 모듈 목록을 조회합니다.
     *
     * @return Collection 마켓플레이스 모듈 목록
     */
    public function getMarketplaceModules()
    {
        return $this->moduleRepository->getForMarketplace();
    }

    /**
     * 의존성 정보가 포함된 모든 모듈을 조회합니다.
     *
     * @return Collection 의존성 정보가 포함된 모듈 목록
     */
    public function getAllModulesWithDependencies()
    {
        return $this->moduleRepository->getAllWithDependencies();
    }

    /**
     * 슬러그를 사용하여 모듈을 조회합니다.
     *
     * @param  string  $slug  모듈 슬러그
     * @return Module|null 조회된 모듈 또는 null
     */
    public function getModuleBySlug(string $slug)
    {
        return $this->moduleRepository->findBySlug($slug);
    }

    /**
     * 설치된 모듈들의 업데이트 가능 여부를 확인합니다.
     *
     * @return array 업데이트 확인 결과 (updated_count, details)
     *
     * @throws ValidationException 업데이트 확인 실패 시
     */
    public function checkForUpdates(): array
    {
        HookManager::doAction('core.modules.before_check_updates');

        try {
            $this->moduleManager->loadModules();
            $result = $this->moduleManager->checkAllModulesForUpdates();

            HookManager::doAction('core.modules.after_check_updates', $result);

            return $result;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'modules' => [__('modules.check_updates_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 지정된 모듈을 업데이트합니다.
     *
     * @param  string  $moduleName  업데이트할 모듈 identifier
     * @param  VendorMode  $vendorMode  Vendor 설치 모드
     * @param  string  $layoutStrategy  레이아웃 전략 (overwrite|keep)
     * @param  bool  $force  코어 버전 비호환 강제 우회 (위험 — 사용자 명시 필요)
     * @param  PackageIntegrityOptions|null  $integrity  패키지 무결성 선택(미서명 계속·서명 파일 경로, 7.2.0) — null 이면 미서명은 409
     * @param  string|null  $sourceOverride  업데이트 소스 (bundled|github — null 이면 자동, 터미널 --source 와 같다)
     * @param  string|null  $zipPath  수동 ZIP 절대 경로 (대기 폴더 안 — 지정하면 번들·GitHub 비교를 건너뛴다, 터미널 --zip 과 같다)
     * @return array 업데이트 결과 (identifier, from_version, to_version 등)
     *
     * @throws ValidationException 업데이트 실패 시 ({@see ExtensionUpdateRequestFailedException} — 실패 뒤 상태·경고·재실행 명령 포함)
     * @throws PackageIntegrityException 받은 패키지의 서명 검증이 업데이트를 멈췄을 때
     */
    public function updateModule(
        string $moduleName,
        VendorMode $vendorMode = VendorMode::Auto,
        string $layoutStrategy = 'overwrite',
        bool $force = false,
        ?PackageIntegrityOptions $integrity = null,
        ?string $sourceOverride = null,
        ?string $zipPath = null,
    ): array {
        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            $this->moduleManager->loadModules();
            $result = $this->moduleManager->updateModule(
                $moduleName,
                $force,
                null,
                $vendorMode,
                $layoutStrategy,
                sourceOverride: $sourceOverride,
                zipPath: $zipPath,
                integrity: $integrity,
            );

            $moduleInfo = $this->moduleManager->getModuleInfo($moduleName);

            // after_update 훅은 ModuleManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
            // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

            return array_merge($result, [
                'module_info' => $moduleInfo,
            ]);
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409)·서명 불일치·미신뢰 키(422) — 422 로 감싸지 않고 그대로 올린다(7.2.0)
            throw $e;
        } catch (\Exception $e) {
            // Manager의 RuntimeException은 이미 번역된 메시지를 포함하므로
            // getPrevious()로 원본 에러를 추출하여 이중 래핑 방지
            // 공간 부족 예외는 그 문장(필요·여유·정리 명령)이 사용자용이다 — 벗기면 원문 쓰기 경고가 나간다(7.2.3 계획 대조 3회차, F26)
            $rawError = SafeExceptionMessage::for(SafeExceptionMessage::isInternal($e) || $e instanceof InsufficientDiskSpaceException
                ? $e
                : ($e->getPrevious() ?? $e));

            // 실패 뒤 상태(outcome)·경고·재실행 명령을 함께 싣는다 — 같은 422 검증 오류라 기존 응답 모양은 그대로다(7.2.1 출시 전)
            throw ExtensionUpdateRequestFailedException::make(
                'module_name',
                __('modules.errors.update_failed', ['module' => $moduleName, 'error' => $rawError]),
                ExtensionUpdateReport::failureFields($e, 'module', $moduleName, ['source' => $sourceOverride, 'vendor_mode' => $vendorMode->value]),
            );
        }
    }

    /**
     * 지정된 모듈의 수정된 레이아웃을 확인합니다.
     *
     * @param  string  $moduleName  확인할 모듈 identifier
     * @return array{has_modified_layouts: bool, modified_count: int, modified_layouts: array}
     *
     * @throws ValidationException 확인 실패 시
     */
    public function checkModifiedLayouts(string $moduleName): array
    {
        try {
            $this->moduleManager->loadModules();

            return $this->moduleManager->hasModifiedLayouts($moduleName);
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'module_name' => [__('modules.check_modified_layouts_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 모듈을 시스템에 설치합니다.
     *
     * @param  string  $moduleName  설치할 모듈명
     * @param  VendorMode  $vendorMode  Vendor 설치 모드
     * @param  bool  $force  Updating/Failed 등 진행 중 상태도 무시하고 강제 설치 여부
     * @param  string|null  $failureReason  실패 시 사유가 담기는 out 파라미터 (성공 시 null)
     * @return array|null 설치된 모듈 정보 또는 null
     *
     * @throws ValidationException 모듈 설치 실패 시
     */
    public function installModule(
        string $moduleName,
        VendorMode $vendorMode = VendorMode::Auto,
        bool $force = false,
        ?string &$failureReason = null,
    ): ?array {
        $failureReason = null;

        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            $this->moduleManager->loadModules();
            $result = $this->moduleManager->installModule($moduleName, null, $vendorMode, $force, $failureReason);

            if ($result) {
                // 설치 후 모듈 정보 반환
                $moduleInfo = $this->moduleManager->getModuleInfo($moduleName);

                // after_install 훅은 ModuleManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
                // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

                return $moduleInfo;
            }

            return null;
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'module_name' => [__('modules.installation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 모듈을 활성화합니다.
     *
     * @param  string  $moduleName  활성화할 모듈명
     * @param  bool  $force  필요 의존성이 충족되지 않아도 강제 활성화 여부
     * @return array 활성화 결과 (경고 포함 가능)
     *
     * @throws ValidationException 모듈 활성화 실패 시
     */
    public function activateModule(string $moduleName, bool $force = false): array
    {
        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            $this->moduleManager->loadModules();
            $result = $this->moduleManager->activateModule($moduleName, $force);

            // 경고 응답인 경우 그대로 반환
            if (isset($result['warning']) && $result['warning'] === true) {
                return $result;
            }

            if ($result['success']) {
                $moduleInfo = $this->moduleManager->getModuleInfo($moduleName);

                // after_activate 훅은 ModuleManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
                // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

                return [
                    'success' => true,
                    'module_info' => $moduleInfo,
                    // 7.0 JSON 레이아웃의 깨진 조각 참조를 빈 자리로 등록한 경고
                    'layout_warnings' => $result['layout_warnings'] ?? [],
                ];
            }

            // 실패 사유(reason)를 그대로 전달한다 — 여기서 떨어뜨리면 관리자 화면의
            // 실패 문구에 원인 자리가 비어 자리표시자가 그대로 노출된다.
            return $result;
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'module_name' => [__('modules.activation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 모듈을 비활성화합니다.
     *
     * @param  string  $moduleName  비활성화할 모듈명
     * @param  bool  $force  의존 템플릿이 있어도 강제 비활성화 여부
     * @return array 비활성화 결과 (경고 포함 가능)
     *
     * @throws ValidationException 모듈 비활성화 실패 시
     */
    public function deactivateModule(string $moduleName, bool $force = false): array
    {
        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            $this->moduleManager->loadModules();
            $result = $this->moduleManager->deactivateModule($moduleName, $force);

            // 경고 응답인 경우 그대로 반환
            if (isset($result['warning']) && $result['warning'] === true) {
                return $result;
            }

            if ($result['success']) {
                $moduleInfo = $this->moduleManager->getModuleInfo($moduleName);

                // after_deactivate 훅은 ModuleManager 가 string identifier 시그니처로 이미 발화
                // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

                return array_merge($result, ['module_info' => $moduleInfo]);
            }

            return $result;
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'module_name' => [__('modules.deactivation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 모듈 제거
     *
     * @param  string  $moduleName  제거할 모듈명
     * @param  bool  $deleteData  모듈 데이터(테이블) 삭제 여부
     * @param  string|null  $failureReason  실패 시 사유가 담기는 out 파라미터 (성공 시 null)
     * @param  array<int, array{directory: string, archive: string}>|null  $preservedBackups
     *                                                                                        삭제 전에 보관한 운영자 소유 디렉토리(`custom/`)의 사본 경로가 담기는 out 파라미터
     * @return bool 제거 성공 여부
     *
     * @throws ValidationException 모듈 제거 실패 시
     */
    public function uninstallModule(
        string $moduleName,
        bool $deleteData = false,
        ?string &$failureReason = null,
        ?array &$preservedBackups = null,
    ): bool {
        $failureReason = null;
        $preservedBackups = [];

        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            $this->moduleManager->loadModules();

            $result = $this->moduleManager->uninstallModule(
                $moduleName,
                $deleteData,
                null,
                $failureReason,
                $preservedBackups
            );

            if ($result) {
                // 방어용 — Manager 가 이미 deleteByIdentifier() 로 행을 지웠으므로 통상 no-op 이다.
                $module = $this->moduleRepository->findByName($moduleName);
                if ($module) {
                    $this->moduleRepository->delete($module);
                }

                // after_uninstall 훅은 ModuleManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
                // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)
            }

            return $result;
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'module_name' => [__('modules.uninstallation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 활성화된 모듈들의 ID 목록을 반환합니다.
     *
     * @return array 활성화된 모듈 ID 배열
     */
    public function getActiveModuleIds(): array
    {
        return $this->moduleRepository->getActiveModuleIds();
    }

    /**
     * 활성화된 모듈들의 identifier 목록을 반환합니다.
     *
     * @return array 활성화된 모듈 identifier 배열
     */
    public function getActiveModuleIdentifiers(): array
    {
        return $this->moduleRepository->getActiveModuleIdentifiers();
    }

    /**
     * 이 서버가 불러온(활성 디렉터리에 파일이 있어 로드된) 모듈의 identifier 목록을 반환합니다.
     *
     * DB 상태와 무관하다 — 같은 DB 를 쓰는 다른 서버가 설치한 모듈은 DB 에 활성으로 있어도 이 서버에 파일이 없으면 빠진다.
     *
     * @return array<int, string> 로드된 모듈 identifier 배열
     */
    public function getLoadedModuleIdentifiers(): array
    {
        return array_values(array_map(
            static fn ($module): string => (string) $module->getIdentifier(),
            $this->moduleManager->getAllModules(),
        ));
    }

    /**
     * 활성화된 모든 모듈의 커스텀 메뉴를 수집하여 반환합니다.
     *
     * @return array 모듈별 커스텀 메뉴 배열
     */
    public function getCustomMenusFromModules(): array
    {
        $this->moduleManager->loadModules();

        return $this->moduleManager->getCustomMenusFromModules();
    }

    /**
     * 권한 수준에 따라 모듈 인덱스 데이터를 반환합니다.
     *
     * core.modules.read 권한 보유 시 전체 모듈 목록을 반환하고,
     * 미보유 시(예: core.menus.read만 보유) 커스텀 메뉴 데이터만 반환합니다.
     *
     * @param  array  $validated  검증된 요청 데이터
     * @param  bool  $includeCustomMenus  커스텀 메뉴 포함 여부
     * @return array 권한에 따른 모듈 인덱스 데이터
     */
    public function getIndexData(array $validated, bool $includeCustomMenus): array
    {
        // core.modules.read 권한 미보유 시 최소 데이터만 반환
        if (! PermissionHelper::check('core.modules.read')) {
            $responseData = [
                'data' => [],
                'pagination' => [
                    'total' => 0,
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 12,
                ],
            ];

            if ($includeCustomMenus) {
                $responseData['custom_menus'] = $this->getCustomMenusFromModules();
            }

            return $responseData;
        }

        // 전체 모듈 목록 반환
        $filters = [
            'search' => $validated['search'] ?? null,
            'filters' => $validated['filters'] ?? [],
            'status' => $validated['status'] ?? null,
            'include_hidden' => (bool) ($validated['include_hidden'] ?? false),
        ];
        $perPage = (int) ($validated['per_page'] ?? 12);
        $page = (int) ($validated['page'] ?? 1);

        $result = $this->getPaginatedModules($filters, $perPage, $page);

        $responseData = [
            'data' => $result['data'],
            'pagination' => [
                'total' => $result['total'],
                'current_page' => $result['current_page'],
                'last_page' => $result['last_page'],
                'per_page' => $result['per_page'],
            ],
        ];

        if ($includeCustomMenus) {
            $responseData['custom_menus'] = $this->getCustomMenusFromModules();
        }

        return $responseData;
    }

    /**
     * 페이지네이션 및 검색 필터가 적용된 모듈 목록을 조회합니다.
     *
     * @param  array  $filters  검색 필터 (search, filters, status)
     * @param  int  $perPage  페이지당 항목 수
     * @param  int  $page  현재 페이지
     * @return array 페이지네이션된 모듈 목록
     */
    public function getPaginatedModules(array $filters, int $perPage = 12, int $page = 1): array
    {
        $this->moduleManager->loadModules();

        // 모든 모듈 가져오기
        $installedModules = $this->moduleManager->getInstalledModulesWithDetails();
        $uninstalledModules = $this->moduleManager->getUninstalledModules();

        // 모든 모듈 합치기
        $allModules = array_merge(
            array_values($installedModules),
            array_values($uninstalledModules)
        );

        // 숨김 필터 적용 (기본: 숨김 항목 제외)
        $allModules = $this->applyHiddenFilter($allModules, (bool) ($filters['include_hidden'] ?? false));

        // 상태 필터 적용
        if (! empty($filters['status'])) {
            $allModules = $this->applyStatusFilter($allModules, $filters['status']);
        }

        // 다중 검색 필터 적용 (우선)
        if (! empty($filters['filters']) && is_array($filters['filters'])) {
            $allModules = $this->applyMultipleSearchFilters($allModules, $filters['filters']);
        }
        // 단일 검색어 필터 (하위 호환성)
        elseif (! empty($filters['search'])) {
            $allModules = $this->applyOrSearchAcrossFields($allModules, $filters['search']);
        }

        // 총 개수
        $total = count($allModules);

        // 페이지네이션 적용
        $offset = ($page - 1) * $perPage;
        $paginatedModules = array_slice($allModules, $offset, $perPage);

        return [
            'data' => array_values($paginatedModules),
            'total' => $total,
            'current_page' => $page,
            'last_page' => (int) ceil($total / $perPage),
            'per_page' => $perPage,
        ];
    }

    /**
     * 숨김 필터를 적용합니다.
     *
     * manifest 의 hidden=true 로 마킹된 모듈은 기본 제외되며,
     * $includeHidden=true 인 경우 포함됩니다.
     *
     * @param  array  $modules  모듈 목록
     * @param  bool  $includeHidden  숨김 항목 포함 여부
     * @return array 필터링된 모듈 목록
     */
    private function applyHiddenFilter(array $modules, bool $includeHidden): array
    {
        if ($includeHidden) {
            return $modules;
        }

        return array_filter($modules, function ($module) {
            return empty($module['hidden']);
        });
    }

    /**
     * 상태 필터를 적용합니다.
     *
     * @param  array  $modules  모듈 목록
     * @param  string  $status  상태 (installed, not_installed, active, inactive)
     * @return array 필터링된 모듈 목록
     */
    private function applyStatusFilter(array $modules, string $status): array
    {
        return array_filter($modules, function ($module) use ($status) {
            return match ($status) {
                'installed' => $module['status'] !== 'not_installed',
                'not_installed' => $module['status'] === 'not_installed',
                'active' => $module['status'] === 'active',
                'inactive' => $module['status'] === 'inactive',
                default => true,
            };
        });
    }

    /**
     * 다중 검색 조건을 적용합니다 (AND 조건).
     *
     * @param  array  $modules  모듈 목록
     * @param  array  $searchFilters  검색 필터 배열
     * @return array 필터링된 모듈 목록
     */
    private function applyMultipleSearchFilters(array $modules, array $searchFilters): array
    {
        if (empty($searchFilters)) {
            return $modules;
        }

        return array_filter($modules, function ($module) use ($searchFilters) {
            foreach ($searchFilters as $filter) {
                if (! $this->matchesFilter($module, $filter)) {
                    return false; // AND 조건: 하나라도 실패하면 제외
                }
            }

            return true;
        });
    }

    /**
     * 단일 필터 조건 매칭 여부를 확인합니다.
     *
     * @param  array  $module  모듈 정보
     * @param  array  $filter  필터 조건
     * @return bool 매칭 여부
     */
    private function matchesFilter(array $module, array $filter): bool
    {
        $field = $filter['field'] ?? null;
        $value = $filter['value'] ?? null;
        $operator = $filter['operator'] ?? 'like';

        if (! $field || ! $value || ! in_array($field, self::SEARCHABLE_FIELDS)) {
            return true; // 유효하지 않은 필터는 통과
        }

        // 필드 값 가져오기 (다국어 필드 처리)
        $fieldValue = $this->getFieldValue($module, $field);

        if ($fieldValue === null) {
            return false;
        }

        return match ($operator) {
            'eq' => mb_strtolower($fieldValue) === mb_strtolower($value),
            'starts_with' => str_starts_with(mb_strtolower($fieldValue), mb_strtolower($value)),
            'ends_with' => str_ends_with(mb_strtolower($fieldValue), mb_strtolower($value)),
            default => str_contains(mb_strtolower($fieldValue), mb_strtolower($value)), // like
        };
    }

    /**
     * 단일 검색어로 여러 필드를 OR 조건으로 검색합니다.
     *
     * @param  array  $modules  모듈 목록
     * @param  string  $searchTerm  검색어
     * @return array 필터링된 모듈 목록
     */
    private function applyOrSearchAcrossFields(array $modules, string $searchTerm): array
    {
        $searchTerm = mb_strtolower($searchTerm);

        return array_filter($modules, function ($module) use ($searchTerm) {
            foreach (self::SEARCHABLE_FIELDS as $field) {
                $fieldValue = $this->getFieldValue($module, $field);
                if ($fieldValue !== null && str_contains(mb_strtolower($fieldValue), $searchTerm)) {
                    return true; // OR 조건: 하나라도 매칭되면 포함
                }
            }

            return false;
        });
    }

    /**
     * 모듈에서 필드 값을 가져옵니다 (다국어 필드 처리 포함).
     *
     * @param  array  $module  모듈 정보
     * @param  string  $field  필드명
     * @return string|null 필드 값
     */
    private function getFieldValue(array $module, string $field): ?string
    {
        $value = $module[$field] ?? null;

        if ($value === null) {
            return null;
        }

        // 다국어 필드인 경우 (name, description)
        if (is_array($value)) {
            // 현재 로케일 → 사이트 기본 언어 → 영어 → 첫 값 (공개 #148)
            return LocalizedValue::pick($value);
        }

        return (string) $value;
    }

    /**
     * ZIP 파일에서 모듈을 설치합니다.
     *
     * @param  UploadedFile  $file  업로드된 ZIP 파일
     * @return array 설치된 모듈 정보
     *
     * @throws ValidationException 설치 실패 시
     */
    /**
     * 업로드된 ZIP 의 manifest 와 검증 결과만 추출합니다 (실제 설치 X).
     *
     * 사용자가 모듈 설치 전 module.json 검증 실패 사유를 미리 확인할 수 있게 합니다.
     * 언어팩의 `LanguagePackService::previewManifest` 와 동일 패턴.
     *
     * @param  UploadedFile  $file  업로드된 ZIP 파일
     * @return array{manifest: ?array<string, mixed>, validation: array<string, mixed>} 미리보기 결과
     */
    public function previewManifest(UploadedFile $file): array
    {
        $tempPath = storage_path('app/temp/modules');
        $extractPath = $tempPath.'/preview-'.uniqid('module_');
        $manifest = null;
        $errors = [];
        $icon = null;

        try {
            DiskSpaceGuard::ensureDirectory($tempPath);

            $result = ZipInstallHelper::extractAndValidate(
                $file->getRealPath(), $extractPath, 'module.json', 'modules', UploadedFileName::original($file)
            );

            $manifest = $result['config'];

            // 추출본은 finally 에서 지워지므로 아이콘 검사는 여기(try 안)에서 끝낸다.
            // 아이콘 규격 위반은 설치를 막지 않는다 — 경고만 보이고 화면은 유형 글리프로 떨어진다.
            $icon = app(ExtensionIconResolver::class)
                ->inspectRootForApi($result['sourcePath'], $manifest['icon'] ?? null);
        } catch (\Throwable $e) {
            $errors[] = SafeExceptionMessage::for($e);
        } finally {
            if (File::exists($extractPath)) {
                File::deleteDirectory($extractPath);
            }
        }

        $existing = $manifest && ! empty($manifest['identifier'])
            ? $this->moduleRepository->findByIdentifier($manifest['identifier'])
            : null;

        return [
            'manifest' => $manifest,
            'icon' => $icon,
            'validation' => [
                'errors' => $errors,
                'is_valid' => $errors === [] && $manifest !== null,
                'already_installed' => $existing !== null,
                'existing_version' => $existing?->version,
            ],
        ];
    }

    /**
     * 업로드된 ZIP 파일로부터 모듈을 추출/검증하고 _pending 으로 이동 후 설치합니다.
     *
     * `module.json` 검증 → identifier 충돌 검사 → _pending 이동 → 설치 파이프라인 진입.
     *
     * @param  UploadedFile  $file  사용자가 업로드한 모듈 ZIP 파일
     * @param  PackageIntegrityOptions|null  $integrity  패키지 무결성 선택(미서명 계속·서명 파일 경로, 7.2.0) — null 이면 미서명은 409
     * @return array 설치 결과 (identifier/version/installed_at 포함)
     */
    public function installFromZipFile(UploadedFile $file, ?PackageIntegrityOptions $integrity = null): array
    {
        $integrity ??= PackageIntegrityOptions::none();
        $tempPath = storage_path('app/temp/modules');
        $extractPath = $tempPath.'/'.uniqid('module_');

        try {
            DiskSpaceGuard::ensureDirectory($tempPath);

            // 서명 검증(해제 전 바이트) — 업로드 임시 파일은 옆 서명 파일을 자동으로 찾지 않는다(서명 파일 칸으로만, 7.2.0)
            $acquirer = app(PackageAcquirer::class);
            $verification = $acquirer->verifyLocalZip($file->getRealPath(), PackageExpectation::forExtension('module'), $integrity, autoSidecar: false);

            $result = ZipInstallHelper::extractAndValidate(
                $file->getRealPath(), $extractPath, 'module.json', 'modules', UploadedFileName::original($file)
            );

            // 해제 뒤·복사 전 manifest 대조 — 서명된 식별자·버전과 실제 manifest 가 같아야 한다
            $verification = $acquirer->confirmManifest($verification, $result['config'], $integrity);
            ZipInstallHelper::assertEntryFile($result['sourcePath'], 'module.php', 'modules');

            // _pending 이동부터 설치까지 같은 확장의 다른 작업과 겹치지 않게 잠근다 — 동시 업로드가 `_pending/{id}` 를 덮거나,
            // 409 를 받은 쪽 정리가 남의 pending 을 지우지 않게 한다. 안쪽 매니저 설치는 이 잠금에 합류한다(공개 #161).
            $operationLock = ExtensionOperationLock::acquire('module', $result['identifier'], 'install');

            $this->ensureModuleNotInstalled($result['identifier']);

            ZipInstallHelper::moveToPending(
                $result['sourcePath'], base_path('modules/_pending'), $result['identifier']
            );

            try {
                $info = $this->executeModuleInstall($result['identifier']);
                // 검증 결과를 설치 행에 남긴다 — 확장 상세의 서명 배지
                app(ExtensionIntegrityRecorder::class)->record('module', $result['identifier'], $verification);

                return array_merge($info, $verification->toInstallColumns());
            } catch (\Throwable $e) {
                $pendingPath = base_path('modules/_pending/'.$result['identifier']);
                if (File::exists($pendingPath)) {
                    File::deleteDirectory($pendingPath);
                }
                throw $e;
            }
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409)·서명 불일치·미신뢰 키(422) — 표지와 페이로드를 그대로 올려 컨트롤러가 싣는다(7.2.0)
            throw $e;
        } catch (ModuleOperationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            // ZipInstallHelper 등 설치 원본 처리의 raw RuntimeException(깨진 zip·manifest
            // 누락 같은 사용자 입력 오류)을 도메인 예외로 승격한다 — 컨트롤러의 좁혀진
            // catch 가 인프라 예외와 구분해 종전 422 계약을 유지하고, 사유는 :error 로 보존.
            throw new ModuleOperationException('modules.errors.install_failed', ['error' => SafeExceptionMessage::for($e)], $e);
        } finally {
            if (File::exists($extractPath)) {
                File::deleteDirectory($extractPath);
            }
        }
    }

    /**
     * GitHub 저장소에서 모듈을 설치합니다.
     *
     * @param  string  $githubUrl  GitHub 저장소 URL
     * @param  PackageIntegrityOptions|null  $integrity  패키지 무결성 선택(미서명 계속·서명 파일 경로, 7.2.0) — null 이면 미서명은 409
     * @return array 설치된 모듈 정보
     *
     * @throws \RuntimeException 설치 실패 시
     */
    public function installFromGithub(string $githubUrl, ?PackageIntegrityOptions $integrity = null): array
    {
        $integrity ??= PackageIntegrityOptions::none();
        $tempPath = storage_path('app/temp/modules');
        $extractPath = $tempPath.'/'.uniqid('module_');
        $zipPath = null;
        $downloadDir = $tempPath.'/'.uniqid('download_');

        try {
            DiskSpaceGuard::ensureDirectory($tempPath);

            [$owner, $repo] = GithubHelper::parseUrl($githubUrl);

            $token = config('app.update.github_token') ?? '';

            if (! GithubHelper::checkRepoExists($owner, $repo, $token)) {
                throw new ModuleOperationException('modules.errors.github_repo_not_found');
            }

            // 태그 릴리스만 받는다(브랜치 폴백 없음) — 서명 자산이 있으면 검증하고, 없으면 미서명 정책(운영자 확인)을 거친다 (7.2.0)
            $acquirer = app(PackageAcquirer::class);
            $acquired = $acquirer->fromGithubRelease(
                $owner, $repo, null, $token, PackageExpectation::forExtension('module'), $integrity, $downloadDir
            );
            $zipPath = $acquired->zipPath;

            $result = ZipInstallHelper::extractAndValidate(
                $zipPath, $extractPath, 'module.json', 'modules'
            );

            // 해제 뒤·복사 전 manifest 대조 — 서명된 식별자·버전과 실제 manifest 가 같아야 한다
            $verification = $acquirer->confirmManifest($acquired->verification, $result['config'], $integrity);
            ZipInstallHelper::assertEntryFile($result['sourcePath'], 'module.php', 'modules');

            // _pending 이동부터 설치까지 같은 확장의 다른 작업과 겹치지 않게 잠근다 — 동시 업로드가 `_pending/{id}` 를 덮거나,
            // 409 를 받은 쪽 정리가 남의 pending 을 지우지 않게 한다. 안쪽 매니저 설치는 이 잠금에 합류한다(공개 #161).
            $operationLock = ExtensionOperationLock::acquire('module', $result['identifier'], 'install');

            $this->ensureModuleNotInstalled($result['identifier']);

            ZipInstallHelper::moveToPending(
                $result['sourcePath'], base_path('modules/_pending'), $result['identifier']
            );

            try {
                $info = $this->executeModuleInstall($result['identifier']);
                // 검증 결과를 설치 행에 남긴다 — 확장 상세의 서명 배지
                app(ExtensionIntegrityRecorder::class)->record('module', $result['identifier'], $verification);

                return array_merge($info, $verification->toInstallColumns());
            } catch (\Throwable $e) {
                $pendingPath = base_path('modules/_pending/'.$result['identifier']);
                if (File::exists($pendingPath)) {
                    File::deleteDirectory($pendingPath);
                }
                throw $e;
            }
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (PackageIntegrityException $e) {
            // 미서명 확인 필요(409)·서명 불일치·미신뢰 키(422) — 표지와 페이로드를 그대로 올려 컨트롤러가 싣는다(7.2.0)
            throw $e;
        } catch (ModuleOperationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            // GithubHelper·ZipInstallHelper 의 raw RuntimeException(잘못된 URL·다운로드
            // 실패·manifest 오류)을 도메인 예외로 승격한다 — 종전 422 계약 유지, 사유 보존.
            throw new ModuleOperationException('modules.errors.install_failed', ['error' => SafeExceptionMessage::for($e)], $e);
        } finally {
            if (File::exists($extractPath)) {
                File::deleteDirectory($extractPath);
            }
            if ($zipPath && File::exists($zipPath)) {
                File::delete($zipPath);
            }
            if (File::isDirectory($downloadDir)) {
                File::deleteDirectory($downloadDir);
            }
        }
    }

    /**
     * 모듈이 이미 설치되어 있는지 확인합니다.
     *
     * _bundled/_pending에만 존재하는 경우(is_installed=false)는 설치 허용합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return void 반환값 없음
     *
     * @throws \RuntimeException 이미 설치된 경우
     */
    private function ensureModuleNotInstalled(string $identifier): void
    {
        $this->moduleManager->loadModules();
        // 같은 요청에서 곧 설치하므로 `_bundled`·`_pending` 사본의 진입 파일을 실행하지 않는다 (공개 #159)
        $existingModule = $this->moduleManager->getModuleManifestInfo($identifier);

        if ($existingModule && $existingModule['is_installed']) {
            throw new ModuleOperationException('modules.errors.already_installed');
        }
    }

    /**
     * _pending에서 모듈을 설치합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return array 설치된 모듈 정보
     *
     * @throws \RuntimeException 설치 실패 시
     */
    private function executeModuleInstall(string $identifier): array
    {
        $this->moduleManager->loadModules();
        $result = $this->moduleManager->installModule($identifier, null, VendorMode::Auto, false, $failureReason);

        if (! $result) {
            // 사유를 실어 올리지 않으면 'modules.errors.install_failed' 의 치환 자리가
            // 비어 관리자 화면에 리터럴 ':error' 가 그대로 노출된다.
            throw new ModuleOperationException('modules.errors.install_failed', [
                'error' => $failureReason ?? __('modules.errors.unknown_error'),
            ]);
        }

        return $this->moduleManager->getModuleInfo($identifier);
    }

    /**
     * 모듈의 레이아웃을 파일에서 다시 읽어 DB에 갱신합니다.
     *
     * 기본은 keep — 운영자가 고친 화면을 지킨다. 덮어쓰기는 `$mode = Overwrite` 로 명시할 때만이다.
     *
     * @param  string  $moduleName  모듈명
     * @param  LayoutSyncMode  $mode  갱신 전략 (기본 keep)
     * @param  array<string, string>  $decisions  화면별 결정 ({@see LayoutSyncOptions})
     * @return array|null 갱신 결과 또는 null (모듈 정보 + `layout_sync`·`layout_preview`·`layout_warnings`)
     *
     * @throws ValidationException 레이아웃 갱신 실패 시
     */
    public function refreshModuleLayouts(string $moduleName, LayoutSyncMode $mode = LayoutSyncMode::Keep, array $decisions = []): ?array
    {
        return $this->refreshModuleLayoutsWith($moduleName, $mode, $decisions);
    }

    /**
     * 레이아웃 갱신을 미리 봅니다 — 실제 갱신과 같은 코드로 판정만 계산하고 DB·캐시는 그대로 둡니다.
     *
     * @param  string  $moduleName  모듈명
     * @param  LayoutSyncMode  $mode  갱신 전략
     * @param  array<string, string>  $decisions  화면별 결정
     * @return array{strategy: string, entries: list<array<string, mixed>>, summary: array<string, int>, has_conflicts: bool, conflict_screens: list<string>} 미리보기
     *
     * @throws ValidationException 모듈을 찾을 수 없거나 레이아웃을 읽지 못할 때
     */
    public function previewModuleLayoutRefresh(string $moduleName, LayoutSyncMode $mode = LayoutSyncMode::Keep, array $decisions = []): array
    {
        try {
            $this->moduleManager->loadModules();
            $result = LayoutSyncOptions::run(
                new LayoutSyncOptions(true, $decisions, null, 'refresh'),
                fn () => $this->moduleManager->refreshModuleLayouts($moduleName, $mode)
            );

            return $result['layout_preview'];
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'module_name' => [__('modules.refresh_layouts_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 레이아웃 갱신 본체 — 전략·결정을 실행 범위로 걸고 매니저를 부릅니다.
     *
     * @param  string  $moduleName  모듈명
     * @param  LayoutSyncMode  $mode  갱신 전략
     * @param  array<string, string>  $decisions  화면별 결정
     * @return array|null 갱신 결과 또는 null
     *
     * @throws ValidationException 레이아웃 갱신 실패 시
     */
    private function refreshModuleLayoutsWith(string $moduleName, LayoutSyncMode $mode, array $decisions): ?array
    {
        HookManager::doAction('core.modules.before_refresh_layouts', $moduleName);

        try {
            $this->moduleManager->loadModules();
            $result = LayoutSyncOptions::run(
                new LayoutSyncOptions(false, $decisions, null, 'refresh'),
                fn () => $this->moduleManager->refreshModuleLayouts($moduleName, $mode)
            );

            if ($result['success']) {
                $moduleInfo = $this->moduleManager->getModuleInfo($moduleName);

                HookManager::doAction('core.modules.after_refresh_layouts', $moduleName, $result);

                // 7.0 JSON 레이아웃의 깨진 조각 참조를 빈 자리로 등록한 경고
                if (is_array($moduleInfo)) {
                    $moduleInfo['layout_warnings'] = $result['layout_warnings'] ?? [];
                    $moduleInfo['layout_sync'] = $result['layout_sync'] ?? null;
                    $moduleInfo['layout_preview'] = $result['layout_preview'] ?? null;
                }

                return $moduleInfo;
            }

            return null;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'module_name' => [__('modules.refresh_layouts_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 모듈 에셋 파일 경로를 반환합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  string  $path  파일 경로
     * @return array{success: bool, filePath: string|null, mimeType: string|null, error: string|null}
     */
    public function getAssetFilePath(string $identifier, string $path): array
    {
        // 1. 활성화된 모듈 확인
        $module = $this->moduleRepository->findByIdentifier($identifier);

        if (! $module || $module->status !== ExtensionStatus::Active->value) {
            return [
                'success' => false,
                'filePath' => null,
                'mimeType' => null,
                'error' => 'module_not_found',
            ];
        }

        // 2. Path Traversal 2차 봉쇄 — 요청 규칙이 1차이고 이것이 2차다.
        //    형제 통로(템플릿)는 이 계층을 갖고 있었는데 여기만 없어, 규칙 한 줄이
        //    무력해지면 이 통로에는 남는 방어선이 없었다.
        $safePath = $this->sanitizeExtensionAssetPath($path);

        // 3. 파일 경로 구성 (모듈 루트 기준)
        $basePath = base_path('modules/'.$identifier);
        // 구분자는 `/` 로 잇는다 — Windows 에서 `DIRECTORY_SEPARATOR` 로 이으면
        // `base_path()` 가 돌려준 `/` 구간과 섞여 `modules/x\dist/js/a.js` 같은 혼합
        // 경로가 되고, 그 값을 그대로 돌려받는 소비처·계약 테스트가 어긋난다.
        // 봉쇄 판정(`extensionAssetPathIsContained`)은 `realpath()` 로 정규화한 뒤
        // 비교하므로 이 자리의 구분자에 영향받지 않는다.
        $filePath = $basePath.'/'.$safePath;

        // 4. 파일 존재 확인
        if (! file_exists($filePath) || ! is_file($filePath)) {
            return [
                'success' => false,
                'filePath' => null,
                'mimeType' => null,
                'error' => 'file_not_found',
            ];
        }

        // 정제만으로는 심볼릭 링크 경유 탈출을 걸러내지 못한다 — 해석된 절대 경로가
        // 기준 안인지 재확인한다.
        if (! $this->extensionAssetPathIsContained($filePath, $basePath)) {
            return [
                'success' => false,
                'filePath' => null,
                'mimeType' => null,
                'error' => 'file_not_found',
            ];
        }

        // 5. 보안 검증 (허용된 확장자만) — 요청 규칙이 1차이고 이것이 2차다.
        //    형제 통로(템플릿)는 이 계층을 갖고 있었는데 여기만 없어, 세 컨트롤러가 공통으로
        //    갖는 `file_type_not_allowed` 403 분기가 이 통로에서는 도달 불가였다. 「요청
        //    규칙이 이미 막으니 무해하다」는 방어가 되지 않는다 — 서비스는 확장에 열려 있어
        //    요청 규칙을 거치지 않는 호출부가 생기면 그 순간 남는 방어선이 없다.
        //    목록은 규칙 클래스가 SSoT 다(운영에서 소스맵을 차단하는 환경 분기가 거기 있다).
        if (! $this->extensionAssetExtensionIsAllowed($filePath, AllowedModuleFileType::getAllowedExtensions())) {
            return [
                'success' => false,
                'filePath' => null,
                'mimeType' => null,
                'error' => 'file_type_not_allowed',
            ];
        }

        // 6. MIME 타입 감지
        $mimeType = $this->extensionAssetMimeType($filePath);

        return [
            'success' => true,
            'filePath' => $filePath,
            'mimeType' => $mimeType,
            'error' => null,
        ];
    }

    /**
     * 모듈 편집기 스펙(editor-spec.json) 디코드 결과를 반환합니다.
     *
     * 활성 모듈만 대상으로 하며, 설치본(`modules/{id}`)만 읽습니다(배포 원본 폴백 없음).
     * editor-spec.json 은 수작업 작성 파일로 모듈 루트(module.json 옆)에 둡니다.
     * 파일 미존재/미작성 시 spec=null 로 폴백합니다(편집 컨트롤 부재).
     *
     * @param  string  $identifier  모듈 식별자 (vendor-module 형식)
     * @return array{success: bool, spec: array<string, mixed>|null, error: string|null}
     */
    public function getEditorSpec(string $identifier): array
    {
        $module = $this->moduleRepository->findByIdentifier($identifier);

        if (! $module || $module->status !== ExtensionStatus::Active->value) {
            return ['success' => false, 'spec' => null, 'error' => 'module_not_found'];
        }

        // 분할 editor-spec.json 은 manifest + `$include` 블록으로 구성되므로
        // 단순 디코드가 아닌 합본이 필요하다. 활성 디렉토리만 기준으로 합본한다
        // (_bundled 폴백 없음). _bundled 작업분은 module:update 로 활성에
        // 반영된 뒤에만 런타임에 보인다. 미분할 파일은 원본 그대로(하위 호환).
        $spec = EditorSpecAssembler::assemble(
            base_path("modules/{$identifier}/editor-spec.json")
        );

        return ['success' => true, 'spec' => $spec, 'error' => null];
    }

    /**
     * 모듈 컴포넌트 매니페스트(components.json) 디코드 결과를 반환합니다.
     *
     * components.json 은 module:build 산출물로 모듈 루트에 둡니다.
     * 설치본(`modules/{id}/components.json`)만 읽으며, 설치본에 없으면(구버전 모듈 등)
     * 배포 원본을 대신 읽지 않고 components=null 로 둡니다(무손실 보존 디그레이드 — 원칙 4.6).
     *
     * @param  string  $identifier  모듈 식별자
     * @return array{success: bool, components: array<string, mixed>|null, error: string|null}
     */
    public function getComponents(string $identifier): array
    {
        $module = $this->moduleRepository->findByIdentifier($identifier);

        if (! $module || $module->status !== ExtensionStatus::Active->value) {
            return ['success' => false, 'components' => null, 'error' => 'module_not_found'];
        }

        $components = $this->readInstalledJson("modules/{$identifier}/components.json");

        return ['success' => true, 'components' => $components, 'error' => null];
    }

    /**
     * 설치본의 JSON 파일을 읽어 디코드합니다.
     *
     * 배포 원본(`modules/_bundled/{id}`)은 대신 읽지 않는다 — 런타임·편집기는 실제로 돌아가는
     * 설치본만 기준으로 삼는다.
     *
     * @param  string  $relativePath  base_path 기준 상대 경로 (modules/{id}/file.json)
     * @return array<string, mixed>|null 디코드된 배열, 미존재/파싱 실패 시 null
     */
    private function readInstalledJson(string $relativePath): ?array
    {
        $path = base_path($relativePath);
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * 모듈의 변경 내역(changelog)을 조회합니다.
     *
     * source가 'github'이면 GitHub에서 원격 CHANGELOG.md를 가져와 파싱합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  string|null  $source  소스 ('active', 'bundled', 'github')
     * @param  string|null  $fromVersion  시작 버전 (초과)
     * @param  string|null  $toVersion  끝 버전 (이하)
     * @return array 변경 내역 배열
     */
    public function getModuleChangelog(string $identifier, ?string $source = null, ?string $fromVersion = null, ?string $toVersion = null): array
    {
        // GitHub 소스: 원격에서 CHANGELOG.md를 가져옴
        if ($source === 'github') {
            return $this->fetchRemoteChangelog($identifier, $fromVersion, $toVersion);
        }

        $basePath = base_path('modules');
        $filePath = ChangelogParser::resolveChangelogPath($basePath, $identifier, $source);

        if ($filePath === null) {
            return [];
        }

        if ($fromVersion !== null && $toVersion !== null) {
            return ChangelogParser::getVersionRange($filePath, $fromVersion, $toVersion);
        }

        return ChangelogParser::parse($filePath);
    }

    /**
     * GitHub에서 원격 CHANGELOG.md를 가져와 파싱합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  string|null  $fromVersion  시작 버전 (초과)
     * @param  string|null  $toVersion  끝 버전 (이하)
     * @return array 변경 내역 배열
     */
    private function fetchRemoteChangelog(string $identifier, ?string $fromVersion = null, ?string $toVersion = null): array
    {
        $module = $this->moduleManager->getModule($identifier);

        if (! $module) {
            return [];
        }

        $githubUrl = $module->getGithubUrl();

        if (empty($githubUrl)) {
            // GitHub URL이 없으면 bundled 폴백
            return $this->getModuleChangelog($identifier, 'bundled', $fromVersion, $toVersion);
        }

        try {
            [$owner, $repo] = GithubHelper::parseUrl($githubUrl);
        } catch (\RuntimeException $e) {
            return $this->getModuleChangelog($identifier, 'bundled', $fromVersion, $toVersion);
        }

        // 최신 버전 태그로 CHANGELOG.md 가져오기
        $ref = $toVersion ?? 'main';
        $content = GithubHelper::fetchRawFile($owner, $repo, $ref, 'CHANGELOG.md');

        if ($content === null) {
            // 원격 실패 시 bundled 폴백
            return $this->getModuleChangelog($identifier, 'bundled', $fromVersion, $toVersion);
        }

        if ($fromVersion !== null && $toVersion !== null) {
            return ChangelogParser::getVersionRangeFromString($content, $fromVersion, $toVersion);
        }

        return ChangelogParser::parseFromString($content);
    }
}
