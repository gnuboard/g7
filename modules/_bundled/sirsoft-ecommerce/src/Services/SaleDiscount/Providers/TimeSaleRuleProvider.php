<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount\Providers;

use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Contracts\SaleDiscountRuleProvider;
use Modules\Sirsoft\Ecommerce\Enums\DiscountUsageKind;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\DiscountUsageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;

/**
 * 타임세일 규칙 공급자.
 *
 * 공개 + 진행 중(시작 ≤ 지금 < 끝) 세일의 상품 줄. 줄 방식(없으면 세일 방식 — 세일가·정율·1개당 정액)이 정한 칸이 기본 할인이고, 상품 줄의
 * 최대 할인액은 그 상품이 주문 한 건에서 받는 이 세일 할인의 상한이다. 등급별 추가 할인(줄마다 율 또는 1개당 정액)은 기본
 * 할인 뒤 금액에 얹고, 등급 줄의 최대 할인액은 주문 한 건에서 받는 추가 할인 합계의 상한이다(4-F-2). 비회원 구매를 막은 세일은 비회원에게 없다. 한정 수량이 소진되면 소진 동작과
 * 상관없이 그 상품의 세일가 후보에서 빠져 원래 가격이 된다(S14 — 소진 판정은 원장 활성 사용량).
 */
class TimeSaleRuleProvider implements SaleDiscountRuleProvider
{
    /**
     * @param  DiscountConditionEvaluator  $evaluator  조건 평가기
     * @param  SaleDiscountSourceRepositoryInterface  $sources  판매가 할인 원천 저장소
     */
    public function __construct(
        protected DiscountConditionEvaluator $evaluator,
        protected SaleDiscountSourceRepositoryInterface $sources,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function kind(): string
    {
        return 'timesale';
    }

    /**
     * {@inheritDoc}
     */
    public function candidatesFor(array $productIds, DiscountContext $context): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = $this->sources->ongoingTimeSaleRows($productIds, $context->now);
        if ($rows->isEmpty()) {
            return [];
        }

        $facts = $this->evaluator->loadFacts($rows->pluck('product_id')->all(), $context->reads);
        $soldOut = $this->soldOutProducts($rows);
        $candidates = [];
        foreach ($rows as $row) {
            /** @var TimeSale $sale */
            $sale = $row->timeSale;
            if ($sale === null || ($context->userId === null && ! $sale->allow_guest)) {
                continue;
            }
            $conditions = is_array($sale->conditions) ? $sale->conditions : null;
            if (! $this->evaluator->matchesProduct($conditions, $facts[(int) $row->product_id] ?? ['product_id' => (int) $row->product_id])
                || ! $this->evaluator->matchesTime($conditions, $context->now)
                || ! $this->evaluator->matchesContext($conditions, $context)) {
                continue;
            }
            // 한정 수량 소진 — 소진 동작이 「세일 종료」든 「원래 가격으로 판매」든 세일가 후보에서 빠진다.
            // 그래야 원래 가격으로 주문할 수 있다(남은 수량 0 인 후보가 남으면 주문 생성 원장 재확인이 422 를 낸다, S14).
            if (isset($soldOut[$sale->id.':'.$row->product_id])) {
                continue;
            }

            // 줄 방식이 우선, 비면 세일 방식
            $lineType = $row->effectiveDiscountType($sale->discount_type);
            [$basis, $value] = $this->baseDiscountOf($lineType, $row);
            if ($basis === null) {
                continue;
            }
            $gradeExtra = $sale->gradeExtraFor($context->gradeId());
            $extraFixed = $gradeExtra !== null && $gradeExtra['discount_type'] === 'fixed';

            $candidates[(int) $row->product_id][] = new SaleDiscountRule(
                kind: 'timesale',
                ruleId: (int) $sale->id,
                name: (array) $sale->name,
                basis: $basis,
                value: $value,
                gradeId: $gradeExtra !== null ? $context->gradeId() : null,
                gradeExtraRate: $gradeExtra !== null && ! $extraFixed ? $gradeExtra['value'] : 0.0,
                exclusive: (bool) $sale->exclusive,
                couponBlocked: (bool) $sale->coupon_blocked,
                rounding: is_array($sale->rounding) ? $sale->rounding : null,
                conditions: $conditions,
                maxDiscountPerOrder: isset($conditions['max_discount_per_order']) ? (float) $conditions['max_discount_per_order'] : null,
                maxDiscountPerMemberMonth: isset($conditions['max_discount_per_member_month']) ? (float) $conditions['max_discount_per_member_month'] : null,
                source: [
                    'kind' => 'timesale',
                    'rule_id' => (int) $sale->id,
                    'name' => (array) $sale->name,
                    'time_sale_id' => (int) $sale->id,
                    'discount_type' => $basis,
                    'sale_discount_type' => $sale->discount_type,
                    'grade_rates' => $sale->grade_rates,
                    'conditions' => $conditions,
                    'exclusive' => (bool) $sale->exclusive,
                    'coupon_blocked' => (bool) $sale->coupon_blocked,
                    'sold_out_action' => $sale->sold_out_action,
                    'quota_mode' => $sale->quota_mode,
                    'per_user_limit' => $sale->per_user_limit,
                    'rounding' => $sale->rounding,
                    'max_discount_per_order' => $conditions['max_discount_per_order'] ?? null,
                    'ends_at' => $sale->ends_at?->toIso8601String(),
                ],
                extra: [
                    'time_sale_product_id' => (int) $row->id,
                    // 주문 줄 스냅샷에 남는 줄 방식(price·rate·fixed) — 같은 세일 안에서도 상품마다 다르다
                    'line_discount_type' => $lineType,
                    'quota' => $sale->quota_mode === 'limited' ? $row->quota : null,
                    'per_user_limit' => $sale->per_user_limit,
                    'ends_at' => $sale->ends_at?->toIso8601String(),
                    'badge_text' => $sale->badge_text,
                ],
                maxDiscountPerProduct: $row->max_discount_amount !== null && (float) $row->max_discount_amount > 0 ? (float) $row->max_discount_amount : null,
                gradeExtraBasis: $extraFixed ? SaleDiscountRule::BASIS_FIXED : SaleDiscountRule::BASIS_RATE,
                gradeExtraAmount: $extraFixed ? $gradeExtra['value'] : 0.0,
                gradeExtraMax: $gradeExtra['max_discount_amount'] ?? null,
            );
        }

        return $candidates;
    }

    /**
     * 상품 줄의 기본 할인(줄 방식별)을 읽습니다 — 세일가(price)·정율(rate)·1개당 정액(fixed, 정액 할인 추가).
     *
     * @param  string|null  $saleType  줄 방식 (줄 방식이 없으면 세일 방식 — price·rate·fixed)
     * @param  TimeSaleProduct  $row  세일 상품 줄
     * @return array{0: string|null, 1: float} [기준 — 할인이 없으면 null, 값]
     */
    protected function baseDiscountOf(?string $saleType, TimeSaleProduct $row): array
    {
        // 줄 방식이 정한 칸을 먼저 읽는다(세일가·할인율·1개당 정액). 그 칸이 비었으면 종전 순서(세일가 → 할인율 → 정액)로
        // 값이 있는 칸을 쓴다 — 방식 없이 상품 줄만 넣은 옛 행·시드도 그대로 할인된다.
        $pick = [
            'price' => $row->sale_price !== null ? [SaleDiscountRule::BASIS_SALE_PRICE, (float) $row->sale_price] : null,
            'rate' => (float) ($row->discount_rate ?? 0) > 0 ? [SaleDiscountRule::BASIS_RATE, (float) $row->discount_rate] : null,
            'fixed' => (float) ($row->discount_amount ?? 0) > 0 ? [SaleDiscountRule::BASIS_FIXED, (float) $row->discount_amount] : null,
        ];

        return $pick[$saleType ?? ''] ?? $pick['price'] ?? $pick['rate'] ?? $pick['fixed'] ?? [null, 0.0];
    }

    /**
     * 한정 수량이 소진된 (세일, 상품) 쌍을 찾습니다.
     *
     * @param  Collection<int, TimeSaleProduct>  $rows  세일 상품 줄
     * @return array<string, true> `세일ID:상품ID` → true
     */
    protected function soldOutProducts($rows): array
    {
        $limited = $rows->filter(fn (TimeSaleProduct $row) => $row->timeSale?->quota_mode === 'limited' && $row->quota !== null);
        if ($limited->isEmpty()) {
            return [];
        }

        $usedMap = app(DiscountUsageRepositoryInterface::class)->activeQuantityByRuleProduct(
            DiscountUsageKind::TIMESALE_QUOTA->value,
            $limited->pluck('time_sale_id')->map(fn ($id) => (int) $id)->all(),
            $limited->pluck('product_id')->map(fn ($id) => (int) $id)->all(),
        );

        $soldOut = [];
        foreach ($limited as $row) {
            $key = $row->time_sale_id.':'.$row->product_id;
            if (($usedMap[$key] ?? 0) >= (int) $row->quota) {
                $soldOut[$key] = true;
            }
        }

        return $soldOut;
    }
}
