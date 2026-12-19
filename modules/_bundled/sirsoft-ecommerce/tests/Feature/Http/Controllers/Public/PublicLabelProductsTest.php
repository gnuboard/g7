<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\LabelsProducts;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 라벨 상품 묶음 `GET products/by-label` (「라벨 상품 진열」 블록)
 *
 * @scenario-manifest tests/scenarios/public-label-products.yaml
 */
class PublicLabelProductsTest extends ModuleTestCase
{
    use LabelsProducts;

    /** 라벨 상품 묶음 주소 */
    private const URL = '/api/modules/sirsoft-ecommerce/products/by-label';

    private ProductLabel $label;

    /**
     * 라벨을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();
        $this->label = $this->makeLabel('new');
    }

    /**
     * 라벨 정보와 상품을 한 번에 주고, 상품은 공개 목록과 같은 칸을 가진다
     *
     * @scenario case=by_label_shape
     *
     * @effects by_label_same_card_fields
     *
     * @return void 반환값 없음
     */
    public function test_returns_label_and_list_shaped_products(): void
    {
        $product = $this->attachLabel(Product::factory()->onSale()->create(), $this->label);

        $data = $this->withHeaders(['Accept-Language' => 'ko'])->getJson(self::URL.'?label=new')->assertOk()->json('data');

        $this->assertSame('new', $data['label']['slug']);
        $this->assertSame('new 라벨', $data['label']['name']);
        $this->assertSame('#123456', $data['label']['color']);
        $this->assertStringEndsWith('/label/new', $data['label']['url']);
        $this->assertSame([$product->id], array_column($data['products'], 'id'));

        $list = $this->getJson('/api/modules/sirsoft-ecommerce/products')->assertOk()->json('data.data.0');
        $this->assertEqualsCanonicalizing(array_values(array_diff(array_keys($list), ['number'])), array_keys($data['products'][0]));
    }

    /**
     * 개수: 비우면 8, 24 초과는 24, 0 은 422. 주소의 쪽 번호는 영향을 주지 않는다
     *
     * @scenario case=by_label_limit
     *
     * @effects by_label_limit_rules
     *
     * @return void 반환값 없음
     */
    public function test_limit_rules(): void
    {
        Product::factory()->onSale()->count(26)->create()->each(fn (Product $p) => $this->attachLabel($p, $this->label));
        $count = fn (string $query) => count($this->getJson(self::URL.'?label=new'.$query)->assertOk()->json('data.products'));

        $this->assertSame(8, $count(''));
        $this->assertSame(8, $count('&limit='));
        $this->assertSame(3, $count('&limit=3&page=9'));
        $this->assertSame(24, $count('&limit=25'));
        $this->assertSame(24, $count('&limit=99'));
        $this->getJson(self::URL.'?label=new&limit=0')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->getJson(self::URL.'?label=new&sort=nope')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    /**
     * 정렬 5종의 순서가 공개 목록의 같은 정렬과 같다
     *
     * @scenario case=by_label_sort
     *
     * @effects by_label_sort_same_as_list
     *
     * @return void 반환값 없음
     */
    public function test_sorts_match_public_list(): void
    {
        $old = $this->attachLabel(Product::factory()->onSale()->create(['selling_price' => 2000, 'created_at' => now()->subDays(3)]), $this->label);
        $mid = $this->attachLabel(Product::factory()->onSale()->create(['selling_price' => 3000, 'created_at' => now()->subDays(2)]), $this->label);
        $new = $this->attachLabel(Product::factory()->onSale()->create(['selling_price' => 1000, 'created_at' => now()->subDay()]), $this->label);
        OrderOption::factory()->create(['product_id' => $old->id, 'quantity' => 1]);
        OrderOption::factory()->create(['product_id' => $mid->id, 'quantity' => 5]);
        ProductReview::factory()->for($old)->create(['rating' => 5, 'status' => ReviewStatus::VISIBLE->value]);

        $expected = [
            'latest' => [$new->id, $mid->id, $old->id],
            'default' => [$new->id, $mid->id, $old->id],
            'sales' => [$mid->id, $old->id, $new->id],
            'reviews' => [$old->id, $new->id, $mid->id],
            'price_asc' => [$new->id, $old->id, $mid->id],
            'price_desc' => [$mid->id, $old->id, $new->id],
        ];
        foreach ($expected as $sort => $ids) {
            $this->assertSame($ids, array_column($this->getJson(self::URL.'?label=new&sort='.$sort)->assertOk()->json('data.products'), 'id'), $sort);
            $this->assertSame($ids, array_column($this->getJson('/api/modules/sirsoft-ecommerce/products?label=new&sort='.$sort)->json('data.data'), 'id'), '목록 '.$sort);
        }
    }

    /**
     * 라벨을 비웠거나 꺼졌거나 없거나 쉼표가 들었으면 `label: null` 과 빈 상품(200)
     *
     * @scenario case=by_label_unset
     *
     * @effects by_label_null_when_unset
     *
     * @return void 반환값 없음
     */
    public function test_unset_or_unusable_label_is_null(): void
    {
        $this->attachLabel(Product::factory()->onSale()->create(), $this->label);
        $this->attachLabel(Product::factory()->onSale()->create(), $this->makeLabel('off', 2, false));

        foreach (['', '?label=', '?label=off', '?label=no-such', '?label=new,off', '?label=new,new'] as $query) {
            $this->assertSame(['label' => null, 'products' => []], $this->getJson(self::URL.$query)->assertOk()->json('data'), $query);
        }
    }

    /**
     * 유효한 라벨인데 보일 상품이 없으면 라벨은 나오고 상품만 비어 있다
     *
     * @scenario case=by_label_excludes
     *
     * @effects by_label_excludes_unlisted_and_expired
     *
     * @return void 반환값 없음
     */
    public function test_excludes_unlisted_expired_and_scheduled(): void
    {
        $this->attachLabel(Product::factory()->suspended()->create(), $this->label);
        $this->attachLabel(Product::factory()->hidden()->create(), $this->label);
        $this->attachLabel(Product::factory()->onSale()->create(), $this->label, -7, -1);
        $this->attachLabel(Product::factory()->onSale()->create(), $this->label, 1, 7);

        $data = $this->getJson(self::URL.'?label=new')->assertOk()->json('data');

        $this->assertSame('new', $data['label']['slug']);
        $this->assertSame([], $data['products']);
    }
}
