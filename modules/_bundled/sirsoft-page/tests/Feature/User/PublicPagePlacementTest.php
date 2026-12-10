<?php

namespace Modules\Sirsoft\Page\Tests\Feature\User;

require_once __DIR__.'/../../FeatureTestCase.php';
require_once __DIR__.'/../../Concerns/RegistersPlacementPosition.php';

use App\Extension\HookManager;
use Modules\Sirsoft\Page\Models\Page;
use Modules\Sirsoft\Page\Tests\Concerns\RegistersPlacementPosition;
use Modules\Sirsoft\Page\Tests\FeatureTestCase;

/**
 * 화면 노출 공개 API — 운영자가 자리에 골라 올린 페이지만 돌려준다(매니페스트 page-placements.yaml).
 */
class PublicPagePlacementTest extends FeatureTestCase
{
    use RegistersPlacementPosition;

    private const URL = '/api/modules/sirsoft-page/placements';

    /**
     * 비회원도 발행된 페이지만, 운영자가 정한 순서대로 받는다.
     *
     * @scenario case=guest_receives_published_pages_in_sort_order
     *
     * @effects public_returns_published_only, public_follows_sort_order, public_guest_ok
     *
     * @return void 반환값 없음
     */
    public function test_guest_receives_published_pages_in_sort_order(): void
    {
        $first = $this->publishedPage(['slug' => 'test-place-a', 'title' => ['ko' => '가', 'en' => 'A'], 'content' => ['ko' => '<p>가 본문</p>', 'en' => '<p>A body</p>']]);
        $second = $this->publishedPage(['slug' => 'test-place-b']);
        $draft = Page::factory()->create(['slug' => 'test-place-draft']);
        $this->place($second, 'home_content_top', ['sort_order' => 1]);
        $this->place($first, 'home_content_top', ['sort_order' => 2, 'show_title' => true, 'show_more_link' => true, 'max_height' => 320]);
        $this->place($draft, 'home_content_top', ['sort_order' => 3]);

        $response = $this->withHeaders(['Accept-Language' => 'ko'])->getJson(self::URL.'?position=home_content_top');

        $response->assertOk()->assertJsonPath('data.position', 'home_content_top');
        $items = $response->json('data.items');
        $this->assertSame(['test-place-b', 'test-place-a'], array_column($items, 'slug'));
        $this->assertSame('가', $items[1]['title']);
        $this->assertSame('<p>가 본문</p>', $items[1]['content']);
        $this->assertSame('html', $items[1]['content_mode']);
        $this->assertTrue($items[1]['show_title']);
        $this->assertTrue($items[1]['show_more_link']);
        $this->assertSame(320, $items[1]['max_height']);
        $this->assertSame('/page/test-place-a', $items[1]['url']);
        $this->assertNull($items[0]['max_height']);
    }

    /**
     * 홈은 비회원 화면이라 미리보기 표시, 능력, 첨부를 싣지 않는다.
     *
     * @scenario case=public_item_carries_no_admin_fields
     *
     * @effects public_payload_has_no_admin_fields
     *
     * @return void 반환값 없음
     */
    public function test_public_item_carries_no_admin_fields(): void
    {
        $this->place($this->publishedPage(['slug' => 'test-place-shape']));

        $item = $this->getJson(self::URL.'?position=home_content_top')->assertOk()->json('data.items.0');

        $this->assertSame(['id', 'slug', 'title', 'content', 'content_mode', 'show_title', 'show_more_link', 'max_height', 'url'], array_keys($item));
    }

    /**
     * 미발행 페이지와 꺼 둔 항목은 나가지 않는다 — 조회 권한이 있는 운영자에게도 미리보기를 주지 않는다.
     *
     * @scenario case=unpublished_pages_and_inactive_items_are_excluded
     *
     * @effects public_excludes_unpublished, public_excludes_inactive
     *
     * @return void 반환값 없음
     */
    public function test_unpublished_pages_and_inactive_items_are_excluded(): void
    {
        $this->place(Page::factory()->create(['slug' => 'test-place-unpub']));
        $this->place($this->publishedPage(['slug' => 'test-place-off']), 'home_content_top', ['is_active' => false]);
        $this->place($this->publishedPage(['slug' => 'test-place-on']));

        $admin = $this->createAdminUser(['sirsoft-page.pages.read']);
        $items = $this->actingAs($admin)->getJson(self::URL.'?position=home_content_top')->assertOk()->json('data.items');

        $this->assertSame(['test-place-on'], array_column($items, 'slug'));
    }

    /**
     * 현재 언어 본문이 비면 항목 설정대로 숨기거나 사이트 기본 언어 본문으로 대신한다.
     *
     * @scenario case=empty_translation_is_hidden_or_replaced_by_site_default
     *
     * @effects empty_locale_hide_excludes_item, empty_locale_fallback_uses_site_locale, empty_everywhere_excludes_item
     *
     * @return void 반환값 없음
     */
    public function test_empty_translation_is_hidden_or_replaced_by_site_default(): void
    {
        config(['app.site_locale' => 'ko']);
        $content = ['ko' => '<p>한국어 본문</p>', 'en' => '<p>&nbsp;</p>'];
        $this->place($this->publishedPage(['slug' => 'test-place-hide', 'content' => $content]), 'home_content_top', ['empty_locale' => 'hide']);
        $this->place($this->publishedPage(['slug' => 'test-place-fallback', 'content' => $content]), 'home_content_top', ['empty_locale' => 'fallback']);
        $this->place($this->publishedPage(['slug' => 'test-place-blank', 'content' => ['ko' => '', 'en' => '']]), 'home_content_top', ['empty_locale' => 'fallback']);

        $english = $this->withHeaders(['Accept-Language' => 'en'])->getJson(self::URL.'?position=home_content_top')->assertOk()->json('data.items');
        $this->assertSame(['test-place-fallback'], array_column($english, 'slug'));
        $this->assertSame('<p>한국어 본문</p>', $english[0]['content']);

        $korean = $this->withHeaders(['Accept-Language' => 'ko'])->getJson(self::URL.'?position=home_content_top')->assertOk()->json('data.items');
        $this->assertSame(['test-place-hide', 'test-place-fallback'], array_column($korean, 'slug'));
    }

    /**
     * 글자가 없어도 그림만 있는 본문은 빈 본문이 아니다.
     *
     * @scenario case=image_only_content_is_exposed
     *
     * @effects image_only_content_is_not_blank
     *
     * @return void 반환값 없음
     */
    public function test_image_only_content_is_exposed(): void
    {
        $this->place($this->publishedPage(['slug' => 'test-place-img', 'content' => ['ko' => '<p><img src="/a.png" alt=""></p>', 'en' => '<p><img src="/a.png" alt=""></p>']]));

        $this->assertSame(['test-place-img'], array_column($this->getJson(self::URL.'?position=home_content_top')->json('data.items'), 'slug'));
    }

    /**
     * 없는 자리 키는 오류가 아니라 빈 목록이고, 자리 키를 안 보내면 422 다.
     *
     * @scenario case=unknown_position_is_empty_and_missing_position_is_rejected
     *
     * @effects unknown_position_returns_empty_list, missing_position_is_rejected
     *
     * @return void 반환값 없음
     */
    public function test_unknown_position_is_empty_and_missing_position_is_rejected(): void
    {
        $this->getJson(self::URL.'?position=no_such_slot')->assertOk()->assertJsonPath('data.items', []);
        $this->getJson(self::URL)->assertStatus(422);
    }

    /**
     * 다른 확장이 더한 자리도 같은 응답을 내고, 그 확장을 끄면 행은 남되 공개 응답에서만 빠진다.
     *
     * @scenario case=third_party_position_is_served_until_its_extension_is_turned_off
     *
     * @effects third_party_position_is_served, unregistered_position_rows_are_kept_but_not_served
     *
     * @return void 반환값 없음
     */
    public function test_third_party_position_is_served_until_its_extension_is_turned_off(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => ['ko' => '이벤트 본문', 'en' => 'Event body']]);
        $placement = $this->place($this->publishedPage(['slug' => 'test-place-acme']), 'acme_event_content');

        $this->assertSame(['test-place-acme'], array_column($this->getJson(self::URL.'?position=acme_event_content')->json('data.items'), 'slug'));

        $this->unregisterPlacementPositions();

        $this->getJson(self::URL.'?position=acme_event_content')->assertOk()->assertJsonPath('data.items', []);
        $this->assertDatabaseHas('page_placements', ['id' => $placement->id, 'position' => 'acme_event_content']);
    }

    /**
     * 다른 확장은 공개 항목 필터로 내보낼 항목을 바꿀 수 있다.
     *
     * @scenario case=filter_hook_can_change_public_items
     *
     * @effects filter_public_items_is_applied
     *
     * @return void 반환값 없음
     */
    public function test_filter_hook_can_change_public_items(): void
    {
        $this->place($this->publishedPage(['slug' => 'test-place-hook-a']));
        $this->place($this->publishedPage(['slug' => 'test-place-hook-b']));
        HookManager::addFilter('sirsoft-page.placement.filter_public_items', function (array $items, string $position, string $locale) {
            return array_filter($items, fn (array $item) => $item['slug'] !== 'test-place-hook-a');
        });

        $this->assertSame(['test-place-hook-b'], array_column($this->getJson(self::URL.'?position=home_content_top')->json('data.items'), 'slug'));
    }
}
