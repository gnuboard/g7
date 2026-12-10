<?php

namespace Tests\Feature\Support;

use App\Extension\Helpers\ExtensionOperationLock;
use App\Services\SettingsService;
use App\Support\ConfigCacheHelper;
use App\Support\LayoutMarkup\CompileContext;
use App\Support\LayoutMarkup\LayoutLinter;
use App\Support\RouteCacheHelper;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 반복 작업 합치기 회귀 테스트
 *
 * 라우트·config 캐시 굽기는 일회용 앱을 부팅하고 그 앱은 회수되지 않고 쌓인다(회차마다 약 12MB). 굽기 합치기 장치
 * (`deferRebuilds`)는 이미 있었지만 확장 생명주기에는 적용되지 않아, 토글 한 번에 작업 본체·이벤트 리스너·오토로드 갱신이 각자
 * 굽기를 요청했다. 이제 작업 잠금을 쥔 동안의 요청을 모아 잠금을 풀기 직전에 한 번씩만 굽는다.
 *
 * 시험 환경의 `rebuild()` 는 굽지 않고 `X:clear` 만 부른다 — 그 호출 횟수가 굽기 횟수와 같다.
 */
class CacheBakeCoalescingTest extends TestCase
{
    /**
     * 확장 작업 잠금 안의 여러 굽기 요청은 해제 때 각 1회로 합쳐진다.
     *
     * @scenario case=lock_scope_bakes_once_each
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function rebuild_requests_inside_one_extension_operation_bake_once_each(): void
    {
        Artisan::spy();

        $lock = ExtensionOperationLock::acquire('module', 'acme-coalesce', 'activate');

        // 작업 본체 · 이벤트 리스너 · 오토로드 갱신이 각자 요청하던 형태
        RouteCacheHelper::rebuild();
        ConfigCacheHelper::rebuild();
        RouteCacheHelper::rebuild();
        ConfigCacheHelper::rebuild();
        RouteCacheHelper::rebuild();

        Artisan::shouldNotHaveReceived('call', ['route:clear']);
        Artisan::shouldNotHaveReceived('call', ['config:clear']);

        $lock->release();

        Artisan::shouldHaveReceived('call')->with('route:clear')->once();
        Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    }

    /**
     * 모아 둔 굽기는 작업 잠금을 **풀기 전에** 실행된다 — 굽는 순간 그 잠금은 아직 잡혀 있어야 한다.
     *
     * 잠금을 먼저 풀면 그 사이 다른 요청이 같은 확장 작업을 시작해, 반쯤 바뀐 상태를 굽거나 이 굽기와 겹친다(계획 R4).
     * 위 시험은 해제 뒤 횟수만 세므로 굽기를 해제 뒤로 옮겨도 통과한다 — 굽는 순간의 잠금 상태를 따로 잰다.
     *
     * @scenario case=lock_scope_bakes_before_releasing_the_lock
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function deferred_bakes_run_while_the_operation_lock_is_still_held(): void
    {
        $heldAtBake = [];
        Artisan::shouldReceive('call')->andReturnUsing(static function (string $command) use (&$heldAtBake): int {
            $heldAtBake[$command] = ExtensionOperationLock::isFree('module', 'acme-inside-lock');

            return 0;
        });

        $lock = ExtensionOperationLock::acquire('module', 'acme-inside-lock', 'activate');
        RouteCacheHelper::rebuild();
        ConfigCacheHelper::rebuild();
        $lock->release();

        $this->assertSame(
            ['config:clear' => false, 'route:clear' => false],
            $heldAtBake,
            '모아 둔 굽기가 잠금을 푼 뒤에 돌았다(또는 굽지 않았다) — 다른 요청이 같은 작업을 시작해 반쯤 바뀐 상태를 굽는다.'
        );
        $this->assertTrue(ExtensionOperationLock::isFree('module', 'acme-inside-lock'), '굽기 뒤 잠금이 풀리지 않았다.');
    }

    /**
     * 합류 핸들은 가장 바깥 핸들이 풀릴 때만 굽는다.
     *
     * @scenario case=nested_lock_bakes_at_outermost
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function nested_operation_handles_bake_only_when_the_outermost_releases(): void
    {
        Artisan::spy();

        $outer = ExtensionOperationLock::acquire('plugin', 'acme-nested', 'install');
        $inner = ExtensionOperationLock::acquire('plugin', 'acme-nested', 'install');

        RouteCacheHelper::rebuild();
        $inner->release();

        Artisan::shouldNotHaveReceived('call', ['route:clear']);

        RouteCacheHelper::rebuild();
        $outer->release();

        Artisan::shouldHaveReceived('call')->with('route:clear')->once();
    }

    /**
     * 코어 업데이트 잠금은 단계별 굽기를 미루지 않는다.
     *
     * @scenario case=core_lock_keeps_ordered_bakes
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function core_update_lock_does_not_defer_its_ordered_bakes(): void
    {
        Artisan::spy();

        $lock = ExtensionOperationLock::acquireCore();
        RouteCacheHelper::rebuild();

        // 코어 업데이트는 단계마다 굽는 순서가 계약이다 — 즉시 실행돼야 한다
        Artisan::shouldHaveReceived('call')->with('route:clear')->once();

        $lock->release();
        Artisan::shouldHaveReceived('call')->with('route:clear')->once();
    }

    /**
     * 캐시 비우기·시스템 최적화는 캐시마다 최대 1회 굽는다.
     *
     * @scenario case=settings_clear_and_optimize_bake_once_each
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function clear_cache_and_optimize_system_bake_each_cache_at_most_once(): void
    {
        Artisan::spy();

        app(SettingsService::class)->clearCache();
        Artisan::shouldHaveReceived('call')->with('route:clear')->once();
        Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    }

    /**
     * 시스템 최적화는 캐시마다 최대 1회 굽는다.
     *
     * @scenario case=settings_clear_and_optimize_bake_once_each
     *
     * @effects bootstrap_cache_bakes_coalesced_per_operation
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function optimize_system_bakes_each_cache_at_most_once(): void
    {
        Artisan::spy();

        app(SettingsService::class)->optimizeSystem();
        Artisan::shouldHaveReceived('call')->with('route:clear')->once();
        Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    }

    /**
     * 린터는 문서당 컴포넌트 트리를 한 번만 훑는다.
     *
     * @scenario case=linter_walks_once_per_document
     *
     * @effects linter_shares_one_node_walk_per_document
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function linter_walks_the_component_tree_once_per_document(): void
    {
        $linter = new LayoutLinter;
        $walks = new \ReflectionProperty(LayoutLinter::class, 'nodeWalks');

        $document = [
            'layout_name' => 'coalesce_probe',
            'components' => [
                ['type' => 'basic', 'name' => 'Div', 'responsive' => ['mobile' => ['props' => ['className' => 'p-2']]], 'children' => [
                    ['type' => 'basic', 'name' => 'Span', 'text' => 'a'],
                    ['type' => 'basic', 'name' => 'Button', 'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'x' => 1]]]],
                ]],
            ],
        ];

        $linter->lint($document, 'layout', new CompileContext(scriptSrcAllowlist: []), null);
        $this->assertSame(1, $walks->getValue($linter), '규칙마다 전체 트리를 다시 훑었다 — 번들 228개 기준 방문 374,769 회(1회는 41,641 회).');

        $linter->lint($document, 'layout', new CompileContext(scriptSrcAllowlist: []), null);
        $this->assertSame(2, $walks->getValue($linter), '다음 문서가 이전 문서의 노드 목록을 재사용했다.');
    }
}
