<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Console;

use App\Helpers\TimezoneHelper;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문 금액 점검 명령 — 의심 사유만 찾고 주문·적립·쿠폰을 바꾸지 않는다.
 *
 * 교환 사유(exchange_over_refund)는 실제 교환 흐름이 필요해 `ExchangeAccountingAmountsTest` 가 확인한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/order-amount-audit.yaml`
 */
class AuditOrderAmountsCommandTest extends ModuleTestCase
{
    /**
     * 옵션 하나를 가진 상품을 만듭니다.
     *
     * @return ProductOption 상품옵션
     */
    private function option(): ProductOption
    {
        return ProductOptionFactory::new()->forProduct(ProductFactory::new()->create())->create();
    }

    /**
     * 주문을 만듭니다.
     *
     * @param  string  $number  주문번호
     * @param  array<string, mixed>  $snapshot  프로모션 적용 기록
     * @param  array<string, mixed>  $attributes  주문 덮어쓰기
     * @return Order 주문
     */
    private function order(string $number, array $snapshot = [], array $attributes = []): Order
    {
        return OrderFactory::new()->create($attributes + [
            'order_number' => $number, 'user_id' => User::factory()->create()->id, 'promotions_applied_snapshot' => $snapshot,
        ]);
    }

    /**
     * 주문상품 한 줄을 만듭니다.
     *
     * @param  Order  $order  주문
     * @param  ProductOption  $option  상품옵션
     * @param  int  $quantity  수량
     * @param  int  $subtotal  저장된 줄 소계
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return OrderOption 주문상품
     */
    private function line(Order $order, ProductOption $option, int $quantity, int $subtotal, array $attributes = []): OrderOption
    {
        return OrderOptionFactory::new()->forOrder($order)->create($attributes + [
            'product_id' => $option->product_id, 'product_option_id' => $option->id, 'quantity' => $quantity,
            'unit_price' => 10000, 'additional_options_total' => 0, 'subtotal_price' => $subtotal,
            'source_type' => OrderOptionSourceTypeEnum::ORDER, 'option_status' => OrderStatusEnum::CONFIRMED,
            'subtotal_earned_points_amount' => 0,
        ]);
    }

    /**
     * 구매 적립 거래를 남깁니다.
     *
     * @param  OrderOption  $row  주문상품
     * @param  int  $amount  적립액
     * @return void 반환값 없음
     */
    private function earned(OrderOption $row, int $amount): void
    {
        MileageTransaction::create([
            'user_id' => $row->order->user_id, 'currency' => 'KRW', 'type' => MileageTransactionTypeEnum::PURCHASE_EARN->value,
            'amount' => $amount, 'remaining_amount' => $amount, 'balance_after' => $amount,
            'order_id' => $row->order_id, 'order_option_id' => $row->id,
        ]);
    }

    /**
     * 상품 쿠폰 적용 기록을 만듭니다.
     *
     * @param  int  $issueId  발급 ID
     * @param  array<int, array{0: int, 1: int}>  $items  [상품옵션 ID, 할인액] 목록
     * @return array<string, mixed> 적용 기록
     */
    private function coupon(int $issueId, array $items): array
    {
        return ['product_promotions' => ['coupons' => [[
            'coupon_id' => 1, 'coupon_issue_id' => $issueId, 'name' => '쿠폰', 'target_type' => 'product_amount',
            'total_discount' => array_sum(array_column($items, 1)),
            'applied_items' => array_map(fn (array $item) => ['product_option_id' => $item[0], 'discount_amount' => $item[1]], $items),
        ]]]];
    }

    /**
     * 점검 명령을 JSON 으로 실행합니다.
     *
     * @param  array<string, mixed>  $options  명령 옵션
     * @return array{scanned: int, orders: int, items: array<int, array<string, mixed>>} 결과
     */
    private function audit(array $options = []): array
    {
        $this->assertSame(0, Artisan::call('sirsoft-ecommerce:audit-order-amounts', $options + ['--json' => true]));

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * 사유 4종을 차이 금액과 함께 찾고, 같은 모양의 정상 주문은 찾지 않는다. 쓰기는 없다.
     *
     * @scenario case=audit_order_amounts_reports_only_suspicious_orders
     *
     * @effects audit_order_amounts_reports_only_suspicious_orders, audit_order_amounts_never_writes
     *
     * @return void 반환값 없음
     */
    public function test_reports_reasons_without_writing(): void
    {
        [$a, $b] = [$this->option(), $this->option()];

        // 같은 상품 두 줄에 쿠폰이 두 번 / 서로 다른 상품 두 개에 한 번씩(정상)
        $this->line($this->order('AMT-COUPON', $this->coupon(1, [[$a->id, 1000], [$a->id, 1000]])), $a, 1, 10000);
        $this->line($this->order('AMT-COUPON-OK', $this->coupon(2, [[$a->id, 1000], [$b->id, 1000]])), $a, 1, 10000);

        // 2개 + 1개를 담은 두 줄에 합계 30,000 이 각각 저장됨 / 줄 몫대로 저장됨(정상)
        $duplicated = $this->order('AMT-LINE');
        $this->line($duplicated, $a, 2, 30000);
        $this->line($duplicated, $a, 1, 30000);
        $share = $this->order('AMT-LINE-OK');
        $this->line($share, $a, 2, 20000);
        $this->line($share, $a, 1, 10000);

        // 적립한 뒤 나뉜 조각이 또 적립됨 / 한 번만 적립됨(정상)
        foreach (['AMT-EARN' => [300, 100], 'AMT-EARN-OK' => [300, 0]] as $number => [$first, $second]) {
            $order = $this->order($number);
            $parent = $this->line($order, $a, 2, 20000, ['subtotal_earned_points_amount' => 200]);
            $child = $this->line($order, $a, 1, 10000, ['subtotal_earned_points_amount' => 100, 'source_type' => OrderOptionSourceTypeEnum::SPLIT, 'parent_option_id' => $parent->id]);
            $this->earned($parent, $first);
            if ($second > 0) {
                $this->earned($child, $second);
            }
        }

        // 발급 쿠폰 한 장의 할인이 두 주문에 남음 / 먼저 쓴 주문을 전부 취소해 돌려받은 쿠폰(정상)
        $this->line($this->order('AMT-REUSE-1', $this->coupon(3, [[$a->id, 1000]])), $a, 1, 10000);
        $this->line($this->order('AMT-REUSE-2', $this->coupon(3, [[$a->id, 1500]])), $a, 1, 10000);
        $this->line($this->order('AMT-REUSE-OK-1', $this->coupon(4, [[$a->id, 1000]])), $a, 1, 10000, ['option_status' => OrderStatusEnum::CANCELLED]);
        $this->line($this->order('AMT-REUSE-OK-2', $this->coupon(4, [[$a->id, 1000]])), $a, 1, 10000);

        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $result = $this->audit();

        $this->assertSame([], $writes);
        $this->assertEquals([
            ['AMT-COUPON', 'product_coupon_repeated', 1000],
            ['AMT-LINE', 'line_amount_duplicated', 30000],
            ['AMT-EARN', 'mileage_over_earned', 100],
            ['AMT-REUSE-1', 'coupon_reused', 0],
            ['AMT-REUSE-2', 'coupon_reused', 1500],
        ], array_map(fn (array $row) => [$row['order_number'], $row['reason'], $row['difference']], $result['items']));
        $this->assertSame(5, $result['orders']);
        $this->assertSame(10, $result['scanned']);
    }

    /**
     * 줄마다 합계가 저장된 주문은 적립 목표도 부풀어 있으므로 줄 몫을 넘긴 적립을 함께 찾는다.
     *
     * @scenario case=audit_order_amounts_uses_line_share_for_earn_limit
     *
     * @effects audit_order_amounts_uses_line_share_for_earn_limit
     *
     * @return void 반환값 없음
     */
    public function test_inflated_earn_target_is_compared_by_line_share(): void
    {
        $option = $this->option();
        $order = $this->order('AMT-INFLATED');
        foreach ([1, 2] as $_) {
            $this->earned($this->line($order, $option, 1, 20000, ['subtotal_earned_points_amount' => 200]), 200);
        }

        $this->assertEquals(
            [['line_amount_duplicated', 20000], ['mileage_over_earned', 200]],
            array_map(fn (array $row) => [$row['reason'], $row['difference']], $this->audit()['items']),
        );
    }

    /**
     * 표 출력에는 주문번호·사유·차이 금액과 확인 안내만 있고 주문자 정보가 없다. 기간과 잘못된 날짜를 가린다.
     *
     * @scenario case=audit_order_amounts_output_has_no_personal_data
     *
     * @effects audit_order_amounts_output_has_no_personal_data, audit_order_amounts_period_uses_site_days
     *
     * @return void 반환값 없음
     */
    public function test_output_and_period(): void
    {
        $option = $this->option();
        foreach (['2026-03-01', '2026-03-02', '2026-03-03'] as $day) {
            $order = $this->order('AMT-'.$day, $this->coupon(0, [[$option->id, 1000], [$option->id, 1000]]), [
                'ordered_at' => TimezoneHelper::fromSiteDateStartOfDay($day)->copy()->addHours(23),
            ]);
            $this->line($order, $option, 1, 10000);
            $order->addresses()->create([
                'address_type' => 'shipping', 'orderer_name' => '홍길동점검', 'orderer_phone' => '010-9876-5432', 'orderer_email' => 'audit-person@example.com',
                'recipient_name' => '홍길동점검', 'recipient_phone' => '010-9876-5432', 'zipcode' => '06236', 'address' => '서울', 'address_detail' => '1',
            ]);
        }

        $this->assertSame(['AMT-2026-03-02'], array_column($this->audit(['--from' => '2026-03-02', '--to' => '2026-03-02'])['items'], 'order_number'));
        $this->assertSame(1, Artisan::call('sirsoft-ecommerce:audit-order-amounts', ['--from' => '2026-02-30']));

        $this->assertSame(0, Artisan::call('sirsoft-ecommerce:audit-order-amounts'));
        $output = Artisan::output();
        $this->assertStringContainsString('AMT-2026-03-02', $output);
        $this->assertStringContainsString('product_coupon_repeated', $output);
        foreach (['홍길동점검', '010-9876-5432', 'audit-person'] as $personal) {
            $this->assertStringNotContainsString($personal, $output);
        }
    }
}
