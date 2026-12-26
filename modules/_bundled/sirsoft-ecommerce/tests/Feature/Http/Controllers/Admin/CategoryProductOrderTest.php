<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\CategoryProductOrder;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\CategoryService;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 분류 「상품 순서」 조회·저장
 *
 * @scenario-manifest tests/scenarios/category-product-order.yaml
 */
class CategoryProductOrderTest extends ModuleTestCase
{
    /** 상위 분류 */
    private Category $parent;

    /** 하위 분류 */
    private Category $child;

    /** 다른 분류 */
    private Category $other;

    /**
     * 상위·하위·다른 분류를 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->parent = $this->category('cpo-parent');
        $this->child = $this->category('cpo-child', $this->parent);
        $this->other = $this->category('cpo-other');
    }

    /**
     * 분류를 만든다.
     *
     * @param  string  $slug  주소
     * @param  Category|null  $parent  상위 분류
     * @return Category 분류
     */
    private function category(string $slug, ?Category $parent = null): Category
    {
        $category = Category::create(['name' => ['ko' => $slug, 'en' => $slug], 'slug' => $slug, 'parent_id' => $parent?->id, 'is_active' => true, 'depth' => $parent ? 1 : 0, 'sort_order' => 1, 'path' => '']);
        $category->update(['path' => $parent ? $parent->path.'/'.$category->id : (string) $category->id]);

        return $category;
    }

    /**
     * 분류에 든 상품을 만든다.
     *
     * @param  Category  $category  분류
     * @return Product 상품
     */
    private function productIn(Category $category): Product
    {
        $product = Product::factory()->onSale()->create();
        $product->categories()->attach($category->id, ['is_primary' => true]);

        return $product;
    }

    /**
     * 순서 API 주소
     *
     * @param  Category  $category  분류
     * @return string 주소
     */
    private function url(Category $category): string
    {
        return "/api/modules/sirsoft-ecommerce/admin/categories/{$category->id}/product-order";
    }

    /**
     * 저장하면 그 순서로 조회되고 빈 배열이면 해제된다. 하위 분류 상품도 담을 수 있다
     *
     * @scenario case=save_and_clear
     *
     * @effects category_product_order_saved
     *
     * @return void 반환값 없음
     */
    public function test_save_read_and_clear(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.categories.read', 'sirsoft-ecommerce.categories.update']);
        $a = $this->productIn($this->parent);
        $b = $this->productIn($this->child);

        $this->actingAs($admin)->getJson($this->url($this->parent))->assertOk()->assertJsonPath('data', []);

        $this->actingAs($admin)->putJson($this->url($this->parent), ['product_ids' => [$b->id, $a->id]])->assertOk();
        $rows = $this->actingAs($admin)->getJson($this->url($this->parent))->assertOk()->json('data');
        $this->assertSame([$b->id, $a->id], array_column($rows, 'product_id'));
        $this->assertSame($b->product_code, $rows[0]['product_code']);

        $this->actingAs($admin)->putJson($this->url($this->parent), ['product_ids' => []])->assertOk();
        $this->assertSame(0, CategoryProductOrder::query()->where('category_id', $this->parent->id)->count());
    }

    /**
     * 순서 창의 상품 찾기는 하위 분류 상품까지 찾는다(include_descendants). 넣지 않으면 관리자 목록은 그 분류 직속만 본다
     *
     * @scenario case=picker_includes_descendants
     *
     * @effects category_product_order_modal_edited
     *
     * @return void 반환값 없음
     */
    public function test_admin_list_include_descendants_reaches_child_category_products(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.read']);
        $direct = $this->productIn($this->parent);
        $inChild = $this->productIn($this->child);
        $this->productIn($this->other);

        $base = '/api/modules/sirsoft-ecommerce/admin/products?per_page=50&category_id='.$this->parent->id;

        $directOnly = array_column($this->actingAs($admin)->getJson($base)->assertOk()->json('data.data'), 'id');
        $this->assertContains($direct->id, $directOnly);
        $this->assertNotContains($inChild->id, $directOnly);

        $withChildren = array_column($this->actingAs($admin)->getJson($base.'&include_descendants=1')->assertOk()->json('data.data'), 'id');
        $this->assertEqualsCanonicalizing([$direct->id, $inChild->id], $withChildren);
    }

    /**
     * 101개·다른 분류 상품·중복은 422
     *
     * @scenario case=validation
     *
     * @effects category_product_order_validated
     *
     * @return void 반환값 없음
     */
    public function test_rejects_over_limit_out_of_scope_and_duplicates(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.categories.update']);
        $outside = $this->productIn($this->other);
        $inside = $this->productIn($this->parent);

        $this->actingAs($admin)->putJson($this->url($this->parent), ['product_ids' => range(1, 101)])
            ->assertStatus(422)->assertJsonValidationErrors('product_ids');
        $this->actingAs($admin)->putJson($this->url($this->parent), ['product_ids' => [$outside->id]])
            ->assertStatus(422)->assertJsonValidationErrors('product_ids.0');
        $this->actingAs($admin)->putJson($this->url($this->parent), ['product_ids' => [$inside->id, $inside->id]])
            ->assertStatus(422);
        // 하위 분류 화면의 순서에는 상위 분류 전용 상품을 넣을 수 없다
        $this->actingAs($admin)->putJson($this->url($this->child), ['product_ids' => [$inside->id]])
            ->assertStatus(422);
    }

    /**
     * 수정 권한이 없으면 저장 403, 조회 권한이 없으면 조회 403
     *
     * @scenario case=permission
     *
     * @effects category_product_order_validated
     *
     * @return void 반환값 없음
     */
    public function test_permission_denied(): void
    {
        $readOnly = $this->createAdminUser(['sirsoft-ecommerce.categories.read']);
        $none = $this->createAdminUser([]);
        $a = $this->productIn($this->parent);

        $this->actingAs($readOnly)->putJson($this->url($this->parent), ['product_ids' => [$a->id]])->assertForbidden();
        $this->actingAs($none)->getJson($this->url($this->parent))->assertForbidden();
    }

    /**
     * 상품·분류를 지우면 순서 줄이 정리된다
     *
     * @scenario case=cleanup
     *
     * @effects category_product_order_cleaned
     *
     * @return void 반환값 없음
     */
    public function test_cleanup_on_product_and_category_delete(): void
    {
        $a = $this->productIn($this->parent);
        $b = $this->productIn($this->parent);
        app(CategoryService::class)->updateProductOrder($this->parent, [$a->id, $b->id]);

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.products.delete']));
        app(ProductService::class)->delete($a);
        $this->assertSame([$b->id], CategoryProductOrder::query()->where('category_id', $this->parent->id)->pluck('product_id')->all());

        $empty = $this->category('cpo-empty');
        CategoryProductOrder::query()->create(['category_id' => $empty->id, 'product_id' => $b->id, 'sort_order' => 0]);
        app(CategoryService::class)->deleteCategory($empty->id);
        $this->assertSame(0, CategoryProductOrder::query()->where('category_id', $empty->id)->count());
    }
}
