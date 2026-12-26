<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Order;

use App\Models\User;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문 정책 스냅샷의 동결 키가 빠짐없이 남는지.
 *
 * 부분취소·교환·반품 재계산은 지금 규칙을 다시 읽지 않고 이 스냅샷만 쓴다 — 키가 빠지면 재계산 금액이 바뀐다.
 */
class PolicySnapshotCompletenessTest extends ModuleTestCase
{
    /**
     * 등급·타임세일·기획전 규칙이 모두 적용된 주문의 정책 스냅샷에 종류별 동결 키, 등급 혜택 키, 줄별 적용 결과가 빠짐없이 남는지 확인한다.
     *
     * @scenario case=all_rule_kinds_frozen
     *
     * @effects policy_snapshot_keys_complete
     *
     * @return void 반환값 없음
     */
    public function test_every_frozen_key_is_stored_for_each_rule_kind(): void
    {
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => ! MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1, 'badge_color' => '#d4a017',
            'earn_bonus_type' => 'percent', 'earn_bonus_value' => 1, 'shipping_benefit_type' => 'none']);
        $member = User::factory()->create();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);

        $options = [];
        foreach ([20000, 30000, 40000] as $price) {
            $product = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => $price, 'list_price' => $price]);
            $options[] = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        }
        [$gradeOpt, $saleOpt, $exhibitionOpt] = $options;

        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 5%'], 'discount_type' => 'rate', 'discount_value' => 5,
            'conditions' => ['targets' => ['product_ids' => [$gradeOpt->product_id]]]]);
        $sale = TimeSale::create(['name' => ['ko' => '반짝'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true,
            'quota_mode' => 'unlimited', 'sold_out_action' => 'end_sale', 'allow_guest' => true, 'exclusive' => true, 'grade_rates' => [['grade_id' => $gold->id, 'rate' => 2]]]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $saleOpt->product_id, 'sale_price' => 25000]);
        $exhibition = ExhibitionFactory::new()->create();
        $section = ExhibitionSection::create(['exhibition_id' => $exhibition->id, 'type' => 'products', 'sort_order' => 1, 'scope_key' => Str::lower(Str::random(8))]);
        ExhibitionProduct::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'product_id' => $exhibitionOpt->product_id, 'sort_order' => 1]);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 10]], 'period_mode' => 'follow']);

        $result = app(OrderCalculationService::class)->calculate(new CalculationInput(
            items: array_map(fn ($o) => new CalculationItem(productId: $o->product_id, productOptionId: $o->id, quantity: 1), $options),
            userId: $member->id,
        ));

        $method = new \ReflectionMethod(OrderProcessingService::class, 'buildPromotionsAppliedSnapshot');
        $snapshot = $method->invoke(app(OrderProcessingService::class), $result);

        $this->assertSame(2, $result->metadata['calculation_version']);
        $this->assertContains($snapshot['stack_policy'] ?? null, ['stack', 'best_one'], '중복 정책');
        $rules = collect($snapshot['sale_discount_rules'] ?? [])->keyBy('kind');
        $this->assertEqualsCanonicalizing(['grade', 'timesale', 'exhibition'], $rules->keys()->all());

        $common = ['kind', 'rule_id', 'name', 'discount_type', 'conditions', 'exclusive', 'coupon_blocked', 'rounding', 'max_discount_per_order'];
        $required = [
            'grade' => [...$common, 'grade_id', 'value'],
            'timesale' => [...$common, 'time_sale_id', 'grade_rates', 'sold_out_action', 'quota_mode', 'per_user_limit', 'ends_at'],
            'exhibition' => [...$common, 'exhibition_id', 'section_id', 'rates', 'period_mode', 'starts_at', 'ends_at'],
        ];
        foreach ($required as $kind => $keys) {
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $rules[$kind], "{$kind} 규칙 스냅샷에 {$key} 가 없다");
            }
        }

        $grade = $result->metadata['user_grade_snapshot'];
        foreach (['id', 'name', 'rank', 'badge_color', 'benefits'] as $key) {
            $this->assertArrayHasKey($key, $grade, "등급 스냅샷에 {$key} 가 없다");
        }
        foreach (['earn_bonus_type', 'earn_bonus_value', 'earn_bonus_on_option_value', 'shipping_benefit_type', 'shipping_benefit_threshold', 'shipping_benefit_overseas'] as $key) {
            $this->assertArrayHasKey($key, $grade['benefits'], "등급 혜택 스냅샷에 {$key} 가 없다");
        }

        foreach ($result->items as $item) {
            $this->assertNotEmpty($item->saleDiscounts, '줄마다 적용 결과');
            foreach (['kind', 'rule_id', 'amount'] as $key) {
                $this->assertArrayHasKey($key, $item->saleDiscounts[0]);
            }
        }
    }

    /**
     * 쿠폰 스냅샷에 allow_on_sale_discounted·conditions·target_grade_ids·auto_applied 가 남고, 주문 뒤 쿠폰을
     * 「판매가 할인 받은 상품 제외」로 바꿔도 부분취소 재계산이 주문 당시 값으로 그 쿠폰을 다시 적용하는지 확인한다(4-H-2-b, C-03·A-02).
     *
     * @scenario case=coupon_policy_frozen_for_recalc
     *
     * @effects policy_snapshot_keys_complete
     *
     * @return void 반환값 없음
     */
    public function test_coupon_policy_keys_are_frozen_and_used_by_recalc(): void
    {
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1, 'is_signup_default' => ! MemberGrade::query()->where('is_signup_default', true)->exists()]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $member = User::factory()->create();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $product = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => 50000, 'list_price' => 50000]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10,
            'conditions' => ['targets' => ['product_ids' => [$product->id]]]]);
        // 판매가 할인이 없는 다른 줄 — 「판매가 할인 받은 상품 제외」 쿠폰을 걸어 false 가 그대로 남는지 본다
        $plain = ProductFactory::new()->create(['tax_status' => 'taxable', 'selling_price' => 20000, 'list_price' => 20000]);
        $plainOption = ProductOptionFactory::new()->forProduct($plain)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        $coupon = \Modules\Sirsoft\Ecommerce\Models\Coupon::create([
            'name' => ['ko' => '상품 1,000'], 'target_type' => \Modules\Sirsoft\Ecommerce\Enums\CouponTargetType::PRODUCT_AMOUNT,
            'discount_type' => \Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType::FIXED, 'discount_value' => 1000, 'min_order_amount' => 0,
            'issue_method' => \Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod::DIRECT, 'issue_status' => \Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus::ISSUING,
            'target_scope' => \Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope::ALL, 'per_user_limit' => 0, 'is_combinable' => true,
            'allow_on_sale_discounted' => true, 'conditions' => ['min_amount' => 0], 'target_grade_ids' => [$gold->id],
        ]);
        $issue = \Modules\Sirsoft\Ecommerce\Models\CouponIssue::create(['coupon_id' => $coupon->id, 'user_id' => $member->id, 'coupon_code' => 'PS'.uniqid(),
            'status' => \Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDay()]);

        $strict = \Modules\Sirsoft\Ecommerce\Models\Coupon::create(array_merge($coupon->only(['target_type', 'discount_type', 'discount_value', 'min_order_amount', 'issue_method', 'issue_status', 'target_scope', 'per_user_limit', 'is_combinable']), [
            'name' => ['ko' => '할인 상품 제외 500'], 'discount_value' => 500, 'allow_on_sale_discounted' => false,
        ]));
        $strictIssue = \Modules\Sirsoft\Ecommerce\Models\CouponIssue::create(['coupon_id' => $strict->id, 'user_id' => $member->id, 'coupon_code' => 'PT'.uniqid(),
            'status' => \Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDay()]);

        $calculator = app(OrderCalculationService::class);
        $live = $calculator->calculate(new CalculationInput(
            items: [
                new CalculationItem(productId: $product->id, productOptionId: $option->id, quantity: 1),
                new CalculationItem(productId: $plain->id, productOptionId: $plainOption->id, quantity: 1),
            ],
            itemCoupons: [$option->id => [$issue->id], $plainOption->id => [$strictIssue->id]],
            userId: $member->id,
        ));
        $this->assertSame(1500, $live->summary->productCouponDiscount);

        $snapshot = (new \ReflectionMethod(OrderProcessingService::class, 'buildPromotionsAppliedSnapshot'))->invoke(app(OrderProcessingService::class), $live);
        $frozenCoupons = collect($snapshot['product_promotions']['coupons'])->keyBy('coupon_issue_id');
        $this->assertFalse($frozenCoupons[$strictIssue->id]['allow_on_sale_discounted'], '쿠폰의 false 가 그대로 남는다');
        $frozen = $frozenCoupons[$issue->id];
        $this->assertTrue($frozen['allow_on_sale_discounted']);
        $this->assertSame(['min_amount' => 0], $frozen['conditions']);
        $this->assertSame([$gold->id], $frozen['target_grade_ids']);
        $this->assertArrayHasKey('auto_applied', $frozen);

        // 재계산용 쿠폰 스냅샷(부분취소 입력)도 같은 값을 싣는다
        $order = new \Modules\Sirsoft\Ecommerce\Models\Order(['promotions_applied_snapshot' => $snapshot]);
        $couponSnapshots = (new \ReflectionMethod(\Modules\Sirsoft\Ecommerce\Services\OrderAdjustmentService::class, 'buildCouponSnapshotsFromOrder'))
            ->invoke(app(\Modules\Sirsoft\Ecommerce\Services\OrderAdjustmentService::class), $order);
        $this->assertTrue($couponSnapshots[$issue->id]['allow_on_sale_discounted']);

        // 주문 뒤 쿠폰을 「판매가 할인 받은 상품 제외」로 바꿔도 재계산은 주문 당시 값으로 쿠폰을 다시 건다
        $coupon->update(['allow_on_sale_discounted' => false]);
        $recalc = $calculator->calculate(new CalculationInput(
            items: [new CalculationItem(
                productId: $product->id, productOptionId: $option->id, quantity: 1,
                productSnapshot: $product->toSnapshotArray(), optionSnapshot: $option->fresh()->toSnapshotArray(),
            )],
            itemCoupons: [$option->id => [$issue->id]],
            metadata: ['snapshot_mode' => true, 'calculation_version' => 2, 'coupon_snapshots' => $couponSnapshots],
            userId: $member->id,
            saleDiscountContext: [
                'snapshot' => [
                    'rules' => collect($live->metadata['sale_discount_rules'])->keyBy(fn ($r) => $r['kind'].':'.$r['rule_id'])->all(),
                    'stack_policy' => 'stack',
                    'lines' => [$option->id => $live->items[0]->saleDiscounts],
                ],
                'grade_snapshot' => $live->metadata['user_grade_snapshot'],
            ],
        ));
        $this->assertSame(1000, $recalc->summary->productCouponDiscount, '현재 쿠폰 설정을 읽지 않는다');
    }
}
