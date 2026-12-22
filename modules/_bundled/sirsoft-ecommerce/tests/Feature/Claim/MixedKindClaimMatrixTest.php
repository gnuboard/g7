<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Claim;

use Modules\Sirsoft\Ecommerce\DTO\ClaimCompletionOptions;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\ClaimChargeMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\ExchangeStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ReturnStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\OrderReturn;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOptionValue;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\OrderExchangeService;
use Modules\Sirsoft\Ecommerce\Services\OrderReturnService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\ComboOracle;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\ReadsReturnRefundLink;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 상품 종류 A~E 를 모두 담은 복합 주문(골드 회원·주문쿠폰 5,000·적립금 3,000·조건부 무료배송)에서 종류마다 반품·교환을 걸고
 * 환불액·교환 차액을 **독립 계산기**({@see ComboOracle})의 기대값과 1원 단위로 대조한다.
 *
 * 축 G: 판매자 귀책 반품 1개(완료·환불신청서) · 고객 귀책 반품 1개(회수비 환불 차감) · 같은 값 교환 · 비싼 옵션 교환(+3,000) ·
 * 교환 완료 뒤 그 교환품 반품. 그리고 7쌍마다 교환+반품 복합(한 줄은 교환 완료, 다른 줄은 반품 완료)과 반품 뒤 반품. 케이스 = `G|K`.
 */
class MixedKindClaimMatrixTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;
    use BuildsSaleDiscountScenarios;
    use ComboOracle;
    use ReadsReturnRefundLink;

    /** 조합의 전부 */
    private const SET = 'ABCDE';

    /** 주문 조건 — 골드 회원, 주문쿠폰 정액 5,000(최소 30,000), 적립금 3,000, 조건부 무료(3,000/50,000) */
    private const COND = [
        'base_fee' => 3000, 'threshold' => 50000, 'remote' => 0, 'overseas' => 0,
        'order_coupon' => ['fixed', 5000, 30000, 0], 'shipping_coupon' => 0, 'points' => 3000, 'auto_fixed' => 1000, 'member' => true,
    ];

    /** 고객 귀책 반품 회수비 */
    private const RETURN_FEE = 3000;

    /**
     * 케이스 — 종류 5 × 행위 5 + 복합 5.
     *
     * @return array<string, array{0: string, 1: string, 2: string|null}> 이름 → [행위, 종류, 복합 상대]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (['return_seller', 'return_customer_deduct', 'exchange_same', 'exchange_pricier', 'exchange_then_return'] as $g) {
            foreach (str_split(self::SET) as $k) {
                $cases["{$g}|{$k}"] = [$g, $k, null];
            }
        }
        foreach (['AB', 'CD', 'EA', 'BC', 'DE', 'CA', 'DB'] as $pair) {
            $cases["exchange+return|{$pair[0]}{$pair[1]}"] = ['composite', $pair[0], $pair[1]];
            $cases["return+return|{$pair[0]}{$pair[1]}"] = ['return_twice', $pair[0], $pair[1]];
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * 복합 주문의 한 종류 줄에 반품·교환을 걸어 환불액(PG+적립금)·회수비 차감·교환 차액이 독립 계산 기대값과 같은지 확인한다.
     *
     * @scenario case=mixed_kind_claim_matches_oracle
     *
     * @effects mixed_kind_claim_matches_oracle
     *
     * @param  string  $g  행위
     * @param  string  $k  종류(반품·교환 대상 — 복합이면 교환 쪽)
     * @param  string|null  $partner  복합의 반품 쪽 종류
     * @return void 반환값 없음
     */
    public function test_mixed_kind_claim_matches_oracle(string $g, string $k, ?string $partner): void
    {
        $case = "{$g}|{$k}".($partner ?? '');
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        $spec = self::comboSpec(false);
        $cond = self::COND;
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, $cond['base_fee'], $cond['threshold']);
        $policy->countrySettings()->where('country_code', 'KR')->update(['claim_fee_mode' => 'fixed', 'return_fixed_fee' => self::RETURN_FEE, 'exchange_fixed_fee' => 6000]);
        $member = $this->scenarioMember();

        $lines = $options = $same = $pricier = $selections = [];
        $itemCoupons = [];
        $couponOf = [];
        foreach (str_split(self::SET) as $kind) {
            [$price, $adj, $add, $qty, $tax] = $spec[$kind];
            [$product, $option] = $this->scenarioProduct($price, $tax, 0, $policy);
            if ($adj > 0) {
                $option = $this->scenarioExtraOption($product, $adj);
            }
            $same[$kind] = $this->scenarioExtraOption($product, $adj);
            $pricier[$kind] = $this->scenarioExtraOption($product, $adj + 3000);
            if ($add > 0) {
                $group = ProductAdditionalOption::create(['product_id' => $product->id, 'name' => ['ko' => '포장', 'en' => 'Wrap'], 'is_required' => false, 'sort_order' => 0]);
                $value = ProductAdditionalOptionValue::create(['additional_option_id' => $group->id, 'name' => ['ko' => '선물 포장', 'en' => 'Gift'], 'price_adjustment' => $add, 'is_default' => false, 'is_active' => true, 'allow_custom_text' => false, 'sort_order' => 0]);
                $selections[$option->id] = [['additional_option_id' => $group->id, 'value_id' => $value->id]];
            }
            match ($kind) {
                'A' => TimeSaleProduct::create(['time_sale_id' => TimeSale::create(['name' => ['ko' => 'A 타임세일', 'en' => 'A sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2), 'is_visible' => true])->id, 'product_id' => $product->id, 'discount_rate' => 20]),
                'C' => $itemCoupons[$option->id] = [$couponOf['C'] = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10)->id],
                'D' => ($couponOf['D'] = $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'fixed', $cond['auto_fixed'], ['issue_method' => CouponIssueMethod::AUTO_APPLY, 'target_scope' => CouponTargetScope::PRODUCTS]))->products()->attach($product->id, ['type' => 'include']),
                'E' => GradeDiscountRule::create(['grade_id' => $this->goldGrade->id, 'name' => ['ko' => 'E 등급 할인', 'en' => 'E grade'], 'discount_type' => 'rate', 'discount_value' => 10, 'conditions' => ['targets' => ['product_ids' => [$product->id]]]]),
                default => null,
            };
            $lines[$kind] = ['option' => $option, 'qty' => $qty];
            $options[$kind] = $option;
        }
        [$type, $value, $min] = $cond['order_coupon'];
        $orderCoupon = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, $type, $value, ['min_order_amount' => $min]);
        $this->scenarioPoints($member->id, $cond['points']);

        $order = $this->placeComboOrder($lines, $selections, $member->id, $itemCoupons, $orderCoupon->id, null, $cond['points'], ['KR', '06236']);
        $qty = array_map(fn ($l) => $l['qty'], $lines);
        $full = $this->expectTotal(self::SET, $qty, $spec, $cond, true);
        $this->assertSame($full['total'], (int) round((float) $order->total_paid_amount + (float) $order->total_points_used_amount), "[{$case}] 주문 결제+적립금");
        $order = $this->moveOrderTo($order, OrderStatusEnum::DELIVERED);
        $rows = $order->options->keyBy('product_option_id');
        $deltaOf = function (string $kind) use ($qty, $spec, $cond, $full): int {
            $left = $qty;
            $left[$kind]--;

            return $full['total'] - $this->expectTotal(self::SET, $left, $spec, $cond, false, $full)['total'];
        };

        switch ($g) {
            case 'return_seller':
                $refund = $this->completeReturnRefund($order, $rows[$options[$k]->id]->id, 'defective_product');
                $this->assertSame($deltaOf($k), $refund, "[{$case}] 판매자 귀책 반품 1개 환불(PG+적립금)");
                break;
            case 'return_customer_deduct':
                $preview = app(OrderReturnService::class)->previewReturn($order, [['order_option_id' => $rows[$options[$k]->id]->id, 'quantity' => 1]], 'changed_mind', ClaimChargeMethodEnum::DEDUCT_FROM_REFUND);
                $this->assertSame(self::RETURN_FEE, (int) round((float) $preview['deducted_shipping_fee']), "[{$case}] 환불 차감 회수비");
                $adj = $preview['adjustment'];
                $this->assertSame(max(0, $deltaOf($k) - self::RETURN_FEE), (int) round($adj->refundAmount + $adj->refundPointsAmount), "[{$case}] 고객 귀책 반품 환불 = 차액 − 회수비");
                break;
            case 'exchange_same':
            case 'exchange_pricier':
                $target = $g === 'exchange_same' ? $same[$k] : $pricier[$k];
                $preview = app(OrderExchangeService::class)->previewExchange($order, [[
                    'order_option_id' => $rows[$options[$k]->id]->id, 'quantity' => 1, 'new_product_option_id' => $target->id,
                    // 추가옵션은 교환 신청에서 다시 고른다(고르지 않으면 그 값을 돌려준다 — 설계). 원래 선택을 그대로 싣는다.
                    'custom_options' => isset($selections[$options[$k]->id]) ? ['selections' => array_column($selections[$options[$k]->id], 'value_id', 'additional_option_id')] : null,
                ]], 'changed_mind', ClaimChargeMethodEnum::DEDUCT_FROM_REFUND);
                $this->assertSame($g === 'exchange_same' ? 0 : $this->exchangeDiff($k, $spec), (int) round((float) $preview['price_difference']), "[{$case}] 교환 차액 = 원래 줄 규칙을 새 옵션에 적용한 순차액");
                break;
            case 'exchange_then_return':
                $successor = $this->completeSamePriceExchange($order, $rows[$options[$k]->id]->id, $same[$k]);
                $refund = $this->completeReturnRefund($order->fresh(['options', 'shippings', 'payment']), $successor, 'defective_product');
                $this->assertSame($deltaOf($k), $refund, "[{$case}] 교환품 반품 환불 = 원래 줄 1개 값");
                break;
            case 'return_twice':
                // 앞 반품을 끝낸 뒤 다른 줄을 반품 — 앞 줄이 빠진 주문 기준(쿠폰 최소금액·무료배송 문턱)으로 그 줄 값을 돌려준다.
                $this->completeReturnRefund($order, $rows[$options[$k]->id]->id, 'defective_product');
                $order = $order->fresh(['options', 'shippings', 'payment']);
                $left = $qty;
                $left[$k]--;
                $afterFirst = $this->expectTotal(self::SET, $left, $spec, $cond, false, $full);
                $left[$partner]--;
                $expected = $afterFirst['total'] - $this->expectTotal(self::SET, $left, $spec, $cond, false, $afterFirst)['total'];
                $preview = app(OrderReturnService::class)->previewReturn($order, [['order_option_id' => $rows[$options[$partner]->id]->id, 'quantity' => 1]], 'defective_product', null);
                $adj = $preview['adjustment'];
                $this->assertSame($expected, (int) round($adj->refundAmount + $adj->refundPointsAmount), "[{$case}] 앞 반품 뒤 다른 줄 반품 미리보기");
                $refund = $this->completeReturnRefund($order, $rows[$options[$partner]->id]->id, 'defective_product');
                $this->assertSame($expected, $refund, "[{$case}] 앞 반품 뒤 다른 줄 반품 환불");
                break;
            case 'composite':
                $this->completeSamePriceExchange($order, $rows[$options[$k]->id]->id, $same[$k]);
                $refund = $this->completeReturnRefund($order->fresh(['options', 'shippings', 'payment']), $rows[$options[$partner]->id]->id, 'defective_product');
                $this->assertSame($deltaOf($partner), $refund, "[{$case}] 교환 완료 뒤 다른 줄 반품 환불");
                // 교환한 줄의 쿠폰은 교환품이 그대로 쓰고 있다 — 다른 줄 반품이 그 쿠폰을 돌려주면 안 된다(INV-7)
                if (in_array($k, ['C', 'D'], true)) {
                    $issue = $k === 'C'
                        ? CouponIssue::find($couponOf['C'])
                        : CouponIssue::query()->where('coupon_id', $couponOf['D']->id)->latest('id')->first();
                    $this->assertSame('used', $issue?->status?->value, "[{$case}] 교환품의 쿠폰은 사용 중 그대로");
                }
                break;
        }
    }

    /**
     * 앞 반품이 끝난 뒤의 반품 미리보기는 그 줄이 빠진 주문 기준이어야 한다 — 주문쿠폰 최소금액이 앞 반품으로 이미 깨진
     * 주문(A 타임세일 18,400 + E 등급할인 27,900, 주문쿠폰 5,000 최소 30,000, 적립금 2,000)에서 A 반품 완료 뒤 E 반품은 남은 돈
     * 전부(30,900 = PG 28,900 + 적립금 2,000)다. 끝난 반품 줄을 잔여로 세면 쿠폰이 아직 걸린 것으로 보고 22,900 을 보여 준다.
     *
     * @scenario case=mixed_kind_claim_matches_oracle
     *
     * @effects mixed_kind_claim_matches_oracle
     *
     * @return void 반환값 없음
     */
    public function test_return_preview_after_completed_return_uses_order_without_returned_line(): void
    {
        $this->bootSaleScenario();
        $this->seedClaimReasons();
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 50000);
        $member = $this->scenarioMember();
        [$a, $aOption] = $this->scenarioProduct(23000, 'taxable', 0, $policy);
        TimeSaleProduct::create(['time_sale_id' => TimeSale::create(['name' => ['ko' => 'A 타임세일', 'en' => 'A sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2), 'is_visible' => true])->id, 'product_id' => $a->id, 'discount_rate' => 20]);
        [$e, $eOption] = $this->scenarioProduct(31000, 'taxable', 0, $policy);
        GradeDiscountRule::create(['grade_id' => $this->goldGrade->id, 'name' => ['ko' => 'E 등급 할인', 'en' => 'E grade'], 'discount_type' => 'rate', 'discount_value' => 10, 'conditions' => ['targets' => ['product_ids' => [$e->id]]]]);
        $orderCoupon = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5000, ['min_order_amount' => 30000]);
        $this->scenarioPoints($member->id, 2000);

        $order = $this->placeComboOrder(['A' => ['option' => $aOption, 'qty' => 1], 'E' => ['option' => $eOption, 'qty' => 1]], [], $member->id, [], $orderCoupon->id, null, 2000, ['KR', '06236']);
        $this->assertSame(44300, (int) round((float) $order->total_paid_amount + (float) $order->total_points_used_amount), '주문 결제+적립금 = 18,400 + 27,900 − 5,000 + 3,000');
        $order = $this->moveOrderTo($order, OrderStatusEnum::DELIVERED);
        $rows = $order->options->keyBy('product_option_id');

        $this->assertSame(13400, $this->completeReturnRefund($order, $rows[$aOption->id]->id, 'defective_product'), 'A 반품 = 44,300 − 30,900');
        $order = $order->fresh(['options', 'shippings', 'payment']);

        $adj = app(OrderReturnService::class)->previewReturn($order, [['order_option_id' => $rows[$eOption->id]->id, 'quantity' => 1]], 'defective_product', null)['adjustment'];
        // 앞 환불신청서는 아직 실행 전이라(환불 누계 0) PG·적립금 나눔은 실행 순서에 따른다 — 합계로 잰다.
        $this->assertSame(30900, (int) round($adj->refundAmount + $adj->refundPointsAmount), 'A 반품 뒤 E 반품 미리보기 = 남은 결제 전부(PG 28,900 + 적립금 2,000)');
        $this->assertSame(30900, $this->completeReturnRefund($order, $rows[$eOption->id]->id, 'defective_product'), 'A 반품 뒤 E 반품 환불');
    }

    /**
     * 비싼 옵션(+3,000) 교환 차액 기대값 — 원래 줄의 판매가 할인 규칙(타임세일 20%·등급 10%)을 1개 단가에 다시 적용한 차.
     *
     * @param  string  $k  종류
     * @param  array<string, array{0: int, 1: int, 2: int, 3: int, 4: string}>  $spec  명세
     * @return int 차액
     */
    private function exchangeDiff(string $k, array $spec): int
    {
        $old = $spec[$k][0] + $spec[$k][1];
        $new = $old + 3000;
        $rate = match ($k) {
            'A' => 20,
            'E' => 10,
            default => 0,
        };

        return ($new - intdiv($new * $rate, 100)) - ($old - intdiv($old * $rate, 100));
    }

    /**
     * 반품 1개를 접수해 완료까지 보내고 환불신청서의 환불액(PG+적립금)을 돌려준다.
     *
     * @param  Order  $order  주문
     * @param  int  $orderOptionId  주문상품 ID
     * @param  string  $reason  사유 코드
     * @return int 환불액
     */
    private function completeReturnRefund(Order $order, int $orderOptionId, string $reason): int
    {
        $service = app(OrderReturnService::class);
        $return = $service->requestReturn($order, ['items' => [['order_option_id' => $orderOptionId, 'quantity' => 1]], 'reason_code' => $reason]);
        foreach ([ReturnStatusEnum::APPROVED, ReturnStatusEnum::COLLECTION_READY, ReturnStatusEnum::COLLECTING, ReturnStatusEnum::COLLECTED] as $step) {
            $return = $service->transition($return, $step, $this->claimTrackingFor($step));
        }
        $return->load('returnOptions');
        $ids = $return->returnOptions->pluck('id')->all();
        $done = $service->completeReturn($return, $ids, new ClaimCompletionOptions(restoreStockByItem: array_fill_keys($ids, true), createRefundRequest: true));
        $refund = OrderRefund::findOrFail($this->returnRefundId($done instanceof OrderReturn ? $done : $return));

        return (int) round((float) $refund->refund_amount + (float) $refund->refund_points_amount);
    }

    /**
     * 같은 값 옵션으로 1개 교환을 접수해 완료까지 보내고 교환품(후속 주문상품) ID 를 돌려준다.
     *
     * @param  Order  $order  주문
     * @param  int  $orderOptionId  주문상품 ID
     * @param  ProductOption  $target  새 옵션
     * @return int 교환품 주문상품 ID
     */
    private function completeSamePriceExchange(Order $order, int $orderOptionId, ProductOption $target): int
    {
        $service = app(OrderExchangeService::class);
        $exchange = $service->requestExchange($order, [
            'items' => [['order_option_id' => $orderOptionId, 'quantity' => 1, 'new_product_option_id' => $target->id]],
            'reason_code' => 'defective_product',
            'charge_method' => ClaimChargeMethodEnum::DEDUCT_FROM_REFUND,
        ]);
        foreach ([ExchangeStatusEnum::APPROVED, ExchangeStatusEnum::COLLECTION_READY, ExchangeStatusEnum::COLLECTING, ExchangeStatusEnum::COLLECTED,
            ExchangeStatusEnum::REDELIVERY_READY, ExchangeStatusEnum::REDELIVERING, ExchangeStatusEnum::REDELIVERED] as $step) {
            $exchange = $service->transition($exchange, $step, $this->claimTrackingFor($step));
        }
        $service->completeExchange($exchange->fresh(['exchangeOptions']), [], new ClaimCompletionOptions(restoreStockByItem: [], createRefundRequest: false));

        return (int) $exchange->fresh(['exchangeOptions'])->exchangeOptions->first()->new_order_option_id;
    }
}
