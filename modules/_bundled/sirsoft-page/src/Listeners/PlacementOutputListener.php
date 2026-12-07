<?php

namespace Modules\Sirsoft\Page\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Services\LayoutExtensionService;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Page\Services\PlacementPositionRegistry;
use Modules\Sirsoft\Page\Support\Placements\PlacementFragment;
use Modules\Sirsoft\Page\Support\Placements\PlacementPositionDefinition;
use Throwable;

/**
 * 등록된 자리의 출력 채우기 — 다른 확장이 자리 등록 필터로 더한 자리는 페이지 모듈의 조각 파일이 없다. 화면(확장의 레이아웃이든
 * 사용자 템플릿이든)이 그 자리 키와 같은 이름의 확장점을 두면, 레이아웃을 낼 때(`core.layout_extension.after_apply`) 그 자리에
 * 내장 자리와 같은 출력 조각({@see PlacementFragment})을 붙인다. 자리를 더한 확장은 조각을 복사하지 않는다.
 *
 * 이미 페이지 본문 틀이 든 자리(내장 자리, 확장이 자기 조각을 둔 자리)는 건드리지 않는다 — 두 번 채우지 않는다.
 * 편집기 모드(노드마다 출처 메타가 붙은 레이아웃)도 건드리지 않는다 — 붙인 노드가 편집기 저장으로 레이아웃에 섞이지 않게.
 * 페이지 모듈이 꺼지면 이 리스너도 빠져 자리는 비고, 자리를 더한 확장이 꺼지면 자리가 등록되지 않아 붙이지 않는다.
 *
 * 조각 안에는 본문 확장점(`html_content`)이 있다. 이 훅은 코어가 확장점을 다 채운 뒤에 돌므로, 붙이기 전에 조각만 담은
 * 작은 레이아웃을 코어 확장 적용에 한 번 더 태워 그 확장점을 채운다. 그래야 편집기 플러그인의 본문 서식이 내장 자리와 같게 붙는다.
 */
class PlacementOutputListener implements HookListenerInterface
{
    /**
     * 조각의 안쪽 확장점을 채우는 중인지 — 그 안에서 다시 발화한 같은 훅은 지나친다
     */
    private static bool $resolving = false;

    /**
     * 이번 레이아웃에 이미 있던 데이터 소스 id
     *
     * @var array<string, true>
     */
    private array $existingSources = [];

    /**
     * 구독할 훅과 메서드 매핑 반환
     *
     * @return array<string, array<string, mixed>> 훅 이름 => 옵션
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.layout_extension.after_apply' => ['method' => 'fill', 'type' => 'filter', 'priority' => 50],
        ];
    }

    /**
     * 인터페이스 기본 핸들러 (개별 메서드에서 처리)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 레이아웃의 빈 자리에 출력 조각을 붙입니다.
     *
     * @param  array<string, mixed>  $layout  확장이 적용된 레이아웃
     * @param  int  $templateId  템플릿 ID
     * @return array<string, mixed> 출력 조각을 붙인 레이아웃
     */
    public function fill(array $layout, int $templateId = 0): array
    {
        if (self::$resolving) {
            return $layout;
        }

        $original = $layout;
        try {
            $definitions = app(PlacementPositionRegistry::class)->all();
            if ($definitions === []) {
                return $layout;
            }

            $this->existingSources = [];
            foreach (is_array($layout['data_sources'] ?? null) ? $layout['data_sources'] : [] as $source) {
                if (is_array($source) && is_string($source['id'] ?? null)) {
                    $this->existingSources[$source['id']] = true;
                }
            }

            $resolved = [];
            foreach (['components', 'modals'] as $tree) {
                if (isset($layout[$tree]) && is_array($layout[$tree])) {
                    $layout[$tree] = $this->walk($layout[$tree], $definitions, $templateId, $resolved);
                }
            }

            foreach ($resolved as $fragment) {
                if ($fragment === null || ! $fragment['used']) {
                    continue;
                }
                foreach ($fragment['data_sources'] as $source) {
                    if (is_array($source) && is_string($source['id'] ?? null) && ! isset($this->existingSources[$source['id']])) {
                        $layout['data_sources'][] = $source;
                        $this->existingSources[$source['id']] = true;
                    }
                }
                foreach ($fragment['scripts'] as $script) {
                    if (! in_array($script, $layout['scripts'] ?? [], true)) {
                        $layout['scripts'][] = $script;
                    }
                }
                foreach ($fragment['modals'] as $modal) {
                    if (! in_array($modal, $layout['modals'] ?? [], true)) {
                        $layout['modals'][] = $modal;
                    }
                }
            }
        } catch (Throwable $e) {
            // 자리 출력 때문에 화면 전체를 깨지 않는다 — 원래 레이아웃을 그대로 낸다
            Log::warning('페이지 노출 자리 출력 조각을 붙이지 못했습니다', ['layout' => $original['layout_name'] ?? null, 'error' => $e->getMessage()]);

            return $original;
        }

        return $layout;
    }

    /**
     * 노드를 내려가며 자리를 채웁니다.
     *
     * @param  array<int|string, mixed>  $nodes  노드 목록
     * @param  array<string, PlacementPositionDefinition>  $definitions  등록된 자리
     * @param  int  $templateId  템플릿 ID
     * @param  array<string, array<string, mixed>|null>  $resolved  자리 키 => 안쪽 확장점까지 채운 조각(누적)
     * @return array<int|string, mixed> 채운 노드 목록
     */
    private function walk(array $nodes, array $definitions, int $templateId, array &$resolved): array
    {
        foreach ($nodes as &$node) {
            if (! is_array($node)) {
                continue;
            }

            $name = $node['name'] ?? null;
            if (($node['type'] ?? '') === 'extension_point' && is_string($name) && isset($definitions[$name])
                && ! isset($node['__source']) && ! $this->hasSection($node['children'] ?? null)) {
                if (! array_key_exists($name, $resolved)) {
                    $resolved[$name] = $this->resolve($definitions[$name], $templateId);
                }
                if ($resolved[$name] !== null) {
                    $props = is_array($node['props'] ?? null) ? $node['props'] : [];
                    $components = array_map(
                        fn (array $component) => $props === [] ? $component : [...$component, 'extensionPointProps' => $props],
                        $resolved[$name]['components'],
                    );
                    $node['children'] = [...(is_array($node['children'] ?? null) ? $node['children'] : []), ...$components];
                    $resolved[$name]['used'] = true;

                    // 붙인 조각 안쪽은 다시 훑지 않는다 — 조각이 자리 확장점을 품지 않는다
                    continue;
                }
            }

            if (isset($node['children']) && is_array($node['children'])) {
                $node['children'] = $this->walk($node['children'], $definitions, $templateId, $resolved);
            }
        }
        unset($node);

        return $nodes;
    }

    /**
     * 자리의 조각을 만들고 그 안쪽 확장점(본문 표시 자리)을 코어 확장 적용으로 채웁니다.
     *
     * @param  PlacementPositionDefinition  $definition  자리 정의
     * @param  int  $templateId  템플릿 ID
     * @return array{components: array<int, array<string, mixed>>, data_sources: array<int, mixed>, scripts: array<int, mixed>, modals: array<int, mixed>, used: bool}|null 조각 (만들지 못하면 null)
     */
    private function resolve(PlacementPositionDefinition $definition, int $templateId): ?array
    {
        $fragment = PlacementFragment::for($definition);
        if ($fragment === null || $fragment['components'] === []) {
            return null;
        }

        // 같은 id 의 데이터 소스가 이미 레이아웃에 있으면 그 응답을 읽게 되므로 그 자리는 채우지 않는다
        foreach ($fragment['data_sources'] as $source) {
            if (is_string($source['id'] ?? null) && isset($this->existingSources[$source['id']])) {
                Log::warning('페이지 노출 자리를 채우지 않았습니다 — 같은 id 의 데이터 소스가 레이아웃에 있습니다', ['position' => $definition->key, 'data_source' => $source['id']]);

                return null;
            }
        }

        $inner = ['layout_name' => '', 'components' => $fragment['components'], 'data_sources' => $fragment['data_sources']];
        self::$resolving = true;
        try {
            $inner = app(LayoutExtensionService::class)->applyExtensions($inner, $templateId);
        } finally {
            self::$resolving = false;
        }

        return [
            'components' => array_values(array_filter($inner['components'] ?? [], 'is_array')),
            'data_sources' => is_array($inner['data_sources'] ?? null) ? $inner['data_sources'] : $fragment['data_sources'],
            'scripts' => is_array($inner['scripts'] ?? null) ? $inner['scripts'] : [],
            'modals' => is_array($inner['modals'] ?? null) ? $inner['modals'] : [],
            'used' => false,
        ];
    }

    /**
     * 자리 안에 이미 페이지 본문 틀이 있는지 반환합니다 — 안쪽 확장점은 그 자리 몫이라 내려가지 않는다.
     *
     * @param  mixed  $nodes  노드 목록
     * @return bool 있으면 true
     */
    private function hasSection(mixed $nodes): bool
    {
        if (! is_array($nodes)) {
            return false;
        }
        foreach ($nodes as $node) {
            if (! is_array($node) || ($node['type'] ?? '') === 'extension_point') {
                continue;
            }
            if (($node['name'] ?? null) === PlacementFragment::SECTION_COMPONENT || $this->hasSection($node['children'] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
