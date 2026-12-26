<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use App\Jobs\GenerateSitemapJob;
use App\Models\SitemapUrl;
use Illuminate\Support\Facades\Bus;
use Modules\Sirsoft\Ecommerce\Listeners\SeoExhibitionCacheListener;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 기획전 변경 뒤 사이트맵 색인
 *
 * @scenario-manifest tests/scenarios/seo-category-settings-cache-listeners.yaml
 */
class SeoExhibitionCacheListenerTest extends ModuleTestCase
{
    /**
     * 기획전을 만들고 숨기고 보이고 지우면 사이트맵 색인이 바로 따라온다.
     *
     * 예약된 기획전과 「기획전」 제공을 끈 사이트의 기획전은 올리지 않는다.
     *
     * @scenario listener=exhibition, area=invalidation
     *
     * @effects exhibition_change_updates_sitemap_index
     *
     * @return void 반환값 없음
     */
    public function test_sitemap_index_follows_exhibition_changes(): void
    {
        Bus::fake([GenerateSitemapJob::class]);
        $listener = new SeoExhibitionCacheListener;
        $open = Exhibition::factory()->create(['slug' => 'open', 'is_visible' => true, 'starts_at' => null, 'ends_at' => null]);
        $later = Exhibition::factory()->create(['slug' => 'later', 'is_visible' => true, 'starts_at' => now()->addDay(), 'ends_at' => null]);
        $urls = fn (): array => SitemapUrl::query()->where('resource_type', 'exhibition')->where('is_visible', true)
            ->pluck('loc')->map(fn (string $url) => basename($url))->sort()->values()->all();

        $listener->onExhibitionChange($open);
        $listener->onExhibitionChange($later);
        $this->assertSame(['open'], $urls());

        $open->update(['is_visible' => false]);
        $listener->onExhibitionChange([$open->id, $later->id], ['is_visible' => false]);
        $this->assertSame([], $urls());

        $open->update(['is_visible' => true]);
        $listener->onExhibitionChange([$open->id]);
        $this->assertSame(['open'], $urls());

        app(ExhibitionService::class)->delete($open->fresh());
        $listener->onExhibitionChange($open->id, []);
        $this->assertSame([], $urls());

        app(EcommerceSettingsService::class)->setSetting('seo.seo_exhibition', false);
        $later->update(['starts_at' => null]);
        $listener->onExhibitionChange($later->fresh());
        $this->assertSame([], $urls());

        Bus::assertDispatched(GenerateSitemapJob::class);
    }

    /**
     * 기획전 훅은 모두 저장한 요청 안에서 받고, 색인을 맞추는 메서드로 잇는다.
     *
     * @scenario listener=exhibition, area=subscription
     *
     * @effects exhibition_change_updates_sitemap_index
     *
     * @return void 반환값 없음
     */
    public function test_exhibition_hooks_sync_the_index(): void
    {
        $hooks = SeoExhibitionCacheListener::getSubscribedHooks();
        foreach (['after_create', 'after_update', 'after_delete', 'after_bulk_update', 'after_bulk_delete'] as $hook) {
            $this->assertSame(['method' => 'onExhibitionChange', 'priority' => 20, 'sync' => true], $hooks['sirsoft-ecommerce.exhibition.'.$hook] ?? null, $hook);
        }
    }
}
