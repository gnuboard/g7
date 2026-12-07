<?php

namespace Modules\Sirsoft\Page\Tests\Feature\User;

require_once __DIR__.'/../../FeatureTestCase.php';
require_once __DIR__.'/../../Concerns/RegistersPlacementPosition.php';

use App\Extension\Helpers\LayoutFragmentSourceHelper;
use App\Extension\HookManager;
use Modules\Sirsoft\Page\Listeners\PlacementOutputListener;
use Modules\Sirsoft\Page\Module;
use Modules\Sirsoft\Page\Support\Placements\PlacementFragment;
use Modules\Sirsoft\Page\Support\Placements\PlacementPositionDefinition;
use Modules\Sirsoft\Page\Tests\Concerns\RegistersPlacementPosition;
use Modules\Sirsoft\Page\Tests\FeatureTestCase;

/**
 * 등록된 자리의 출력 채우기 — 다른 확장이 더한 자리의 확장점을 내장 조각과 같은 출력으로 채운다(매니페스트 page-placement-output.yaml).
 */
class PlacementOutputListenerTest extends FeatureTestCase
{
    use RegistersPlacementPosition;

    /**
     * 확장점 하나를 가진 레이아웃을 만듭니다.
     *
     * @param  array<int, array<string, mixed>>  $points  확장점 노드 목록
     * @return array<string, mixed> 레이아웃
     */
    private function layoutWith(array $points): array
    {
        return [
            'layout_name' => 'acme_event',
            'data_sources' => [['id' => 'acmeEvents', 'type' => 'api', 'endpoint' => '/api/acme/events']],
            'components' => [['id' => 'acme_root', 'type' => 'basic', 'name' => 'Div', 'children' => $points]],
        ];
    }

    /**
     * 확장점 노드를 만듭니다.
     *
     * @param  string  $name  확장점 이름
     * @param  array<string, mixed>  $extra  덧붙일 키
     * @return array<string, mixed> 노드
     */
    private function point(string $name, array $extra = []): array
    {
        return ['id' => $name.'_slot', 'type' => 'extension_point', 'name' => $name, 'default' => [], 'children' => [], ...$extra];
    }

    /**
     * 노드 트리에서 그 이름의 컴포넌트 수를 셉니다.
     *
     * @param  mixed  $nodes  노드 목록
     * @param  string  $name  컴포넌트 이름
     * @return int 개수
     */
    private function countComponents(mixed $nodes, string $name): int
    {
        $count = 0;
        foreach (is_array($nodes) ? $nodes : [] as $node) {
            if (! is_array($node)) {
                continue;
            }
            $count += ($node['name'] ?? null) === $name ? 1 : 0;
            $count += $this->countComponents($node['children'] ?? null, $name);
            $count += $this->countComponents($node['default'] ?? null, $name);
        }

        return $count;
    }

    /**
     * 다른 확장이 등록한 자리 이름의 확장점은 내장 조각과 같은 출력으로 채워지고, 데이터 소스는 그 자리 키로 묻는다.
     *
     * @scenario case=registered_third_party_slot_is_filled_like_the_builtin_fragment
     *
     * @effects third_party_slot_filled_like_builtin, third_party_data_source_uses_position_key
     *
     * @return void 반환값 없음
     */
    public function test_registered_third_party_slot_is_filled_like_the_builtin_fragment(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => ['ko' => '이벤트 본문']]);

        $filled = app(PlacementOutputListener::class)->fill($this->layoutWith([$this->point('acme_event_content')]), 0);

        $slot = $filled['components'][0]['children'][0];
        $this->assertNotEmpty($slot['children']);
        $this->assertSame('pagePlacements_acme_event_content_list', $slot['children'][0]['id']);

        // 내장 조각에서 자리 키와 데이터 소스 id 두 문자열만 바꾼 것과 같다
        $builtin = LayoutFragmentSourceHelper::read(dirname(__DIR__, 3).'/resources/extensions/home_content_top.json');
        $expected = json_decode(strtr(json_encode($builtin['components'], JSON_UNESCAPED_UNICODE), [
            'pagePlacementsTop' => 'pagePlacements_acme_event_content',
            'home_content_top' => 'acme_event_content',
        ]), true);
        $strip = function (array $nodes) use (&$strip): array {
            return array_map(function ($node) use (&$strip) {
                if (! is_array($node)) {
                    return $node;
                }
                // 안쪽 본문 확장점은 코어가 채우며 children 을 만든다 — 구조 비교에서는 뺀다
                if (($node['type'] ?? '') === 'extension_point') {
                    unset($node['children']);
                }
                foreach (['children', 'default'] as $key) {
                    if (isset($node[$key]) && is_array($node[$key])) {
                        $node[$key] = $strip($node[$key]);
                    }
                }

                return $node;
            }, $nodes);
        };
        $this->assertEquals($strip($expected), $strip($slot['children']));

        // 안쪽 본문 확장점이 채워져 있다(주입이 없으면 기본값 = 틀 없이 걸러 낸 본문)
        $this->assertGreaterThanOrEqual(2, $this->countComponents($slot['children'], PlacementFragment::SECTION_COMPONENT));

        $sources = array_column($filled['data_sources'], null, 'id');
        $this->assertArrayHasKey('acmeEvents', $sources);
        $this->assertArrayHasKey('pagePlacements_acme_event_content', $sources);
        $this->assertSame('/api/modules/sirsoft-page/placements', $sources['pagePlacements_acme_event_content']['endpoint']);
        $this->assertSame(['position' => 'acme_event_content'], $sources['pagePlacements_acme_event_content']['params']);
        $this->assertSame(PlacementFragment::LABEL_KEY, $sources['pagePlacements_acme_event_content']['label_key']);
    }

    /**
     * 두 내장 조각 파일은 자리 키와 데이터 소스 id 말고는 같다 — 한쪽만 고치면 자리마다 출력이 달라진다.
     *
     * @scenario case=builtin_fragments_differ_only_by_position_key_and_data_source_id
     *
     * @effects builtin_fragments_differ_only_by_key_and_source
     *
     * @return void 반환값 없음
     */
    public function test_builtin_fragments_differ_only_by_position_key_and_data_source_id(): void
    {
        $base = dirname(__DIR__, 3).'/resources/extensions/';
        $top = LayoutFragmentSourceHelper::read($base.'home_content_top.json');
        $bottom = LayoutFragmentSourceHelper::read($base.'home_content_bottom.json');
        $normalize = function (array $fragment, array $replace): array {
            unset($fragment['comment']);
            $json = strtr(json_encode($fragment, JSON_UNESCAPED_UNICODE), $replace);
            $decoded = json_decode($json, true);
            array_walk_recursive($decoded, function (&$value, $key) {
                if ($key === 'comment') {
                    $value = '';
                }
            });

            return $decoded;
        };

        $this->assertSame('home_content_top', $top['extension_point']);
        $this->assertSame('home_content_bottom', $bottom['extension_point']);
        $this->assertEquals(
            $normalize($top, ['pagePlacementsTop' => 'ID', 'home_content_top' => 'KEY']),
            $normalize($bottom, ['pagePlacementsBottom' => 'ID', 'home_content_bottom' => 'KEY']),
        );

        $generated = PlacementFragment::for(new PlacementPositionDefinition('home_content_bottom', 'x'));
        $this->assertSame('pagePlacements_home_content_bottom', $generated['data_sources'][0]['id']);
    }

    /**
     * 등록되지 않은 이름의 확장점, 이미 본문 틀이 든 자리, 편집기 모드 노드는 채우지 않는다.
     *
     * @scenario case=slot_is_left_alone_when_unregistered_already_filled_or_in_editor_mode
     *
     * @effects unregistered_slot_not_filled, slot_not_filled_twice, editor_mode_slot_not_filled
     *
     * @return void 반환값 없음
     */
    public function test_slot_is_left_alone_when_unregistered_already_filled_or_in_editor_mode(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => 'acme.event']);
        $existing = ['id' => 'own_section', 'type' => 'composite', 'name' => PlacementFragment::SECTION_COMPONENT, 'props' => ['slug' => 'about']];
        $layout = $this->layoutWith([
            $this->point('acme_other_slot'),
            $this->point('acme_event_content', ['children' => [['id' => 'wrap', 'type' => 'basic', 'name' => 'Div', 'children' => [$existing]]]]),
            $this->point('acme_event_content', ['id' => 'editor_slot', '__source' => ['kind' => 'layout']]),
        ]);

        $listener = app(PlacementOutputListener::class);
        $filled = $listener->fill($layout, 0);

        $this->assertSame($layout, $filled);

        // 이미 채운 결과를 다시 넣어도 두 번 채우지 않는다
        $once = $listener->fill($this->layoutWith([$this->point('acme_event_content')]), 0);
        $this->assertSame($once, $listener->fill($once, 0));

        // 자리를 더한 확장을 끄면(등록이 빠지면) 채우지 않는다
        $this->unregisterPlacementPositions();
        $plain = $this->layoutWith([$this->point('acme_event_content')]);
        $this->assertSame($plain, app(PlacementOutputListener::class)->fill($plain, 0));
    }

    /**
     * 같은 자리가 한 화면에 둘이면 둘 다 채우되 데이터 소스는 한 번만 붙이고, 같은 id 의 데이터 소스가 이미 있으면 채우지 않는다.
     *
     * @scenario case=data_source_is_added_once_and_conflicts_block_the_fill
     *
     * @effects data_source_added_once_per_position, conflicting_data_source_blocks_fill
     *
     * @return void 반환값 없음
     */
    public function test_data_source_is_added_once_and_conflicts_block_the_fill(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => 'acme.event']);
        $listener = app(PlacementOutputListener::class);

        $twice = $listener->fill($this->layoutWith([$this->point('acme_event_content'), $this->point('acme_event_content', ['id' => 'second_slot'])]), 0);
        $this->assertNotEmpty($twice['components'][0]['children'][0]['children']);
        $this->assertNotEmpty($twice['components'][0]['children'][1]['children']);
        $this->assertCount(1, array_filter($twice['data_sources'], fn (array $source) => $source['id'] === 'pagePlacements_acme_event_content'));

        $conflict = $this->layoutWith([$this->point('acme_event_content')]);
        $conflict['data_sources'][] = ['id' => 'pagePlacements_acme_event_content', 'type' => 'api', 'endpoint' => '/api/acme/other'];
        $this->assertSame($conflict, $listener->fill($conflict, 0));
    }

    /**
     * 채우기는 이 모듈의 훅 리스너로만 돈다 — 모듈이 꺼지면 리스너가 등록되지 않아 자리는 빈다.
     *
     * @scenario case=fill_is_declared_as_a_module_hook_listener_on_after_apply
     *
     * @effects fill_runs_only_as_module_listener
     *
     * @return void 반환값 없음
     */
    public function test_fill_is_declared_as_a_module_hook_listener_on_after_apply(): void
    {
        $this->assertContains(PlacementOutputListener::class, (new Module)->getHookListeners());
        $this->assertSame(
            ['core.layout_extension.after_apply' => ['method' => 'fill', 'type' => 'filter', 'priority' => 50]],
            PlacementOutputListener::getSubscribedHooks()
        );

        // 실제 거동 — 모듈이 꺼진 상태(이 훅에 모듈 리스너가 없음)에서는 등록된 자리여도 채우지 않고,
        // 리스너가 붙은 상태에서만 채운다. 훅의 원래 등록은 끝나면 그대로 되돌린다.
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => 'acme.event']);
        $hook = 'core.layout_extension.after_apply';
        $original = HookManager::getFilters()[$hook] ?? [];
        $layout = $this->layoutWith([$this->point('acme_event_content')]);

        try {
            HookManager::clearFilter($hook);
            $this->assertSame($layout, HookManager::applyFilters($hook, $layout, 0), '모듈이 꺼지면 자리는 빈다');

            HookManager::addFilter($hook, [app(PlacementOutputListener::class), 'fill'], 50);
            $filled = HookManager::applyFilters($hook, $layout, 0);
            $this->assertNotSame($layout, $filled, '모듈이 켜져 리스너가 붙으면 자리를 채운다');
            $this->assertGreaterThan(0, $this->countComponents($filled['components'], PlacementFragment::SECTION_COMPONENT));
            $this->assertEquals(app(PlacementOutputListener::class)->fill($layout, 0), $filled, '훅 경로의 출력은 리스너를 직접 부른 출력과 같다');
        } finally {
            HookManager::clearFilter($hook);
            foreach ($original as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    HookManager::addFilter($hook, $callback, (int) $priority);
                }
            }
        }
    }
}
