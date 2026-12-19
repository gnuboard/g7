<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\LabelsProducts;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 공개 상품 목록의 라벨 필터 `?label=`
 *
 * @scenario-manifest tests/scenarios/public-label-products.yaml
 */
class PublicProductLabelFilterTest extends ModuleTestCase
{
    use LabelsProducts;

    /** 공개 상품 목록 주소 */
    private const LIST = '/api/modules/sirsoft-ecommerce/products';

    private ProductLabel $new;

    private ProductLabel $sale;

    /**
     * 라벨 2개를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();
        $this->new = $this->makeLabel('new', 1);
        $this->sale = $this->makeLabel('sale', 2);
    }

    /**
     * 오늘 유효하게 붙은 상품만 나오고 판매중지·숨김은 빠지며 품절은 남는다
     *
     * @scenario case=filter_single
     *
     * @effects label_filter_current_only, label_filter_excludes_unlisted
     *
     * @return void 반환값 없음
     */
    public function test_single_label_returns_currently_labeled_listable_products(): void
    {
        $always = $this->attachLabel(Product::factory()->onSale()->create(), $this->new);
        $within = $this->attachLabel(Product::factory()->onSale()->create(), $this->new, -1, 1);
        $today = $this->attachLabel(Product::factory()->onSale()->create(), $this->new, 0, 0);
        $soldOut = $this->attachLabel(Product::factory()->soldOut()->create(), $this->new);
        $this->attachLabel(Product::factory()->onSale()->create(), $this->new, -7, -1);
        $this->attachLabel(Product::factory()->onSale()->create(), $this->new, 1, 7);
        $this->attachLabel(Product::factory()->suspended()->create(), $this->new);
        $this->attachLabel(Product::factory()->hidden()->create(), $this->new);
        $this->attachLabel(Product::factory()->onSale()->create(), $this->sale);
        Product::factory()->onSale()->create();

        $this->assertIds([$always, $within, $today, $soldOut], '?label=new');
    }

    /**
     * 여러 라벨은 모두 유효하게 붙은 상품만, 같은 상품은 한 번만
     *
     * @scenario case=filter_all_of
     *
     * @effects label_filter_requires_all
     *
     * @return void 반환값 없음
     */
    public function test_multiple_labels_require_all(): void
    {
        $both = $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $this->new), $this->sale);
        $onlyNew = $this->attachLabel(Product::factory()->onSale()->create(), $this->new);
        $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $this->new, -7, -1), $this->sale);

        $this->assertIds([$both], '?label=new,sale');
        $this->assertIds([$both], '?label=sale,new');
        $this->assertIds([$both, $onlyNew], '?label=new,new');
    }

    /**
     * 같은 라벨이 두 줄로 붙어 있어도 상품은 한 번만 나온다
     *
     * @scenario case=filter_all_of
     *
     * @effects label_filter_requires_all
     *
     * @return void 반환값 없음
     */
    public function test_duplicate_assignment_lists_product_once(): void
    {
        $product = $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $this->new), $this->new);

        $this->assertIds([$product], '?label=new');
    }

    /**
     * 꺼졌거나 없는 라벨이 섞이면 오류가 아니라 빈 결과
     *
     * @scenario case=filter_unknown
     *
     * @effects label_filter_unknown_is_empty
     *
     * @return void 반환값 없음
     */
    public function test_disabled_or_unknown_label_is_empty(): void
    {
        $off = $this->makeLabel('off', 3, false);
        $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $this->new), $off);

        foreach (['off', 'no-such', 'new,off', 'new,no-such'] as $label) {
            $this->assertIds([], '?label='.$label);
        }
    }

    /**
     * 비워 보내면 조건이 없는 것과 같다
     *
     * @scenario case=filter_unknown
     *
     * @effects label_filter_unknown_is_empty
     *
     * @return void 반환값 없음
     */
    public function test_blank_label_is_ignored(): void
    {
        $product = Product::factory()->onSale()->create();

        $this->assertIds([$product], '?label=');
    }

    /**
     * 형식·개수·길이를 넘긴 값은 422
     *
     * @param  string  $label  라벨 값
     *
     * @scenario case=filter_invalid
     *
     * @effects label_filter_rejects_malformed
     *
     * @return void 반환값 없음
     */
    #[DataProvider('invalidLabels')]
    public function test_malformed_label_is_rejected(string $label): void
    {
        $this->getJson(self::LIST.'?label='.urlencode($label))->assertUnprocessable()->assertJsonValidationErrors('label');
    }

    /**
     * 받지 않는 라벨 값
     *
     * @return array<string, array{0: string}> 라벨 값
     */
    public static function invalidLabels(): array
    {
        return [
            '빈 조각' => ['a,,b'],
            '끝 쉼표' => ['a,'],
            '대문자' => ['New'],
            '한 조각 101자' => [str_repeat('a', 101)],
            '11개' => [implode(',', array_map(fn ($n) => 'l'.$n, range(1, 11)))],
        ];
    }

    /**
     * 100자 조각과 10개(중복은 한 번)는 받는다
     *
     * @scenario case=filter_invalid
     *
     * @effects label_filter_rejects_malformed
     *
     * @return void 반환값 없음
     */
    public function test_limits_are_inclusive(): void
    {
        $this->getJson(self::LIST.'?label='.str_repeat('a', 100))->assertOk();
        $ten = implode(',', array_map(fn ($n) => 'l'.$n, range(1, 10)));
        $this->getJson(self::LIST.'?label='.$ten.',l1')->assertOk();
    }

    /**
     * 분류·품절 제외·정렬·쪽 나눔과 겹쳐 걸린다
     *
     * @scenario case=filter_combined
     *
     * @effects label_filter_combines_with_others
     *
     * @return void 반환값 없음
     */
    public function test_combines_with_category_sort_and_pagination(): void
    {
        $category = Category::create(['name' => ['ko' => '옷'], 'slug' => 'label-cat', 'is_active' => true, 'depth' => 0, 'sort_order' => 1, 'path' => '']);
        $category->update(['path' => (string) $category->id]);
        $products = [];
        foreach ([3000, 1000, 2000] as $price) {
            $product = $this->attachLabel(Product::factory()->onSale()->create(['selling_price' => $price]), $this->new);
            $product->categories()->attach($category->id, ['is_primary' => true]);
            $products[$price] = $product->id;
        }
        // 한쪽 조건에만 맞는 상품 둘 — 어느 조건이 빠져도 결과에 섞여 나온다
        $this->attachLabel(Product::factory()->onSale()->create(), $this->new);
        Product::factory()->onSale()->create(['selling_price' => 500])->categories()->attach($category->id, ['is_primary' => true]);
        $base = '?label=new&category_slug=label-cat&per_page=2';

        $first = $this->getJson(self::LIST.$base.'&sort=price_asc')->assertOk();
        $this->assertSame([$products[1000], $products[2000]], array_column($first->json('data.data'), 'id'));
        $this->assertSame(3, $this->total($first));

        $second = $this->getJson(self::LIST.$base.'&sort=price_asc&page=2')->assertOk();
        $this->assertSame([$products[3000]], array_column($second->json('data.data'), 'id'));

        foreach (['latest', 'sales', 'reviews', 'price_desc', 'default'] as $sort) {
            $this->assertSame(3, $this->total($this->getJson(self::LIST.$base.'&sort='.$sort)->assertOk()), $sort);
        }
    }

    /**
     * 목록 주소의 상품 ID 가 기대와 같은지(순서 무관) 확인한다
     *
     * @param  array<int, Product>  $expected  기대 상품
     * @param  string  $query  쿼리
     * @return void 반환값 없음
     */
    private function assertIds(array $expected, string $query): void
    {
        $response = $this->getJson(self::LIST.$query)->assertOk();
        $this->assertEqualsCanonicalizing(array_map(fn ($p) => $p->id, $expected), array_column($response->json('data.data'), 'id'), $query);
        $this->assertSame(count($expected), $this->total($response), $query);
    }

    /**
     * 응답의 총수
     *
     * @param  TestResponse  $response  응답
     * @return int 총수
     */
    private function total(TestResponse $response): int
    {
        return (int) ($response->json('data.pagination.total') ?? $response->json('data.meta.total'));
    }
}
