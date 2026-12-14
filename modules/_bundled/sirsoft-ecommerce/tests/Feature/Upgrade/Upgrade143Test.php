<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Contracts\Extension\CacheInterface;
use App\Extension\UpgradeContext;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_4_3;

/**
 * 1.4.3 업그레이드 — 관련상품 캐시·분류 트리 캐시 비우기
 *
 * @scenario-manifest tests/scenarios/listable-scope.yaml
 */
class Upgrade143Test extends ModuleTestCase
{
    /**
     * 업그레이드를 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_4_3)->run(new UpgradeContext('1.4.2', '1.4.3', '1.4.3', 'extension-upgrade'));
    }

    /**
     * 관련상품 태그 캐시와 옛(.visible)·새(.listable) 분류 트리 키가 비워진다. 다시 실행해도 같다(멱등).
     *
     * @scenario surface=upgrade
     *
     * @effects upgrade_flushes_catalog_caches
     *
     * @return void 반환값 없음
     */
    public function test_flushes_related_and_tree_caches(): void
    {
        $cache = app(CacheInterface::class);
        $category = Category::create(['name' => ['ko' => 'u'], 'slug' => 'up143', 'is_active' => true, 'depth' => 0, 'sort_order' => 1, 'path' => '']);

        $cache->remember('related_products.1.random.8', fn () => [1, 2], 3600, [ProductService::RELATED_CACHE_TAG]);
        $cache->put('sirsoft-ecommerce.category.tree.root.active.visible', ['old'], 3600);
        $cache->put('sirsoft-ecommerce.category.tree.'.$category->id.'.all.listable', ['new'], 3600);

        $this->runUpgrade();
        $this->runUpgrade();

        $this->assertNull($cache->get('sirsoft-ecommerce.category.tree.root.active.visible'));
        $this->assertNull($cache->get('sirsoft-ecommerce.category.tree.'.$category->id.'.all.listable'));
        $this->assertSame([9], $cache->remember('related_products.1.random.8', fn () => [9], 3600, [ProductService::RELATED_CACHE_TAG]));
    }
}
