<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Claims;

use App\Extension\HookManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Modules\Sirsoft\Ecommerce\DTO\ClaimCompletionOptions;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\ExchangeStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ReturnStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Resources\ClaimItemResource;
use Modules\Sirsoft\Ecommerce\Models\ClaimPayment;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderExchangeOption;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\OrderRefundOption;
use Modules\Sirsoft\Ecommerce\Models\OrderReturnOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Services\OrderAdjustmentService;
use Modules\Sirsoft\Ecommerce\Services\OrderExchangeService;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Services\OrderRefundRequestService;
use Modules\Sirsoft\Ecommerce\Services\OrderReturnService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 교환으로 받은 상품의 환불·재교환은 지금까지 오간 차액을 반영한 금액으로 센다
 *
 * 교환품 행은 처음 산 상품의 금액을 이어받아 저장한다. 그 값을 그대로 쓰면 차액을 돌려받은 교환품을 반품할 때
 * 돌려받은 돈이 또 나가고(추가옵션 몫), 싼 상품으로 바꿨다가 비싼 상품으로 다시 바꿀 때 차액을 받지 못한다.
 * 주문 생성부터 신청·완료·환불까지 실제 서비스 경로로 만든다.
 *
 * 시나리오 매니페스트: `tests/scenarios/exchange-accounting-amounts.yaml`
 */
class ExchangeAccountingAmountsTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;
    use BuildsSaleDiscountScenarios;

    private ShippingPolicy $policy;

    /**
     * 통화·사유와 배송비가 없는 배송정책을 심습니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        $this->policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FREE, 0, null);
        $this->policy->countrySettings()->where('country_code', 'KR')->update(['claim_fee_mode' => 'fixed', 'return_fixed_fee' => 0, 'exchange_fixed_fee' => 0]);
        HookManager::addFilter('sirsoft-ecommerce.payment.refund', fn (array $default) => array_merge($default, ['success' => true, 'transaction_id' => 'ORDER-RTXN']));
        $this->fakeClaimPaymentRefund();
    }

    /**
     * 상품을 만듭니다.
     *
     * @param  int  $price  판매가
     * @return array{0: Product, 1: ProductOption} [상품, 기본 옵션]
     */
    private function product(int $price): array
    {
        return $this->scenarioProduct($price, 'taxable', 0, $this->policy);
    }

    /**
     * 배송완료 주문을 만듭니다.
     *
     * @param  array<int, array{0: ProductOption, 1: int}>  $lines  [옵션, 수량]
     * @param  array<int, array<int, array{additional_option_id: int, value_id: int}>>  $additional  줄 번호 → 고른 추가옵션
     * @return Order 배송완료 주문
     */
    private function order(array $lines, array $additional = []): Order
    {
        $input = $this->scenarioInput($lines, $this->scenarioMember()->id);
        foreach ($additional as $index => $selections) {
            $input->items[$index]->additionalOptionSelections = $selections;
        }

        return $this->moveOrderTo($this->placeScenarioOrder($input), OrderStatusEnum::DELIVERED);
    }

    /**
     * 상품에 유료 추가옵션을 답니다.
     *
     * @param  Product  $product  상품
     * @param  int  $price  추가금
     * @return array{additional_option_id: int, value_id: int} 고른 값
     */
    private function additional(Product $product, int $price): array
    {
        $group = ProductAdditionalOption::create(['product_id' => $product->id, 'name' => ['ko' => '추가', 'en' => 'Extra'], 'is_required' => false, 'sort_order' => 0]);
        $value = $group->values()->create(['name' => ['ko' => '포장', 'en' => 'Wrap'], 'price_adjustment' => $price, 'is_default' => false, 'is_active' => true, 'sort_order' => 0]);

        return ['additional_option_id' => $group->id, 'value_id' => $value->id];
    }

    /**
     * 상품을 교환해 교환품까지 배송완료로 만듭니다. 차액은 방향에 따라 환불하거나 결제합니다.
     *
     * @param  OrderOption  $row  교환할 주문상품
     * @param  ProductOption  $target  받을 옵션
     * @param  int  $quantity  교환 수량
     * @param  bool  $settle  차액을 정산할지 (false 면 환불 접수·결제 없이 완료)
     * @param  array<string, mixed>  $item  신청 상품에 더할 값
     * @return array{0: float, 1: OrderOption} [청구된 차액(음수면 환불), 교환품]
     */
    private function exchange(OrderOption $row, ProductOption $target, int $quantity = 1, bool $settle = true, array $item = []): array
    {
        $service = app(OrderExchangeService::class);
        $order = Order::query()->findOrFail($row->order_id)->load(['options', 'shippings', 'payment']);
        $exchange = $service->requestExchange($order, [
            'items' => [['order_option_id' => $row->id, 'quantity' => $quantity, 'new_product_option_id' => $target->id] + $item],
            'reason_code' => 'size_mismatch',
            'charge_method' => ClaimChargeMethodEnum::PAY_ON_APPROVAL,
        ]);
        $difference = (float) $exchange->additional_product_amount - (float) $exchange->refund_product_amount;

        if ($difference > 0 && $settle) {
            ClaimPayment::factory()->create([
                'payable_type' => ClaimTypeEnum::EXCHANGE->value, 'payable_id' => $exchange->id, 'order_id' => $order->id,
                'payment_method' => 'card', 'pg_provider' => 'tosspayments', 'payment_status' => ClaimPaymentStatusEnum::PAID,
                'amount' => $difference, 'points_amount' => 0, 'transaction_id' => 'CLAIM-'.$exchange->id, 'paid_at' => now(),
            ]);
        }

        // 결제·회수·재발송의 상태 전이는 다른 시험이 소유한다 — 완료 직전 상태를 만든다
        $exchange->forceFill(['exchange_status' => ExchangeStatusEnum::COLLECTED])->save();
        $exchange->exchangeOptions()->update(['option_status' => ExchangeStatusEnum::COLLECTED->value]);
        foreach ([ExchangeStatusEnum::REDELIVERY_READY, ExchangeStatusEnum::REDELIVERING, ExchangeStatusEnum::REDELIVERED] as $step) {
            $exchange = $service->transition($exchange->fresh(['exchangeOptions']), $step, $this->claimTrackingFor($step));
        }
        $service->completeExchange($exchange->fresh(['exchangeOptions']), [], new ClaimCompletionOptions(
            restoreStockByItem: [],
            createRefundRequest: $difference < 0 && $settle,
        ));
        if ($difference < 0 && $settle) {
            $this->execute(OrderRefund::query()->where('refund_source_type', RefundSourceTypeEnum::EXCHANGE->value)->where('refund_source_id', $exchange->id)->firstOrFail());
        }

        $successor = OrderOption::query()->findOrFail($exchange->fresh(['exchangeOptions'])->exchangeOptions->first()->new_order_option_id);
        $successor->forceFill(['option_status' => OrderStatusEnum::DELIVERED, 'delivered_at' => now()])->save();

        return [$difference, $successor->fresh()];
    }

    /**
     * 교환을 신청하면 청구될 차액을 미리 봅니다.
     *
     * @param  OrderOption  $row  교환할 주문상품
     * @param  ProductOption  $target  받을 옵션
     * @return float 차액 (음수면 환불)
     */
    private function previewDifference(OrderOption $row, ProductOption $target): float
    {
        return (float) app(OrderExchangeService::class)->previewExchange(
            Order::query()->findOrFail($row->order_id)->load(['options', 'shippings', 'payment']),
            [['order_option_id' => $row->id, 'quantity' => 1, 'new_product_option_id' => $target->id]],
            'size_mismatch',
            ClaimChargeMethodEnum::PAY_ON_APPROVAL,
        )['price_difference'];
    }

    /**
     * 환불신청서를 승인하고 실행합니다.
     *
     * @param  OrderRefund  $refund  환불신청서
     * @return void 반환값 없음
     */
    private function execute(OrderRefund $refund): void
    {
        $service = app(OrderRefundRequestService::class);
        $service->executeRefund($service->transition($refund->fresh(), RefundStatusEnum::APPROVED)->fresh());
    }

    /**
     * 주문상품을 반품해 환불까지 끝내고, 이 주문에서 지금까지 돌려준 돈을 셉니다.
     *
     * @param  OrderOption  $row  반품할 주문상품
     * @param  int  $quantity  반품 수량
     * @return float 원 결제와 추가결제에서 돌려준 합계
     */
    private function returnAndCountRefunds(OrderOption $row, int $quantity = 1): float
    {
        $service = app(OrderReturnService::class);
        $return = $service->requestReturn(Order::query()->findOrFail($row->order_id)->load(['options', 'shippings', 'payment']), [
            'items' => [['order_option_id' => $row->id, 'quantity' => $quantity]],
            'reason_code' => 'changed_mind',
            'charge_method' => ClaimChargeMethodEnum::DEDUCT_FROM_REFUND,
        ]);
        foreach ([ReturnStatusEnum::APPROVED, ReturnStatusEnum::COLLECTION_READY, ReturnStatusEnum::COLLECTING, ReturnStatusEnum::COLLECTED] as $step) {
            $return = $service->transition($return->fresh(), $step, $this->claimTrackingFor($step));
        }
        $service->completeReturn($return->fresh(['returnOptions']), $return->returnOptions()->pluck('id')->all(), new ClaimCompletionOptions(restoreStockByItem: [], createRefundRequest: true));
        $this->execute(OrderRefund::query()->where('refund_source_type', RefundSourceTypeEnum::RETURN->value)->where('refund_source_id', $return->id)->firstOrFail());

        $this->assertSame([], $this->auditReasons(), '바르게 처리한 주문은 점검 명령에 나오지 않는다');

        return (float) Order::query()->findOrFail($row->order_id)->total_refunded_amount
            + (float) ClaimPayment::query()->where('order_id', $row->order_id)->sum('refunded_amount');
    }

    /**
     * 금액 점검 명령이 찾은 의심을 읽습니다.
     *
     * @return array<int, array{0: string, 1: float}> [사유, 차이 금액] 목록
     */
    private function auditReasons(): array
    {
        $this->assertSame(0, Artisan::call('sirsoft-ecommerce:audit-order-amounts', ['--json' => true]));

        return array_map(
            fn (array $row) => [$row['reason'], (float) $row['difference']],
            json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['items'],
        );
    }

    /**
     * 추가옵션을 단 상품을 추가옵션 없는 싼 상품으로 교환한 뒤 반품하면 낸 돈만큼만 돌아온다.
     *
     * 7,000원(2,000 + 추가옵션 5,000) → 4,000원 교환에서 3,000원을 돌려받았으므로 반품 환불은 4,000원이다. 다른
     * 상품이 함께 있어 결제 잔액이 넘친 환불을 막아 주지 못하는 주문으로 잰다.
     *
     * @scenario case=removed_additional_option_is_not_refunded_twice
     *
     * @effects removed_additional_option_is_not_refunded_twice
     *
     * @return void 반환값 없음
     */
    public function test_return_after_cheaper_exchange_does_not_refund_removed_additional_option(): void
    {
        [$product, $option] = $this->product(2000);
        [, $other] = $this->product(30000);
        $target = $this->scenarioExtraOption($product, 2000);
        $order = $this->order([[$option, 1], [$other, 1]], [0 => [$this->additional($product, 5000)]]);
        $row = $order->options->firstWhere('product_option_id', $option->id);
        $this->assertEquals(5000, (float) $row->additional_options_total);

        [$difference, $successor] = $this->exchange($row, $target);
        $this->assertEquals(-3000, $difference);
        $this->assertSame(['unit_price' => 4000.0, 'additional_options_total' => 0.0], app(OrderAdjustmentService::class)->accountingUnitAmounts($successor));

        $this->assertEquals(7000, $this->returnAndCountRefunds($successor), '이 상품에서 돌아온 돈은 낸 돈과 같다');
    }

    /**
     * 차액을 돌려준 교환품의 반품·환불 행은 보조 통화도 회계 금액과 같은 금액을 보인다.
     *
     * @scenario case=exchanged_item_claim_shows_same_amount_in_every_currency
     *
     * @effects exchanged_item_claim_shows_same_amount_in_every_currency
     *
     * @return void 반환값 없음
     */
    public function test_exchanged_item_claim_rows_show_same_amount_in_every_currency(): void
    {
        [$product, $option] = $this->product(2000);
        [, $other] = $this->product(30000);
        $target = $this->scenarioExtraOption($product, 2000);
        $order = $this->order([[$option, 1], [$other, 1]], [0 => [$this->additional($product, 5000)]]);
        [, $successor] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $target);
        $this->returnAndCountRefunds($successor);

        foreach ([OrderReturnOption::class, OrderRefundOption::class] as $model) {
            $row = $model::query()->where('order_id', $order->id)->latest('id')->firstOrFail();
            $shown = (new ClaimItemResource($row->load('orderOption.order')))->resolve(Request::create('/'));

            $this->assertEquals([4000, 4000], [$shown['unit_price'], $shown['mc_unit_price']['KRW']['amount']], $model);
            $this->assertEquals([3.0, 3.0], [$shown['mc_unit_price']['USD']['amount'], $shown['mc_subtotal_amount']['USD']['amount']], $model);
        }
    }

    /**
     * 교환하면서 다른 추가옵션을 고르면 그 추가금까지 회계 금액에 들어간다.
     *
     * @scenario case=changed_additional_option_counts_in_accounting_amount
     *
     * @effects changed_additional_option_counts_in_accounting_amount
     *
     * @return void 반환값 없음
     */
    public function test_changed_additional_option_counts_in_accounting_amount(): void
    {
        [$product, $option] = $this->product(20000);
        [, $other] = $this->product(30000);
        $target = $this->scenarioExtraOption($product, -10000);
        $big = $this->additional($product, 5000);
        $small = $this->additional($product, 1000);
        $order = $this->order([[$option, 1], [$other, 1]], [0 => [$big]]);

        [$difference, $successor] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $target, item: ['custom_options' => ['selections' => [$small['additional_option_id'] => $small['value_id']]]]);
        $this->assertEquals(-14000, $difference);
        $this->assertSame(['unit_price' => 10000.0, 'additional_options_total' => 1000.0], app(OrderAdjustmentService::class)->accountingUnitAmounts($successor));
        $this->assertEquals(25000, $this->returnAndCountRefunds($successor));
    }

    /**
     * 싼 상품으로 바꿔 차액을 돌려받은 뒤 원래 값 상품으로 다시 바꾸면 그 차액을 다시 낸다.
     *
     * 그 뒤 반품하면 원 결제 65,000원과 추가결제 5,000원이 각각 낸 곳으로 돌아온다.
     *
     * @scenario case=re_exchange_charges_the_refunded_difference
     *
     * @effects re_exchange_charges_the_refunded_difference
     *
     * @return void 반환값 없음
     */
    public function test_re_exchange_to_original_price_charges_refunded_difference(): void
    {
        [$product, $option] = $this->product(70000);
        [, $other] = $this->product(100000);
        $cheaper = $this->scenarioExtraOption($product, -5000);
        $same = $this->scenarioExtraOption($product, 0);
        $otherCheaper = $this->scenarioExtraOption($product, -5000);
        $order = $this->order([[$option, 1], [$other, 1]]);

        [$first, $successor] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $cheaper);
        $this->assertEquals(-5000, $first);
        $this->assertEquals(0, $this->previewDifference($successor, $otherCheaper), '같은 값의 다른 상품은 차액이 없다');

        [$second, $last] = $this->exchange($successor, $same);
        $this->assertEquals(5000, $second);
        $this->assertEquals(-5000, $this->previewDifference($last, $otherCheaper), '다시 싼 상품으로 바꾸면 낸 차액을 돌려받는다');

        $this->assertEquals(5000 + 65000 + 5000, $this->returnAndCountRefunds($last));
    }

    /**
     * 차액을 돌려받지 않은 교환(환불 미접수·반려)이면 처음 낸 금액을 그대로 견준다.
     *
     * @scenario case=unrefunded_difference_is_not_charged
     *
     * @effects unrefunded_difference_is_not_charged
     *
     * @return void 반환값 없음
     */
    public function test_unrefunded_difference_is_not_charged_on_re_exchange(): void
    {
        [$product, $option] = $this->product(70000);
        $cheaper = $this->scenarioExtraOption($product, -5000);
        $same = $this->scenarioExtraOption($product, 0);

        [, $notFiled] = $this->exchange($this->order([[$option, 1]])->options->first(), $cheaper, settle: false);
        $this->assertEquals(0, $this->previewDifference($notFiled, $same));

        [, $withdrawn] = $this->exchange($this->order([[$option, 1]])->options->first(), $cheaper);
        $this->assertEquals(5000, $this->previewDifference($withdrawn, $same));
        OrderRefund::query()->where('order_id', $withdrawn->order_id)->update(['refund_status' => RefundStatusEnum::WITHDRAWN->value]);
        $this->assertEquals(0, $this->previewDifference($withdrawn->fresh(), $same));
    }

    /**
     * 교환품을 나눈 조각도 교환품과 같은 금액으로 센다 — 부모가 빈 조각은 원 행의 교환 기록으로 찾는다.
     *
     * @scenario case=split_piece_of_exchanged_item_keeps_accounting_amount
     *
     * @effects split_piece_of_exchanged_item_keeps_accounting_amount
     *
     * @return void 반환값 없음
     */
    public function test_split_pieces_of_exchanged_item_keep_accounting_amount(): void
    {
        [$product, $option] = $this->product(70000);
        [, $other] = $this->product(200000);
        $cheaper = $this->scenarioExtraOption($product, -5000);
        $same = $this->scenarioExtraOption($product, 0);
        $order = $this->order([[$option, 3], [$other, 1]]);
        [, $successor] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $cheaper, 3);

        $orphan = app(OrderOptionService::class)->splitOffQuantity($successor, 1);
        $this->assertNull($orphan->parent_option_id);
        $child = app(OrderOptionService::class)->changeStatusWithQuantity($successor->fresh(), OrderStatusEnum::CONFIRMED, 1)['split'];
        $this->assertSame((int) $successor->id, (int) $child->parent_option_id);

        foreach (['교환품' => $successor, '부모가 빈 조각' => $orphan, '부모가 있는 조각' => $child] as $label => $row) {
            $row = OrderOption::query()->findOrFail($row->id);
            $this->assertSame(65000.0, app(OrderAdjustmentService::class)->accountingUnitAmounts($row)['unit_price'], $label);
            $this->assertEquals(5000, $this->previewDifference($row, $same), $label);
        }

        $this->assertEquals(15000 + 65000, $this->returnAndCountRefunds(OrderOption::query()->findOrFail($orphan->id)));
    }

    /**
     * 차액을 내고 받은 교환품을 같은 값 상품으로 다시 바꿀 때 차액을 또 내지 않고, 반품하면 처음 낸 차액까지 돌아온다.
     *
     * @scenario case=paid_difference_is_not_charged_again
     *
     * @effects paid_difference_is_not_charged_again, paid_difference_survives_re_exchange
     *
     * @return void 반환값 없음
     */
    public function test_paid_difference_is_neither_charged_again_nor_lost(): void
    {
        [$product, $option] = $this->product(24000);
        [, $other] = $this->product(100000);
        $pricier = $this->scenarioExtraOption($product, 5000);
        $otherPricier = $this->scenarioExtraOption($product, 5000);
        $order = $this->order([[$option, 1], [$other, 1]]);

        [$first, $successor] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $pricier);
        $this->assertEquals(5000, $first);
        $this->assertSame(24000.0, app(OrderAdjustmentService::class)->accountingUnitAmounts($successor)['unit_price'], '원 결제에서 돌려줄 금액은 그대로다');

        [$second, $last] = $this->exchange($successor, $otherPricier);
        $this->assertEquals(0, $second, '이미 낸 차액을 또 청구하지 않는다');

        $this->assertEquals(29000, $this->returnAndCountRefunds($last), '원 결제 24,000 + 처음 낸 차액 5,000');
    }

    /**
     * 차액을 내고 받은 교환품을 재교환 없이 반품하면 종전처럼 낸 돈이 모두 돌아온다.
     *
     * @scenario case=paid_difference_survives_re_exchange
     *
     * @effects paid_difference_survives_re_exchange
     *
     * @return void 반환값 없음
     */
    public function test_return_after_paid_exchange_refunds_both_payments(): void
    {
        [$product, $option] = $this->product(24000);
        $pricier = $this->scenarioExtraOption($product, 5000);

        [, $successor] = $this->exchange($this->order([[$option, 1]])->options->first(), $pricier);

        $this->assertEquals(29000, $this->returnAndCountRefunds($successor));
    }

    /**
     * 차액을 내고 받은 교환품을 더 싼 상품으로 바꿔 일부를 돌려받은 뒤 반품해도 돌아온 합계는 낸 합계와 같다.
     *
     * @scenario case=mixed_exchange_history_refunds_exactly_what_was_paid
     *
     * @effects mixed_exchange_history_refunds_exactly_what_was_paid
     *
     * @return void 반환값 없음
     */
    public function test_mixed_exchange_history_refunds_exactly_what_was_paid(): void
    {
        [$product, $option] = $this->product(24000);
        [, $other] = $this->product(100000);
        $pricier = $this->scenarioExtraOption($product, 5000);
        $middle = $this->scenarioExtraOption($product, 2000);
        $order = $this->order([[$option, 1], [$other, 1]]);

        [, $first] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $pricier);
        [$difference, $second] = $this->exchange($first, $middle);
        $this->assertEquals(-3000, $difference);
        $this->assertSame(21000.0, app(OrderAdjustmentService::class)->accountingUnitAmounts($second)['unit_price']);

        $this->assertEquals(29000, $this->returnAndCountRefunds($second));
    }

    /**
     * 점검 명령은 돌려받은 차액이 또 환불된 반품과, 돌려받은 차액을 받지 않은 재교환을 찾는다.
     *
     * 이 판 전의 계산이 남긴 기록(처음 단가로 견준 재교환, 처음 값으로 나간 환불)을 만들어 확인한다.
     *
     * @scenario case=audit_finds_exchange_over_refund
     *
     * @effects audit_finds_exchange_over_refund
     *
     * @return void 반환값 없음
     */
    public function test_audit_finds_past_over_refund_and_uncharged_re_exchange(): void
    {
        [$product, $option] = $this->product(70000);
        [, $other] = $this->product(100000);
        $cheaper = $this->scenarioExtraOption($product, -5000);
        $same = $this->scenarioExtraOption($product, 0);
        $order = $this->order([[$option, 1], [$other, 1]]);
        [, $successor] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $cheaper);
        $this->returnAndCountRefunds($successor);

        $refund = OrderRefund::query()->where('order_id', $order->id)->where('refund_source_type', RefundSourceTypeEnum::RETURN->value)->firstOrFail();
        $refund->forceFill(['refund_amount' => 70000])->save();
        $this->assertSame([['exchange_over_refund', 5000.0]], $this->auditReasons());
        $refund->forceFill(['refund_amount' => 65000])->save();

        $second = $this->order([[$option, 1], [$other, 1]]);
        [, $middle] = $this->exchange($second->options->firstWhere('product_option_id', $option->id), $cheaper);
        [, $last] = $this->exchange($middle, $same);
        $this->assertSame([], $this->auditReasons());
        OrderExchangeOption::query()->where('new_order_option_id', $last->id)->update(['unit_price' => 70000, 'price_difference' => 0]);
        $this->assertSame([['exchange_over_refund', 5000.0]], $this->auditReasons());
    }

    /**
     * 추가옵션을 바꾼 교환품을 취소해도 오간 차액을 반영한 금액만 돌아온다 — 25,000원 내고 14,000원을 돌려받았으므로 11,000원이다.
     *
     * @scenario case=changed_additional_option_counts_in_accounting_amount
     *
     * @effects cancel_after_changed_additional_option_refunds_what_remains
     *
     * @return void 반환값 없음
     */
    public function test_cancel_after_changed_additional_option_refunds_what_remains(): void
    {
        [$product, $option] = $this->product(20000);
        [, $other] = $this->product(30000);
        $target = $this->scenarioExtraOption($product, -10000);
        $big = $this->additional($product, 5000);
        $small = $this->additional($product, 1000);
        $order = $this->order([[$option, 1], [$other, 1]], [0 => [$big]]);
        [$difference, $successor] = $this->exchange($order->options->firstWhere('product_option_id', $option->id), $target, item: ['custom_options' => ['selections' => [$small['additional_option_id'] => $small['value_id']]]]);
        $this->assertEquals(-14000, $difference);

        // 관리자가 상태를 되돌려 취소하는 경우 — 취소 가능 상태 판정은 다른 시험이 소유한다
        $successor->forceFill(['option_status' => OrderStatusEnum::PAYMENT_COMPLETE, 'delivered_at' => null])->save();
        $order->fresh()->forceFill(['order_status' => OrderStatusEnum::PAYMENT_COMPLETE])->save();
        $preview = $this->cancelScenarioLines($order, [['order_option_id' => $successor->id, 'cancel_quantity' => 1]]);

        $this->assertEquals(11000, (float) $preview->refundAmount);
        $this->assertEquals(25000, (float) $order->fresh()->total_refunded_amount);
    }
}
