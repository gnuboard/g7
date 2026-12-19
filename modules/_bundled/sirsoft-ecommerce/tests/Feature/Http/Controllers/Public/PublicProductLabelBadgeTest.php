<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Listeners\SearchProductsListener;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductWishlist;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 목록·상세·통합검색·찜 응답의 라벨 뱃지가 같은 판정·같은 순서·같은 모양인지
 *
 * @scenario-manifest tests/scenarios/product-label-fixes.yaml
 */
class PublicProductLabelBadgeTest extends ModuleTestCase
{
    private Product $product;

    /** @var array<int, array{slug: string, name: string, color: string}> 기대하는 뱃지 */
    private array $expected;

    /**
     * 뒤바뀐 순서로 라벨 2개와 꺼진 라벨 1개를 붙인 상품을 만든다
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();

        $this->product = Product::factory()->onSale()->create(['name' => ['ko' => '뱃지대조상품', 'en' => 'badgecheck']]);
        foreach ([['sale', '특가', 2, true], ['off', '꺼짐', 0, false], ['fresh', '신상', 1, true]] as [$slug, $name, $sort, $active]) {
            $label = ProductLabel::create([
                'name' => ['ko' => $name, 'en' => $name],
                'color' => '#123456',
                'slug' => $slug,
                'is_active' => $active,
                'sort_order' => $sort,
            ]);
            $this->product->labelAssignments()->create(['label_id' => $label->id]);
        }
        $this->expected = [
            ['slug' => 'fresh', 'name' => '신상', 'color' => '#123456'],
            ['slug' => 'sale', 'name' => '특가', 'color' => '#123456'],
        ];
    }

    /**
     * 공개 목록
     *
     * @scenario case=badge_list
     *
     * @effects public_labels_single_rule
     *
     * @return void 반환값 없음
     */
    public function test_list_response_labels(): void
    {
        $row = collect($this->getJson('/api/modules/sirsoft-ecommerce/products?per_page=50')->assertOk()->json('data.data'))
            ->firstWhere('id', $this->product->id);

        $this->assertSame($this->expected, $row['labels']);
    }

    /**
     * 공개 상세
     *
     * @scenario case=badge_detail
     *
     * @effects public_labels_single_rule, disabled_label_hidden_on_detail
     *
     * @return void 반환값 없음
     */
    public function test_detail_response_labels(): void
    {
        $this->assertSame($this->expected, $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$this->product->id)
            ->assertOk()->json('data.labels'));
    }

    /**
     * 통합검색
     *
     * @scenario case=badge_search
     *
     * @effects public_labels_single_rule, disabled_label_hidden_on_search
     *
     * @return void 반환값 없음
     */
    public function test_search_response_labels(): void
    {
        $listener = app(SearchProductsListener::class);
        $format = new \ReflectionMethod($listener, 'formatProductResult');
        $row = $format->invoke($listener, $this->product->fresh()->load(['images', 'primaryCategory', 'brand', 'activeLabelAssignments.label']), '뱃지');

        $this->assertSame($this->expected, $row['labels']);
    }

    /**
     * 회원 찜 목록
     *
     * @scenario case=badge_wishlist
     *
     * @effects public_labels_single_rule
     *
     * @return void 반환값 없음
     */
    public function test_wishlist_response_labels(): void
    {
        $user = User::factory()->create();
        $this->product->refresh();
        ProductWishlist::create(['user_id' => $user->id, 'product_id' => $this->product->id]);

        $body = $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/wishlist')->assertOk()->json('data');
        $this->assertStringContainsString(json_encode($this->expected, JSON_UNESCAPED_UNICODE), json_encode($body, JSON_UNESCAPED_UNICODE));
    }
}
