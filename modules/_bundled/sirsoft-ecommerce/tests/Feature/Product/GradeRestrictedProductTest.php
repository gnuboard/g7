<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Product;

use App\Enums\PermissionType;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionSectionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\ClaimReasonFaultTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Listeners\SearchProductsListener;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\ClaimReason;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderAddress;
use Modules\Sirsoft\Ecommerce\Models\OrderExchange;
use Modules\Sirsoft\Ecommerce\Models\OrderShipping;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ProductWishlist;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Seo\EcommerceSitemapContributor;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\OrderExchangeService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\AssertsClaimExceptions;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimAdjustmentOrders;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout\PlacesCheckoutOrders;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 등급 전용 상품 — 보이되 구매 불가: 담기 422·주문 생성 거절·교환 거절.
 * 숨기기(S28): 목록·검색·건수·분류 수·기획전·관련·찜·사이트맵에서 0, 상세는 200 + 잠금 응답.
 *
 * 등급: 일반(가입, rank 1) · 골드(rank 2). 상품은 골드 이상만 살 수 있고(visible_locked) 일반 회원에게는 보이되 잠긴다.
 */
class GradeRestrictedProductTest extends ModuleTestCase
{
    use AssertsClaimExceptions;
    use BuildsClaimAdjustmentOrders;
    use PlacesCheckoutOrders;

    protected MemberGrade $basic;

    protected MemberGrade $gold;

    /**
     * 테스트마다 일반(가입 기본)·골드 등급과 주문서 준비물을 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        MemberGrade::query()->delete();
        $this->basic = MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $this->gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 2]);
        app(MemberGradeService::class)->forget();
        $this->prepareCheckout();
    }

    /**
     * 주문서 항목 정의 메모와 시험 통화 설정을 비운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->forgetCheckoutMemo();
        $this->clearTestCurrencySettings();
        parent::tearDown();
    }

    /**
     * 회원에게 등급을 준다.
     *
     * @param  User  $user  회원
     * @param  MemberGrade  $grade  등급
     * @return User 회원
     */
    private function withGrade(User $user, MemberGrade $grade): User
    {
        UserGrade::query()->updateOrCreate(['user_id' => $user->id], ['grade_id' => $grade->id, 'assigned_at' => now()]);
        app(MemberGradeService::class)->forget($user->id);

        return $user;
    }

    /**
     * 골드 이상만 살 수 있는(보이되 잠금) 판매중 상품과 옵션.
     *
     * @return ProductOption 옵션 (상품 관계 포함)
     */
    private function lockedOption(): ProductOption
    {
        $product = ProductFactory::new()->onSale()->create([
            'list_price' => 15000, 'selling_price' => 15000, 'shipping_policy_id' => null,
            'min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'visible_locked',
        ]);

        return ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 50, 'is_active' => true, 'is_default' => true]);
    }

    /**
     * 장바구니 담기 요청.
     *
     * @param  User  $user  회원
     * @param  ProductOption  $option  옵션
     * @return TestResponse 응답
     */
    private function addToCart(User $user, ProductOption $option): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/modules/sirsoft-ecommerce/cart', [
            'product_id' => $option->product_id,
            'items' => [['product_option_id' => $option->id, 'quantity' => 1]],
        ], ['X-Cart-Key' => 'ck_'.strtolower(Str::random(32)), 'Accept-Language' => 'ko']);
    }

    /**
     * 등급이 모자란 회원이 등급 전용 상품을 담으면 422(사유 grade_restricted)이고, 등급이 되는 회원은 담긴다.
     *
     * @scenario case=grade_restricted_cart_add_422
     *
     * @effects grade_restricted_cart_add_422
     *
     * @return void 반환값 없음
     */
    public function test_cart_add_is_rejected_422_for_lower_grade(): void
    {
        $option = $this->lockedOption();
        $basicMember = $this->withGrade($this->createUser(), $this->basic);

        $response = $this->addToCart($basicMember, $option);

        $response->assertStatus(422)->assertJsonPath('errors.code', 'cart_unavailable');
        $this->assertSame('grade_restricted', $response->json('errors.unavailable_items.0.reason'));

        $goldMember = $this->withGrade($this->createUser(), $this->gold);
        $this->assertTrue($this->addToCart($goldMember, $option)->isSuccessful(), '골드 회원은 담긴다');
    }

    /**
     * 담은 뒤 등급이 내려가면 장바구니 줄이 `grade_restriction.purchasable=false` 와 최소 등급 이름을 실어 화면이 체크를 막고
     * 「○○ 등급부터 구매할 수 있어요 — 주문에서 빠집니다」 를 보이고(V7), 등급이 되면 purchasable=true 다.
     *
     * @scenario case=grade_restricted_cart_row_locked
     *
     * @effects grade_restricted_cart_row_locked
     *
     * @return void 반환값 없음
     */
    public function test_cart_row_is_locked_after_demotion(): void
    {
        $option = $this->lockedOption();
        $member = $this->withGrade($this->createUser(), $this->gold);
        $this->actingAs($member, 'sanctum')->postJson('/api/modules/sirsoft-ecommerce/cart', [
            'product_id' => $option->product_id,
            'items' => [['product_option_id' => $option->id, 'quantity' => 1]],
        ])->assertSuccessful();

        $this->actingAs($member, 'sanctum')->getJson('/api/modules/sirsoft-ecommerce/cart')->assertOk()
            ->assertJsonPath('data.items.0.grade_restriction.purchasable', true);

        $this->withGrade($member, $this->basic);
        $this->actingAs($member, 'sanctum')->getJson('/api/modules/sirsoft-ecommerce/cart')->assertOk()
            ->assertJsonPath('data.items.0.grade_restriction.purchasable', false)
            ->assertJsonPath('data.items.0.grade_restriction.min_grade_name', '골드');
    }

    /**
     * 등급이 내려가 살 수 없게 된 줄(V7 「주문에서 빠집니다」)은 장바구니 합계에 들어가지 않는다 — 선택 id 없이(첫 조회) 받아도,
     * 선택 id 에 그 줄이 들어 있어도 합계는 살 수 있는 줄(10,000)만이다. 응답 items 에는 남아 화면이 잠긴 줄로 보인다.
     *
     * @scenario case=grade_restricted_cart_row_locked
     *
     * @effects grade_restricted_cart_row_excluded_from_total
     *
     * @return void 반환값 없음
     */
    public function test_cart_total_excludes_grade_restricted_row(): void
    {
        $locked = $this->lockedOption();
        $plainProduct = ProductFactory::new()->onSale()->create(['list_price' => 10000, 'selling_price' => 10000, 'shipping_policy_id' => null]);
        $plain = ProductOptionFactory::new()->forProduct($plainProduct)->create(['price_adjustment' => 0, 'stock_quantity' => 50, 'is_active' => true, 'is_default' => true]);
        $member = $this->withGrade($this->createUser(), $this->gold);
        $this->addToCart($member, $locked)->assertSuccessful();
        $this->addToCart($member, $plain)->assertSuccessful();
        $this->withGrade($member, $this->basic);

        $first = $this->actingAs($member, 'sanctum')->postJson('/api/modules/sirsoft-ecommerce/cart/query', [])->assertOk();
        $this->assertCount(2, $first->json('data.items'), '잠긴 줄도 목록에는 남는다');
        $this->assertSame(10000, (int) $first->json('data.calculation.summary.subtotal'), '첫 조회 합계에 잠긴 줄이 없다');

        $selected = $this->actingAs($member, 'sanctum')->postJson('/api/modules/sirsoft-ecommerce/cart/query', ['selected_ids' => $first->json('data.item_ids')])->assertOk();
        $this->assertSame(10000, (int) $selected->json('data.calculation.summary.subtotal'), '선택 id 에 잠긴 줄이 있어도 합계에서 빠진다');
    }

    /**
     * 주문서에 등급 전용 상품이 남아 있어도(예: 담은 뒤 등급이 내려감) 주문 생성은 422 로 거절되고 주문이 만들어지지 않는다.
     *
     * @scenario case=grade_restricted_order_create_rejected
     *
     * @effects grade_restricted_order_create_rejected
     *
     * @return void 반환값 없음
     */
    public function test_order_create_is_rejected_for_lower_grade(): void
    {
        $option = $this->lockedOption();
        $member = $this->withGrade($this->createUser(), $this->basic);
        $line = ['product_id' => $option->product_id, 'product_option_id' => $option->id, 'quantity' => 1];
        TempOrder::create([
            'user_id' => $member->id,
            'cart_key' => $this->cartKey,
            'items' => [$line],
            'calculation_result' => [
                'items' => [$line + ['unit_price' => 15000, 'subtotal' => 15000, 'final_amount' => 15000]],
                'summary' => ['subtotal' => 15000, 'total_discount' => 0, 'total_shipping' => 0, 'payment_amount' => 15000, 'final_amount' => 15000],
            ],
            'expires_at' => now()->addMinutes(30),
        ]);
        $before = Order::query()->count();

        $response = $this->placeOrder($member);

        $response->assertStatus(422)->assertJsonPath('errors.code', 'cart_unavailable');
        $this->assertSame('grade_restricted', $response->json('errors.unavailable_items.0.reason'));
        $this->assertSame($before, Order::query()->count(), '주문이 만들어지지 않는다');
    }

    /**
     * 교환받을 옵션이 등급 전용 상품이면 신청자 등급이 모자랄 때 교환 신청이 거절되고(claim_new_option_invalid), 등급이 되면 접수된다.
     *
     * @scenario case=grade_restricted_exchange_rejected
     *
     * @effects grade_restricted_exchange_rejected
     *
     * @return void 반환값 없음
     */
    public function test_exchange_to_grade_restricted_product_is_rejected_for_lower_grade(): void
    {
        $this->setupTestCurrencySettings();
        ClaimReason::firstOrCreate(['type' => 'exchange', 'code' => 'size_mismatch'], [
            'name' => ['ko' => 'size_mismatch', 'en' => 'size_mismatch'], 'fault_type' => ClaimReasonFaultTypeEnum::CUSTOMER,
            'is_user_selectable' => true, 'is_active' => true, 'sort_order' => 0,
        ]);
        $policy = $this->createClaimShippingPolicy();
        $order = $this->deliveredClaimOrder($policy);
        $this->withGrade(User::find($order->user_id), $this->basic);
        /** @var Product $product */
        $product = $order->options->first()->product;
        $target = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => false, 'is_active' => true]);
        $product->forceFill(['min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'visible_locked'])->save();
        $service = app(OrderExchangeService::class);
        $payload = fn (Order $o) => [
            'items' => $o->options->map(fn ($opt) => ['order_option_id' => $opt->id, 'quantity' => (int) $opt->quantity, 'new_product_option_id' => $target->id])->all(),
            'reason_code' => 'size_mismatch', 'charge_method' => null, 'requested_by' => $o->user_id, 'redelivery_address' => null,
        ];

        $this->assertClaimException('claim_new_option_invalid', fn () => $service->requestExchange($order, $payload($order)));
        $this->assertSame(0, OrderExchange::query()->where('order_id', $order->id)->count());

        $this->withGrade(User::find($order->user_id), $this->gold);
        $fresh = $order->fresh(['options', 'shippings', 'payment', 'shippingAddress']);
        $this->assertInstanceOf(OrderExchange::class, $service->requestExchange($fresh, $payload($fresh)), '골드 회원이면 접수된다');
    }

    /**
     * 숨기기 표면 — 표면 이름 하나씩.
     *
     * @return array<string, array{0: string}> 표면 이름
     */
    public static function hiddenSurfaces(): array
    {
        return [
            'list' => ['list'],
            'search' => ['search'],
            'search_count' => ['search_count'],
            'category_tree_count' => ['category_tree_count'],
            'category_show_count' => ['category_show_count'],
            'exhibition_section' => ['exhibition_section'],
            'exhibition_section_count' => ['exhibition_section_count'],
            'related' => ['related'],
            'wishlist' => ['wishlist'],
            'sitemap' => ['sitemap'],
        ];
    }

    /**
     * 「숨기기」 등급 전용 상품은 표면마다 등급이 모자란 회원·비회원에게 0 건이고, 등급이 되는 회원에게는 같은 표면에 보인다(양성 대조).
     * 골드 회원이 먼저 조회해 캐시가 있는 표면(분류 트리·관련 상품)도 뒤이은 하위 등급·비회원에게 숨김 상품이 새지 않는다.
     *
     * @scenario case=grade_hidden_product_zero_on_every_surface
     *
     * @effects grade_hidden_product_zero_on_every_surface
     *
     * @param  string  $surface  표면 이름
     * @return void 반환값 없음
     */
    #[DataProvider('hiddenSurfaces')]
    public function test_hidden_product_is_zero_on_every_surface_for_lower_grade(string $surface): void
    {
        $this->allowProductRead();
        $category = Category::create(['name' => ['ko' => '숨김 분류'], 'slug' => 'hidden-surface', 'is_active' => true, 'depth' => 0, 'sort_order' => 1, 'path' => '']);
        $category->update(['path' => (string) $category->id]);
        $open = ProductFactory::new()->onSale()->create(['product_code' => 'HIDSURF-OPEN', 'selling_price' => 10000, 'list_price' => 10000]);
        $hidden = ProductFactory::new()->onSale()->create([
            'product_code' => 'HIDSURF-HIDE', 'selling_price' => 10000, 'list_price' => 10000,
            'min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'hidden',
        ]);
        foreach ([$open, $hidden] as $product) {
            ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 50, 'is_active' => true, 'is_default' => true]);
            $product->categories()->attach($category->id, ['is_primary' => true]);
        }
        Category::flushTreeCache();
        $exhibition = ExhibitionFactory::new()->create();
        $section = ExhibitionSectionFactory::new()->products()->create(['exhibition_id' => $exhibition->id]);
        foreach ([$open, $hidden] as $i => $product) {
            ExhibitionProduct::query()->create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'product_id' => $product->id, 'sort_order' => $i]);
        }
        $goldMember = $this->withGrade($this->createUser(), $this->gold);
        $basicMember = $this->withGrade($this->createUser(), $this->basic);
        foreach ([$goldMember, $basicMember] as $member) {
            ProductWishlist::create(['user_id' => $member->id, 'product_id' => $hidden->id]);
        }

        /** 표면에서 숨김 상품이 몇 건 보이는지 센다 (null 회원 = 비회원·검색봇). */
        $countHidden = function (?User $viewer) use ($surface, $hidden, $open, $category, $exhibition, $section): int {
            $this->viewAs($viewer);
            $ids = fn (?array $rows): int => collect($rows ?? [])->where('id', $hidden->id)->count();

            return match ($surface) {
                'list' => $ids($this->getJson('/api/modules/sirsoft-ecommerce/products?per_page=50')->assertOk()->json('data.data')),
                'search' => $ids(app(SearchProductsListener::class)->searchProducts([], $this->searchContext($viewer, 'products'))['products']['items'] ?? []),
                // 다른 탭이면 건수만 — 열린 상품 1건 기준으로 숨김 상품만큼 늘면 샌 것
                'search_count' => (int) (app(SearchProductsListener::class)->searchProducts([], $this->searchContext($viewer, 'boards'))['products']['total'] ?? -1) - 1,
                'category_tree_count' => (int) collect($this->getJson('/api/modules/sirsoft-ecommerce/categories')->assertOk()->json('data'))->firstWhere('id', $category->id)['products_count'] - 1,
                'category_show_count' => (int) $this->getJson('/api/modules/sirsoft-ecommerce/categories/'.$category->slug)->assertOk()->json('data.products_count') - 1,
                'exhibition_section' => $ids($this->getJson('/api/modules/sirsoft-ecommerce/exhibitions/'.$exhibition->slug.'/sections/'.$section->id.'/products')->assertOk()->json('data.products')),
                'exhibition_section_count' => (int) $this->getJson('/api/modules/sirsoft-ecommerce/exhibitions/'.$exhibition->slug.'/sections/'.$section->id.'/products')->assertOk()->json('data.products_count') - 1,
                'related' => $ids($this->getJson('/api/modules/sirsoft-ecommerce/products/'.$open->product_code.'/related')->assertOk()->json('data')),
                'wishlist' => $viewer === null ? 0 : collect($this->getJson('/api/modules/sirsoft-ecommerce/wishlist')->assertOk()->json('data.data'))
                    ->filter(fn (array $row) => (int) ($row['product_id'] ?? $row['product']['id'] ?? 0) === $hidden->id)->count(),
                'sitemap' => collect(app(EcommerceSitemapContributor::class)->getUrlsLazy())
                    ->filter(fn (array $url) => ($url['resource_type'] ?? null) === 'product' && (int) $url['resource_id'] === $hidden->id)->count(),
            };
        };

        if ($surface === 'sitemap') {
            $urls = collect(app(EcommerceSitemapContributor::class)->getUrlsLazy())->where('resource_type', 'product')->pluck('resource_id')->map('intval');
            $this->assertContains($open->id, $urls->all(), '사이트맵에 열린 상품은 있다');
            $this->assertSame(0, $countHidden(null), '사이트맵(검색봇)에서 숨김 상품 0');

            return;
        }

        // 골드 회원이 먼저 본다 — 캐시가 있는 표면은 이 조회가 캐시를 채운다
        $this->assertSame(1, $countHidden($goldMember), "{$surface}: 골드 회원에게는 숨김 상품이 보인다(양성 대조)");
        $this->assertSame(0, $countHidden($basicMember), "{$surface}: 일반 회원에게 숨김 상품 0");
        if ($surface !== 'wishlist') {
            $this->assertSame(0, $countHidden(null), "{$surface}: 비회원에게 숨김 상품 0");
        }
    }

    /**
     * 「숨기기」 등급 전용 상품도 상세 주소 직접 진입은 200 이고, 등급이 모자란 회원·비회원 응답에 잠금(`grade_restriction.purchasable=false`·
     * mode=hidden·최소 등급 이름)이 실리며, 등급이 되는 회원은 purchasable=true 다.
     *
     * @scenario case=grade_hidden_product_detail_200_locked
     *
     * @effects grade_hidden_product_detail_200_locked, grade_hidden_product_detail_omits_stock
     *
     * @return void 반환값 없음
     */
    public function test_hidden_product_detail_is_200_with_lock_for_lower_grade(): void
    {
        $this->allowProductRead();
        $hidden = ProductFactory::new()->onSale()->create([
            'product_code' => 'HIDSURF-DETAIL', 'selling_price' => 10000, 'list_price' => 10000,
            'min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'hidden',
        ]);
        ProductOptionFactory::new()->forProduct($hidden)->create(['price_adjustment' => 0, 'stock_quantity' => 50, 'is_active' => true, 'is_default' => true]);
        $url = '/api/modules/sirsoft-ecommerce/products/'.$hidden->product_code;

        foreach (['비회원' => null, '일반 회원' => $this->withGrade($this->createUser(), $this->basic)] as $label => $viewer) {
            $this->viewAs($viewer);
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.id', $hidden->id)
                ->assertJsonPath('data.grade_restriction.purchasable', false)
                ->assertJsonPath('data.grade_restriction.mode', 'hidden')
                ->assertJsonPath('data.grade_restriction.min_grade_name', '골드')
                // 화면에 보이지 않는 재고 수량은 응답에도 없다 (품절 여부는 남는다)
                ->assertJsonPath('data.stock_quantity', null)
                ->assertJsonPath('data.options.0.stock_quantity', null)
                ->assertJsonPath('data.options.0.safe_stock_quantity', null)
                ->assertJsonPath('data.options.0.is_sold_out', false);
        }

        $this->viewAs($this->withGrade($this->createUser(), $this->gold));
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.grade_restriction.purchasable', true)
            ->assertJsonPath('data.options.0.stock_quantity', 50);
    }

    /**
     * 회원·비회원 역할에 공개 상품 조회 권한을 준다.
     *
     * @return void 반환값 없음
     */
    private function allowProductRead(): void
    {
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-products.read'],
            ['name' => ['ko' => '상품 조회', 'en' => 'Read Products'], 'type' => PermissionType::User]
        );
        Role::where('identifier', 'user')->first()?->permissions()->syncWithoutDetaching([$permission->id]);
        Role::where('identifier', 'guest')->first()?->permissions()->syncWithoutDetaching([$permission->id]);
    }

    /**
     * 다음 요청을 그 회원(null 이면 비회원)으로 보낸다.
     *
     * @param  User|null  $viewer  회원
     * @return void 반환값 없음
     */
    private function viewAs(?User $viewer): void
    {
        $this->app['auth']->forgetGuards();
        if ($viewer !== null) {
            $this->actingAs($viewer, 'sanctum');
        }
    }

    /**
     * 통합 검색 훅 문맥 (상품 코드 접두어로 찾는다).
     *
     * @param  User|null  $viewer  회원
     * @param  string  $type  탭 (products = 목록, 그 밖 = 건수만)
     * @return array<string, mixed> 문맥
     */
    private function searchContext(?User $viewer, string $type): array
    {
        return [
            'q' => 'HIDSURF-', 'type' => $type, 'sort' => 'latest', 'page' => 1, 'per_page' => 10,
            'user' => $viewer, 'request' => Request::create('/api/search', 'GET'),
        ];
    }

    /**
     * 배송완료 상태의 단일 상품 주문(배송지 KR·배송정책 배송 행 포함).
     *
     * @param  ShippingPolicy  $policy  배송정책
     * @return Order 주문
     */
    private function deliveredClaimOrder(ShippingPolicy $policy): Order
    {
        $order = $this->createSingleItemClaimOrder(29000, 1, $policy);
        $order->shippings()->delete();
        foreach ($order->options as $option) {
            OrderShipping::factory()->create([
                'order_id' => $order->id,
                'order_option_id' => $option->id,
                'shipping_policy_id' => $policy->id,
                'delivery_policy_snapshot' => ['country_code' => 'KR'],
                'base_shipping_amount' => 0,
                'extra_shipping_amount' => 0,
                'total_shipping_amount' => 0,
                'shipping_discount_amount' => 0,
            ]);
            $option->forceFill(['option_status' => OrderStatusEnum::DELIVERED, 'delivered_at' => now()->subDay(), 'is_stock_deducted' => true])->save();
        }
        $order->forceFill(['order_status' => OrderStatusEnum::DELIVERED])->save();
        OrderAddress::factory()->create([
            'order_id' => $order->id, 'address_type' => 'shipping', 'recipient_name' => '홍길동', 'recipient_phone' => '010-1234-5678',
            'recipient_country_code' => 'KR', 'zipcode' => '06236', 'address' => '서울 강남구 테헤란로 1', 'address_detail' => '101호',
        ]);

        return $order->fresh(['options', 'shippings', 'payment', 'shippingAddress']);
    }

    /**
     * 비회원이 먼저 본 관련상품이 캐시돼도 등급이 되는 회원에게는 그 등급 전용 상품이 보이고, 뒤이은 비회원에게는 여전히 숨는다.
     *
     * @scenario case=grade_hidden_related_cache_per_viewer_grade
     *
     * @effects grade_hidden_related_cache_per_viewer_grade
     *
     * @return void 반환값 없음
     */
    public function test_related_products_cache_is_kept_per_viewer_grade(): void
    {
        [$category, $open, $hidden] = $this->categoryWithHiddenProduct('related-cache');
        $goldMember = $this->withGrade($this->createUser(), $this->gold);
        $related = function (?User $viewer) use ($open): array {
            $this->viewAs($viewer);

            return collect($this->getJson('/api/modules/sirsoft-ecommerce/products/'.$open->product_code.'/related')->assertOk()->json('data'))->pluck('id')->all();
        };

        $this->assertNotContains($hidden->id, $related(null), '비회원이 먼저 본다');
        $this->assertContains($hidden->id, $related($goldMember), '골드 회원은 전용 상품을 본다');
        $this->assertNotContains($hidden->id, $related(null));
    }

    /**
     * 공개 분류 목록·상세가 로그인 토큰을 읽어, 등급이 되는 회원에게는 그 등급 전용 상품까지 센 상품 수를 준다.
     *
     * @scenario case=grade_category_count_reads_bearer_token
     *
     * @effects grade_category_count_reads_bearer_token
     *
     * @return void 반환값 없음
     */
    public function test_category_counts_follow_bearer_token_grade(): void
    {
        [$category] = $this->categoryWithHiddenProduct('token-count');
        $token = $this->withGrade($this->createUser(), $this->gold)->createToken('test')->plainTextToken;
        $counts = function (array $headers) use ($category): array {
            $this->app['auth']->forgetGuards();

            return [
                (int) collect($this->getJson('/api/modules/sirsoft-ecommerce/categories', $headers)->assertOk()->json('data'))->firstWhere('id', $category->id)['products_count'],
                (int) $this->getJson('/api/modules/sirsoft-ecommerce/categories/'.$category->slug, $headers)->assertOk()->json('data.products_count'),
            ];
        };

        $this->assertSame([1, 1], $counts([]), '비회원은 숨김 상품을 빼고 센다');
        $this->assertSame([2, 2], $counts(['Authorization' => 'Bearer '.$token]), '골드 회원은 모두 센다');
    }

    /**
     * 등급을 지워 전용 상품의 제한이 풀리면 분류 상품 수가 캐시 만료를 기다리지 않고 바로 늘어난다.
     *
     * @scenario case=grade_delete_refreshes_category_count
     *
     * @effects grade_delete_refreshes_category_count
     *
     * @return void 반환값 없음
     */
    public function test_deleting_grade_refreshes_category_product_count(): void
    {
        [$category] = $this->categoryWithHiddenProduct('delete-count');
        $count = function () use ($category): int {
            $this->viewAs(null);

            return (int) collect($this->getJson('/api/modules/sirsoft-ecommerce/categories')->assertOk()->json('data'))->firstWhere('id', $category->id)['products_count'];
        };
        $this->assertSame(1, $count(), '삭제 전 — 골드 전용 상품은 빠진다(캐시를 채운다)');

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.member-grades.update']))
            ->deleteJson('/api/modules/sirsoft-ecommerce/admin/member-grades/'.$this->gold->id)->assertOk();

        $this->assertSame(2, $count());
    }

    /**
     * 열린 상품 1개와 골드 전용 숨김 상품 1개가 든 분류를 만든다.
     *
     * @param  string  $slug  분류 주소
     * @return array{0: Category, 1: Product, 2: Product} [분류, 열린 상품, 숨김 상품]
     */
    private function categoryWithHiddenProduct(string $slug): array
    {
        $this->allowProductRead();
        $category = Category::create(['name' => ['ko' => $slug], 'slug' => $slug, 'is_active' => true, 'depth' => 0, 'sort_order' => 1, 'path' => '']);
        $category->update(['path' => (string) $category->id]);
        $open = ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $hidden = ProductFactory::new()->onSale()->create([
            'selling_price' => 10000, 'list_price' => 10000, 'min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'hidden',
        ]);
        foreach ([$open, $hidden] as $product) {
            ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 50, 'is_active' => true, 'is_default' => true]);
            $product->categories()->attach($category->id, ['is_primary' => true]);
        }
        Category::flushTreeCache();

        return [$category, $open, $hidden];
    }
}
