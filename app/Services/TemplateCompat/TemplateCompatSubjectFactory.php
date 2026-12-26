<?php

namespace App\Services\TemplateCompat;

use App\Contracts\Repositories\LayoutRepositoryInterface;
use App\Contracts\Repositories\TemplateRepositoryInterface;
use App\Enums\LayoutSourceType;
use App\Extension\ExtensionManager;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\Traits\CollectsFragmentSources;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Services\TemplateService;
use App\Support\LocalizedValue;

/**
 * 설치된 템플릿에서 호환성 점검 대상을 만듭니다 (읽기 전용 — DB·파일을 바꾸지 않는다).
 *
 * 템플릿이 켜져 있지 않아도 만든다. 레이아웃 행은 저장소의 흘려 읽기로, 확장 조각은 등록 경로와 같은 소스 읽기
 * ({@see CollectsFragmentSources})로 얻으므로 「등록 단계에서 빠진 조각」도 원본 기준으로 판정할 수 있다.
 */
class TemplateCompatSubjectFactory
{
    use CollectsFragmentSources;

    /**
     * @param  TemplateRepositoryInterface  $templates  템플릿 저장소
     * @param  LayoutRepositoryInterface  $layouts  레이아웃 저장소
     * @param  TemplateService  $templateService  라우트·다국어 병합
     * @param  ModuleManager  $modules  켜진 모듈
     * @param  PluginManager  $plugins  켜진 플러그인
     */
    public function __construct(
        private readonly TemplateRepositoryInterface $templates,
        private readonly LayoutRepositoryInterface $layouts,
        private readonly TemplateService $templateService,
        private readonly ModuleManager $modules,
        private readonly PluginManager $plugins,
    ) {}

    /**
     * 설치된 템플릿의 점검 대상을 만듭니다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @return TemplateCompatSubject|null 설치되지 않은 식별자면 null
     */
    public function make(string $identifier): ?TemplateCompatSubject
    {
        $template = $this->templates->findByIdentifier($identifier);
        $root = base_path('templates/'.$identifier);
        $manifest = $template !== null ? self::readJson($root.'/template.json') : null;

        if ($template === null || $manifest === null) {
            return null;
        }

        return new TemplateCompatSubject(
            identifier: $identifier,
            type: (string) $template->type === 'admin' ? 'admin' : 'user',
            manifest: $manifest,
            root: $root,
            eachLayout: fn (callable $visit) => $this->eachLayout($template, $visit),
            fragments: $this->activeFragments(),
            overrides: $this->overrides($root.'/extensions'),
            routes: $this->routes($identifier, $root),
            activeExtensions: $this->activeExtensions(),
            language: fn (): array => $this->templateService->getLanguageDataWithModules($identifier, (string) config('app.site_locale', config('app.locale')), includeInactive: true)['data'] ?? [],
        );
    }

    /**
     * 템플릿의 레이아웃 행을 하나씩 넘깁니다.
     *
     * 템플릿 소유는 출처가 템플릿이고 출처 식별자가 없는 행이다 — 다른 템플릿의 설정 화면처럼 이 템플릿에 얹힌 행은 제외한다.
     *
     * @param  Template  $template  템플릿
     * @param  callable(string, array<string, mixed>, bool): void  $visit  행마다 부를 함수
     * @return void 반환값 없음
     */
    private function eachLayout(Template $template, callable $visit): void
    {
        $this->layouts->eachWithContent((int) $template->getKey(), function (TemplateLayout $layout) use ($visit): void {
            $content = is_array($layout->content) ? $layout->content : [];
            $owned = ($layout->source_type === null || $layout->source_type === LayoutSourceType::Template) && $layout->source_identifier === null;
            $visit((string) $layout->name, $content, $owned);
        });
    }

    /**
     * 켜진 모듈·플러그인의 조각 정의를 모읍니다.
     *
     * @return array<int, array{owner: string, name: string, key: string, data: array<string, mixed>}> 조각 목록
     */
    private function activeFragments(): array
    {
        $fragments = [];

        foreach ([...array_values($this->modules->getActiveModules()), ...array_values($this->plugins->getActivePlugins())] as $extension) {
            $owner = $extension->getIdentifier();
            foreach ($this->loadFragmentDefinitions($extension->getExtensionsPath(), $extension->getLayoutExtensions(), ['source' => $owner]) as $definition) {
                $fragments[] = ['owner' => $owner, 'name' => self::displayName($extension->getName(), $owner), 'key' => $definition['key'], 'data' => $definition['data']];
            }
        }

        return $fragments;
    }

    /**
     * 템플릿이 대신 그리는 확장 조각(`extensions/{확장}/…`)을 모읍니다.
     *
     * @param  string  $path  오버라이드 디렉토리
     * @return array<int, array{target: string, key: string, constrained: bool}> 오버라이드 목록
     */
    private function overrides(string $path): array
    {
        $overrides = [];

        foreach (is_dir($path) ? ExtensionManager::listDirectories($path) : [] as $directory) {
            foreach ($this->loadFragmentDefinitions($directory, [], ['template' => basename(dirname($path))]) as $definition) {
                $overrides[] = [
                    'target' => basename($directory),
                    'key' => $definition['key'],
                    'constrained' => is_string($definition['data']['version_constraint'] ?? null) && $definition['data']['version_constraint'] !== '',
                ];
            }
        }

        return $overrides;
    }

    /**
     * 템플릿에 실리는 라우트를 돌려줍니다 — 켜진 템플릿은 서빙과 같은 병합, 꺼진 템플릿은 자기 `routes.json`.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $root  템플릿 디렉토리
     * @return array<int, array<string, mixed>> 라우트 목록
     */
    private function routes(string $identifier, string $root): array
    {
        $merged = $this->templateService->getRoutesDataWithModules($identifier);
        $routes = ($merged['success'] ?? false) ? ($merged['data']['routes'] ?? []) : (self::readJson($root.'/routes.json')['routes'] ?? []);

        return array_values(array_filter(is_array($routes) ? $routes : [], 'is_array'));
    }

    /**
     * 켜진 확장의 표시 이름을 돌려줍니다.
     *
     * @return array<string, string> 식별자 → 이름
     */
    private function activeExtensions(): array
    {
        $names = [];
        foreach ([...array_values($this->modules->getActiveModules()), ...array_values($this->plugins->getActivePlugins())] as $extension) {
            $names[$extension->getIdentifier()] = self::displayName($extension->getName(), $extension->getIdentifier());
        }

        return $names;
    }

    /**
     * 다국어 이름에서 지금 언어의 값을 고릅니다.
     *
     * @param  string|array<string, string>  $name  이름
     * @param  string  $fallback  비었을 때 쓸 값
     * @return string 표시 이름
     */
    private static function displayName(string|array $name, string $fallback): string
    {
        $resolved = LocalizedValue::pick($name);

        return $resolved !== null && $resolved !== '' ? $resolved : $fallback;
    }

    /**
     * JSON 파일을 배열로 읽습니다.
     *
     * @param  string  $path  파일 경로
     * @return array<string, mixed>|null 내용, 읽지 못하면 null
     */
    private static function readJson(string $path): ?array
    {
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : null;
    }
}
