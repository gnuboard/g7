<?php

namespace App\Services\TemplateCompat;

use App\Enums\LayoutMarkupLintCode;
use App\Extension\CoreVersionChecker;
use App\Extension\ExtensionManager;
use App\Extension\TemplateManager;
use App\Models\FieldDefinition;
use App\Services\LayoutMarkupService;
use App\Services\RequiredFieldsChecker;
use App\Support\LayoutCompat\LegacyContractShim;
use App\Support\LayoutMarkup\CompileContext;
use App\Support\LayoutMarkup\ComponentRegistry;
use App\Support\LayoutMarkup\LayoutLinter;
use App\Support\LayoutMarkup\MarkupCompileContextResolver;
use App\Support\ScreenUrl;
use App\Support\SiteUrl;
use App\Support\TemplateCompat\ActiveTemplateRoutes;
use App\Support\TemplateCompat\ApiPathMatcher;
use App\Support\TemplateCompat\CompatCatalog;
use App\Support\TemplateCompat\DeprecatedLayoutSyntax;
use App\Support\TemplateCompat\LayoutCompatIndex;
use App\Support\TemplateCompat\ScreenRouteContract;
use App\Support\TemplateCompat\TemplateSlotContract;
use Composer\Semver\VersionParser;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * 사이트 템플릿이 **지금 설치된** 코어·확장과 맞는지 점검합니다 (공개 #166).
 *
 * 기본 템플릿을 복사해 만든 템플릿은 코어·확장이 새로 기대는 자리·컴포넌트·화면이 없어도 오류 없이 그 기능만 빠진다. 설치 검증도
 * `g7_version` 하한만 보므로 운영자는 업데이트 뒤 화면을 보고서야 안다. 이 점검은 그 빠진 것을 화면 기준 증상과 고칠 곳으로 모은다.
 *
 * 명령(`template:check-compat`)과 관리자 API 가 같은 결과를 쓴다. 읽기 전용이다 — DB·파일을 바꾸지 않는다.
 */
class TemplateCompatibilityService
{
    public const LEVEL_ERROR = 'error';

    public const LEVEL_WARNING = 'warning';

    public const LEVEL_NOTICE = 'notice';

    public const LEVEL_REVIEW = 'review';

    /** 수준 — 무거운 것부터 */
    public const LEVELS = [self::LEVEL_ERROR, self::LEVEL_WARNING, self::LEVEL_NOTICE, self::LEVEL_REVIEW];

    /** 점검 항목 코드 → 안내 문서 (저장소 기준 경로) */
    public const DOCS = [
        'manifest.color_scheme_default' => 'docs/extension/template-basics.md#다크-모드-방식-featurescolor_scheme',
        'manifest.core_range' => 'docs/extension/template-basics.md',
        'manifest.declaration' => 'docs/extension/template-basics.md',
        'manifest.error_handling' => 'docs/extension/user-template-contract.md#추가-정보-입력-유도',
        'manifest.hard_dependencies' => 'docs/extension/template-basics.md',
        'slot.dropped' => 'docs/extension/layout-extensions.md#템플릿이-열어-두어야-하는-확장점',
        'slot.contract_missing' => 'docs/extension/layout-extensions.md#템플릿이-열어-두어야-하는-확장점',
        'slot.props_missing' => 'docs/extension/layout-extensions.md#템플릿이-열어-두어야-하는-확장점',
        'component.missing' => 'docs/frontend/components.md',
        'component.lint' => 'docs/frontend/layout-json.md',
        'api.missing' => 'docs/upgrade/7.2.x-patches.md',
        'route.missing' => 'docs/extension/user-template-contract.md',
        'login.step_unhandled' => 'docs/upgrade/7.0.x-to-7.1.0.md#사용자-템플릿-sirsoft-basic-을-복사한-템플릿',
        'i18n.missing' => 'docs/frontend/data-binding-i18n.md',
        'override.unconstrained' => 'docs/extension/layout-extensions.md',
        'deprecation.handler' => 'docs/frontend/actions-handlers.md',
        'deprecation.component' => 'docs/frontend/editors.md',
        'deprecation.responsive_prefix' => 'docs/frontend/responsive-layout.md',
    ];

    /** 관리자 템플릿의 자리·화면 계약 문서 — 사용자 템플릿 문서 대신 쓴다 */
    private const ADMIN_DOCS = [
        'slot.dropped' => 'docs/extension/admin-template-contract.md#조각-앵커',
        'slot.contract_missing' => 'docs/extension/admin-template-contract.md#조각-앵커',
        'slot.props_missing' => 'docs/extension/admin-template-contract.md#조각-앵커',
        'login.step_unhandled' => 'docs/upgrade/7.0.x-to-7.1.0.md#관리자-템플릿-sirsoft-admin_basic-을-복사한-템플릿',
    ];

    /** 화면 문제로 이어지는 lint 경고만 쓴다 — 나머지는 레이아웃 작성자용 조언이다 */
    private const LINT_CODES = [
        LayoutMarkupLintCode::UnregisteredHandler,
        LayoutMarkupLintCode::HoistPropNotSupportedByTemplate,
        LayoutMarkupLintCode::ComponentTypeMismatch,
        LayoutMarkupLintCode::ExtensionComponentNotInstalled,
        LayoutMarkupLintCode::ClassMergeBreakpointVariant,
    ];

    /** 로그인 화면 레이아웃 이름 */
    private const LOGIN_LAYOUTS = ['user' => 'auth/login', 'admin' => 'admin_login'];

    /** 로그인 응답의 단계 표지 */
    private const LOGIN_STEPS = ['two_factor_required', 'password_change_required'];

    /** 문서 링크의 저장소 주소 */
    private const DOC_BASE_URL = 'https://github.com/gnuboard/g7/blob/main/';

    /**
     * @param  TemplateCompatSubjectFactory  $subjects  설치된 템플릿에서 점검 대상을 만드는 팩토리
     * @param  LayoutMarkupService  $markup  설치 확장의 컴포넌트 목록
     * @param  ActiveTemplateRoutes  $routes  화면 주소 판정
     * @param  RequiredFieldsChecker  $requiredFields  비어 있는 필수 회원 항목 판정
     */
    public function __construct(
        private readonly TemplateCompatSubjectFactory $subjects,
        private readonly LayoutMarkupService $markup,
        private readonly ActiveTemplateRoutes $routes,
        private readonly RequiredFieldsChecker $requiredFields,
    ) {}

    /**
     * 설치된 템플릿 하나를 점검합니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return array<string, mixed>|null 점검 결과({@see self::inspect()}), 설치되지 않은 식별자면 null
     */
    public function check(string $identifier): ?array
    {
        $subject = $this->subjects->make($identifier);

        return $subject === null ? null : $this->inspect($subject);
    }

    /**
     * 점검 대상을 규칙 전부로 잽니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @return array{template: array{identifier: string, type: string, version: string, g7_version: string, base_core: string|null}, core_version: string, checked_at: string, checked: array{layouts: int, extensions: int}, summary: array<string, int>, items: array<int, array<string, mixed>>} 점검 결과
     */
    public function inspect(TemplateCompatSubject $subject): array
    {
        $index = new LayoutCompatIndex;
        $handlers = (new MarkupCompileContextResolver)->scanTemplateHandlers($subject->identifier);
        $registry = $this->registry($subject);
        $linter = new LayoutLinter($registry);
        $context = new CompileContext(templateHandlers: $handlers);
        $lint = [];
        $loginSteps = [];
        $layoutCount = 0;

        ($subject->eachLayout)(function (string $name, array $content, bool $owned) use ($subject, $index, $linter, $context, $handlers, &$lint, &$loginSteps, &$layoutCount): void {
            $layoutCount++;
            $index->addLayout($name, $content, $owned);
            $this->collectLint($linter, $context, $handlers !== [], $name, $content, $owned, $lint);

            if ($owned && $name === self::LOGIN_LAYOUTS[$subject->type]) {
                $loginSteps = self::unhandledLoginSteps($content);
            }
        });

        [$applicable, $dropped] = $this->classifyFragments($subject, $index);
        foreach ($applicable as $fragment) {
            $index->addFragment($fragment['owner'].':'.$fragment['key'], $fragment['data']);
        }

        $baseCore = self::baseCore((string) ($subject->manifest['g7_version'] ?? ''));
        $items = [
            ...$this->loginItems($subject, $loginSteps),
            ...$this->componentItems($subject, $index, $registry),
            ...$this->apiItems($subject, $index),
            ...$this->manifestItems($subject),
            ...$this->slotItems($subject, $index, $dropped),
            ...$this->routeItems($subject),
            ...$this->translationItems($subject, $index),
            ...$this->deprecationItems($subject, $index, $handlers),
            ...$this->lintItems($subject, $lint),
            ...$this->overrideItems($subject),
        ];
        $items = [...$items, ...$this->catalogItems($subject, $items, $baseCore)];

        // 무거운 수준부터, 같은 수준 안에서는 규칙 순서 그대로(usort 는 안정 정렬)
        $rank = array_flip(self::LEVELS);
        usort($items, static fn (array $a, array $b): int => $rank[$a['level']] <=> $rank[$b['level']]);

        return [
            'template' => [
                'identifier' => $subject->identifier,
                'type' => $subject->type,
                'version' => (string) ($subject->manifest['version'] ?? ''),
                'g7_version' => (string) ($subject->manifest['g7_version'] ?? ''),
                'base_core' => $baseCore,
            ],
            'core_version' => CoreVersionChecker::getCoreVersion(),
            'checked_at' => now()->toIso8601String(),
            'checked' => ['layouts' => $layoutCount, 'extensions' => count($subject->activeExtensions)],
            'summary' => array_merge(array_fill_keys(self::LEVELS, 0), array_count_values(array_column($items, 'level'))),
            'items' => $items,
        ];
    }

    /**
     * 템플릿이 선언한 코어 하한을 구합니다.
     *
     * @param  string  $constraint  `g7_version` 값
     * @return string|null `7.0.0` 모양의 하한, 정할 수 없으면(빈 값·`*`·틀린 형식) null
     */
    public static function baseCore(string $constraint): ?string
    {
        if (trim($constraint) === '') {
            return null;
        }

        try {
            $bound = (new VersionParser)->parseConstraints($constraint)->getLowerBound();
        } catch (\UnexpectedValueException) {
            return null;
        }

        return $bound->isZero() || preg_match('/^(\d+\.\d+\.\d+)/', $bound->getVersion(), $matches) !== 1 ? null : $matches[1];
    }

    /**
     * 템플릿과 설치 확장의 컴포넌트 목록을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @return ComponentRegistry|null 목록, 템플릿에 컴포넌트 목록이 없으면 null
     */
    private function registry(TemplateCompatSubject $subject): ?ComponentRegistry
    {
        $path = $subject->root.'/components.json';

        return is_file($path) ? (new MarkupCompileContextResolver)->registryForManifest($path, $this->markup->installedExtensionManifests()) : null;
    }

    /**
     * 레이아웃 하나의 lint 경고를 (코드, 대상)별로 모읍니다.
     *
     * 핸들러 이름은 템플릿 자신의 화면에서만 본다 — 확장 화면의 핸들러는 그 확장의 책임이고, 템플릿 소스(`src/handlers`)가 없는
     * 배포본은 등록 목록을 알 수 없어 판정하지 않는다.
     *
     * @param  LayoutLinter  $linter  검사기
     * @param  CompileContext  $context  검사 문맥
     * @param  bool  $knowsHandlers  템플릿 핸들러 목록을 아는지
     * @param  string  $name  레이아웃 이름
     * @param  array<string, mixed>  $content  레이아웃 JSON
     * @param  bool  $owned  템플릿 자신의 레이아웃인지
     * @param  array<string, array{code: LayoutMarkupLintCode, params: array<string, string|int>, layouts: array<int, string>}>  $lint  모은 경고 (참조)
     * @return void 반환값 없음
     */
    private function collectLint(LayoutLinter $linter, CompileContext $context, bool $knowsHandlers, string $name, array $content, bool $owned, array &$lint): void
    {
        foreach ($linter->lint($content, 'layout', $context) as $warning) {
            $code = $warning->getCode();
            if (! in_array($code, self::LINT_CODES, true)) {
                continue;
            }

            $params = $warning->getParams();
            if ($code === LayoutMarkupLintCode::UnregisteredHandler
                && (! $owned || ! $knowsHandlers || isset(DeprecatedLayoutSyntax::HANDLERS[$params['handler'] ?? '']))) {
                continue;
            }

            $key = $code->value.'|'.json_encode($params);
            $lint[$key] ??= ['code' => $code, 'params' => $params, 'layouts' => []];
            $lint[$key]['layouts'][] = $name;
        }
    }

    /**
     * 로그인 레이아웃이 처리하지 않는 로그인 단계를 찾습니다.
     *
     * @param  array<string, mixed>  $content  로그인 레이아웃 JSON
     * @return array<int, string> 처리하지 않는 단계 표지 (로그인 액션이 없으면 빈 배열)
     */
    private static function unhandledLoginSteps(array $content): array
    {
        $found = ['login' => false] + array_fill_keys(self::LOGIN_STEPS, false);

        $walk = static function (array $node) use (&$walk, &$found): void {
            $found['login'] = $found['login'] || ($node['handler'] ?? null) === 'login';
            foreach ($node as $key => $value) {
                // 개발자 메모에 단계 이름만 적힌 것은 처리가 아니다
                if ($key === 'comment' || $key === '_comment') {
                    continue;
                }
                if (is_array($value)) {
                    $walk($value);
                } elseif (is_string($value)) {
                    foreach (self::LOGIN_STEPS as $step) {
                        $found[$step] = $found[$step] || str_contains($value, $step);
                    }
                }
            }
        };
        $walk($content);

        return $found['login'] ? array_values(array_filter(self::LOGIN_STEPS, static fn (string $step): bool => ! $found[$step])) : [];
    }

    /**
     * 켜진 확장의 조각을 「이 템플릿에 붙는 것」과 「붙을 자리가 없어 빠지는 것」으로 나눕니다.
     *
     * 다른 종류 템플릿(사용자 ↔ 관리자)을 겨냥한 조각과, 꺼진 확장의 화면을 겨냥한 조각은 이 템플릿의 문제가 아니라 버린다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @return array{0: array<int, array{owner: string, name: string, key: string, data: array<string, mixed>}>, 1: array<string, array{layout: string, slot: string|null, names: array<string, string>, shimmed: bool}>} [붙는 조각, 빠지는 자리 → 확장들]
     */
    private function classifyFragments(TemplateCompatSubject $subject, LayoutCompatIndex $index): array
    {
        $applicable = [];
        $dropped = [];
        $drop = static function (string $key, string $layout, ?string $slot, array $fragment, bool $shimmed) use (&$dropped): void {
            $dropped[$key] ??= ['layout' => $layout, 'slot' => $slot, 'names' => [], 'shimmed' => $shimmed];
            $dropped[$key]['names'][$fragment['owner']] = $fragment['name'];
        };

        foreach ($subject->fragments as $fragment) {
            $data = $fragment['data'];
            $point = $data['extension_point'] ?? null;

            if (is_string($point)) {
                if ($index->hasPoint($point)) {
                    $applicable[] = $fragment;

                    continue;
                }

                $shimmed = $this->isShimmed($point, $index);
                if ($shimmed) {
                    $applicable[] = $fragment;
                }
                $layout = TemplateSlotContract::points($subject->type)[$point] ?? '';
                // 그 화면 자체가 없는 템플릿에는 자리가 없는 것이 당연하다
                if ($shimmed || ($this->expectsPoint($subject, $point, $fragment['key']) && ($layout === '' || $index->layoutsFor($layout) !== []))) {
                    $drop("slot:{$point}", $layout, $point, $fragment, $shimmed);
                }

                continue;
            }

            $target = $data['target_layout'] ?? null;
            if (! is_string($target)) {
                continue;
            }

            $layouts = $index->layoutsFor($target);
            if ($layouts === []) {
                if (self::layoutType($target) === $subject->type && ! self::inactiveExtensionHas($subject, static fn (string $name): bool => $name === $target)) {
                    $drop("slot:{$target}", $target, null, $fragment, false);
                }

                continue;
            }

            $applicable[] = $fragment;
            if ($index->owned($layouts) === []) {
                continue;
            }
            foreach (is_array($data['injections'] ?? null) ? $data['injections'] : [] as $injection) {
                $id = is_array($injection) ? ($injection['target_id'] ?? null) : null;
                if (is_string($id) && $id !== '' && ! $index->hasNodeId($layouts, $id)) {
                    $drop("slot:{$target}#{$id}", $target, $id, $fragment, $this->isShimmed($id, $index));
                }
            }
        }

        return [$applicable, $dropped];
    }

    /**
     * 이 템플릿이 열어야 하는 확장점인지 봅니다.
     *
     * 계약 목록에 없는 이름은 확장 화면 안의 자리이거나 제3자 자리다. 이름에 관리자용이 드러나거나 꺼진 확장이 여는 자리면
     * 이 템플릿의 문제가 아니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  string  $point  확장점 이름
     * @param  string  $fragmentKey  조각 키
     * @return bool 이 템플릿의 자리면 true
     */
    private function expectsPoint(TemplateCompatSubject $subject, string $point, string $fragmentKey): bool
    {
        if (isset(TemplateSlotContract::points($subject->type)[$point])) {
            return true;
        }
        if (isset(TemplateSlotContract::points($subject->type === 'admin' ? 'user' : 'admin')[$point])) {
            return false;
        }
        $forAdmin = preg_match('/admin/i', $point.' '.$fragmentKey) === 1;

        return $forAdmin === ($subject->type === 'admin')
            && ! self::inactiveExtensionHas($subject, static fn (string $name, string $file): bool => str_contains((string) file_get_contents($file), '"'.$point.'"'));
    }

    /**
     * 조각 대상 레이아웃 이름이 어느 종류의 화면인지 이름 규칙으로 봅니다.
     *
     * @param  string  $layout  레이아웃 이름
     * @return string `admin`|`user`
     */
    private static function layoutType(string $layout): string
    {
        return preg_match('/^_?admin(?:_|$)/', $layout) === 1 ? 'admin' : 'user';
    }

    /**
     * 설치돼 있지만 꺼진 확장의 레이아웃 중 조건에 맞는 것이 있는지 봅니다 — 있으면 그 확장을 켤 때 자리가 생긴다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  \Closure(string, string): bool  $matches  (레이아웃 이름, 파일 경로) 를 받는 조건
     * @return bool 있으면 true
     */
    private static function inactiveExtensionHas(TemplateCompatSubject $subject, \Closure $matches): bool
    {
        foreach (['modules', 'plugins'] as $kind) {
            foreach (ExtensionManager::listDirectories(base_path($kind)) as $directory) {
                $layouts = $directory.'/resources/layouts';
                if (str_starts_with(basename($directory), '_') || isset($subject->activeExtensions[basename($directory)]) || ! is_dir($layouts)) {
                    continue;
                }
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($layouts, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    if ($file->isFile() && str_ends_with($file->getFilename(), '.json') && $matches($file->getBasename('.json'), $file->getPathname())) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * 로그인 단계 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  array<int, string>  $steps  처리하지 않는 단계 표지
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function loginItems(TemplateCompatSubject $subject, array $steps): array
    {
        if ($steps === []) {
            return [];
        }

        $variant = count($steps) > 1 ? 'both' : ($steps[0] === 'two_factor_required' ? 'two_factor' : 'password_change');

        return [$this->item($subject, 'login.step_unhandled', self::LEVEL_ERROR, 'login:'.implode(',', $steps), self::location(self::LOGIN_LAYOUTS[$subject->type]), [
            'steps' => implode(' · ', $steps),
        ], 'login_step_unhandled_'.$variant)];
    }

    /**
     * 이 템플릿에 없는 컴포넌트 항목을 만듭니다.
     *
     * 확장 컴포넌트(`식별자.이름`)는 그 확장이 설치됐는지의 문제라 lint 항목이 맡는다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @param  ComponentRegistry|null  $registry  컴포넌트 목록
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function componentItems(TemplateCompatSubject $subject, LayoutCompatIndex $index, ?ComponentRegistry $registry): array
    {
        if ($registry === null) {
            return [];
        }

        $items = [];
        foreach ($index->components() as $component => $places) {
            if (str_contains($component, '.') || str_contains($component, '{{') || $registry->findByName($component) !== null) {
                continue;
            }
            $items[] = $this->item($subject, 'component.missing', self::LEVEL_ERROR, "component:{$component}", self::placesLocation($places, $component), ['component' => $component]);
        }

        return $items;
    }

    /**
     * 서버에 없는 주소를 부르는 항목을 만듭니다.
     *
     * 꺼진 확장의 주소는 화면이 그 확장의 활성 여부로 가르는 것이 보통이라 보지 않는다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function apiItems(TemplateCompatSubject $subject, LayoutCompatIndex $index): array
    {
        $routes = self::apiRoutes();
        $items = [];

        foreach ($index->apiCalls() as $call => $layouts) {
            [$method, $path] = explode(' ', $call, 2);
            $segments = explode('/', trim($path, '/'));
            if (($segments[1] ?? '*') === '*') {
                continue;
            }
            if (in_array($segments[1], ['modules', 'plugins'], true)
                && (($segments[2] ?? '*') === '*' || ! isset($subject->activeExtensions[$segments[2]]))) {
                continue;
            }

            foreach ($routes as $route) {
                if (($method === '*' || in_array($method, $route['methods'], true)) && ApiPathMatcher::matches($path, $route['path'])) {
                    continue 2;
                }
            }

            $label = ($method === '*' ? '' : $method.' ').$path;
            $items[] = $this->item($subject, 'api.missing', self::LEVEL_ERROR, "api:{$label}", ['layout' => $layouts[0], 'node' => null, 'label' => $label], [
                'layouts' => self::joinPlaces($layouts),
                'call' => $label,
            ]);
        }

        return $items;
    }

    /**
     * 지금 등록된 API 라우트를 비교용 모양으로 돌려줍니다.
     *
     * @return array<int, array{methods: array<int, string>, path: string}> 라우트 목록
     */
    private static function apiRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/')) {
                continue;
            }

            $variants = [$uri];
            // 선택 매개변수로 끝나면 그 세그먼트가 없는 주소도 같은 라우트다
            if (preg_match('#^(.+)/\{\w+\?\}$#', $uri, $matches) === 1) {
                $variants[] = $matches[1];
            }
            foreach ($variants as $variant) {
                // 나머지 전부를 받는 매개변수(`.*` 제약)는 여러 세그먼트와 맞는다
                $pattern = (string) preg_replace_callback('/\{(\w+)\??\}/', static fn (array $m): string => str_contains((string) ($route->wheres[$m[1]] ?? ''), '.*')
                    ? ApiPathMatcher::REST
                    : '{'.$m[1].'}', $variant);
                $routes[] = ['methods' => $route->methods(), 'path' => ApiPathMatcher::normalize('/'.$pattern)];
            }
        }

        return $routes;
    }

    /**
     * template.json 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function manifestItems(TemplateCompatSubject $subject): array
    {
        $manifest = $subject->manifest;
        $items = [];

        $range = $manifest['g7_version'] ?? null;
        if (is_string($range) && $range !== '' && ! CoreVersionChecker::isCompatible($range)) {
            $items[] = $this->item($subject, 'manifest.core_range', self::LEVEL_WARNING, 'manifest:g7_version', self::manifestLocation('g7_version'), [
                'range' => $range,
                'core' => CoreVersionChecker::getCoreVersion(),
            ]);
        }

        foreach (TemplateManager::declarationDiagnostics($subject->identifier, $manifest) as $diagnostic) {
            $items[] = $this->item($subject, 'manifest.declaration', self::LEVEL_WARNING, 'manifest:'.$diagnostic['check'], self::manifestLocation($diagnostic['check']), [
                'reason' => $diagnostic['reason'],
            ]);
        }

        if ($subject->type === 'user' && $this->requiresExistingMembers()
            && ! str_contains((string) json_encode($manifest['errorHandling'] ?? null), 'required_fields_pending')) {
            $items[] = $this->item($subject, 'manifest.error_handling', self::LEVEL_WARNING, 'manifest:errorHandling', self::manifestLocation('errorHandling.403'));
        }

        $features = is_array($manifest['features'] ?? null) ? $manifest['features'] : [];
        if (! array_key_exists('color_scheme', $features)) {
            $items[] = $this->item($subject, 'manifest.color_scheme_default', self::LEVEL_NOTICE, 'manifest:features.color_scheme', self::manifestLocation('features.color_scheme'));
        }

        $dependencies = [];
        foreach (['modules', 'plugins'] as $kind) {
            $declared = $manifest['dependencies'][$kind] ?? null;
            array_push($dependencies, ...array_map('strval', array_keys(is_array($declared) ? $declared : [])));
        }
        if ($dependencies !== []) {
            $items[] = $this->item($subject, 'manifest.hard_dependencies', self::LEVEL_NOTICE, 'manifest:dependencies', self::manifestLocation('dependencies'), [
                'count' => count($dependencies),
                'extensions' => implode(', ', $dependencies),
            ]);
        }

        return $items;
    }

    /**
     * 「기존 회원에게도 입력 요구」를 켠 회원 항목이 있는 사이트인지 봅니다.
     *
     * @return bool 하나라도 있으면 true
     */
    private function requiresExistingMembers(): bool
    {
        try {
            return $this->requiredFields->candidates()->contains(static fn (FieldDefinition $definition): bool => (bool) $definition->require_existing_members);
        } catch (\Throwable $e) {
            Log::warning('회원 항목을 읽지 못해 추가 정보 입력 점검을 건너뜁니다', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * 확장 자리(확장점·앵커·속성) 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @param  array<string, array{layout: string, slot: string|null, names: array<string, string>, shimmed: bool}>  $dropped  빠지는 자리
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function slotItems(TemplateCompatSubject $subject, LayoutCompatIndex $index, array $dropped): array
    {
        $points = TemplateSlotContract::points($subject->type);
        $anchors = TemplateSlotContract::anchors($subject->type);
        $items = [];
        $reported = [];

        foreach ($dropped as $key => $slot) {
            $name = $slot['slot'];
            $known = $name !== null && (isset($points[$name]) || isset($anchors[$name]));
            if ($name !== null) {
                $reported[$name] = true;
            }
            $variant = $slot['shimmed'] ? 'slot_dropped_shimmed' : ($name === null ? 'slot_dropped_layout' : null);
            $items[] = $this->item($subject, 'slot.dropped', $slot['shimmed'] ? self::LEVEL_NOTICE : self::LEVEL_WARNING, $key, self::location($slot['layout'], $name), [
                'extensions' => implode(', ', array_unique(array_values($slot['names']))),
                'layout' => $slot['layout'] !== '' ? $slot['layout'] : '-',
                'slot' => $name ?? $slot['layout'],
                'symptom' => __($known ? TemplateSlotContract::symptomKey($subject->type, $name) : 'template_compat.slots.unknown'),
            ], $variant);
        }

        foreach (['point' => $points, 'anchor' => $anchors] as $kind => $slots) {
            foreach ($slots as $slot => $layout) {
                $layouts = $index->layoutsFor($layout);
                $present = $kind === 'point' ? $index->hasPoint($slot) : $index->hasNodeId($layouts, $slot);
                // 그 화면 자체가 없는 템플릿(쇼핑 화면이 없는 템플릿 등)에는 자리가 없는 것이 당연하다
                if ($present || $layouts === [] || isset($reported[$slot]) || $this->isShimmed($slot, $index)) {
                    continue;
                }
                $items[] = $this->item($subject, 'slot.contract_missing', self::LEVEL_NOTICE, $kind === 'point' ? "slot:{$slot}" : "slot:{$layout}#{$slot}", self::location($layout, $slot), [
                    'slot' => $slot,
                    'layout' => $layout,
                    'symptom' => __(TemplateSlotContract::symptomKey($subject->type, $slot)),
                ]);
            }
        }

        return [...$items, ...($subject->type === 'user' ? $this->slotPropItems($subject, $index) : [])];
    }

    /**
     * 확장점은 있는데 계약 속성을 넘기지 않는 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function slotPropItems(TemplateCompatSubject $subject, LayoutCompatIndex $index): array
    {
        $items = [];

        foreach (TemplateSlotContract::USER_PROPS as $point => $props) {
            $placed = $index->pointProps($point);
            foreach ($props as $prop => $layouts) {
                $missing = array_values(array_filter($layouts, static fn (string $layout): bool => isset($placed[$layout]) && ! isset($placed[$layout][$prop])));
                if ($missing === []) {
                    continue;
                }
                $items[] = $this->item($subject, 'slot.props_missing', self::LEVEL_WARNING, "slot:{$point}.{$prop}", self::location($missing[0], $point), [
                    'slot' => $point,
                    'prop' => $prop,
                    'layouts' => self::joinPlaces($missing),
                    'symptom' => __("template_compat.slot_props.{$point}.{$prop}"),
                ]);
            }
        }

        return $items;
    }

    /**
     * 빠진 자리를 코어 호환 처리가 채우고 있는지 봅니다.
     *
     * @param  string  $slot  확장점 이름 또는 앵커 id
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @return bool 채우고 있으면 true
     */
    private function isShimmed(string $slot, LayoutCompatIndex $index): bool
    {
        $host = LegacyContractShim::EXTENSION_POINT_HOSTS[$slot] ?? null;

        return ($host !== null && $index->layoutsFor($host) !== [])
            || array_filter(TemplateSlotContract::SHIMMED_ANCHORS[$slot] ?? [], $index->hasPoint(...)) !== [];
    }

    /**
     * 서버가 만드는 화면 주소 중 템플릿에 화면이 없는 항목을 만듭니다.
     *
     * 주소 필터로 구조를 바꾼 사이트는 바뀐 주소로 본다. 다른 사이트(외부 화면)로 보내는 주소는 이 템플릿의 화면이 아니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function routeItems(TemplateCompatSubject $subject): array
    {
        if ($subject->type !== 'user') {
            return [];
        }

        $missing = [];
        foreach (ScreenRouteContract::SCREENS as $owner => $screens) {
            if ($owner !== ScreenRouteContract::OWNER_CORE && ! isset($subject->activeExtensions[$owner])) {
                continue;
            }
            foreach ($screens as $screen) {
                $path = self::screenPath($screen);
                if ($path === null || $this->routes->hasIn($subject->routes, $path)) {
                    continue;
                }
                $shown = self::shownPath($screen);
                $level = self::LEVEL_WARNING;
                $symptom = $screen['symptom'];
                if (in_array($screen['path'], ScreenRouteContract::SELF_SERVED, true)) {
                    // 주소 필터나 「사용자 화면 URL」을 쓰는 사이트에서는 확장이 단독 화면으로 돌리지 않는다 — 링크가 404 일 수 있다
                    $served = $shown === $screen['path'] && ScreenUrl::userBase() === SiteUrl::base();
                    $level = $served ? self::LEVEL_NOTICE : self::LEVEL_WARNING;
                    $symptom .= $served ? '' : ScreenRouteContract::UNSERVED_SUFFIX;
                }
                $missing[$level.'|'.$symptom][] = $shown;
            }
        }

        $items = [];
        foreach ($missing as $group => $paths) {
            [$level, $symptom] = explode('|', $group, 2);
            $items[] = $this->item($subject, 'route.missing', $level, 'route:'.$paths[0], ['layout' => null, 'node' => null, 'label' => self::joinPlaces($paths)], [
                'screen' => __("template_compat.routes.{$symptom}.name"),
                'paths' => implode(', ', $paths),
                'symptom' => __("template_compat.routes.{$symptom}.symptom"),
            ], $level === self::LEVEL_NOTICE ? 'route_missing_self_served' : null);
        }

        return $items;
    }

    /**
     * 화면 주소에 표본 값을 채워 실제로 열릴 경로를 구합니다.
     *
     * @param  array{key: string|null, path: string, symptom: string}  $screen  화면 항목
     * @return string|null 경로, 다른 사이트로 보내는 주소면 null
     */
    private static function screenPath(array $screen): ?string
    {
        $template = self::withShopBase($screen['path']);
        preg_match_all('/\{(\w+)\}/', $template, $matches);

        $path = $screen['key'] !== null
            ? ScreenUrl::path($screen['key'], $template, array_fill_keys($matches[1], '1'))
            : (string) preg_replace('/\{\w+\}/', '1', $template);

        return preg_match('#^https?://#i', $path) === 1 ? null : $path;
    }

    /**
     * 템플릿에 더할 라우트로 보일 경로를 구합니다 — 주소 필터로 바꾼 사이트면 바뀐 경로다.
     *
     * 자리 값에 표식을 넣어 필터를 거친 뒤 `{이름}` 으로 되돌린다. 질의 문자열은 라우트가 아니라 뗀다.
     *
     * @param  array{key: string|null, path: string, symptom: string}  $screen  화면 항목
     * @return string 라우트 경로 (`/mypage/orders/{order_number}` 모양)
     */
    private static function shownPath(array $screen): string
    {
        $template = self::withShopBase($screen['path']);
        if ($screen['key'] === null) {
            return $template;
        }

        preg_match_all('/\{(\w+)\}/', $template, $matches);
        $marks = [];
        foreach ($matches[1] as $name) {
            $marks[$name] = "__{$name}__";
        }
        $path = ScreenUrl::path($screen['key'], $template, $marks);

        return str_replace(array_values($marks), array_map(static fn (string $name): string => '{'.$name.'}', array_keys($marks)), (string) strtok($path, '?#') ?: '/');
    }

    /**
     * 주소의 상점 접두 자리를 이커머스 모듈 설정 값으로 채웁니다 (주소 없음 설정이면 그 구간을 뺀다).
     *
     * @param  string  $path  화면 주소
     * @return string 채운 주소
     */
    private static function withShopBase(string $path): string
    {
        if (! str_contains($path, '{shop}')) {
            return $path;
        }

        $base = '';
        if (! (bool) g7_module_settings(ScreenRouteContract::SHOP_MODULE, 'basic_info.no_route')) {
            $setting = g7_module_settings(ScreenRouteContract::SHOP_MODULE, 'basic_info.route_path');
            $base = is_string($setting) && trim($setting, '/') !== '' ? trim($setting, '/') : 'shop';
        }

        return (string) preg_replace('#/+#', '/', str_replace('{shop}', $base, $path));
    }

    /**
     * 켜진 확장이 쓰는데 이 템플릿 다국어에 없는 키 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function translationItems(TemplateCompatSubject $subject, LayoutCompatIndex $index): array
    {
        $keys = $index->translationKeys();
        $language = $keys !== [] && $subject->language !== null ? ($subject->language)() : [];
        if ($language === []) {
            return [];
        }

        $missing = [];
        foreach ($keys as $key => $places) {
            $namespace = (string) strtok($key, '.');
            // 편집기 안내 문구(`editor.*`)는 사이트 화면에 나오지 않고, 확장 자기 키(`식별자.…`)는 그 확장의 책임이다
            if ($namespace === 'editor' || str_contains($namespace, '-') || data_get($language, $key) !== null) {
                continue;
            }
            $missing[$key] = $places;
        }
        if ($missing === []) {
            return [];
        }

        $names = array_keys($missing);

        return [$this->item($subject, 'i18n.missing', self::LEVEL_WARNING, 'i18n:'.$names[0], ['layout' => null, 'node' => null, 'label' => self::joinPlaces($names)], [
            'count' => count($names),
            'keys' => implode(', ', array_slice($names, 0, 10)).(count($names) > 10 ? ' …' : ''),
            'places' => self::joinPlaces(array_values(array_unique(array_merge(...array_values($missing))))),
        ])];
    }

    /**
     * 폐지 표기 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  LayoutCompatIndex  $index  레이아웃 색인
     * @param  array<int, string>  $handlers  템플릿이 등록한 핸들러 이름
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function deprecationItems(TemplateCompatSubject $subject, LayoutCompatIndex $index, array $handlers): array
    {
        $items = [];

        foreach ($index->deprecatedHandlers() as $handler => $layouts) {
            // 템플릿이 같은 이름을 스스로 등록했으면 동작한다
            if (in_array($handler, $handlers, true)) {
                continue;
            }
            $items[] = $this->item($subject, 'deprecation.handler', self::LEVEL_WARNING, "handler:{$handler}", self::placesLocation($layouts, $handler), [
                'handler' => $handler,
                'replacement' => DeprecatedLayoutSyntax::HANDLERS[$handler],
            ]);
        }

        $components = $index->components();
        foreach (DeprecatedLayoutSyntax::COMPONENTS as $component => $replacement) {
            if (isset($components[$component])) {
                $items[] = $this->item($subject, 'deprecation.component', self::LEVEL_WARNING, "component:{$component}", self::placesLocation($components[$component], $component), [
                    'component' => $component,
                    'replacement' => $replacement,
                ]);
            }
        }

        $responsive = $index->responsiveLayouts();
        if ($responsive !== []) {
            $items[] = $this->item($subject, 'deprecation.responsive_prefix', self::LEVEL_NOTICE, 'class:responsive_prefix', self::placesLocation($responsive), ['count' => count($responsive)]);
        }

        return $items;
    }

    /**
     * lint 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  array<string, array{code: LayoutMarkupLintCode, params: array<string, string|int>, layouts: array<int, string>}>  $lint  모은 경고
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function lintItems(TemplateCompatSubject $subject, array $lint): array
    {
        $items = [];
        foreach ($lint as $key => $warning) {
            $params = array_map('strval', $warning['params']);
            $name = $params['handler'] ?? $params['component'] ?? $params['name'] ?? null;
            $items[] = $this->item($subject, 'component.lint', self::LEVEL_WARNING, 'lint:'.$key, self::placesLocation($warning['layouts'], $name), $params, 'component_lint_'.$warning['code']->value);
        }

        return $items;
    }

    /**
     * 버전 범위 없이 확장 조각을 대신 그리는 항목을 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function overrideItems(TemplateCompatSubject $subject): array
    {
        $items = [];
        foreach ($subject->overrides as $override) {
            if ($override['constrained'] || ! isset($subject->activeExtensions[$override['target']])) {
                continue;
            }
            $path = "extensions/{$override['target']}/{$override['key']}";
            $items[] = $this->item($subject, 'override.unconstrained', self::LEVEL_NOTICE, "override:{$path}", ['layout' => null, 'node' => null, 'label' => $path], [
                'extension' => $subject->activeExtensions[$override['target']],
            ]);
        }

        return $items;
    }

    /**
     * 자동으로 판별할 수 없는 변경 중 이 템플릿의 코어 하한보다 뒤에 생긴 것을 「확인 필요」로 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  array<int, array<string, mixed>>  $found  자동 점검이 찾은 항목 — 같은 대상은 다시 보이지 않는다
     * @param  string|null  $baseCore  코어 하한 (모르면 null — 전부 보인다)
     * @return array<int, array<string, mixed>> 항목 목록
     */
    private function catalogItems(TemplateCompatSubject $subject, array $found, ?string $baseCore): array
    {
        $subjects = array_flip(array_column($found, 'subject'));
        $items = [];

        foreach (CompatCatalog::items() as $entry) {
            $applies = $entry['applies_to'] === 'both' || $entry['applies_to'] === $subject->type;
            $newer = $baseCore === null || version_compare($baseCore, $entry['since'], '<');
            if (! $applies || ! $newer || array_intersect_key($subjects, array_flip($entry['ledger_keys'])) !== []) {
                continue;
            }
            $items[] = $this->item($subject, 'catalog.'.$entry['slug'], self::LEVEL_REVIEW, $entry['slug'], [
                'layout' => null,
                'node' => null,
                'label' => $entry['where'],
            ], ['since' => $entry['since']], null, $entry['doc']);
        }

        return $items;
    }

    /**
     * 결과 항목 하나를 만듭니다.
     *
     * @param  TemplateCompatSubject  $subject  점검 대상
     * @param  string  $code  항목 코드
     * @param  string  $level  수준
     * @param  string  $target  대상 식별 문자열 (항목 사이 중복 판정용)
     * @param  array{layout: string|null, node: string|null, label: string}|null  $location  위치
     * @param  array<string, string|int>  $params  문구 자리 값
     * @param  string|null  $variant  문구 갈래 (없으면 코드에서 정한다)
     * @param  string|null  $doc  문서 경로 (없으면 코드의 문서)
     * @return array<string, mixed> 항목
     */
    private function item(TemplateCompatSubject $subject, string $code, string $level, string $target, ?array $location, array $params = [], ?string $variant = null, ?string $doc = null): array
    {
        $doc ??= ($subject->type === 'admin' ? self::ADMIN_DOCS[$code] ?? null : null) ?? self::DOCS[$code] ?? null;
        $texts = str_starts_with($code, 'catalog.')
            ? 'template_compat.'.$code
            : 'template_compat.items.'.($variant ?? str_replace('.', '_', $code));

        return [
            'code' => $code,
            'level' => $level,
            'category' => (string) strtok($code, '.'),
            'subject' => $target,
            'location' => $location,
            'title' => __($texts.'.title', $params),
            'message' => __($texts.'.symptom', $params),
            'fix' => __($texts.'.fix', $params),
            'doc' => $doc,
            'doc_label' => $doc !== null ? self::docLabel($doc) : null,
            'doc_url' => $doc !== null ? self::docUrl($doc) : null,
        ];
    }

    /**
     * 문서 표시 이름을 돌려줍니다.
     *
     * @param  string  $doc  문서 경로
     * @return string 이름 (번역이 없으면 파일 이름)
     */
    private static function docLabel(string $doc): string
    {
        $name = basename((string) strtok($doc, '#'), '.md');
        $key = 'template_compat.docs.'.str_replace('.', '_', $name);
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $name;
    }

    /**
     * 문서 주소를 돌려줍니다 (앵커의 한글은 인코딩한다).
     *
     * @param  string  $doc  문서 경로
     * @return string 주소
     */
    private static function docUrl(string $doc): string
    {
        [$path, $anchor] = array_pad(explode('#', $doc, 2), 2, null);

        return self::DOC_BASE_URL.$path.($anchor === null ? '' : '#'.rawurlencode($anchor));
    }

    /**
     * 레이아웃과 자리로 위치를 만듭니다.
     *
     * @param  string|null  $layout  레이아웃 이름
     * @param  string|null  $node  자리 이름
     * @return array{layout: string|null, node: string|null, label: string} 위치
     */
    private static function location(?string $layout, ?string $node = null): array
    {
        $layout = $layout === '' ? null : $layout;

        return ['layout' => $layout, 'node' => $node, 'label' => implode(' · ', array_filter([$layout, $node], static fn (?string $part): bool => $part !== null))];
    }

    /**
     * template.json 항목의 위치를 만듭니다.
     *
     * @param  string  $key  선언 키
     * @return array{layout: null, node: string, label: string} 위치
     */
    private static function manifestLocation(string $key): array
    {
        return ['layout' => null, 'node' => $key, 'label' => 'template.json · '.$key];
    }

    /**
     * 여러 자리를 한 위치로 만듭니다.
     *
     * @param  array<int, string>  $places  자리 목록
     * @param  string|null  $node  대상 이름
     * @return array{layout: string|null, node: string|null, label: string} 위치
     */
    private static function placesLocation(array $places, ?string $node = null): array
    {
        return ['layout' => $places[0] ?? null, 'node' => $node, 'label' => self::joinPlaces($places)];
    }

    /**
     * 자리 목록을 「첫 자리 외 N곳」으로 줄입니다.
     *
     * @param  array<int, string>  $places  자리 목록
     * @return string 줄인 글
     */
    private static function joinPlaces(array $places): string
    {
        return count($places) <= 1
            ? (string) ($places[0] ?? '')
            : __('template_compat.and_more', ['first' => $places[0], 'count' => count($places) - 1]);
    }
}
