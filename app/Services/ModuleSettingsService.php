<?php

namespace App\Services;

use App\Contracts\Extension\ModuleSettingsInterface;
use App\Extension\HookManager;
use App\Extension\ModuleManager;
use App\Extension\Settings\ExtensionSettingsDeclaration;
use App\Extension\Settings\ExtensionSettingsSynchronizer;
use App\Extension\Settings\SettingsSyncReport;
use App\Extension\Support\ComputedSettingKeys;
use App\Extension\TemplateManager;
use App\Traits\FiltersFrontendSchema;
use App\Traits\NormalizesSettingsData;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * 모듈 설정 관리 서비스
 *
 * 모듈의 설정값을 파일 기반으로 조회, 저장하며 민감한 필드는 암호화합니다.
 * 설정 파일은 storage/app/modules/{identifier}/settings/setting.json에 저장됩니다.
 *
 * 모듈 개발자는 공통 설정 시스템 연동 여부를 선택할 수 있습니다:
 * - 연동: getConfigValues() 오버라이드 또는 config/settings/defaults.json 생성
 * - 미연동: 자체 환경설정 페이지/API 구현
 */
class ModuleSettingsService
{
    use FiltersFrontendSchema;
    use NormalizesSettingsData;

    /**
     * 설정 파일명
     */
    private const SETTINGS_FILENAME = 'setting.json';

    /**
     * 설정 캐시 (identifier => settings)
     *
     * @var array<string, array>
     */
    private array $settingsCache = [];

    /**
     * 모듈별 설정 서비스 캐시 (identifier => service|false)
     *
     * false는 검색 완료 + 미발견을 의미합니다.
     *
     * @var array<string, ModuleSettingsInterface|false>
     */
    private array $moduleServiceCache = [];

    /**
     * ModuleSettingsService 생성자
     *
     * @param  ModuleManager  $moduleManager  모듈 매니저
     * @param  TemplateManager  $templateManager  템플릿 매니저 (오버라이드 확인용)
     * @param  LayoutService  $layoutService  레이아웃 서비스 (sanitize 재사용)
     */
    public function __construct(
        private ModuleManager $moduleManager,
        private TemplateManager $templateManager,
        private LayoutService $layoutService
    ) {}

    /**
     * 모듈 설정을 조회합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  string|null  $key  특정 설정 키 (null이면 전체 설정, 도트 노테이션 지원)
     * @param  mixed  $default  기본값
     * @return mixed 설정 값
     */
    public function get(string $identifier, ?string $key = null, mixed $default = null): mixed
    {
        // 모듈별 설정 서비스가 있으면 위임
        $moduleService = $this->resolveModuleService($identifier);
        if ($moduleService !== null) {
            if ($key === null) {
                return $moduleService->getAllSettings();
            }

            return $moduleService->getSetting($key, $default);
        }

        // 캐시된 설정이 있으면 사용
        if (isset($this->settingsCache[$identifier])) {
            $settings = $this->settingsCache[$identifier];

            if ($key === null) {
                return $settings;
            }

            return Arr::get($settings, $key, $default);
        }

        // 모듈 인스턴스 확인
        $moduleInstance = $this->moduleManager->getModule($identifier);
        if (! $moduleInstance) {
            return $default;
        }

        // 기본값 로드
        $defaults = $moduleInstance->getConfigValues();

        // 저장된 설정 파일 로드 — 계산값 키는 파일에 남아 있어도 무시하고 늘 실시간 값(기본값)을 쓴다 (7.1.3)
        $savedSettings = ComputedSettingKeys::strip($this->loadSettingsFromFile($identifier), ComputedSettingKeys::of($moduleInstance));

        // 기본값과 저장된 설정 병합
        $settings = array_merge($defaults, $savedSettings);

        // 스키마 기반으로 민감한 필드 복호화
        $schema = $moduleInstance->getSettingsSchema();
        $settings = $this->decryptSensitiveFields($settings, $schema);

        // defaults 스키마에 맞게 정규화 (하위호환성)
        $settings = $this->normalizeCategoryData($settings, $defaults);

        // 캐시에 저장
        $this->settingsCache[$identifier] = $settings;

        if ($key === null) {
            return $settings;
        }

        return Arr::get($settings, $key, $default);
    }

    /**
     * 모듈별 설정 서비스를 자동 검색합니다.
     *
     * 다음 순서로 설정 서비스를 찾습니다:
     * 1. 인터페이스 바인딩: Modules\{Vendor}\{Module}\Contracts\{Module}SettingsServiceInterface
     * 2. 구체 클래스: Modules\{Vendor}\{Module}\Services\{Module}SettingsService
     *
     * @param  string  $identifier  모듈 식별자 (예: sirsoft-ecommerce)
     * @return ModuleSettingsInterface|null 설정 서비스 인스턴스
     */
    public function resolveModuleService(string $identifier): ?ModuleSettingsInterface
    {
        // 캐시 확인 (false = 검색 완료 + 미발견)
        if (array_key_exists($identifier, $this->moduleServiceCache)) {
            $cached = $this->moduleServiceCache[$identifier];

            return $cached === false ? null : $cached;
        }

        $service = $this->discoverModuleService($identifier);
        $this->moduleServiceCache[$identifier] = $service ?? false;

        return $service;
    }

    /**
     * 모듈별 설정 서비스를 검색합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return ModuleSettingsInterface|null 설정 서비스 인스턴스
     */
    private function discoverModuleService(string $identifier): ?ModuleSettingsInterface
    {
        // vendor-module 형식을 네임스페이스로 변환
        $parts = explode('-', $identifier);
        if (count($parts) < 2) {
            return null;
        }

        $vendor = ucfirst($parts[0]);
        $moduleName = ucfirst($parts[1]);

        // 1. 인터페이스 바인딩 확인
        $interfaceClass = "Modules\\{$vendor}\\{$moduleName}\\Contracts\\{$moduleName}SettingsServiceInterface";
        if (app()->bound($interfaceClass)) {
            $service = app()->make($interfaceClass);
            if ($service instanceof ModuleSettingsInterface) {
                return $service;
            }
        }

        // 2. 구체 클래스 확인
        $concreteClass = "Modules\\{$vendor}\\{$moduleName}\\Services\\{$moduleName}SettingsService";
        if (class_exists($concreteClass)) {
            $service = app()->make($concreteClass);
            if ($service instanceof ModuleSettingsInterface) {
                return $service;
            }
        }

        return null;
    }

    /**
     * 설정 파일에서 설정을 로드합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return array 설정 배열
     */
    private function loadSettingsFromFile(string $identifier): array
    {
        $moduleInstance = $this->moduleManager->getModule($identifier);
        if (! $moduleInstance) {
            return [];
        }

        $storage = $moduleInstance->getStorage();

        if (! $storage->exists('settings', self::SETTINGS_FILENAME)) {
            return [];
        }

        $content = $storage->get('settings', self::SETTINGS_FILENAME);
        if ($content === null) {
            return [];
        }

        $settings = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::error('모듈 설정 파일 JSON 파싱 실패', [
                'identifier' => $identifier,
                'error' => json_last_error_msg(),
            ]);

            return [];
        }

        return $settings ?? [];
    }

    /**
     * 모듈 환경설정을 저장합니다.
     *
     * @deprecated 7.2.2 코어·번들 모듈의 운영 저장 경로는 각 모듈의 설정 서비스(`saveSettings()`)를 쓰고, 저장 전 훅
     *             `core.module_settings.before_save`·`filter_save_data` 는 그 경로(관리자 저장 컨트롤러·`settings:set`)에서
     *             발화한다. 이 메서드는 호출처가 없다 — 확장이 직접 부르는 경우를 위해 동작은 그대로 둔다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  array  $settings  저장할 설정 배열
     * @return bool 저장 성공 여부
     */
    public function save(string $identifier, array $settings): bool
    {
        // Before 훅
        HookManager::doAction('core.module_settings.before_save', $identifier, $settings);

        // 필터 훅 - 설정 데이터 변형
        $settings = HookManager::applyFilters('core.module_settings.filter_save_data', $settings, $identifier);

        // 모듈 인스턴스 확인
        $moduleInstance = $this->moduleManager->getModule($identifier);
        if (! $moduleInstance) {
            return false;
        }

        // 기본값 로드
        $defaults = $moduleInstance->getConfigValues();

        // defaults 스키마에 맞게 정규화
        $settings = $this->normalizeCategoryData($settings, $defaults);

        // 스키마 기반으로 민감한 필드 암호화
        $schema = $moduleInstance->getSettingsSchema();
        $settings = $this->encryptSensitiveFields($settings, $schema);

        // 기존 설정과 병합 — 계산값 키는 요청에서도 기존 파일에서도 빼고 쓴다 (7.1.3)
        $computedKeys = ComputedSettingKeys::of($moduleInstance);
        $existingSettings = ComputedSettingKeys::strip($this->loadSettingsFromFile($identifier), $computedKeys);
        $mergedSettings = array_merge($existingSettings, ComputedSettingKeys::strip($settings, $computedKeys));

        // 파일에 저장
        $result = $this->saveSettingsToFile($identifier, $mergedSettings);

        // 캐시 초기화
        if ($result) {
            unset($this->settingsCache[$identifier]);
        }

        // After 훅
        HookManager::doAction('core.module_settings.after_save', $identifier, $mergedSettings, $result);

        return $result;
    }

    /**
     * 설정을 파일에 저장합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  array  $settings  설정 배열
     * @return bool 저장 성공 여부
     */
    private function saveSettingsToFile(string $identifier, array $settings): bool
    {
        $moduleInstance = $this->moduleManager->getModule($identifier);
        if (! $moduleInstance) {
            return false;
        }

        $storage = $moduleInstance->getStorage();
        $content = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return $storage->put('settings', self::SETTINGS_FILENAME, $content);
    }

    /**
     * 모듈 환경설정을 기본값으로 초기화합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return bool 초기화 성공 여부
     *
     * @deprecated 7.2.2 호출처가 없다(관리자 화면에 모듈 설정 초기화 기능이 없다). `core.module_settings.before_reset`·`after_reset`
     *             은 현재 발화하지 않는다. 동작은 그대로 둔다.
     */
    public function reset(string $identifier): bool
    {
        // Before 훅
        HookManager::doAction('core.module_settings.before_reset', $identifier);

        $moduleInstance = $this->moduleManager->getModule($identifier);
        if (! $moduleInstance) {
            // 캐시만 초기화
            unset($this->settingsCache[$identifier]);

            return true;
        }

        $storage = $moduleInstance->getStorage();

        if ($storage->exists('settings', self::SETTINGS_FILENAME)) {
            $storage->delete('settings', self::SETTINGS_FILENAME);
        }

        // 캐시 초기화
        unset($this->settingsCache[$identifier]);

        // After 훅
        HookManager::doAction('core.module_settings.after_reset', $identifier);

        return true;
    }

    /**
     * 모듈의 설정 디렉토리를 삭제합니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @return bool 삭제 성공 여부
     *
     * @deprecated 7.2.2 호출처가 없다 — 「데이터도 삭제」 제거는 ModuleManager 가 폴더를 지우고 같은 이름의
     *             `before_delete_directory`·`after_delete_directory` 훅을 그 자리에서 낸다. 동작은 그대로 둔다.
     */
    public function deleteSettingsDirectory(string $identifier): bool
    {
        // Before 훅
        HookManager::doAction('core.module_settings.before_delete_directory', $identifier);

        $moduleInstance = $this->moduleManager->getModule($identifier);
        if ($moduleInstance) {
            $storage = $moduleInstance->getStorage();

            // 설정 카테고리 디렉토리 삭제 ({identifier}/settings) — 확장 루트는 드라이버가
            // 파괴 작업 대상으로 허용하지 않으므로 카테고리 전체 삭제 API 로만 정리한다
            $storage->deleteAll('settings');
        }

        // 캐시 초기화
        unset($this->settingsCache[$identifier]);

        // After 훅
        HookManager::doAction('core.module_settings.after_delete_directory', $identifier);

        return true;
    }

    /**
     * 모듈 패키지가 바뀐 뒤(업데이트) 새 판 기본값을 저장된 설정 파일에 3자 병합합니다.
     *
     * 새 판이 더한 항목(배열 원소·구조체 키·목록 항목)은 들이고 운영자가 바꾸거나 지운 값은 둔다. 기준은 설치·직전
     * 업데이트 때 남긴 스냅샷이 1차, 없으면 이 업데이트의 백업이 2차다. 실패해도 예외를 던지지 않는다.
     *
     * 끝나면 설정 화면 저장과 같은 후처리(요청 캐시·설정 미러·설정 버전)를 한다 — 새 판 기본값이 바뀌면 저장 파일을 고쳐 쓰지
     * 않았어도 실제로 읽히는 값(기본값 위에 저장값)이 바뀌므로, 템플릿 경로처럼 매번 한다. 빠지면 상주 프로세스(큐 워커)가
     * 재시작 전까지 옛 설정을 읽는다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  string|null  $backupPath  이 업데이트의 백업 디렉토리
     * @return array{applied_count: int, conflict_count: int, kept_no_base_count: int, kept_invalid_count: int, entries: list<array<string, mixed>>, deferred_to_live?: true} 병합 요약 (검수 서버면 `deferred_to_live`)
     */
    public function refreshAfterPackageChange(string $identifier, ?string $backupPath = null): array
    {
        $moduleInstance = $this->moduleManager->getModule($identifier);
        $declaration = $moduleInstance ? ExtensionSettingsDeclaration::read($moduleInstance) : null;

        $report = $declaration === null
            ? (new SettingsSyncReport)->toArray()
            : app(ExtensionSettingsSynchronizer::class)->sync(
                'modules',
                $identifier,
                $declaration['defaults'],
                $declaration['merge'],
                $backupPath,
                fn (array $defaults): array => ComputedSettingKeys::strip($defaults, ComputedSettingKeys::of($moduleInstance)),
            );

        unset($this->settingsCache[$identifier]);

        try {
            g7_refresh_module_settings_config($identifier);
        } catch (\Throwable $e) {
            Log::warning('모듈 업데이트 뒤 설정 미러 갱신 실패 — 다음 저장·재시작 때 따라온다', ['module' => $identifier, 'error' => $e->getMessage()]);
        }

        return $report;
    }

    /**
     * 설정 캐시를 초기화합니다.
     *
     * @param  string|null  $identifier  특정 모듈만 초기화 (null이면 전체)
     * @return void
     */
    public function clearCache(?string $identifier = null): void
    {
        if ($identifier !== null) {
            unset($this->settingsCache[$identifier]);
        } else {
            $this->settingsCache = [];
        }
    }

    /**
     * 활성화된 모든 모듈의 설정을 조회합니다.
     *
     * 프론트엔드 전역 변수(G7Config.modules)로 주입하기 위해 사용됩니다.
     * defaults.json의 frontend_schema 기반으로 expose: true인 필드만 포함됩니다.
     * 공통 설정 시스템을 사용하는 모듈만 포함됩니다.
     *
     * @return array<string, array> 모듈 식별자를 키로 하는 설정 배열
     */
    public function getAllActiveSettings(): array
    {
        $result = [];
        $activeModules = $this->moduleManager->getActiveModules();

        foreach ($activeModules as $module) {
            $identifier = $module->getIdentifier();

            // 공통 설정 시스템을 사용하는 모듈만 처리
            if (! $module->hasSettings()) {
                continue;
            }

            // 설정 조회 (이미 복호화됨)
            $settings = $this->get($identifier);

            // defaults.json에서 frontend_schema 로드
            $frontendSchema = $this->loadFrontendSchema($module->getSettingsDefaultsPath());

            // frontend_schema 기반으로 expose: true인 필드만 필터링
            $settings = $this->filterByFrontendSchema($settings, $frontendSchema);

            // 확장이 공개 설정에서 키를 더 뺄 수 있는 지점 (배열이 아닌 반환값은 버린다)
            $filtered = HookManager::applyFilters('core.module_settings.filter_frontend_settings', $settings, $identifier);
            if (is_array($filtered)) {
                $settings = $filtered;
            }

            // 필터링 후 설정이 있는 경우만 결과에 포함
            if (! empty($settings)) {
                $result[$identifier] = $settings;
            }
        }

        return $result;
    }

    /**
     * 민감한 필드를 암호화합니다.
     *
     * @param  array  $settings  설정 배열
     * @param  array  $schema  설정 스키마
     * @return array 암호화된 설정 배열
     */
    private function encryptSensitiveFields(array $settings, array $schema): array
    {
        foreach ($schema as $field => $config) {
            if (($config['sensitive'] ?? false) && isset($settings[$field]) && $settings[$field] !== '') {
                // 이미 암호화된 값인지 확인 (eyJ로 시작하는 Base64)
                if (! $this->isEncrypted($settings[$field])) {
                    $settings[$field] = Crypt::encryptString($settings[$field]);
                }
            }
        }

        return $settings;
    }

    /**
     * 민감한 필드를 복호화합니다.
     *
     * @param  array  $config  설정 배열
     * @param  array  $schema  설정 스키마
     * @return array 복호화된 설정 배열
     */
    private function decryptSensitiveFields(array $config, array $schema): array
    {
        foreach ($schema as $field => $fieldConfig) {
            if (($fieldConfig['sensitive'] ?? false) && isset($config[$field]) && $config[$field] !== '') {
                try {
                    $config[$field] = Crypt::decryptString($config[$field]);
                } catch (\Exception $e) {
                    // 복호화 실패 시 원래 값 유지 (암호화되지 않은 레거시 데이터)
                }
            }
        }

        return $config;
    }

    /**
     * 값이 이미 암호화되어 있는지 확인합니다.
     *
     * @param  string  $value  확인할 값
     * @return bool 암호화 여부
     */
    private function isEncrypted(string $value): bool
    {
        // Laravel Crypt는 JSON을 Base64 인코딩하므로 eyJ로 시작
        if (! str_starts_with($value, 'eyJ')) {
            return false;
        }

        try {
            Crypt::decryptString($value);

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}
