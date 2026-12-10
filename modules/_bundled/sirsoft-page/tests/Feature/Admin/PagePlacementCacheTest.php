<?php

namespace Modules\Sirsoft\Page\Tests\Feature\Admin;

require_once __DIR__.'/../../FeatureTestCase.php';
require_once __DIR__.'/../../Concerns/RegistersPlacementPosition.php';

use App\Models\User;
use Modules\Sirsoft\Page\Models\PagePlacement;
use Modules\Sirsoft\Page\Tests\Concerns\RegistersPlacementPosition;
use Modules\Sirsoft\Page\Tests\FeatureTestCase;

/**
 * 화면 노출 공개 캐시 — 공개 응답은 캐시되지만 배치나 페이지를 저장하면 곧바로 바뀐다(매니페스트 page-placements-cache.yaml).
 */
class PagePlacementCacheTest extends FeatureTestCase
{
    use RegistersPlacementPosition;

    private const PUBLIC_URL = '/api/modules/sirsoft-page/placements?position=home_content_top';

    private const ADMIN_URL = '/api/modules/sirsoft-page/admin/placements';

    private User $admin;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdminUser([
            'sirsoft-page.pages.read',
            'sirsoft-page.pages.update',
            'sirsoft-page.pages.delete',
        ]);
    }

    /**
     * 공개 응답에 나온 슬러그 목록을 반환합니다.
     *
     * @return array<int, string> 슬러그 목록
     */
    private function publicSlugs(): array
    {
        return array_column($this->getJson(self::PUBLIC_URL)->assertOk()->json('data.items'), 'slug');
    }

    /**
     * 공개 응답은 캐시된다 — 저장 경로를 거치지 않고 행만 바꾸면 응답이 그대로다.
     *
     * @scenario case=public_response_is_cached_until_a_save_invalidates_it
     *
     * @effects public_response_is_cached
     *
     * @return void 반환값 없음
     */
    public function test_public_response_is_cached_until_a_save_invalidates_it(): void
    {
        $placement = $this->place($this->publishedPage(['slug' => 'test-cache-direct']));
        $this->assertSame(['test-cache-direct'], $this->publicSlugs());

        PagePlacement::where('id', $placement->id)->update(['is_active' => false]);

        $this->assertSame(['test-cache-direct'], $this->publicSlugs());
    }

    /**
     * 올리기, 설정 수정, 순서 변경, 일괄 변경, 빼기 뒤에 공개 응답이 곧바로 바뀐다.
     *
     * @scenario case=placement_changes_show_up_immediately
     *
     * @effects placement_save_invalidates_public_cache
     *
     * @return void 반환값 없음
     */
    public function test_placement_changes_show_up_immediately(): void
    {
        $first = $this->publishedPage(['slug' => 'test-cache-a']);
        $second = $this->publishedPage(['slug' => 'test-cache-b']);
        $this->assertSame([], $this->publicSlugs());

        $a = $this->actingAs($this->admin)->postJson(self::ADMIN_URL, ['page_id' => $first->id, 'position' => 'home_content_top'])->assertStatus(201)->json('data.id');
        $this->assertSame(['test-cache-a'], $this->publicSlugs());

        $b = $this->actingAs($this->admin)->postJson(self::ADMIN_URL, ['page_id' => $second->id, 'position' => 'home_content_top'])->assertStatus(201)->json('data.id');
        $this->assertSame(['test-cache-a', 'test-cache-b'], $this->publicSlugs());

        $this->actingAs($this->admin)->patchJson(self::ADMIN_URL.'/reorder', ['position' => 'home_content_top', 'ids' => [$b, $a]])->assertOk();
        $this->assertSame(['test-cache-b', 'test-cache-a'], $this->publicSlugs());

        $this->actingAs($this->admin)->putJson(self::ADMIN_URL.'/'.$a, ['is_active' => false])->assertOk();
        $this->assertSame(['test-cache-b'], $this->publicSlugs());

        $this->actingAs($this->admin)->patchJson(self::ADMIN_URL, ['ids' => [$a], 'action' => 'activate'])->assertOk();
        $this->assertSame(['test-cache-b', 'test-cache-a'], $this->publicSlugs());

        $this->actingAs($this->admin)->deleteJson(self::ADMIN_URL.'/'.$b)->assertOk();
        $this->assertSame(['test-cache-a'], $this->publicSlugs());
    }

    /**
     * 페이지의 발행 상태나 본문을 바꾸거나 페이지를 지우면 그 페이지가 올라간 자리의 공개 응답이 곧바로 바뀐다.
     *
     * @scenario case=page_changes_show_up_immediately
     *
     * @effects page_change_invalidates_public_cache
     *
     * @return void 반환값 없음
     */
    public function test_page_changes_show_up_immediately(): void
    {
        $page = $this->publishedPage(['slug' => 'test-cache-page', 'created_by' => $this->admin->id, 'content' => ['ko' => '<p>처음</p>', 'en' => '<p>first</p>']]);
        $this->place($page);
        $base = '/api/modules/sirsoft-page/admin/pages/'.$page->id;
        $this->assertSame(['test-cache-page'], $this->publicSlugs());

        $this->actingAs($this->admin)->patchJson($base.'/publish', ['published' => false])->assertOk();
        $this->assertSame([], $this->publicSlugs());

        $this->actingAs($this->admin)->patchJson($base.'/publish', ['published' => true])->assertOk();
        $this->assertSame(['test-cache-page'], $this->publicSlugs());

        $this->actingAs($this->admin)->putJson($base, [
            'slug' => 'test-cache-page',
            'title' => ['ko' => '제목', 'en' => 'Title'],
            'content' => ['ko' => '<p>바뀐 본문</p>', 'en' => '<p>changed</p>'],
            'content_mode' => 'html',
            'published' => true,
        ])->assertOk();
        $content = $this->withHeaders(['Accept-Language' => 'ko'])->getJson(self::PUBLIC_URL)->assertOk()->json('data.items.0.content');
        $this->assertSame('<p>바뀐 본문</p>', $content);

        $this->actingAs($this->admin)->deleteJson($base)->assertOk();
        $this->assertSame([], $this->publicSlugs());
    }
}
