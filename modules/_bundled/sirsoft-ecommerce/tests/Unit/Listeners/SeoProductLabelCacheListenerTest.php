<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use App\Jobs\GenerateSitemapJob;
use App\Models\SitemapUrl;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Modules\Sirsoft\Ecommerce\Listeners\SeoProductLabelCacheListener;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 라벨 변경 뒤 봇 화면 캐시 비우기
 *
 * @scenario-manifest tests/scenarios/product-label-fixes.yaml
 */
class SeoProductLabelCacheListenerTest extends ModuleTestCase
{
    /**
     * 라벨 수정·토글·삭제·순서·일괄 라벨 훅을 저장한 요청 안에서 받는다
     *
     * @scenario case=seo_cache_hooks
     *
     * @effects label_change_invalidates_bot_screens
     *
     * @return void 반환값 없음
     */
    public function test_subscribes_label_hooks_synchronously(): void
    {
        $hooks = SeoProductLabelCacheListener::getSubscribedHooks();

        foreach ([
            'label.after_create' => 'onLabelChange',
            'label.after_update' => 'onLabelChange',
            'label.after_toggle_status' => 'onLabelChange',
            'label.after_delete' => 'onLabelDelete',
            'label.after_reorder' => 'invalidate',
            'product.after_bulk_label_update' => 'invalidate',
        ] as $hook => $method) {
            $this->assertSame(['method' => $method, 'priority' => 20, 'sync' => true], $hooks['sirsoft-ecommerce.'.$hook] ?? null, $hook);
        }
        $this->assertContains(SeoProductLabelCacheListener::class, (new Module)->getHookListeners());
    }

    /**
     * 라벨 훅마다 라벨 뱃지가 실리는 목록·상세와 라벨 목록 화면을 비운다
     *
     * 구독표에 적힌 메서드를 그대로 불러, 수정·토글·삭제처럼 다른 일을 함께 하는 메서드도 화면을 비우는지 본다.
     *
     * @scenario case=seo_cache_layouts
     *
     * @effects label_change_invalidates_bot_screens
     *
     * @return void 반환값 없음
     */
    public function test_invalidates_every_screen_that_shows_labels(): void
    {
        Bus::fake([GenerateSitemapJob::class]);
        $cleared = [];
        $cache = Mockery::mock(SeoCacheManagerInterface::class);
        $cache->shouldReceive('invalidateByLayout')->andReturnUsing(function (string $layout) use (&$cleared) {
            $cleared[] = $layout;

            return 1;
        });
        $this->app->instance(SeoCacheManagerInterface::class, $cache);

        $label = ProductLabel::create(['name' => ['ko' => '봄'], 'color' => '#111111', 'slug' => 'spring', 'is_active' => true]);

        foreach (SeoProductLabelCacheListener::getSubscribedHooks() as $hook => $subscription) {
            $cleared = [];
            (new SeoProductLabelCacheListener)->{$subscription['method']}($subscription['method'] === 'onLabelDelete' ? $label->id : $label);

            foreach (['shop/index', 'shop/category', 'shop/label', 'shop/show', 'home', 'search/index'] as $layout) {
                $this->assertContains($layout, $cleared, "{$hook} → {$layout}");
            }
        }
    }

    /**
     * 라벨을 켜고 끄고 주소 이름을 바꾸고 지우면 사이트맵 색인이 바로 따라온다
     *
     * @scenario case=sitemap_index
     *
     * @effects label_change_updates_sitemap_index
     *
     * @return void 반환값 없음
     */
    public function test_sitemap_index_follows_label_changes(): void
    {
        Bus::fake([GenerateSitemapJob::class]);
        $listener = new SeoProductLabelCacheListener;
        $label = ProductLabel::create(['name' => ['ko' => '봄'], 'color' => '#111111', 'slug' => 'spring', 'is_active' => true]);
        $urls = fn (): array => SitemapUrl::query()->where('resource_type', 'product_label')
            ->where('resource_id', (string) $label->id)->where('is_visible', true)
            ->pluck('loc')->map(fn (string $url) => basename($url))->all();

        $listener->onLabelChange($label);
        $this->assertSame(['spring'], $urls());

        $label->update(['slug' => 'summer']);
        $listener->onLabelChange($label);
        $this->assertSame(['summer'], $urls());

        $label->update(['is_active' => false]);
        $listener->onLabelChange($label);
        $this->assertSame([], $urls());

        $label->update(['is_active' => true]);
        $listener->onLabelChange($label);
        $listener->onLabelDelete($label->id);
        $this->assertSame([], $urls());

        Bus::assertDispatched(GenerateSitemapJob::class);
    }
}
