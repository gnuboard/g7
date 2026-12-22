<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Helpers\TimezoneHelper;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionDiscountService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 정액 할인 추가 — 기획전 할인·타임세일(상품 기본 + 등급별 표)의 1개당 정액, 율·정액 혼합 표,
 * 최대 할인액(율·정액 공통, 주문 한 건 상한, 비우면 무제한), 0원 하한(옵션 추가금액이 든 줄은 줄 합계 기준), 부분취소 재계산,
 * 등급 상시할인·쿠폰의 정액 최대 할인액, 목록·상세 가격의 금액 표기(sale_discount_display)를 잠근다.
 *
 * 규칙은 실제 행으로 만들고 계산기(OrderCalculationService)·주문 생성·환불 미리보기 경로를 그대로 탄다.
 */
class FixedSaleDiscountTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 등급·통화·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * 상품들을 담은 기획전 할인을 만든다 (기획전 기본 표).
     *
     * @param  array<int, Product>  $products  상품
     * @param  array<int, array<string, mixed>>  $rates  할인 표 줄
     * @return ExhibitionDiscount 기획전 할인
     */
    private function exhibitionWith(array $products, array $rates): ExhibitionDiscount
    {
        $this->applySaleKind('exhibition_base', $products);

        return tap(ExhibitionDiscount::query()->latest('id')->firstOrFail())->update(['rates' => $rates]);
    }

    /**
     * 진행 중인 타임세일을 만든다.
     *
     * @param  array<int, Product>  $products  상품
     * @param  array<string, mixed>  $saleAttrs  세일 값
     * @param  array<string, mixed>  $row  상품 줄 값
     * @return TimeSale 세일
     */
    private function timeSaleWith(array $products, array $saleAttrs, array $row): TimeSale
    {
        $sale = TimeSale::create(array_merge([
            'name' => ['ko' => '정액 세일', 'en' => 'Fixed sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2), 'is_visible' => true,
        ], $saleAttrs));
        foreach ($products as $product) {
            TimeSaleProduct::create(array_merge(['time_sale_id' => $sale->id, 'product_id' => $product->id], $row));
        }

        return $sale;
    }

    /**
     * 기획전 1개당 정액은 수량만큼 곱해지고, 율 기획전과 같은 계산 경로로 줄 할인·합계에 실린다.
     *
     * @scenario case=exhibition_fixed_per_unit_times_quantity
     *
     * @effects fixed_amount_multiplied_by_quantity
     *
     * @return void 반환값 없음
     */
    public function test_exhibition_fixed_per_unit_times_quantity(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->exhibitionWith([$product], [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 1500]]);

        $result = $this->scenarioCalc($this->scenarioInput([[$option, 3]]));

        $this->assertSame(4500, $result->items[0]->exhibitionDiscountAmount);
        $this->assertSame(4500, $result->summary->saleDiscount);
        $this->assertSame('fixed', $result->items[0]->saleDiscounts[0]['basis']);
    }

    /**
     * 등급별 표는 줄마다 율·정액을 섞는다 — 골드 줄 정액(1개당 2,000원), 기본 줄 율 10%.
     *
     * @scenario case=exhibition_mixed_table_rate_and_fixed
     *
     * @effects mixed_table_row_per_grade
     *
     * @return void 반환값 없음
     */
    public function test_exhibition_mixed_table_rate_and_fixed(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->exhibitionWith([$product], [
            ['grade_id' => null, 'rate' => 10],
            ['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 2000],
        ]);
        $member = $this->scenarioMember();

        $guest = $this->scenarioCalc($this->scenarioInput([[$option, 2]]));
        $gold = $this->scenarioCalc($this->scenarioInput([[$option, 2]], $member->id));

        $this->assertSame(2000, $guest->items[0]->exhibitionDiscountAmount, '비회원 = 기본 줄 10% × 20,000');
        $this->assertSame(4000, $gold->items[0]->exhibitionDiscountAmount, '골드 = 1개당 2,000 × 2');
    }

    /**
     * 정액이 가격을 넘으면 0원까지만 깎고 넘는 몫은 버린다 — 옵션 추가금액이 든 줄은 줄 합계(옵션 단가 × 수량) 기준.
     *
     * @scenario case=fixed_floors_at_zero_on_line_total
     *
     * @effects fixed_never_below_zero
     *
     * @return void 반환값 없음
     */
    public function test_fixed_floors_at_zero_on_line_total(): void
    {
        [$product, $option] = $this->scenarioProduct(10000, 'taxable', 2000);
        $this->exhibitionWith([$product], [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 15000]]);

        $result = $this->scenarioCalc($this->scenarioInput([[$option, 2]]));

        // 줄 합계 = (10,000 + 2,000) × 2 = 24,000 → 정액 30,000 중 24,000 만
        $this->assertSame(24000, $result->items[0]->exhibitionDiscountAmount);
        $this->assertSame(0, $result->items[0]->subtotal - $result->items[0]->saleDiscountAmount);
    }

    /**
     * 최대 할인액은 율·정액 공통 상한이고(주문 한 건), 비우면 무제한이다.
     *
     * @scenario case=max_discount_caps_rate_and_fixed
     *
     * @effects max_discount_caps_both_types
     *
     * @return void 반환값 없음
     */
    public function test_max_discount_caps_rate_and_fixed(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        $fixed = $this->exhibitionWith([$p1], [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 3000, 'max_discount_amount' => 5000]]);
        $this->assertSame(5000, $this->scenarioCalc($this->scenarioInput([[$o1, 3]]))->summary->saleDiscount, '정액 9,000 → 최대 5,000');

        $fixed->update(['rates' => [['grade_id' => null, 'rate' => 50, 'max_discount_amount' => 4000]]]);
        $this->assertSame(4000, $this->scenarioCalc($this->scenarioInput([[$o1, 2]]))->summary->saleDiscount, '율 10,000 → 최대 4,000');

        $fixed->update(['rates' => [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 3000, 'max_discount_amount' => null]]]);
        $this->assertSame(9000, $this->scenarioCalc($this->scenarioInput([[$o1, 3]]))->summary->saleDiscount, '비우면 무제한');
    }

    /**
     * 타임세일 상품 기본 방식 「정액」 + 등급별 표 정액 추가 — 기본 1개당 1,000 + 골드 1개당 500.
     *
     * @scenario case=timesale_fixed_base_and_grade_fixed_extra
     *
     * @effects timesale_three_base_modes
     *
     * @return void 반환값 없음
     */
    public function test_timesale_fixed_base_and_grade_fixed_extra(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->timeSaleWith([$product], [
            'discount_type' => 'fixed',
            'grade_rates' => [['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 500]],
        ], ['discount_amount' => 1000]);
        $member = $this->scenarioMember();

        $guest = $this->scenarioCalc($this->scenarioInput([[$option, 2]]));
        $gold = $this->scenarioCalc($this->scenarioInput([[$option, 2]], $member->id));

        $this->assertSame(2000, $guest->items[0]->timesaleDiscountAmount);
        $this->assertSame(3000, $gold->items[0]->timesaleDiscountAmount);
        $this->assertSame('fixed', $gold->items[0]->saleDiscounts[0]['grade_extra_basis']);
    }

    /**
     * 타임세일 상품 줄 최대 할인액(그 상품이 주문 한 건에서 받는 세일 할인 상한)과 등급 줄 최대 할인액(추가 할인 상한)이 따로 걸린다.
     *
     * @scenario case=timesale_product_cap_and_grade_extra_cap
     *
     * @effects max_discount_caps_both_types
     *
     * @return void 반환값 없음
     */
    public function test_timesale_product_cap_and_grade_extra_cap(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->timeSaleWith([$product], [
            'discount_type' => 'rate',
            'grade_rates' => [['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 1000, 'max_discount_amount' => 1500]],
        ], ['discount_rate' => 30, 'max_discount_amount' => 5000]);
        $member = $this->scenarioMember();

        $gold = $this->scenarioCalc($this->scenarioInput([[$option, 3]], $member->id));

        // 기본 30% × 30,000 = 9,000 → 추가 정액 1,000 × 3 = 3,000 → 추가 상한 1,500 → 합 10,500 → 상품 상한 5,000
        $this->assertSame(5000, $gold->items[0]->timesaleDiscountAmount);

        TimeSaleProduct::query()->update(['max_discount_amount' => null]);
        $gold = $this->scenarioCalc($this->scenarioInput([[$option, 3]], $member->id));
        $this->assertSame(10500, $gold->items[0]->timesaleDiscountAmount, '상품 상한을 비우면 기본 9,000 + 추가 상한 1,500');
    }

    /**
     * 타임세일 상품 기본 방식 3가지(세일가·할인율·정액)는 세일 방식이 정한 칸을 쓴다 — 방식을 바꾸고 남은 다른 칸은 보지 않는다.
     *
     * @scenario case=timesale_base_mode_follows_sale_type
     *
     * @effects timesale_three_base_modes
     *
     * @return void 반환값 없음
     */
    public function test_timesale_base_mode_follows_sale_type(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $sale = $this->timeSaleWith([$product], ['discount_type' => 'price'], ['sale_price' => 7000, 'discount_rate' => 10, 'discount_amount' => 500]);

        $this->assertSame(3000, $this->scenarioCalc($this->scenarioInput([[$option, 1]]))->summary->saleDiscount, '세일가');
        $sale->update(['discount_type' => 'rate']);
        $this->assertSame(1000, $this->scenarioCalc($this->scenarioInput([[$option, 1]]))->summary->saleDiscount, '할인율');
        $sale->update(['discount_type' => 'fixed']);
        $this->assertSame(500, $this->scenarioCalc($this->scenarioInput([[$option, 1]]))->summary->saleDiscount, '정액');
    }

    /**
     * 등급 상시할인 정액에도 최대 할인액이 걸린다(종전에는 화면이 정액의 최대 할인액을 지워 보냈다).
     *
     * @scenario case=grade_rule_fixed_with_max
     *
     * @effects max_discount_caps_both_types
     *
     * @return void 반환값 없음
     */
    public function test_grade_rule_fixed_with_max(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        GradeDiscountRule::create([
            'grade_id' => $this->goldGrade->id, 'name' => ['ko' => '골드 정액'], 'discount_type' => 'fixed', 'discount_value' => 1500, 'max_discount_amount' => 4000,
        ]);
        $member = $this->scenarioMember();

        $this->assertSame(4000, $this->scenarioCalc($this->scenarioInput([[$option, 3]], $member->id))->items[0]->gradeDiscountAmount, '1,500 × 3 = 4,500 → 4,000');
    }

    /**
     * 정액 주문 할인 쿠폰에도 최대 할인액이 걸린다 (쿠폰까지 통일).
     *
     * @scenario case=coupon_fixed_respects_max
     *
     * @effects max_discount_caps_both_types
     *
     * @return void 반환값 없음
     */
    public function test_coupon_fixed_respects_max(): void
    {
        [$product, $option] = $this->scenarioProduct(30000);
        $member = $this->scenarioMember();
        $issue = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5000, ['discount_max_amount' => 3000]);

        $result = $this->scenarioCalc($this->scenarioInput([[$option, 1]], $member->id, ['order' => $issue->id]));

        $this->assertSame(3000, $result->summary->orderCouponDiscount);
    }

    /**
     * 부분취소는 줄 스냅샷의 정액·최대 할인액으로 남은 수량을 다시 계산한다 — 1개당 3,000 × 3 = 9,000 → 상한 7,000,
     * 1개 취소 → 남은 2개 6,000(상한 안).
     *
     * @scenario case=partial_cancel_recomputes_fixed_with_cap
     *
     * @effects partial_cancel_apportions_fixed
     *
     * @return void 반환값 없음
     */
    public function test_partial_cancel_recomputes_fixed_with_cap(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->exhibitionWith([$product], [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 3000, 'max_discount_amount' => 7000]]);
        $member = $this->scenarioMember();
        $order = $this->placeScenarioOrder($this->scenarioInput([[$option, 3]], $member->id));
        $this->assertEquals(7000, (float) $order->total_sale_discount_amount);
        $line = $order->options->firstWhere('product_option_id', $option->id);

        $adj = app(OrderCancellationService::class)->previewRefund($order, [['order_option_id' => $line->id, 'cancel_quantity' => 1]]);

        $this->assertSame(6000, $adj->recalculated->summary->saleDiscount);
        // 결제 23,000(+배송비) − 남은 14,000(+배송비) = 9,000 환불 — 할인 1,000 이 되돌아간 만큼 단가보다 적다
        $this->assertEquals(9000, $adj->refundAmount + $adj->refundPointsAmount);
    }

    /**
     * 목록·상세 가격 견적은 정액이 든 할인을 금액으로 보이게 표시 방식을 싣는다(율만이면 rate).
     *
     * @scenario case=quote_marks_fixed_as_amount
     *
     * @effects fixed_displayed_as_amount
     *
     * @return void 반환값 없음
     */
    public function test_quote_marks_fixed_as_amount(): void
    {
        [$fixedProduct] = $this->scenarioProduct(10000);
        [$rateProduct] = $this->scenarioProduct(10000);
        $this->timeSaleWith([$fixedProduct], ['discount_type' => 'fixed'], ['discount_amount' => 1200]);
        $this->timeSaleWith([$rateProduct], ['discount_type' => 'rate'], ['discount_rate' => 10]);

        $products = Product::query()->whereIn('id', [$fixedProduct->id, $rateProduct->id])->get()->keyBy('id');
        app(PriceQuoteService::class)->attach($products->values(), null);

        $fixedQuote = $products[$fixedProduct->id]->getAttribute('price_quote');
        $this->assertSame('amount', $fixedQuote['sale_discount_display']);
        $this->assertSame(1200, $fixedQuote['sale_discount']);
        $this->assertSame('amount', $fixedQuote['sale_badges'][0]['discount_display']);
        $this->assertSame('rate', $products[$rateProduct->id]->getAttribute('price_quote')['sale_discount_display']);
    }

    /**
     * 관리자 타임세일 저장 — 정액 방식은 상품마다 1개당 금액이 있어야 하고(없으면 422), 등급별 표는 줄마다 율·정액·최대 할인액을
     * 싣는다. 율 줄은 옛 모양({grade_id, rate})으로 저장해 종전 세일과 같다.
     *
     * @scenario case=admin_timesale_fixed_saved_and_validated
     *
     * @effects admin_saves_fixed_rows
     *
     * @return void 반환값 없음
     */
    public function test_admin_timesale_fixed_saved_and_validated(): void
    {
        [$product] = $this->scenarioProduct(10000);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read', 'sirsoft-ecommerce.time-sales.create']);
        $tz = TimezoneHelper::getSiteTimezone();
        $payload = [
            'name' => ['ko' => '정액 세일', 'en' => 'Fixed sale'],
            'starts_at' => now()->addHour()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHours(5)->setTimezone($tz)->format('Y-m-d\TH:i'),
            'is_visible' => true, 'discount_type' => 'fixed', 'exclusive' => true, 'coupon_blocked' => false,
            'quota_mode' => 'none', 'sold_out_action' => 'end_sale', 'allow_guest' => true, 'notify_enabled' => false,
            'products' => [['product_id' => $product->id, 'discount_amount' => 1500, 'max_discount_amount' => 4000]],
            'grade_rates' => [
                ['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 300, 'max_discount_amount' => 900],
            ],
        ];
        $url = '/api/modules/sirsoft-ecommerce/admin/time-sales';

        $missing = $payload;
        $missing['products'] = [['product_id' => $product->id]];
        $this->actingAs($admin)->postJson($url, $missing)->assertStatus(422);
        $badType = $payload;
        $badType['grade_rates'] = [['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed']];
        $this->actingAs($admin)->postJson($url, $badType)->assertStatus(422)->assertJsonValidationErrors(['grade_rates.0.amount']);

        $id = $this->actingAs($admin)->postJson($url, $payload)->assertCreated()->json('data.id');
        $row = TimeSaleProduct::query()->where('time_sale_id', $id)->firstOrFail();
        $this->assertEquals(1500, (float) $row->discount_amount);
        $this->assertEquals(4000, (float) $row->max_discount_amount);
        $this->assertEquals([['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 300, 'max_discount_amount' => 900]], TimeSale::find($id)->grade_rates);
        $shown = $this->actingAs($admin)->getJson($url.'/'.$id)->assertOk()->json('data.products.0');
        $this->assertEquals(1500, (float) $shown['discount_amount'], '수정 화면이 정액을 다시 채운다');
        $this->assertEquals(4000, (float) $shown['max_discount_amount']);
    }

    /**
     * 기획전 할인 저장 — 줄마다 율·정액 혼합, 정액 줄은 방식·금액·최대 할인액을 싣고 율 줄은 옛 모양 그대로 둔다.
     *
     * @scenario case=admin_exhibition_mixed_rows_saved
     *
     * @effects admin_saves_fixed_rows
     *
     * @return void 반환값 없음
     */
    public function test_admin_exhibition_mixed_rows_saved(): void
    {
        $exhibition = ExhibitionFactory::new()->create();
        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.exhibitions.update', 'sirsoft-ecommerce.exhibitions.discount']));

        app(ExhibitionDiscountService::class)->saveFromPayload($exhibition, ['discount' => ['is_active' => true, 'period_mode' => 'follow', 'rates' => [
            ['grade_id' => null, 'discount_type' => 'rate', 'rate' => 10, 'max_discount_amount' => null],
            ['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 2000, 'max_discount_amount' => 5000],
            ['grade_id' => 999, 'discount_type' => 'fixed', 'amount' => ''],
        ]]], []);

        $this->assertEquals([
            ['grade_id' => null, 'rate' => 10],
            ['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 2000, 'max_discount_amount' => 5000],
        ], ExhibitionDiscount::query()->where('exhibition_id', $exhibition->id)->firstOrFail()->rates);
    }

    /**
     * 같은 상품의 여러 옵션 줄은 상품 상한 하나를 함께 쓰고, 넘친 몫은 줄 할인액 비율로 나눈다.
     *
     * 1개당 3,000 × (옵션1 1개 + 옵션2 2개) = 3,000 + 6,000 → 상품 상한 5,000 → 1,667 + 3,333.
     *
     * @scenario case=timesale_product_cap_shared_by_option_lines
     *
     * @effects max_discount_caps_both_types
     *
     * @return void 반환값 없음
     */
    public function test_timesale_product_cap_is_shared_by_option_lines(): void
    {
        [$product, $first] = $this->scenarioProduct(10000);
        $second = $this->scenarioExtraOption($product, 2000);
        [$other, $otherOption] = $this->scenarioProduct(10000);
        $this->timeSaleWith([$product, $other], ['discount_type' => 'fixed'], ['discount_amount' => 3000, 'max_discount_amount' => 5000]);

        $result = $this->scenarioCalc($this->scenarioInput([[$first, 1], [$second, 2], [$otherOption, 1]]));
        $by = collect($result->items)->keyBy(fn ($item) => (int) $item->productOptionId);

        $this->assertEquals(1667, $by[$first->id]->timesaleDiscountAmount);
        $this->assertEquals(3333, $by[$second->id]->timesaleDiscountAmount);
        $this->assertEquals(3000, $by[$otherOption->id]->timesaleDiscountAmount, '다른 상품은 자기 상한을 따로 쓴다');
    }

    /**
     * 기획전 줄의 최대 할인액은 주문 한 건 상한이라 여러 상품이 함께 쓰고, 넘친 몫은 줄 할인액 비율로 나눈다.
     *
     * 1개당 3,000 × (상품1 1개 + 상품2 2개) = 3,000 + 6,000 → 상한 6,000 → 2,000 + 4,000.
     *
     * @scenario case=exhibition_cap_apportioned_across_products
     *
     * @effects max_discount_caps_both_types
     *
     * @return void 반환값 없음
     */
    public function test_exhibition_cap_is_apportioned_across_products(): void
    {
        [$p1, $o1] = $this->scenarioProduct(10000);
        [$p2, $o2] = $this->scenarioProduct(20000);
        $this->exhibitionWith([$p1, $p2], [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 3000, 'max_discount_amount' => 6000]]);

        $result = $this->scenarioCalc($this->scenarioInput([[$o1, 1], [$o2, 2]]));
        $by = collect($result->items)->keyBy(fn ($item) => (int) $item->productOptionId);

        $this->assertEquals(2000, $by[$o1->id]->exhibitionDiscountAmount);
        $this->assertEquals(4000, $by[$o2->id]->exhibitionDiscountAmount);
        $this->assertEquals(6000, $result->summary->saleDiscount);
    }

    /**
     * 타임세일 정액(1개당 2,000 + 골드 추가 500, 추가 상한 1,200, 상품 상한 7,000) 주문을 부분취소하면 주문 당시 값으로 다시 깎는다.
     *
     * 3개: 6,000 + min(1,500, 1,200) = 7,200 → 7,000. 1개 취소 뒤 2개: 4,000 + min(1,000, 1,200) = 5,000.
     * 결제 23,000 − 남은 15,000 = 환불 8,000. 세일 줄을 바꿔도 결과는 같다.
     *
     * @scenario case=timesale_fixed_partial_cancel_uses_snapshot
     *
     * @effects partial_cancel_apportions_fixed
     *
     * @return void 반환값 없음
     */
    public function test_timesale_fixed_partial_cancel_uses_snapshot(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->timeSaleWith([$product], [
            'discount_type' => 'fixed',
            'grade_rates' => [['grade_id' => $this->goldGrade->id, 'discount_type' => 'fixed', 'amount' => 500, 'max_discount_amount' => 1200]],
        ], ['discount_amount' => 2000, 'max_discount_amount' => 7000]);
        $member = $this->scenarioMember();
        $order = $this->placeScenarioOrder($this->scenarioInput([[$option, 3]], $member->id));
        $this->assertEquals(7000, (float) $order->total_sale_discount_amount);
        TimeSaleProduct::query()->update(['discount_amount' => 100, 'max_discount_amount' => 100]);
        $line = $order->options->firstWhere('product_option_id', $option->id);

        $adj = app(OrderCancellationService::class)->previewRefund($order, [['order_option_id' => $line->id, 'cancel_quantity' => 1]]);

        $this->assertEquals(5000, $adj->recalculated->summary->saleDiscount);
        $this->assertEquals(8000, $adj->refundAmount + $adj->refundPointsAmount);
    }

    /**
     * 「가장 유리한 하나」 정책이면 정율과 정액을 실제 할인액으로 견줘 큰 쪽 하나만 적용하고, 정책이 겹침이면 차례로 더한다.
     *
     * 10,000 × 2 — 타임세일 10% = 2,000, 골드 정액 1,500 × 2 = 3,000 → 하나만이면 3,000, 겹치면 5,000.
     *
     * @scenario case=best_one_compares_fixed_with_rate
     *
     * @effects max_discount_caps_both_types
     *
     * @return void 반환값 없음
     */
    public function test_best_one_compares_fixed_with_rate(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->timeSaleWith([$product], ['discount_type' => 'rate'], ['discount_rate' => 10]);
        GradeDiscountRule::create([
            'grade_id' => $this->goldGrade->id, 'name' => ['ko' => '골드 정액'], 'discount_type' => 'fixed', 'discount_value' => 1500,
        ]);
        $member = $this->scenarioMember();
        $settings = app(EcommerceSettingsService::class);

        $settings->setSetting('promotion.sale_discount_stack_policy', 'best_one');
        $one = $this->scenarioCalc($this->scenarioInput([[$option, 2]], $member->id))->items[0];
        $this->assertEquals([0, 3000], [$one->timesaleDiscountAmount, $one->gradeDiscountAmount]);

        $settings->setSetting('promotion.sale_discount_stack_policy', 'stack');
        $both = $this->scenarioCalc($this->scenarioInput([[$option, 2]], $member->id))->items[0];
        $this->assertEquals([2000, 3000], [$both->timesaleDiscountAmount, $both->gradeDiscountAmount]);
    }

    /**
     * 달러로 결제한 주문의 정액 할인은 기준 통화(원) 금액으로 계산하고 주문 당시 환율로 환산해 남기며, 부분취소 환불도 그 환율을 쓴다.
     *
     * 1,500 × 2 = 3,000원 = $2.25(1,000원당 0.75). 1개 취소 환불 8,500원 = $6.38(6.375 반올림).
     *
     * @scenario case=fixed_discount_in_order_currency
     *
     * @effects partial_cancel_apportions_fixed
     *
     * @return void 반환값 없음
     */
    public function test_fixed_discount_is_converted_at_order_rate(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $this->exhibitionWith([$product], [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 1500]]);
        $member = $this->scenarioMember();
        request()->headers->set('X-Currency', 'USD');
        $order = $this->placeScenarioOrder($this->scenarioInput([[$option, 2]], $member->id));
        $line = $order->options->first();

        $this->assertEquals(3000, (float) $line->exhibition_discount_amount);
        $this->assertEquals(2.25, (float) $line->mc_exhibition_discount_amount['USD']);

        $this->setScenarioCurrencies(0.9);
        $adj = app(OrderCancellationService::class)->previewRefund($order->fresh(['options', 'shippings', 'payment']), [['order_option_id' => $line->id, 'cancel_quantity' => 1]]);
        $this->assertEquals(8500, $adj->refundAmount + $adj->refundPointsAmount);
        $this->assertEquals(6.38, (float) $adj->mcRefundAmount['USD']);
    }
}
