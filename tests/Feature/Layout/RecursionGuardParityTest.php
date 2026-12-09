<?php

namespace Tests\Feature\Layout;

use App\Enums\ExtensionOwnerType;
use App\Extension\Helpers\ExtensionMenuSyncHelper;
use App\Extension\Helpers\ExtensionRoleSyncHelper;
use App\Extension\HookManager;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Rules\ComponentExists;
use App\Rules\NoExternalUrls;
use App\Rules\NotCircularParent;
use App\Rules\SafeLayoutExpressions;
use App\Rules\ValidSlotStructure;
use App\Rules\WhitelistedEndpoint;
use App\Services\LayoutService;
use App\Services\MenuService;
use App\Services\PermissionService;
use App\Support\LayoutMarkup\LayoutTraversalDepth;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 재귀 보호 비대칭 회귀 테스트
 *
 * 레이아웃 저장 요청의 구조 규칙만 깊이 상한을 갖고 있었고 같은 요청의 형제 규칙은 없었다. DB `parent_id` 재귀는 매 호출마다
 * 다시 조회하므로 저장된 순환이 있으면 진짜 무한 재귀다 — 형제 `PermissionRepository` 는 방문 기록을 쓰는데 같은 일을 하는
 * 서비스·규칙은 쓰지 않았다.
 */
class RecursionGuardParityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 같은 저장 요청에 붙는 형제 규칙 전건.
     *
     * @return array<string, array{0: callable(): ValidationRule}> 규칙 이름 => 규칙 생성 콜백
     */
    public static function siblingRules(): array
    {
        return [
            'NoExternalUrls' => [fn () => new NoExternalUrls],
            'SafeLayoutExpressions' => [fn () => new SafeLayoutExpressions],
            'ComponentExists' => [fn () => (new ComponentExists)->setData(['template_id' => 1])],
            'WhitelistedEndpoint' => [fn () => new WhitelistedEndpoint],
            'ValidSlotStructure' => [fn () => (new ValidSlotStructure)->setData([])],
        ];
    }

    /**
     * 상한보다 한 단계 깊은 레이아웃 — components 의 children 사슬.
     *
     * @param  int  $depth  배열 중첩 깊이
     * @return array<string, mixed> 레이아웃
     */
    private static function deepLayout(int $depth): array
    {
        $node = ['type' => 'basic', 'name' => 'Div', 'props' => ['className' => 'x']];
        // components → [0] → children → [0] … : 컴포넌트 하나당 배열 2단
        for ($i = 0; $i < intdiv($depth, 2); $i++) {
            $node = ['type' => 'basic', 'name' => 'Div', 'children' => [$node]];
        }

        return ['layout_name' => 'deep', 'endpoint' => '/api/x', 'components' => [$node], 'slots' => ['content' => [$node]]];
    }

    /**
     * 같은 저장 요청의 형제 규칙 전건이 공유 깊이 상한을 넘는 입력을 거절한다.
     *
     * @scenario case=sibling_layout_rules_share_depth_limit
     *
     * @effects layout_rule_recursion_depth_shared
     *
     * @param  callable  $make  규칙 생성 콜백
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('siblingRules')]
    public function every_sibling_layout_rule_rejects_input_beyond_the_shared_depth_limit(callable $make): void
    {
        $layout = self::deepLayout(LayoutTraversalDepth::MAX_DEPTH + 10);
        $this->assertTrue(LayoutTraversalDepth::exceeds($layout));

        $messages = [];
        $make()->validate('content', $layout, function (string $message) use (&$messages): void {
            $messages[] = $message;
        });

        $expected = __('validation.layout.max_traversal_depth_exceeded', ['max' => LayoutTraversalDepth::MAX_DEPTH]);
        $this->assertContains($expected, $messages, '같은 저장 요청의 형제 규칙이 깊이 상한 없이 트리 전체를 재귀로 훑었다.');
    }

    /**
     * 공유 상한이 번들 레이아웃을 잘라내지 않는다.
     *
     * @scenario case=depth_limit_spares_bundled_layouts
     *
     * @effects layout_rule_recursion_depth_shared
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function the_shared_limit_leaves_real_layouts_alone(): void
    {
        // 번들 관리자 레이아웃 실측 최대 배열 깊이 27 — 상한이 정상 데이터를 자르지 않는다
        $this->assertFalse(LayoutTraversalDepth::exceeds(self::deepLayout(40)));

        // 읽기만 한다 — 짝 `.json` 은 소스 `.g7.html` 을 굽는 런타임 산출물이고, 상한 판정은 그 컴파일 결과의 깊이를 본다
        $files = glob(base_path('templates/_bundled/sirsoft-admin_basic/layouts/*.json')) ?: [];
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $json = json_decode((string) file_get_contents($file), true);
            if (is_array($json)) {
                $this->assertFalse(LayoutTraversalDepth::exceeds($json), basename($file).' 가 깊이 상한에 걸렸다 — 상한이 정상 레이아웃을 잘라낸다.');
            }
        }
    }

    /**
     * 저장된 권한 순환에서도 권한 트리가 끝난다.
     *
     * @scenario case=permission_tree_parent_cycle_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function permission_tree_terminates_on_a_stored_parent_cycle(): void
    {
        $a = Permission::create(['identifier' => 'i990.cycle.a', 'name' => ['ko' => 'A', 'en' => 'A'], 'type' => 'admin']);
        $b = Permission::create(['identifier' => 'i990.cycle.b', 'name' => ['ko' => 'B', 'en' => 'B'], 'type' => 'admin', 'parent_id' => $a->id]);
        // 저장 검증을 거치지 않은 순환 (A ↔ B) — 직접 기록한다
        DB::table('permissions')->where('id', $a->id)->update(['parent_id' => $b->id]);

        $method = new \ReflectionMethod(PermissionService::class, 'formatPermissionNode');
        $node = $method->invoke(app(PermissionService::class), Permission::with('children.children.children')->find($a->id));

        $this->assertSame($a->id, $node['id']);
        $this->assertSame($b->id, $node['children'][0]['id']);
        $this->assertSame([], $node['children'][0]['children'], '순환을 따라 A 를 다시 내려갔다 — 저장된 순환이 무한 재귀가 된다.');
    }

    /**
     * 순환 메뉴가 저장된 DB 에서도 순환 검사 규칙이 끝난다.
     *
     * @scenario case=circular_parent_rule_cycle_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function circular_parent_rule_terminates_on_an_existing_cycle(): void
    {
        $a = Menu::factory()->create();
        $b = Menu::factory()->create(['parent_id' => $a->id]);
        DB::table('menus')->where('id', $a->id)->update(['parent_id' => $b->id]);

        $rule = new NotCircularParent($a->id);
        $messages = [];
        $rule->validate('parent_id', $b->id, function (string $m) use (&$messages): void {
            $messages[] = $m;
        });

        // 끝나기만 하면 된다 — B 는 A 의 자손이므로 순환으로 거절된다
        $this->assertNotEmpty($messages);
    }

    /**
     * 저장된 메뉴 순환에서도 메뉴 트리가 끝난다.
     *
     * @scenario case=menu_tree_parent_cycle_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function menu_tree_terminates_on_a_stored_parent_cycle(): void
    {
        $a = Menu::factory()->create(['is_active' => true]);
        $b = Menu::factory()->create(['parent_id' => $a->id, 'is_active' => true]);
        DB::table('menus')->where('id', $a->id)->update(['parent_id' => $b->id]);

        $method = new \ReflectionMethod(MenuService::class, 'buildMenuTree');
        $tree = $method->invoke(app(MenuService::class), Menu::find($a->id));

        $this->assertSame($b->id, $tree['children'][0]['id']);
        $this->assertSame([], $tree['children'][0]['children']);
    }

    /**
     * 서로를 상속하는 레이아웃이 저장돼 있어도 상속 캐시 무효화가 끝난다.
     *
     * 무효화는 어느 레이아웃에서나 시작해 「나를 상속하는 레이아웃」을 매번 다시 조회해 내려간다 — A ↔ B 상속 순환이 있으면
     * 방문 기록 없이는 끝나지 않는다(레이아웃 저장 규칙은 순환 상속을 막지만 이미 저장된 행·직접 기록은 거치지 않는다).
     *
     * @scenario case=layout_inheritance_cycle_cache_clear_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function dependent_layout_cache_clear_terminates_on_a_stored_inheritance_cycle(): void
    {
        $template = Template::factory()->create();
        TemplateLayout::factory()->create(['template_id' => $template->id, 'name' => 'i990_cycle_a', 'extends' => 'i990_cycle_b']);
        TemplateLayout::factory()->create(['template_id' => $template->id, 'name' => 'i990_cycle_b', 'extends' => 'i990_cycle_a']);

        $cleared = [];
        HookManager::addAction('core.layout.before_dependent_cache_clear', function (int $templateId, string $name) use (&$cleared): void {
            $cleared[] = $name;
        });

        app(LayoutService::class)->clearDependentLayoutsCache($template->id, 'i990_cycle_a');

        $this->assertSame(['i990_cycle_a', 'i990_cycle_b'], $cleared, '상속 순환을 따라 같은 레이아웃을 다시 무효화했다 — 저장된 순환이 무한 재귀가 된다.');
    }

    /**
     * 확장 메뉴 정리가 저장된 메뉴 순환에서도 하위 트리 수집을 끝낸다.
     *
     * 확장 업데이트·정리 미리보기는 선언에서 빠진 확장 소유 메뉴를 뿌리로 하위 메뉴를 큐로 모은다 — 재귀가 아니라 반복문이라
     * 자기 호출 재귀만 모은 1차 조사에서 빠졌다. 뿌리가 순환 안이면 방문 기록 없이는 같은 메뉴를 끝없이 다시 큐에 넣는다.
     *
     * @scenario case=extension_menu_cleanup_parent_cycle_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function extension_menu_cleanup_subtree_terminates_on_a_stored_parent_cycle(): void
    {
        $owner = ['extension_type' => ExtensionOwnerType::Module, 'extension_identifier' => 'acme-cycle'];
        $a = Menu::factory()->create($owner + ['slug' => 'i990-cycle-menu-a']);
        $b = Menu::factory()->create($owner + ['slug' => 'i990-cycle-menu-b', 'parent_id' => $a->id]);
        DB::table('menus')->where('id', $a->id)->update(['parent_id' => $b->id]);

        $method = new \ReflectionMethod(ExtensionMenuSyncHelper::class, 'partitionMenuSubtree');
        [$owned, $lifted] = $method->invoke(app(ExtensionMenuSyncHelper::class), Menu::find($a->id), ExtensionOwnerType::Module, 'acme-cycle', []);

        $this->assertSame([$a->id, $b->id], array_map(static fn (Menu $m): int => (int) $m->id, $owned), '순환을 따라 같은 메뉴를 다시 모았다 — 저장된 순환이 끝나지 않는 정리가 된다.');
        $this->assertSame([], $lifted);
    }

    /**
     * 확장 권한 정리가 저장된 권한 순환에서도 하위 트리 수집을 끝낸다.
     *
     * @scenario case=extension_permission_cleanup_parent_cycle_terminates
     *
     * @effects stored_parent_cycles_terminate
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function extension_permission_cleanup_subtree_terminates_on_a_stored_parent_cycle(): void
    {
        $owner = ['extension_type' => ExtensionOwnerType::Module, 'extension_identifier' => 'acme-cycle', 'type' => 'admin'];
        $a = Permission::create($owner + ['identifier' => 'acme-cycle.a', 'name' => ['ko' => 'A', 'en' => 'A']]);
        $b = Permission::create($owner + ['identifier' => 'acme-cycle.b', 'name' => ['ko' => 'B', 'en' => 'B'], 'parent_id' => $a->id]);
        DB::table('permissions')->where('id', $a->id)->update(['parent_id' => $b->id]);

        $method = new \ReflectionMethod(ExtensionRoleSyncHelper::class, 'partitionPermissionSubtree');
        [$owned, $lifted] = $method->invoke(app(ExtensionRoleSyncHelper::class), Permission::find($a->id), ExtensionOwnerType::Module, 'acme-cycle', []);

        $this->assertSame([$a->id, $b->id], array_map(static fn (Permission $p): int => (int) $p->id, $owned), '순환을 따라 같은 권한을 다시 모았다 — 저장된 순환이 끝나지 않는 정리가 된다.');
        $this->assertSame([], $lifted);
    }
}
