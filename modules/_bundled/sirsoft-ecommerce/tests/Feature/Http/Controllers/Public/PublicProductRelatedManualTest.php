<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductRelation;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 공개 관련상품 — 직접 고른 것 먼저, 남은 칸 자동
 *
 * @scenario-manifest tests/scenarios/product-manual-relations.yaml
 */
class PublicProductRelatedManualTest extends ModuleTestCase
{
    /**
     * 시험 전 상품 진열 설정 — 끝나면 되돌린다.
     *
     * @var array<string, mixed>
     */
    private array $previousDisplay = [];

    /** 같은 분류에 든 자동 후보 (최신순) */
    private array $auto = [];

    /** 기준 상품 */
    private Product $base;

    /**
     * 분류 하나에 기준 상품과 자동 후보 4개를 만들고, 자동 순서를 최신순으로 둔다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();

        $settings = app(EcommerceSettingsService::class);
        $this->previousDisplay = (array) ($settings->getSetting('product_display') ?? []);
        $this->display('manual_then_auto', 0);
        $this->beforeApplicationDestroyed(function (): void {
            app(EcommerceSettingsService::class)->setSetting('product_display', $this->previousDisplay);
        });

        $category = Category::create(['name' => ['ko' => '관련', 'en' => 'rel'], 'slug' => 'rel-manual', 'is_active' => true, 'depth' => 0, 'sort_order' => 1, 'path' => '']);
        $category->update(['path' => (string) $category->id]);

        $this->base = Product::factory()->onSale()->create(['created_at' => now()->subDays(10)]);
        $this->base->categories()->attach($category->id, ['is_primary' => true]);
        foreach (range(1, 4) as $day) {
            $p = Product::factory()->onSale()->create(['created_at' => now()->subDays(5 - $day)]);
            $p->categories()->attach($category->id, ['is_primary' => true]);
            array_unshift($this->auto, $p->id); // 최신이 앞
        }
    }

    /**
     * 상품 진열 설정을 바꾼다.
     *
     * @param  string  $mode  채우기 방식
     * @param  int  $hours  목록 유지 시간
     * @return void 반환값 없음
     */
    private function display(string $mode, int $hours): void
    {
        app(EcommerceSettingsService::class)->setSetting('product_display', [
            'related_order' => 'latest',
            'related_cache_hours' => $hours,
            'related_fill_mode' => $mode,
        ]);
    }

    /**
     * 수동 관련상품 줄을 순서대로 넣는다.
     *
     * @param  array<int, int>  $ids  관련상품 ID
     * @return void 반환값 없음
     */
    private function pick(array $ids): void
    {
        ProductRelation::query()->where('product_id', $this->base->id)->delete();
        foreach (array_values($ids) as $i => $id) {
            ProductRelation::query()->create(['product_id' => $this->base->id, 'related_product_id' => $id, 'sort_order' => $i, 'is_mutual' => false]);
        }
    }

    /**
     * 공개 관련상품 ID 를 순서대로 읽는다.
     *
     * @param  int  $limit  개수
     * @return array<int, int> 상품 ID
     */
    private function related(int $limit = 8): array
    {
        return collect($this->getJson("/api/modules/sirsoft-ecommerce/products/{$this->base->id}/related?limit={$limit}")->assertOk()->json('data'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * 직접 고른 상품이 먼저, 남은 칸은 자동으로 채우고 중복이 없다
     *
     * @scenario case=manual_then_auto
     *
     * @effects related_manual_first
     *
     * @return void 반환값 없음
     */
    public function test_manual_first_then_auto_without_duplicates(): void
    {
        $outside = Product::factory()->onSale()->create();
        $this->pick([$outside->id, $this->auto[2]]);

        $ids = $this->related(4);

        $this->assertSame([$outside->id, $this->auto[2]], array_slice($ids, 0, 2));
        $this->assertCount(4, $ids);
        $this->assertSame($ids, array_values(array_unique($ids)));
        $this->assertSame([$this->auto[0], $this->auto[1]], array_slice($ids, 2));
    }

    /**
     * 「직접 고른 것만」이면 고른 것만, 고른 것이 없으면 자동으로 채운다
     *
     * @scenario case=manual_only
     *
     * @effects related_fill_mode_applied
     *
     * @return void 반환값 없음
     */
    public function test_manual_only_and_fallback_when_none(): void
    {
        $this->display('manual_only', 0);
        $outside = Product::factory()->onSale()->create();
        $this->pick([$outside->id]);

        $this->assertSame([$outside->id], $this->related());

        $this->pick([]);
        $this->assertSame($this->auto, $this->related());
    }

    /**
     * 판매중지·숨김 수동 상품은 빠진다
     *
     * @scenario case=unlisted_manual
     *
     * @effects related_manual_first
     *
     * @return void 반환값 없음
     */
    public function test_unlisted_manual_products_are_skipped(): void
    {
        $suspended = Product::factory()->suspended()->create();
        $hidden = Product::factory()->hidden()->create();
        $ok = Product::factory()->onSale()->create();
        $this->pick([$suspended->id, $hidden->id, $ok->id]);

        $ids = $this->related(3);

        $this->assertSame($ok->id, $ids[0]);
        $this->assertNotContains($suspended->id, $ids);
        $this->assertNotContains($hidden->id, $ids);
    }

    /**
     * 목록 유지 시간이 있어도 수동 지정을 바꾸면 바로 반영된다
     *
     * @scenario case=cache_key
     *
     * @effects related_manual_first
     *
     * @return void 반환값 없음
     */
    public function test_manual_change_reflects_despite_cache(): void
    {
        $this->display('manual_then_auto', 24);
        $first = Product::factory()->onSale()->create();
        $second = Product::factory()->onSale()->create();

        $this->pick([$first->id]);
        $this->assertSame($first->id, $this->related(3)[0]);

        $this->pick([$second->id]);
        $ids = $this->related(3);
        $this->assertSame($second->id, $ids[0]);
        $this->assertNotContains($first->id, $ids);
    }
}
