<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Http\Resources\CouponResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\DownloadableCouponResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\ProductListResource;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\CheckoutDataService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Services\PurchaseEligibilityService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;
use Modules\Sirsoft\Ecommerce\Services\UserCouponService;
use Modules\Sirsoft\Ecommerce\Support\SaleDiscountLineLabel;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 할인 표시 이름 — 어느 등급이라서, 어느 규칙이 얼마를 깎았는지 응답이 이름과 금액으로 싣는다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/sale-display-names.yaml
 */
class SaleDisplayNamesTest extends ModuleTestCase
{
    protected MemberGrade $gold;

    protected User $member;

    /**
     * 골드 등급과 골드 회원을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        MemberGrade::query()->delete();
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $this->gold = MemberGrade::create(['name' => ['ko' => '골드', 'en' => 'Gold'], 'rank' => 2]);
        app(MemberGradeService::class)->forget();
        $this->member = $this->createUser();
        UserGrade::updateOrCreate(['user_id' => $this->member->id], ['grade_id' => $this->gold->id, 'assigned_at' => now()]);
        app(MemberGradeService::class)->forget($this->member->id);
    }

    /**
     * 견적을 붙인 상품 목록 응답의 배지를 돌려준다.
     *
     * @param  Product  $product  상품
     * @param  int|null  $userId  보는 회원 (null = 비회원)
     * @return array<int, array<string, mixed>> 배지
     */
    private function badges(Product $product, ?int $userId): array
    {
        $copy = Product::find($product->id);
        app(PriceQuoteService::class)->attach(collect([$copy]), $userId);

        return (new ProductListResource($copy))->toArray(Request::create('/'))['sale_badges'];
    }

    /**
     * 등급 할인 배지는 규칙 이름과 별도로 등급 이름과 1개 할인액을 싣고, 보는 언어를 따른다.
     *
     * @scenario case=grade_badge_has_grade_name_and_amount
     *
     * @effects grade_badge_has_grade_name_and_amount
     *
     * @return void 반환값 없음
     */
    public function test_grade_badge_carries_grade_name_and_amount(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '우대 할인', 'en' => 'Perk'], 'discount_type' => 'rate', 'discount_value' => 10]);

        $badge = $this->badges($product, $this->member->id)[0];
        $this->assertSame('우대 할인', $badge['label']);
        $this->assertSame('골드', $badge['grade_label']);
        $this->assertSame(1000, (int) $badge['discount_amount']);
        $this->assertStringContainsString('1,000', $badge['discount_amount_formatted']);

        app()->setLocale('en');
        $this->assertSame('Gold', $this->badges($product, $this->member->id)[0]['grade_label']);
    }

    /**
     * 비회원에게는 등급 이름이 실린 배지가 없고, 타임세일 배지는 운영자가 정한 문구를 싣는다.
     *
     * @scenario case=timesale_badge_has_operator_text_without_grade
     *
     * @effects timesale_badge_has_operator_text_without_grade
     *
     * @return void 반환값 없음
     */
    public function test_timesale_badge_carries_operator_text_and_guest_has_no_grade_name(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '우대 할인'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $sale = TimeSale::create([
            'name' => ['ko' => '새벽 세일'], 'badge_text' => ['ko' => '새벽특가'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000]);

        $badges = $this->badges($product, null);

        $this->assertSame(['timesale'], array_column($badges, 'type'));
        $this->assertSame('새벽특가', $badges[0]['badge_text']);
        $this->assertSame('새벽 세일', $badges[0]['label']);
        $this->assertNull($badges[0]['grade_label']);
    }

    /**
     * 스냅샷 재계산은 주문 때 남긴 등급 이름을 되살리고, 이름이 없던 옛 주문은 비워 둔다.
     *
     * @scenario case=snapshot_keeps_grade_name
     *
     * @effects snapshot_keeps_grade_name
     *
     * @return void 반환값 없음
     */
    public function test_snapshot_keeps_the_grade_name_written_at_order_time(): void
    {
        $line = ['kind' => 'grade', 'rule_id' => 1, 'rule_name' => ['ko' => '우대 할인'], 'basis' => 'rate', 'value' => 10, 'grade_id' => 5, 'amount' => 1000];

        $named = SaleDiscountRule::fromSnapshot($line + ['grade_name' => ['ko' => '옛 골드']], []);
        $this->assertSame(['ko' => '옛 골드'], $named->extra['grade_name']);
        $this->assertArrayNotHasKey('grade_name', SaleDiscountRule::fromSnapshot($line, [])->extra);

        $this->assertSame(['label' => '우대 할인', 'grade_label' => null, 'grade_badge' => null], SaleDiscountLineLabel::of($line));
        $this->assertSame('옛 골드', SaleDiscountLineLabel::of($line + ['grade_name' => ['ko' => '옛 골드']])['grade_label']);
    }

    /**
     * 쿠폰 받기 목록은 등급 전용 쿠폰의 등급 이름과 적용 상품을 싣고, 누구나 쓰는 쿠폰은 빈 목록을 싣는다.
     *
     * @scenario case=coupon_zone_has_grade_and_scope
     *
     * @effects coupon_zone_has_grade_and_scope
     *
     * @return void 반환값 없음
     */
    public function test_downloadable_coupon_carries_grade_names_and_scope(): void
    {
        $product = ProductFactory::new()->onSale()->create(['name' => ['ko' => '표시용 청소기', 'en' => 'Vacuum']]);
        $base = ['name' => ['ko' => '표시 쿠폰'], 'target_type' => 'product_amount', 'discount_type' => 'fixed', 'discount_value' => 1000, 'min_order_amount' => 0, 'per_user_limit' => 1, 'issued_count' => 0, 'valid_type' => 'period', 'valid_from' => now()->subDay(), 'valid_to' => now()->addDay(), 'issue_method' => 'download', 'issue_condition' => 'manual', 'issue_status' => 'issuing', 'issue_from' => now()->subDay(), 'issue_to' => now()->addDay(), 'total_quantity' => null];
        $gradeOnly = Coupon::create($base + ['target_grade_ids' => [$this->gold->id], 'target_scope' => 'products']);
        $gradeOnly->products()->attach($product->id, ['type' => 'include']);
        $open = Coupon::create($base + ['target_grade_ids' => null, 'target_scope' => 'all']);

        $rows = collect(app(UserCouponService::class)->getDownloadableCoupons($this->member->id, 50)->items())
            ->mapWithKeys(fn ($coupon) => [(int) $coupon->id => (new DownloadableCouponResource($coupon))->toArray(Request::create('/'))]);

        $this->assertSame(['골드'], $rows[$gradeOnly->id]['target_grade_names']);
        $this->assertSame(['표시용 청소기'], $rows[$gradeOnly->id]['included_product_names']);
        $this->assertSame(1, $rows[$gradeOnly->id]['included_product_count']);
        $this->assertSame([], $rows[$open->id]['target_grade_names']);
        $this->assertSame(0, $rows[$open->id]['included_product_count']);
    }

    /**
     * 내 등급 응답의 등급표에는 켜진 상시할인만 혜택으로 실리고, 꺼졌거나 기간이 끝난 규칙은 빠진다.
     *
     * @scenario case=grade_table_lists_active_discounts
     *
     * @effects grade_table_lists_active_discounts
     *
     * @return void 반환값 없음
     */
    public function test_member_grade_response_lists_active_discount_benefits(): void
    {
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-member-grade.read'],
            ['name' => ['ko' => '내 등급 조회', 'en' => 'View My Grade'], 'type' => PermissionType::User]
        );
        Role::where('identifier', 'user')->first()->permissions()->syncWithoutDetaching([$permission->id]);
        $rule = fn (array $over) => GradeDiscountRule::create($over + ['grade_id' => $this->gold->id, 'name' => ['ko' => '규칙'], 'discount_type' => 'rate', 'discount_value' => 5, 'is_active' => true]);
        $rule(['name' => ['ko' => '전 상품'], 'sort_order' => 1]);
        $rule(['name' => ['ko' => '정액'], 'discount_type' => 'fixed', 'discount_value' => 1000, 'sort_order' => 2, 'conditions' => ['targets' => ['product_ids' => []], 'min_quantity' => 3]]);
        $rule(['name' => ['ko' => '꺼짐'], 'is_active' => false]);
        $rule(['name' => ['ko' => '끝남'], 'conditions' => ['period' => ['from' => null, 'to' => now()->subDay()->toDateTimeString()]]]);

        $data = $this->actingAs($this->member)->getJson('/api/modules/sirsoft-ecommerce/user/member-grade')->assertOk()->json('data');

        $this->assertSame(['전 상품', '정액'], array_column($data['grade']['discounts'], 'label'));
        $this->assertSame('5%', $data['grade']['discounts'][0]['value_formatted']);
        $this->assertStringContainsString('1,000', $data['grade']['discounts'][1]['value_formatted']);
        $this->assertSame([false, true], array_column($data['grade']['discounts'], 'conditional'), '조건이 있는 할인은 조건이 있다고 알린다');
        $byId = collect($data['grades'])->keyBy('id');
        $this->assertCount(2, $byId[$this->gold->id]['discounts']);
        $this->assertSame([], $byId->except($this->gold->id)->first()['discounts']);
    }

    /**
     * 결제수단 조건 할인 금액은 주문서가 내놓는 수단일 때만 싣는다 — 입금 계좌가 없으면 무통장입금 금액을 보이지 않는다.
     *
     * @scenario case=payment_price_only_for_offered_methods
     *
     * @effects payment_price_only_for_offered_methods
     *
     * @return void 반환값 없음
     */
    public function test_payment_price_is_listed_only_for_methods_checkout_offers(): void
    {
        $product = ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 10, 'is_default' => true]);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '무통장 우대'], 'discount_type' => 'rate', 'discount_value' => 10, 'conditions' => ['payment_methods' => ['dbank']]]);
        $settings = app(EcommerceSettingsService::class);
        $methods = function () use ($product): array {
            $copy = Product::find($product->id);
            app(PriceQuoteService::class)->attach(collect([$copy]), $this->member->id, true);

            return array_column($copy->price_quote['payment_prices'] ?? [], 'method');
        };

        $settings->setSetting('order_settings.bank_accounts', [['bank_code' => '004', 'account_number' => '000-00', 'account_holder' => '상점', 'is_active' => true, 'is_default' => true]]);
        $this->assertSame(['dbank'], $methods());

        $settings->setSetting('order_settings.bank_accounts', []);
        $this->assertSame([], $methods());
    }

    /**
     * 등급 엠블럼 값 — 할인 배지·등급 전용 상품·쿠폰·상품 상세 쿠폰이 지금 등급의 색·아이콘을 싣고, 지워진 등급은 비운다.
     *
     * @scenario case=grade_badge_values_on_surfaces
     *
     * @effects grade_badge_values_on_surfaces
     *
     * @return void 반환값 없음
     */
    public function test_grade_badge_values_are_carried_on_every_surface(): void
    {
        $this->gold->update(['badge_color' => '#D97706', 'badge_icon_spec' => ['type' => 'class', 'value' => 'fa-solid fa-crown']]);
        app(MemberGradeService::class)->forget();
        $badge = ['name' => '골드', 'badge_color' => '#D97706', 'badge_icon_spec' => ['type' => 'class', 'value' => 'fa-solid fa-crown']];

        $line = ['kind' => 'grade', 'rule_name' => ['ko' => '우대'], 'grade_name' => ['ko' => '옛 골드'], 'grade_id' => $this->gold->id];
        $this->assertEquals($badge, SaleDiscountLineLabel::of($line)['grade_badge']);
        $this->assertSame('옛 골드', SaleDiscountLineLabel::of($line)['grade_label']);
        $this->assertNull(SaleDiscountLineLabel::of(['grade_id' => 999999] + $line)['grade_badge']);

        $product = ProductFactory::new()->onSale()->create(['min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'visible_locked']);
        $this->assertEquals($badge, app(PurchaseEligibilityService::class)->gradeRestrictionOf($product, $this->member->id)['min_grade_badge']);

        $coupon = Coupon::create(['name' => ['ko' => '골드 쿠폰'], 'target_type' => 'shipping_fee', 'discount_type' => 'rate', 'discount_value' => 10, 'discount_max_amount' => 3000, 'min_order_amount' => 0, 'per_user_limit' => 1, 'issued_count' => 0, 'valid_type' => 'period', 'valid_from' => now()->subDay(), 'valid_to' => now()->addDay(), 'issue_method' => 'download', 'issue_condition' => 'manual', 'issue_status' => 'issuing', 'issue_from' => now()->subDay(), 'issue_to' => now()->addDay(), 'total_quantity' => null, 'target_grade_ids' => [$this->gold->id], 'target_scope' => 'all']);
        $rows = collect(app(UserCouponService::class)->getProductDownloadableCoupons($product->id, $this->member->id))->keyBy('coupon_id');
        $row = $rows[$coupon->id];
        $this->assertSame('rate', $row['discount_type']);
        $this->assertEquals(3000, $row['discount_max_amount']);
        $this->assertSame(['골드'], $row['target_grade_names']);
        $this->assertEquals([$badge], $row['target_grade_badges']);
        // 등급 전용 쿠폰은 비회원 목록에 없다 — 등급 이름·엠블럼도 새지 않는다
        $this->assertNotContains($coupon->id, array_column(app(UserCouponService::class)->getProductDownloadableCoupons($product->id, null), 'coupon_id'));
    }

    /**
     * 관리자 쿠폰·주문서의 끈 자동 쿠폰이 혜택 종류와 등급 전용 엠블럼 값을 싣는다.
     *
     * @scenario case=coupon_kind_values_on_admin_and_checkout
     *
     * @effects coupon_kind_values_on_admin_and_checkout
     *
     * @return void 반환값 없음
     */
    public function test_coupon_kind_and_grade_badges_are_carried_to_admin_and_checkout(): void
    {
        $coupon = Coupon::create(['name' => ['ko' => '골드 배송비'], 'target_type' => 'shipping_fee', 'discount_type' => 'fixed', 'discount_value' => 1000, 'min_order_amount' => 0, 'per_user_limit' => 0, 'issued_count' => 0, 'valid_type' => 'period', 'issue_method' => 'auto_apply', 'issue_condition' => 'manual', 'issue_status' => 'issuing', 'target_grade_ids' => [$this->gold->id], 'target_scope' => 'all']);

        $row = (new CouponResource($coupon->fresh()))->toArray(Request::create('/'));
        $this->assertSame(['골드'], array_column($row['target_grade_badges'], 'name'));
        $this->assertSame('orange', $row['target_type_badge_color']);

        $build = new \ReflectionMethod(CheckoutDataService::class, 'buildAutoCouponOptOuts');
        $temp = new TempOrder(['calculation_input' => ['auto_coupon_opt_outs' => [$coupon->id]]]);
        $this->assertSame([['coupon_id' => $coupon->id, 'name' => '골드 배송비', 'target_type' => 'shipping_fee']], $build->invoke(app(CheckoutDataService::class), $temp));
    }
}
