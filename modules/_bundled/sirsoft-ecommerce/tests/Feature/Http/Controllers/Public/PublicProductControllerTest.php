<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\Brand;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption;
use Modules\Sirsoft\Ecommerce\Models\ProductCommonInfo;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;
use Modules\Sirsoft\Ecommerce\Models\ProductNotice;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicyCountrySetting;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 공개 상품 API Feature 테스트
 *
 * 비로그인 사용자가 접근하는 상품 목록/상세 API 테스트
 */
class PublicProductControllerTest extends ModuleTestCase
{
    /**
     * 각 테스트 전에 공통 준비를 한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // PermissionMiddleware의 guest role 정적 캐시 초기화
        // (TestingSeeder에서 guest 역할을 생성하지만, 정적 캐시가 null로 초기화되지 않을 수 있음)
        PermissionMiddleware::clearGuestRoleCache();
    }

    // ========================================
    // index() 테스트
    // ========================================

    /**
     * 공개 상품 목록 조회 테스트 - display_status=visible 이고 판매중지가 아닌 상품만 반환
     *
     * @scenario endpoint=index
     * @effects public_product_list_shows_only_visible_products
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_returns_only_visible_products(): void
    {
        // Given: visible 상품(다양한 sales_status)과 hidden 상품 생성
        $visibleProduct = Product::factory()->onSale()->create();
        $hiddenProduct = Product::factory()->hidden()->create();
        $soldOutProduct = Product::factory()->soldOut()->create(); // visible + sold_out
        $suspendedProduct = Product::factory()->suspended()->create(); // visible + suspended

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'data',
                'pagination' => ['current_page', 'total', 'per_page', 'last_page'],
            ],
        ]);

        $data = $response->json('data.data');
        $ids = collect($data)->pluck('id')->toArray();
        $this->assertContains($visibleProduct->id, $ids);
        $this->assertNotContains($hiddenProduct->id, $ids);
        // 전시중(visible)이면 판매상태와 관계없이 표시
        $this->assertContains($soldOutProduct->id, $ids);
        // 판매중지는 목록에서 빠진다(1.4.3) — 상세 주소 직접 진입만 열린다
        $this->assertNotContains($suspendedProduct->id, $ids);
    }

    /**
     * 판매중지 상품은 공개 목록에서 빠지고 품절·출시예정은 남는다
     *
     * @scenario surface=index
     * @effects public_product_list_excludes_suspended
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_excludes_suspended_products(): void
    {
        $onSale = Product::factory()->onSale()->create();
        $soldOut = Product::factory()->soldOut()->create();
        $comingSoon = Product::factory()->create(['sales_status' => 'coming_soon', 'display_status' => 'visible']);
        $suspended = Product::factory()->suspended()->create();

        $ids = collect($this->getJson('/api/modules/sirsoft-ecommerce/products?per_page=100')->assertOk()->json('data.data'))->pluck('id')->all();

        $this->assertContains($onSale->id, $ids);
        $this->assertContains($soldOut->id, $ids);
        $this->assertContains($comingSoon->id, $ids);
        $this->assertNotContains($suspended->id, $ids);
    }

    /**
     * 카테고리 필터 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_filters_by_category
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_filters_by_category(): void
    {
        // Given: 카테고리와 상품 생성
        $category = Category::create([
            'name' => ['ko' => '전자제품', 'en' => 'Electronics'],
            'slug' => 'electronics',
            'is_active' => true,
            'depth' => 0,
            'sort_order' => 1,
            'path' => '',
        ]);
        $category->update(['path' => (string) $category->id]);

        $productInCategory = Product::factory()->onSale()->create();
        $productInCategory->categories()->attach($category->id);

        $productNotInCategory = Product::factory()->onSale()->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?category_id='.$category->id);

        // Then
        $response->assertStatus(200);
        $ids = collect($response->json('data.data'))->pluck('id')->toArray();
        $this->assertContains($productInCategory->id, $ids);
        $this->assertNotContains($productNotInCategory->id, $ids);
    }

    /**
     * U6①: category_id 필터 시 하위 카테고리 상품도 포함되는지 테스트.
     *
     * 가구 > 책상 > 의자 3단계 트리에서 상품을 의자(잎)에만 attach 후
     * 가구(루트) 필터로 조회 → 하위 의자 상품 포함. (수정 전 직접 할당만 → fail)
     *
     * @effects root_filter_includes_descendant_products
     * @return void 반환값 없음
     */
    #[Test]
    public function test_category_id_filter_includes_descendant_products(): void
    {
        [$furniture, $desk, $chair] = $this->createThreeLevelCategoryTree();

        // 상품을 잎 카테고리(의자)에만 attach
        $chairProduct = Product::factory()->onSale()->create();
        $chairProduct->categories()->attach($chair->id);

        // When: 루트(가구) 필터
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?category_id='.$furniture->id);

        // Then: 하위 의자 상품 포함
        $response->assertStatus(200);
        $ids = collect($response->json('data.data'))->pluck('id')->toArray();
        $this->assertContains($chairProduct->id, $ids);
    }

    /**
     * U6①: category_slug 필터 시 하위 카테고리 상품도 포함되는지 테스트.
     *
     * @effects slug_filter_includes_descendant_products
     * @return void 반환값 없음
     */
    #[Test]
    public function test_category_slug_filter_includes_descendant_products(): void
    {
        [$furniture, $desk, $chair] = $this->createThreeLevelCategoryTree();

        $deskProduct = Product::factory()->onSale()->create();
        $deskProduct->categories()->attach($desk->id);

        // When: 루트 slug 필터
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?category_slug='.$furniture->slug);

        // Then: 중간 책상 상품 포함
        $response->assertStatus(200);
        $ids = collect($response->json('data.data'))->pluck('id')->toArray();
        $this->assertContains($deskProduct->id, $ids);
    }

    /**
     * U6①: 형제 가지 상품은 포함되지 않는지 테스트 (과포함 가드).
     *
     * @effects sibling_branch_excluded
     * @return void 반환값 없음
     */
    #[Test]
    public function test_category_filter_excludes_sibling_branch(): void
    {
        [$furniture, $desk, $chair] = $this->createThreeLevelCategoryTree();

        // 형제 가지: 가전 (가구와 동일 레벨 루트)
        $appliance = Category::create([
            'name' => ['ko' => '가전', 'en' => 'Appliance'],
            'slug' => 'appliance',
            'is_active' => true,
            'depth' => 0,
            'sort_order' => 2,
            'path' => '',
        ]);
        $appliance->update(['path' => (string) $appliance->id]);

        $applianceProduct = Product::factory()->onSale()->create();
        $applianceProduct->categories()->attach($appliance->id);

        // When: 가구 필터
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?category_id='.$furniture->id);

        // Then: 형제 가지(가전) 상품 미포함
        $response->assertStatus(200);
        $ids = collect($response->json('data.data'))->pluck('id')->toArray();
        $this->assertNotContains($applianceProduct->id, $ids);
    }

    /**
     * U6①: 존재하지 않는 category_slug 는 빈 결과(500 아님)를 반환하는지 테스트.
     *
     * @effects unknown_slug_returns_empty
     * @return void 반환값 없음
     */
    #[Test]
    public function test_unknown_category_slug_returns_empty(): void
    {
        Product::factory()->onSale()->create();

        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?category_slug=__does_not_exist__');

        $response->assertStatus(200);
        $this->assertEmpty($response->json('data.data'));
    }

    /**
     * 가구 > 책상 > 의자 3단계 카테고리 트리를 생성합니다.
     *
     * @return array{0: Category, 1: Category, 2: Category} [가구(루트), 책상(중간), 의자(잎)]
     */
    private function createThreeLevelCategoryTree(): array
    {
        $furniture = Category::create([
            'name' => ['ko' => '가구', 'en' => 'Furniture'],
            'slug' => 'furniture',
            'is_active' => true,
            'depth' => 0,
            'sort_order' => 1,
            'path' => '',
        ]);
        $furniture->update(['path' => (string) $furniture->id]);

        $desk = Category::create([
            'name' => ['ko' => '책상', 'en' => 'Desk'],
            'slug' => 'desk',
            'parent_id' => $furniture->id,
            'is_active' => true,
            'depth' => 1,
            'sort_order' => 1,
            'path' => '',
        ]);
        $desk->update(['path' => $furniture->path.'/'.$desk->id]);

        $chair = Category::create([
            'name' => ['ko' => '의자', 'en' => 'Chair'],
            'slug' => 'chair',
            'parent_id' => $desk->id,
            'is_active' => true,
            'depth' => 2,
            'sort_order' => 1,
            'path' => '',
        ]);
        $chair->update(['path' => $desk->path.'/'.$chair->id]);

        return [$furniture, $desk, $chair];
    }

    /**
     * 최신순 기본 정렬 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_default_sort_is_latest
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_default_sort_is_latest(): void
    {
        // Given
        $olderProduct = Product::factory()->onSale()->create(['created_at' => now()->subDay()]);
        $newerProduct = Product::factory()->onSale()->create(['created_at' => now()]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertGreaterThanOrEqual(2, count($data));
        // 최신순이므로 newer가 먼저
        $ids = collect($data)->pluck('id')->toArray();
        $newerIdx = array_search($newerProduct->id, $ids);
        $olderIdx = array_search($olderProduct->id, $ids);
        $this->assertLessThan($olderIdx, $newerIdx);
    }

    /**
     * 가격 오름차순 정렬 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_sorts_by_price_asc
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_sort_by_price_asc(): void
    {
        // Given
        $expensiveProduct = Product::factory()->onSale()->create(['selling_price' => 100000]);
        $cheapProduct = Product::factory()->onSale()->create(['selling_price' => 10000]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?sort=price_asc');

        // Then
        $response->assertStatus(200);
        $ids = collect($response->json('data.data'))->pluck('id')->toArray();
        $cheapIdx = array_search($cheapProduct->id, $ids);
        $expensiveIdx = array_search($expensiveProduct->id, $ids);
        $this->assertLessThan($expensiveIdx, $cheapIdx);
    }

    /**
     * 키워드 검색 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_searches_by_keyword
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_search_by_keyword(): void
    {
        // Given
        $matchProduct = Product::factory()->onSale()->create([
            'name' => ['ko' => '삼성 갤럭시 노트', 'en' => 'Samsung Galaxy Note'],
        ]);
        $noMatchProduct = Product::factory()->onSale()->create([
            'name' => ['ko' => '일반 상품', 'en' => 'Normal Product'],
        ]);

        // MySQL InnoDB FULLTEXT cache 플러시 (MATCH × weight DOUBLE overflow 방지)
        DB::statement('ALTER TABLE g7_ecommerce_products ENGINE=InnoDB');

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?search=갤럭시');

        // Then
        $response->assertStatus(200);
        $ids = collect($response->json('data.data'))->pluck('id')->toArray();
        $this->assertContains($matchProduct->id, $ids);
        $this->assertNotContains($noMatchProduct->id, $ids);
    }

    /**
     * 페이지네이션 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_paginates
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_pagination(): void
    {
        // Given: 5개 상품 생성
        Product::factory()->onSale()->count(5)->create();

        // When: per_page=2로 요청
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products?per_page=2');

        // Then
        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data.data'));
        $this->assertEquals(5, $response->json('data.pagination.total'));
        $this->assertEquals(3, $response->json('data.pagination.last_page'));
    }

    // ========================================
    // popular() 테스트
    // ========================================

    /**
     * 인기 상품 조회 테스트
     *
     * @scenario endpoint=popular
     * @effects public_popular_products_are_returned
     * @return void 반환값 없음
     */
    #[Test]
    public function test_popular_returns_products(): void
    {
        // Given
        Product::factory()->onSale()->count(3)->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/popular');

        // Then
        $response->assertStatus(200);
        $response->assertJsonStructure(['success', 'data']);
    }

    /**
     * 인기 상품 limit 파라미터 테스트
     *
     * @scenario endpoint=popular
     * @effects public_popular_products_respect_limit
     * @return void 반환값 없음
     */
    #[Test]
    public function test_popular_respects_limit(): void
    {
        // Given
        Product::factory()->onSale()->count(5)->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/popular?limit=2');

        // Then
        $response->assertStatus(200);
        $this->assertLessThanOrEqual(2, count($response->json('data')));
    }

    // ========================================
    // new() 테스트
    // ========================================

    /**
     * 신상품 조회 테스트
     *
     * @scenario endpoint=new
     * @effects public_new_products_are_latest_first
     * @return void 반환값 없음
     */
    #[Test]
    public function test_new_returns_latest_products(): void
    {
        // Given
        $older = Product::factory()->onSale()->create(['created_at' => now()->subDays(5)]);
        $newer = Product::factory()->onSale()->create(['created_at' => now()]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/new');

        // Then
        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('id')->toArray();
        // 최신이 먼저
        $newerIdx = array_search($newer->id, $ids);
        $olderIdx = array_search($older->id, $ids);
        $this->assertLessThan($olderIdx, $newerIdx);
    }

    // ========================================
    // recent() 테스트
    // ========================================

    /**
     * 최근 본 상품 조회 테스트
     *
     * @scenario endpoint=recent
     * @effects public_recent_products_follow_requested_ids
     * @return void 반환값 없음
     */
    #[Test]
    public function test_recent_returns_products_by_ids(): void
    {
        // Given
        $product1 = Product::factory()->onSale()->create();
        $product2 = Product::factory()->onSale()->create();
        $product3 = Product::factory()->onSale()->create();

        // When: product2, product1 순서로 요청
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/recent?ids='.$product2->id.','.$product1->id);

        // Then
        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('id')->toArray();
        $this->assertContains($product1->id, $ids);
        $this->assertContains($product2->id, $ids);
        $this->assertNotContains($product3->id, $ids);
    }

    /**
     * 빈 ids 파라미터 시 빈 배열 반환 테스트
     *
     * @scenario endpoint=recent
     * @effects public_recent_products_follow_requested_ids
     * @return void 반환값 없음
     */
    #[Test]
    public function test_recent_returns_empty_when_no_ids(): void
    {
        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/recent');

        // Then
        $response->assertStatus(200);
        $this->assertEmpty($response->json('data'));
    }

    /**
     * 숨겨진 상품은 recent에서도 제외 테스트
     *
     * @scenario endpoint=recent
     * @effects public_recent_products_exclude_hidden
     * @return void 반환값 없음
     */
    #[Test]
    public function test_recent_excludes_hidden_products(): void
    {
        // Given
        $visible = Product::factory()->onSale()->create();
        $hidden = Product::factory()->hidden()->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/recent?ids='.$visible->id.','.$hidden->id);

        // Then
        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('id')->toArray();
        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($hidden->id, $ids);
    }

    // ========================================
    // show() 테스트
    // ========================================

    /**
     * 상품 상세 조회 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_returns_visible_product
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_visible_product(): void
    {
        // Given
        $product = Product::factory()->onSale()->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $product->id);
    }

    /**
     * 상품 상세를 product_code(상품코드)로 조회할 수 있다 (라우팅 code 전환)
     *
     * @scenario endpoint=show
     * @effects public_product_detail_resolves_product_code
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_product_by_product_code(): void
    {
        // Given: product_code 를 가진 상품
        $product = Product::factory()->onSale()->create();
        $this->assertNotEmpty($product->product_code);

        // When: 숫자 id 가 아닌 product_code 로 상세 조회
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->product_code);

        // Then: 동일 상품이 반환되고 응답에 product_code 노출
        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $product->id);
        $response->assertJsonPath('data.product_code', $product->product_code);
    }

    /**
     * 상품 상세 조회 시 PublicProductResource 필드 구조 검증 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_resource_fields
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_public_product_resource_fields(): void
    {
        // Given
        $product = Product::factory()->onSale()->create([
            'list_price' => 50000,
            'selling_price' => 40000,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'id',
                'name',
                'name_localized',
                'product_code',
                'sku',
                'list_price',
                'list_price_formatted',
                'selling_price',
                'selling_price_formatted',
                'discount_rate',
                'multi_currency_list_price',
                'multi_currency_selling_price',
                'stock_quantity',
                'min_purchase_qty',
                'max_purchase_qty',
                'sales_status',
                'sales_status_label',
                'shipping_policy_id',
                'free_shipping',
                'shipping_fee_formatted',
                'short_description',
                'description',
                'description_mode',
                'has_options',
                'option_groups',
                'is_wishlisted',
                'thumbnail_url',
            ],
        ]);

        // 가격 포맷 검증
        $data = $response->json('data');
        $this->assertStringContainsString('50,000', $data['list_price_formatted']);
        $this->assertStringContainsString('40,000', $data['selling_price_formatted']);
        $this->assertEquals(20, $data['discount_rate']); // (50000-40000)/50000*100 = 20%
        $this->assertFalse($data['is_wishlisted']);
    }

    /**
     * 상품 상세 조회 시 배송정책 정보 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_related_blocks
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_shipping_policy(): void
    {
        // Given: 배송정책 + 국가별 설정 (리팩토링된 구조 — charge_policy/base_fee 는 country setting 소속)
        $shippingPolicy = ShippingPolicy::create([
            'name' => ['ko' => '기본 배송', 'en' => 'Standard Shipping'],
            'is_active' => true,
            'sort_order' => 1,
        ]);
        ShippingPolicyCountrySetting::create([
            'shipping_policy_id' => $shippingPolicy->id,
            'country_code' => 'KR',
            'shipping_method' => 'parcel',
            'currency_code' => 'KRW',
            'charge_policy' => 'conditional_free',
            'base_fee' => 3000,
            'free_threshold' => 50000,
            'is_active' => true,
        ]);
        $product = Product::factory()->onSale()->create([
            'shipping_policy_id' => $shippingPolicy->id,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then — 리소스가 shipping_policy 오브젝트를 반환 (charge_policy 는 country setting 이관)
        $response->assertStatus(200);
        $this->assertEquals($shippingPolicy->id, $response->json('data.shipping_policy_id'));
        $this->assertNotNull($response->json('data.shipping_policy.name'));
    }

    /**
     * 상품 상세 조회 시 상품정보제공고시 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_related_blocks
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_product_notice(): void
    {
        // Given: 상품정보제공고시가 있는 상품 (다국어 name/content 형식)
        $product = Product::factory()->onSale()->create();
        ProductNotice::create([
            'product_id' => $product->id,
            'values' => [
                ['name' => ['ko' => '소재', 'en' => 'Material'], 'content' => ['ko' => '면 100%', 'en' => 'Cotton 100%']],
                ['name' => ['ko' => '사이즈', 'en' => 'Size'], 'content' => ['ko' => 'S, M, L, XL', 'en' => 'S, M, L, XL']],
            ],
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id, [
            'Accept-Language' => 'ko',
        ]);

        // Then
        $response->assertStatus(200);
        $notice = $response->json('data.notice');
        $this->assertNotNull($notice);
        $this->assertCount(2, $notice['values']);
        $this->assertEquals('소재', $notice['values'][0]['label']);
        $this->assertEquals('면 100%', $notice['values'][0]['value']);
        $this->assertEquals('사이즈', $notice['values'][1]['label']);
    }

    /**
     * 상품 상세 조회 시 공통정보 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_related_blocks
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_common_info(): void
    {
        // Given: 공통정보가 있는 상품
        $commonInfo = ProductCommonInfo::create([
            'name' => ['ko' => '교환/반품 안내', 'en' => 'Return Policy'],
            'content' => ['ko' => '<p>교환/반품은 7일 이내 가능합니다.</p>', 'en' => '<p>Returns within 7 days.</p>'],
            'content_mode' => 'html',
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::factory()->onSale()->create([
            'common_info_id' => $commonInfo->id,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $data = $response->json('data.common_info');
        $this->assertNotNull($data);
        $this->assertNotEmpty($data['name']);
        $this->assertNotEmpty($data['content']);
        $this->assertEquals('html', $data['content_mode']);
    }

    /**
     * 상품 상세 조회 시 배송/고시/공통정보 없으면 null 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_related_blocks_null_when_missing
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_null_for_missing_relations(): void
    {
        // Given: 관계 없는 상품
        $product = Product::factory()->onSale()->create([
            'shipping_policy_id' => null,
            'common_info_id' => null,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $this->assertNull($response->json('data.shipping_policy'));
        $this->assertNull($response->json('data.notice'));
        $this->assertNull($response->json('data.common_info'));
    }

    /**
     * 숨겨진 상품 상세 조회 시 404 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_hidden_returns_404
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_404_for_hidden_product(): void
    {
        // Given
        $product = Product::factory()->hidden()->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(404);
    }

    /**
     * 상품 상세 조회 시 브랜드명 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_brand_name
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_brand_name(): void
    {
        // Given: 브랜드가 있는 상품
        $brand = Brand::create([
            'name' => ['ko' => '나이키', 'en' => 'Nike'],
            'slug' => 'nike',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::factory()->onSale()->create([
            'brand_id' => $brand->id,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $expectedName = app()->getLocale() === 'ko' ? '나이키' : 'Nike';
        $this->assertEquals($expectedName, $response->json('data.brand_name'));
    }

    /**
     * 상품 상세 조회 시 브랜드 없으면 brand_name이 null인지 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_brand_name
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_null_brand_name_when_no_brand(): void
    {
        // Given
        $product = Product::factory()->onSale()->create(['brand_id' => null]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $this->assertNull($response->json('data.brand_name'));
    }

    /**
     * 상품 상세 조회 시 수량 제한 필드 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_purchase_limits
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_purchase_quantity_limits(): void
    {
        // Given
        $product = Product::factory()->onSale()->create([
            'min_purchase_qty' => 2,
            'max_purchase_qty' => 10,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $this->assertEquals(2, $response->json('data.min_purchase_qty'));
        $this->assertEquals(10, $response->json('data.max_purchase_qty'));
    }

    /**
     * 상품 상세 조회 시 라벨 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_labels
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_labels(): void
    {
        // Given
        $label = ProductLabel::create([
            'name' => ['ko' => 'BEST', 'en' => 'BEST'],
            'color' => '#FF0000',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::factory()->onSale()->create();
        ProductLabelAssignment::create([
            'product_id' => $product->id,
            'label_id' => $label->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $labels = $response->json('data.labels');
        $this->assertNotEmpty($labels);
        $this->assertEquals('BEST', $labels[0]['name']);
        $this->assertEquals('#FF0000', $labels[0]['color']);
    }

    /**
     * 상품 상세 조회 시 추가옵션 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_additional_options
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_additional_options(): void
    {
        // Given
        $product = Product::factory()->onSale()->create();
        ProductAdditionalOption::create([
            'product_id' => $product->id,
            'name' => ['ko' => '각인 문구', 'en' => 'Engraving Text'],
            'is_required' => true,
            'sort_order' => 1,
        ]);
        ProductAdditionalOption::create([
            'product_id' => $product->id,
            'name' => ['ko' => '선물 메시지', 'en' => 'Gift Message'],
            'is_required' => false,
            'sort_order' => 2,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $options = $response->json('data.additional_options');
        $this->assertCount(2, $options);
        $expectedFirst = app()->getLocale() === 'ko' ? '각인 문구' : 'Engraving Text';
        $this->assertEquals($expectedFirst, $options[0]['name']);
        $this->assertTrue($options[0]['is_required']);
        $this->assertFalse($options[1]['is_required']);
    }

    /**
     * 상품 상세 조회 시 notice values가 배열 형태로 변환되는지 테스트 (객체→배열)
     *
     * @scenario endpoint=show
     * @effects public_product_detail_notice_values_are_arrays
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_notice_values_as_array_when_stored_as_object(): void
    {
        // Given: values 는 [{name, content}, ...] 구조 (리팩토링된 다국어 스키마)
        $product = Product::factory()->onSale()->create();
        ProductNotice::create([
            'product_id' => $product->id,
            'values' => [
                ['name' => '원산지', 'content' => '대한민국'],
                ['name' => '제조자', 'content' => '(주)삼성'],
            ],
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then — Resource 는 name/content 를 label/value 로 프론트 스펙 변환
        $response->assertStatus(200);
        $values = $response->json('data.notice.values');
        $this->assertIsArray($values);
        $this->assertCount(2, $values);
        $this->assertEquals('원산지', $values[0]['label']);
        $this->assertEquals('대한민국', $values[0]['value']);
        $this->assertEquals('제조자', $values[1]['label']);
        $this->assertEquals('(주)삼성', $values[1]['value']);
    }

    /**
     * 상품 상세 조회 시 description_mode 반환 테스트
     *
     * @scenario endpoint=show
     * @effects public_product_detail_carries_description_mode
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_description_mode(): void
    {
        // Given: HTML 모드 상품
        $htmlProduct = Product::factory()->onSale()->create([
            'description_mode' => 'html',
            'description' => ['ko' => '<p>HTML 설명</p>', 'en' => '<p>HTML description</p>'],
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$htmlProduct->id);

        // Then
        $response->assertStatus(200);
        $response->assertJsonPath('data.description_mode', 'html');

        // Given: text 모드 상품 (기본값)
        $textProduct = Product::factory()->onSale()->create([
            'description_mode' => 'text',
            'description' => ['ko' => '텍스트 설명', 'en' => 'Text description'],
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$textProduct->id);

        // Then
        $response->assertStatus(200);
        $response->assertJsonPath('data.description_mode', 'text');
    }

    /**
     * 인증 없이 접근 가능한지 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_api_open_without_authentication
     * @return void 반환값 없음
     */
    #[Test]
    public function test_public_api_accessible_without_authentication(): void
    {
        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
    }

    // ========================================
    // 라벨 관련 테스트
    // ========================================

    /**
     * 상품 목록에 활성 라벨이 포함되는지 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_carries_active_labels_only
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_returns_active_labels(): void
    {
        // Given: 활성 라벨이 할당된 상품
        $label = ProductLabel::create([
            'name' => ['ko' => '신상품', 'en' => 'NEW'],
            'color' => '#FF5733',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::factory()->onSale()->create();
        ProductLabelAssignment::create([
            'product_id' => $product->id,
            'label_id' => $label->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        $data = collect($response->json('data.data'))->firstWhere('id', $product->id);
        $this->assertNotNull($data);
        $this->assertNotEmpty($data['labels']);
        // locale에 따라 'ko' 또는 'en' 값이 반환됨
        $expectedName = app()->getLocale() === 'ko' ? '신상품' : 'NEW';
        $this->assertEquals($expectedName, $data['labels'][0]['name']);
        $this->assertEquals('#FF5733', $data['labels'][0]['color']);
    }

    /**
     * 비활성 라벨은 제외되는지 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_carries_active_labels_only
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_excludes_inactive_labels(): void
    {
        // Given: 비활성 라벨
        $inactiveLabel = ProductLabel::create([
            'name' => ['ko' => '비활성', 'en' => 'Inactive'],
            'color' => '#000000',
            'is_active' => false,
            'sort_order' => 1,
        ]);
        $product = Product::factory()->onSale()->create();
        ProductLabelAssignment::create([
            'product_id' => $product->id,
            'label_id' => $inactiveLabel->id,
            'start_date' => null,
            'end_date' => null,
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        $data = collect($response->json('data.data'))->firstWhere('id', $product->id);
        $this->assertNotNull($data);
        $this->assertEmpty($data['labels']);
    }

    /**
     * 기간 만료된 라벨 할당은 제외되는지 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_carries_active_labels_only
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_excludes_expired_label_assignments(): void
    {
        // Given: 기간이 만료된 라벨 할당
        $label = ProductLabel::create([
            'name' => ['ko' => '만료', 'en' => 'Expired'],
            'color' => '#999999',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::factory()->onSale()->create();
        ProductLabelAssignment::create([
            'product_id' => $product->id,
            'label_id' => $label->id,
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDay(),
        ]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        $data = collect($response->json('data.data'))->firstWhere('id', $product->id);
        $this->assertNotNull($data);
        $this->assertEmpty($data['labels']);
    }

    /**
     * 판매 상태 정보가 목록에 포함되는지 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_carries_sales_status_fields
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_returns_sales_status_fields(): void
    {
        // Given
        $product = Product::factory()->onSale()->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        $data = collect($response->json('data.data'))->firstWhere('id', $product->id);
        $this->assertNotNull($data);
        $this->assertEquals('on_sale', $data['sales_status']);
        $this->assertNotEmpty($data['sales_status_label']);
    }

    /**
     * 상품 목록에 rating_avg, review_count 필드가 포함되는지 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_carries_rating_fields
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_returns_rating_avg_and_review_count_fields(): void
    {
        // Given: 상품 + visible 리뷰 2개(별점 4, 5) + hidden 리뷰 1개(별점 1)
        $product = Product::factory()->onSale()->create();
        ProductReview::factory()->for($product)->create(['rating' => 4, 'status' => ReviewStatus::VISIBLE->value]);
        ProductReview::factory()->for($product)->create(['rating' => 5, 'status' => ReviewStatus::VISIBLE->value]);
        ProductReview::factory()->for($product)->create(['rating' => 1, 'status' => ReviewStatus::HIDDEN->value]);

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        // 상품 목록 API 는 data.data 에 paginated 리스트를 반환 (ProductCollection)
        $data = collect($response->json('data.data'))->firstWhere('id', $product->id);
        $this->assertNotNull($data);

        // visible 리뷰 2개만 집계 (hidden 제외)
        $this->assertEquals(2, $data['review_count']);
        // 평균: (4+5)/2 = 4.5
        $this->assertEquals(4.5, $data['rating_avg']);
    }

    /**
     * 리뷰 없는 상품의 rating_avg=0.0, review_count=0 반환 테스트
     *
     * @scenario endpoint=index
     * @effects public_product_list_carries_rating_fields
     * @return void 반환값 없음
     */
    #[Test]
    public function test_index_returns_zero_rating_when_no_reviews(): void
    {
        // Given: 리뷰 없는 상품
        $product = Product::factory()->onSale()->create();

        // When
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products');

        // Then
        $response->assertStatus(200);
        $data = collect($response->json('data.data'))->firstWhere('id', $product->id);
        $this->assertNotNull($data);
        $this->assertEquals(0, $data['review_count']);
        $this->assertEquals(0.0, $data['rating_avg']);
    }

    // ========================================
    // abilities.can_update 게이트 테스트
    // 유저 상품 상세에서 관리자 상품 수정 화면 진입 크로스링크 노출 여부
    // ========================================

    /**
     * 상품 수정 권한(sirsoft-ecommerce.products.update) 보유자는 abilities.can_update = true
     *
     * @scenario link=user_product_to_admin_edit, permitted=true
     *
     * @effects product_edit_gate_true_shows_link
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_can_update_true_for_product_update_permission_holder(): void
    {
        // Given: visible 상품 + 상품 수정 권한 보유 관리자
        $product = Product::factory()->onSale()->create();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.update']);

        // 공개 상품 상세는 `permission:user,sirsoft-ecommerce.user-products.read` 로 가드된다.
        // createAdminUser 는 admin 타입 권한만 부여하므로 user 역할을 함께 붙여야 라우트를 통과한다
        // (운영에서도 관리자는 사용자 페이지 열람 권한을 함께 보유). can_update 게이트는
        // 라우트 통과 뒤 products.update 보유 여부로 판정된다.
        $admin->roles()->attach(Role::where('identifier', 'user')->firstOrFail()->id);

        // When: 권한 보유자가 유저 상품 상세 조회
        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then: abilities.can_update = true
        $response->assertStatus(200);
        $this->assertTrue($response->json('data.abilities.can_update'));
    }

    /**
     * 상품 수정 권한 미보유 일반 사용자는 abilities.can_update = false
     *
     * @scenario link=user_product_to_admin_edit, permitted=false
     *
     * @effects product_edit_gate_false_hides_link
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_can_update_false_for_regular_user(): void
    {
        // Given
        $product = Product::factory()->onSale()->create();
        $user = $this->createUser();

        // When
        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $this->assertFalse($response->json('data.abilities.can_update'));
    }

    /**
     * 비로그인(게스트)은 abilities.can_update = false
     *
     * @scenario link=user_product_to_admin_edit, permitted=false
     * @effects product_edit_gate_false_hides_link
     * @return void 반환값 없음
     */
    #[Test]
    public function test_show_returns_can_update_false_for_guest(): void
    {
        // Given
        $product = Product::factory()->onSale()->create();

        // When: 비로그인 조회
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id);

        // Then
        $response->assertStatus(200);
        $this->assertFalse($response->json('data.abilities.can_update'));
    }
}
