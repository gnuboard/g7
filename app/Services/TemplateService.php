<?php

namespace App\Services;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Contracts\Extension\TemplateManagerInterface;
use App\Contracts\Repositories\LayoutVersionRepositoryInterface;
use App\Contracts\Repositories\ModuleRepositoryInterface;
use App\Contracts\Repositories\PluginRepositoryInterface;
use App\Contracts\Repositories\TemplateRepositoryInterface;
use App\Enums\DeactivationReason;
use App\Enums\ExtensionStatus;
use App\Enums\LayoutSyncMode;
use App\Exceptions\ExtensionOperationLockException;
use App\Exceptions\ExtensionUpdateRequestFailedException;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Exceptions\PackageIntegrityException;
use App\Exceptions\TemplateNotFoundException;
use App\Exceptions\TemplateOperationException;
use App\Extension\Helpers\ChangelogParser;
use App\Extension\Helpers\ExtensionOperationLock;
use App\Extension\Helpers\GithubHelper;
use App\Extension\Helpers\TemplateLastActiveGuard;
use App\Extension\Helpers\ZipInstallHelper;
use App\Extension\HookManager;
use App\Extension\Integrity\ExtensionIntegrityRecorder;
use App\Extension\Integrity\PackageAcquirer;
use App\Extension\Integrity\PackageExpectation;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\Layout\LayoutSyncOptions;
use App\Extension\Support\ExtensionUpdateReport;
use App\Extension\Template\TemplateSettingsSchema;
use App\Extension\Traits\CollectsFragmentSources;
use App\Extension\Traits\ResolvesLanguageFragments;
use App\Models\Template;
use App\Rules\AllowedTemplateFileType;
use App\Services\Concerns\ResolvesExtensionAssetType;
use App\Services\Concerns\SecuresExtensionAssetPath;
use App\Services\Extension\ExtensionIconResolver;
use App\Services\Layout\LayoutDeletionService;
use App\Services\Layout\TemplateChildrenDeleter;
use App\Support\CustomAssets;
use App\Support\DiskSpace\DiskSpaceGuard;
use App\Support\ExtensionDependencies;
use App\Support\Filesystem\PathGuard;
use App\Support\LayoutMarkup\EmptyMap;
use App\Support\LocaleTag;
use App\Support\LocalizedValue;
use App\Support\SafeExceptionMessage;
use App\Support\UploadedFileName;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TemplateService
{
    // 편집기 표면의 레이아웃/조각 읽기는 소스 SSoT 규약에 위임한다 (S19 ⑦ · R16).
    // 사본을 두면 `.g7.html` 을 못 보고, 그 결과가 "마크업 전용 레이아웃이 트리에서 사라짐" 이었다.
    use CollectsFragmentSources;
    use ResolvesExtensionAssetType;
    use ResolvesLanguageFragments;
    use SecuresExtensionAssetPath;

    /**
     * 직전 라우트 병합에서 활성 모듈 디렉토리가 비어 라우트가 누락됐는지 여부
     */
    private bool $routeMergeDegraded = false;

    /**
     * 라우트 병합 한 번 안의 확장 상태 조회 결과 (`{type}:{identifier}` → 상태 값)
     *
     * @var array<string, string|null>
     */
    private array $transitionStatusCache = [];

    /**
     * 템플릿 서비스를 생성합니다.
     *
     * @param  TemplateRepositoryInterface  $templateRepository  템플릿 저장소
     * @param  TemplateManagerInterface  $templateManager  템플릿 매니저
     * @param  ModuleManagerInterface  $moduleManager  모듈 매니저 (의존성 판정용)
     * @param  PluginManagerInterface  $pluginManager  플러그인 매니저 (의존성 판정용)
     * @param  LayoutVersionRepositoryInterface  $layoutVersionRepository  레이아웃 버전 저장소
     * @param  ModuleRepositoryInterface|null  $moduleRepository  모듈 저장소 (routes `requires` 의 진행 중 상태 판정 — 없으면 컨테이너)
     * @param  PluginRepositoryInterface|null  $pluginRepository  플러그인 저장소 (같은 용도)
     */
    public function __construct(
        private TemplateRepositoryInterface $templateRepository,
        private TemplateManagerInterface $templateManager,
        private ModuleManagerInterface $moduleManager,
        private PluginManagerInterface $pluginManager,
        private LayoutVersionRepositoryInterface $layoutVersionRepository,
        private ?ModuleRepositoryInterface $moduleRepository = null,
        private ?PluginRepositoryInterface $pluginRepository = null,
    ) {
        // TemplateManager 초기화 — 아직 로드되지 않았을 때만 스캔한다.
        // 무조건 loadTemplates() 를 부르면 공유 싱글톤의 템플릿 맵을 리셋한 뒤 디렉토리를
        // 통째로 재스캔하므로, 이 서비스가 주입될 때마다 풀스캔과 상태 변형이 반복된다.
        // (웹/serve/test 는 CoreServiceProvider::boot 가 로드를 보장하지만, 그 외 콘솔 경로는
        //  로딩을 건너뛰므로 이 초기화 자체를 없앨 수는 없다)
        $this->templateManager->ensureLoaded();
    }

    /**
     * 검색 가능한 필드 목록
     */
    private const SEARCHABLE_FIELDS = ['name', 'identifier', 'description', 'vendor'];

    /**
     * 모든 템플릿 목록을 조회합니다 (설치된 템플릿과 미설치 템플릿 포함).
     *
     * @param  string|null  $type  템플릿 타입 (admin 또는 user)
     * @return array 모든 템플릿 목록
     *
     * @deprecated 7.2.2 호출처가 없다(관리자 목록은 페이지네이션 경로를 쓴다). 여기서만 나는 `core.templates.before_list($type)`·
     *             `after_list($result, $type)`(유형 문자열 모양)는 현재 발화하지 않는다 — 같은 이름의 훅은 페이지네이션 경로에서 필터 배열로 난다.
     */
    public function getAllTemplates(?string $type = null): array
    {
        HookManager::doAction('core.templates.before_list', $type);

        // 설치된 템플릿과 미설치 템플릿을 분리하여 반환
        $installedTemplates = $this->templateManager->getInstalledTemplatesWithDetails();
        $uninstalledTemplates = $this->templateManager->getUninstalledTemplates();

        // 타입 필터링
        if ($type) {
            $installedTemplates = array_filter($installedTemplates, fn ($t) => $t['type'] === $type);
            $uninstalledTemplates = array_filter($uninstalledTemplates, fn ($t) => $t['type'] === $type);
        }

        $result = [
            'installed' => array_values($installedTemplates),
            'uninstalled' => array_values($uninstalledTemplates),
            'total' => count($installedTemplates) + count($uninstalledTemplates),
        ];

        HookManager::doAction('core.templates.after_list', $result, $type);

        return $result;
    }

    /**
     * 페이지네이션 및 검색 필터가 적용된 템플릿 목록을 조회합니다.
     *
     * @param  array  $filters  검색 필터 (search, filters, status, type)
     * @param  int  $perPage  페이지당 항목 수
     * @param  int  $page  현재 페이지
     * @return array 페이지네이션된 템플릿 목록
     */
    public function getPaginatedTemplates(array $filters, int $perPage = 12, int $page = 1): array
    {
        // before_list/after_list 는 전체 목록(getAllTemplates)에서 유형 문자열을 싣는데, 여기서는 필터 배열을
        // 실어 발화처마다 모양이 달랐다. 서드파티 호환을 위해 기존 발화는 그대로 두고(이 자리의 발화는
        // deprecated), 모양을 이름에 드러낸 *_list_paginated 를 나란히 발화한다(공개 #138 후속).
        HookManager::doAction('core.templates.before_list', $filters);
        HookManager::doAction('core.templates.before_list_paginated', $filters);

        // 템플릿 매니저 초기화
        $this->templateManager->loadTemplates();

        // 모든 템플릿 가져오기
        $installedTemplates = $this->templateManager->getInstalledTemplatesWithDetails();
        $uninstalledTemplates = $this->templateManager->getUninstalledTemplates();

        // 모든 템플릿 합치기
        $allTemplates = array_merge(
            array_values($installedTemplates),
            array_values($uninstalledTemplates)
        );

        // 타입 필터 적용
        if (! empty($filters['type'])) {
            $allTemplates = array_filter($allTemplates, fn ($t) => $t['type'] === $filters['type']);
            $allTemplates = array_values($allTemplates);
        }

        // 숨김 필터 적용 (기본: 숨김 항목 제외)
        $allTemplates = $this->applyHiddenFilter($allTemplates, (bool) ($filters['include_hidden'] ?? false));

        // 상태 필터 적용
        if (! empty($filters['status'])) {
            $allTemplates = $this->applyStatusFilter($allTemplates, $filters['status']);
        }

        // 다중 검색 필터 적용 (우선)
        if (! empty($filters['filters']) && is_array($filters['filters'])) {
            $allTemplates = $this->applyMultipleSearchFilters($allTemplates, $filters['filters']);
        }
        // 단일 검색어 필터 (하위 호환성)
        elseif (! empty($filters['search'])) {
            $allTemplates = $this->applyOrSearchAcrossFields($allTemplates, $filters['search']);
        }

        // 총 개수
        $total = count($allTemplates);

        // 페이지네이션 적용
        $offset = ($page - 1) * $perPage;
        $paginatedTemplates = array_slice($allTemplates, $offset, $perPage);

        $result = [
            'data' => array_values($paginatedTemplates),
            'total' => $total,
            'current_page' => $page,
            'last_page' => (int) ceil($total / $perPage),
            'per_page' => $perPage,
        ];

        HookManager::doAction('core.templates.after_list', $result, $filters);
        HookManager::doAction('core.templates.after_list_paginated', $result, $filters);

        return $result;
    }

    /**
     * 숨김 필터를 적용합니다.
     *
     * manifest 의 hidden=true 로 마킹된 템플릿은 기본 제외되며,
     * $includeHidden=true 인 경우 포함됩니다.
     *
     * @param  array  $templates  템플릿 목록
     * @param  bool  $includeHidden  숨김 항목 포함 여부
     * @return array 필터링된 템플릿 목록
     */
    private function applyHiddenFilter(array $templates, bool $includeHidden): array
    {
        if ($includeHidden) {
            return $templates;
        }

        return array_filter($templates, function ($template) {
            return empty($template['hidden']);
        });
    }

    /**
     * 상태 필터를 적용합니다.
     *
     * @param  array  $templates  템플릿 목록
     * @param  string  $status  상태 (installed, not_installed, active, inactive)
     * @return array 필터링된 템플릿 목록
     */
    private function applyStatusFilter(array $templates, string $status): array
    {
        return array_filter($templates, function ($template) use ($status) {
            return match ($status) {
                'installed' => $template['status'] !== 'not_installed',
                'not_installed' => $template['status'] === 'not_installed',
                'active' => $template['status'] === 'active',
                'inactive' => $template['status'] === 'inactive',
                default => true,
            };
        });
    }

    /**
     * 다중 검색 조건을 적용합니다 (AND 조건).
     *
     * @param  array  $templates  템플릿 목록
     * @param  array  $searchFilters  검색 필터 배열
     * @return array 필터링된 템플릿 목록
     */
    private function applyMultipleSearchFilters(array $templates, array $searchFilters): array
    {
        if (empty($searchFilters)) {
            return $templates;
        }

        return array_filter($templates, function ($template) use ($searchFilters) {
            foreach ($searchFilters as $filter) {
                if (! $this->matchesFilter($template, $filter)) {
                    return false; // AND 조건: 하나라도 실패하면 제외
                }
            }

            return true;
        });
    }

    /**
     * 단일 필터 조건 매칭 여부를 확인합니다.
     *
     * @param  array  $template  템플릿 정보
     * @param  array  $filter  필터 조건
     * @return bool 매칭 여부
     */
    private function matchesFilter(array $template, array $filter): bool
    {
        $field = $filter['field'] ?? null;
        $value = $filter['value'] ?? null;
        $operator = $filter['operator'] ?? 'like';

        if (! $field || ! $value || ! in_array($field, self::SEARCHABLE_FIELDS)) {
            return true; // 유효하지 않은 필터는 통과
        }

        // 필드 값 가져오기 (다국어 필드 처리)
        $fieldValue = $this->getFieldValue($template, $field);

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
     * @param  array  $templates  템플릿 목록
     * @param  string  $searchTerm  검색어
     * @return array 필터링된 템플릿 목록
     */
    private function applyOrSearchAcrossFields(array $templates, string $searchTerm): array
    {
        $searchTerm = mb_strtolower($searchTerm);

        return array_filter($templates, function ($template) use ($searchTerm) {
            foreach (self::SEARCHABLE_FIELDS as $field) {
                $fieldValue = $this->getFieldValue($template, $field);
                if ($fieldValue !== null && str_contains(mb_strtolower($fieldValue), $searchTerm)) {
                    return true; // OR 조건: 하나라도 매칭되면 포함
                }
            }

            return false;
        });
    }

    /**
     * 템플릿에서 필드 값을 가져옵니다 (다국어 필드 처리 포함).
     *
     * @param  array  $template  템플릿 정보
     * @param  string  $field  필드명
     * @return string|null 필드 값
     */
    private function getFieldValue(array $template, string $field): ?string
    {
        $value = $template[$field] ?? null;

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
     * 설치된 템플릿만 조회합니다.
     *
     * @param  string|null  $type  템플릿 타입 (admin 또는 user)
     * @return array 설치된 템플릿 목록
     */
    public function getInstalledTemplatesOnly(?string $type = null): array
    {
        $templates = array_values($this->templateManager->getInstalledTemplatesWithDetails());

        if ($type) {
            $templates = array_filter($templates, fn ($t) => $t['type'] === $type);
            $templates = array_values($templates);
        }

        return $templates;
    }

    /**
     * 미설치 템플릿만 조회합니다.
     *
     * @param  string|null  $type  템플릿 타입 (admin 또는 user)
     * @return array 미설치 템플릿 목록
     */
    public function getUninstalledTemplatesOnly(?string $type = null): array
    {
        $templates = array_values($this->templateManager->getUninstalledTemplates());

        if ($type) {
            $templates = array_filter($templates, fn ($t) => $t['type'] === $type);
            $templates = array_values($templates);
        }

        return $templates;
    }

    /**
     * 특정 템플릿의 상세 정보를 조회합니다.
     *
     * @param  string  $identifier  템플릿 식별자 (vendor-name 형식)
     * @return array|null 템플릿 정보 또는 null
     */
    public function getTemplateInfo(string $identifier): ?array
    {
        return $this->templateManager->getTemplateInfo($identifier);
    }

    /**
     * ID로 템플릿 조회
     *
     * @param  int  $id  템플릿 ID
     * @return object|null 템플릿 모델 또는 null
     *
     * @deprecated 7.2.2 호출처가 없다. `core.templates.before_show`·`after_show` 는 현재 발화하지 않는다(관리자 화면에 템플릿
     *             상세 조회 경로가 없다).
     */
    public function getTemplateById(int $id): ?object
    {
        HookManager::doAction('core.templates.before_show', $id);

        $template = $this->templateRepository->findById($id);

        HookManager::doAction('core.templates.after_show', $template, $id);

        return $template;
    }

    /**
     * 식별자로 템플릿 조회
     *
     * @param  string  $identifier  템플릿 식별자 (vendor-name 형식)
     * @return object|null 템플릿 모델 또는 null
     */
    public function findByIdentifier(string $identifier): ?object
    {
        HookManager::doAction('core.templates.before_find_by_identifier', $identifier);

        $template = $this->templateRepository->findByIdentifier($identifier);

        HookManager::doAction('core.templates.after_find_by_identifier', $template, $identifier);

        return $template;
    }

    /**
     * 활성화된 템플릿 identifier 조회.
     *
     * @param  string  $type  템플릿 타입 ('admin' 또는 'user')
     * @return string 활성 템플릿 identifier
     *
     * @throws TemplateNotFoundException 활성화된 템플릿이 없을 때
     */
    public function getActiveTemplateIdentifier(string $type): string
    {
        $template = $this->templateRepository->findActiveByType($type);

        if (! $template) {
            throw new TemplateNotFoundException($type);
        }

        return $template->identifier;
    }

    /**
     * template.json 최상위 `expose` 에서 무시하는 예약 이름 — 선언 자체와 서버가 붙이는 캐시 버전
     */
    public const TEMPLATE_EXPOSE_RESERVED = ['expose', 'cache_version'];

    /**
     * 공개 템플릿 자원 API 가 이 템플릿을 내줄 수 있는지 판정합니다.
     *
     * 활성 템플릿이거나, 비활성이라도 그 템플릿을 가리키는 유효한 레이아웃 미리보기 토큰 쿠키가 실린 요청이면 내준다
     * (비활성 템플릿 미리보기 창이 그 템플릿으로 부팅). 토큰 없는 공개 요청의 비활성 차단은 그대로다.
     *
     * @param  Template  $template  템플릿
     * @return bool 서빙 가능 여부
     */
    public function isPubliclyServable(Template $template): bool
    {
        if ($template->status === ExtensionStatus::Active->value) {
            return true;
        }

        return $template->status === ExtensionStatus::Inactive->value
            && app(TemplatePreviewGrantService::class)->allowsInactive($template->identifier);
    }

    /**
     * 이 요청이 비활성 템플릿을 미리보기 허가로만 받는지 판정합니다 — 그 응답은 캐시에 남기지 않는다(Q16).
     *
     * 공개 캐시(라우트·언어·설정)에 미리보기로 만든 비활성 템플릿 데이터가 남으면 뒤이은 토큰 없는 요청이 캐시로 받는다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return bool 미리보기 허가로만 서빙되는지
     */
    public function servesOnlyByPreviewGrant(string $identifier): bool
    {
        $template = $this->templateRepository->findByIdentifier($identifier);

        return $template !== null
            && $template->status === ExtensionStatus::Inactive->value
            && app(TemplatePreviewGrantService::class)->allowsInactive($identifier);
    }

    /**
     * 공개 요청에 대해 비활성(미리보기 허가 없음)이라 막아야 하는 템플릿인지 판정합니다 — 캐시를 읽기 전에 쓴다(Q16).
     *
     * @param  string  $identifier  템플릿 식별자
     * @return bool 막아야 하면 true (없는 템플릿은 각 서비스 메서드가 판정하므로 false)
     */
    public function blocksPublicServing(string $identifier): bool
    {
        $template = $this->templateRepository->findByIdentifier($identifier);

        return $template !== null && ! $this->isPubliclyServable($template);
    }

    /**
     * 활성 템플릿의 template.json 을 읽습니다 — config API(`GET /api/templates/{id}/config`)와 셸 인라인이 같은 캐시를 쓴다.
     *
     * 캐시 키는 `template.config.{identifier}`(1시간)이고 템플릿 생명주기 캐시 무효화(`TemplateManager`)가 지운다.
     * 결과는 `['success' => true, 'data' => template.json]` 또는 `['error' => 'template_not_found'|'config_not_found'|'invalid_json']`
     * 이다. 오류는 캐시하지 않는다(일시적 상태 회복). 빈 맵(`dependencies.modules: {}` 등)은 `{}` 로 응답하도록 보존해 읽는다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array{success?: true, data?: array<string, mixed>, error?: string} 읽은 결과
     */
    public function getTemplateConfigData(string $identifier): array
    {
        $cache = app(CacheInterface::class);
        $key = "template.config.{$identifier}";
        $cached = $cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        $template = $this->findByIdentifier($identifier);
        if (! $template || ! $this->isPubliclyServable($template)) {
            return ['error' => 'template_not_found'];
        }

        $configPath = base_path("templates/{$identifier}/template.json");
        if (! file_exists($configPath)) {
            return ['error' => 'config_not_found'];
        }

        $data = EmptyMap::decodePreserving((string) file_get_contents($configPath));
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
            return ['error' => 'invalid_json'];
        }

        $result = ['success' => true, 'data' => $data];
        // 미리보기 허가로만 내주는 비활성 템플릿은 캐시에 남기지 않는다(Q16) — 남기면 토큰 없는 요청이 캐시로 받는다
        if ($template->status === ExtensionStatus::Active->value) {
            $cache->put($key, $result, 3600);
        }

        return $result;
    }

    /**
     * 셸 HTML(`G7Config.templateConfig`)에 미리 실을 템플릿 설정 — template.json `expose` 에 제작자가 선언한 키만.
     *
     * 설정값의 `expose`(설정 주인이 선언한 키만 G7Config 에 싣는다)와 같은 방식이다. 선언했는데 template.json 에 없는 키는
     * null(「선언했고 값 없음」), 문자열이 아닌 항목·최상위 키 이름 모양이 아닌 항목(`a.b` 등)·예약 이름은 무시하고 중복은 하나로 둔다.
     * `expose` 가 없거나 배열이 아니면 null — 엔진이 종전처럼 config API 를 부른다(제3자 템플릿 하위 호환).
     * 이 값들은 config API 로도 토큰 없이 공개된다. 그래도 HTML 에는 선언한 것만 싣는다.
     *
     * @param  string  $identifier  템플릿 식별자 (활성 템플릿)
     * @return array<string, mixed>|null 키 → 값 (싣지 않으면 null)
     */
    public function getExposedTemplateConfig(string $identifier): ?array
    {
        $config = $this->getTemplateConfigData($identifier);
        $data = $config['data'] ?? null;
        if (! is_array($data) || ! array_key_exists('expose', $data) || ! is_array($data['expose'])) {
            return null;
        }

        $exposed = [];
        foreach ($data['expose'] as $key) {
            if (! is_string($key) || preg_match('/^[A-Za-z0-9_-]+$/', $key) !== 1 || in_array($key, self::TEMPLATE_EXPOSE_RESERVED, true)) {
                continue;
            }
            $exposed[$key] = $data[$key] ?? null;
        }

        return $exposed;
    }

    /**
     * 템플릿을 설치합니다.
     *
     * @param  string  $identifier  설치할 템플릿 식별자
     * @param  bool  $force  활성 디렉토리가 있어도 원본으로 덮어쓰고 재설치
     * @return array|null 설치된 템플릿 정보 또는 null
     *
     * @throws ValidationException 설치 실패 시
     */
    public function installTemplate(string $identifier, bool $force = false): ?array
    {
        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            $result = $this->templateManager->installTemplate($identifier, null, $force);

            if ($result) {
                $templateInfo = $this->templateManager->getTemplateInfo($identifier);

                // after_install 훅은 TemplateManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
                // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

                return $this->withLayoutWarnings($templateInfo);
            }

            return null;
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'identifier' => [__('templates.errors.installation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 템플릿을 제거합니다.
     *
     * @param  string  $identifier  제거할 템플릿 식별자
     * @param  bool  $deleteData  템플릿 관련 데이터 삭제 여부
     * @param  array<int, array{directory: string, archive: string}>|null  $preservedBackups
     *                                                                                        삭제 전에 보관한 운영자 소유 디렉토리(`custom/`)의 사본 경로가 담기는 out 파라미터
     * @return array|null 제거된 템플릿 정보 또는 null
     *
     * @throws ValidationException 제거 실패 시
     */
    public function uninstallTemplate(
        string $identifier,
        bool $deleteData = false,
        ?array &$preservedBackups = null,
    ): ?array {
        $preservedBackups = [];

        // 유형의 마지막 활성 템플릿은 지울 수 없다 — 화면은 활성 템플릿의 삭제를 잠근다
        $record = $this->templateRepository->findByIdentifier($identifier);
        if ($record) {
            $this->assertNotLastActiveOfType($record, 'templates.errors.last_active_uninstall');
        }

        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            // 제거 전 템플릿 정보 보존
            $templateInfo = $this->templateManager->getTemplateInfo($identifier);

            // $deleteData 를 Manager 로 넘겨야 훅 인자(활동 로그)에 운영자 선택이 실린다.
            $result = $this->templateManager->uninstallTemplate($identifier, null, $preservedBackups, $deleteData);

            if ($result) {
                // after_uninstall 훅은 TemplateManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
                // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

                return $templateInfo;
            }

            return null;
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'identifier' => [__('templates.errors.uninstallation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 템플릿 삭제 시 삭제될 데이터 정보를 조회합니다.
     *
     * @param  string  $templateName  템플릿명
     * @return array|null 삭제 정보 배열 또는 null (템플릿 없음)
     */
    public function getTemplateUninstallInfo(string $templateName): ?array
    {
        $this->templateManager->loadTemplates();

        return $this->templateManager->getTemplateUninstallInfo($templateName);
    }

    /**
     * 템플릿을 비활성화합니다.
     *
     * @param  int|string  $idOrIdentifier  템플릿 ID 또는 식별자
     * @param  string|null  $failureReason  실패 시 사유가 담기는 out 파라미터 (성공 시 null)
     * @return array|null 비활성화된 템플릿 정보 또는 null
     *
     * @throws ValidationException 비활성화 실패 시
     */
    public function deactivateTemplate(int|string $idOrIdentifier, ?string &$failureReason = null): ?array
    {
        $failureReason = null;

        // ID 또는 identifier로 템플릿 조회
        $template = is_int($idOrIdentifier)
            ? $this->templateRepository->findById($idOrIdentifier)
            : $this->templateRepository->findByIdentifier($idOrIdentifier);

        if (! $template) {
            throw ValidationException::withMessages([
                'template' => [__('templates.errors.template_not_found', ['identifier' => $idOrIdentifier])],
            ]);
        }

        // 유형의 마지막 활성 템플릿은 끌 수 없다 — 화면은 활성 템플릿의 스위치를 잠그고,
        // 전환은 같은 유형의 다른 템플릿을 활성화하는 것으로만 한다
        $this->assertNotLastActiveOfType($template, 'templates.errors.last_active_deactivate');

        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            // 위치 인자로 넘긴다 — 이 의존성은 인터페이스 타입이고 테스트가 그 인터페이스를
            // mock 하므로, 이름 붙인 인자는 mock 의 __call 에 닿아 "Unknown named parameter" 가 된다.
            $result = $this->templateManager->deactivateTemplate(
                $template->identifier,
                DeactivationReason::Manual->value,
                null,
                $failureReason
            );

            if ($result) {
                // 템플릿 매니저에서 업데이트된 정보 조회
                // (after_deactivate 훅은 TemplateManager 가 string identifier 시그니처로 이미 발화)
                $this->templateManager->loadTemplates();
                $templateInfo = $this->templateManager->getTemplateInfo($template->identifier);

                return $templateInfo;
            }

            return null;
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'identifier' => [__('templates.errors.deactivation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 템플릿이 유형(관리자·사용자)의 마지막 활성 템플릿이면 비활성화·삭제를 거절합니다.
     *
     * 유형마다 활성 템플릿은 하나이고, 그것이 없으면 그 화면(관리자 또는 사이트)이 통째로 그려지지
     * 않는다. 관리자 템플릿 목록은 그래서 활성 템플릿의 스위치·삭제를 잠그고 다른 템플릿을 활성화하는
     * 것으로만 바꾸게 한다 — API 도 같은 조건으로 받아야 화면과 서버의 판정이 어긋나지 않는다.
     * 비활성 템플릿이나, 같은 유형에 다른 활성 템플릿이 남는 경우는 통과한다.
     *
     * 판정은 `TemplateLastActiveGuard` 한 곳이고 `template:uninstall` 명령도 같은 판정으로 거절한다. 코어 비호환 자동
     * 비활성화는 매니저를 직접 호출하므로 거치지 않는다. `template:deactivate` 명령도 매니저를 직접 부르며, 끈 뒤 「활성
     * 템플릿 없음」 경고를 낸다.
     *
     * @param  Template  $template  대상 템플릿 레코드
     * @param  string  $messageKey  거절 메시지 번역 키 (`:type` 치환)
     * @return void 반환값 없음
     *
     * @throws ValidationException 유형의 마지막 활성 템플릿일 때
     */
    private function assertNotLastActiveOfType(Template $template, string $messageKey): void
    {
        if (! TemplateLastActiveGuard::isLastActiveOfType($template, $this->templateRepository)) {
            return;
        }

        throw ValidationException::withMessages([
            'template_name' => [TemplateLastActiveGuard::message($template, $messageKey)],
        ]);
    }

    /**
     * 템플릿을 활성화합니다.
     *
     * force 파라미터가 없고 필요한 의존성이 충족되지 않은 경우 경고를 반환합니다.
     *
     * @param  int|string  $idOrIdentifier  템플릿 ID 또는 식별자
     * @param  bool  $force  의존성 미충족 시에도 강제 활성화
     * @return array 활성화 결과 (성공 시 템플릿 정보, 경고 시 warning 배열)
     *
     * @throws ValidationException 활성화 실패 시
     */
    public function activateTemplate(int|string $idOrIdentifier, bool $force = false): array
    {
        // ID 또는 identifier로 템플릿 조회
        $template = is_int($idOrIdentifier)
            ? $this->templateRepository->findById($idOrIdentifier)
            : $this->templateRepository->findByIdentifier($idOrIdentifier);

        if (! $template) {
            throw ValidationException::withMessages([
                'template' => [__('templates.errors.template_not_found', ['identifier' => $idOrIdentifier])],
            ]);
        }

        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            // 활성화 데이터 필터는 Manager 가 직전 훅 뒤에 발화한다 — CLI·어드민 UI 공통(공개 #138 후속, before → filter 순서 복원)

            // TemplateManager에 활성화 로직 위임 (force 파라미터 전달)
            $result = $this->templateManager->activateTemplate($template->identifier, $force);

            // 경고 응답인 경우 그대로 반환
            if (isset($result['warning']) && $result['warning'] === true) {
                return $result;
            }

            // 템플릿 매니저에서 업데이트된 정보 조회
            $this->templateManager->loadTemplates();
            $templateInfo = $this->templateManager->getTemplateInfo($template->identifier);

            // after_activate 훅은 TemplateManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
            // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

            return [
                'success' => true,
                'template_info' => $templateInfo,
            ];
        } catch (ExtensionOperationLockException $e) {
            // 같은 확장의 다른 작업이 진행 중(409)이거나 잠금 저장소 오류(503) — 「실패」(422)로 감싸면 화면이 거절을 실패로
            // 보여 준다(공개 #138 실측 ②, 공개 #161). 그대로 올려 컨트롤러가 상태 코드와 표지를 싣게 한다.
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'identifier' => [__('templates.errors.activation_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 템플릿 DB 레코드를 업데이트합니다 (before/after_update 훅 + filter_update_data 발화).
     *
     * @param  int  $id  템플릿 DB 레코드 ID
     * @param  array<string, mixed>  $data  업데이트할 필드 (display_name/description/settings 등)
     * @return object 갱신된 템플릿 레코드
     *
     * @throws TemplateOperationException 템플릿을 찾을 수 없을 때
     *
     * @deprecated 7.2.2 호출처가 없다(템플릿 정보는 매니페스트가 정하고 화면에서 고치지 않는다). `core.templates.before_update`·
     *             `filter_update_data`·`after_update` 는 현재 발화하지 않는다.
     */
    public function updateTemplate(int $id, array $data): object
    {
        HookManager::doAction('core.templates.before_update', $id, $data);

        $template = $this->templateRepository->findById($id);

        if (! $template) {
            throw new TemplateOperationException('templates.not_found');
        }

        $data = HookManager::applyFilters('core.templates.filter_update_data', $data, $template);

        $updatedTemplate = $this->templateRepository->update($id, $data);

        HookManager::doAction('core.templates.after_update', $updatedTemplate, $data);

        return $updatedTemplate;
    }

    /**
     * 템플릿 DB 레코드를 삭제합니다 (before/after_delete 훅 발화).
     *
     * 템플릿 행만 지우던 탓에 자식(조각·커스텀 번역·첨부 파일·미리보기·레이아웃과 그 버전)이 DB CASCADE 로 기록 없이
     * 사라졌다. 이제 템플릿 제거와 같은 순서로 자식을 명시적으로 지우고(운영자 데이터는 활동 로그 스냅샷) 행을 지운다.
     *
     * @deprecated 7.2.0 코어 안에 호출처가 없다 — 템플릿 제거는 `TemplateManager::uninstallTemplate()` 를 쓴다. 공개 훅
     *             `core.templates.before_delete`·`after_delete` 와 함께 다음 메이저에서 지운다.
     *
     * @param  int  $id  템플릿 DB 레코드 ID
     * @return bool 삭제 성공 여부
     *
     * @throws TemplateOperationException 템플릿을 찾을 수 없을 때
     */
    public function deleteTemplate(int $id): bool
    {
        HookManager::doAction('core.templates.before_delete', $id);

        $template = $this->templateRepository->findById($id);

        if (! $template) {
            throw new TemplateOperationException('templates.not_found');
        }

        app(TemplateChildrenDeleter::class)->deleteChildrenBeforeLayouts($template->id);
        app(LayoutDeletionService::class)->forceDeleteLayoutsByTemplate($template->id, 'template_uninstall');

        $result = $this->templateRepository->delete($id);

        HookManager::doAction('core.templates.after_delete', $template, $result);

        return $result;
    }

    /**
     * 템플릿 정적 파일 경로 조회 및 검증
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $path  파일 경로
     * @return array{success: bool, filePath: string|null, mimeType: string|null, error: string|null}
     */
    public function getAssetFilePath(string $identifier, string $path): array
    {
        // 1. 활성화된 템플릿 확인 — 설정 화면 부품 묶음(규약 경로 두 파일)만은 꺼진 템플릿도 내준다.
        //    관리자 화면이 설치된 템플릿 설정 화면을 그 템플릿 부품으로 그리기 때문이다
        $template = $this->templateRepository->findByIdentifier($identifier);
        $servable = $template && (
            $this->isPubliclyServable($template)
            || ($template->status === ExtensionStatus::Inactive->value && TemplateSettingsSchema::isSettingsAssetPath($path))
        );

        if (! $servable) {
            return [
                'success' => false,
                'filePath' => null,
                'mimeType' => null,
                'error' => 'template_not_found',
            ];
        }

        // 2. Path Traversal 방지
        $safePath = $this->sanitizeExtensionAssetPath($path);

        // 3. 파일 경로 구성
        //
        // 템플릿 자산은 `dist/` 이하가 기본이지만, 운영자 소유 디렉토리(`custom/`)만은
        // 그 밖에 있다 — 빌드 산출물이 아니라 사람이 넣은 파일이고, 확장 교체가
        // 보존하는 대상이라 빌드 디렉토리에 둘 수 없다. **봉쇄 기준도 그에 맞춰 갈린다** —
        // `dist` 로 고정하면 운영자 자산이 언제나 기준 밖이라 통째로 404 가 된다.
        // 확장 루트를 기준으로 삼는 것은 형제 둘(모듈·플러그인)과 같은 형태다.
        //
        // 구분자는 `/` 로 잇는다 — Windows 에서 `DIRECTORY_SEPARATOR` 로 이으면
        // `base_path()` 가 돌려준 `/` 구간과 섞여 `templates/x\dist/js/a.js` 같은 혼합
        // 경로가 되고, 그 값을 그대로 돌려받는 소비처·계약 테스트가 어긋난다.
        // 봉쇄 판정(`extensionAssetPathIsContained`)은 `realpath()` 로 정규화한 뒤
        // 비교하므로 이 자리의 구분자에 영향받지 않는다.
        $basePath = str_starts_with($safePath, CustomAssets::DIRECTORY.'/')
            ? base_path("templates/{$identifier}")
            : base_path("templates/{$identifier}/dist");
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
        // 기준 안인지 재확인한다. 형제 둘(모듈·플러그인)은 이 계층을 갖는데 이 통로만
        // 문자열 정제 하나로 서빙하고 있었다. trait 독블록은 그 반대로 적혀 있었고,
        // 이 파일의 옛 주석이 근거로 삼던 「FormRequest 의 realpath 검사」는 요청 규칙
        // 축이라 서비스를 직접 부르는 호출부에는 걸리지 않는다.
        if (! $this->extensionAssetPathIsContained($filePath, $basePath)) {
            return [
                'success' => false,
                'filePath' => null,
                'mimeType' => null,
                'error' => 'file_not_found',
            ];
        }

        // 5. 보안 검증 (허용된 확장자만)
        //    목록을 여기 다시 적으면 검증 계층과 서비스 계층이 갈린다 — 실제로 갈려 있었다:
        //    검증은 local 환경에서 `map` 을 허용하는데(dev 빌드의 `sourceMappingURL` 이 404 를
        //    남기지 않도록) 서비스 목록에는 없어 그 완화가 **사문**이었고, 결과는 404 가 아니라
        //    403 이었다. `ico` 도 형제 두 규칙에만 있었다. 규칙 클래스가 SSoT 다.
        if (! $this->extensionAssetExtensionIsAllowed($filePath, AllowedTemplateFileType::getAllowedExtensions())) {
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
     * 컴포넌트 정의 파일 경로 조회 및 검증
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array{success: bool, componentsPath: string|null, error: string|null}
     */
    public function getComponentsFilePath(string $identifier): array
    {
        // 1. 활성화된 템플릿 확인
        $template = $this->templateRepository->findByIdentifier($identifier);

        if (! $template || ! $this->isPubliclyServable($template)) {
            return [
                'success' => false,
                'componentsPath' => null,
                'error' => 'template_not_found',
            ];
        }

        // 2. components.json 경로
        $componentsPath = base_path("templates/{$identifier}/components.json");

        // 3. 파일 존재 확인
        if (! file_exists($componentsPath)) {
            return [
                'success' => false,
                'componentsPath' => null,
                'error' => 'components_not_found',
            ];
        }

        return [
            'success' => true,
            'componentsPath' => $componentsPath,
            'error' => null,
        ];
    }

    /**
     * 템플릿의 다국어 파일 경로를 조회하고 검증합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $locale  로케일 (ko, en 등)
     * @param  bool  $includeInactive  설치된 꺼진 템플릿도 허용할지 (관리자 화면이 그 템플릿 문구를 읽을 때 — 공개 응답은 켜진 템플릿만)
     * @return array{success: bool, langPath: string|null, error: string|null}
     */
    public function getLanguageFilePath(string $identifier, string $locale, bool $includeInactive = false): array
    {
        // 1. 로케일 형식 검증 — 언어팩 설치 규칙(BCP 47, 20자 이하)과 같은 기준
        if (! LocaleTag::isValid($locale)) {
            return [
                'success' => false,
                'langPath' => null,
                'error' => 'invalid_locale',
            ];
        }

        // 2. 템플릿 DB 조회 및 활성화 여부 확인
        $template = $this->templateRepository->findByIdentifier($identifier);
        if (! $template || (! $includeInactive && ! $this->isPubliclyServable($template))) {
            return [
                'success' => false,
                'langPath' => null,
                'error' => 'template_not_found',
            ];
        }

        // 3. template.json에서 locales 목록 확인
        $templateInfo = $this->getTemplateInfo($identifier);
        if (! $templateInfo) {
            return [
                'success' => false,
                'langPath' => null,
                'error' => 'template_not_found',
            ];
        }

        // 4. 요청된 로케일 검증 — 시스템 활성 로케일(언어팩 반영) 기준
        //    템플릿 자체 번역(`template.json` `locales`)에 없더라도, 활성 언어팩이
        //    번역을 제공할 수 있으므로 시스템 supported_locales 로 통과시킨다.
        $systemLocales = config('app.supported_locales', ['ko', 'en']);
        if (! in_array($locale, $systemLocales, true)) {
            return [
                'success' => false,
                'langPath' => null,
                'error' => 'locale_not_supported',
            ];
        }

        // 5. lang/{locale}.json 파일 존재 여부 확인
        $langPath = base_path("templates/{$identifier}/lang/{$locale}.json");

        // 6. Path Traversal 공격 방지
        $basePath = realpath(base_path("templates/{$identifier}/lang"));
        $realPath = realpath($langPath);

        if ($realPath !== false && ($basePath === false || ! str_starts_with($realPath, $basePath))) {
            return [
                'success' => false,
                'langPath' => null,
                'error' => 'file_not_found',
            ];
        }

        // 7. 템플릿이 자체 번역하지 않는 로케일(언어팩 전담)도 허용 — null 반환 시
        //    호출자가 빈 베이스에 언어팩 데이터를 병합하도록 한다.
        if (! file_exists($langPath)) {
            $templateLocales = $templateInfo['locales'] ?? [];
            if (! in_array($locale, $templateLocales, true)) {
                return [
                    'success' => true,
                    'langPath' => null,
                    'error' => null,
                ];
            }

            return [
                'success' => false,
                'langPath' => null,
                'error' => 'file_not_found',
            ];
        }

        // 7. 성공 시 파일 경로 반환
        return [
            'success' => true,
            'langPath' => $langPath,
            'error' => null,
        ];
    }

    /**
     * 템플릿 다국어 데이터를 활성화된 모듈의 다국어와 병합하여 반환합니다.
     *
     * $partial 디렉티브를 사용하여 분할된 다국어 파일들을 자동으로 병합합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $locale  로케일 (ko, en 등)
     * @param  bool  $includeInactive  설치된 꺼진 템플릿도 허용할지 (getLanguageFilePath 와 같다)
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function getLanguageDataWithModules(string $identifier, string $locale, bool $includeInactive = false): array
    {
        // 1. 템플릿 다국어 파일 경로 조회
        $result = $this->getLanguageFilePath($identifier, $locale, $includeInactive);

        if (! $result['success']) {
            return [
                'success' => false,
                'data' => null,
                'error' => $result['error'],
            ];
        }

        // 2. 템플릿 다국어 데이터 로드 (fragment 해석 포함)
        //    langPath 가 null 인 경우 템플릿이 해당 로케일을 자체 번역하지 않음 →
        //    빈 베이스에서 시작해 활성 언어팩 데이터로만 채운다.
        if ($result['langPath'] === null) {
            $templateLangData = [];
        } else {
            $templateLangData = $this->loadLanguageFileWithFragments($result['langPath']);

            if ($templateLangData === null) {
                return [
                    'success' => false,
                    'data' => null,
                    'error' => 'invalid_json',
                ];
            }
        }

        // 3. 활성화된 모듈들의 다국어 데이터 병합 (fragment 해석 포함)
        $moduleLangData = $this->loadActiveModulesLanguageData($locale);

        // 4. 활성화된 플러그인들의 다국어 데이터 병합 (fragment 해석 포함)
        $pluginLangData = $this->loadActivePluginsLanguageData($locale);

        // 5. 코어 자체의 프론트엔드 다국어 자원 로드 (베이스 레이어)
        //    어떤 템플릿이 부팅되든 코어 키(`core.*`) 가 자동 노출되도록
        //    가장 낮은 우선순위로 합류시킨다.
        $coreLangData = $this->loadCoreFrontendLanguageData($locale);

        // 6. 병합 순서: 코어 → 템플릿 → 모듈 → 플러그인 (코어가 가장 낮은 우선순위)
        //    모듈/플러그인은 식별자 wrap 으로 충돌 없음. 코어 키는 `core.*` prefix 컨벤션.
        //
        //  deep merge 사용: 동일 top-level 키(예: `layout_editor`) 의
        //    하위 트리를 재귀 병합한다. 과거 array_merge 는 shallow 라서 템플릿이
        //    `layout_editor.palette` 만 정의해도 코어의 `layout_editor.chrome` 등
        //    전체 트리가 통째로 교체되어 chrome/device/zoom 키가 미해석되었다.
        //    leaf 충돌 시 우선순위는 기존과 동일(코어 < 템플릿 < 모듈 < 플러그인).
        $mergedData = $this->deepMergeLanguageData(
            $coreLangData,
            $templateLangData,
            $moduleLangData,
            $pluginLangData
        );

        // 7. 활성 언어팩의 frontend/*.json 병합 (가장 높은 우선순위 — 코어/모듈/플러그인 모두 덮어쓸 수 있음)
        $mergedData = HookManager::applyFilters(
            'template.language.merge',
            $mergedData,
            $identifier,
            $locale
        );

        // 8. 설치된 템플릿의 설정 화면 문구는 **여기서 합치지 않는다** (공개 #167).
        //
        //    종전에는 관리자 템플릿 응답에 설치된 전 템플릿(꺼진 것 포함)의 설정 문구를 `{템플릿id}.{묶음}` 으로
        //    감싸 실었다. 이 라우트는 **무인증 공개**라 꺼진 템플릿의 존재와 문구가 그대로 밖으로 나갔다.
        //    이제 설정 화면이 묶음 적재와 함께 관리자 인증 경로(`GET /api/admin/templates/{id}/settings/lang/{locale}`,
        //    {@see settingsLanguageData()})로 그 템플릿 문구만 받아 같은 네임스페이스로 등록한다.
        //
        //    꺼진 템플릿만 빼는 방식은 쓸 수 없다 — 설정 화면은 꺼진 템플릿도 열 수 있어야 하므로 그러면
        //    그 화면 문구가 비어 버린다.

        return [
            'success' => true,
            'data' => $mergedData,
            'error' => null,
        ];
    }

    /**
     * **한 템플릿**이 공급한 설정 화면 문구를 `{템플릿id}.{묶음}` 으로 감싸 돌려줍니다 (공개 #167).
     *
     * 설정 화면(`settings/template_settings.*`)이 있는 템플릿의 프론트 언어 중 부품 매니페스트가 밝힌
     * 묶음(기본 `settings`)만 담는다. 설정 화면 부품은 그 템플릿 것이고 어느 관리자 템플릿이 켜져 있든 떠야 하므로,
     * 문구도 모듈·플러그인처럼 식별자로 감싸 엔진 사전에 합쳐진다(그 템플릿 언어팩 오버레이 포함).
     *
     * 종전에는 이 문구를 **공개** 다국어 응답(`GET /api/templates/{관리자템플릿}/lang/{locale}.json`)에 설치된 전
     * 템플릿분 한꺼번에 실었다. 무인증 라우트라 꺼진 템플릿의 존재와 문구가 그대로 밖으로 나갔다. 이제 관리자
     * 인증 경로가 **그 템플릿 것만** 내주고, 엔진이 설정 묶음 지연 적재와 같은 시점에 받아 등록한다.
     *
     * 꺼진 템플릿도 내준다 — 설정 화면은 꺼진 템플릿도 열 수 있어야 한다(자산 서빙 예외와 같은 이유).
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $locale  로케일
     * @return array{success: bool, data: array<string, array<string, mixed>>, error: string|null} 감싼 문구 (설정 화면이 없으면 빈 데이터)
     */
    public function settingsLanguageData(string $identifier, string $locale): array
    {
        $template = $this->templateRepository->findByIdentifier($identifier);

        if (! $template
            || ! in_array($template->status, [ExtensionStatus::Active->value, ExtensionStatus::Inactive->value], true)) {
            return ['success' => false, 'data' => [], 'error' => 'template_not_found'];
        }

        if (TemplateSettingsSchema::layoutPath($identifier) === null) {
            // 설정 화면을 공급하지 않는 템플릿 — 받을 문구가 없다(화면도 열리지 않는다)
            return ['success' => true, 'data' => [], 'error' => null];
        }

        try {
            $result = $this->getLanguageDataWithModules($identifier, $locale, includeInactive: true);
        } catch (\Throwable $e) {
            Log::warning('템플릿 설정 화면 문구 로딩 실패', ['template' => $identifier, 'error' => $e->getMessage()]);

            return ['success' => true, 'data' => [], 'error' => null];
        }

        $wrapped = [];

        foreach (TemplateSettingsSchema::settingsLangGroups($identifier) as $group) {
            $data = $result['data'][$group] ?? null;

            if (is_array($data) && $data !== []) {
                $wrapped[$identifier][$group] = $data;
            }
        }

        return ['success' => true, 'data' => $wrapped, 'error' => null];
    }

    /**
     * 코어/템플릿/모듈/플러그인 다국어 데이터를 재귀 병합합니다.
     *
     * PHP `array_merge` 는 shallow merge 라서 동일 top-level 키(예: `layout_editor`) 가
     * 양쪽에 있으면 뒤에 오는 쪽이 트리 전체를 통째로 교체한다. 본 helper 는 연관
     * 배열(assoc) 끼리는 재귀적으로 leaf 까지 내려가며 병합하고, 시퀀셜 배열(list)
     * 이나 scalar leaf 는 뒤에 오는 값으로 덮어쓴다.
     *
     * 우선순위(낮음 → 높음): 코어 < 템플릿 < 모듈 < 플러그인. 같은 키에 leaf 충돌
     * 시 뒤에 오는 입력 우선. 이 정책은 기존 `array_merge` 호출 순서와 동일.
     *
     * 시퀀셜 배열 판정: 키가 `0, 1, 2, ...` 연속 정수 → list. 그 외 → assoc.
     * lang JSON 은 본질적으로 assoc 트리(`{ "layout_editor": { "chrome": { ... } } }`)
     * 이고 leaf 가 string 인 게 일반적이라 list 케이스는 드물지만, 어떤 키가 검증
     * 룰 배열(`["required", "string"]`) 같은 list 를 leaf 로 둘 수 있어 명시적으로
     * 분기한다.
     *
     * @param  array  ...$layers  병합할 lang 배열들 (낮은 우선순위 → 높은 우선순위)
     * @return array 병합된 lang 데이터
     */
    private function deepMergeLanguageData(array ...$layers): array
    {
        $result = [];
        foreach ($layers as $layer) {
            $result = $this->deepMergeTwo($result, $layer);
        }

        return $result;
    }

    /**
     * 두 배열을 재귀 병합합니다 (deepMergeLanguageData 의 내부 helper).
     *
     * @param  array  $base  기존 누적 결과 (낮은 우선순위)
     * @param  array  $override  새로 합칠 입력 (높은 우선순위)
     * @return array 병합 결과
     */
    private function deepMergeTwo(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (
                array_key_exists($key, $base)
                && is_array($base[$key])
                && is_array($value)
                && $this->isAssocArray($base[$key])
                && $this->isAssocArray($value)
            ) {
                // 양쪽이 assoc 트리 → 재귀
                $base[$key] = $this->deepMergeTwo($base[$key], $value);
            } else {
                // list, scalar, 일방만 array → 덮어쓰기
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * 배열이 연관 배열(assoc) 인지 판정합니다.
     *
     * 빈 배열은 assoc 으로 취급해 양쪽이 빈 경우에도 재귀 호출이 안전하게 종료
     * 되도록 한다. 키가 `0, 1, 2, ...` 연속 정수 sequence 면 list 로 판정.
     *
     * @param  array  $arr  검사할 배열
     * @return bool assoc 여부
     */
    private function isAssocArray(array $arr): bool
    {
        if ($arr === []) {
            return true;
        }

        return ! array_is_list($arr);
    }

    /**
     * 코어 자체의 프론트엔드 다국어 자원을 로드합니다.
     *
     * 어떤 템플릿이 부팅되든 코어 키(`core.*`) 가 자동 노출되도록
     * 1단계(템플릿 lang) 앞에서 베이스 데이터로 로드됩니다.
     *
     * 모듈/플러그인/템플릿과 동일한 디렉토리 구조(`lang/{locale}.json` +
     * `lang/partial/`) 를 사용하며, $partial 디렉티브 해석도 동일하게 처리됩니다.
     *
     * @param  string  $locale  로케일 (ko, en 등)
     * @return array 코어 프론트엔드 다국어 데이터
     */
    private function loadCoreFrontendLanguageData(string $locale): array
    {
        $coreLangPath = base_path("lang/{$locale}.json");

        if (! file_exists($coreLangPath)) {
            return [];
        }

        $data = $this->loadLanguageFileWithFragments($coreLangPath);

        return is_array($data) ? $data : [];
    }

    /**
     * 다국어 파일을 로드하고 $partial 디렉티브를 해석합니다.
     *
     * @param  string  $langPath  다국어 파일 경로
     * @return array|null 해석된 다국어 데이터, 실패 시 null
     */
    private function loadLanguageFileWithFragments(string $langPath): ?array
    {
        if (! file_exists($langPath)) {
            return [];
        }

        $content = file_get_contents($langPath);
        $data = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        // Fragment 해석 (basePath는 lang 디렉토리 루트, $partial 값에 fragments/ko/... 전체 경로 포함)
        $this->resetFragmentStack();
        $basePath = dirname($langPath);

        return $this->resolveLanguageFragments($data, $basePath);
    }

    /**
     * 활성화된 모든 모듈의 다국어 데이터를 로드합니다.
     *
     * $partial 디렉티브를 사용하여 분할된 다국어 파일들을 자동으로 병합합니다.
     *
     * @param  string  $locale  로케일 (ko, en 등)
     * @return array 모듈별로 식별자가 키인 다국어 데이터
     */
    private function loadActiveModulesLanguageData(string $locale): array
    {
        $langData = [];
        $activeModules = $this->moduleManager->getActiveModules();

        foreach ($activeModules as $module) {
            $moduleIdentifier = $module->getIdentifier();
            $langFilePath = base_path("modules/{$moduleIdentifier}/resources/lang/{$locale}.json");

            // 다국어 파일이 존재하는 경우에만 로드 (fragment 해석 포함)
            $data = $this->loadLanguageFileWithFragments($langFilePath);

            if ($data !== null && is_array($data) && ! empty($data)) {
                $langData[$moduleIdentifier] = $data;
            }
        }

        return $langData;
    }

    /**
     * 활성화된 모든 플러그인의 다국어 데이터를 로드합니다.
     *
     * $partial 디렉티브를 사용하여 분할된 다국어 파일들을 자동으로 병합합니다.
     *
     * @param  string  $locale  로케일 (ko, en 등)
     * @return array 플러그인별로 식별자가 키인 다국어 데이터
     */
    private function loadActivePluginsLanguageData(string $locale): array
    {
        $langData = [];
        $activePlugins = $this->pluginManager->getActivePlugins();

        foreach ($activePlugins as $plugin) {
            $pluginIdentifier = $plugin->getIdentifier();
            $langFilePath = base_path("plugins/{$pluginIdentifier}/resources/lang/{$locale}.json");

            // 다국어 파일이 존재하는 경우에만 로드 (fragment 해석 포함)
            $data = $this->loadLanguageFileWithFragments($langFilePath);

            if ($data !== null && is_array($data) && ! empty($data)) {
                $langData[$pluginIdentifier] = $data;
            }
        }

        return $langData;
    }

    /**
     * 템플릿 routes.json 데이터를 활성화된 모듈의 routes와 병합하여 반환합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  bool  $preserveEmptyMaps  routes JSON 의 빈 맵 `{}` 를 보존할지 — 그대로 응답하는 경로만 true.
     *                                   SEO·사이트맵처럼 값을 배열로 읽는 PHP 소비자는 기본값(false)을 쓴다
     * @param  bool  $applyRequires  라우트의 `requires`(필요한 활성 모듈·플러그인)가 채워지지 않은 라우트를 뺄지.
     *                               공개 응답·SEO·사이트맵·정적 사본은 기본값(true), 레이아웃 존재 점검처럼
     *                               선언 전체를 봐야 하는 경로만 false
     * @return array{success: bool, data: array|null, error: string|null}
     */
    public function getRoutesDataWithModules(string $identifier, bool $preserveEmptyMaps = false, bool $applyRequires = true): array
    {
        $this->routeMergeDegraded = false;

        // 1. 템플릿 DB 조회 및 활성화 여부 확인
        $template = $this->templateRepository->findByIdentifier($identifier);
        if (! $template || ! $this->isPubliclyServable($template)) {
            return [
                'success' => false,
                'data' => null,
                'error' => 'template_not_found',
            ];
        }

        // 2. 템플릿 정보 조회
        $templateInfo = $this->getTemplateInfo($identifier);
        if (! $templateInfo) {
            return [
                'success' => false,
                'data' => null,
                'error' => 'template_not_found',
            ];
        }

        // 3. 템플릿 routes.json 파일 경로
        $routesFilePath = base_path("templates/{$identifier}/routes.json");

        // 4. routes.json 파일이 없는 경우
        if (! file_exists($routesFilePath)) {
            return [
                'success' => false,
                'data' => null,
                'error' => 'routes_not_found',
            ];
        }

        // 5. 템플릿 routes.json 데이터 로드
        //    응답용(`$preserveEmptyMaps`)이면 빈 맵 `{}` 를 보존해 읽는다. SEO·사이트맵처럼 값을 배열로 읽는
        //    PHP 소비자는 기본값(연관 배열)을 그대로 쓴다.
        $templateRoutesContent = file_get_contents($routesFilePath);
        $templateRoutesData = $this->decodeRoutesJson((string) $templateRoutesContent, $preserveEmptyMaps);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'data' => null,
                'error' => 'invalid_json',
            ];
        }

        // 6. 템플릿 타입 추출 (admin 또는 user)
        $templateType = $template->type;

        // 7. 템플릿 타입에 맞는 모듈 routes 데이터만 병합
        $moduleRoutes = $this->loadActiveModulesRoutesData($templateType, $preserveEmptyMaps);

        // 8. 플러그인 routes는 admin 템플릿에만 포함 (플러그인은 설정 페이지 등 admin 전용)
        $pluginRoutes = ($templateType === 'admin')
            ? $this->loadActivePluginsRoutesData($preserveEmptyMaps)
            : [];

        // 9. 템플릿 자체 라우트에 source 태깅
        // 모듈/플러그인 라우트는 각 로더(loadActive*RoutesData)에서 이미 source 부여됨
        $templateRoutes = array_map(function ($route) {
            if (! is_array($route)) {
                return $route;
            }

            $route['source'] = ['kind' => 'template', 'identifier' => null];

            return $route;
        }, $templateRoutesData['routes'] ?? []);

        // 8.5. 템플릿 설정 화면 라우트도 admin 템플릿에만 — 설치된 모든 템플릿(꺼진 것 포함)
        $templateSettingsRoutes = ($templateType === 'admin')
            ? $this->loadTemplateSettingsRoutesData()
            : [];

        $mergedRoutes = array_merge(
            $templateRoutes,
            $moduleRoutes,
            $pluginRoutes,
            $templateSettingsRoutes
        );

        // 9.5. `requires` — 필요한 모듈·플러그인이 모두 켜져 있지 않은 라우트는 내지 않는다.
        //      공개 응답·SEO·사이트맵·정적 사본이 같은 답을 쓰도록 여기 한 곳에서 거른다.
        if ($applyRequires) {
            $mergedRoutes = $this->filterRoutesByRequires($mergedRoutes, $identifier);
        }

        // 10. 시스템 라우트 주입 필터 — 코어/모듈/플러그인이 전역 라우트를 주입할 수 있는 확장점
        $mergedRoutes = HookManager::applyFilters(
            'core.routes.filter_merged',
            $mergedRoutes,
            $templateType,
            $identifier
        );

        // 11. 필터 단계에서 주입된 시스템 라우트(preview 등)에 source 메타 fallback 부여
        // (라우트 트리 그룹핑은 template/module/plugin 3종만 표시,
        // source.kind='core' 인 라우트는 트리에서 제외)
        $mergedRoutes = array_map(function ($route) {
            if (is_array($route) && ! isset($route['source'])) {
                $route['source'] = ['kind' => 'core', 'identifier' => null];
            }

            return $route;
        }, $mergedRoutes);

        // 12. 최종 데이터 구성
        $resultData = [
            'version' => $templateRoutesData['version'] ?? '1.0.0',
            'routes' => $mergedRoutes,
        ];

        return [
            'success' => true,
            'data' => $resultData,
            'error' => null,
            'degraded' => $this->routeMergeDegraded,
        ];
    }

    /**
     * 라우트 `requires` 를 채우지 못한 라우트를 뺍니다.
     *
     * `requires` 는 `{"modules": ["id", …], "plugins": ["id", …]}` 이고, 적힌 확장이 **모두** 활성일 때만
     * 라우트를 남긴다. 활성 판정은 모듈 라우트 병합과 같은 출처(ModuleManager::getActiveModules /
     * PluginManager::getActivePlugins)다.
     *
     * 모르는 유형·형식 오류는 그 조건을 「채워짐」으로 보고 라우트를 남긴 뒤 경고를 남긴다(fail-open) —
     * 오타 하나로 라우트가 조용히 사라지면 원인을 찾기 어렵다. `layout:check-installed` 가 같은 판정
     * ({@see describeRouteRequiresProblems()})으로 표를 낸다.
     *
     * @param  array<int|string, mixed>  $routes  병합된 라우트 목록
     * @param  string  $templateIdentifier  템플릿 식별자 (경고 로그용)
     * @return array<int, mixed> 걸러낸 라우트 목록 (순서 유지)
     */
    private function filterRoutesByRequires(array $routes, string $templateIdentifier): array
    {
        $active = null;
        $this->transitionStatusCache = [];

        $kept = [];
        foreach ($routes as $route) {
            if (! is_array($route) || ! array_key_exists('requires', $route)) {
                $kept[] = $route;

                continue;
            }

            $active ??= [
                'modules' => array_map(fn ($module) => $module->getIdentifier(), array_values($this->moduleManager->getActiveModules())),
                'plugins' => array_map(fn ($plugin) => $plugin->getIdentifier(), array_values($this->pluginManager->getActivePlugins())),
            ];

            if ($this->routeRequiresMet($route, $active, $templateIdentifier)) {
                $kept[] = $route;
            }
        }

        return $kept;
    }

    /**
     * 라우트 하나의 `requires` 형식 오류를 돌려줍니다 (없으면 빈 배열).
     *
     * 판정 규칙은 공개 라우트 필터와 같다 — 오류인 조건은 필터가 「채워짐」으로 본다.
     *
     * @param  array<string, mixed>  $route  라우트 정의
     * @return array<int, array{code: string, type: string|null}> 오류 목록 — code: `not_object`(객체가 아님)·
     *                                                            `unknown_type`(modules·plugins 외 유형)·`not_list`(식별자 배열이 아님)·
     *                                                            `non_string_id`(문자열이 아닌 식별자)
     */
    public function describeRouteRequiresProblems(array $route): array
    {
        return $this->parseRouteRequires($route['requires'] ?? null)['problems'];
    }

    /**
     * `requires` 값을 유효한 요구 조건과 형식 오류로 나눕니다.
     *
     * @param  mixed  $requires  라우트의 `requires` 값
     * @return array{requirements: array<string, array<int, string>>, problems: array<int, array{code: string, type: string|null}>}
     *                                                                                                                              유형별 식별자와 오류 목록
     */
    private function parseRouteRequires(mixed $requires): array
    {
        $requirements = [];
        $problems = [];

        // 빈 맵 `{}`(preserveEmptyMaps 표식)·null·빈 배열은 조건 없음
        if ($requires === null || EmptyMap::is($requires) || $requires === []) {
            return ['requirements' => [], 'problems' => []];
        }

        if (! is_array($requires) || array_is_list($requires)) {
            return ['requirements' => [], 'problems' => [['code' => 'not_object', 'type' => null]]];
        }

        foreach ($requires as $type => $identifiers) {
            $type = (string) $type;

            if (! in_array($type, ['modules', 'plugins'], true)) {
                $problems[] = ['code' => 'unknown_type', 'type' => $type];

                continue;
            }

            if (EmptyMap::is($identifiers) || $identifiers === []) {
                continue;
            }

            if (! is_array($identifiers) || ! array_is_list($identifiers)) {
                $problems[] = ['code' => 'not_list', 'type' => $type];

                continue;
            }

            foreach ($identifiers as $identifier) {
                if (! is_string($identifier) || $identifier === '') {
                    $problems[] = ['code' => 'non_string_id', 'type' => $type];

                    continue;
                }

                $requirements[$type][] = $identifier;
            }
        }

        return ['requirements' => $requirements, 'problems' => $problems];
    }

    /**
     * 라우트 하나의 `requires` 가 채워졌는지 판정합니다.
     *
     * @param  array<string, mixed>  $route  라우트 정의 (`requires` 키 포함)
     * @param  array{modules: array<int, string>, plugins: array<int, string>}  $active  활성 식별자
     * @param  string  $templateIdentifier  템플릿 식별자 (경고 로그용)
     * @return bool 남길 라우트면 true
     */
    private function routeRequiresMet(array $route, array $active, string $templateIdentifier): bool
    {
        ['requirements' => $requirements, 'problems' => $problems] = $this->parseRouteRequires($route['requires']);

        foreach ($problems as $problem) {
            Log::warning('routes.json requires 형식 오류 — 조건을 무시하고 라우트를 남깁니다', [
                'template' => $templateIdentifier,
                'path' => $route['path'] ?? null,
                'source' => $route['source'] ?? null,
                'reason' => $problem['code'],
                'type' => $problem['type'],
            ]);
        }

        foreach ($requirements as $type => $identifiers) {
            foreach ($identifiers as $identifier) {
                if (! in_array($identifier, $active[$type], true)) {
                    // 업데이트·설치 도중(활성도 비활성도 아닌 상태)이라 빠진 것이면 이 결과는 잠깐의 열화다 —
                    // 호출자가 캐시하지 않게 표시한다. 표시 없이 캐시되면 업데이트가 실패로 끝나 캐시 버전이
                    // 오르지 않은 경우 그 라우트가 캐시 수명 동안 404 로 남는다.
                    if ($this->isExtensionInTransition($type, $identifier)) {
                        $this->routeMergeDegraded = true;
                    }

                    return false;
                }
            }
        }

        return true;
    }

    /**
     * 확장이 설치·업데이트·제거 도중인지 판정합니다 (한 번의 라우트 병합 안에서 확장마다 한 번만 조회).
     *
     * @param  string  $type  `modules` | `plugins`
     * @param  string  $identifier  확장 식별자
     * @return bool 진행 중이면 true
     */
    private function isExtensionInTransition(string $type, string $identifier): bool
    {
        $key = $type.':'.$identifier;

        if (! array_key_exists($key, $this->transitionStatusCache)) {
            try {
                $repository = $type === 'modules'
                    ? ($this->moduleRepository ?? app(ModuleRepositoryInterface::class))
                    : ($this->pluginRepository ?? app(PluginRepositoryInterface::class));
                $status = $repository->findByIdentifier($identifier)?->status;
                $this->transitionStatusCache[$key] = $status instanceof ExtensionStatus ? $status->value : $status;
            } catch (\Throwable) {
                $this->transitionStatusCache[$key] = null;
            }
        }

        return in_array($this->transitionStatusCache[$key], [
            ExtensionStatus::Installing->value,
            ExtensionStatus::Updating->value,
            ExtensionStatus::Uninstalling->value,
        ], true);
    }

    /**
     * 직전 라우트 병합이 열화 상태였는지 여부를 반환합니다.
     *
     * 활성 모듈의 디렉토리가 없어 그 모듈 라우트가 통째로 빠진 경우 true.
     *
     * @return bool 열화 여부
     */
    public function lastRouteMergeWasDegraded(): bool
    {
        return $this->routeMergeDegraded;
    }

    /**
     * 레이아웃 편집기용 routes 데이터를 source 태깅과 함께 반환합니다.
     *
     * `getRoutesDataWithModules` 와 동일하게 템플릿/모듈/플러그인 라우트에 `source`
     * (`{kind, identifier}`)를 태깅하지만, 편집기 요구사항에 맞춰 두 가지가 다르다:
     *  - 활성/비활성 무관: 설치돼 있으나 비활성인 템플릿도 편집 가능해야 하므로
     *  활성 상태 가드를 적용하지 않는다.
     *  - 설치본 전용: routes.json 은 설치본(`templates/{id}/routes.json`)만 읽는다. 설치본에
     *  없으면 배포 원본(`_bundled`)을 대신 읽지 않고 `routes_not_found` 를 돌려준다 —
     *  편집기가 실제로 돌아가는 설치본과 다른 라우트 목록을 보여주지 않게 한다.
     *
     * source 태깅이 없으면 편집기 `buildRouteTree`(useRouteTree)가 `route.source.kind`
     * 접근에서 throw 하여 라우트 트리 전체가 network 에러로 무너진다 — 본 메서드가
     * 편집기 진입 routes 응답의 SSoT 다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array{success: bool, data: array|null, error: string|null} 성공 시 병합 라우트 데이터, 실패 시 오류 코드(`routes_not_found`·`invalid_json`)
     */
    public function getEditorRoutesDataWithModules(string $identifier): array
    {
        // 열화 판정은 이 호출의 병합 결과만 가리켜야 한다. 이 서비스는 공유 인스턴스라
        // 리셋하지 않으면 직전 호출(업데이트 스왑 창)의 판정이 인스턴스에 눌어붙어,
        // 모듈 디렉토리가 복구된 뒤의 병합까지 열화로 보고된다.
        $this->routeMergeDegraded = false;

        // 1. routes.json 경로 — 설치본만 본다(활성/비활성 무관, 배포 원본 폴백 없음).
        $routesFilePath = base_path("templates/{$identifier}/routes.json");
        if (! file_exists($routesFilePath)) {
            return ['success' => false, 'data' => null, 'error' => 'routes_not_found'];
        }

        // 2. routes.json 디코드 — 편집기 응답 전용이므로 빈 맵 `{}` 를 보존한다
        $templateRoutesData = $this->decodeRoutesJson((string) file_get_contents($routesFilePath), true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($templateRoutesData)) {
            return ['success' => false, 'data' => null, 'error' => 'invalid_json'];
        }

        // 3. 템플릿 타입(admin/user) — 모듈/플러그인 라우트 병합 분기에 사용.
        //    DB 모델(비활성 포함) → 매니페스트 info → 'user' 순으로 폴백.
        $template = $this->templateRepository->findByIdentifier($identifier);
        $templateType = $template->type
            ?? ($this->getTemplateInfo($identifier)['type'] ?? 'user');

        // 4. 템플릿 라우트에 source 태깅 (모듈/플러그인 로더는 자체 source 부여).
        $templateRoutes = array_map(function ($route) {
            if (! is_array($route)) {
                return $route;
            }

            $route['source'] = ['kind' => 'template', 'identifier' => null];

            return $route;
        }, $templateRoutesData['routes'] ?? []);

        $moduleRoutes = $this->loadActiveModulesRoutesData($templateType, true);
        $pluginRoutes = ($templateType === 'admin')
            ? $this->loadActivePluginsRoutesData(true)
            : [];
        $templateSettingsRoutes = ($templateType === 'admin')
            ? $this->loadTemplateSettingsRoutesData()
            : [];

        $mergedRoutes = array_merge($templateRoutes, $moduleRoutes, $pluginRoutes, $templateSettingsRoutes);

        // 5. 시스템 라우트 주입 필터 (getRoutesDataWithModules 와 동일 확장점).
        $mergedRoutes = HookManager::applyFilters(
            'core.routes.filter_merged',
            $mergedRoutes,
            $templateType,
            $identifier
        );

        // 6. source 미부여 라우트(필터 주입 시스템 라우트 등)에 core fallback.
        $mergedRoutes = array_map(function ($route) {
            if (is_array($route) && ! isset($route['source'])) {
                $route['source'] = ['kind' => 'core', 'identifier' => null];
            }

            return $route;
        }, $mergedRoutes);

        // 7. base 레이아웃 + 인라인 모달 수집 — 위지윅
        //    편집기 라우트 트리의 `[공통 레이아웃]` · `[모달]` 그룹 SSoT. routes.json 에는
        //    base/modal 정보가 없으므로 레이아웃 파일에서 직접 수집한다. 모듈/플러그인
        //    수집은 라우트 로더와 동일하게 템플릿 타입(admin/user)으로 필터링한다.
        $baseAndModals = $this->collectEditorBaseAndModals($identifier, $templateType);

        // 8. 레이아웃별 현재(최신) 저장 버전 맵 — 라우트 트리 버전 배지.
        //    버전 이력이 있는 레이아웃만 포함(미저장 = 원본 → 배지 미표시). 템플릿이
        //    DB 에 없으면(파일만 존재) 버전 이력도 없으므로 빈 맵.
        $layoutVersions = $template
            ? $this->layoutVersionRepository->getCurrentVersionsByTemplateId($template->id)
            : [];

        return [
            'success' => true,
            'data' => [
                'version' => $templateRoutesData['version'] ?? '1.0.0',
                'routes' => $mergedRoutes,
                'base_layouts' => $baseAndModals['base_layouts'],
                'modals' => $baseAndModals['modals'],
                'layout_versions' => $layoutVersions,
            ],
            'error' => null,
        ];
    }

    /**
     * 편집기 라우트 트리의 `[공통 레이아웃]` · `[모달]` 그룹용 base 레이아웃 + 모달
     * 목록을 템플릿 + 활성 모듈/플러그인 레이아웃 파일에서 수집합니다.
     *
     * 다음 세 출처의 `layouts/` 를 재귀 순회해 수집한다(계획서 8.4.5 — "대상 템플릿의
     * 모든 레이아웃의 modals 섹션을 스캔"):
     *  - 템플릿: `templates/{id}/layouts/` (설치본만 — 배포 원본 폴백 없음). host_layout 접두사 없음.
     *  - 활성 모듈: `modules/{id}/resources/layouts/`. host_layout 에 `{moduleId}.` 접두사.
     *  - 활성 플러그인: `plugins/{id}/resources/layouts/`. host_layout 에 `{pluginId}.` 접두사.
     *
     * 각 레이아웃에서:
     *  - `meta.is_base === true` → base 레이아웃 항목(`{layout_name, label}`).
     *  - `modals[]` 의 모달(인라인 정의 + `{"partial": "..."}` 참조 모두) → 모달 항목
     *    (`{modal_id, host_layout, label}`). partial 참조는 참조 파일을 읽어 id/title 추출.
     *
     * host_layout 접두사 규약은 라우트 트리 layout 규약(`loadActiveModulesRoutesData`
     * 의 `{moduleId}.{layout}`)과 일치시켜 트리에서 호스트 화면 노드와 매칭되게 한다.
     *
     * 모듈/플러그인 레이아웃은 라우트 로더(`routes/{admin|user}.json` 분기)와 동일하게
     * 템플릿 타입(admin/user)으로 필터링한다 — `layouts/{admin|user}/` 서브디렉토리만
     * 순회한다. 이를 누락하면 user 템플릿 편집기에 admin 레이아웃의 모달이(또는 그 반대로)
     * 새어 들어와 트리에 노출된다. 타입 서브디렉토리가 없는 출처는 라우트 로더와 동형으로
     * 건너뛴다(타입 미일치 레이아웃 비노출). 템플릿 자체 레이아웃은 그 템플릿 전용이므로
     * 타입 필터 없이 전부 수집한다.
     *
     * 라벨은 base 는 `meta.editor_label`/`layout_name`, 모달은 `modal.meta.editor_label`/
     * `modal.title`/`modal.id` 우선순위로 해석한다(편집기 클라이언트 라벨 규칙과 동형).
     * 활성/비활성 무관(편집은 비활성 템플릿도 허용), 파일 부재/파싱 실패는
     * 조용히 건너뛴다(라우트 그룹은 정상 표시). 설치본에 `layouts/` 가 없으면 배포 원본을
     * 대신 순회하지 않고 템플릿 몫을 비운다 — routes.json 부재는 상위에서 이미 404 로 안내된다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $templateType  템플릿 타입(`admin`/`user`) — 모듈/플러그인 레이아웃 타입 필터
     * @return array{base_layouts: array<int, array{layout_name: string, label: string|null}>, modals: array<int, array{modal_id: string, host_layout: string, label: string|null}>}
     */
    private function collectEditorBaseAndModals(string $identifier, string $templateType): array
    {
        $baseLayouts = [];
        $modals = [];

        // 1. 템플릿 레이아웃 (설치본만 — 배포 원본 폴백 없음). host_layout 접두사 없음.
        //    템플릿 레이아웃은 해당 템플릿 전용이므로 타입 필터 없이 전부 수집한다.
        $templateDir = base_path("templates/{$identifier}/layouts");
        if (File::isDirectory($templateDir)) {
            $collected = $this->collectBaseAndModalsFromLayoutDir($templateDir, '');
            $baseLayouts = array_merge($baseLayouts, $collected['base_layouts']);
            $modals = array_merge($modals, $collected['modals']);
        }

        // 2. 활성 모듈 레이아웃. host_layout 에 `{moduleId}.` 접두사(라우트 규약 동형).
        //    라우트 로더와 동일하게 `layouts/{templateType}/` 서브디렉토리만 순회한다.
        foreach ($this->moduleManager->getActiveModules() as $module) {
            $moduleId = $module->getIdentifier();
            $moduleDir = base_path("modules/{$moduleId}/resources/layouts/{$templateType}");
            if (! File::isDirectory($moduleDir)) {
                continue;
            }
            $collected = $this->collectBaseAndModalsFromLayoutDir($moduleDir, $moduleId.'.');
            $baseLayouts = array_merge($baseLayouts, $collected['base_layouts']);
            $modals = array_merge($modals, $collected['modals']);
        }

        // 3. 활성 플러그인 레이아웃. host_layout 에 `{pluginId}.` 접두사.
        //    플러그인 라우트는 admin 템플릿에만 포함되므로(라우트 로더 규약), 모달도
        //    admin 템플릿에서만 `layouts/{templateType}/` 서브디렉토리를 순회한다.
        if ($templateType === 'admin') {
            foreach ($this->pluginManager->getActivePlugins() as $plugin) {
                $pluginId = $plugin->getIdentifier();
                $pluginDir = base_path("plugins/{$pluginId}/resources/layouts/{$templateType}");
                if (! File::isDirectory($pluginDir)) {
                    continue;
                }
                $collected = $this->collectBaseAndModalsFromLayoutDir($pluginDir, $pluginId.'.');
                $baseLayouts = array_merge($baseLayouts, $collected['base_layouts']);
                $modals = array_merge($modals, $collected['modals']);
            }
        }

        return ['base_layouts' => $baseLayouts, 'modals' => $modals];
    }

    /**
     * 한 `layouts/` 디렉토리를 재귀 순회해 base 레이아웃 + 모달을 수집합니다.
     *
     * `collectEditorBaseAndModals` 의 출처별(템플릿/모듈/플러그인) 공통 수집 본체.
     * `partials/` 디렉토리는 모달 본체(partial)일 뿐 호스트 레이아웃이 아니므로 제외한다
     * — partial 모달은 각 호스트의 `modals[]` 참조로 수집된다.
     *
     * @param  string  $layoutDir  스캔할 layouts 디렉토리 절대 경로
     * @param  string  $hostPrefix  host_layout/layout_name 에 붙일 접두사(예 `sirsoft-ecommerce.`). 템플릿은 빈 문자열.
     * @return array{base_layouts: array<int, array{layout_name: string, label: string|null}>, modals: array<int, array{modal_id: string, host_layout: string, label: string|null}>}
     */
    /**
     * 레이아웃 디렉토리의 **문서** 소스를 재귀로 모읍니다 — 소스 SSoT 우선, partials 제외.
     *
     * `collectFragmentSources()` 는 fragment 디렉토리 한 겹(`*.json` glob)만 보므로 라우트
     * 레이아웃 트리(하위 디렉토리 다단)에는 쓸 수 없다. 그래서 열거는 여기서 재귀로 하고,
     * **짝 판별과 우선순위는 규약 SSoT** (`mergeLayoutSourcesByPriority`)에 넘긴다 — 사본을
     * 늘리지 않으면서 마크업 전용 레이아웃이 트리에 나타나게 하는 최소 결합이다 (S19 ⑦ · R16).
     *
     * @param  string  $layoutDir  레이아웃 루트 디렉토리
     * @param  string  $partialsDirPrefix  제외할 partials 디렉토리 접두 경로
     * @return array<int, array{path: string, markup: bool}> 소스 디스크립터 목록
     */
    private function collectLayoutDocumentSources(string $layoutDir, string $partialsDirPrefix): array
    {
        $markupFiles = [];
        $jsonFiles = [];

        foreach (File::allFiles($layoutDir) as $file) {
            $pathname = $file->getPathname();
            if (str_starts_with($pathname, $partialsDirPrefix)) {
                continue;
            }
            if (str_ends_with($pathname, '.g7.html')) {
                $markupFiles[] = $pathname;
            } elseif ($file->getExtension() === 'json') {
                $jsonFiles[] = $pathname;
            }
        }

        return $this->mergeLayoutSourcesByPriority($markupFiles, $jsonFiles, '레이아웃');
    }

    /**
     * 레이아웃 디렉터리에서 기본 레이아웃과 모달 조각을 수집합니다.
     *
     * @param  string  $layoutDir  레이아웃 디렉터리 절대 경로
     * @param  string  $hostPrefix  수집 결과 키에 붙일 호스트 접두사
     * @return array<string, mixed> 수집 결과
     */
    private function collectBaseAndModalsFromLayoutDir(string $layoutDir, string $hostPrefix): array
    {
        $baseLayouts = [];
        $modals = [];

        // 라우트 레이아웃은 하위 디렉토리(`auth/`, `shop/`, `admin/` 등)에 있으므로 재귀 순회한다
        // (File::files 는 최상위만 읽어 하위 레이아웃의 모달을 누락한다).
        // **소스 SSoT 를 모집단으로 삼는다** (S19 ⑦ · R16). 종전에는 `getExtension() !== 'json'`
        // 으로 걸러 **마크업 전용 레이아웃이 편집기 트리에서 아예 보이지 않았다**. 짝을 가진
        // 레이아웃은 짝이 대표해 왔으므로 화면이 멀쩡해 보였지만, 그것은 짝이 전건 병존한
        // 덕이고 규약이 지켜진 결과가 아니다. 소스 선택과 읽기 모두 규약에 위임한다.
        $partialsDirPrefix = $layoutDir.DIRECTORY_SEPARATOR.'partials';
        $sources = $this->collectLayoutDocumentSources($layoutDir, $partialsDirPrefix);

        foreach ($sources as $source) {
            // 본 레이아웃 실패는 「레이아웃 소스」 로 남긴다 — 확장 조각 문구를 쓰면 확장 파일이 깨진 것으로 읽힌다.
            $decoded = $this->loadFragmentSource($source, ['context' => 'editor_tree_layout_scan'], null, '레이아웃 소스');
            if ($decoded === null) {
                continue;
            }

            // layout_name 미선언 시 layouts 디렉토리 기준 상대 경로(확장자 제외)로 폴백한다
            // — 라우트 layoutName 규약(`auth/register`)과 일치시켜 host_layout 매칭을 보장.
            $relativeName = str_replace(
                ['\\', '.g7.html', '.json'],
                ['/', '', ''],
                ltrim(str_replace($layoutDir, '', $source['path']), '/\\')
            );
            $layoutBaseName = is_string($decoded['layout_name'] ?? null) && $decoded['layout_name'] !== ''
                ? $decoded['layout_name']
                : $relativeName;
            // 모듈/플러그인은 라우트 트리 layout 규약(`{id}.{layout}`)과 동일하게 접두사를 붙인다.
            $layoutName = $hostPrefix.$layoutBaseName;

            // base 레이아웃
            if (($decoded['meta']['is_base'] ?? false) === true) {
                $baseLayouts[] = [
                    'layout_name' => $layoutName,
                    'label' => $this->resolveEditorTreeLabel($decoded['meta'] ?? [], null),
                ];
            }

            // 모달 수집 — 인라인 정의 + partial 참조 모두.
            //
            // 호스트 레이아웃의 `modals[]` 에 선언된 모달은 인라인/partial 여부와 무관하게
            // 동일한 모달이다(런타임/DB 에서는 partial 이 펼쳐져 호스트 content 의 완전한
            // 모달 노드로 저장된다). 편집기 트리에 노출돼야 호스트 하위 "이 화면의 모달"
            // 그룹·전체 `[모달]` 그룹에서 편집 가능하다. partial 참조는 그 파일을 읽어
            // id/title 을 추출한다.
            $layoutModals = $decoded['modals'] ?? null;
            if (is_array($layoutModals)) {
                foreach ($layoutModals as $modal) {
                    if (! is_array($modal)) {
                        continue;
                    }

                    // partial 참조 모달 → 참조 파일을 읽어 모달 노드를 끌어온다.
                    // partial 경로는 호스트 파일 디렉토리 기준(1순위) → layouts 루트(폴백)로 해석한다.
                    if (isset($modal['partial']) && is_string($modal['partial'])) {
                        $resolved = $this->resolveModalPartial($modal['partial'], $layoutDir, dirname($source['path']));
                        if ($resolved === null) {
                            continue;
                        }
                        $modal = $resolved;
                    }

                    $modalId = $modal['id'] ?? $modal['modal_id'] ?? null;
                    if (! is_string($modalId) || $modalId === '') {
                        continue;
                    }
                    // 라벨 fallback: 모달 노드 최상위 `title` → Modal 컴포넌트 `props.title`.
                    // G7 모달은 제목을 Modal 컴포넌트의 `props.title` 로 두는 것이 일반적이므로
                    // (최상위 `title` 키는 거의 쓰이지 않음), props.title 까지 fallback 으로 읽어야
                    // 편집기 트리에 modal_id 원문 대신 친화 제목(대개 `$t:` 키)이 표시된다.
                    $modalTitle = $modal['title']
                        ?? (is_array($modal['props'] ?? null) ? ($modal['props']['title'] ?? null) : null);
                    $modals[] = [
                        'modal_id' => $modalId,
                        'host_layout' => $layoutName,
                        'label' => $this->resolveEditorTreeLabel($modal['meta'] ?? [], is_string($modalTitle) ? $modalTitle : null),
                    ];
                }
            }
        }

        return ['base_layouts' => $baseLayouts, 'modals' => $modals];
    }

    /**
     * 호스트 레이아웃 `modals[]` 의 partial 참조를 실제 모달 노드로 해석합니다.
     *
     * 편집기 트리 모달 수집은 레이아웃 파일 raw 를 읽으므로, partial 참조 모달은 그 자체엔
     * `id`/`title` 이 없다(`{"partial": "..."}` 뿐). 참조 파일을 읽어 모달 노드를 끌어와
     * 인라인 모달과 동일하게 다룬다. 경로 규약은 레이아웃 partial 해석과 동형: 호스트 파일
     * 디렉토리 기준 상대 경로, `partials/` 시작 시 layouts 루트 폴백. layouts 디렉토리 밖
     * 참조는 거부(경로 traversal 방지). 파일 부재/파싱 실패는 null(조용히 건너뜀).
     *
     * @param  string  $partialPath  modals[].partial 값 (예: partials/auth/_modal_terms.json — 상대 표기)
     * @param  string  $layoutDir  layouts 디렉토리 절대 경로(보안 경계 + 루트 폴백 기준)
     * @param  string  $hostFileDir  호스트 레이아웃 파일이 위치한 디렉토리 절대 경로(1순위 기준)
     * @return array<string, mixed>|null 해석된 모달 노드 배열 또는 null
     */
    private function resolveModalPartial(string $partialPath, string $layoutDir, string $hostFileDir): ?array
    {
        $layoutDirReal = realpath($layoutDir);
        if ($layoutDirReal === false) {
            return null;
        }

        // 경로 해석 규약(레이아웃 partial 과 동형): ① 호스트 파일 디렉토리 기준 →
        // ② layouts 루트 기준 폴백. 두 결합을 순서대로 시도해 먼저 존재하는 파일을 채택한다.
        //  - 호스트 기준: 예) layouts/admin/admin_ecommerce_order_detail.json 의
        //    상대 partial 참조 → layouts/admin/partials/... 아래에서 해석
        //  - 루트 폴백: 예) layouts/auth/register 의 상대 partial 참조
        //    → layouts/partials/auth/ 아래에서 해석
        // **확장자 후보도 규약이 정한다** (S19 ⑦ · R16). 종전에는 `$partialPath` 를 그대로
        // `realpath` 에 넘겨 `.json` 이 디스크에 있어야만 해석됐다 — 마크업 전용 조각은 그 자리에서
        // 이미 사라졌고, 아래 읽기 단계까지 도달하지 못했다.
        $resolved = false;
        foreach ([$hostFileDir, $layoutDirReal] as $baseDir) {
            foreach ($this->layoutSourceCandidates($baseDir.DIRECTORY_SEPARATOR.$partialPath) as $sourceCandidate) {
                $candidate = realpath($sourceCandidate['path']);
                if ($candidate === false) {
                    continue;
                }
                // 보안 — layouts 디렉토리 밖 참조 거부(경로 traversal 방지). 폴더 경계를 지킨다 — 문자열 접두
                // 비교는 `layouts-x` 같은 이름이 비슷한 형제 폴더를 통과시켰다(공개 #144).
                if (! PathGuard::isWithin($layoutDirReal, $candidate)) {
                    continue;
                }
                $resolved = $candidate;
                break 2;
            }
        }

        if ($resolved === false) {
            return null;
        }

        // 읽기는 규약에 위임한다 (S19 ⑦ · R16). 종전에는 이 자리에서 `.json` 만 파싱했다 —
        // 짝이 전건 병존하는 동안에는 화면이 멀쩡했지만, 소스만 고친 조각은 반영되지 않고
        // 마크업 전용 조각은 아예 보이지 않는다. `resolveFragmentSource()` 가 `.g7.html` 을
        // 우선 고르고 `loadFragmentSource()` 가 메모리 컴파일한다.
        $source = $this->resolveFragmentSource($resolved);
        if ($source === null) {
            return null;
        }

        return $this->loadFragmentSource($source, ['context' => 'editor_tree_modal_partial'], null, '레이아웃 소스');
    }

    /**
     * 편집기 트리 노드 라벨을 해석합니다 (base/modal 공용).
     *
     * `meta.editor_label`(다국어 `$t:` 키 허용) → 전달된 fallback(모달 title 등) →
     * null 순으로 해석한다. 클라이언트(useRouteTree.resolveLabel)와 동일하게 `$t:` 키는
     * 그대로 전달해 프론트가 해석하도록 한다.
     *
     * @param  array  $meta  레이아웃/모달 meta 배열
     * @param  string|null  $fallback  meta.editor_label 부재 시 사용할 라벨(모달 title 등)
     * @return string|null 해석된 라벨 또는 null
     */
    private function resolveEditorTreeLabel(array $meta, ?string $fallback): ?string
    {
        $editorLabel = $meta['editor_label'] ?? null;
        if (is_string($editorLabel) && $editorLabel !== '') {
            return $editorLabel;
        }

        return is_string($fallback) && $fallback !== '' ? $fallback : null;
    }

    /**
     * 템플릿의 레이아웃 이름 → 라우트 path 매핑을 반환합니다.
     *
     * 코드 편집기가 파일 선택 시 `?route=` URL 동기화 / 위지윅 편집기에서 넘어온
     * `?route=` 로 해당 레이아웃을 복원하는 데 사용한다. path 내 `{{...}}` 표현식은
     * 위지윅 편집기(클라이언트 useEditorRoutes)와 동일하게 모듈 설정 기반으로 해석해
     * 양쪽 path 가 일치하도록 한다. redirect / layout 미지정 / 해석 불가 라우트는
     * 매핑에서 제외하며, 동일 레이아웃을 여러 라우트가 공유하면 먼저 선언된 path 를 채택한다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array<string, string> 레이아웃 이름 → 라우트 path
     */
    public function getLayoutRoutePathMap(string $identifier): array
    {
        // 편집기용 — 꺼진 모듈이 요구하는 라우트(`requires`)의 화면도 편집할 수 있어야 하므로 거르지 않는다
        $routesData = $this->getRoutesDataWithModules($identifier, applyRequires: false);
        $routes = $routesData['data']['routes'] ?? [];

        $map = [];
        foreach ($routes as $route) {
            $layout = $route['layout'] ?? null;
            $path = $route['path'] ?? null;
            if (! is_string($layout) || $layout === '' || ! is_string($path) || $path === '') {
                continue;
            }
            $resolvedPath = $this->resolveRoutePathExpressions($path);
            if ($resolvedPath === '') {
                continue;
            }
            if (! isset($map[$layout])) {
                $map[$layout] = $resolvedPath;
            }
        }

        return $map;
    }

    /**
     * 라우트 path 내 `{{...}}` 표현식을 위지윅 편집기와 동일하게 해석합니다.
     *
     * 위지윅 편집기는 클라이언트에서 `_global.modules` 컨텍스트로 path 표현식을 평가해
     * selectedRoute.path 를 만든다(useEditorRoutes.resolveEditorRouteExpressions).
     * 코드 편집기의 `?route=` 가 그 값과 매칭되려면 서버 맵도 동일하게 해석해야 한다.
     * 모듈 route_path 토글 패턴을 g7_module_settings 로 치환하고, 평가 불가한 표현식은
     * 클라이언트 fallback 과 동일하게 비운다.
     *
     * @param  string  $path  원본 라우트 path
     * @return string 해석된 path (선행 `*` 제거, 중복 슬래시 정규화)
     */
    private function resolveRoutePathExpressions(string $path): string
    {
        $path = ltrim($path, '*');

        $resolved = (string) preg_replace_callback('/\{\{(.+?)\}\}/', function (array $m): string {
            $expr = trim($m[1]);
            if (preg_match("/modules\?\.\['([^']+)'\]\?\.([\\w?.]+)\s*\?\?\s*'([^']+)'/", $expr, $mm)) {
                $moduleId = $mm[1];
                $settingKey = str_replace('?.', '.', $mm[2]);
                $default = $mm[3];
                if (preg_match('/\.no_route\s*\?/', $expr) && g7_module_settings($moduleId, 'basic_info.no_route')) {
                    return '';
                }

                return (string) (g7_module_settings($moduleId, $settingKey) ?? $default);
            }

            return '';
        }, $path);

        $resolved = (string) preg_replace('#/+#', '/', $resolved);
        if ($resolved !== '/') {
            $resolved = rtrim($resolved, '/');
        }

        return $resolved;
    }

    /**
     * 활성화된 모든 모듈의 routes 데이터를 템플릿 타입에 맞게 로드합니다.
     *
     * 새 구조(routes/admin.json, routes/user.json)를 우선 탐색하고,
     * 레거시 구조(routes.json)는 admin 타입에만 폴백으로 적용합니다.
     *
     * @param  string  $templateType  템플릿 타입 ('admin' 또는 'user')
     * @param  bool  $preserveEmptyMaps  routes JSON 의 빈 맵 `{}` 를 보존할지 (응답 전용 경로만 true)
     * @return array 모든 모듈의 routes 배열
     */
    private function loadActiveModulesRoutesData(string $templateType = 'admin', bool $preserveEmptyMaps = false): array
    {
        $routes = [];
        $activeModules = $this->moduleManager->getActiveModules();

        foreach ($activeModules as $module) {
            $moduleIdentifier = $module->getIdentifier();

            // 새 구조: routes/{type}.json 우선
            $typedRoutesPath = base_path("modules/{$moduleIdentifier}/resources/routes/{$templateType}.json");

            // 레거시 구조: routes.json 폴백 (admin 타입에만 적용)
            $legacyRoutesPath = base_path("modules/{$moduleIdentifier}/resources/routes.json");

            $routesFilePath = null;

            if (file_exists($typedRoutesPath)) {
                $routesFilePath = $typedRoutesPath;
            } elseif ($templateType === 'admin' && file_exists($legacyRoutesPath)) {
                $routesFilePath = $legacyRoutesPath;
                Log::warning('모듈 routes.json이 레거시 위치에 있습니다. routes/admin.json으로 이동하세요.', [
                    'module' => $moduleIdentifier,
                    'path' => $legacyRoutesPath,
                ]);
            }

            if ($routesFilePath === null) {
                // 활성 모듈의 디렉토리 자체가 없다면 업데이트 중 활성 디렉토리가 잠시 비운
                // 상태다(정상적으로 admin 라우트가 없는 모듈과 구분된다). 이때의 병합 결과는
                // 그 모듈의 화면이 통째로 빠진 열화 스냅샷이므로 호출자가 캐시하지 않도록
                // 표시한다. 표시 없이 캐시되면 업데이트가 끝난 뒤에도 캐시가 만료될 때까지
                // 해당 모듈의 모든 화면이 404 로 남는다.
                if (! is_dir(base_path("modules/{$moduleIdentifier}"))) {
                    $this->routeMergeDegraded = true;
                }

                continue;
            }

            $content = file_get_contents($routesFilePath);
            $data = $this->decodeRoutesJson((string) $content, $preserveEmptyMaps);

            // JSON 파싱 성공 시 routes 배열 병합
            if (json_last_error() === JSON_ERROR_NONE && isset($data['routes']) && is_array($data['routes'])) {
                // 모듈 routes의 layout 필드에 moduleIdentifier 접두사 추가 + source 태깅
                $moduleRoutes = array_map(function ($route) use ($moduleIdentifier) {
                    if (! is_array($route)) {
                        return $route;
                    }

                    if (isset($route['layout'])) {
                        $route['layout'] = $moduleIdentifier.'.'.$route['layout'];
                    }
                    $route['source'] = ['kind' => 'module', 'identifier' => $moduleIdentifier];

                    return $route;
                }, $data['routes']);

                $routes = array_merge($routes, $moduleRoutes);
            }
        }

        return $routes;
    }

    /**
     * 활성화된 모든 플러그인의 routes 데이터를 로드합니다.
     *
     * @param  bool  $preserveEmptyMaps  routes JSON 의 빈 맵 `{}` 를 보존할지 (응답 전용 경로만 true)
     * @return array 모든 플러그인의 routes 배열
     */
    private function loadActivePluginsRoutesData(bool $preserveEmptyMaps = false): array
    {
        $routes = [];
        $activePlugins = $this->pluginManager->getActivePlugins();

        foreach ($activePlugins as $plugin) {
            $pluginIdentifier = $plugin->getIdentifier();
            $routesFilePath = base_path("plugins/{$pluginIdentifier}/resources/routes.json");

            // routes.json 파일이 존재하는 경우에만 로드
            if (file_exists($routesFilePath)) {
                $content = file_get_contents($routesFilePath);
                $data = $this->decodeRoutesJson((string) $content, $preserveEmptyMaps);

                // JSON 파싱 성공 시 routes 배열 병합
                if (json_last_error() === JSON_ERROR_NONE && isset($data['routes']) && is_array($data['routes'])) {
                    // 플러그인 routes의 layout 필드에 pluginIdentifier 접두사 추가 + source 태깅
                    $pluginRoutes = array_map(function ($route) use ($pluginIdentifier) {
                        if (! is_array($route)) {
                            return $route;
                        }

                        if (isset($route['layout'])) {
                            $route['layout'] = $pluginIdentifier.'.'.$route['layout'];
                        }
                        $route['source'] = ['kind' => 'plugin', 'identifier' => $pluginIdentifier];

                        return $route;
                    }, $data['routes']);

                    $routes = array_merge($routes, $pluginRoutes);
                }
            }

            // 설정 페이지가 있는 플러그인은 자동으로 설정 라우트 생성
            if ($plugin->hasSettings()) {
                $routes[] = [
                    'path' => '*/admin/plugins/'.$pluginIdentifier.'/settings',
                    'layout' => $pluginIdentifier.'.plugin_settings',
                    'auth_required' => true,
                    'params' => [
                        'identifier' => $pluginIdentifier,
                    ],
                    'meta' => [
                        'title' => '$t:'.$pluginIdentifier.'.settings.title',
                        'permission' => 'core.plugins.read',
                    ],
                    'source' => ['kind' => 'plugin', 'identifier' => $pluginIdentifier],
                ];
            }
        }

        return $routes;
    }

    /**
     * 템플릿 설정 화면 라우트를 만듭니다 — 플러그인 설정 라우트 자동 생성과 같은 모양.
     *
     * 설치된 템플릿 중 설정 칸을 선언한 것마다 `(*)/admin/templates/{id}/settings` 꼴(앞의 별표는 마운트 와일드카드) →
     * 템플릿이 공급한 화면 `{id}.template_settings`(활성 관리자 템플릿에 교차 등록된 행). 공용 화면은 없다 — 화면을 공급하지
     * 않은 템플릿은 라우트를 만들지 않는다. 보기 권한은 템플릿 조회다.
     *
     * @return array<int, array<string, mixed>> 라우트 목록
     */
    private function loadTemplateSettingsRoutesData(): array
    {
        $routes = [];
        $settingsService = app(TemplateSettingsService::class);

        foreach ($this->templateRepository->getAllKeyedByIdentifier() as $identifier => $record) {
            $identifier = (string) $identifier;
            $layout = $settingsService->screenLayoutName($identifier);

            if ($layout === null) {
                continue;
            }

            $routes[] = [
                'path' => '*/admin/templates/'.$identifier.'/settings',
                'layout' => $layout,
                'auth_required' => true,
                'params' => [
                    'identifier' => $identifier,
                ],
                'meta' => [
                    'title' => '$t:core.template_settings.page_title_short',
                    'permission' => 'core.templates.read',
                ],
                'source' => ['kind' => 'template', 'identifier' => $identifier],
            ];
        }

        return $routes;
    }

    /**
     * routes JSON 원문을 디코드합니다 — 응답용이면 빈 맵 `{}` 를 보존합니다.
     *
     * @param  string  $content  routes JSON 원문
     * @param  bool  $preserveEmptyMaps  빈 맵을 보존할지 (응답 전용 경로만 true)
     * @return mixed 디코드 결과 (JSON 이 아니면 null)
     */
    private function decodeRoutesJson(string $content, bool $preserveEmptyMaps): mixed
    {
        return $preserveEmptyMaps ? EmptyMap::decodePreserving($content) : json_decode($content, true);
    }

    /**
     * ZIP 파일에서 템플릿을 설치합니다.
     *
     * @param  UploadedFile  $file  업로드된 ZIP 파일
     * @return array 설치된 템플릿 정보
     *
     * @throws \RuntimeException 설치 실패 시
     */
    /**
     * 업로드된 ZIP 의 manifest 와 검증 결과만 추출합니다 (실제 설치 X).
     *
     * 사용자가 템플릿 설치 전 template.json 검증 실패 사유를 미리 확인할 수 있게 합니다.
     *
     * @param  UploadedFile  $file  업로드된 ZIP 파일
     * @return array{manifest: ?array<string, mixed>, validation: array<string, mixed>} 미리보기 결과
     */
    public function previewManifest(UploadedFile $file): array
    {
        $tempPath = storage_path('app/temp/templates');
        $extractPath = $tempPath.'/preview-'.uniqid('template_');
        $manifest = null;
        $errors = [];
        $icon = null;

        try {
            DiskSpaceGuard::ensureDirectory($tempPath);

            $result = ZipInstallHelper::extractAndValidate(
                $file->getRealPath(), $extractPath, 'template.json', 'templates', UploadedFileName::original($file)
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
            ? $this->templateRepository->findByIdentifier($manifest['identifier'])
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
     * 업로드된 ZIP 파일로부터 템플릿을 추출/검증하고 _pending 으로 이동 후 설치합니다.
     *
     * `template.json` 검증 → identifier 충돌 검사 → _pending 이동 → 설치 파이프라인 진입.
     *
     * @param  UploadedFile  $file  사용자가 업로드한 템플릿 ZIP 파일
     * @param  PackageIntegrityOptions|null  $integrity  패키지 무결성 선택(미서명 계속·서명 파일 경로, 7.2.0) — null 이면 미서명은 409
     * @return array 설치 결과 (identifier/version/installed_at 포함)
     */
    public function installFromZipFile(UploadedFile $file, ?PackageIntegrityOptions $integrity = null): array
    {
        $integrity ??= PackageIntegrityOptions::none();
        $tempPath = storage_path('app/temp/templates');
        $extractPath = $tempPath.'/'.uniqid('template_');

        try {
            DiskSpaceGuard::ensureDirectory($tempPath);

            // 서명 검증(해제 전 바이트) — 업로드 임시 파일은 옆 서명 파일을 자동으로 찾지 않는다(서명 파일 칸으로만, 7.2.0)
            $acquirer = app(PackageAcquirer::class);
            $verification = $acquirer->verifyLocalZip($file->getRealPath(), PackageExpectation::forExtension('template'), $integrity, autoSidecar: false);

            $result = ZipInstallHelper::extractAndValidate(
                $file->getRealPath(), $extractPath, 'template.json', 'templates', UploadedFileName::original($file)
            );

            // 해제 뒤·복사 전 manifest 대조 — 서명된 식별자·버전과 실제 manifest 가 같아야 한다
            $verification = $acquirer->confirmManifest($verification, $result['config'], $integrity);

            // _pending 이동부터 설치까지 같은 확장의 다른 작업과 겹치지 않게 잠근다 — 동시 업로드가 `_pending/{id}` 를 덮거나,
            // 409 를 받은 쪽 정리가 남의 pending 을 지우지 않게 한다. 안쪽 매니저 설치는 이 잠금에 합류한다(공개 #161).
            $operationLock = ExtensionOperationLock::acquire('template', $result['identifier'], 'install');

            $this->ensureTemplateNotInstalled($result['identifier']);

            ZipInstallHelper::moveToPending(
                $result['sourcePath'], base_path('templates/_pending'), $result['identifier']
            );

            try {
                $info = $this->executeTemplateInstall($result['identifier']);
                // 검증 결과를 설치 행에 남긴다 — 확장 상세의 서명 배지
                app(ExtensionIntegrityRecorder::class)->record('template', $result['identifier'], $verification);

                return array_merge($info, $verification->toInstallColumns());
            } catch (\Throwable $e) {
                $pendingPath = base_path('templates/_pending/'.$result['identifier']);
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
        } catch (TemplateOperationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            // ZipInstallHelper 등 설치 원본 처리의 raw RuntimeException(깨진 zip·manifest
            // 누락 같은 사용자 입력 오류)을 도메인 예외로 승격한다 — 컨트롤러의 좁혀진
            // catch 가 인프라 예외와 구분해 종전 422 계약을 유지하고, 사유는 :error 로 보존.
            throw new TemplateOperationException('templates.errors.install_failed', ['error' => SafeExceptionMessage::for($e)], $e);
        } finally {
            if (File::exists($extractPath)) {
                File::deleteDirectory($extractPath);
            }
        }
    }

    /**
     * GitHub 저장소에서 템플릿을 설치합니다.
     *
     * @param  string  $githubUrl  GitHub 저장소 URL
     * @param  PackageIntegrityOptions|null  $integrity  패키지 무결성 선택(미서명 계속·서명 파일 경로, 7.2.0) — null 이면 미서명은 409
     * @return array 설치된 템플릿 정보
     *
     * @throws \RuntimeException 설치 실패 시
     */
    public function installFromGithub(string $githubUrl, ?PackageIntegrityOptions $integrity = null): array
    {
        $integrity ??= PackageIntegrityOptions::none();
        $tempPath = storage_path('app/temp/templates');
        $extractPath = $tempPath.'/'.uniqid('template_');
        $zipPath = null;
        $downloadDir = $tempPath.'/'.uniqid('download_');

        try {
            DiskSpaceGuard::ensureDirectory($tempPath);

            [$owner, $repo] = GithubHelper::parseUrl($githubUrl);

            $token = config('app.update.github_token') ?? '';

            if (! GithubHelper::checkRepoExists($owner, $repo, $token)) {
                throw new TemplateOperationException('templates.errors.github_repo_not_found');
            }

            // 태그 릴리스만 받는다(브랜치 폴백 없음) — 서명 자산이 있으면 검증하고, 없으면 미서명 정책(운영자 확인)을 거친다 (7.2.0)
            $acquirer = app(PackageAcquirer::class);
            $acquired = $acquirer->fromGithubRelease(
                $owner, $repo, null, $token, PackageExpectation::forExtension('template'), $integrity, $downloadDir
            );
            $zipPath = $acquired->zipPath;

            $result = ZipInstallHelper::extractAndValidate(
                $zipPath, $extractPath, 'template.json', 'templates'
            );

            // 해제 뒤·복사 전 manifest 대조 — 서명된 식별자·버전과 실제 manifest 가 같아야 한다
            $verification = $acquirer->confirmManifest($acquired->verification, $result['config'], $integrity);

            // _pending 이동부터 설치까지 같은 확장의 다른 작업과 겹치지 않게 잠근다 — 동시 업로드가 `_pending/{id}` 를 덮거나,
            // 409 를 받은 쪽 정리가 남의 pending 을 지우지 않게 한다. 안쪽 매니저 설치는 이 잠금에 합류한다(공개 #161).
            $operationLock = ExtensionOperationLock::acquire('template', $result['identifier'], 'install');

            $this->ensureTemplateNotInstalled($result['identifier']);

            ZipInstallHelper::moveToPending(
                $result['sourcePath'], base_path('templates/_pending'), $result['identifier']
            );

            try {
                $info = $this->executeTemplateInstall($result['identifier']);
                // 검증 결과를 설치 행에 남긴다 — 확장 상세의 서명 배지
                app(ExtensionIntegrityRecorder::class)->record('template', $result['identifier'], $verification);

                return array_merge($info, $verification->toInstallColumns());
            } catch (\Throwable $e) {
                $pendingPath = base_path('templates/_pending/'.$result['identifier']);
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
        } catch (TemplateOperationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            // GithubHelper·ZipInstallHelper 의 raw RuntimeException(잘못된 URL·다운로드
            // 실패·manifest 오류)을 도메인 예외로 승격한다 — 종전 422 계약 유지, 사유 보존.
            throw new TemplateOperationException('templates.errors.install_failed', ['error' => SafeExceptionMessage::for($e)], $e);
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
     * 템플릿이 이미 설치되어 있는지 확인합니다.
     *
     * _bundled/_pending에만 존재하는 경우(is_installed=false)는 설치 허용합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return void 반환값 없음
     *
     * @throws \RuntimeException 이미 설치된 경우
     */
    private function ensureTemplateNotInstalled(string $identifier): void
    {
        $this->templateManager->loadTemplates();
        $existingTemplate = $this->templateManager->getTemplateInfo($identifier);

        if ($existingTemplate && $existingTemplate['is_installed']) {
            throw new TemplateOperationException('templates.errors.already_installed');
        }
    }

    /**
     * _pending에서 템플릿을 설치합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array 설치된 템플릿 정보
     *
     * @throws \RuntimeException 설치 실패 시
     */
    private function executeTemplateInstall(string $identifier): array
    {
        $this->templateManager->loadTemplates();
        $result = $this->templateManager->installTemplate($identifier);

        if (! $result) {
            // installTemplate 은 사유 out 파라미터를 갖지 않으므로 일반 문구로 채운다.
            // 비워 두면 치환 자리가 남아 관리자 화면에 리터럴 ':error' 가 노출된다.
            throw new TemplateOperationException('templates.errors.install_failed', [
                'error' => __('templates.errors.unknown_error'),
            ]);
        }

        return $this->withLayoutWarnings($this->templateManager->getTemplateInfo($identifier));
    }

    /**
     * 설치 결과 템플릿 정보에 방금 설치가 빈 자리로 등록한 조각 참조 경고를 싣습니다.
     *
     * 7.0 JSON 레이아웃의 깨진 조각 참조는 설치를 막지 않고 빈 자리로 등록되며, 그 사실을 응답 `data.layout_warnings`
     * 로 알린다(관리자 화면이 경고 토스트로 보여 준다).
     *
     * @param  array|null  $templateInfo  템플릿 정보
     * @return array|null 경고(`layout_warnings`)를 실은 템플릿 정보
     */
    private function withLayoutWarnings(?array $templateInfo): ?array
    {
        $warnings = $this->templateManager->takeLastLayoutWarnings();

        if ($templateInfo === null) {
            return null;
        }

        $templateInfo['layout_warnings'] = $warnings;

        return $templateInfo;
    }

    /**
     * 템플릿의 컴포넌트 목록을 조회합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array{basic: array, composite: array} 컴포넌트 목록
     */
    public function getTemplateComponents(string $identifier): array
    {
        $componentsPath = base_path("templates/{$identifier}/components.json");

        if (! File::exists($componentsPath)) {
            return ['basic' => [], 'composite' => []];
        }

        $content = File::get($componentsPath);
        $components = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['basic' => [], 'composite' => []];
        }

        $basic = [];
        $composite = [];

        foreach ($components['components'] ?? [] as $component) {
            $name = $component['name'] ?? '';
            $type = $component['type'] ?? 'basic';

            if ($type === 'basic') {
                $basic[] = $name;
            } elseif ($type === 'composite') {
                $composite[] = $name;
            }
        }

        return [
            'basic' => $basic,
            'composite' => $composite,
        ];
    }

    /**
     * 템플릿의 레이아웃을 파일에서 다시 읽어 DB에 갱신합니다.
     *
     * 기본은 keep — 운영자가 편집기로 고친 화면은 고친 부분을 지키고 손대지 않은 부분만 새 판으로 바꾼다. 덮어쓰기는
     * `$mode = Overwrite` 로 명시할 때만이다. `$decisions` 로 충돌 화면마다 운영자 판/새 판을 고른다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  LayoutSyncMode  $mode  갱신 전략 (기본 keep)
     * @param  array<string, string>  $decisions  화면별 결정 ({@see LayoutSyncOptions})
     * @return array|null 갱신 결과 또는 null (템플릿 정보 + `layout_sync`·`layout_preview`·`layout_warnings`)
     *
     * @throws ValidationException 레이아웃 갱신 실패 시
     */
    public function refreshTemplateLayouts(string $identifier, LayoutSyncMode $mode = LayoutSyncMode::Keep, array $decisions = []): ?array
    {
        return $this->refreshTemplateLayoutsWith($identifier, $mode, $decisions);
    }

    /**
     * 레이아웃 갱신을 미리 봅니다 — 실제 갱신과 같은 코드로 판정만 계산하고 DB·캐시는 그대로 둡니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  LayoutSyncMode  $mode  갱신 전략
     * @param  array<string, string>  $decisions  화면별 결정
     * @return array{strategy: string, entries: list<array<string, mixed>>, summary: array<string, int>, has_conflicts: bool, conflict_screens: list<string>} 미리보기
     *
     * @throws ValidationException 템플릿을 찾을 수 없거나 레이아웃을 읽지 못할 때
     */
    public function previewTemplateLayoutRefresh(string $identifier, LayoutSyncMode $mode = LayoutSyncMode::Keep, array $decisions = []): array
    {
        try {
            $this->templateManager->loadTemplates();
            $result = LayoutSyncOptions::run(
                new LayoutSyncOptions(true, $decisions, null, 'refresh'),
                fn () => $this->templateManager->refreshTemplateLayouts($identifier, $mode)
            );

            return $result['layout_preview'];
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'identifier' => [__('templates.errors.refresh_layouts_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 레이아웃 갱신 본체 — 전략·결정을 실행 범위로 걸고 매니저를 부릅니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  LayoutSyncMode  $mode  갱신 전략
     * @param  array<string, string>  $decisions  화면별 결정
     * @return array|null 갱신 결과 또는 null
     *
     * @throws ValidationException 레이아웃 갱신 실패 시
     */
    private function refreshTemplateLayoutsWith(string $identifier, LayoutSyncMode $mode, array $decisions): ?array
    {
        HookManager::doAction('core.templates.before_refresh_layouts', $identifier);

        try {
            $this->templateManager->loadTemplates();
            $result = LayoutSyncOptions::run(
                new LayoutSyncOptions(false, $decisions, null, 'refresh'),
                fn () => $this->templateManager->refreshTemplateLayouts($identifier, $mode)
            );

            if ($result['success']) {
                $templateInfo = $this->templateManager->getTemplateInfo($identifier);

                HookManager::doAction('core.templates.after_refresh_layouts', $identifier, $result);

                // 7.0 JSON 레이아웃의 깨진 조각 참조를 빈 자리로 등록한 경고
                if (is_array($templateInfo)) {
                    $templateInfo['layout_warnings'] = $result['layout_warnings'] ?? [];
                    $templateInfo['layout_sync'] = $result['layout_sync'] ?? null;
                    $templateInfo['layout_preview'] = $result['layout_preview'] ?? null;
                }

                return $templateInfo;
            }

            return null;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'identifier' => [__('templates.errors.refresh_layouts_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 특정 모듈에 의존하는 템플릿 목록을 조회합니다.
     *
     * @param  string  $moduleIdentifier  모듈 식별자
     * @return array 의존하는 템플릿 목록
     */
    public function getTemplatesDependingOnModule(string $moduleIdentifier): array
    {
        $this->templateManager->loadTemplates();

        $dependentTemplates = [];

        // 설치된 모든 템플릿 조회
        $installedTemplates = $this->templateManager->getInstalledTemplatesWithDetails();

        foreach ($installedTemplates as $template) {
            // 모듈 의존성 확인 — 목록형(`["id"]`)도 받는다(제약 '*'). 키로 바로 읽으면 목록형의 키가 0·1 이라 못 찾았다
            $required = ExtensionDependencies::constraints($template['dependencies'] ?? [])['modules'];

            if (array_key_exists($moduleIdentifier, $required)) {
                $dependentTemplates[] = [
                    'identifier' => $template['identifier'],
                    'name' => $template['name'],
                    'version' => $template['version'],
                    'type' => $template['type'],
                    'status' => $template['status'],
                    'required_version' => $required[$moduleIdentifier],
                ];
            }
        }

        return $dependentTemplates;
    }

    /**
     * 특정 플러그인에 의존하는 템플릿 목록을 조회합니다.
     *
     * @param  string  $pluginIdentifier  플러그인 식별자
     * @return array 의존하는 템플릿 목록
     */
    public function getTemplatesDependingOnPlugin(string $pluginIdentifier): array
    {
        $this->templateManager->loadTemplates();

        $dependentTemplates = [];

        // 설치된 모든 템플릿 조회
        $installedTemplates = $this->templateManager->getInstalledTemplatesWithDetails();

        foreach ($installedTemplates as $template) {
            // 플러그인 의존성 확인 — 목록형(`["id"]`)도 받는다(제약 '*'). 키로 바로 읽으면 목록형의 키가 0·1 이라 못 찾았다
            $required = ExtensionDependencies::constraints($template['dependencies'] ?? [])['plugins'];

            if (array_key_exists($pluginIdentifier, $required)) {
                $dependentTemplates[] = [
                    'identifier' => $template['identifier'],
                    'name' => $template['name'],
                    'version' => $template['version'],
                    'type' => $template['type'],
                    'status' => $template['status'],
                    'required_version' => $required[$pluginIdentifier],
                ];
            }
        }

        return $dependentTemplates;
    }

    /**
     * 모든 설치된 템플릿의 업데이트를 확인합니다.
     *
     * @return array 업데이트 확인 결과 (updated_count, details)
     *
     * @throws ValidationException 확인 실패 시
     */
    public function checkForUpdates(): array
    {
        HookManager::doAction('core.templates.before_check_updates');

        try {
            $this->templateManager->loadTemplates();
            $result = $this->templateManager->checkAllTemplatesForUpdates();

            HookManager::doAction('core.templates.after_check_updates', $result);

            return $result;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'templates' => [__('templates.check_updates_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 지정된 템플릿의 버전을 업데이트합니다.
     *
     * @param  string  $templateName  업데이트할 템플릿 identifier
     * @param  string  $layoutStrategy  레이아웃 전략 ('overwrite' 또는 'keep')
     * @param  bool  $force  코어 버전 비호환 강제 우회 (위험 — 사용자 명시 필요)
     * @param  PackageIntegrityOptions|null  $integrity  패키지 무결성 선택(미서명 계속·서명 파일 경로, 7.2.0) — null 이면 미서명은 409
     * @param  string|null  $sourceOverride  업데이트 소스 (bundled|github — null 이면 자동, 터미널 --source 와 같다)
     * @param  string|null  $zipPath  수동 ZIP 절대 경로 (대기 폴더 안 — 터미널 --zip 과 같다)
     * @return array 업데이트 결과 (identifier, from_version, to_version 등)
     *
     * @throws ValidationException 업데이트 실패 시 ({@see ExtensionUpdateRequestFailedException} — 실패 뒤 상태·경고·재실행 명령 포함)
     * @throws PackageIntegrityException 받은 패키지의 서명 검증이 업데이트를 멈췄을 때
     */
    public function performVersionUpdate(string $templateName, string $layoutStrategy = 'overwrite', bool $force = false, ?PackageIntegrityOptions $integrity = null, ?string $sourceOverride = null, ?string $zipPath = null): array
    {
        // 직전 훅은 Manager 가 발화한다 — CLI·어드민 UI 공통 단일 발화(공개 #138 후속, Service 중복 발화 제거)

        try {
            $this->templateManager->loadTemplates();
            $result = $this->templateManager->updateTemplate($templateName, $force, null, $layoutStrategy, $sourceOverride, $zipPath, $integrity);

            $templateInfo = $this->templateManager->getTemplateInfo($templateName);

            // after_version_update 훅은 TemplateManager 가 정규 시그니처로 이미 발화 — CLI·어드민 UI 공통 단일 발화(공개 #138)
            // (Service 중복 발화 제거 — listener 2회 실행으로 인한 activity log 중복 차단)

            return array_merge($result, [
                'template_info' => $templateInfo,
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
                'template_name',
                __('templates.errors.update_failed', ['template' => $templateName, 'error' => $rawError]),
                ExtensionUpdateReport::failureFields($e, 'template', $templateName, ['source' => $sourceOverride]),
            );
        }
    }

    /**
     * 지정된 템플릿의 수정된 레이아웃을 확인합니다.
     *
     * @param  string  $templateName  확인할 템플릿 identifier
     * @return array{has_modified_layouts: bool, modified_count: int, modified_layouts: array}
     *
     * @throws ValidationException 확인 실패 시
     */
    public function checkModifiedLayouts(string $templateName): array
    {
        try {
            $this->templateManager->loadTemplates();

            return $this->templateManager->hasModifiedLayouts($templateName);
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'template_name' => [__('templates.check_modified_layouts_failed', ['error' => SafeExceptionMessage::for($e)])],
            ]);
        }
    }

    /**
     * 템플릿의 변경 내역(changelog)을 조회합니다.
     *
     * source가 'github'이면 GitHub에서 원격 CHANGELOG.md를 가져와 파싱합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string|null  $source  소스 ('active', 'bundled', 'github')
     * @param  string|null  $fromVersion  시작 버전 (초과)
     * @param  string|null  $toVersion  끝 버전 (이하)
     * @return array 변경 내역 배열
     */
    public function getTemplateChangelog(string $identifier, ?string $source = null, ?string $fromVersion = null, ?string $toVersion = null): array
    {
        // GitHub 소스: 원격에서 CHANGELOG.md를 가져옴
        if ($source === 'github') {
            return $this->fetchRemoteChangelog($identifier, $fromVersion, $toVersion);
        }

        $basePath = base_path('templates');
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
     * @param  string  $identifier  템플릿 식별자
     * @param  string|null  $fromVersion  시작 버전 (초과)
     * @param  string|null  $toVersion  끝 버전 (이하)
     * @return array 변경 내역 배열
     */
    private function fetchRemoteChangelog(string $identifier, ?string $fromVersion = null, ?string $toVersion = null): array
    {
        $template = $this->templateManager->getTemplate($identifier);

        if (! $template) {
            return [];
        }

        $githubUrl = $template['github_url'] ?? null;

        if (empty($githubUrl)) {
            return $this->getTemplateChangelog($identifier, 'bundled', $fromVersion, $toVersion);
        }

        try {
            [$owner, $repo] = GithubHelper::parseUrl($githubUrl);
        } catch (\RuntimeException $e) {
            return $this->getTemplateChangelog($identifier, 'bundled', $fromVersion, $toVersion);
        }

        $ref = $toVersion ?? 'main';
        $content = GithubHelper::fetchRawFile($owner, $repo, $ref, 'CHANGELOG.md');

        if ($content === null) {
            return $this->getTemplateChangelog($identifier, 'bundled', $fromVersion, $toVersion);
        }

        if ($fromVersion !== null && $toVersion !== null) {
            return ChangelogParser::getVersionRangeFromString($content, $fromVersion, $toVersion);
        }

        return ChangelogParser::parseFromString($content);
    }
}
