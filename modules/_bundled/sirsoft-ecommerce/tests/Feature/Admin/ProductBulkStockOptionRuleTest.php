<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Admin;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\StockChangeLine;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 재고 칸 일괄 변경 규칙 테스트 (`PATCH …/admin/products/bulk-stock`)
 *
 * 상품 재고는 활성 옵션 재고의 합이다. 상품 재고 칸만 바꾸면 불변식이 깨지므로, 활성 옵션이 1개인 상품은 그 옵션
 * 재고를 바꾸고 합을 다시 세며(admin_bulk 재고 변동 줄), 활성 옵션이 여러 개인 상품이 하나라도 있으면 아무것도
 * 바꾸지 않고 상품별 안내와 함께 422 로 거부한다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/product-stock-sum-rule.yaml
 */
class ProductBulkStockOptionRuleTest extends ModuleTestCase
{
    /**
     * 활성 옵션 수를 정해 상품을 만듭니다.
     *
     * @param  array<int, int>  $stocks  활성 옵션 재고 목록
     * @return Product 상품
     */
    private function makeProduct(array $stocks): Product
    {
        $product = Product::factory()->create(['stock_quantity' => array_sum($stocks), 'has_options' => count($stocks) > 1]);
        foreach ($stocks as $stock) {
            ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => $stock, 'is_active' => true, 'sku' => 'SKU-'.$stock]);
        }

        return $product;
    }

    /**
     * 활성 옵션 1개 상품: 옵션 재고가 바뀌고 상품 재고 = 옵션 재고, admin_bulk 줄이 난다.
     *
     * @scenario path=bulk_product_column
     *
     * @effects single_option_product_stock_changes_option, product_stock_equals_active_option_sum
     *
     * @return void 반환값 없음
     */
    public function test_single_option_product_changes_option_stock(): void
    {
        $product = $this->makeProduct([7]);
        $lines = [];
        HookManager::addAction('sirsoft-ecommerce.stock.after_change', function (array $l) use (&$lines) {
            $lines = array_merge($lines, $l);
        });

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.products.update']))
            ->patchJson('/api/modules/sirsoft-ecommerce/admin/products/bulk-stock', ['ids' => [$product->id], 'method' => 'increase', 'value' => 3])
            ->assertOk();

        HookManager::clearAction('sirsoft-ecommerce.stock.after_change');

        $option = $product->options()->first();
        $this->assertSame(10, (int) $option->stock_quantity);
        $this->assertSame(10, (int) $product->fresh()->stock_quantity);
        $this->assertCount(1, $lines);
        $this->assertInstanceOf(StockChangeLine::class, $lines[0]);
        $this->assertSame(StockChangeReason::ADMIN_BULK, $lines[0]->reason);
        $this->assertSame(3, $lines[0]->delta);
        $this->assertSame('SKU-7', $lines[0]->optionSku);
    }

    /**
     * 활성 옵션 1개 상품 두 개를 한 번에 바꾸면 after_change 1회에 두 줄이 실린다(요청당 1회, 7라운드 B19).
     *
     * @scenario path=bulk_product_column
     *
     * @effects single_option_product_stock_changes_option
     *
     * @return void 반환값 없음
     */
    public function test_two_single_option_products_emit_one_change_with_two_lines(): void
    {
        $first = $this->makeProduct([7]);
        $second = $this->makeProduct([4]);
        $calls = [];
        HookManager::addAction('sirsoft-ecommerce.stock.after_change', function (array $l) use (&$calls) {
            $calls[] = $l;
        });

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.products.update']))
            ->patchJson('/api/modules/sirsoft-ecommerce/admin/products/bulk-stock', ['ids' => [$first->id, $second->id], 'method' => 'increase', 'value' => 3])
            ->assertOk();

        HookManager::clearAction('sirsoft-ecommerce.stock.after_change');

        $this->assertCount(1, $calls, '두 상품도 요청당 after_change 1회');
        $this->assertCount(2, $calls[0], '한 번의 after_change 에 두 줄');
        $this->assertEqualsCanonicalizing(
            [(int) $first->options()->value('id'), (int) $second->options()->value('id')],
            array_map(fn (StockChangeLine $l) => $l->productOptionId, $calls[0]),
        );
        $this->assertSame([10, 7], [(int) $first->fresh()->stock_quantity, (int) $second->fresh()->stock_quantity]);
    }

    /**
     * 활성 옵션 2개 이상 상품이 섞이면 422 + 상품 이름이 든 안내이고, 함께 보낸 단일 옵션 상품도 바뀌지 않는다.
     *
     * @scenario path=bulk_product_column
     *
     * @effects multi_option_product_stock_change_rejected_422
     *
     * @return void 반환값 없음
     */
    public function test_multi_option_product_is_rejected_with_message(): void
    {
        $single = $this->makeProduct([7]);
        $multi = $this->makeProduct([2, 3]);

        $response = $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.products.update']))
            ->patchJson('/api/modules/sirsoft-ecommerce/admin/products/bulk-stock', ['ids' => [$single->id, $multi->id], 'method' => 'set', 'value' => 50])
            ->assertStatus(422);

        $messages = $response->json('errors.ids');
        $this->assertCount(1, $messages);
        $this->assertStringContainsString((string) $multi->getLocalizedName(), $messages[0]);
        $this->assertSame([(int) $multi->id], array_column($response->json('data.products'), 'id'));
        $this->assertSame(7, (int) $single->fresh()->stock_quantity, '거부되면 아무것도 바꾸지 않는다');
        $this->assertSame(5, (int) $multi->fresh()->stock_quantity);
    }
}
