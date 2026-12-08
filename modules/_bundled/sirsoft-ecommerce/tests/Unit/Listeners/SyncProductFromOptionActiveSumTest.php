<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use Modules\Sirsoft\Ecommerce\Listeners\SyncProductFromOptionListener;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 재고 합산 기준 통일 테스트 — 활성 옵션 재고 합 (1.4.2)
 *
 * 일괄 재고 변경 뒤 상품 재고를 맞추는 리스너가 비활성 옵션까지 더해, 주문 경로(`syncStockFromOptions` — 활성 합)와
 * 다른 값을 만들던 문제를 고정한다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/product-stock-sum-rule.yaml
 */
class SyncProductFromOptionActiveSumTest extends ModuleTestCase
{
    /**
     * 일괄 재고 동기화 리스너는 비활성 옵션 재고를 빼고 더한다 — 주문 경로의 동기화 결과와 같다.
     *
     * @scenario path=bulk_listener
     *
     * @effects product_stock_equals_active_option_sum
     *
     * @return void 반환값 없음
     */
    public function test_listener_sums_only_active_options(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 0, 'has_options' => true]);
        $active = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 30, 'is_active' => true]);
        $inactive = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 50, 'is_active' => false]);

        app(SyncProductFromOptionListener::class)->syncProductStockFromOptions([$active->id, $inactive->id], 2);
        $viaListener = (int) $product->fresh()->stock_quantity;

        app(ProductRepositoryInterface::class)->syncStockFromOptions((int) $product->id);
        $viaOrderPath = (int) $product->fresh()->stock_quantity;

        $this->assertSame(30, $viaListener);
        $this->assertSame($viaOrderPath, $viaListener, '두 경로의 합산 기준이 같다');
        $this->assertSame(30, app(ProductOptionRepositoryInterface::class)->sumStockByProduct((int) $product->id));
        $this->assertSame(0, app(ProductOptionRepositoryInterface::class)->sumStockByProductExcluding((int) $product->id, [$active->id]));
    }
}
