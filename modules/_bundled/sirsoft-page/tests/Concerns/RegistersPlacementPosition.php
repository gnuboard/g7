<?php

namespace Modules\Sirsoft\Page\Tests\Concerns;

use App\Extension\HookManager;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Services\PlacementPositionRegistry;

/**
 * 시험용 노출 자리를 자리 필터로 등록한다 — 다른 확장이 자리를 더하는 길과 같다. 훅은 시험마다 되돌려진다.
 */
trait RegistersPlacementPosition
{
    /**
     * 등록한 자리 필터 콜백 (거둘 때 그것만 뺀다)
     *
     * @var array<int, callable>
     */
    private array $placementPositionFilters = [];

    /**
     * 시험용 자리를 등록합니다.
     *
     * @param  array<string, mixed>  $definition  자리 정의
     * @return void 반환값 없음
     */
    protected function registerPlacementPosition(array $definition): void
    {
        $filter = fn (array $positions) => [...$positions, $definition];
        $this->placementPositionFilters[] = $filter;
        HookManager::addFilter(PlacementPositionRegistry::FILTER, $filter);
        $this->app->forgetScopedInstances();
    }

    /**
     * 시험용 자리 등록을 모두 거둡니다(자리를 더한 확장을 끈 상황) — 레지스트리를 다시 모으게 비운다.
     *
     * @return void 반환값 없음
     */
    protected function unregisterPlacementPositions(): void
    {
        foreach ($this->placementPositionFilters as $filter) {
            HookManager::removeFilter(PlacementPositionRegistry::FILTER, $filter);
        }
        $this->placementPositionFilters = [];
        $this->app->forgetScopedInstances();
    }

    /**
     * 발행된 페이지를 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  덮어쓸 값
     * @return Page 페이지
     */
    protected function publishedPage(array $attributes = []): Page
    {
        return Page::factory()->published()->create($attributes);
    }

    /**
     * 페이지를 자리에 올린 행을 만듭니다(API 를 거치지 않는다).
     *
     * @param  Page  $page  페이지
     * @param  string  $position  자리 키
     * @param  array<string, mixed>  $attributes  덮어쓸 값
     * @return PagePlacement 배치
     */
    protected function place(Page $page, string $position = 'home_content_top', array $attributes = []): PagePlacement
    {
        return PagePlacement::factory()->create([
            'position' => $position,
            'page_id' => $page->id,
            'sort_order' => (int) PagePlacement::where('position', $position)->max('sort_order') + 1,
            ...$attributes,
        ]);
    }
}
