<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Concerns;

use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;

/**
 * 복합 주문(상품 종류 A~E) 시험의 독립 기대값 계산기.
 *
 * 계획서 4-0·4-D-3·4-H-6 규칙을 정수(최소 단위) 산수로 옮긴 것이다 — 계산기·조정 서비스를 부르지 않는다.
 * 주문 생성은 {@see self::placeComboOrder()} (추가옵션 선택을 실은 실제 주문 생성 경로, `BuildsSaleDiscountScenarios::scenarioCalc()` 필요).
 * A 타임세일 20% · B 일반(추가옵션) · C 상품쿠폰 10%(회원) · D 자동 적용 상품쿠폰 1개당 정액 · E 등급 상시할인 10%(회원).
 */
trait ComboOracle
{
    /** 상품 종류별 [판매가, 옵션 조정, 추가옵션, 수량, 과세] — 원화(최소 단위) */
    private const COMBO_KRW_SPEC = [
        'A' => [23000, 2000, 0, 2, 'taxable'],
        'B' => [17500, 0, 1500, 2, 'tax_free'],
        'C' => [12900, 0, 0, 3, 'taxable'],
        'D' => [9900, 0, 0, 2, 'taxable'],
        'E' => [31000, 0, 0, 1, 'taxable'],
    ];

    /** 달러 기준 상점 — 센트(최소 단위) */
    private const COMBO_USD_SPEC = [
        'A' => [2345, 210, 0, 2, 'taxable'],
        'B' => [1755, 0, 125, 2, 'tax_free'],
        'C' => [1299, 0, 0, 3, 'taxable'],
        'D' => [995, 0, 0, 2, 'taxable'],
        'E' => [3107, 0, 0, 1, 'taxable'],
    ];

    /**
     * 상품 종류별 명세 [판매가, 옵션 조정, 추가옵션, 수량, 과세] — 최소 단위.
     *
     * @param  bool  $dollar  달러 기준 상점(센트)
     * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: string}> 명세
     */
    public static function comboSpec(bool $dollar): array
    {
        return $dollar ? self::COMBO_USD_SPEC : self::COMBO_KRW_SPEC;
    }

    /**
     * 남은 수량으로 주문의 기대 결제총액(결제 + 적립금)을 계산한다 — 서비스를 부르지 않는 정수 산수.
     *
     * 생성 때(`$create`)는 쿠폰 최소금액을 그대로 판정하고, 재계산 때는 주문 당시 적용된 쿠폰만 남은 줄로 다시 판정한다
     * (생성 때 적용되지 않은 쿠폰은 재계산에도 없다). 자동 적용 쿠폰·판매가 할인은 주문 당시 규칙 그대로 남은 수량에 건다.
     *
     * @param  string  $set  상품 종류 조합
     * @param  array<string, int>  $qty  종류 → 남은 수량
     * @param  array<string, array{0: int, 1: int, 2: int, 3: int, 4: string}>  $spec  상품 명세(최소 단위)
     * @param  array<string, mixed>  $cond  주문 조건
     * @param  bool  $create  주문 생성 판정
     * @param  array<string, mixed>|null  $origin  주문 생성 때 결과(쿠폰 적용 여부)
     * @return array{total: int, shipping: int, sale: int, order_coupon: int, after: int} 기대값(최소 단위)
     */
    protected function expectTotal(string $set, array $qty, array $spec, array $cond, bool $create, ?array $origin = null): array
    {
        $after = 0;
        $sale = 0;
        foreach (str_split($set) as $k) {
            $q = $qty[$k] ?? 0;
            if ($q <= 0) {
                continue;
            }
            [$price, $adj, $add] = $spec[$k];
            $base = ($price + $adj) * $q;
            $subtotal = ($price + $adj + $add) * $q;
            $lineSale = match ($k) {
                'A' => intdiv($base * 20, 100),
                'E' => $cond['member'] ? intdiv($base * 10, 100) : 0,
                default => 0,
            };
            $afterSale = $subtotal - $lineSale;
            $coupon = match ($k) {
                'C' => $cond['member'] ? intdiv($afterSale * 10, 100) : 0,
                'D' => min($cond['auto_fixed'] * $q, $afterSale),
                default => 0,
            };
            $sale += $lineSale;
            $after += $afterSale - $coupon;
        }
        if ($after === 0) {
            return ['total' => 0, 'shipping' => 0, 'sale' => 0, 'order_coupon' => 0, 'after' => 0];
        }

        $shipping = $cond['overseas'] > 0 ? $cond['overseas'] : ($after >= $cond['threshold'] ? 0 : $cond['base_fee']) + $cond['remote'];
        $shippingCoupon = $cond['member'] && $cond['shipping_coupon'] > 0 ? min($cond['shipping_coupon'], $shipping) : 0;

        $orderCoupon = 0;
        $applies = $create || ($origin['order_coupon_applied'] ?? false);
        if ($cond['member'] && $cond['order_coupon'] !== null && $applies) {
            [$type, $value, $min, $max] = $cond['order_coupon'];
            if ($after >= $min) {
                $orderCoupon = $type === 'fixed' ? $value : intdiv($after * $value, 100);
                if ($max > 0) {
                    $orderCoupon = min($orderCoupon, $max);
                }
                $orderCoupon = min($orderCoupon, $after);
            }
        }

        return [
            'total' => max(0, $after - $orderCoupon + $shipping - $shippingCoupon),
            'shipping' => $shipping,
            'sale' => $sale,
            'order_coupon' => $orderCoupon,
            'after' => $after,
            'order_coupon_applied' => $create ? $orderCoupon > 0 : ($origin['order_coupon_applied'] ?? false),
        ];
    }

    /**
     * 추가옵션 선택을 실은 임시 주문으로 실제 주문 생성 경로를 돌리고 무통장 결제 완료까지 진행한다.
     *
     * @param  array<string, array{option: ProductOption, qty: int}>  $lines  종류 → 줄
     * @param  array<int, array<int, array<string, int>>>  $selections  옵션 ID → 추가옵션 선택
     * @param  int|null  $userId  회원
     * @param  array<int, array<int, int>>  $itemCoupons  상품쿠폰
     * @param  int|null  $orderCouponId  주문쿠폰 발급 ID
     * @param  int|null  $shippingCouponId  배송비쿠폰 발급 ID
     * @param  int  $points  적립금
     * @param  array{0: string, 1: string}  $address  [국가, 우편번호]
     * @return Order 주문
     */
    protected function placeComboOrder(array $lines, array $selections, ?int $userId, array $itemCoupons, ?int $orderCouponId, ?int $shippingCouponId, int $points, array $address): Order
    {
        $items = [];
        foreach ($lines as $line) {
            $items[] = array_filter([
                'product_id' => $line['option']->product_id,
                'product_option_id' => $line['option']->id,
                'quantity' => $line['qty'],
                'additional_option_selections' => $selections[$line['option']->id] ?? null,
            ], fn ($v) => $v !== null);
        }
        $input = new CalculationInput(
            items: array_map(fn ($i) => CalculationItem::fromArray($i), $items),
            couponIssueIds: array_values(array_filter([$orderCouponId, $shippingCouponId])),
            itemCoupons: $itemCoupons,
            usePoints: $points,
            shippingAddress: new ShippingAddress(countryCode: $address[0], zipcode: $address[1]),
            userId: $userId,
            paymentMethod: 'dbank',
            saleDiscountContext: ['mode' => 'order'],
        );
        $preview = $this->scenarioCalc($input);
        $temp = TempOrder::create([
            'user_id' => $userId,
            'cart_key' => $userId === null ? 'ck_'.uniqid() : null,
            'items' => $items,
            'calculation_input' => [
                'promotions' => ['item_coupons' => $itemCoupons, 'order_coupon_issue_id' => $orderCouponId, 'shipping_coupon_issue_id' => $shippingCouponId],
                'use_points' => $points,
                'shipping_address' => ['country_code' => $address[0], 'zipcode' => $address[1]],
                'payment_method' => 'dbank',
                'auto_coupon_opt_outs' => [],
            ],
            'calculation_result' => $preview->toArray(),
            'expires_at' => now()->addMinutes(30),
        ]);
        $processing = app(OrderProcessingService::class);
        $order = $processing->createFromTempOrder(
            $temp,
            ['name' => '주문자', 'phone' => '010-1111-2222', 'email' => 'combo'.uniqid().'@example.com'],
            ['recipient_name' => '수령인', 'recipient_phone' => '010-1111-2222', 'zipcode' => $address[1], 'address' => '주소', 'address_detail' => '1', 'country_code' => $address[0]],
            'dbank',
            (float) $preview->summary->finalAmount,
            null,
            '입금자',
        );
        if ((float) $order->total_due_amount > 0) {
            $order = $order->fresh();
            $charge = app(CurrencyConversionService::class)->resolveSnapshotPaymentCharge((float) $order->total_due_amount, $order->currency_snapshot ?? []);
            $order = $processing->completePayment($order, ['transaction_id' => 'tx_'.uniqid()], (int) $charge['minor_unit_amount']);
        }

        return $order->fresh(['options', 'shippings', 'payment']);
    }
}
