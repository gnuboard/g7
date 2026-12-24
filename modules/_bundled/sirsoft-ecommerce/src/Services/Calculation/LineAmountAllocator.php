<?php

namespace Modules\Sirsoft\Ecommerce\Services\Calculation;

use Modules\Sirsoft\Ecommerce\DTO\AppliedShippingPolicy;
use Modules\Sirsoft\Ecommerce\DTO\ItemCalculation;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\MileageRounding;

/**
 * 계산 결과의 옵션 합계를 줄 몫으로 나눕니다.
 *
 * 계산 엔진은 같은 상품옵션의 줄을 옵션 하나로 합쳐 계산하고, 결과 줄마다 그 **옵션 합계**를 똑같이 싣는다(환불 재계산이 이
 * 계약에 기댄다). 저장·표시하는 쪽이 그대로 쓰면 줄이 둘일 때 금액이 두 배가 된다. 나누는 기준은 줄 소계((단가 + 추가옵션) ×
 * 수량) 비중이고 끝수는 마지막 줄이 받아 합이 정확하다. 주문 생성, 주문서 표시, 환불 재계산이 함께 쓴다.
 *
 * @since 1.5.0
 */
final class LineAmountAllocator
{
    /** 줄로 나누는 금액 (ItemCalculation 속성) — 적립은 적립 절사 기준을 따로 쓴다 */
    public const AMOUNT_FIELDS = [
        'subtotal', 'productCouponDiscountAmount', 'codeDiscountAmount', 'orderCouponDiscountShare', 'pointsUsedShare',
        'pointsEarning', 'taxableAmount', 'taxFreeAmount', 'finalAmount', 'timesaleDiscountAmount', 'exhibitionDiscountAmount',
        'gradeDiscountAmount', 'saleDiscountAmount', 'zeroRatedAmount',
    ];

    /**
     * 계산 결과를 줄 순서 그대로 줄 몫으로 바꿔 돌려줍니다 — 옵션에 줄이 하나면 결과 항목 그대로다.
     *
     * 쿠폰 적용 기록(appliedPromotions)은 어느 쿠폰이 이 옵션에 걸렸는지의 기록이라 나누지 않는다 — 줄에 보일 쿠폰별 금액은
     * {@see self::couponShares()} 가 만든다. 다통화 값은 옵션 합계의 변환이라 비운다 — 쓰는 쪽이 줄 몫으로 다시 바꾼다.
     *
     * @param  OrderCalculationResult  $result  계산 결과
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @param  array{unit: string, method: string}|null  $rounding  적립 절사 기준
     * @return array<int, ItemCalculation> 줄 순서의 줄 몫
     */
    public static function forResult(OrderCalculationResult $result, BaseMoney $money, ?array $rounding = null): array
    {
        $lines = array_values($result->items);
        $groups = [];
        foreach ($lines as $i => $item) {
            $groups[$item->productOptionId][] = $i;
        }

        foreach ($groups as $indexes) {
            if (count($indexes) === 1) {
                continue;
            }
            $group = array_map(fn (int $i) => $lines[$i], $indexes);
            $weights = array_map(self::weightOf(...), $group);
            $key = $group[0];

            $split = [];
            foreach (self::AMOUNT_FIELDS as $field) {
                $split[$field] = self::splitByWeight($key->{$field}, $weights, $money, $field === 'pointsEarning' ? ($rounding ?? MileageRounding::normalize(null)) : null);
            }
            $records = self::splitRecords($key, $weights, $money, $rounding);
            $shippings = self::splitShipping($key->appliedShippingPolicy, $weights, $money);

            foreach ($indexes as $n => $i) {
                $line = self::itemWithAmounts($group[$n], array_map(fn (array $shares) => $shares[$n], $split));
                $line->saleDiscounts = $records[$n]['sale_discounts'];
                if ($records[$n]['grade_earn_bonus'] !== null) {
                    $line->metadata['grade_earn_bonus'] = $records[$n]['grade_earn_bonus'];
                }
                $line->appliedShippingPolicy = $shippings[$n];
                $line->multiCurrency = null;
                $lines[$i] = $line;
            }
        }

        return $lines;
    }

    /**
     * 줄 소계 비중을 구합니다.
     *
     * @param  ItemCalculation  $item  결과 줄
     * @return int|float 비중
     */
    public static function weightOf(ItemCalculation $item): int|float
    {
        return max(0, ($item->unitPrice + $item->additionalOptionsTotal) * $item->quantity);
    }

    /**
     * 합계를 비중으로 나눕니다(기준 통화 최소 단위) — 마지막 몫이 나머지를 받아 합이 정확합니다.
     *
     * 비중 합이 0 이면 균등하게 나눈다. 적립액은 분할(applySplitAmounts)과 같은 절사 기준을 쓴다.
     *
     * @param  int|float  $total  나눌 합계
     * @param  array<int, int|float>  $weights  라인별 비중
     * @param  BaseMoney  $money  주문의 기준 통화 자릿수
     * @param  array|null  $rounding  적립 절사 기준 (적립액일 때만)
     * @return array<int, int|float> 라인별 몫
     */
    public static function splitByWeight(int|float $total, array $weights, BaseMoney $money, ?array $rounding = null): array
    {
        $count = count($weights);
        if ($count <= 1) {
            return [$total];
        }

        $sum = array_sum($weights);
        $allocated = 0;
        $shares = [];
        foreach (array_values($weights) as $idx => $weight) {
            if ($idx === $count - 1) {
                $shares[] = $money->of($total - $allocated);
                break;
            }
            $raw = $sum > 0 ? $total * $weight / $sum : $total / $count;
            $share = $rounding !== null ? MileageRounding::apply($raw, $rounding) : $money->floor($raw);
            $shares[] = $share;
            $allocated += $share;
        }

        return $shares;
    }

    /**
     * 한 줄에 걸린 쿠폰마다 그 줄이 받은 할인액을 구합니다 (화면의 쿠폰 이름 옆 금액).
     *
     * 쿠폰 적용 기록의 금액은 옵션 합계라 같은 옵션이 여러 줄이면 줄마다 같은 총액이 보인다. 줄에 저장된 할인액을 쿠폰
     * 기록의 비중으로 나누므로 쿠폰별 금액의 합이 그 줄의 쿠폰 할인액과 같다. 배송비 쿠폰은 줄 할인액이 없어 기록 그대로 둔다.
     *
     * @param  array<int, array<string, mixed>>  $coupons  줄의 쿠폰 적용 기록 (CouponApplication 배열 표현)
     * @param  int|float  $productDiscount  줄의 상품 쿠폰 할인액
     * @param  int|float  $orderDiscount  줄의 주문 쿠폰 할인액
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @return array<int, array{coupon_issue_id: int, name: string, target_type: string, discount_amount: int|float}> 쿠폰별 줄 몫 (몫이 0 인 쿠폰은 뺀다)
     */
    public static function couponShares(array $coupons, int|float $productDiscount, int|float $orderDiscount, BaseMoney $money): array
    {
        $coupons = array_values(array_filter($coupons, is_array(...)));
        $lineTotals = ['product_amount' => $productDiscount, 'order_amount' => $orderDiscount];
        $amounts = array_map(fn (array $coupon) => BaseMoney::tidy($coupon['total_discount'] ?? 0), $coupons);

        foreach ($lineTotals as $target => $total) {
            $weights = array_filter($amounts, fn (int $i) => ($coupons[$i]['target_type'] ?? '') === $target, ARRAY_FILTER_USE_KEY);
            if ($weights !== []) {
                $amounts = array_replace($amounts, array_combine(array_keys($weights), self::splitByWeight($money->of($total), array_values($weights), $money)));
            }
        }

        $shares = [];
        foreach ($coupons as $i => $coupon) {
            if ($amounts[$i] > 0) {
                $shares[] = [
                    'coupon_issue_id' => (int) ($coupon['coupon_issue_id'] ?? 0),
                    'name' => (string) ($coupon['name'] ?? ''),
                    'target_type' => (string) ($coupon['target_type'] ?? ''),
                    'discount_amount' => $amounts[$i],
                ];
            }
        }

        return $shares;
    }

    /**
     * 배분된 금액으로 바꾼 결과 아이템 사본을 만듭니다.
     *
     * @param  ItemCalculation  $item  결과 아이템
     * @param  array<string, int|float>  $amounts  행 몫
     * @return ItemCalculation 금액을 바꾼 사본
     */
    public static function itemWithAmounts(ItemCalculation $item, array $amounts): ItemCalculation
    {
        $copy = clone $item;
        foreach (self::AMOUNT_FIELDS as $field) {
            $copy->{$field} = $amounts[$field];
        }

        return $copy;
    }

    /**
     * 적용 기록에 적힌 금액(판매가 할인 줄, 등급 추가 적립)을 나눕니다 — 규칙 칸은 그대로 둔다.
     *
     * @param  ItemCalculation  $item  옵션 합계를 든 결과 항목
     * @param  array<int, int|float>  $weights  라인별 비중
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @param  array|null  $rounding  적립 절사 기준
     * @return array<int, array{sale_discounts: array<int, array<string, mixed>>, grade_earn_bonus: array<string, mixed>|null}> 라인별 기록
     */
    public static function splitRecords(ItemCalculation $item, array $weights, BaseMoney $money, ?array $rounding = null): array
    {
        $bonus = $item->metadata['grade_earn_bonus'] ?? null;
        $lines = array_fill(0, count($weights), ['sale_discounts' => [], 'grade_earn_bonus' => $bonus]);

        foreach ($item->saleDiscounts as $entry) {
            foreach (self::splitByWeight($entry['amount'] ?? 0, $weights, $money) as $n => $share) {
                $lines[$n]['sale_discounts'][] = ['amount' => $share] + $entry;
            }
        }
        if (is_array($bonus) && isset($bonus['amount'])) {
            foreach (self::splitByWeight($bonus['amount'], $weights, $money, $rounding ?? MileageRounding::normalize(null)) as $n => $share) {
                $lines[$n]['grade_earn_bonus'] = array_replace($bonus, ['amount' => $share]);
            }
        }

        return $lines;
    }

    /**
     * 옵션의 배송비를 줄로 나눕니다.
     *
     * @param  AppliedShippingPolicy|null  $policy  옵션에 적용된 배송정책
     * @param  array<int, int|float>  $weights  라인별 비중
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @return array<int, AppliedShippingPolicy|null> 라인별 배송정책 (정책이 없으면 null)
     */
    private static function splitShipping(?AppliedShippingPolicy $policy, array $weights, BaseMoney $money): array
    {
        if ($policy === null) {
            return array_fill(0, count($weights), null);
        }

        $split = [];
        foreach (['shippingAmount', 'extraShippingAmount', 'totalShippingAmount', 'shippingDiscountAmount'] as $field) {
            $split[$field] = self::splitByWeight($policy->{$field}, $weights, $money);
        }
        $matches = BaseMoney::tidy($policy->totalShippingAmount) == $policy->calculateTotalShipping();

        $lines = [];
        foreach (array_keys($weights) as $n) {
            $line = clone $policy;
            foreach ($split as $field => $shares) {
                $line->{$field} = $shares[$n];
            }
            if ($matches) {
                // 기본·추가 배송비를 따로 나누면 끝수가 어긋날 수 있어 합계는 두 몫의 합으로 맞춘다
                $line->totalShippingAmount = $line->calculateTotalShipping();
            }
            $lines[] = $line;
        }

        return $lines;
    }
}
