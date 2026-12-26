<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\CategoryProductOrder;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 공개 목록 「기본순」(sort=default) — 분류 수동 순서
 *
 * @scenario-manifest tests/scenarios/category-product-order.yaml
 */
class PublicProductDefaultSortTest extends ModuleTestCase
{
    /** 순서를 정한 분류 */
    private Category $ordered;

    /** 순서를 정하지 않은 분류 */
    private Category $plain;

    /** @var array<int, Product> 순서 분류의 상품 (오래된 순) */
    private array $products = [];

    /**
     * 분류 두 개와 등록 시각이 다른 상품 5개씩을 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();

        $this->ordered = $this->category('default-ordered');
        $this->plain = $this->category('default-plain');

        foreach (range(1, 5) as $i) {
            $p = Product::factory()->onSale()->create(['created_at' => now()->subDays(10 - $i)]);
            $p->categories()->attach($this->ordered->id, ['is_primary' => true]);
            $this->products[] = $p;

            $q = Product::factory()->onSale()->create(['created_at' => now()->subDays(10 - $i)]);
            $q->categories()->attach($this->plain->id, ['is_primary' => true]);
        }
    }

    /**
     * 분류를 만든다.
     *
     * @param  string  $slug  주소
     * @return Category 분류
     */
    private function category(string $slug): Category
    {
        $category = Category::create(['name' => ['ko' => $slug, 'en' => $slug], 'slug' => $slug, 'is_active' => true, 'depth' => 0, 'sort_order' => 1, 'path' => '']);
        $category->update(['path' => (string) $category->id]);

        return $category;
    }

    /**
     * 공개 목록 ID 를 순서대로 읽는다.
     *
     * @param  string  $query  쿼리 문자열
     * @return array<int, int> 상품 ID
     */
    private function ids(string $query): array
    {
        return collect($this->getJson('/api/modules/sirsoft-ecommerce/products?'.$query)->assertOk()->json('data.data'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * 순서를 정한다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return void 반환값 없음
     */
    private function order(array $productIds): void
    {
        foreach (array_values($productIds) as $i => $id) {
            CategoryProductOrder::query()->create(['category_id' => $this->ordered->id, 'product_id' => $id, 'sort_order' => $i]);
        }
    }

    /**
     * sort 가 없거나 default 면 지정 상품 먼저, 그 뒤 최신순. slug 필터도 같다
     *
     * @scenario case=default_ordered
     *
     * @effects default_sort_applies_manual_order
     *
     * @return void 반환값 없음
     */
    public function test_default_puts_ordered_first_then_latest(): void
    {
        [$p1, $p2, $p3, $p4, $p5] = $this->products;
        $this->order([$p2->id, $p4->id]);
        $expected = [$p2->id, $p4->id, $p5->id, $p3->id, $p1->id];

        $this->assertSame($expected, $this->ids('category_id='.$this->ordered->id));
        $this->assertSame($expected, $this->ids('category_id='.$this->ordered->id.'&sort=default'));
        $this->assertSame($expected, $this->ids('category_slug=default-ordered'));
    }

    /**
     * 순서 없는 분류·분류 필터 없음의 default 는 latest 와 같은 나열이다 (수용 기준 ②)
     *
     * @scenario case=default_equals_latest
     *
     * @effects default_sort_equals_latest_without_order
     *
     * @return void 반환값 없음
     */
    public function test_default_equals_latest_without_order(): void
    {
        $this->order([$this->products[0]->id]);

        $this->assertSame(
            $this->ids('category_id='.$this->plain->id.'&sort=latest'),
            $this->ids('category_id='.$this->plain->id)
        );
        $this->assertSame($this->ids('sort=latest&per_page=100'), $this->ids('per_page=100'));
    }

    /**
     * sort=latest 는 지정을 무시하고, 2쪽으로 이어지며, 판매중지 지정 상품은 빠진다
     *
     * @scenario case=latest_and_paging
     *
     * @effects default_sort_applies_manual_order
     *
     * @return void 반환값 없음
     */
    public function test_latest_ignores_order_paging_and_suspended(): void
    {
        [$p1, $p2, $p3, $p4, $p5] = $this->products;
        $this->order([$p1->id, $p3->id]);

        $this->assertSame([$p5->id, $p4->id, $p3->id, $p2->id, $p1->id], $this->ids('category_id='.$this->ordered->id.'&sort=latest'));

        $page1 = $this->ids('category_id='.$this->ordered->id.'&per_page=2&page=1');
        $page2 = $this->ids('category_id='.$this->ordered->id.'&per_page=2&page=2');
        $this->assertSame([$p1->id, $p3->id], $page1);
        $this->assertSame([$p5->id, $p4->id], $page2);

        $p1->update(['sales_status' => 'suspended']);
        $this->assertSame([$p3->id, $p5->id, $p4->id, $p2->id], $this->ids('category_id='.$this->ordered->id));
    }
}
