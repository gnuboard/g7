<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Helpers\TimezoneHelper;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 타임세일 상품별 할인 방식.
 *
 * 상품 줄마다 세일가·정율·정액을 따로 고른다. 줄 방식이 비면(null) 세일 방식을 따른다 — 방식 하나만 둔 기존 세일은 그대로다.
 * 혼합 세일의 줄별 계산, 주문 줄 스냅샷·부분취소 재계산, 가격 견적의 줄별 표시, 관리자 저장·검증을 잠근다.
 */
class TimeSalePerProductDiscountTypeTest extends ModuleTestCase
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
     * 진행 중인 세일 하나에 상품 줄을 단다.
     *
     * @param  string  $saleType  세일 방식
     * @param  array<int, array{0: Product, 1: array<string, mixed>}>  $lines  [상품, 줄 값]
     * @return TimeSale 세일
     */
    private function mixedSale(string $saleType, array $lines): TimeSale
    {
        $sale = TimeSale::create([
            'name' => ['ko' => '혼합 세일', 'en' => 'Mixed sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2),
            'is_visible' => true, 'discount_type' => $saleType,
        ]);
        foreach ($lines as [$product, $row]) {
            TimeSaleProduct::create(array_merge(['time_sale_id' => $sale->id, 'product_id' => $product->id], $row));
        }

        return $sale;
    }

    /**
     * 한 세일 안에서 상품마다 세일가·정율·정액을 따로 쓰고, 줄 방식이 빈 상품은 세일 방식(정율)을 따른다.
     *
     * @scenario case=mixed_sale_each_line_uses_own_type
     *
     * @effects line_type_overrides_sale_type
     *
     * @return void 반환값 없음
     */
    public function test_mixed_sale_each_line_uses_own_type(): void
    {
        [$priceProduct, $priceOption] = $this->scenarioProduct(10000);
        [$rateProduct, $rateOption] = $this->scenarioProduct(10000);
        [$fixedProduct, $fixedOption] = $this->scenarioProduct(10000);
        [$followProduct, $followOption] = $this->scenarioProduct(10000);
        // 줄마다 다른 칸에도 값이 남아 있다 — 줄 방식이 정한 칸만 읽어야 한다
        $this->mixedSale('rate', [
            [$priceProduct, ['discount_type' => 'price', 'sale_price' => 7000, 'discount_rate' => 50, 'discount_amount' => 100]],
            [$rateProduct, ['discount_type' => 'rate', 'sale_price' => 1000, 'discount_rate' => 20, 'discount_amount' => 100]],
            [$fixedProduct, ['discount_type' => 'fixed', 'sale_price' => 1000, 'discount_rate' => 50, 'discount_amount' => 1500]],
            [$followProduct, ['discount_type' => null, 'sale_price' => 1000, 'discount_rate' => 10, 'discount_amount' => 100]],
        ]);

        $result = $this->scenarioCalc($this->scenarioInput([[$priceOption, 1], [$rateOption, 1], [$fixedOption, 2], [$followOption, 1]]));
        $by = collect($result->items)->keyBy(fn ($item) => (int) $item->productOptionId);

        $this->assertSame(3000, $by[$priceOption->id]->timesaleDiscountAmount, '세일가 7,000');
        $this->assertSame(2000, $by[$rateOption->id]->timesaleDiscountAmount, '정율 20%');
        $this->assertSame(3000, $by[$fixedOption->id]->timesaleDiscountAmount, '정액 1,500 × 2');
        $this->assertSame(1000, $by[$followOption->id]->timesaleDiscountAmount, '줄 방식 없음 → 세일 방식 정율 10%');
    }

    /**
     * 줄 방식이 없는 기존 세일(방식 하나)은 전환 전과 같게 계산된다 — 세일 방식을 바꾸면 모든 줄이 따라간다.
     *
     * @scenario case=legacy_single_type_sale_unchanged
     *
     * @effects legacy_rows_follow_sale_type
     *
     * @return void 반환값 없음
     */
    public function test_legacy_single_type_sale_unchanged(): void
    {
        [$product, $option] = $this->scenarioProduct(10000);
        $sale = $this->mixedSale('price', [[$product, ['sale_price' => 7000, 'discount_rate' => 10, 'discount_amount' => 500]]]);

        $this->assertNull(TimeSaleProduct::query()->firstOrFail()->discount_type, '기존 줄은 방식 없음(null)');
        $this->assertSame(3000, $this->scenarioCalc($this->scenarioInput([[$option, 1]]))->summary->saleDiscount);
        $sale->update(['discount_type' => 'fixed']);
        $this->assertSame(500, $this->scenarioCalc($this->scenarioInput([[$option, 1]]))->summary->saleDiscount);
    }

    /**
     * 주문 줄 스냅샷은 줄마다 실제로 쓴 방식(line_discount_type)을 남기고, 부분취소 재계산도 줄 방식으로 다시 깎는다.
     *
     * @scenario case=snapshot_and_partial_cancel_keep_line_type
     *
     * @effects snapshot_records_line_type
     *
     * @return void 반환값 없음
     */
    public function test_snapshot_and_partial_cancel_keep_line_type(): void
    {
        [$fixedProduct, $fixedOption] = $this->scenarioProduct(10000);
        [$rateProduct, $rateOption] = $this->scenarioProduct(10000);
        $this->mixedSale('rate', [
            [$fixedProduct, ['discount_type' => 'fixed', 'discount_amount' => 2000, 'discount_rate' => 50]],
            [$rateProduct, ['discount_rate' => 10]],
        ]);
        $member = $this->scenarioMember();
        $order = $this->placeScenarioOrder($this->scenarioInput([[$fixedOption, 3], [$rateOption, 1]], $member->id));

        // 정액 2,000 × 3 + 정율 10% × 10,000
        $this->assertEquals(7000, (float) $order->total_sale_discount_amount);
        $fixedLine = $order->options->firstWhere('product_option_id', $fixedOption->id);
        $rateLine = $order->options->firstWhere('product_option_id', $rateOption->id);
        $this->assertSame('fixed', $fixedLine->promotions_applied_snapshot['sale_discounts'][0]['line_discount_type']);
        $this->assertSame('fixed', $fixedLine->promotions_applied_snapshot['sale_discounts'][0]['basis']);
        $this->assertSame('rate', $rateLine->promotions_applied_snapshot['sale_discounts'][0]['line_discount_type'], '줄 방식 없음 → 세일 방식');

        $adj = app(OrderCancellationService::class)->previewRefund($order, [['order_option_id' => $fixedLine->id, 'cancel_quantity' => 1]]);

        // 남은 정액 2,000 × 2 + 정율 1,000 — 세일 방식(정율 50%)으로 바뀌어 계산되지 않는다
        $this->assertEquals(5000, $adj->recalculated->summary->saleDiscount);

        // 재계산 결과와 취소 뒤 남은 주문상품의 스냅샷에도 줄 방식이 그대로 남는다 — 연속 부분취소·교환이 같은 값을 다시 읽는다
        $types = fn ($rows) => collect($rows)->mapWithKeys(fn ($discounts, $optionId) => [$optionId => $discounts[0]['line_discount_type'] ?? null])->all();
        $expected = [(int) $fixedOption->id => 'fixed', (int) $rateOption->id => 'rate'];
        $recalculated = collect($adj->recalculated->items)->mapWithKeys(fn ($item) => [(int) $item->productOptionId => $item->saleDiscounts])->all();
        $this->assertEquals($expected, $types($recalculated), '재계산 결과의 줄 방식');
        $this->cancelScenarioLines($order, [['order_option_id' => $fixedLine->id, 'cancel_quantity' => 1]]);
        $live = $order->fresh('options')->options->reject(fn ($row) => $row->option_status === OrderStatusEnum::CANCELLED)
            ->mapWithKeys(fn ($row) => [(int) $row->product_option_id => $row->promotions_applied_snapshot['sale_discounts'] ?? []])->all();
        $this->assertEquals($expected, $types($live), '취소 뒤 남은 주문상품의 줄 방식');
    }

    /**
     * 목록·상세 가격 견적은 같은 세일 안에서도 상품마다 표시 방식이 다르다 — 정액 줄은 금액, 정율 줄은 율.
     *
     * @scenario case=quote_display_per_line_type
     *
     * @effects badge_and_price_per_line
     *
     * @return void 반환값 없음
     */
    public function test_quote_display_per_line_type(): void
    {
        [$fixedProduct] = $this->scenarioProduct(10000);
        [$rateProduct] = $this->scenarioProduct(10000);
        $this->mixedSale('rate', [
            [$fixedProduct, ['discount_type' => 'fixed', 'discount_amount' => 1200, 'discount_rate' => 30]],
            [$rateProduct, ['discount_rate' => 10]],
        ]);

        $products = Product::query()->whereIn('id', [$fixedProduct->id, $rateProduct->id])->get()->keyBy('id');
        app(PriceQuoteService::class)->attach($products->values(), null);

        $fixedQuote = $products[$fixedProduct->id]->getAttribute('price_quote');
        $this->assertSame('amount', $fixedQuote['sale_discount_display']);
        $this->assertSame(1200, $fixedQuote['sale_discount']);
        $this->assertSame('amount', $fixedQuote['sale_badges'][0]['discount_display']);
        $rateQuote = $products[$rateProduct->id]->getAttribute('price_quote');
        $this->assertSame('rate', $rateQuote['sale_discount_display']);
        $this->assertSame(1000, $rateQuote['sale_discount']);
    }

    /**
     * 관리자 저장 — 줄마다 방식을 싣고, 값 필수 검사는 줄 방식(없으면 세일 방식)의 칸을 본다. 허용 밖 방식은 422.
     * 상세 응답은 줄 방식을 다시 채운다.
     *
     * @scenario case=admin_saves_and_validates_line_type
     *
     * @effects admin_line_type_saved_and_validated
     *
     * @return void 반환값 없음
     */
    public function test_admin_saves_and_validates_line_type(): void
    {
        [$a] = $this->scenarioProduct(10000);
        [$b] = $this->scenarioProduct(10000);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read', 'sirsoft-ecommerce.time-sales.create']);
        $tz = TimezoneHelper::getSiteTimezone();
        $payload = [
            'name' => ['ko' => '혼합 세일', 'en' => 'Mixed sale'],
            'starts_at' => now()->addHour()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHours(5)->setTimezone($tz)->format('Y-m-d\TH:i'),
            'is_visible' => true, 'discount_type' => 'rate', 'exclusive' => true, 'coupon_blocked' => false,
            'quota_mode' => 'none', 'sold_out_action' => 'end_sale', 'allow_guest' => true, 'notify_enabled' => false,
            'products' => [
                ['product_id' => $a->id, 'discount_type' => 'fixed', 'discount_amount' => 1500],
                ['product_id' => $b->id, 'discount_rate' => 10],
            ],
        ];
        $url = '/api/modules/sirsoft-ecommerce/admin/time-sales';

        // 정액 줄에 율만 있으면 그 줄의 정액 칸이 필요하다
        $wrongField = $payload;
        $wrongField['products'][0] = ['product_id' => $a->id, 'discount_type' => 'fixed', 'discount_rate' => 10];
        $this->actingAs($admin)->postJson($url, $wrongField)->assertStatus(422)->assertJsonValidationErrors(['products.0.discount_amount']);
        $badType = $payload;
        $badType['products'][0]['discount_type'] = 'bogus';
        $this->actingAs($admin)->postJson($url, $badType)->assertStatus(422)->assertJsonValidationErrors(['products.0.discount_type']);

        $id = $this->actingAs($admin)->postJson($url, $payload)->assertCreated()->json('data.id');
        $rows = TimeSaleProduct::query()->where('time_sale_id', $id)->get()->keyBy('product_id');
        $this->assertSame('fixed', $rows[$a->id]->discount_type);
        $this->assertNull($rows[$b->id]->discount_type, '방식을 안 고른 줄은 null(세일 방식)');
        $shown = collect($this->actingAs($admin)->getJson($url.'/'.$id)->assertOk()->json('data.products'))->keyBy('product_id');
        $this->assertSame('fixed', $shown[$a->id]['discount_type'], '수정 화면이 줄 방식을 다시 채운다');
        $this->assertNull($shown[$b->id]['discount_type']);
    }

    /**
     * 관리자 수정 — 줄 방식을 정액 → 정율 → 방식 없음으로 바꿔 저장하면 그 줄만 바뀌고, 저장한 방식으로 계산된다. 바꾼 방식의 값이 없으면 422.
     *
     * @scenario case=admin_updates_line_type
     *
     * @effects admin_line_type_saved_and_validated
     *
     * @return void 반환값 없음
     */
    public function test_admin_updates_line_type(): void
    {
        [$a, $aOption] = $this->scenarioProduct(10000);
        [$b, $bOption] = $this->scenarioProduct(10000);
        $sale = $this->mixedSale('rate', [
            [$a, ['discount_type' => 'fixed', 'discount_amount' => 1500]],
            [$b, ['discount_type' => 'price', 'sale_price' => 7000]],
        ]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read', 'sirsoft-ecommerce.time-sales.update']);
        $url = '/api/modules/sirsoft-ecommerce/admin/time-sales/'.$sale->id;
        $tz = TimezoneHelper::getSiteTimezone();
        $put = fn (array $lineA) => $this->actingAs($admin)->putJson($url, [
            'name' => ['ko' => '혼합 세일', 'en' => 'Mixed sale'],
            'starts_at' => $sale->starts_at->copy()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'ends_at' => $sale->ends_at->copy()->setTimezone($tz)->format('Y-m-d\TH:i'),
            'is_visible' => true, 'discount_type' => 'rate', 'exclusive' => true, 'coupon_blocked' => false,
            'quota_mode' => 'none', 'sold_out_action' => 'end_sale', 'allow_guest' => true, 'notify_enabled' => false,
            'products' => [['product_id' => $a->id] + $lineA, ['product_id' => $b->id, 'discount_type' => 'price', 'sale_price' => 7000]],
        ]);
        $state = function () use ($sale, $a, $b, $aOption, $bOption): array {
            $rows = TimeSaleProduct::query()->where('time_sale_id', $sale->id)->get()->keyBy('product_id');
            $items = collect($this->scenarioCalc($this->scenarioInput([[$aOption, 1], [$bOption, 1]]))->items)->keyBy(fn ($i) => (int) $i->productOptionId);

            return [$rows[$a->id]->discount_type, $rows[$b->id]->discount_type, (float) $items[$aOption->id]->timesaleDiscountAmount, (float) $items[$bOption->id]->timesaleDiscountAmount];
        };
        $this->assertSame(['fixed', 'price', 1500.0, 3000.0], $state());

        $put(['discount_type' => 'rate', 'discount_amount' => 1500])->assertStatus(422)->assertJsonValidationErrors(['products.0.discount_rate']);
        $this->assertSame(['fixed', 'price', 1500.0, 3000.0], $state(), '거절되면 그대로');

        $put(['discount_type' => 'rate', 'discount_rate' => 20])->assertOk();
        $this->assertSame(['rate', 'price', 2000.0, 3000.0], $state(), '정액 → 정율 20%');

        $put(['discount_type' => null, 'discount_rate' => 5])->assertOk();
        $this->assertSame([null, 'price', 500.0, 3000.0], $state(), '방식 없음 → 세일 방식 정율 5%');
        $shown = collect($this->actingAs($admin)->getJson($url)->assertOk()->json('data.products'))->keyBy('product_id');
        $this->assertNull($shown[$a->id]['discount_type']);
        $this->assertSame('price', $shown[$b->id]['discount_type']);
    }
}
