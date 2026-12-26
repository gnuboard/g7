<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Order;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Services\GuestOrderAuthService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 거래명세서 와 등급 현황 API.
 */
class OrderStatementTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 회원 주문 하나 (살아 있는 줄 1·취소 줄 1).
     *
     * @param  User  $user  회원
     * @return Order 주문
     */
    private function seedOrder(User $user): Order
    {
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'total_tax_amount' => 22000, 'total_vat_amount' => 2000, 'total_zero_rated_amount' => 0,
            'total_tax_free_amount' => 0, 'total_shipping_amount' => 3000, 'total_paid_amount' => 25000, 'total_refunded_amount' => 0,
            'total_timesale_discount_amount' => 1000,
        ]);
        OrderOption::factory()->create([
            'order_id' => $order->id, 'option_status' => OrderStatusEnum::PAYMENT_COMPLETE->value, 'quantity' => 2, 'unit_price' => 11500,
            'subtotal_price' => 23000, 'timesale_discount_amount' => 1000, 'product_coupon_discount_amount' => 0, 'order_coupon_discount_amount' => 0,
            'subtotal_tax_amount' => 22000, 'subtotal_tax_free_amount' => 0, 'subtotal_zero_rated_amount' => 0,
        ]);
        OrderOption::factory()->create(['order_id' => $order->id, 'option_status' => OrderStatusEnum::CANCELLED->value, 'quantity' => 1]);

        return $order;
    }

    /**
     * 회원 거래명세서에 취소 줄은 빠지고 남은 줄의 금액·과세 구분, 과세 공급가 합계, 타임세일 할인 내역이 실리는지 확인한다.
     *
     * @scenario case=member_gets_statement_of_remaining_lines
     *
     * @effects member_gets_statement_of_remaining_lines
     *
     * @return void 반환값 없음
     */
    public function test_member_gets_statement_of_remaining_lines(): void
    {
        $user = $this->createUser();
        $order = $this->seedOrder($user);

        $data = $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number.'/statement')
            ->assertOk()->json('data');

        $this->assertCount(1, $data['lines'], '취소 줄은 빠진다');
        $this->assertEquals(22000, $data['lines'][0]['amount']);
        $this->assertSame('taxable', $data['lines'][0]['tax_type']);
        $this->assertEquals(20000, $data['totals']['taxable_supply']);
        $this->assertSame('timesale', $data['discounts'][0]['key']);
    }

    /**
     * 영세 줄은 과세금액(과세표준)에 영세분이 함께 들어 있어도 「영세」로 보이고, 결제 전 주문의 결제금액은 결제할 금액이다.
     *
     * @scenario case=statement_zero_rated_line_and_pending_amount
     *
     * @effects statement_zero_rated_line_and_pending_amount
     *
     * @return void 반환값 없음
     */
    public function test_statement_zero_rated_line_and_pending_amount(): void
    {
        $user = $this->createUser();
        $order = Order::factory()->create([
            'user_id' => $user->id, 'order_status' => OrderStatusEnum::PENDING_PAYMENT->value,
            'total_tax_amount' => 13110, 'total_vat_amount' => 0, 'total_zero_rated_amount' => 13110, 'total_tax_free_amount' => 0,
            'total_shipping_amount' => 0, 'total_paid_amount' => 0, 'total_due_amount' => 13110, 'total_refunded_amount' => 0,
        ]);
        OrderOption::factory()->create([
            'order_id' => $order->id, 'option_status' => OrderStatusEnum::PENDING_PAYMENT->value, 'quantity' => 1, 'unit_price' => 15000,
            'subtotal_price' => 15000, 'subtotal_tax_amount' => 13110, 'subtotal_tax_free_amount' => 0, 'subtotal_zero_rated_amount' => 13110,
        ]);

        $data = $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number.'/statement')
            ->assertOk()->json('data');

        $this->assertSame('zero_rated', $data['lines'][0]['tax_type'], '영세만 있는 줄은 「복합」이 아니다');
        $this->assertEquals(13110, $data['totals']['paid'], '결제 전 주문은 결제할 금액');
    }

    /**
     * 추가옵션이 있는 줄은 옵션 칸에 추가옵션 이름·직접 입력 글·1개당 추가금이 실려 단가 × 수량과 금액의 차이를 읽을 수 있다.
     *
     * @scenario case=statement_line_lists_additional_options
     *
     * @effects statement_line_lists_additional_options
     *
     * @return void 반환값 없음
     */
    public function test_statement_line_lists_additional_options(): void
    {
        $user = $this->createUser();
        $order = $this->seedOrder($user);
        OrderOption::where('order_id', $order->id)->where('quantity', 2)->firstOrFail()->update([
            'option_value' => ['ko' => '색상: 빨강', 'en' => 'Color: Red'], 'unit_price' => 10000, 'additional_options_total' => 1500, 'subtotal_price' => 23000,
            'additional_options_snapshot' => [
                ['additional_option_id' => 1, 'value_id' => 1, 'name' => ['ko' => '각인', 'en' => 'Engrave'], 'price_adjustment' => 1500, 'custom_text' => "생일\n<b>축하</b>"],
                ['additional_option_id' => 2, 'value_id' => 2, 'name' => ['ko' => '리본', 'en' => 'Ribbon'], 'price_adjustment' => 0],
            ],
        ]);

        $line = $this->actingAs($user)->withHeader('Accept-Language', 'ko')
            ->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number.'/statement')->assertOk()->json('data.lines.0');

        $this->assertSame('색상: 빨강, 각인: 생일 축하 (+1,500), 리본', $line['option_name']);
        $this->assertEquals(10000, $line['unit_price']);
    }

    /**
     * 다른 회원이나 조회 토큰 없는 비회원이 거래명세서를 요청하면 404 를 받는지 확인한다.
     *
     * @scenario case=other_member_and_guest_without_token_get_404
     *
     * @effects other_member_and_guest_without_token_get_404
     *
     * @return void 반환값 없음
     */
    public function test_other_member_and_guest_without_token_get_404(): void
    {
        $order = $this->seedOrder($this->createUser());

        $this->actingAs($this->createUser())->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number.'/statement')->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/modules/sirsoft-ecommerce/guest/orders/'.$order->order_number.'/statement')->assertNotFound();
    }

    /**
     * 관리자가 주문 ID 로 거래명세서를 받고, 등급 현황 API 가 12개월 축과 계열 데이터를 돌려주는지 확인한다.
     *
     * @scenario case=admin_statement_and_grade_stats
     *
     * @effects admin_statement_and_grade_stats
     *
     * @return void 반환값 없음
     */
    public function test_admin_statement_and_grade_stats(): void
    {
        $order = $this->seedOrder($this->createUser());
        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.read', 'sirsoft-ecommerce.member-grades.read']);

        $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/orders/'.$order->id.'/statement')
            ->assertOk()->assertJsonPath('data.order_number', $order->order_number);

        $stats = $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades/stats')->assertOk()->json('data');
        $this->assertCount(12, $stats['months']);
        $this->assertArrayHasKey('series', $stats);
    }

    /**
     * 비회원은 주문 조회 토큰(X-Guest-Order-Token)으로 자기 주문의 거래명세서를 200 으로 받고, 다른 주문의 토큰으로는 404 를 받는다.
     *
     * @scenario case=guest_with_token_gets_statement
     *
     * @effects guest_with_token_gets_statement
     *
     * @return void 반환값 없음
     */
    public function test_guest_with_token_gets_statement(): void
    {
        $order = Order::factory()->forGuest()->create([
            'order_status' => OrderStatusEnum::PAYMENT_COMPLETE->value,
            'total_tax_amount' => 22000, 'total_vat_amount' => 2000, 'total_zero_rated_amount' => 0,
            'total_tax_free_amount' => 0, 'total_shipping_amount' => 3000, 'total_paid_amount' => 25000, 'total_refunded_amount' => 0,
        ]);
        OrderOption::factory()->create([
            'order_id' => $order->id, 'option_status' => OrderStatusEnum::PAYMENT_COMPLETE->value, 'quantity' => 2, 'unit_price' => 11000,
            'subtotal_price' => 22000, 'subtotal_tax_amount' => 22000, 'subtotal_tax_free_amount' => 0, 'subtotal_zero_rated_amount' => 0,
        ]);
        $other = Order::factory()->forGuest()->create();
        $auth = app(GuestOrderAuthService::class);
        $url = '/api/modules/sirsoft-ecommerce/guest/orders/'.$order->order_number.'/statement';

        $data = $this->getJson($url, ['X-Guest-Order-Token' => $auth->issueForOrder($order)['token']])->assertOk()->json('data');
        $this->assertSame($order->order_number, $data['order_number']);
        $this->assertCount(1, $data['lines']);
        $this->assertEquals(22000, $data['lines'][0]['amount']);

        $this->getJson($url, ['X-Guest-Order-Token' => $auth->issueForOrder($other)['token']])->assertNotFound();
    }

    /**
     * 실제 주문 생성 경로로 만든 주문(과세·면세 섞임 × 등급 할인·상품쿠폰·주문쿠폰·적립금·배송비)의 명세서 금액 합이 주문 저장값과 같다(L-32):
     * Σ줄 금액 + 배송비 − 적립금 = 결제금액 = 주문 total_paid_amount, Σ줄 판매가 할인·쿠폰 할인 = 주문 합계 칸, 과세 공급가+부가세+면세+영세 = 주문 과세 칸 합.
     *
     * @scenario case=statement_sums_equal_stored_order_amounts
     *
     * @effects statement_sums_equal_stored_order_amounts
     *
     * @return void 반환값 없음
     */
    public function test_statement_sums_equal_stored_order_amounts(): void
    {
        $this->bootSaleScenario();
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$pt, $ot] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [$pf, $of] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        $member = $this->scenarioMember();
        $this->applySaleKind('grade_rate', [$pt, $pf]);
        $coupons = [
            'item' => [$ot->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 15)->id]],
            'order' => $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5001)->id,
        ];
        $this->scenarioPoints($member->id, 3333);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$ot, 2], [$of, 1]], $member->id, $coupons, 3333));
        $this->assertGreaterThan(0, (float) $order->total_paid_amount);

        $data = $this->actingAs($member)->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number.'/statement')
            ->assertOk()->json('data');
        $lines = collect($data['lines']);
        $totals = $data['totals'];

        $this->assertCount(2, $lines);
        $this->assertEqualsWithDelta((float) $order->total_paid_amount, (float) $totals['paid'], 0.001, '명세서 결제금액 = 주문 저장 결제액');
        $this->assertEqualsWithDelta((float) $order->total_paid_amount, $lines->sum('amount') + (float) $totals['shipping'] - (float) $totals['points_used'], 0.001, 'Σ줄 금액 + 배송비 − 적립금 = 주문 결제액');
        $this->assertEqualsWithDelta(
            (float) $order->total_timesale_discount_amount + (float) $order->total_exhibition_discount_amount + (float) $order->total_grade_discount_amount,
            $lines->sum('sale_discount'), 0.001, 'Σ줄 판매가 할인 = 주문 판매가 할인 합계 칸'
        );
        $this->assertGreaterThan(0, $lines->sum('sale_discount'));
        $this->assertGreaterThan(0, (float) $order->total_product_coupon_discount_amount, '상품쿠폰이 실제로 걸린 주문');
        $this->assertGreaterThan(0, (float) $order->total_order_coupon_discount_amount, '주문쿠폰이 실제로 걸린 주문');
        $this->assertGreaterThan(0, (float) $totals['points_used'], '적립금이 실제로 쓰인 주문');
        $this->assertEqualsWithDelta(
            (float) $order->total_product_coupon_discount_amount + (float) $order->total_order_coupon_discount_amount,
            $lines->sum('coupon_discount'), 0.001, 'Σ줄 쿠폰 할인 = 주문 쿠폰 할인 칸'
        );
        $this->assertEqualsWithDelta(
            (float) $order->total_tax_amount + (float) $order->total_tax_free_amount,
            (float) $totals['taxable_supply'] + (float) $totals['vat'] + (float) $totals['tax_free'] + (float) $totals['zero_rated'], 0.001,
            '과세 공급가 + 부가세 + 면세 + 영세 = 주문 과세·면세 칸 합'
        );
        $this->assertEqualsWithDelta((float) $order->total_shipping_amount, (float) $totals['shipping'], 0.001);
        $this->assertEqualsWithDelta((float) $order->total_points_used_amount, (float) $totals['points_used'], 0.001);
        $discounts = collect($data['discounts'])->keyBy('key');
        $this->assertEqualsWithDelta((float) $order->total_grade_discount_amount, (float) ($discounts['grade']['amount'] ?? 0), 0.001);
    }

    /**
     * 과세·면세·영세가 모두 섞인 실제 주문(등급 할인·상품쿠폰·주문쿠폰·적립금·배송비)의 명세서도 합계가 주문 저장값과 같다 —
     * 과세 공급가에서 영세분이 빠지고, 영세 칸·줄 구분이 영세 상품 몫과 같다 (L-32).
     *
     * @scenario case=statement_sums_with_zero_rated_line
     *
     * @effects statement_sums_equal_stored_order_amounts
     *
     * @return void 반환값 없음
     */
    public function test_statement_sums_with_zero_rated_line_in_real_order(): void
    {
        $this->bootSaleScenario();
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$pt, $ot] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        [$pf, $of] = $this->scenarioProduct(17500, 'tax_free', 0, $policy);
        [$pz, $oz] = $this->scenarioProduct(13700, 'zero_rated', 0, $policy);
        $member = $this->scenarioMember();
        $this->applySaleKind('grade_rate', [$pt, $pf, $pz]);
        $coupons = [
            'item' => [$ot->id => [$this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 15)->id]],
            'order' => $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5001)->id,
        ];
        $this->scenarioPoints($member->id, 3333);
        $order = $this->placeScenarioOrder($this->scenarioInput([[$ot, 2], [$of, 1], [$oz, 1]], $member->id, $coupons, 3333));

        $data = $this->actingAs($member)->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number.'/statement')
            ->assertOk()->json('data');
        $lines = collect($data['lines']);
        $totals = $data['totals'];

        $this->assertEqualsCanonicalizing(['taxable', 'tax_free', 'zero_rated'], $lines->pluck('tax_type')->all());
        $this->assertEqualsWithDelta((float) $order->total_paid_amount, $lines->sum('amount') + (float) $totals['shipping'] - (float) $totals['points_used'], 0.001, 'Σ줄 금액 + 배송비 − 적립금 = 주문 결제액');

        // 영세 칸 = 영세 주문상품의 결제 몫(줄 금액 − 적립금 몫)
        $zeroOption = $order->options->firstWhere('product_option_id', $oz->id);
        $this->assertGreaterThan(0, (float) $totals['zero_rated']);
        $this->assertGreaterThanOrEqual((float) $zeroOption->subtotal_zero_rated_amount, (float) $totals['zero_rated'], '영세 배송비 몫까지 포함');
        $this->assertEqualsWithDelta((float) $order->total_zero_rated_amount, (float) $totals['zero_rated'], 0.001);
        $zeroLine = (float) $lines->firstWhere('tax_type', 'zero_rated')['amount'];
        $this->assertEqualsWithDelta($zeroLine - (float) $zeroOption->subtotal_points_used_amount, (float) $zeroOption->subtotal_zero_rated_amount, 0.001, '영세 줄 금액 − 적립금 몫 = 영세 과세표준');

        // 과세 공급가에 영세분이 들어가면 합이 영세분만큼 커진다
        $this->assertEqualsWithDelta(
            (float) $order->total_tax_amount + (float) $order->total_tax_free_amount,
            (float) $totals['taxable_supply'] + (float) $totals['vat'] + (float) $totals['tax_free'] + (float) $totals['zero_rated'], 0.001,
            '과세 공급가 + 부가세 + 면세 + 영세 = 주문 과세·면세 칸 합'
        );
        $this->assertEqualsWithDelta((float) $totals['paid'], (float) $totals['taxable_supply'] + (float) $totals['vat'] + (float) $totals['tax_free'] + (float) $totals['zero_rated'], 0.001, '과세 구분 합 = 결제금액');
    }
}
