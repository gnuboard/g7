<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Console;

use App\Seo\Contracts\SeoCacheManagerInterface;
use Mockery;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 판매가 할인 시작·종료 전환 명령 — SEO 캐시 무효화 호출.
 */
class ProcessSaleTransitionsCommandTest extends ModuleTestCase
{
    /**
     * SEO 캐시 관리자를 무효화 주소를 모으는 가짜로 바꾼다.
     *
     * @param  array<int, string>  $urls  무효화된 주소 (참조로 채운다)
     * @return void 반환값 없음
     */
    private function spySeoCache(array &$urls): void
    {
        $cache = Mockery::mock(SeoCacheManagerInterface::class);
        $cache->allows('invalidateByLayout')->andReturn(0);
        $cache->allows('invalidateByUrl')->andReturnUsing(function (string $url) use (&$urls): int {
            $urls[] = $url;

            return 1;
        });
        $this->app->instance(SeoCacheManagerInterface::class, $cache);
    }

    /**
     * 타임세일 하나와 대상 상품 2개.
     *
     * @param  array<string, mixed>  $attributes  세일 값
     * @return array{0: TimeSale, 1: array<int, int>} 세일, 상품 ID
     */
    private function saleWithProducts(array $attributes): array
    {
        $sale = TimeSale::create($attributes + [
            'name' => ['ko' => '전환 세일'], 'is_visible' => true, 'notify_enabled' => false, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        $ids = [];
        foreach ([10000, 20000] as $price) {
            $product = ProductFactory::new()->create(['selling_price' => $price, 'list_price' => $price]);
            TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => $price - 1000]);
            $ids[] = (int) $product->id;
        }

        return [$sale, $ids];
    }

    /**
     * 명령이 시작한 세일과 끝난 세일의 대상 상품 상세 SEO 캐시를 무효화한다 — 세일에 든 상품만, 한 번 처리한 전환은 다시 비우지 않는다.
     *
     * @scenario case=process_sale_transitions_invalidates_seo_cache
     *
     * @effects process_sale_transitions_invalidates_seo_cache
     *
     * @return void 반환값 없음
     */
    public function test_command_invalidates_seo_cache_of_started_and_ended_sale_products(): void
    {
        $urls = [];
        $this->spySeoCache($urls);
        [$started, $startedIds] = $this->saleWithProducts(['starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()]);
        [$ended, $endedIds] = $this->saleWithProducts(['starts_at' => now()->subDays(2), 'ends_at' => now()->subMinute(), 'started_processed_at' => now()->subDays(2)]);
        $outsider = ProductFactory::new()->create();

        $this->artisan('sirsoft-ecommerce:process-sale-transitions')->assertSuccessful();

        foreach (array_merge($startedIds, $endedIds) as $id) {
            $this->assertContains("*/products/{$id}", $urls, "세일 상품 {$id} 의 상세 SEO 캐시를 비운다");
        }
        $this->assertNotContains("*/products/{$outsider->id}", $urls, '세일에 없는 상품은 비우지 않는다');
        $this->assertNotNull($started->fresh()->started_processed_at);
        $this->assertNotNull($ended->fresh()->ended_processed_at);

        // 이미 처리한 전환은 다시 비우지 않는다
        $urls = [];
        $this->artisan('sirsoft-ecommerce:process-sale-transitions')->assertSuccessful();
        $this->assertSame([], $urls);
    }

    /**
     * `--dry-run` 은 SEO 캐시를 비우지 않고 처리 기록도 남기지 않는다.
     *
     * @scenario case=process_sale_transitions_dry_run_skips_seo_cache
     *
     * @effects process_sale_transitions_dry_run_skips_seo_cache
     *
     * @return void 반환값 없음
     */
    public function test_dry_run_does_not_invalidate_seo_cache(): void
    {
        $urls = [];
        $this->spySeoCache($urls);
        [$sale] = $this->saleWithProducts(['starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()]);

        $this->artisan('sirsoft-ecommerce:process-sale-transitions', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame([], $urls);
        $this->assertNull($sale->fresh()->started_processed_at);
    }
}
