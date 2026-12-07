<?php

namespace Modules\Sirsoft\Page\Tests\Feature\User;

require_once __DIR__.'/../../FeatureTestCase.php';

use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Tests\FeatureTestCase;

/**
 * 주소 열람 가능 여부 공개 API — 템플릿의 문서 링크가 없는 페이지를 가리킬 때 그 줄을 숨기는 근거(매니페스트 page-availability.yaml).
 */
class PageAvailabilityTest extends FeatureTestCase
{
    private const URL = '/api/modules/sirsoft-page/placements/availability';

    /**
     * 사이트 안 페이지 주소는 발행 여부로 판정하고, 없는 슬러그는 false 다.
     *
     * @scenario case=internal_page_paths_follow_publish_state
     *
     * @effects published_page_path_is_available, unpublished_page_path_is_unavailable, missing_slug_is_unavailable
     *
     * @return void 반환값 없음
     */
    public function test_internal_page_paths_follow_publish_state(): void
    {
        Page::factory()->published()->create(['slug' => 'test-avail-on']);
        Page::factory()->create(['slug' => 'test-avail-off']);

        $response = $this->getJson(self::URL.'?paths='.urlencode('/page/test-avail-on,/page/test-avail-off,/page/test-avail-none'));

        $response->assertOk();
        $this->assertSame([
            '/page/test-avail-on' => true,
            '/page/test-avail-off' => false,
            '/page/test-avail-none' => false,
        ], $response->json('data.items'));
    }

    /**
     * 외부 주소와 페이지가 아닌 사이트 안 주소는 늘 true 다 — 이 API 가 판정할 수 없는 주소의 링크를 숨기지 않는다.
     *
     * @scenario case=external_and_non_page_paths_are_always_available
     *
     * @effects external_path_is_always_available, non_page_path_is_always_available
     *
     * @return void 반환값 없음
     */
    public function test_external_and_non_page_paths_are_always_available(): void
    {
        $paths = ['https://example.com/terms', '/board/notice', '/page/test-avail-query?tab=1'];
        Page::factory()->published()->create(['slug' => 'test-avail-query']);

        $items = $this->getJson(self::URL.'?paths='.urlencode(implode(',', $paths)))->assertOk()->json('data.items');

        $this->assertSame(array_fill_keys($paths, true), $items);
    }

    /**
     * 주소는 한 번에 20개까지만 받는다. 주소를 안 보내도 422 다.
     *
     * @scenario case=more_than_twenty_paths_are_rejected
     *
     * @effects more_than_twenty_paths_are_rejected, missing_paths_are_rejected
     *
     * @return void 반환값 없음
     */
    public function test_more_than_twenty_paths_are_rejected(): void
    {
        $twenty = implode(',', array_map(fn (int $i) => '/page/test-avail-'.$i, range(1, 20)));
        $this->getJson(self::URL.'?paths='.urlencode($twenty))->assertOk();

        $this->getJson(self::URL.'?paths='.urlencode($twenty.',/page/test-avail-21'))->assertStatus(422);
        $this->getJson(self::URL)->assertStatus(422);
    }

    /**
     * 주소 판정 경로와 슬러그 상세 조회가 서로를 가리지 않는다 — `availability` 라는 약어의 페이지도 공개 조회된다.
     *
     * 판정 경로를 페이지 조회 묶음(`pages/{slug}`) 안에 두면 그 약어의 페이지가 판정 경로에 가려져 영영 조회되지 않는다.
     *
     * @scenario case=availability_route_is_not_shadowed_by_slug_route
     *
     * @effects availability_route_is_not_shadowed_by_slug_route
     *
     * @return void 반환값 없음
     */
    public function test_availability_route_is_not_shadowed_by_slug_route(): void
    {
        Page::factory()->published()->create(['slug' => 'availability']);

        $this->getJson('/api/modules/sirsoft-page/pages/availability')
            ->assertOk()
            ->assertJsonPath('data.slug', 'availability');

        $this->getJson(self::URL.'?paths='.urlencode('/page/availability'))
            ->assertOk()
            ->assertJsonPath('data.items', ['/page/availability' => true]);
    }
}
