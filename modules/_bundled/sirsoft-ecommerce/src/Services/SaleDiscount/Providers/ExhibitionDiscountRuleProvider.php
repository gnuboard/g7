<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount\Providers;

use Modules\Sirsoft\Ecommerce\Contracts\SaleDiscountRuleProvider;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;

/**
 * 기획전 할인 규칙 공급자.
 *
 * 기획전이 공개 + 진행 중 + 할인 기간 안 + 상품이 그 기획전 상품 묶음 구역에 있을 때. 상품이 여러 구역에 있으면 구역
 * 덮어쓰기 중 고객에게 유리한 것(덮어쓰기 없는 구역은 기획전 기본), 여러 기획전이면 유리한 하나(D32) — 상품마다 할인 행별
 * 후보를 넘기고 엔진이 같은 종류 중 할인액이 가장 큰 하나를 고른다(줄마다 율·정액을 섞을 수 있어 금액으로 견준다).
 * 등급 줄이 없는 등급은 「기본」 줄, 「기본」 줄이 없거나 0 이면 할인 없음. 고른 줄의 최대 할인액은 조건 「주문당 최대 할인」과
 * 함께 주문 1건 한도가 된다(작은 값).
 */
class ExhibitionDiscountRuleProvider implements SaleDiscountRuleProvider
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
        return 'exhibition';
    }

    /**
     * {@inheritDoc}
     */
    public function candidatesFor(array $productIds, DiscountContext $context): array
    {
        if ($productIds === []) {
            return [];
        }

        $links = $this->sources->ongoingExhibitionLinks($productIds);
        if ($links->isEmpty()) {
            return [];
        }

        $discounts = $this->sources->activeExhibitionDiscounts($links->pluck('exhibition_id')->unique()->values()->all());
        if ($discounts->isEmpty()) {
            return [];
        }

        $byKey = [];
        foreach ($discounts as $discount) {
            $byKey[$discount->exhibition_id.':'.($discount->exhibition_section_id ?? 'base')] = $discount;
        }

        $facts = $this->evaluator->loadFacts($links->pluck('product_id')->all(), $context->reads);
        $gradeId = $context->gradeId();
        $best = [];
        foreach ($links as $link) {
            $discount = $byKey[$link->exhibition_id.':'.($link->exhibition_section_id ?? 'base')]
                ?? $byKey[$link->exhibition_id.':base']
                ?? null;
            if ($discount === null || ! $discount->isActiveAt($context->now)) {
                continue;
            }
            $conditions = is_array($discount->conditions) ? $discount->conditions : null;
            if (! $this->evaluator->matchesProduct($conditions, $facts[(int) $link->product_id] ?? ['product_id' => (int) $link->product_id])
                || ! $this->evaluator->matchesTime($conditions, $context->now)
                || ! $this->evaluator->matchesContext($conditions, $context)) {
                continue;
            }
            $row = $discount->ruleFor($gradeId);
            if ($row === null) {
                continue;
            }
            // 율·정액이 섞이면 금액으로만 견줄 수 있다 — 상품마다 기획전 할인 후보를 모두 넘기고, 엔진이 같은 종류 중 할인액이
            // 가장 큰 하나를 고른다(같은 종류는 함께 적용하지 않는다). 한 기획전 할인이 여러 구역으로 겹치면 한 번만.
            $best[(int) $link->product_id][(int) $discount->id] = ['row' => $row, 'discount' => $discount, 'conditions' => $conditions];
        }

        $candidates = [];
        foreach ($best as $productId => $picks) {
            foreach ($picks as $pick) {
                $candidates[$productId][] = $this->makeRule($pick['discount'], $pick['row'], $pick['conditions']);
            }
        }

        return $candidates;
    }

    /**
     * 고른 할인 줄로 규칙을 만듭니다.
     *
     * @param  ExhibitionDiscount  $discount  기획전 할인
     * @param  array{discount_type: string, value: float, max_discount_amount: float|null, grade_id: int|null}  $row  고른 줄
     * @param  array<string, mixed>|null  $conditions  공통 조건
     * @return SaleDiscountRule 규칙
     */
    private function makeRule(ExhibitionDiscount $discount, array $row, ?array $conditions): SaleDiscountRule
    {
        return new SaleDiscountRule(
            kind: 'exhibition',
            ruleId: (int) $discount->id,
            name: (array) ($discount->exhibition?->title ?? []),
            basis: $row['discount_type'] === 'fixed' ? SaleDiscountRule::BASIS_FIXED : SaleDiscountRule::BASIS_RATE,
            value: (float) $row['value'],
            gradeId: $row['grade_id'],
            exclusive: (bool) $discount->exclusive,
            couponBlocked: (bool) $discount->coupon_blocked,
            rounding: is_array($discount->rounding) ? $discount->rounding : null,
            conditions: $conditions,
            maxDiscountPerOrder: self::orderCap($row['max_discount_amount'], $conditions),
            maxDiscountPerMemberMonth: isset($conditions['max_discount_per_member_month']) ? (float) $conditions['max_discount_per_member_month'] : null,
            source: [
                'kind' => 'exhibition',
                'rule_id' => (int) $discount->id,
                'name' => (array) ($discount->exhibition?->title ?? []),
                'exhibition_id' => (int) $discount->exhibition_id,
                'section_id' => $discount->exhibition_section_id !== null ? (int) $discount->exhibition_section_id : null,
                'discount_type' => $row['discount_type'],
                'max_discount_amount' => $row['max_discount_amount'],
                'rates' => $discount->rates,
                'period_mode' => $discount->period_mode,
                'starts_at' => $discount->effectiveStartsAt()?->toIso8601String(),
                'ends_at' => $discount->effectiveEndsAt()?->toIso8601String(),
                'conditions' => $conditions,
                'exclusive' => (bool) $discount->exclusive,
                'coupon_blocked' => (bool) $discount->coupon_blocked,
                'rounding' => $discount->rounding,
                'max_discount_per_order' => self::orderCap($row['max_discount_amount'], $conditions),
            ],
            extra: [
                'exhibition_id' => (int) $discount->exhibition_id,
                'ends_at' => $discount->effectiveEndsAt()?->toIso8601String(),
            ],
        );
    }

    /**
     * 주문 1건 한도 — 고른 줄의 최대 할인액(율·정액 공통)과 조건 「주문당 최대 할인」 중 작은 값 (없으면 null).
     *
     * @param  float|null  $rowMax  줄의 최대 할인액
     * @param  array<string, mixed>|null  $conditions  공통 조건
     * @return float|null 한도
     */
    private static function orderCap(?float $rowMax, ?array $conditions): ?float
    {
        $caps = array_filter([
            $rowMax !== null && $rowMax > 0 ? $rowMax : null,
            isset($conditions['max_discount_per_order']) ? (float) $conditions['max_discount_per_order'] : null,
        ], fn ($v) => $v !== null);

        return $caps === [] ? null : (float) min($caps);
    }
}
