<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 공개 분류 상품 수가 판매중지 상품을 세지 않는지
 *
 * 분류 화면 목록과 메뉴 숫자가 같은 기준이어야 한다.
 *
 * @scenario-manifest tests/scenarios/listable-scope.yaml
 */
class PublicCategoryCountTest extends ModuleTestCase
{
    /**
     * 비회원 역할 캐시를 비운다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();
        Category::flushTreeCache();
    }

    /**
     * 판매중·품절·판매중지·숨김 상품이 하나씩 든 분류를 만든다.
     *
     * @return Category 분류
     */
    private function makeCategory(): Category
    {
        $category = Category::create([
            'name' => ['ko' => '세는 분류', 'en' => 'Count'],
            'slug' => 'count-listable',
            'is_active' => true,
            'depth' => 0,
            'sort_order' => 1,
            'path' => '',
        ]);
        $category->update(['path' => (string) $category->id]);

        foreach ([
            Product::factory()->onSale()->create(),
            Product::factory()->soldOut()->create(),
            Product::factory()->suspended()->create(),
            Product::factory()->hidden()->create(),
        ] as $product) {
            $product->categories()->attach($category->id, ['is_primary' => true]);
        }

        return $category;
    }

    /**
     * 상세와 트리의 상품 수가 판매중지·숨김을 빼고 목록 총수와 같다
     *
     * @scenario surface=category_count
     *
     * @effects listable_category_count
     *
     * @return void 반환값 없음
     */
    public function test_products_count_excludes_suspended(): void
    {
        $category = $this->makeCategory();

        $show = $this->getJson('/api/modules/sirsoft-ecommerce/categories/count-listable')->assertOk();
        $tree = $this->getJson('/api/modules/sirsoft-ecommerce/categories')->assertOk();
        $list = $this->getJson('/api/modules/sirsoft-ecommerce/products?category_id='.$category->id)->assertOk();

        $treeRow = collect($tree->json('data'))->firstWhere('id', $category->id);

        $this->assertSame(2, $show->json('data.products_count'));
        $this->assertSame(2, $treeRow['products_count'] ?? null);
        $this->assertSame(2, $list->json('data.pagination.total'));
    }
}
