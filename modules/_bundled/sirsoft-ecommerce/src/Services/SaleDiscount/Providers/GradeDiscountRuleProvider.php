<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount\Providers;

use Modules\Sirsoft\Ecommerce\Contracts\SaleDiscountRuleProvider;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;

/**
 * 등급 상시할인 규칙 공급자.
 *
 * 회원 등급의 활성 규칙(율 또는 1개당 정액 + 조건). 비회원·「등급 할인 제외」 상품에는 없다. 규칙의 `max_discount_amount`
 * (최대 할인액 — 율·정액 공통, 비우면 무제한)와 조건 `max_discount_per_order` 중 작은 값이 주문 1건 한도다. 「최대 할인액」은
 * 기획전·타임세일 표와 쿠폰에서도 「그 할인으로 주문 한 건에서 받는 최대」로 같은 뜻이다.
 */
class GradeDiscountRuleProvider implements SaleDiscountRuleProvider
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
        return 'grade';
    }

    /**
     * {@inheritDoc}
     */
    public function candidatesFor(array $productIds, DiscountContext $context): array
    {
        $gradeId = $context->gradeId();
        if ($gradeId === null || $productIds === []) {
            return [];
        }

        $rules = $this->sources->activeGradeRules($gradeId);
        if ($rules->isEmpty()) {
            return [];
        }

        $excluded = $this->sources->excludedFromGradeDiscount($productIds);
        $facts = $this->evaluator->loadFacts($productIds, $context->reads);
        $candidates = [];
        foreach ($rules as $rule) {
            $conditions = is_array($rule->conditions) ? $rule->conditions : null;
            if ((float) $rule->discount_value <= 0
                || ! $this->evaluator->matchesTime($conditions, $context->now)
                || ! $this->evaluator->matchesContext($conditions, $context)) {
                continue;
            }
            // 최대 할인액(율·정액 공통, 비우면 무제한)과 조건 「주문당 최대 할인」 중 작은 값이 주문 1건 한도
            $caps = array_filter([
                $rule->max_discount_amount !== null && (float) $rule->max_discount_amount > 0 ? (float) $rule->max_discount_amount : null,
                isset($conditions['max_discount_per_order']) ? (float) $conditions['max_discount_per_order'] : null,
            ], fn ($v) => $v !== null);
            $cap = $caps === [] ? null : min($caps);
            foreach ($productIds as $productId) {
                $productId = (int) $productId;
                if (in_array($productId, $excluded, true) || ! $this->evaluator->matchesProduct($conditions, $facts[$productId] ?? ['product_id' => $productId])) {
                    continue;
                }
                $candidates[$productId][] = new SaleDiscountRule(
                    kind: 'grade',
                    ruleId: (int) $rule->id,
                    name: (array) $rule->name,
                    basis: $rule->discount_type === 'fixed' ? SaleDiscountRule::BASIS_FIXED : SaleDiscountRule::BASIS_RATE,
                    value: (float) $rule->discount_value,
                    gradeId: $gradeId,
                    exclusive: (bool) $rule->exclusive,
                    couponBlocked: false,
                    rounding: is_array($rule->rounding) ? $rule->rounding : null,
                    conditions: $conditions,
                    maxDiscountPerOrder: $cap,
                    maxDiscountPerMemberMonth: isset($conditions['max_discount_per_member_month']) ? (float) $conditions['max_discount_per_member_month'] : null,
                    source: [
                        'kind' => 'grade',
                        'rule_id' => (int) $rule->id,
                        'name' => (array) $rule->name,
                        'grade_id' => $gradeId,
                        'discount_type' => $rule->discount_type,
                        'value' => (float) $rule->discount_value,
                        'conditions' => $conditions,
                        'exclusive' => (bool) $rule->exclusive,
                        'coupon_blocked' => false,
                        'rounding' => $rule->rounding,
                        'max_discount_per_order' => $cap,
                    ],
                );
            }
        }

        return $candidates;
    }
}
