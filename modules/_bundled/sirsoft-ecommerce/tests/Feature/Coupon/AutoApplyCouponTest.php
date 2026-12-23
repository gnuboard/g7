<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon;

use App\Enums\PermissionType;
use App\Helpers\TimezoneHelper;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueSource;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\OrderAmountChangedException;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\DiscountUsageService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Checkout\PlacesCheckoutOrders;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 자동 적용 쿠폰 — 선택·대상 등급·끄기·고객 쿠폰과의 경합·주문 생성 때 발급 행(비회원 user_id NULL)·「자동 발급」 이름.
 */
class AutoApplyCouponTest extends ModuleTestCase
{
    use PlacesCheckoutOrders;

    protected OrderCalculationService $calculator;

    /**
     * 테스트마다 주문 계산기를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = app(OrderCalculationService::class);
    }

    /**
     * 주문서 항목 정의 메모를 비운다 (롤백된 행이 다음 시험에 남지 않게).
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->forgetCheckoutMemo();
        parent::tearDown();
    }

    /**
     * 상품 옵션 하나.
     *
     * @param  int  $price  판매가
     * @return ProductOption 옵션
     */
    protected function option(int $price): ProductOption
    {
        $product = ProductFactory::new()->create(['selling_price' => $price, 'list_price' => $price, 'tax_status' => 'taxable']);

        return ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
    }

    /**
     * 주문 금액 자동 적용 쿠폰.
     *
     * @param  int  $discount  정액 할인
     * @param  array<string, mixed>  $overrides  덮어쓸 값
     * @return Coupon 쿠폰
     */
    protected function autoCoupon(int $discount, array $overrides = []): Coupon
    {
        return Coupon::create(array_merge([
            'name' => ['ko' => '자동 '.$discount, 'en' => 'Auto '.$discount],
            'target_type' => CouponTargetType::ORDER_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED,
            'discount_value' => $discount,
            'min_order_amount' => 0,
            'issue_method' => CouponIssueMethod::AUTO_APPLY,
            'issue_status' => CouponIssueStatus::ISSUING,
            'issue_from' => now()->subDay(),
            'issue_to' => now()->addDay(),
            'total_quantity' => null,
            'per_user_limit' => 0,
            'target_scope' => CouponTargetScope::ALL,
            'is_combinable' => false,
        ], $overrides));
    }

    /**
     * 계산.
     *
     * @param  ProductOption  $option  옵션
     * @param  int|null  $userId  회원
     * @param  array<int, int>  $couponIssueIds  고객 쿠폰
     * @param  array<int, int>  $optOuts  끈 자동 쿠폰
     * @return OrderCalculationResult 결과
     */
    protected function calc(ProductOption $option, ?int $userId = null, array $couponIssueIds = [], array $optOuts = [])
    {
        return $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 1)],
            couponIssueIds: $couponIssueIds,
            userId: $userId,
            autoCouponOptOuts: $optOuts,
        ));
    }

    /**
     * 중복 불가 자동 적용 쿠폰이 여럿이면 비회원 주문에도 할인이 가장 큰 쿠폰 하나가 자동 적용 표식과 함께 붙는지 확인한다.
     *
     * @scenario case=best_non_combinable_auto_coupon_is_applied_for_guest
     *
     * @effects best_non_combinable_auto_coupon_is_applied_for_guest
     *
     * @return void 반환값 없음
     */
    public function test_best_non_combinable_auto_coupon_is_applied_for_guest(): void
    {
        $option = $this->option(30000);
        $this->autoCoupon(1000);
        $best = $this->autoCoupon(3000);

        $result = $this->calc($option);

        $this->assertSame(3000, $result->summary->orderCouponDiscount);
        $this->assertSame(3000, $result->summary->autoCouponDiscount);
        $coupons = $result->promotions->getAllCoupons();
        $this->assertCount(1, $coupons);
        $this->assertSame($best->id, $coupons[0]->couponId);
        $this->assertTrue($coupons[0]->autoApplied);
    }

    /**
     * 상품금액 정액 자동 쿠폰은 1개당 금액 × 수량으로 견줘, 수량이 많으면 율 쿠폰보다 큰 쪽이 붙는지 확인한다.
     *
     * 10,000원 × 5개에서 정액 1,000원/개(실제 5,000원)와 8%(4,000원) 중 정액이 커야 한다. 고객이 고른 정액 상품
     * 쿠폰과 자동 율 쿠폰이 부딪힐 때도 같은 기준으로 견줘 고객 쿠폰을 지킨다.
     *
     * @scenario case=fixed_product_coupon_estimate_multiplies_quantity
     *
     * @effects fixed_product_coupon_estimate_multiplies_quantity
     *
     * @return void 반환값 없음
     */
    public function test_fixed_product_coupon_estimate_multiplies_quantity(): void
    {
        $option = $this->option(10000);
        $product = ['target_type' => CouponTargetType::PRODUCT_AMOUNT];
        $fixed = $this->autoCoupon(1000, $product);
        $this->autoCoupon(8, array_merge($product, ['discount_type' => CouponDiscountType::RATE]));

        $result = $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 5)],
        ));

        $this->assertSame(5000, $result->summary->productCouponDiscount);
        $coupons = $result->promotions->getAllCoupons();
        $this->assertCount(1, $coupons);
        $this->assertSame($fixed->id, $coupons[0]->couponId);

        // 고객이 고른 정액 상품 쿠폰(5,000) 대 자동 율 쿠폰(4,000) — 고객 쿠폰을 지킨다
        $fixed->delete();
        $user = User::factory()->create();
        $manual = Coupon::create([
            'name' => ['ko' => '고객 정액'], 'target_type' => CouponTargetType::PRODUCT_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED, 'discount_value' => 1000, 'min_order_amount' => 0,
            'issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_status' => CouponIssueStatus::ISSUING,
            'target_scope' => CouponTargetScope::ALL, 'is_combinable' => false,
        ]);
        $issue = CouponIssue::create(['coupon_id' => $manual->id, 'user_id' => $user->id, 'coupon_code' => 'FQ'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDay()]);

        $kept = $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 5)],
            couponIssueIds: [$issue->id],
            userId: $user->id,
        ));

        $this->assertSame(5000, $kept->summary->productCouponDiscount);
        $this->assertSame([], $kept->metadata['auto_coupons']['replaced_coupon_issue_ids'] ?? []);
    }

    /**
     * 대상 등급이 지정된 자동 적용 쿠폰은 해당 등급 회원에게만 붙고, 회원이 끈 쿠폰은 붙지 않는지 확인한다.
     *
     * @scenario case=target_grade_limits_auto_coupon_and_opt_out_removes_it
     *
     * @effects target_grade_limits_auto_coupon_and_opt_out_removes_it
     *
     * @return void 반환값 없음
     */
    public function test_target_grade_limits_auto_coupon_and_opt_out_removes_it(): void
    {
        $option = $this->option(30000);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 2]);
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $coupon = $this->autoCoupon(2000, ['target_grade_ids' => [$gold->id]]);

        $this->assertSame(0, $this->calc($option)->summary->orderCouponDiscount, '비회원은 대상 등급이 아니다');

        $user = User::factory()->create();
        UserGrade::create(['user_id' => $user->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $this->assertSame(2000, $this->calc($option, $user->id)->summary->orderCouponDiscount);
        $this->assertSame(0, $this->calc($option, $user->id, [], [$coupon->id])->summary->orderCouponDiscount, '끈 쿠폰은 붙지 않는다');
    }

    /**
     * 자동 적용 쿠폰과 같은 쿠폰을 고객이 직접 골라 검사에 걸리면, 자동 쿠폰은 그대로 붙고 고객 쿠폰의 오류 안내는 남는지 확인한다.
     *
     * 자동 쿠폰 오류를 쿠폰 ID 로 걷어내면 쿠폰이 같은 고객 쿠폰의 오류까지 사라져, 할인이 빠진 이유가 안내되지 않았다.
     *
     * @scenario case=customer_error_kept_when_same_coupon_is_auto_applied
     *
     * @effects customer_error_kept_when_same_coupon_is_auto_applied
     *
     * @return void 반환값 없음
     */
    public function test_customer_error_kept_when_same_coupon_is_auto_applied(): void
    {
        $first = $this->option(30000);
        $second = $this->option(20000);
        $user = User::factory()->create();
        $coupon = $this->autoCoupon(1000, ['target_type' => CouponTargetType::PRODUCT_AMOUNT, 'is_combinable' => true]);
        $issue = CouponIssue::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'coupon_code' => 'SAME'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDay()]);

        // 한 장을 두 상품에 함께 놓았다 — 둘째 자리는 중복이라 할인되지 않는다
        $result = $this->calculator->calculate(new CalculationInput(
            items: [
                new CalculationItem(productId: $first->product_id, productOptionId: $first->id, quantity: 1),
                new CalculationItem(productId: $second->product_id, productOptionId: $second->id, quantity: 1),
            ],
            itemCoupons: [$first->id => [$issue->id], $second->id => [$issue->id]],
            userId: $user->id,
        ));

        $this->assertSame(['duplicate_issue'], array_map(fn ($error) => $error->code, $result->validationErrors), '고객 쿠폰의 오류는 남는다');
        $this->assertSame([$coupon->id], $result->metadata['auto_coupons']['coupon_ids'], '자동 쿠폰은 빠지지 않는다');
        $this->assertArrayNotHasKey('coupon_issue_id', $result->validationErrors[0]->toArray(), '발급 ID 는 응답에 싣지 않는다');
    }

    /**
     * 자동 적용 쿠폰 스스로 한도에 걸려 빠지면 종전처럼 오류로 남지 않는지 확인한다. 남으면 주문이 막힌다.
     *
     * @scenario case=auto_coupon_own_error_is_dropped
     *
     * @effects auto_coupon_own_error_is_dropped
     *
     * @return void 반환값 없음
     */
    public function test_auto_coupon_own_error_is_dropped(): void
    {
        $option = $this->option(30000);
        $user = User::factory()->create();
        $coupon = $this->autoCoupon(1000, ['target_type' => CouponTargetType::PRODUCT_AMOUNT, 'is_combinable' => true, 'per_user_limit' => 1]);
        $issue = CouponIssue::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'coupon_code' => 'OWN'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDay()]);

        // 고객이 같은 쿠폰을 먼저 써 회원당 1장 한도가 찼다 — 자동분만 빠진다
        $result = $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 1)],
            itemCoupons: [$option->id => [$issue->id]],
            userId: $user->id,
        ));

        $this->assertSame([], $result->validationErrors);
        $this->assertSame(1000, $result->summary->productCouponDiscount);
        $this->assertSame([], $result->metadata['auto_coupons']['coupon_ids'] ?? []);
    }

    /**
     * 같은 자리(주문 금액)에서 더 큰 자동 적용 쿠폰이 고객이 고른 쿠폰을 대신하고, 대체된 발급 ID 가 기록되는지 확인한다.
     *
     * @scenario case=larger_auto_coupon_replaces_customer_coupon_in_same_slot
     *
     * @effects larger_auto_coupon_replaces_customer_coupon_in_same_slot
     *
     * @return void 반환값 없음
     */
    public function test_larger_auto_coupon_replaces_customer_coupon_in_same_slot(): void
    {
        $option = $this->option(30000);
        $user = User::factory()->create();
        $this->autoCoupon(5000);
        $manual = Coupon::create([
            'name' => ['ko' => '고객 1000'], 'target_type' => CouponTargetType::ORDER_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED, 'discount_value' => 1000, 'min_order_amount' => 0,
            'issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_status' => CouponIssueStatus::ISSUING,
            'target_scope' => CouponTargetScope::ALL, 'is_combinable' => false,
        ]);
        $issue = CouponIssue::create(['coupon_id' => $manual->id, 'user_id' => $user->id, 'coupon_code' => 'AA'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDay()]);

        $result = $this->calc($option, $user->id, [$issue->id]);

        $this->assertSame(5000, $result->summary->orderCouponDiscount);
        $this->assertSame([$issue->id], $result->metadata['auto_coupons']['replaced_coupon_issue_ids']);
        $this->assertFalse($result->hasValidationErrors());
    }

    /**
     * 주문 생성 때 자동 적용 쿠폰이 사용 완료 발급 행으로 만들어져 임시 키가 실제 발급 ID 로 바뀌고, 총 발급 한도가 차면 금액 변동 예외로 막히는지 확인한다.
     *
     * @scenario case=order_creation_materializes_used_issue_and_enforces_total_limit
     *
     * @effects order_creation_materializes_used_issue_and_enforces_total_limit
     *
     * @return void 반환값 없음
     */
    public function test_order_creation_materializes_used_issue_and_enforces_total_limit(): void
    {
        $option = $this->option(30000);
        $coupon = $this->autoCoupon(2000, ['total_quantity' => 1]);
        $user = User::factory()->create();
        $result = $this->calc($option, $user->id);

        $processing = app(OrderProcessingService::class);
        $method = new \ReflectionMethod($processing, 'materializeAutoCoupons');
        $ids = $method->invoke($processing, $result, $user->id);

        $this->assertCount(1, $ids);
        $issue = CouponIssue::find($ids[0]);
        $this->assertSame('auto_apply', $issue->issue_source);
        $this->assertSame(CouponIssueRecordStatus::USED, $issue->status);
        $this->assertSame(2000.0, (float) $issue->discount_amount);
        $this->assertSame($ids[0], $result->promotions->getAllCoupons()[0]->couponIssueId, '임시 키가 실제 발급 ID 로 바뀐다');
        $this->assertSame(1, $coupon->fresh()->issued_count);

        // 한도가 찬 뒤 같은 계산 결과로 다시 만들면 금액 변동으로 막는다
        $this->expectException(OrderAmountChangedException::class);
        $method->invoke($processing, $result, $user->id);
    }

    /**
     * 최소 주문금액·적용 상품 범위·쿠폰 사용 불가 줄 때문에 걸 수 없는 자동 적용 쿠폰은 후보에서 빠져, 검증 오류 없이
     * 계산되는지 확인한다(주문 생성이 막히지 않는다, 4-G ①, C-05).
     *
     * @scenario case=auto_coupon_candidates_respect_coupon_own_limits
     *
     * @effects auto_coupon_candidates_respect_coupon_own_limits
     *
     * @return void 반환값 없음
     */
    public function test_auto_coupon_candidates_respect_coupon_own_limits(): void
    {
        $option = $this->option(30000);
        $other = $this->option(20000);
        $this->autoCoupon(3000, ['min_order_amount' => 50000]);
        $scoped = $this->autoCoupon(2000, ['target_type' => CouponTargetType::PRODUCT_AMOUNT, 'target_scope' => CouponTargetScope::PRODUCTS]);
        $scoped->includedProducts()->attach($other->product_id, ['type' => 'include']);

        $result = $this->calc($option);

        $this->assertFalse($result->hasValidationErrors(), '조건 미달 자동 쿠폰이 검증 오류를 내지 않는다');
        $this->assertSame(0, $result->summary->orderCouponDiscount);
        $this->assertSame(0, $result->summary->productCouponDiscount);
        $this->assertSame([], $result->promotions->getAllCoupons());

        // 「쿠폰 사용 불가」 타임세일 줄에는 상품 금액 자동 쿠폰이 붙지 않는다
        $sale = TimeSale::create(['name' => ['ko' => '쿠폰 불가 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale', 'allow_guest' => true, 'exclusive' => false, 'coupon_blocked' => true]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $option->product_id, 'discount_rate' => 10]);
        $this->autoCoupon(1000, ['target_type' => CouponTargetType::PRODUCT_AMOUNT]);

        $blocked = $this->calc($option);
        $this->assertFalse($blocked->hasValidationErrors());
        $this->assertSame(0, $blocked->summary->productCouponDiscount);
    }

    /**
     * 쿠폰 공통 조건의 제외 상품·주문 1건 한도가 고객 쿠폰 계산에도 적용되는지 확인한다(4-G 「target_scope 와 AND」, A-01).
     *
     * @scenario case=coupon_common_conditions_apply_to_coupon_calculation
     *
     * @effects coupon_common_conditions_apply_to_coupon_calculation
     *
     * @return void 반환값 없음
     */
    public function test_coupon_common_conditions_apply_to_coupon_calculation(): void
    {
        $excluded = $this->option(30000);
        $kept = $this->option(20000);
        $user = User::factory()->create();
        $coupon = Coupon::create([
            'name' => ['ko' => '10% 조건'], 'target_type' => CouponTargetType::PRODUCT_AMOUNT,
            'discount_type' => CouponDiscountType::RATE, 'discount_value' => 10, 'min_order_amount' => 0,
            'issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_status' => CouponIssueStatus::ISSUING,
            'target_scope' => CouponTargetScope::ALL, 'is_combinable' => true,
            'conditions' => ['excludes' => ['product_ids' => [$excluded->product_id]], 'max_discount_per_order' => 1500],
        ]);
        $issue = CouponIssue::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'coupon_code' => 'CC'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDay()]);

        $result = $this->calculator->calculate(new CalculationInput(
            items: [
                new CalculationItem(productId: $excluded->product_id, productOptionId: $excluded->id, quantity: 1),
                new CalculationItem(productId: $kept->product_id, productOptionId: $kept->id, quantity: 1),
            ],
            couponIssueIds: [$issue->id],
            userId: $user->id,
        ));

        $applied = $result->promotions->getAllCoupons()[0]->appliedItems;
        $this->assertSame([$kept->id], array_column($applied, 'product_option_id'), '제외 상품에는 쿠폰이 걸리지 않는다');
        $this->assertSame(1500, $result->summary->productCouponDiscount, '20,000 × 10% = 2,000 이 주문 1건 한도 1,500 으로 잘린다');
    }

    /**
     * 결제수단 조건(무통장)이 걸린 자동 적용 쿠폰은 다른 수단을 고른 동안 붙지 않아도 `payment_method_affects_price` 가
     * true 인지 확인한다 — 「결제수단 조건이 걸린 후보가 하나라도 있으면 true」(4-H-4, N-09). 무통장을 고르면 붙는다.
     *
     * @scenario case=payment_conditioned_auto_coupon_marks_payment_method_affects_price
     *
     * @effects payment_conditioned_auto_coupon_marks_payment_method_affects_price
     *
     * @return void 반환값 없음
     */
    public function test_payment_conditioned_auto_coupon_marks_payment_method_affects_price(): void
    {
        $option = $this->option(30000);
        $this->autoCoupon(2000, ['conditions' => ['payment_methods' => ['dbank']]]);
        $calc = fn (?string $method) => $this->calculator->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 1)],
            paymentMethod: $method,
        ));

        $card = $calc('card');
        $this->assertSame(0, $card->summary->autoCouponDiscount, '카드 결제에는 무통장 조건 쿠폰이 붙지 않는다');
        $this->assertTrue($card->metadata['payment_method_affects_price'] ?? null, '조건 미충족 수단이어도 결제수단 조건 후보가 있으면 true');

        $bank = $calc('dbank');
        $this->assertSame(2000, $bank->summary->autoCouponDiscount);
        $this->assertTrue($bank->metadata['payment_method_affects_price'] ?? null);
    }

    /**
     * 주문 생성 때 만든 자동 적용 발급 행(사용 완료)이 회원 쿠폰함 목록에 나오지 않는지 확인한다(4-G, A-08).
     *
     * @scenario case=auto_apply_issue_is_hidden_from_coupon_box
     *
     * @effects auto_apply_issue_is_hidden_from_coupon_box
     *
     * @return void 반환값 없음
     */
    public function test_auto_apply_issue_is_hidden_from_coupon_box(): void
    {
        $option = $this->option(30000);
        $this->autoCoupon(2000);
        $user = User::factory()->create();
        $result = $this->calc($option, $user->id);
        $processing = app(OrderProcessingService::class);
        (new \ReflectionMethod($processing, 'materializeAutoCoupons'))->invoke($processing, $result, $user->id);
        $this->assertSame(1, CouponIssue::query()->where('user_id', $user->id)->where('issue_source', 'auto_apply')->count());

        $repo = app(CouponIssueRepositoryInterface::class);
        $this->assertSame(0, $repo->getUserCoupons($user->id)->total(), '전체 목록');
        $this->assertSame(0, $repo->getUserCoupons($user->id, 'used')->total(), '사용 목록');
    }

    /**
     * 부분취소로 자동 적용 쿠폰의 최소 주문금액이 깨지면, 주문 생성 때 만든 자동 발급 행이 쿠폰함으로 돌아가지 않고 `cancelled` 로 닫힌다 (S22).
     *
     * 20,000원 상품 2개 주문 + 「3만 원 이상 3,000원」 자동 쿠폰 → 37,000원 주문 → 상품 하나 부분취소(남은 20,000원 < 30,000원).
     *
     * @scenario case=partial_cancel_closes_auto_issue_as_cancelled
     *
     * @effects partial_cancel_closes_auto_issue_as_cancelled
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_closes_auto_issued_coupon_as_cancelled(): void
    {
        $this->prepareCheckout();
        $coupon = $this->autoCoupon(3000, ['min_order_amount' => 30000]);
        $first = $this->option(20000);
        $second = $this->option(20000);
        $member = $this->createUser();
        $lines = array_map(fn (ProductOption $o) => ['product_id' => $o->product_id, 'product_option_id' => $o->id, 'quantity' => 1], [$first, $second]);
        TempOrder::create([
            'user_id' => $member->id,
            'cart_key' => $this->cartKey,
            'items' => $lines,
            'calculation_result' => ['items' => [], 'summary' => ['subtotal' => 40000, 'total_discount' => 0, 'total_shipping' => 0, 'payment_amount' => 40000, 'final_amount' => 40000]],
            'expires_at' => now()->addMinutes(30),
        ]);
        $total = (int) $this->actingAs($member, 'sanctum')->putJson(self::CHECKOUT_URL, ['payment_method' => 'dbank'], ['X-Cart-Key' => $this->cartKey])
            ->assertOk()->json('data.calculation.summary.payment_amount');
        $this->assertSame(37000, $total, '자동 쿠폰 3,000원이 붙은 주문서');

        $this->placeOrder($member, ['expected_total_amount' => $total])->assertStatus(201);
        $order = Order::query()->where('user_id', $member->id)->latest('id')->firstOrFail();
        $issue = CouponIssue::query()->where('coupon_id', $coupon->id)->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('auto_apply', $issue->issue_source);
        $this->assertSame(CouponIssueRecordStatus::USED, $issue->status);

        // 입금 확인된 주문으로 만든 뒤 상품 하나를 부분취소한다
        $order->forceFill(['order_status' => OrderStatusEnum::PAYMENT_COMPLETE, 'total_paid_amount' => $total, 'total_due_amount' => 0])->save();
        $order->options()->update(['option_status' => OrderStatusEnum::PAYMENT_COMPLETE->value]);
        $order->payment()->update(['payment_status' => PaymentStatusEnum::PAID->value, 'paid_amount_local' => $total, 'paid_amount_base' => $total, 'paid_at' => now()]);
        $order = $order->fresh(['options', 'payment', 'shippings']);
        $cancelled = $order->options->firstWhere('product_option_id', $first->id);
        app(OrderCancellationService::class)->cancelOrderOptions(
            order: $order,
            cancelItems: [['order_option_id' => $cancelled->id, 'cancel_quantity' => 1]],
            cancelPg: false,
        );

        $this->assertSame(CouponIssueRecordStatus::CANCELLED, $issue->fresh()->status, '자동 발급 행은 쿠폰함으로 돌아가지 않고 cancelled');
    }

    /**
     * 쿠폰 공통 조건의 회원 월 한도가 원장의 이번 달 사용액을 뺀 잔여로 쿠폰 할인을 자르고, 그 잔여가 쿠폰 적용 기록
     * (member_month_cap)에 남으며, 주문 원장에 쿠폰 사용액이 쌓이는지 확인한다(4-D-2·S13, A-01).
     *
     * @scenario case=coupon_member_month_cap_uses_ledger
     *
     * @effects coupon_common_conditions_apply_to_coupon_calculation
     *
     * @return void 반환값 없음
     */
    public function test_coupon_member_month_cap_uses_ledger(): void
    {
        $option = $this->option(30000);
        $user = User::factory()->create();
        $coupon = $this->autoCoupon(5000, ['conditions' => ['max_discount_per_member_month' => 6000]]);
        DiscountUsage::create([
            'kind' => 'member_month_cap', 'rule_type' => 'coupon', 'rule_id' => $coupon->id, 'user_id' => $user->id,
            'period_key' => CarbonImmutable::now(TimezoneHelper::getSiteTimezone())->format('Y-m'),
            'order_id' => 0, 'quantity' => 1, 'amount' => 4000, 'status' => 'active',
        ]);

        $result = $this->calc($option, $user->id);

        $this->assertSame(2000, $result->summary->orderCouponDiscount, '월 잔여 2,000 으로 잘린다');
        $applied = $result->promotions->getAllCoupons()[0];
        $this->assertSame(2000, $applied->memberMonthCap);

        app(DiscountUsageService::class)->recordForOrder(9301, $result, [], $user->id, null);
        $this->assertEquals(2000, DiscountUsage::query()->where('order_id', 9301)->where('rule_type', 'coupon')->value('amount'));
    }

    /**
     * 비회원 주문도 주문 생성 때 자동 적용 쿠폰이 사용 완료 발급 행으로 만들어지고, 그 행의 user_id 는 NULL 이며 주문에 묶인다 (4-G, S21).
     *
     * @scenario case=guest_order_materializes_auto_issue_with_null_user
     *
     * @effects guest_order_materializes_auto_issue_with_null_user
     *
     * @return void 반환값 없음
     */
    public function test_guest_order_creates_auto_issue_row_with_null_user_id(): void
    {
        $this->prepareCheckout();
        $coupon = $this->autoCoupon(2000);
        $option = $this->option(30000);
        $line = ['product_id' => $option->product_id, 'product_option_id' => $option->id, 'quantity' => 1];
        TempOrder::create([
            'user_id' => null,
            'cart_key' => $this->cartKey,
            'items' => [$line],
            'calculation_result' => ['items' => [], 'summary' => ['subtotal' => 30000, 'total_discount' => 0, 'total_shipping' => 0, 'payment_amount' => 30000, 'final_amount' => 30000]],
            'expires_at' => now()->addMinutes(30),
        ]);
        $total = (int) $this->putJson(self::CHECKOUT_URL, ['payment_method' => 'dbank'], ['X-Cart-Key' => $this->cartKey])
            ->assertOk()->json('data.calculation.summary.payment_amount');
        $this->assertSame(28000, $total, '비회원 주문서에도 자동 쿠폰 2,000원이 붙는다');

        $this->placeOrder(null, ['expected_total_amount' => $total])->assertStatus(201);

        $order = Order::query()->whereNull('user_id')->latest('id')->firstOrFail();
        $issue = CouponIssue::query()->where('coupon_id', $coupon->id)->where('order_id', $order->id)->firstOrFail();
        $this->assertNull($issue->user_id, '비회원 발급 행은 user_id NULL');
        $this->assertSame(CouponIssueSource::AUTO_APPLY->value, $issue->issue_source);
        $this->assertSame(CouponIssueRecordStatus::USED, $issue->status);
        $this->assertSame(2000.0, (float) $issue->discount_amount);
        $this->assertSame(1, $coupon->fresh()->issued_count);
    }

    /**
     * 기존 발급 방식 `auto` 의 이름은 「자동 발급」(en: Auto issue)이고 새 `auto_apply` 「자동 적용」(en: Auto apply)과 섞이지 않는다 —
     * 백엔드 열거형 라벨과 화면 다국어(enums·쿠폰 화면 발급 방식 선택지) 모두 (S20).
     *
     * @scenario case=coupon_issue_method_auto_named_auto_issue
     *
     * @effects coupon_issue_method_auto_named_auto_issue
     *
     * @return void 반환값 없음
     */
    public function test_auto_issue_method_is_named_auto_issue(): void
    {
        $expected = ['ko' => ['자동 발급', '자동 적용'], 'en' => ['Auto issue', 'Auto apply']];
        $langDir = dirname(__DIR__, 3).'/resources/lang/partial';
        foreach ($expected as $locale => [$auto, $autoApply]) {
            app()->setLocale($locale);
            $this->assertSame($auto, CouponIssueMethod::AUTO->label(), "{$locale}: 백엔드 라벨");
            $this->assertSame($autoApply, CouponIssueMethod::AUTO_APPLY->label(), "{$locale}: 자동 적용 라벨");

            $enums = json_decode((string) file_get_contents("{$langDir}/{$locale}/enums.json"), true);
            $coupon = json_decode((string) file_get_contents("{$langDir}/{$locale}/admin/promotion_coupon.json"), true);
            $this->assertSame($auto, data_get($enums, 'coupon_issue_method.auto'), "{$locale}: enums.json");
            $this->assertSame($autoApply, data_get($enums, 'coupon_issue_method.auto_apply'));
            $this->assertSame($auto, data_get($coupon, 'issue_method.auto'), "{$locale}: 쿠폰 화면 발급 방식");
            $this->assertSame($autoApply, data_get($coupon, 'issue_method.auto_apply'));
        }
    }

    /**
     * 자동 적용 쿠폰은 받는 쿠폰이 아니므로 쿠폰존(비회원·회원)·회원 받기 목록·일괄 받기 어디에도 나오지 않고, 주소로 직접 받기를 시도해도 거절된다.
     *
     * @scenario case=auto_apply_coupon_is_excluded_from_coupon_zone
     *
     * @effects auto_apply_coupon_is_excluded_from_coupon_zone
     *
     * @return void 반환값 없음
     */
    public function test_auto_apply_coupon_is_excluded_from_coupon_zone(): void
    {
        $auto = $this->autoCoupon(2000);
        $download = $this->autoCoupon(1000, ['issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_condition' => CouponIssueCondition::MANUAL]);
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-products.read'],
            ['name' => ['ko' => '상품 조회', 'en' => 'View Products'], 'type' => PermissionType::User]
        );
        Role::whereIn('identifier', ['guest', 'user'])->get()->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
        PermissionMiddleware::clearGuestRoleCache();
        $base = '/api/modules/sirsoft-ecommerce';
        $ids = fn ($response) => collect($response->assertOk()->json('data.data'))->pluck('id')->map(fn ($id) => (int) $id)->intersect([$auto->id, $download->id])->values()->all();

        $this->assertSame([$download->id], $ids($this->getJson($base.'/coupons/downloadable')), '비회원 쿠폰존');
        $user = $this->createUser();
        $this->actingAs($user);
        $this->assertSame([$download->id], $ids($this->getJson($base.'/coupons/downloadable')), '회원 쿠폰존');
        $this->assertSame([$download->id], $ids($this->getJson($base.'/user/coupons/downloadable')), '회원 받기 목록');

        $this->assertGreaterThanOrEqual(400, $this->postJson($base.'/user/coupons/'.$auto->id.'/download')->status(), '직접 받기 거절');
        $this->postJson($base.'/user/coupons/bulk-download')->assertSuccessful();
        $this->assertSame(0, CouponIssue::where('coupon_id', $auto->id)->count(), '일괄 받기도 자동 적용 쿠폰을 발급하지 않는다');
        $this->assertSame(1, CouponIssue::where('coupon_id', $download->id)->where('user_id', $user->id)->count());
        PermissionMiddleware::clearGuestRoleCache();
    }
}
