<?php

namespace Modules\Sirsoft\Page\Tests\Unit\Services;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\HookManager;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Page\Services\PlacementPositionRegistry;
use Modules\Sirsoft\Page\Tests\ModuleTestCase;

/**
 * 노출 자리 레지스트리 — 자리 목록을 필터(`sirsoft-page.placement.registered_positions`)로 모은다(매니페스트 page-placement-registry.yaml).
 *
 * 내장 자리(홈 본문 위, 홈 본문 아래)는 늘 있고, 다른 확장은 같은 필터로 자리를 더한다. 어긋난 정의는 그것만 버리고 경고를 남긴다.
 */
class PlacementPositionRegistryTest extends ModuleTestCase
{
    /**
     * 자리 필터에 정의를 더합니다.
     *
     * @param  array<int, mixed>  $definitions  더할 정의
     * @param  int  $priority  필터 우선순위
     * @return void 반환값 없음
     */
    private function addPositions(array $definitions, int $priority = 10): void
    {
        HookManager::addFilter(PlacementPositionRegistry::FILTER, fn (array $positions) => [...$positions, ...$definitions], $priority);
    }

    /**
     * 다른 확장이 없으면 내장 자리 두 개만 있고 상한은 5 다.
     *
     * @scenario case=builtin_positions_are_registered_with_default_limit
     *
     * @effects builtin_positions_are_registered, limit_defaults_to_five
     *
     * @return void 반환값 없음
     */
    public function test_builtin_positions_are_registered_with_default_limit(): void
    {
        $registry = new PlacementPositionRegistry;

        $this->assertSame(['home_content_top', 'home_content_bottom'], $registry->keys());
        $this->assertSame(5, $registry->limitFor('home_content_top'));
        $this->assertSame('sirsoft-page.admin.placement.position.home_content_top', $registry->find('home_content_top')->labelKey());
        $this->assertTrue($registry->isRegistered('home_content_bottom'));
        $this->assertFalse($registry->isRegistered('acme_event_content'));
        $this->assertSame(0, $registry->limitFor('acme_event_content'));
    }

    /**
     * 자리는 order 순으로 놓이고, order 가 같으면 등록 순서를 따른다.
     *
     * @scenario case=positions_are_sorted_by_order
     *
     * @effects positions_are_sorted_by_order
     *
     * @return void 반환값 없음
     */
    public function test_positions_are_sorted_by_order(): void
    {
        $this->addPositions([
            ['key' => 'acme_last', 'label' => 'acme.last'],
            ['key' => 'acme_middle', 'label' => ['ko' => '가운데', 'en' => 'Middle'], 'order' => 15, 'limit' => 3],
            ['key' => 'acme_first', 'label' => 'acme.first', 'order' => 1],
            ['key' => 'acme_tail', 'label' => 'acme.tail'],
        ]);

        $registry = new PlacementPositionRegistry;

        $this->assertSame(['acme_first', 'home_content_top', 'acme_middle', 'home_content_bottom', 'acme_last', 'acme_tail'], $registry->keys());
        $this->assertSame(3, $registry->limitFor('acme_middle'));
        $this->assertNull($registry->find('acme_middle')->labelKey());
        $this->assertSame('가운데', $registry->find('acme_middle')->label('ko'));
        $this->assertSame('Middle', $registry->find('acme_middle')->label('en'));
        $this->assertSame(5, $registry->limitFor('acme_last'));
    }

    /**
     * 같은 키는 먼저 온 쪽이 이긴다 — 다른 확장이 더 앞선 우선순위로 내장 키를 보내도 내장 자리의 이름과 상한이 바뀌지 않는다.
     *
     * @scenario case=first_definition_wins_and_builtin_keys_cannot_be_hijacked
     *
     * @effects first_definition_wins, builtin_key_cannot_be_hijacked
     *
     * @return void 반환값 없음
     */
    public function test_first_definition_wins_and_builtin_keys_cannot_be_hijacked(): void
    {
        Log::spy();
        $this->addPositions([
            ['key' => 'home_content_top', 'label' => 'acme.hijacked', 'limit' => 1],
            ['key' => 'acme_dup', 'label' => 'acme.first', 'limit' => 2],
            ['key' => 'acme_dup', 'label' => 'acme.second', 'limit' => 9],
        ]);
        // 내장 등록(우선순위 1)보다 먼저 도는 필터로 내장 키를 보내도 내장이 그 앞에 끼어든다
        $this->addPositions([['key' => 'home_content_bottom', 'label' => 'acme.hijacked_early', 'limit' => 1]], 0);

        $registry = new PlacementPositionRegistry;

        $this->assertSame('sirsoft-page.admin.placement.position.home_content_top', $registry->find('home_content_top')->labelKey());
        $this->assertSame(5, $registry->limitFor('home_content_top'));
        $this->assertSame('sirsoft-page.admin.placement.position.home_content_bottom', $registry->find('home_content_bottom')->labelKey());
        $this->assertSame(5, $registry->limitFor('home_content_bottom'));
        $this->assertSame('acme.first', $registry->find('acme_dup')->labelKey());
        $this->assertSame(2, $registry->limitFor('acme_dup'));
        Log::shouldHaveReceived('warning')->times(3);
    }

    /**
     * 키 형식 위반, 이름 없음, 대상 정의가 든 정의는 그것만 버리고 경고를 한 줄씩 남긴다 — 나머지 자리는 그대로다.
     *
     * @scenario case=invalid_definitions_are_dropped_with_a_warning
     *
     * @effects invalid_definition_is_dropped_with_warning, other_positions_survive
     *
     * @return void 반환값 없음
     */
    public function test_invalid_definitions_are_dropped_with_a_warning(): void
    {
        Log::spy();
        $this->addPositions([
            ['key' => 'Bad-Key', 'label' => 'acme.bad'],
            ['key' => 'x', 'label' => 'acme.short'],
            ['key' => 'acme_nolabel'],
            ['key' => 'acme_emptylabel', 'label' => ['ko' => '']],
            ['key' => 'acme_target', 'label' => 'acme.target', 'target' => ['type' => 'board']],
            'not-an-array',
            ['key' => 'acme_ok', 'label' => 'acme.ok', 'limit' => 0, 'order' => 'first'],
            ['key' => 'acme_big', 'label' => 'acme.big', 'limit' => 500],
        ]);

        $registry = new PlacementPositionRegistry;

        $this->assertSame(['home_content_top', 'home_content_bottom', 'acme_ok', 'acme_big'], $registry->keys());
        // 0 이하 상한과 숫자가 아닌 순서는 기본값으로, 지나치게 큰 상한은 최댓값으로 맞춘다
        $this->assertSame(5, $registry->limitFor('acme_ok'));
        $this->assertSame(1000, $registry->find('acme_ok')->order);
        $this->assertSame(20, $registry->limitFor('acme_big'));
        Log::shouldHaveReceived('warning')->times(6);
    }

    /**
     * 한 인스턴스는 자리 필터를 한 번만 모으고, 컨테이너는 한 요청 안에서 같은 인스턴스를 돌려준다.
     *
     * @scenario case=filter_is_collected_once_per_request
     *
     * @effects filter_is_collected_once_per_request
     *
     * @return void 반환값 없음
     */
    public function test_filter_is_collected_once_per_request(): void
    {
        $calls = 0;
        HookManager::addFilter(PlacementPositionRegistry::FILTER, function (array $positions) use (&$calls) {
            $calls++;

            return $positions;
        });

        $registry = app(PlacementPositionRegistry::class);
        $registry->all();
        $registry->keys();
        $registry->isRegistered('home_content_top');
        app(PlacementPositionRegistry::class)->limitFor('home_content_bottom');

        $this->assertSame(1, $calls);
        $this->assertSame($registry, app(PlacementPositionRegistry::class));

        // 다음 요청(요청 단위 인스턴스가 비워진 뒤)은 다시 모은다 — 확장을 켜고 끄면 바로 따른다
        $this->app->forgetScopedInstances();
        app(PlacementPositionRegistry::class)->all();
        $this->assertSame(2, $calls);
    }
}
