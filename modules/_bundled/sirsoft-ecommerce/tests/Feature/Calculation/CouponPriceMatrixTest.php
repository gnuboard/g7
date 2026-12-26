<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Models\FieldDefinition;
use App\Models\FieldValue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\TempOrderService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 쿠폰 적용가 = 그 상품 1개만 사는 주문서의 상품 금액 (1원 단위).
 *
 * 세 값을 맞춘다: 상품에 보인 쿠폰 적용가, 가진 쿠폰의 모든 조합을 계산기에 하나씩 넣어 찾은 가장 싼 금액(찾기 코드를 쓰지
 * 않는다), 주문서를 열었을 때 미리 고른 쿠폰으로 계산된 상품 금액. 주요 경우는 손으로 적은 금액과도 맞춘다.
 */
class CouponPriceMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    private const DESKTOP_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    /**
     * 등급·통화·적립 설정과 데스크톱 접속 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
        request()->headers->set('User-Agent', self::DESKTOP_AGENT);
    }

    /**
     * 쿠폰 묶음 — [대상(p 상품·o 주문), 방식, 값, 덮어쓰기] 목록과 20,000원·할인 없음일 때의 손 기대값.
     *
     * @return array<string, array{0: array<int, array<int, mixed>>, 1: int}> 묶음
     */
    private static function couponSets(): array
    {
        return [
            'none' => [[], 20000],
            'one_fixed' => [[['p', 'fixed', 3000]], 17000],
            'one_rate_capped' => [[['p', 'rate', 50, ['discount_max_amount' => 2500]]], 17500],
            // 정액 뒤 정률: 17000 − 1700 = 15300 / 정률 뒤 정액: 18000 − 3000 = 15000
            'fixed_and_rate' => [[['p', 'fixed', 3000], ['p', 'rate', 10]], 15000],
            'best_two_of_four' => [[['p', 'fixed', 1000], ['p', 'fixed', 4000], ['p', 'rate', 5], ['p', 'fixed', 2500]], 13500],
            // 상품 3000 → 17000, 주문 10% 1700 → 15300
            'product_and_order' => [[['p', 'fixed', 3000], ['o', 'rate', 10]], 15300],
            // 중복 불가 6000 이 중복 가능 두 장(3000 + 1700)보다 크다
            'exclusive_wins' => [[['p', 'fixed', 6000, ['is_combinable' => false]], ['p', 'fixed', 3000], ['o', 'rate', 10]], 14000],
            'exclusive_loses' => [[['p', 'fixed', 4000, ['is_combinable' => false]], ['p', 'fixed', 3000], ['o', 'rate', 10]], 15300],
            // 상품 쿠폰을 쓰면 17000 이라 주문 쿠폰 최소 18000 이 깨진다 — 주문 쿠폰만 쓰는 편이 싸다
            'order_minimum_blocks_combo' => [[['p', 'fixed', 3000], ['o', 'fixed', 5000, ['min_order_amount' => 18000]]], 15000],
            'minimum_not_met' => [[['p', 'fixed', 3000, ['min_order_amount' => 20001]], ['o', 'fixed', 900]], 19100],
            'hidden_from_product' => [[['p', 'fixed', 9000, ['show_in_product_price' => false]], ['o', 'fixed', 900]], 19100],
            'over_the_price' => [[['p', 'fixed', 90000], ['o', 'fixed', 900]], 0],
            'odd_rates' => [[['p', 'rate', 7], ['p', 'rate', 13], ['o', 'rate', 3, ['discount_max_amount' => 333]]], 15849],
        ];
    }

    /**
     * 판매가 할인 15종 × 쿠폰 묶음 13종.
     *
     * @return array<string, array{0: string, 1: string}> [할인 종류, 묶음 이름]
     */
    public static function matrix(): array
    {
        $rows = [];
        foreach (self::SALE_KINDS as $sale) {
            foreach (array_keys(self::couponSets()) as $set) {
                $rows["{$sale} × {$set}"] = [$sale, $set];
            }
        }

        return $rows;
    }

    /**
     * 회원: 판매가 할인 × 쿠폰 조합마다 쿠폰 적용가 = 모든 조합의 최저가 = 주문서 상품 금액.
     *
     * @scenario case=coupon_price_sale_kind_by_coupon_set
     *
     * @effects coupon_price_equals_checkout_amount
     *
     * @param  string  $sale  판매가 할인 종류
     * @param  string  $set  쿠폰 묶음
     * @return void 반환값 없음
     */
    #[DataProvider('matrix')]
    public function test_coupon_price_equals_exhaustive_minimum_and_checkout(string $sale, string $set): void
    {
        [$coupons, $byHand] = self::couponSets()[$set];
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000);
        $this->applySaleKind($sale, [$product], (int) $member->id);
        $issues = $this->issue($member, $coupons);

        $quote = $this->quote($product->fresh(), (int) $member->id);
        $shown = array_values(array_filter($issues, fn (CouponIssue $i) => (bool) $i->coupon->show_in_product_price));

        if ($sale === 'none') {
            $this->assertSame($byHand, (int) $quote['coupon_price'], '손 기대값');
        }
        $this->assertSame($this->cheapest($option, (int) $member->id, $shown), (int) $quote['coupon_price'], '모든 조합의 최저가');
        $this->assertSame((int) $quote['sale_price'] - (int) $quote['coupon_price'], (int) $quote['coupon_discount']);
        $this->assertSame((int) $quote['coupon_discount'], (int) array_sum(array_column($quote['coupon_applied'], 'discount_amount')), '적용 쿠폰 합');
        if (count($shown) === count($issues)) {
            $this->assertSame((int) $quote['coupon_price'], $this->checkoutAmount($option, $member), '주문서 상품 금액');
        }
    }

    /**
     * 쿠폰의 조건 경우 — [쿠폰 덮어쓰기, 기대 쿠폰 적용가(20,000원, 3,000원 쿠폰)].
     *
     * @return array<string, array{0: array<string, mixed>, 1: int}> 경우
     */
    public static function couponConditions(): array
    {
        return [
            'min_amount_met' => [['conditions' => ['min_amount' => 20000]], 17000],
            'min_amount_missed' => [['conditions' => ['min_amount' => 20001]], 20000],
            'device_met' => [['conditions' => ['devices' => ['desktop']]], 17000],
            'device_missed' => [['conditions' => ['devices' => ['mobile']]], 20000],
            'country_met' => [['conditions' => ['shipping_countries' => ['KR']]], 17000],
            'country_missed' => [['conditions' => ['shipping_countries' => ['US']]], 20000],
            'quantity_missed' => [['conditions' => ['min_quantity' => 2]], 20000],
            'payment_method_not_chosen' => [['conditions' => ['payment_methods' => ['dbank']]], 20000],
            'order_cap' => [['conditions' => ['max_discount_per_order' => 1200]], 18800],
            'month_cap' => [['conditions' => ['max_discount_per_member_month' => 700]], 19300],
            'grade_met' => [['target_grade_ids' => ['gold']], 17000],
            'grade_missed' => [['target_grade_ids' => ['basic']], 20000],
            'not_started' => [['valid_from' => 'tomorrow'], 20000],
            'scope_other_product' => [['target_scope' => CouponTargetScope::PRODUCTS], 20000],
        ];
    }

    /**
     * 쿠폰 자체 조건·한도·대상 등급·적용 범위가 쿠폰 적용가와 주문서에서 똑같이 판정된다.
     *
     * @scenario case=coupon_price_coupon_conditions
     *
     * @effects coupon_price_equals_checkout_amount
     *
     * @param  array<string, mixed>  $overrides  쿠폰 덮어쓰기
     * @param  int  $expected  기대 쿠폰 적용가
     * @return void 반환값 없음
     */
    #[DataProvider('couponConditions')]
    public function test_coupon_conditions_are_judged_like_checkout(array $overrides, int $expected): void
    {
        $member = $this->scenarioMember();
        if (isset($overrides['target_grade_ids'])) {
            $overrides['target_grade_ids'] = [$overrides['target_grade_ids'] === ['gold'] ? $this->goldGrade->id : $this->basicGrade->id];
        }
        if (isset($overrides['valid_from'])) {
            $overrides['valid_from'] = now()->addDay();
        }
        [$product, $option] = $this->scenarioProduct(20000);
        $this->issue($member, [['p', 'fixed', 3000, $overrides]]);

        $this->assertSame($expected, (int) $this->quote($product, (int) $member->id)['coupon_price']);
        $this->assertSame($expected, $this->checkoutAmount($option, $member));
    }

    /**
     * 생일 달 조건은 등급 할인·쿠폰 모두 이번 달 생일인 회원에게만 들어간다.
     *
     * @scenario case=coupon_price_birthday
     *
     * @effects coupon_price_equals_checkout_amount
     *
     * @return void 반환값 없음
     */
    public function test_birthday_month_condition(): void
    {
        [$product, $option] = $this->scenarioProduct(20000);
        $this->goldRule(['birthday_month' => true]);
        $born = $this->scenarioMember();
        $other = $this->scenarioMember();
        $field = FieldDefinition::query()->create([
            'field_set' => 'core.user', 'key' => 'i1008_birth', 'source_type' => 'custom', 'source_identifier' => 'custom', 'type' => 'date',
            'storage' => 'value', 'name' => ['ko' => '생일', 'en' => 'Birthday'], 'enabled' => true, 'sort_order' => 900,
        ]);
        app(EcommerceSettingsService::class)->setSetting('promotion.birthday_field_key', 'i1008_birth');
        $thisMonth = now(TimezoneHelper::getSiteTimezone())->startOfMonth()->subYears(30);
        foreach ([[$born, $thisMonth], [$other, $thisMonth->copy()->addMonths(2)]] as [$member, $date]) {
            FieldValue::query()->create(['field_definition_id' => $field->id, 'owner_type' => FieldValue::OWNER_USER, 'owner_id' => $member->id, 'value_date' => $date->format('Y-m-d').' 00:00:00']);
        }
        foreach ([$born, $other] as $member) {
            $this->issue($member, [['p', 'fixed', 1000, ['conditions' => ['birthday_month' => true]]]]);
        }

        foreach ([[$born, 17000], [$other, 20000]] as [$member, $expected]) {
            $this->assertSame($expected, (int) $this->quote($product, (int) $member->id)['coupon_price']);
            $this->assertSame($expected, $this->checkoutAmount($option, $member));
        }
    }

    /**
     * 상품이 여러 종류인 주문서도 미리 고른 쿠폰이 오류 없이 적용되고, 쿠폰 한 장은 한 상품에만 쓴다.
     *
     * @scenario case=checkout_preselect_multiple_products
     *
     * @effects checkout_preselects_best_coupons
     *
     * @return void 반환값 없음
     */
    public function test_checkout_preselection_with_several_products(): void
    {
        $member = $this->scenarioMember();
        [, $cheap] = $this->scenarioProduct(10000);
        [, $dear] = $this->scenarioProduct(50000);
        [$rate, $fixed] = $this->issue($member, [['p', 'rate', 10], ['p', 'fixed', 2000], ['o', 'fixed', 1000]]);

        $temp = app(TempOrderService::class)->createTempOrderFromDirectItems(array_map(
            fn (ProductOption $o) => ['product_id' => $o->product_id, 'product_option_id' => $o->id, 'quantity' => 1],
            [$cheap, $dear]
        ), (int) $member->id, null);

        // 비싼 상품에 10%(5,000) + 2,000, 주문 1,000
        $this->assertSame([$dear->id => [$rate->id, $fixed->id]], $temp->calculation_input['promotions']['item_coupons']);
        $this->assertSame(8000, (int) $temp->calculation_result['summary']['total_discount']);
        $this->assertSame([], $temp->calculation_result['validation_errors'] ?? []);
    }

    /**
     * 적용 대상이 「특정 상품」인 주문·배송비 쿠폰은 대상 상품이 없는 주문에 저절로 고르지 않고, 상품 화면의 쿠폰 적용가에도 넣지 않는다.
     *
     * 주문서의 쿠폰 목록은 이런 쿠폰을 숨긴다 — 미리 고르면 「적용할 수 없는 쿠폰」이 적용된 채 결제된다.
     *
     * @scenario case=checkout_preselect_target_scope
     *
     * @effects checkout_preselects_best_coupons
     *
     * @return void 반환값 없음
     */
    public function test_checkout_preselection_skips_order_and_shipping_coupons_for_other_products(): void
    {
        $member = $this->scenarioMember();
        $policy = $this->scenarioShippingPolicy(baseFee: 3000);
        [$target, $targetOption] = $this->scenarioProduct(10000, policy: $policy);
        [$other, $otherOption] = $this->scenarioProduct(10000, policy: $policy);
        $issues = $this->issue($member, [['o', 'fixed', 4000, ['target_scope' => 'products']], ['s', 'fixed', 3000, ['target_scope' => 'products']]]);
        foreach ($issues as $issue) {
            $issue->coupon->includedProducts()->attach($target->id, ['type' => 'include']);
        }
        [$order, $shipping] = array_map(fn (CouponIssue $i) => (int) $i->id, $issues);

        $promotions = $this->openCheckout($otherOption, $member)->calculation_input['promotions'];
        $this->assertNull($promotions['order_coupon_issue_id']);
        $this->assertNull($promotions['shipping_coupon_issue_id']);
        $this->assertSame(10000, $this->checkoutAmount($otherOption, $member));
        $this->assertNotSame(6000, (int) ($this->quote($other, (int) $member->id)['coupon_price'] ?? 0));

        // 대상 상품을 사면 전처럼 고른다
        $promotions = $this->openCheckout($targetOption, $member)->calculation_input['promotions'];
        $this->assertSame([$order, $shipping], [$promotions['order_coupon_issue_id'], $promotions['shipping_coupon_issue_id']]);
        $this->assertSame(6000, (int) $this->quote($target, (int) $member->id)['coupon_price']);
    }

    /**
     * 전화 문의 상품의 응답에는 쿠폰 적용가·결제수단별 금액처럼 판매가를 짐작할 수 있는 값이 없다.
     *
     * @scenario case=coupon_price_masked_for_phone_inquiry
     *
     * @effects phone_inquiry_hides_coupon_price
     *
     * @return void 반환값 없음
     */
    public function test_phone_inquiry_product_hides_every_new_price_key(): void
    {
        $member = $this->createUser(); // 상품 조회 권한은 회원 역할에 있다
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $this->goldGrade->id, 'assigned_at' => now()]);
        [$product] = $this->scenarioProduct(20000, productOverrides: ['is_phone_inquiry' => true, 'sales_status' => 'on_sale', 'display_status' => 'visible']);
        $this->goldRule(['payment_methods' => ['dbank']]);
        $this->issue($member, [['p', 'fixed', 3000]]);

        $data = $this->actingAs($member, 'sanctum')->getJson("/api/modules/sirsoft-ecommerce/products/{$product->product_code}")->assertOk()->json('data');
        foreach (['base_price', 'coupon_price', 'coupon_price_formatted', 'multi_currency_coupon_price', 'coupon_discount_amount', 'coupon_applied', 'points_earning', 'payment_prices', 'quantity_prices'] as $key) {
            $this->assertArrayHasKey($key, $data);
            $this->assertNull($data[$key], $key);
        }
    }

    /**
     * 회원 1인 사용 한도를 다 쓴 쿠폰은 넣지 않고, 한도 1회 쿠폰을 두 장 가져도 한 장만 넣는다.
     *
     * @scenario case=coupon_price_per_user_limit
     *
     * @effects coupon_price_equals_checkout_amount
     *
     * @return void 반환값 없음
     */
    public function test_per_user_limit_counts_past_and_current_use(): void
    {
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000);
        [$first] = $this->issue($member, [['p', 'fixed', 3000, ['per_user_limit' => 1]]]);
        $second = $first->replicate()->fill(['coupon_code' => 'T'.uniqid()]);
        $second->save();

        $this->assertSame(17000, (int) $this->quote($product, (int) $member->id)['coupon_price'], '두 장 중 한 장만');
        $this->assertSame(17000, $this->checkoutAmount($option, $member));

        $second->forceFill(['used_at' => now(), 'status' => 'used'])->save();
        $this->assertSame(20000, (int) $this->quote($product, (int) $member->id)['coupon_price'], '이미 한 번 썼다');
        $this->assertSame(20000, $this->checkoutAmount($option, $member));
    }

    /**
     * 자동 적용 쿠폰: 비회원에게도 들어가고, 가진 쿠폰과 겨뤄 유리한 쪽이 남으며, 상품 화면 반영을 끄면 빠진다.
     *
     * @scenario case=coupon_price_auto_coupons
     *
     * @effects coupon_price_equals_checkout_amount
     *
     * @return void 반환값 없음
     */
    public function test_auto_coupons_apply_to_guest_and_compete_with_held_coupons(): void
    {
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000);
        $auto = $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'fixed', 2000, ['issue_method' => CouponIssueMethod::AUTO_APPLY, 'is_combinable' => false]);

        $guest = $this->quote($product, null);
        $this->assertSame([18000, true], [(int) $guest['coupon_price'], $guest['coupon_applied'][0]['auto_applied']]);
        $this->assertSame(18000, $this->checkoutAmount($option, null));

        $this->issue($member, [['p', 'fixed', 5000]]);
        $this->assertSame(15000, (int) $this->quote($product, (int) $member->id)['coupon_price'], '가진 쿠폰이 더 크다');
        $this->assertSame(15000, $this->checkoutAmount($option, $member));

        $auto->update(['show_in_product_price' => false]);
        $this->assertSame(20000, (int) $this->quote($product, null)['coupon_price'], '상품 화면 반영을 껐다');
        $this->assertSame(18000, $this->checkoutAmount($option, null), '주문서에서는 그대로 붙는다');
    }

    /**
     * 기본 옵션 추가금·소수 통화·비회원에서도 표시가와 주문서 금액이 같다.
     *
     * @scenario case=coupon_price_option_and_decimal_currency
     *
     * @effects coupon_price_equals_checkout_amount
     *
     * @return void 반환값 없음
     */
    public function test_default_option_and_decimal_currency(): void
    {
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000, adjustment: 1500);
        $this->scenarioExtraOption($product, 9000);
        $this->issue($member, [['p', 'rate', 10], ['o', 'fixed', 500]]);
        $this->assertSame(18850, (int) $this->quote($product, (int) $member->id)['coupon_price'], '21500 − 2150 − 500');
        $this->assertSame(18850, $this->checkoutAmount($option, $member));

        $this->useDollarBaseCurrency();
        [$dollar, $dollarOption] = $this->scenarioProduct(19.99);
        $quote = $this->quote($dollar, (int) $member->id);
        // 19.99 − 1.99(10% 내림) − 18.00(500 은 남은 금액까지만)
        $this->assertSame(0.0, round((float) $quote['coupon_price'], 2));
        $this->assertSame(round((float) $quote['coupon_price'], 2), round((float) $this->checkoutSummary($dollarOption, $member)['amount'], 2));
        CouponIssue::query()->whereHas('coupon', fn ($q) => $q->where('target_type', CouponTargetType::ORDER_AMOUNT->value))->delete();
        $this->assertSame(18.0, round((float) $this->quote($dollar, (int) $member->id)['coupon_price'], 2));
        $this->assertSame(18.0, round((float) $this->checkoutSummary($dollarOption, $member)['amount'], 2));
    }

    /**
     * 적립 예정은 쿠폰 적용가로 산 주문서의 적립 예정과 같고, 비회원은 0이다.
     *
     * @scenario case=coupon_price_points_earning
     *
     * @effects quote_points_equal_checkout_points
     *
     * @return void 반환값 없음
     */
    public function test_points_earning_matches_checkout(): void
    {
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000);
        $this->issue($member, [['p', 'fixed', 3000]]);

        $points = $this->quote($product, (int) $member->id)['points_earning'];
        $this->assertSame(170, $points);
        $this->assertSame($points, $this->checkoutSummary($option, $member)['points']);
        $this->assertSame(0, $this->quote($product, null)['points_earning']);
    }

    /**
     * 결제수단 조건 할인은 가격에서 빠지고 그 결제수단으로 산 금액이 따로 실린다 — 등급 할인과 쿠폰 모두.
     *
     * @scenario case=quote_payment_method_rows
     *
     * @effects quote_payment_row_equals_checkout
     *
     * @return void 반환값 없음
     */
    public function test_payment_method_rows_match_checkout_with_that_method(): void
    {
        // 주문서가 두 수단을 내놓는 상점 — 신용카드 사용, 입금 계좌 있음
        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('order_settings.payment_methods', array_map(
            fn (array $m) => ['is_active' => in_array($m['id'], ['card', 'dbank'], true) ? true : ($m['is_active'] ?? false)] + $m,
            $settings->getSetting('order_settings.payment_methods', [])
        ));
        $settings->setSetting('order_settings.bank_accounts', [['bank_code' => '004', 'account_number' => '000-00', 'account_holder' => '상점', 'is_active' => true, 'is_default' => true]]);
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000);
        $this->goldRule(['payment_methods' => ['dbank']]);
        $this->issue($member, [['o', 'fixed', 1000, ['conditions' => ['payment_methods' => ['card']]]]]);

        $quote = $this->quote($product, (int) $member->id, true);
        $this->assertSame(20000, (int) $quote['coupon_price']);
        $this->assertSame(['dbank' => 18000, 'card' => 19000], array_map('intval', array_column($quote['payment_prices'], 'price', 'method')));
        $this->assertSame(18000, $this->amount($option, 1, (int) $member->id, paymentMethod: 'dbank'));
        $this->assertArrayNotHasKey('payment_prices', $this->quote($product, (int) $member->id), '목록에는 싣지 않는다');
    }

    /**
     * 최소 수량 조건 할인은 그 수량의 금액으로 실리고, 여러 개라서 최소 금액이 채워진 할인만으로는 줄이 생기지 않는다.
     *
     * @scenario case=quote_quantity_rows
     *
     * @effects quote_quantity_row_equals_checkout
     *
     * @return void 반환값 없음
     */
    public function test_quantity_rows_match_checkout_with_that_quantity(): void
    {
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000);
        $rule = $this->goldRule(['min_quantity' => 3]);

        $quote = $this->quote($product, (int) $member->id, true);
        $this->assertSame(20000, (int) $quote['coupon_price']);
        $this->assertSame([['quantity' => 3, 'total' => 54000, 'unit_price' => 18000, 'discount' => 6000]], array_map(fn ($r) => array_map('intval', $r), $quote['quantity_prices']));
        $this->assertSame(54000, $this->amount($option, 3, (int) $member->id));

        $product->update(['max_purchase_qty' => 2]);
        $this->assertSame([], $this->quote($product->fresh(), (int) $member->id, true)['quantity_prices'], '살 수 없는 수량');
        $product->update(['max_purchase_qty' => 0]);
        $rule->update(['conditions' => ['min_amount' => 40000]]);
        $this->assertSame([], $this->quote($product->fresh(), (int) $member->id, true)['quantity_prices'], '수량 조건이 아니다');
    }

    /**
     * 확장이 계산기 훅으로 더한 할인과 쿠폰 후보 필터가 쿠폰 적용가·주문서에 같이 들어간다.
     *
     * @scenario case=coupon_price_extension_contribution
     *
     * @effects extension_contributes_to_quote_and_checkout
     *
     * @return void 반환값 없음
     */
    public function test_extension_hooks_reach_quote_and_checkout(): void
    {
        $member = $this->scenarioMember();
        [$product, $option] = $this->scenarioProduct(20000);
        $issues = $this->issue($member, [['p', 'fixed', 3000], ['p', 'fixed', 1000]]);

        $dropBig = fn (array $candidates) => array_values(array_filter($candidates, fn (CouponIssue $i) => (int) $i->id !== (int) $issues[0]->id));
        $preloaded = [];
        $preload = function ($reads, $products, $viewerId) use (&$preloaded) {
            $preloaded[] = [$products->count(), $viewerId];
        };
        $tag = fn (array $quote) => $quote + ['vendor_note' => 'ok'];
        HookManager::addFilter('sirsoft-ecommerce.coupon.filter_best_candidates', $dropBig);
        HookManager::addAction('sirsoft-ecommerce.price_quote.preload', $preload);
        HookManager::addFilter('sirsoft-ecommerce.price_quote.filter_result', $tag);
        try {
            $quote = $this->quote($product, (int) $member->id);
            $this->assertSame(19000, (int) $quote['coupon_price']);
            $this->assertSame('ok', $quote['vendor_note']);
            $this->assertSame([[1, (int) $member->id]], $preloaded);
            $this->assertSame(19000, $this->checkoutAmount($option, $member));
        } finally {
            HookManager::removeFilter('sirsoft-ecommerce.coupon.filter_best_candidates', $dropBig);
            HookManager::removeAction('sirsoft-ecommerce.price_quote.preload', $preload);
            HookManager::removeFilter('sirsoft-ecommerce.price_quote.filter_result', $tag);
        }
    }

    /**
     * 미리 선택 설정을 끄면 주문서 쿠폰은 비고, 켜면 배송비 쿠폰까지 고른다. 구매자가 바꾸면 안내가 꺼진다.
     *
     * @scenario case=checkout_preselect_setting
     *
     * @effects checkout_preselects_best_coupons
     *
     * @return void 반환값 없음
     */
    public function test_checkout_preselection_follows_the_setting(): void
    {
        $member = $this->scenarioMember();
        [, $option] = $this->scenarioProduct(20000, policy: $this->scenarioShippingPolicy(baseFee: 3000));
        [$item, $order, $shipping] = $this->issue($member, [['p', 'fixed', 3000], ['o', 'fixed', 1000], ['s', 'fixed', 2000]]);

        $temp = $this->openCheckout($option, $member);
        $this->assertSame([$option->id => [$item->id]], $temp->calculation_input['promotions']['item_coupons']);
        $this->assertSame([$order->id, $shipping->id], [$temp->calculation_input['promotions']['order_coupon_issue_id'], $temp->calculation_input['promotions']['shipping_coupon_issue_id']]);
        $this->assertTrue($temp->calculation_input['coupons_preselected']);

        $service = app(TempOrderService::class);
        $this->assertTrue($service->updateTempOrder((int) $member->id, null, usePoints: null)->calculation_input['coupons_preselected'], '쿠폰을 바꾸지 않았다');
        $changed = $service->updateTempOrder((int) $member->id, null, ['order_coupon_issue_id' => null], null);
        $this->assertFalse($changed->calculation_input['coupons_preselected']);
        $this->assertNull($changed->calculation_input['promotions']['order_coupon_issue_id'], '뺀 쿠폰을 다시 고르지 않는다');

        app(EcommerceSettingsService::class)->setSetting('promotion.preselect_best_coupons', false);
        $off = $this->openCheckout($option, $member);
        $this->assertSame([[], null, null], array_values($off->calculation_input['promotions']));
        $this->assertFalse($off->calculation_input['coupons_preselected']);
    }

    /**
     * 쿠폰을 가진 회원의 목록 견적도 상품 수에 따라 조회 수가 늘지 않는다.
     *
     * @scenario case=coupon_price_query_count
     *
     * @effects coupon_price_query_count_is_flat
     *
     * @return void 반환값 없음
     */
    public function test_query_count_does_not_grow_with_products(): void
    {
        $member = $this->scenarioMember();
        $products = array_map(fn () => $this->scenarioProduct(20000)[0], range(1, 10));
        $this->applySaleKind('month_cap', $products, (int) $member->id);
        $this->issue($member, [['p', 'fixed', 3000, ['per_user_limit' => 2]], ['p', 'rate', 10, ['conditions' => ['max_discount_per_member_month' => 5000]]], ['o', 'fixed', 1000, ['per_user_limit' => 1]]]);
        $count = function (int $n) use ($products, $member): int {
            $rows = Product::query()->whereIn('id', array_map(fn (Product $p) => $p->id, array_slice($products, 0, $n)))->get();
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(PriceQuoteService::class)->attach($rows, (int) $member->id);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertCount($n, $rows->filter(fn (Product $p) => ($p->price_quote['coupon_discount'] ?? 0) > 0));

            return $queries;
        };
        $count(1); // 데우기
        $this->assertSame($count(2), $count(10));
    }

    /**
     * 쿠폰을 발급한다.
     *
     * @param  User  $member  회원
     * @param  array<int, array<int, mixed>>  $rows  [대상, 방식, 값, 덮어쓰기]
     * @return array<int, CouponIssue> 발급
     */
    private function issue(User $member, array $rows): array
    {
        $targets = ['p' => CouponTargetType::PRODUCT_AMOUNT, 'o' => CouponTargetType::ORDER_AMOUNT, 's' => CouponTargetType::SHIPPING_FEE];

        return array_map(fn (array $r) => $this->scenarioCoupon($member, $targets[$r[0]], $r[1], $r[2], $r[3] ?? [])->load('coupon'), $rows);
    }

    /**
     * 골드 10% 등급 할인을 만든다.
     *
     * @param  array<string, mixed>  $conditions  조건
     * @return GradeDiscountRule 규칙
     */
    private function goldRule(array $conditions): GradeDiscountRule
    {
        return GradeDiscountRule::create([
            'grade_id' => $this->goldGrade->id, 'name' => ['ko' => '골드 10%', 'en' => 'Gold 10%'],
            'discount_type' => 'rate', 'discount_value' => 10, 'conditions' => $conditions,
        ]);
    }

    /**
     * 견적을 읽는다.
     *
     * @param  Product  $product  상품
     * @param  int|null  $viewerId  보는 회원
     * @param  bool  $variants  상세 줄 포함
     * @return array<string, mixed> 견적
     */
    private function quote(Product $product, ?int $viewerId, bool $variants = false): array
    {
        $product = $product->fresh();
        app(PriceQuoteService::class)->attach(collect([$product]), $viewerId, $variants);

        return $product->price_quote;
    }

    /**
     * 가진 쿠폰의 모든 조합(상품 쿠폰 0~2장의 순서 × 주문 쿠폰)을 계산기에 넣어 가장 싼 상품 금액을 찾는다.
     *
     * @param  ProductOption  $option  옵션
     * @param  int  $userId  회원
     * @param  array<int, CouponIssue>  $issues  발급
     * @return int 최저 금액
     */
    private function cheapest(ProductOption $option, int $userId, array $issues): int
    {
        $ids = fn (CouponTargetType $type) => array_values(array_map(fn (CouponIssue $i) => (int) $i->id, array_filter($issues, fn (CouponIssue $i) => $i->coupon->target_type === $type)));
        $items = $ids(CouponTargetType::PRODUCT_AMOUNT);
        $itemSets = [[]];
        foreach ($items as $a) {
            $itemSets[] = [$a];
            foreach ($items as $b) {
                if ($a !== $b) {
                    $itemSets[] = [$a, $b];
                }
            }
        }
        $best = PHP_INT_MAX;
        foreach ($itemSets as $set) {
            foreach ([null, ...$ids(CouponTargetType::ORDER_AMOUNT)] as $order) {
                $amount = $this->amount($option, 1, $userId, $set, $order);
                $best = $amount === null ? $best : min($best, $amount);
            }
        }

        return $best;
    }

    /**
     * 계산기로 상품 금액(쿠폰까지 뺀 금액)을 구한다.
     *
     * @param  ProductOption  $option  옵션
     * @param  int  $quantity  수량
     * @param  int|null  $userId  회원
     * @param  array<int, int>  $itemCoupons  상품 쿠폰
     * @param  int|null  $orderCoupon  주문 쿠폰
     * @param  string|null  $paymentMethod  결제수단
     * @return int|null 금액 (쓸 수 없는 조합이면 null)
     */
    private function amount(ProductOption $option, int $quantity, ?int $userId, array $itemCoupons = [], ?int $orderCoupon = null, ?string $paymentMethod = null): ?int
    {
        $result = $this->scenarioCalc(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: $quantity)],
            couponIssueIds: array_values(array_filter([$orderCoupon])),
            itemCoupons: $itemCoupons === [] ? [] : [$option->id => $itemCoupons],
            shippingAddress: new ShippingAddress(countryCode: 'KR', zipcode: '06236'),
            userId: $userId,
            paymentMethod: $paymentMethod,
            device: DiscountContext::requestDevice(),
        ));
        $s = $result->summary;

        return $result->hasValidationErrors() ? null : (int) ($s->subtotal - $s->saleDiscount - $s->productCouponDiscount - $s->orderCouponDiscount);
    }

    /**
     * 바로 구매로 주문서를 연다.
     *
     * @param  ProductOption  $option  옵션
     * @param  User|null  $member  회원
     * @return TempOrder 임시 주문
     */
    private function openCheckout(ProductOption $option, ?User $member): TempOrder
    {
        return app(TempOrderService::class)->createTempOrderFromDirectItems(
            [['product_id' => $option->product_id, 'product_option_id' => $option->id, 'quantity' => 1]],
            $member !== null ? (int) $member->id : null,
            $member === null ? 'ck_'.uniqid() : null,
        );
    }

    /**
     * 주문서를 열어 상품 금액과 적립 예정을 읽는다.
     *
     * @param  ProductOption  $option  옵션
     * @param  User|null  $member  회원
     * @return array{amount: int|float, points: int} 상품 금액·적립 예정
     */
    private function checkoutSummary(ProductOption $option, ?User $member): array
    {
        $s = $this->openCheckout($option, $member)->calculation_result['summary'];

        return ['amount' => $s['subtotal'] - $s['total_discount'], 'points' => (int) $s['points_earning']];
    }

    /**
     * 주문서 상품 금액.
     *
     * @param  ProductOption  $option  옵션
     * @param  User|null  $member  회원
     * @return int 금액
     */
    private function checkoutAmount(ProductOption $option, ?User $member): int
    {
        return (int) $this->checkoutSummary($option, $member)['amount'];
    }
}
