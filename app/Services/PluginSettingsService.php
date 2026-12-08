<?php

namespace App\Services;

use App\Extension\Consent\ConsentManager;
use App\Extension\HookManager;
use App\Extension\PluginManager;
use App\Extension\Settings\ExtensionSettingsDeclaration;
use App\Extension\Settings\ExtensionSettingsSynchronizer;
use App\Extension\Settings\SettingsSyncReport;
use App\Extension\Support\ComputedSettingKeys;
use App\Extension\TemplateManager;
use App\Support\ExtensionSettingsMirror;
use App\Support\LayoutMarkup\EmptyMap;
use App\Support\LayoutMarkup\LayoutMarkupCompiler;
use App\Support\LayoutMarkup\MarkupCompileContextResolver;
use App\Support\SensitiveSettingMask;
use App\Support\SettingsVersion;
use App\Traits\FiltersFrontendSchema;
use App\Traits\NormalizesSettingsData;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * 플러그인 설정 관리 서비스
 *
 * 플러그인의 설정값을 파일 기반으로 조회, 저장하며 민감한 필드는 암호화합니다.
 * 설정 파일은 storage/app/plugins/{identifier}/settings/setting.json에 저장됩니다.
 * 설정 레이아웃은 플러그인이 제공하는 JSON 파일에서 읽어옵니다.
 */
class PluginSettingsService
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
     * 복호화 전 설정 캐시 (identifier => 기본값+저장값 병합, 계산값 키 제외)
     *
     * 설정 미러는 민감 필드를 버리므로 복호화가 필요 없다. 미러가 먼저 읽어도 파일은 한 번만 읽고,
     * 뒤이어 `get()` 이 불리면 이 값을 복호화해 쓴다.
     *
     * @var array<string, array>
     */
    private array $rawSettingsCache = [];

    /**
     * PluginSettingsService 생성자
     *
     * @param  PluginManager  $pluginManager  플러그인 매니저
     * @param  TemplateManager  $templateManager  템플릿 매니저 (오버라이드 확인용)
     * @param  LayoutService  $layoutService  레이아웃 서비스 (sanitize 재사용)
     */
    public function __construct(
        private PluginManager $pluginManager,
        private TemplateManager $templateManager,
        private LayoutService $layoutService
    ) {}

    /**
     * 플러그인 설정을 조회합니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  string|null  $key  특정 설정 키 (null이면 전체 설정, 도트 노테이션 지원)
     * @param  mixed  $default  기본값
     * @return mixed 설정 값
     */
    public function get(string $identifier, ?string $key = null, mixed $default = null): mixed
    {
        // 캐시된 설정이 있으면 사용
        if (isset($this->settingsCache[$identifier])) {
            $settings = $this->settingsCache[$identifier];

            if ($key === null) {
                return $settings;
            }

            return Arr::get($settings, $key, $default);
        }

        // 플러그인 인스턴스 확인
        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        if (! $pluginInstance) {
            return $default;
        }

        // 기본값 로드
        $defaults = $pluginInstance->getConfigValues();

        // 기본값과 저장된 설정 병합 (복호화 전 원값 — 미러가 먼저 읽었으면 그 값을 쓴다)
        $settings = $this->rawSettings($identifier, $pluginInstance, $defaults);

        // 스키마 기반으로 민감한 필드 복호화
        $schema = $pluginInstance->getSettingsSchema();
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
     * 설정 미러에 담을 값을 반환합니다 — 민감 필드를 복호화하지 않고 키째 뺀 값.
     *
     * 미러는 봇 전용 화면 생성기가 키 제한 없이 읽는 경로라 민감값을 담지 않는다. 담지 않을 값을 복호화했다가
     * 버리던 낭비를 없앤다. 반환 형태는 `get()` 에서 민감 키를 뺀 것과 같다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return array<string, mixed> 민감 필드를 뺀 설정 (플러그인이 없으면 빈 배열)
     */
    public function getForMirror(string $identifier): array
    {
        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        if (! $pluginInstance) {
            return [];
        }

        $defaults = $pluginInstance->getConfigValues();
        $settings = $this->normalizeCategoryData($this->rawSettings($identifier, $pluginInstance, $defaults), $defaults);

        return SensitiveSettingMask::strip($settings, $pluginInstance->getSettingsSchema());
    }

    /**
     * 기본값과 저장된 설정을 병합한 복호화 전 값을 반환합니다 (요청 안에서 파일은 한 번만 읽는다).
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  object  $pluginInstance  플러그인 인스턴스
     * @param  array<string, mixed>  $defaults  플러그인 기본값
     * @return array<string, mixed> 병합 값 (민감 필드는 저장된 암호문 그대로)
     */
    private function rawSettings(string $identifier, object $pluginInstance, array $defaults): array
    {
        if (! isset($this->rawSettingsCache[$identifier])) {
            // 저장된 설정 파일 로드 — 계산값 키는 파일에 남아 있어도 무시하고 늘 실시간 값(기본값)을 쓴다 (7.1.3)
            $savedSettings = ComputedSettingKeys::strip($this->loadSettingsFromFile($identifier), ComputedSettingKeys::of($pluginInstance));

            $this->rawSettingsCache[$identifier] = array_merge($defaults, $savedSettings);
        }

        return $this->rawSettingsCache[$identifier];
    }

    /**
     * 설정 파일에서 설정을 로드합니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return array 설정 배열
     */
    private function loadSettingsFromFile(string $identifier): array
    {
        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        if (! $pluginInstance) {
            return [];
        }

        $storage = $pluginInstance->getStorage();

        if (! $storage->exists('settings', self::SETTINGS_FILENAME)) {
            return [];
        }

        $content = $storage->get('settings', self::SETTINGS_FILENAME);
        if ($content === null) {
            return [];
        }

        $settings = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::error('플러그인 설정 파일 JSON 파싱 실패', [
                'identifier' => $identifier,
                'error' => json_last_error_msg(),
            ]);

            return [];
        }

        return $settings ?? [];
    }

    /**
     * 플러그인 설정을 저장합니다.
     *
     * 스키마의 sensitive 필드는 암호화하여 보관하며, 화면이 마스크를 그대로 되돌려 보낸 항목은
     * "변경 없음" 으로 보아 기존 값을 유지합니다. 저장은 기존 설정 위 병합이므로 요청에 없는
     * 키는 종전 값이 남습니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  array<string, mixed>  $settings  저장할 설정 (검증 통과분)
     * @param  string|null  $failureReason  실패 시 사유가 담기는 out 파라미터 (성공 시 null)
     * @return bool 저장 성공 여부
     */
    public function save(string $identifier, array $settings, ?string &$failureReason = null): bool
    {
        $failureReason = null;

        // Before 훅
        HookManager::doAction('core.plugin_settings.before_save', $identifier, $settings);

        // 필터 훅 - 설정 데이터 변형
        $settings = HookManager::applyFilters('core.plugin_settings.filter_save_data', $settings, $identifier);

        // 플러그인 인스턴스 확인
        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        if (! $pluginInstance) {
            $failureReason = __('plugins.errors.not_found', ['plugin' => $identifier]);

            return false;
        }

        // 기본값 로드
        $defaults = $pluginInstance->getConfigValues();

        // defaults 스키마에 맞게 정규화
        $settings = $this->normalizeCategoryData($settings, $defaults);

        // 스키마 기반으로 민감한 필드 암호화
        $schema = $pluginInstance->getSettingsSchema();
        // 화면이 마스크를 그대로 되돌려 보낸 sensitive 필드는 "변경 없음" 이다 — 병합에서 기존 값이
        // 유지되도록 요청에서 제거한다. 빈 문자열은 제거하지 않는다(지우겠다는 명시적 의사).
        $settings = SensitiveSettingMask::stripUnchanged($settings, $schema);
        $settings = $this->encryptSensitiveFields($settings, $schema);

        // 기존 설정과 병합 — 계산값 키는 요청에서도 기존 파일에서도 빼고 쓴다(옛 파일에 굳은 값도 이번 저장에서 지운다, 7.1.3)
        $computedKeys = ComputedSettingKeys::of($pluginInstance);
        $existingSettings = ComputedSettingKeys::strip($this->loadSettingsFromFile($identifier), $computedKeys);
        $mergedSettings = array_merge($existingSettings, ComputedSettingKeys::strip($settings, $computedKeys));

        // 파일에 저장
        $result = $this->saveSettingsToFile($identifier, $mergedSettings);

        if (! $result && $failureReason === null) {
            // 파일 쓰기 실패 — 스토리지 드라이버가 사유를 돌려주지 않으므로 일반 문구로 대체한다.
            $failureReason = __('plugins.errors.unknown_error');
        }

        // 캐시 초기화
        if ($result) {
            unset($this->settingsCache[$identifier], $this->rawSettingsCache[$identifier]);

            // 같은 프로세스의 config 미러도 즉시 다시 채운다 (공개이슈 #109) —
            // 이 호출이 없으면 상주 프로세스가 저장 후에도 옛 값을 계속 읽는다.
            app(ExtensionSettingsMirror::class)->refreshPlugin($identifier);

            // 큐 워커가 바뀐 것을 알 수 있도록 설정 버전을 올린다 — 워커는 작업 시작 전에 비교해 다시 읽는다.
            SettingsVersion::bump();

            // 동의 제공자의 수집 여부가 플러그인 설정에 달려 있을 수 있다 — 같은 요청의 선택 상태 메모를 비운다
            if (app()->resolved(ConsentManager::class)) {
                app(ConsentManager::class)->forgetSelection();
            }
        }

        // After 훅
        HookManager::doAction('core.plugin_settings.after_save', $identifier, $mergedSettings, $result);

        return $result;
    }

    /**
     * 설정을 파일에 저장합니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  array  $settings  설정 배열
     * @return bool 저장 성공 여부
     */
    private function saveSettingsToFile(string $identifier, array $settings): bool
    {
        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        if (! $pluginInstance) {
            return false;
        }

        $storage = $pluginInstance->getStorage();
        $content = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return $storage->put('settings', self::SETTINGS_FILENAME, $content);
    }

    /**
     * 플러그인 설정을 기본값으로 되돌립니다.
     *
     * 설정 파일을 삭제하고 캐시를 비웁니다 — 이후 조회는 플러그인이 선언한 기본값을 돌려줍니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return bool 초기화 성공 여부
     *
     * @deprecated 7.2.2 호출처가 없다(관리자 화면에 플러그인 설정 초기화 기능이 없다). `core.plugin_settings.before_reset`·`after_reset`
     *             은 현재 발화하지 않는다. 동작은 그대로 둔다.
     */
    public function reset(string $identifier): bool
    {
        // Before 훅
        HookManager::doAction('core.plugin_settings.before_reset', $identifier);

        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        if (! $pluginInstance) {
            // 캐시만 초기화
            unset($this->settingsCache[$identifier], $this->rawSettingsCache[$identifier]);

            return true;
        }

        $storage = $pluginInstance->getStorage();

        if ($storage->exists('settings', self::SETTINGS_FILENAME)) {
            $storage->delete('settings', self::SETTINGS_FILENAME);
        }

        // 캐시 초기화
        unset($this->settingsCache[$identifier], $this->rawSettingsCache[$identifier]);

        // 초기화도 값을 바꾸는 쓰기다 — 미러를 두면 같은 프로세스가 초기화 전 값을
        // 계속 읽는다 (저장 경로와 동일 결함, 공개이슈 #109).
        app(ExtensionSettingsMirror::class)->refreshPlugin($identifier);
        SettingsVersion::bump();

        if (app()->resolved(ConsentManager::class)) {
            app(ConsentManager::class)->forgetSelection();
        }

        // After 훅
        HookManager::doAction('core.plugin_settings.after_reset', $identifier);

        return true;
    }

    /**
     * 플러그인 설정 디렉토리를 통째로 삭제합니다.
     *
     * 플러그인 삭제 시 남은 설정 파일을 정리하는 용도입니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return bool 삭제 성공 여부
     *
     * @deprecated 7.2.2 호출처가 없다 — 「데이터도 삭제」 제거는 PluginManager 가 폴더를 지우고 같은 이름의
     *             `before_delete_directory`·`after_delete_directory` 훅을 그 자리에서 낸다. 동작은 그대로 둔다.
     */
    public function deleteSettingsDirectory(string $identifier): bool
    {
        // Before 훅
        HookManager::doAction('core.plugin_settings.before_delete_directory', $identifier);

        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        if ($pluginInstance) {
            $storage = $pluginInstance->getStorage();

            // 설정 카테고리 디렉토리 삭제 ({identifier}/settings) — 확장 루트는 드라이버가
            // 파괴 작업 대상으로 허용하지 않으므로 카테고리 전체 삭제 API 로만 정리한다
            $storage->deleteAll('settings');
        }

        // 캐시 초기화
        unset($this->settingsCache[$identifier], $this->rawSettingsCache[$identifier]);

        // After 훅
        HookManager::doAction('core.plugin_settings.after_delete_directory', $identifier);

        return true;
    }

    /**
     * 플러그인 패키지가 바뀐 뒤(업데이트) 새 판 기본값을 저장된 설정 파일에 3자 병합합니다.
     *
     * 새 판이 더한 항목(배열 원소·구조체 키·목록 항목)은 들이고 운영자가 바꾸거나 지운 값은 둔다. 기준은 설치·직전
     * 업데이트 때 남긴 스냅샷이 1차, 없으면 이 업데이트의 백업이 2차다. 실패해도 예외를 던지지 않는다.
     *
     * 끝나면 설정 화면 저장과 같은 후처리(요청 캐시·설정 미러·설정 버전)를 한다 — 새 판 기본값이 바뀌면 저장 파일을 고쳐 쓰지
     * 않았어도 실제로 읽히는 값(기본값 위에 저장값)이 바뀌므로, 템플릿 경로처럼 매번 한다. 빠지면 상주 프로세스(큐 워커)가
     * 재시작 전까지 옛 설정을 읽는다(공개이슈 #109 와 같은 결).
     *
     * @param  string  $identifier  플러그인 식별자
     * @param  string|null  $backupPath  이 업데이트의 백업 디렉토리
     * @return array{applied_count: int, conflict_count: int, kept_no_base_count: int, kept_invalid_count: int, entries: list<array<string, mixed>>, deferred_to_live?: true} 병합 요약 (검수 서버면 `deferred_to_live`)
     */
    public function refreshAfterPackageChange(string $identifier, ?string $backupPath = null): array
    {
        $pluginInstance = $this->pluginManager->getPlugin($identifier);
        $declaration = $pluginInstance ? ExtensionSettingsDeclaration::read($pluginInstance) : null;

        $report = $declaration === null
            ? (new SettingsSyncReport)->toArray()
            : app(ExtensionSettingsSynchronizer::class)->sync(
                'plugins',
                $identifier,
                $declaration['defaults'],
                $declaration['merge'],
                $backupPath,
                fn (array $defaults): array => ComputedSettingKeys::strip($defaults, ComputedSettingKeys::of($pluginInstance)),
            );

        unset($this->settingsCache[$identifier], $this->rawSettingsCache[$identifier]);

        try {
            app(ExtensionSettingsMirror::class)->refreshPlugin($identifier);
            SettingsVersion::bump();
        } catch (\Throwable $e) {
            Log::warning('플러그인 업데이트 뒤 설정 미러 갱신 실패 — 다음 저장·재시작 때 따라온다', ['plugin' => $identifier, 'error' => $e->getMessage()]);
        }

        return $report;
    }

    /**
     * 설정 캐시를 초기화합니다.
     *
     * @param  string|null  $identifier  특정 플러그인만 초기화 (null이면 전체)
     * @return void
     */
    public function clearCache(?string $identifier = null): void
    {
        if ($identifier !== null) {
            unset($this->settingsCache[$identifier], $this->rawSettingsCache[$identifier]);
        } else {
            $this->settingsCache = [];
            $this->rawSettingsCache = [];
        }
    }

    /**
     * 활성화된 모든 플러그인의 설정을 조회합니다.
     *
     * 프론트엔드 전역 변수(G7Config.plugins)로 주입하기 위해 사용됩니다.
     * 민감한 필드(sensitive: true)는 제외됩니다.
     *
     * @return array<string, array> 플러그인 식별자를 키로 하는 설정 배열
     */
    public function getAllActiveSettings(): array
    {
        $result = [];
        $activePlugins = $this->pluginManager->getActivePlugins();

        foreach ($activePlugins as $plugin) {
            $identifier = $plugin->getIdentifier();

            // 설정이 있는 플러그인만 처리
            if (! $plugin->hasSettings()) {
                continue;
            }

            // 설정 조회 (이미 복호화됨)
            $settings = $this->get($identifier);

            // defaults.json에서 frontend_schema 로드
            $frontendSchema = $this->loadFrontendSchema($plugin->getSettingsDefaultsPath());

            if (! empty($frontendSchema)) {
                // frontend_schema가 있으면 스키마 기반 필터링 (모듈과 동일)
                $settings = $this->filterByFrontendSchema($settings, $frontendSchema);
            } else {
                // frontend_schema가 없으면 기존 동작 유지 (하위 호환성)
                $schema = $plugin->getSettingsSchema();
                $settings = $this->excludeSensitiveFields($settings, $schema);
            }

            // 확장이 공개 설정에서 키를 더 뺄 수 있는 지점 (배열이 아닌 반환값은 버린다)
            $filtered = HookManager::applyFilters('core.plugin_settings.filter_frontend_settings', $settings, $identifier);
            if (is_array($filtered)) {
                $settings = $filtered;
            }

            if (! empty($settings)) {
                $result[$identifier] = $settings;
            }
        }

        return $result;
    }

    /**
     * 민감한 필드를 설정에서 제외합니다.
     *
     * @param  array  $settings  설정 배열
     * @param  array  $schema  설정 스키마
     * @return array 민감한 필드가 제외된 설정 배열
     */
    private function excludeSensitiveFields(array $settings, array $schema): array
    {
        foreach ($schema as $field => $config) {
            if ($config['sensitive'] ?? false) {
                unset($settings[$field]);
            }
        }

        return $settings;
    }

    /**
     * 플러그인 설정 레이아웃을 조회합니다.
     *
     * 우선순위:
     * 1. 현재 활성 템플릿의 오버라이드 (templates/{template}/layouts/plugins/{identifier}/admin/plugin_settings.json)
     * 2. 플러그인 기본 레이아웃 (plugins/{identifier}/resources/layouts/admin/plugin_settings.json)
     *
     * @param  string  $identifier  플러그인 식별자
     * @return array|null 레이아웃 데이터 또는 null
     */
    public function getLayout(string $identifier): ?array
    {
        $pluginInstance = $this->pluginManager->getPlugin($identifier);

        if (! $pluginInstance) {
            return null;
        }

        // 1순위: 템플릿 오버라이드 확인
        $layout = $this->getTemplateOverrideLayout($identifier);

        // 2순위: 플러그인 기본 레이아웃
        if ($layout === null) {
            $layoutPath = $pluginInstance->getSettingsLayout();

            if (! $layoutPath || ! File::exists($layoutPath)) {
                return null;
            }

            $layout = $this->parseLayoutFile($layoutPath);
        }

        if ($layout === null) {
            return null;
        }

        // LayoutService의 sanitize 재사용 (XSS 방지)
        return $this->layoutService->sanitizeLayoutJson($layout);
    }

    /**
     * 템플릿 오버라이드 레이아웃을 조회합니다.
     *
     * @param  string  $identifier  플러그인 식별자
     * @return array|null 레이아웃 데이터 또는 null
     */
    private function getTemplateOverrideLayout(string $identifier): ?array
    {
        $activeTemplate = $this->templateManager->getActiveTemplate('admin');

        if (! $activeTemplate) {
            return null;
        }

        // 템플릿 경로에서 오버라이드 파일 확인
        $templatePath = $activeTemplate['_paths']['root'] ?? null;

        if (! $templatePath) {
            return null;
        }

        $overridePath = $templatePath.'/layouts/plugins/'.$identifier.'/admin/plugin_settings.json';

        if (! File::exists($overridePath)) {
            return null;
        }

        Log::debug('플러그인 설정 레이아웃 오버라이드 사용', [
            'plugin' => $identifier,
            'override_path' => $overridePath,
        ]);

        return $this->parseLayoutFile($overridePath);
    }

    /**
     * 레이아웃 파일을 파싱합니다.
     *
     * `.g7.html`(작성 SSoT)이면 메모리에서 컴파일하고, `.json`(굽기 산출)이면 그대로 디코드한다.
     * 다른 레이아웃 소비 경로가 설치 시점에 하는 것과 같은 처리이며, 이 경로만 종전에 `.json`
     * 디스크 실재를 요구해 굽기를 빠뜨린 플러그인의 설정 화면이 통째로 사라졌다.
     *
     * @param  string  $path  파일 경로 (`.g7.html` 또는 `.json`)
     * @return array|null 파싱된 레이아웃 또는 null
     */
    private function parseLayoutFile(string $path): ?array
    {
        $content = File::get($path);

        if (preg_match('/\.g7\.html$/i', $path) === 1) {
            try {
                // 템플릿과 무관하게 컴파일한다(설치 경로와 같은 규칙).
                return (new LayoutMarkupCompiler)->compile(
                    $content,
                    $path,
                    (new MarkupCompileContextResolver)->installContextFor($path),
                )->json;
            } catch (\Throwable $error) {
                Log::error('플러그인 설정 레이아웃 마크업 컴파일 실패', [
                    'path' => $path,
                    'error' => $error->getMessage(),
                ]);

                return null;
            }
        }

        // 빈 객체 `{}` 를 보존해 읽는다 — 응답에서 `[]` 로 나가지 않게
        $layout = EmptyMap::decodePreserving($content);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($layout)) {
            Log::error('플러그인 설정 레이아웃 JSON 파싱 실패', [
                'path' => $path,
                'error' => json_last_error_msg(),
            ]);

            return null;
        }

        return $layout;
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
