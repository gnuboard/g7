<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Product;

use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Database\Factories\CartFactory;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Http\Resources\PublicProductResource;
use Modules\Sirsoft\Ecommerce\Listeners\SearchProductsListener;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Models\ProductWishlist;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout\PlacesCheckoutOrders;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Mileage\Concerns\BuildsMileagePolicyFixtures;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 전화 문의 상품 — 어느 경로로도 살 수 없고, 사용자용 응답 어디에도 가격이 없다
 */
class PhoneInquiryProductTest extends ModuleTestCase
{
    use BuildsMileagePolicyFixtures;
    use PlacesCheckoutOrders;

    private const API = '/api/modules/sirsoft-ecommerce';

    private const PRICE = 7654321;

    private Product $product;

    private ProductOption $option;

    private User $user;

    /**
     * 눈에 띄는 가격의 전화 문의 상품과 회원을 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-products.read'],
            ['name' => ['ko' => '상품 조회', 'en' => 'View Products'], 'type' => PermissionType::User],
        );
        Role::where('identifier', 'user')->first()->permissions()->syncWithoutDetaching([$permission->id]);
        $this->user = $this->createUser();

        $this->product = Product::factory()->onSale()->create([
            'name' => ['ko' => '맞춤 제작 간판', 'en' => 'Custom sign'], 'product_code' => 'PHONEINQ-001', 'list_price' => self::PRICE + 1, 'selling_price' => self::PRICE,
            'is_phone_inquiry' => true, 'shipping_policy_id' => null, 'has_options' => true,
            'short_description' => ['ko' => '전화로 상담해 드립니다'], 'seller_email' => 'secret-seller@example.test', 'admin_memo' => '비밀메모',
        ]);
        $this->option = ProductOption::factory()->forProduct($this->product)->create(['price_adjustment' => 12345, 'stock_quantity' => 10, 'is_active' => true]);
    }

    /**
     * 회원으로 요청합니다.
     *
     * @return static 이 테스트
     */
    private function member(): static
    {
        return $this->actingAs($this->user, 'sanctum');
    }

    /**
     * 응답 어디에도 가격이 없고 가격 계열 키가 모두 null 인지 확인합니다.
     *
     * @param  mixed  $data  응답 자료
     * @param  string  $surface  표면 이름
     * @return void 반환값 없음
     */
    private function assertNoPrice(mixed $data, string $surface): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        foreach (['7654321', '7654322', '7,654,321', '7,654,322', '12345', '12,345', '7666666', '7,666,666'] as $leak) {
            $this->assertStringNotContainsString($leak, $json, "{$surface}: 가격 {$leak} 이 응답에 남아 있다");
        }
        $keys = PublicProductResource::phoneInquiryPriceKeys();
        array_walk_recursive($data, function ($value, $key) use ($keys, $surface): void {
            if (is_string($key) && in_array($key, $keys, true)) {
                $this->assertNull($value, "{$surface}: {$key}");
            }
        });
    }

    /**
     * 할인 배지의 1개 할인액도 가린다 — 기획전 화면의 할인율과 함께 쓰면 판매가가 나온다.
     *
     * @scenario case=price
     *
     * @effects phone_inquiry_price_absent_everywhere
     *
     * @return void 반환값 없음
     */
    public function test_badge_discount_amount_is_masked(): void
    {
        $sale = TimeSale::create(['name' => ['ko' => '특가', 'en' => 'Sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale']);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $this->product->id, 'sale_price' => 7000000]);

        $data = $this->member()->getJson(self::API."/products/{$this->product->id}")->assertOk()->json('data');

        $this->assertNotEmpty($data['sale_badges'], '배지 자체는 남는다');
        $this->assertArrayHasKey('discount_amount', $data['sale_badges'][0]);
        $this->assertNull($data['sale_badges'][0]['discount_amount']);
        $this->assertStringNotContainsString('654321', json_encode($data));
    }

    /**
     * 담기·수량·옵션 변경·주문서 열기가 전용 안내와 함께 거절되고, 이미 담긴 줄은 살 수 없는 것으로 표시돼 합계에서 빠진다.
     *
     * @scenario case=block
     *
     * @effects phone_inquiry_cannot_be_added, phone_inquiry_cart_line_unavailable, phone_inquiry_checkout_rejected
     *
     * @return void 반환값 없음
     */
    public function test_cannot_be_purchased(): void
    {
        $body = ['product_id' => $this->product->id, 'items' => [['product_option_id' => $this->option->id, 'quantity' => 1]]];
        // 응답 언어로 된 전용 문구
        $guide = fn (): string => __('sirsoft-ecommerce::exceptions.phone_inquiry_not_purchasable');
        $add = $this->member()->postJson(self::API.'/cart', $body)->assertStatus(422)
            ->assertJsonPath('errors.unavailable_items.0.reason', 'phone_inquiry');
        $this->assertStringContainsString($guide(), $add->json('errors.message'));

        $line = CartFactory::new()->forOption($this->option)->forUser($this->user)->create(['quantity' => 1]);
        $quantity = $this->member()->patchJson(self::API."/cart/{$line->id}/quantity", ['quantity' => 2])->assertStatus(422)
            ->assertJsonPath('errors.unavailable_items.0.reason', 'phone_inquiry');
        $this->assertStringContainsString($guide(), $quantity->json('errors.message'));
        $option = $this->member()->putJson(self::API."/cart/{$line->id}/option", ['product_option_id' => $this->option->id, 'quantity' => 1])->assertStatus(422)
            ->assertJsonPath('errors.unavailable_items.0.reason', 'phone_inquiry');
        $this->assertStringContainsString($guide(), $option->json('errors.message'));
        $this->member()->postJson(self::API.'/checkout', ['item_ids' => [$line->id]])->assertStatus(400)
            ->assertJsonPath('errors.unavailable_items.0.reason', 'phone_inquiry');

        $cart = $this->member()->getJson(self::API.'/cart')->assertOk();
        $this->assertSame(0, (int) $cart->json('data.calculation.summary.final_amount'));
        $this->assertNoPrice($cart->json('data.items'), '장바구니');
        $this->assertFalse($cart->json('data.items.0.available'));
        $this->assertSame('phone_inquiry', $cart->json('data.items.0.unavailable_reason'));
    }

    /**
     * 재주문은 전화 문의 상품을 담지 않는다.
     *
     * @scenario case=block
     *
     * @effects phone_inquiry_skipped_on_reorder
     *
     * @return void 반환값 없음
     */
    public function test_reorder_skips_phone_inquiry(): void
    {
        $normal = Product::factory()->onSale()->create();
        $normalOption = ProductOption::factory()->forProduct($normal)->create(['stock_quantity' => 10, 'is_active' => true]);
        $order = Order::factory()->create(['user_id' => $this->user->id]);
        foreach ([[$this->product, $this->option], [$normal, $normalOption]] as [$product, $option]) {
            OrderOption::factory()->forOrder($order)->create([
                'product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1, 'option_status' => OrderStatusEnum::CONFIRMED,
            ]);
        }

        $this->member()->postJson(self::API."/user/orders/{$order->id}/reorder");
        $this->assertDatabaseMissing('ecommerce_carts', ['user_id' => $this->user->id, 'product_option_id' => $this->option->id]);
    }

    /**
     * 사용자 화면의 상세·목록·찜·통합검색에 가격이 없고, 전화번호와 기본설명은 있다. 관리자 전용 값은 실리지 않는다.
     *
     * @scenario case=price
     *
     * @effects phone_inquiry_price_absent_everywhere, inquiry_phone_exposed_on_detail, admin_only_product_values_not_public
     *
     * @return void 반환값 없음
     */
    public function test_price_is_absent_from_every_user_response(): void
    {
        app(EcommerceSettingsService::class)->setSetting('basic_info.phone', '02-1234-5678');
        ProductWishlist::create(['user_id' => $this->user->id, 'product_id' => $this->product->id]);

        $detail = $this->member()->getJson(self::API."/products/{$this->product->id}")->assertOk()->json('data');
        $this->assertTrue($detail['is_phone_inquiry']);
        $this->assertSame('02-1234-5678', $detail['inquiry_phone']);
        $this->assertSame('전화로 상담해 드립니다', $detail['short_description_localized']);

        $surfaces = [
            '상세' => $detail,
            '목록' => collect($this->member()->getJson(self::API.'/products?per_page=100')->assertOk()->json('data.data'))->firstWhere('id', $this->product->id),
            '새 상품' => $this->member()->getJson(self::API.'/products/new')->assertOk()->json('data'),
            '찜' => $this->member()->getJson(self::API.'/wishlist')->assertOk()->json('data'),
        ];
        $search = app(SearchProductsListener::class)->searchProducts([], ['q' => 'PHONEINQ-', 'type' => 'products', 'sort' => 'latest', 'page' => 1, 'per_page' => 10, 'user' => $this->user]);
        $surfaces['통합검색'] = $search['products']['items'] ?? $search;

        $this->assertSame('전화로 상담해 드립니다', $surfaces['목록']['short_description']);

        foreach ($surfaces as $name => $data) {
            $this->assertNotEmpty($data, $name);
            $this->assertNoPrice($data, $name);
            foreach (['admin_memo', 'seller_email', '비밀메모', 'secret-seller'] as $private) {
                $this->assertStringNotContainsString($private, json_encode($data, JSON_UNESCAPED_UNICODE), "{$name}: {$private}");
            }
        }
    }

    /**
     * 가격을 숨기는 것은 전화 문의 상품뿐이다 — 함께 있는 일반 상품의 상세·목록·통합검색 응답은 가격과 판매 정보가 그대로다.
     *
     * @scenario case=price
     *
     * @effects normal_product_response_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_normal_product_keeps_price_everywhere(): void
    {
        $normal = Product::factory()->onSale()->create(['product_code' => 'PHONEINQ-NORMAL', 'list_price' => 4400, 'selling_price' => 3300, 'is_phone_inquiry' => false]);
        ProductOption::factory()->forProduct($normal)->create(['selling_price' => 3300, 'stock_quantity' => 10, 'is_active' => true]);

        $detail = $this->member()->getJson(self::API."/products/{$normal->id}")->assertOk()->json('data');
        $listed = collect($this->member()->getJson(self::API.'/products?per_page=100')->assertOk()->json('data.data'))->firstWhere('id', $normal->id);
        $search = app(SearchProductsListener::class)->searchProducts([], ['q' => 'PHONEINQ-NORMAL', 'type' => 'products', 'sort' => 'latest', 'page' => 1, 'per_page' => 10, 'user' => $this->user]);
        $found = collect($search['products']['items'] ?? [])->firstWhere('id', $normal->id);

        foreach (['상세' => $detail, '목록' => $listed] as $name => $data) {
            $this->assertFalse($data['is_phone_inquiry'], $name);
            $this->assertNull($data['inquiry_phone'] ?? null, $name);
            $this->assertSame(3300, (int) $data['selling_price'], $name);
            $this->assertSame(4400, (int) $data['list_price'], $name);
        }
        $this->assertNotEmpty($detail['options'] ?? [], '상세 옵션');
        $this->assertNotNull($detail['options'][0]['selling_price'] ?? null, '상세 옵션 가격');
        $this->assertNotNull($found, '통합검색');
        $this->assertStringContainsString('3,300', json_encode($found, JSON_UNESCAPED_UNICODE), '통합검색 가격');
    }

    /**
     * 팔던 때 쓴 후기의 옵션 기록에서도 가격이 빠지고 옵션 이름은 남는다. 일반 상품의 후기는 그대로다.
     *
     * @scenario case=price
     *
     * @effects phone_inquiry_price_absent_from_public_reviews
     *
     * @return void 반환값 없음
     */
    public function test_public_reviews_do_not_reveal_price(): void
    {
        $normal = Product::factory()->onSale()->create(['selling_price' => 5000]);
        $normalOption = ProductOption::factory()->forProduct($normal)->create(['selling_price' => 5000]);
        foreach ([[$this->product, $this->option], [$normal, $normalOption]] as [$product, $option]) {
            ProductReview::factory()->create([
                'product_id' => $product->id, 'user_id' => $this->user->id, 'status' => ReviewStatus::VISIBLE->value,
                'order_option_id' => OrderOption::factory()->forOrder(Order::factory()->create(['user_id' => $this->user->id]))->create(['product_id' => $product->id, 'product_option_id' => $option->id])->id,
                'option_snapshot' => ['list_price' => self::PRICE + 1, 'selling_price' => self::PRICE] + $option->toSnapshotArray(),
            ]);
        }

        $byProduct = fn (Product $product): array => $this->getJson(self::API."/products/{$product->id}/reviews")->assertOk()->json('data.reviews.data.0');
        $feed = collect($this->getJson(self::API.'/reviews?per_page=50')->assertOk()->json('data.reviews.data'))->keyBy('product.product_code');

        foreach (['상품별 후기' => $byProduct($this->product), '전체 후기' => $feed[$this->product->product_code]] as $name => $review) {
            $this->assertNoPrice($review, $name);
            $this->assertSame($this->option->option_code, $review['option_snapshot']['option_code'], $name);
        }
        foreach ([$byProduct($normal), $feed[$normal->product_code]] as $review) {
            $this->assertSame(self::PRICE, (int) $review['option_snapshot']['selling_price']);
        }
    }

    /**
     * 가격 조건을 건 목록에서 빠지고, 가격순에서는 방향과 관계없이 맨 뒤다.
     *
     * @scenario case=price
     *
     * @effects phone_inquiry_excluded_from_price_filter, phone_inquiry_last_in_price_sort
     *
     * @return void 반환값 없음
     */
    public function test_price_filter_and_sort(): void
    {
        $cheap = Product::factory()->onSale()->create(['selling_price' => 1000]);
        $dear = Product::factory()->onSale()->create(['selling_price' => 9900000]);
        $ids = fn (string $query): array => collect($this->member()->getJson(self::API.'/products?per_page=100&'.$query)->assertOk()->json('data.data'))
            ->pluck('id')->intersect([$cheap->id, $dear->id, $this->product->id])->values()->all();

        $this->assertSame([$cheap->id, $dear->id, $this->product->id], $ids('sort=price_asc'));
        $this->assertSame([$dear->id, $cheap->id, $this->product->id], $ids('sort=price_desc'));
        $this->assertNotContains($this->product->id, $ids('min_price=1'));
    }

    /**
     * 관리자 응답에는 가격과 네 값이 그대로 있다.
     *
     * @scenario case=price
     *
     * @effects admin_sees_phone_inquiry_price
     *
     * @return void 반환값 없음
     */
    public function test_admin_response_keeps_price(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.read', 'sirsoft-ecommerce.products.update']);
        $data = $this->actingAs($admin, 'sanctum')->getJson(self::API."/admin/products/{$this->product->id}/form")->assertOk()->json('data');

        $this->assertSame(self::PRICE, (int) $data['selling_price']);
        $this->assertTrue($data['is_phone_inquiry']);
        $this->assertSame('비밀메모', $data['admin_memo']);
        $this->assertSame('secret-seller@example.test', $data['seller_email']);
        $this->assertSame(['ko' => '전화로 상담해 드립니다'], $data['short_description']);
    }

    /**
     * 주문서를 연 뒤 전화 문의로 바뀐 상품은 조회와 다시 계산 응답 어디에도 가격이 없고, 합계에서도 알아낼 수 없다.
     *
     * @scenario case=price
     *
     * @effects phone_inquiry_price_absent_from_open_checkout
     *
     * @return void 반환값 없음
     */
    public function test_open_checkout_hides_price_after_switch(): void
    {
        $this->product->update(['is_phone_inquiry' => false]);
        $normal = Product::factory()->onSale()->create(['list_price' => 2000, 'selling_price' => 2000, 'shipping_policy_id' => null]);
        $normalOption = ProductOption::factory()->forProduct($normal)->create(['price_adjustment' => 0, 'stock_quantity' => 10, 'is_active' => true]);
        $lines = array_map(fn ($option) => CartFactory::new()->forOption($option)->forUser($this->user)->create(['quantity' => 1])->id, [$this->option, $normalOption]);
        $this->member()->postJson(self::API.'/checkout', ['item_ids' => $lines])->assertStatus(201);
        $total = self::PRICE + 12345 + 2000;
        $this->assertSame($total, (int) $this->member()->getJson(self::API.'/checkout')->assertOk()->json('data.calculation.summary.final_amount'));

        $this->product->update(['is_phone_inquiry' => true]);
        $bodies = ['조회' => $this->member()->getJson(self::API.'/checkout'), '다시 계산' => $this->member()->putJson(self::API.'/checkout', ['payment_method' => 'dbank'])];
        foreach ($bodies as $surface => $response) {
            $data = $response->assertOk()->json('data');
            $item = collect($data['items'])->firstWhere('product_id', $this->product->id);
            $this->assertTrue($item['is_phone_inquiry']);
            $this->assertNoPrice($item, $surface);
            $this->assertNoPrice($data['calculation']['summary'], $surface.' 합계');
            foreach ([(string) $total, number_format($total)] as $sum) {
                $this->assertStringNotContainsString($sum, $response->getContent(), $surface);
            }
            $this->assertStringNotContainsString('7666666', $response->getContent(), $surface);
            $this->assertSame(2000, (int) collect($data['items'])->firstWhere('product_id', $normal->id)['final_amount']);
        }
    }

    /**
     * 주문서를 연 뒤 전화 문의로 바뀌면 쓸 수 있는 쿠폰 목록(주문 쿠폰·줄별 상품 쿠폰)이 비어 나간다 — 목록은 최소 주문금액으로
     * 거른 결과라 어느 쿠폰이 남는지로 숨긴 가격대를 짐작할 수 있다.
     *
     * @scenario case=price
     *
     * @effects phone_inquiry_open_checkout_lists_no_coupons
     *
     * @return void 반환값 없음
     */
    public function test_open_checkout_lists_no_coupons_after_switch(): void
    {
        $this->product->update(['is_phone_inquiry' => false]);
        $line = CartFactory::new()->forOption($this->option)->forUser($this->user)->create(['quantity' => 1]);
        $this->member()->postJson(self::API.'/checkout', ['item_ids' => [$line->id]])->assertStatus(201);
        $coupon = Coupon::create([
            'name' => ['ko' => '가격대 쿠폰'], 'target_type' => CouponTargetType::ORDER_AMOUNT, 'discount_type' => CouponDiscountType::FIXED,
            'discount_value' => 1000, 'min_order_amount' => 1000, 'target_scope' => CouponTargetScope::ALL, 'is_combinable' => true,
            'valid_from' => now()->subDay(), 'valid_to' => now()->addDays(30),
        ]);
        CouponIssue::create(['coupon_id' => $coupon->id, 'user_id' => $this->user->id, 'coupon_code' => 'PL'.uniqid(), 'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDays(30)]);
        $this->assertNotEmpty($this->member()->getJson(self::API.'/checkout')->assertOk()->json('data.available_coupons'));

        $this->product->update(['is_phone_inquiry' => true]);
        $bodies = ['조회' => $this->member()->getJson(self::API.'/checkout'), '다시 계산' => $this->member()->putJson(self::API.'/checkout', ['payment_method' => 'dbank'])];
        foreach ($bodies as $surface => $response) {
            $data = $response->assertOk()->json('data');
            $this->assertSame([], $data['available_coupons'], $surface);
            foreach ($data['items'] as $item) {
                $this->assertSame([], $item['available_coupons'] ?? [], $surface.' 줄');
            }
        }
    }

    /**
     * 함께 담은 일반 상품 줄에도 숨긴 가격을 역산할 값이 없다 — 주문 쿠폰·마일리지·배송비는 줄 금액 비율로 나뉜다.
     *
     * @scenario case=price
     *
     * @effects phone_inquiry_price_not_derivable_from_other_lines
     *
     * @return void 반환값 없음
     */
    public function test_open_checkout_other_lines_do_not_reveal_price(): void
    {
        $this->product->update(['is_phone_inquiry' => false]);
        $policy = ShippingPolicy::create(['name' => ['ko' => '묶음 배송'], 'is_default' => false, 'is_active' => true]);
        $policy->countrySettings()->create([
            'country_code' => 'KR', 'shipping_method' => 'parcel', 'currency_code' => 'KRW', 'charge_policy' => ChargePolicyEnum::FIXED,
            'base_fee' => 3000, 'extra_fee_enabled' => false, 'is_active' => true,
        ]);
        $this->product->update(['shipping_policy_id' => $policy->id]);
        $normal = Product::factory()->onSale()->create(['list_price' => 20000, 'selling_price' => 20000, 'shipping_policy_id' => $policy->id]);
        $normalOption = ProductOption::factory()->forProduct($normal)->create(['price_adjustment' => 0, 'stock_quantity' => 10, 'is_active' => true]);
        $lines = array_map(fn ($option) => CartFactory::new()->forOption($option)->forUser($this->user)->create(['quantity' => 1])->id, [$this->option, $normalOption]);
        $this->writeMileageSettings();
        $this->grantMileage($this->user->id, 5000);
        $coupon = Coupon::create([
            'name' => ['ko' => '주문 쿠폰'], 'target_type' => CouponTargetType::ORDER_AMOUNT, 'discount_type' => CouponDiscountType::FIXED,
            'discount_value' => 5000000, 'min_order_amount' => 0, 'target_scope' => CouponTargetScope::ALL, 'is_combinable' => true,
            'valid_from' => now()->subDay(), 'valid_to' => now()->addDays(30),
        ]);
        $issue = CouponIssue::create(['coupon_id' => $coupon->id, 'user_id' => $this->user->id, 'coupon_code' => 'PS'.uniqid(), 'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDays(30)]);

        $this->member()->postJson(self::API.'/checkout', ['item_ids' => $lines])->assertStatus(201);
        $body = ['order_coupon_issue_id' => $issue->id, 'use_points' => 5000];
        $lineOf = fn (TestResponse $response, string $path): array => collect($response->assertOk()->json($path))->firstWhere('product_id', $normal->id);
        $opened = $this->member()->putJson(self::API.'/checkout', $body);
        $this->assertGreaterThan(0, $lineOf($opened, 'data.items')['order_coupon_discount_share'], '쿠폰이 두 줄에 나뉘지 않으면 이 시험이 재는 것이 없다');

        $switch = function (int $price) use ($body, $lineOf): array {
            $this->product->update(['is_phone_inquiry' => true, 'selling_price' => $price]);

            return array_map(
                fn (TestResponse $response): array => [$lineOf($response, 'data.items'), $lineOf($response, 'data.calculation.items')],
                [$this->member()->getJson(self::API.'/checkout'), $this->member()->putJson(self::API.'/checkout', $body)],
            );
        };
        $first = $switch(self::PRICE);
        // 숨긴 가격이 달라져도 일반 상품 줄의 값은 하나도 달라지지 않는다
        $this->assertSame($first, $switch(40000));
        $this->assertSame([20000, 20000, 0], [$first[0][0]['subtotal'], $first[0][0]['final_amount'], $first[0][0]['order_coupon_discount_share']]);
    }

    /**
     * 주문서를 연 뒤 전화 문의로 바뀌면 그 주문서로는 주문이 만들어지지 않고, 거절 문구·쿠폰 오류·적립금 한도 어디에도 합계가 없다.
     *
     * @scenario case=block
     *
     * @effects phone_inquiry_open_checkout_cannot_be_ordered, phone_inquiry_price_absent_from_checkout_errors
     *
     * @return void 반환값 없음
     */
    public function test_open_checkout_cannot_be_ordered_after_switch(): void
    {
        $this->prepareCheckout();
        $this->product->update(['is_phone_inquiry' => false]);
        $line = CartFactory::new()->forOption($this->option)->forUser($this->user)->create(['quantity' => 1]);
        $this->member()->postJson(self::API.'/checkout', ['item_ids' => [$line->id]])->assertStatus(201);
        $total = self::PRICE + 12345;
        $this->writeMileageSettings();
        $this->grantMileage($this->user->id, 99000000);
        $coupon = Coupon::create([
            'name' => ['ko' => '큰 금액 쿠폰'], 'target_type' => CouponTargetType::ORDER_AMOUNT, 'discount_type' => CouponDiscountType::FIXED,
            'discount_value' => 1000, 'min_order_amount' => 90000000, 'target_scope' => CouponTargetScope::ALL, 'is_combinable' => true,
            'valid_from' => now()->subDay(), 'valid_to' => now()->addDays(30),
        ]);
        $issue = CouponIssue::create(['coupon_id' => $coupon->id, 'user_id' => $this->user->id, 'coupon_code' => 'PI'.uniqid(), 'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDays(30)]);

        $couponBody = ['order_coupon_issue_id' => $issue->id];
        $this->assertSame($total, (int) $this->member()->putJson(self::API.'/checkout', $couponBody)->assertOk()->json('data.validation_errors.0.context.current_amount'));
        $this->product->update(['is_phone_inquiry' => true]);

        $responses = [
            '쿠폰 오류' => $this->member()->putJson(self::API.'/checkout', $couponBody)->assertOk(),
            '적립금 한도' => $this->member()->putJson(self::API.'/checkout', ['order_coupon_issue_id' => null, 'use_points' => 98000000])->assertOk(),
            '숨긴 합계로 주문' => $this->placeOrder($this->user, ['expected_total_amount' => 0]),
            '종전 합계로 주문' => $this->placeOrder($this->user, ['expected_total_amount' => $total]),
        ];
        foreach ($responses as $surface => $response) {
            foreach ([(string) $total, number_format($total)] as $leak) {
                $this->assertStringNotContainsString($leak, $response->getContent(), $surface);
            }
        }
        $this->assertSame('min_amount', $responses['쿠폰 오류']->json('data.validation_errors.0.code'));
        $this->assertSame(0, $responses['적립금 한도']->json('data.use_points'));
        foreach (['숨긴 합계로 주문', '종전 합계로 주문'] as $surface) {
            $responses[$surface]->assertStatus(422)->assertJsonPath('errors.unavailable_items.0.reason', 'phone_inquiry');
        }
        $this->assertSame(0, Order::where('user_id', $this->user->id)->count());

        $this->product->update(['is_phone_inquiry' => false]);
        $this->member()->putJson(self::API.'/checkout', ['use_points' => 0])->assertOk();
        $this->placeOrder($this->user, ['expected_total_amount' => $total])->assertStatus(201);
    }
}
