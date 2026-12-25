<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CouponSelection;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationReads;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CouponRules;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;

/**
 * 회원이 가진 쿠폰 중 가장 많이 깎이는 조합을 찾습니다.
 *
 * 상품 화면의 쿠폰 적용가와 주문서의 쿠폰 미리 선택이 같은 찾기를 쓴다. 조합마다 계산기를 돌리지 않고, 계산기와 같은
 * 규칙(`CouponRules`)으로 순위를 매긴 뒤 앞선 몇 개만 계산기로 확정한다 — 금액은 언제나 계산기 결과다.
 *
 * 상품이 1종류면 모든 조합(상품 쿠폰 최대 2장의 순서 × 주문 쿠폰)을 비교한다. 여러 종류면 금액이 큰 상품부터 남은 쿠폰 중
 * 가장 유리한 것을 준다 — 모든 배분을 비교하면 상품 수에 대해 지수적으로 늘어, 그때는 최대가 아닐 수 있다.
 */
class BestCouponSelector
{
    /** 상품 한 줄에 쓸 수 있는 상품 쿠폰 수 (주문서 요청 검증과 같다) */
    private const MAX_ITEM_COUPONS = 2;

    /**
     * @param  OrderCalculationService  $calculator  주문 계산기
     * @param  CouponRules  $rules  쿠폰 규칙
     * @param  CouponIssueRepositoryInterface  $issues  발급 저장소
     * @param  ProductOptionRepositoryInterface  $options  상품 옵션 저장소
     * @param  CurrencyConversionService  $currency  통화 서비스 (기준 통화 자릿수)
     */
    public function __construct(
        private readonly OrderCalculationService $calculator,
        private readonly CouponRules $rules,
        private readonly CouponIssueRepositoryInterface $issues,
        private readonly ProductOptionRepositoryInterface $options,
        private readonly CurrencyConversionService $currency,
    ) {}

    /**
     * 가장 많이 깎이는 쿠폰을 고릅니다. 쿠폰을 써도 더 싸지지 않으면 고르지 않습니다.
     *
     * 입력의 쿠폰 칸은 보지 않는다. 같은 금액이면 쿠폰을 적게 쓰는 조합을 고른다.
     *
     * @param  CalculationInput  $input  계산 입력 (priceOnly 면 배송비 쿠폰은 고르지 않는다)
     * @param  array<int, CouponIssue>  $issues  쓸 수 있는 발급 (쿠폰·적용 범위 관계를 읽어 둔 것)
     * @return CouponSelection 고른 쿠폰과 그 계산 결과
     */
    public function select(CalculationInput $input, array $issues): CouponSelection
    {
        $input = clone $input;
        $input->reads ??= new CalculationReads;
        $issues = HookManager::applyFilters('sirsoft-ecommerce.coupon.filter_best_candidates', $issues, $input);
        $issues = array_values(array_filter((array) $issues, fn ($i) => $i instanceof CouponIssue && $i->coupon !== null
            && $input->reads->remember("coupon_usable:{$i->id}", fn (): bool => $this->rules->isUsable($i))));
        if ($input->userId === null || $issues === []) {
            return new CouponSelection(result: $this->calculate($input, [], null, null));
        }

        $this->prepareReads($input, $issues);
        $none = $this->calculate($input, [], null, null, true);
        $context = $this->calculator->discountContextFor($input);
        $lines = $this->linesOf($none, $input->reads);
        $issues = array_values(array_filter($issues, fn (CouponIssue $i) => $this->fitsOrder($i, $lines, $context)));

        [$best, $bestCombinable] = $this->bestProductSide($input, $issues, $lines, $context, $none);
        if ($input->priceOnly) {
            return new CouponSelection($best['items'], $best['order'], null, $best['result']);
        }

        return $this->withShipping($input, $issues, $best, $bestCombinable);
    }

    /**
     * 상품·주문 쿠폰의 가장 유리한 조합을 상품 금액 계산으로 확정합니다.
     *
     * @param  CalculationInput  $input  계산 입력
     * @param  array<int, CouponIssue>  $issues  이 주문에 맞는 발급
     * @param  array<int, array<string, mixed>>  $lines  줄
     * @param  DiscountContext  $context  맥락
     * @param  OrderCalculationResult  $none  쿠폰 없는 결과
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [가장 유리한 조합, 모두 중복 가능한 것 중 가장 유리한 조합]
     */
    private function bestProductSide(CalculationInput $input, array $issues, array $lines, DiscountContext $context, OrderCalculationResult $none): array
    {
        $empty = ['items' => [], 'order' => null, 'count' => 0, 'combinable' => true, 'result' => $none, 'price' => $none->summary->paymentAmount];
        $orders = $this->reduce($this->ofType($issues, CouponTargetType::ORDER_AMOUNT), $context, array_sum(array_column($lines, 'remaining')), 1);

        $plans = [];
        foreach ($this->itemPlans($this->ofType($issues, CouponTargetType::PRODUCT_AMOUNT), $lines, $context) as $plan) {
            $planCombinable = $this->allCombinable($plan['issues']);
            foreach ([null, ...$orders] as $order) {
                $count = count($plan['issues']) + ($order !== null ? 1 : 0);
                $combinable = $planCombinable && ($order === null || $this->rules->terms($order->coupon)->combinable);
                // 중복 불가 쿠폰은 혼자만 쓴다
                if ($count === 0 || ($count > 1 && ! $combinable)) {
                    continue;
                }
                $orderDiscount = $order === null ? 0 : $this->orderDiscount($order->coupon, $lines, $plan['discounts'], $context);
                if ($orderDiscount === null) {
                    continue;
                }
                $plans[] = [
                    'items' => $plan['items'],
                    'order' => $order !== null ? (int) $order->id : null,
                    'count' => $count,
                    'combinable' => $combinable,
                    'estimate' => array_sum($plan['discounts']) + $orderDiscount,
                ];
            }
        }
        usort($plans, fn (array $a, array $b) => [$b['estimate'], $a['count']] <=> [$a['estimate'], $b['count']]);

        // 자동 적용 쿠폰·확장 훅이 함께 걸리면 순위가 바뀔 수 있어 앞선 몇 개를 계산기로 견준다
        $shortlist = array_slice($plans, 0, 3)
            + array_slice(array_filter($plans, fn (array $p) => $p['combinable']), 0, 2, true)
            + array_slice(array_filter($plans, fn (array $p) => $p['count'] === 1), 0, 2, true);

        ksort($shortlist);
        $exact = $this->estimatesAreExact($none);

        $best = $bestCombinable = $empty;
        foreach ($shortlist as $plan) {
            $result = $this->calculate($input, $plan['items'], $plan['order'], null, true);
            if (! $this->isApplied($result, [...array_merge([], ...array_values($plan['items'])), $plan['order']])) {
                continue;
            }
            $plan += ['result' => $result, 'price' => $result->summary->paymentAmount];
            $best = $this->better($plan, $best);
            if ($plan['combinable']) {
                $bestCombinable = $this->better($plan, $bestCombinable);
            }
            // 할인액 순으로 보고 있어, 계산이 추정과 맞으면 뒤의 조합은 더 쌀 수 없다
            if ($exact && ($input->priceOnly || $plan['combinable']) && abs($none->summary->paymentAmount - $plan['estimate'] - $plan['price']) < 0.00001) {
                break;
            }
        }

        return [$best, $bestCombinable];
    }

    /**
     * 추정한 할인액의 순위를 그대로 믿을 수 있는지 판정합니다.
     *
     * 자동 적용 쿠폰이 붙거나 확장이 계산 훅을 듣고 있으면 조합마다 다른 금액이 더해질 수 있어 앞선 몇 개를 모두 계산한다.
     *
     * @param  OrderCalculationResult  $none  쿠폰 없는 결과
     * @return bool 믿을 수 있으면 true
     */
    private function estimatesAreExact(OrderCalculationResult $none): bool
    {
        if ($none->summary->autoCouponDiscount > 0) {
            return false;
        }
        foreach (HookManager::getFilters() as $name => $callbacks) {
            if ($callbacks !== [] && str_starts_with((string) $name, 'sirsoft-ecommerce.calculation.')) {
                return false;
            }
        }

        return true;
    }

    /**
     * 배송비 쿠폰까지 넣어 가장 싼 조합을 고릅니다.
     *
     * 외부 배송비 API 를 쓰는 배송정책이 있어 배송비까지 계산하는 횟수를 네 번 이하로 둔다.
     *
     * @param  CalculationInput  $input  계산 입력
     * @param  array<int, CouponIssue>  $issues  이 주문에 맞는 발급
     * @param  array<string, mixed>  $best  상품·주문 쿠폰의 가장 유리한 조합
     * @param  array<string, mixed>  $bestCombinable  그중 모두 중복 가능한 조합
     * @return CouponSelection 고른 쿠폰
     */
    private function withShipping(CalculationInput $input, array $issues, array $best, array $bestCombinable): CouponSelection
    {
        $chosen = $this->calculate($input, $best['items'], $best['order'], null);
        $selection = new CouponSelection($best['items'], $best['order'], null, $chosen);
        $price = $chosen->summary->finalAmount;
        $fee = $chosen->summary->totalShipping - $chosen->summary->gradeShippingDiscount;
        $shipping = $this->ofType($issues, CouponTargetType::SHIPPING_FEE);
        if ($fee <= 0 || $shipping === []) {
            return $selection;
        }

        $money = $this->money();
        $byDiscount = fn (CouponIssue $a, CouponIssue $b) => $this->rules->discountAmount($b->coupon, $fee, $money) <=> $this->rules->discountAmount($a->coupon, $fee, $money);
        usort($shipping, $byDiscount);
        $combinable = array_values(array_filter($shipping, fn (CouponIssue $i) => $this->rules->terms($i->coupon)->combinable));
        $tries = [];
        if (isset($combinable[0])) {
            $tries[] = [$bestCombinable, $combinable[0]];
        }
        if (isset($combinable[1]) && (float) $combinable[0]->coupon->min_order_amount > 0) {
            $tries[] = [$bestCombinable, $combinable[1]];
        }
        if (! $shipping[0]->coupon->is_combinable) {
            $tries[] = [['items' => [], 'order' => null], $shipping[0]];
        }
        foreach ($tries as [$plan, $issue]) {
            $result = $this->calculate($input, $plan['items'], $plan['order'], (int) $issue->id);
            $ids = [...array_merge([], ...array_values($plan['items'])), $plan['order'], (int) $issue->id];
            if ($result->summary->finalAmount < $price && $this->isApplied($result, $ids)) {
                $price = $result->summary->finalAmount;
                $selection = new CouponSelection($plan['items'], $plan['order'], (int) $issue->id, $result);
            }
        }

        return $selection;
    }

    /**
     * 상품 쿠폰을 줄에 주는 방법을 만듭니다.
     *
     * @param  array<int, CouponIssue>  $issues  상품 쿠폰 발급
     * @param  array<int, array<string, mixed>>  $lines  줄
     * @param  DiscountContext  $context  맥락
     * @return array<int, array{items: array<int, array<int, int>>, issues: array<int, CouponIssue>, discounts: array<int, int|float>}> 방법 (첫째는 쓰지 않음)
     */
    private function itemPlans(array $issues, array $lines, DiscountContext $context): array
    {
        $plans = [['items' => [], 'issues' => [], 'discounts' => []]];
        $toPlan = fn (array $line, array $set): array => [
            'items' => [$line['option_id'] => array_map(fn (CouponIssue $i) => (int) $i->id, $set['issues'])],
            'issues' => $set['issues'],
            'discounts' => [$line['option_id'] => $set['discount']],
        ];
        if (count($lines) === 1) {
            $line = reset($lines);
            foreach ($this->setsForLine($issues, $line, $context) as $set) {
                $plans[] = $toPlan($line, $set);
            }

            return $plans;
        }

        usort($lines, fn (array $a, array $b) => $b['remaining'] <=> $a['remaining']);
        $greedy = $plans[0];
        $left = $issues;
        $single = null;
        foreach ($lines as $line) {
            $sets = $this->setsForLine($left, $line, $context);
            foreach ($sets as $set) {
                if (count($set['issues']) === 1 && ($single === null || $set['discount'] > array_sum($single['discounts']))) {
                    $single = $toPlan($line, $set);
                }
            }
            $sets = array_values(array_filter($sets, fn (array $s) => $this->allCombinable($s['issues']) && $this->withinUserLimit([...$greedy['issues'], ...$s['issues']], $context)));
            if ($sets === []) {
                continue;
            }
            usort($sets, fn (array $a, array $b) => [$b['discount'], count($a['issues'])] <=> [$a['discount'], count($b['issues'])]);
            $plan = $toPlan($line, $sets[0]);
            $greedy = ['items' => $greedy['items'] + $plan['items'], 'issues' => [...$greedy['issues'], ...$plan['issues']], 'discounts' => $greedy['discounts'] + $plan['discounts']];
            $usedIds = array_map(fn (CouponIssue $i) => (int) $i->id, $greedy['issues']);
            $left = array_values(array_filter($left, fn (CouponIssue $i) => ! in_array((int) $i->id, $usedIds, true)));
        }

        return array_values(array_filter([$plans[0], $greedy['issues'] !== [] ? $greedy : null, $single]));
    }

    /**
     * 한 줄에 쓸 수 있는 상품 쿠폰 묶음(1장·순서 있는 2장)을 모두 만듭니다.
     *
     * 정액·정률이 섞이면 쓰는 순서에 따라 금액이 달라진다 — 순서마다 따로 본다.
     *
     * @param  array<int, CouponIssue>  $issues  상품 쿠폰 발급
     * @param  array<string, mixed>  $line  줄
     * @param  DiscountContext  $context  맥락
     * @return array<int, array{issues: array<int, CouponIssue>, discount: int|float}> 묶음
     */
    private function setsForLine(array $issues, array $line, DiscountContext $context): array
    {
        $issues = array_values(array_filter($issues, fn (CouponIssue $i) => $this->rules->coversProduct($i->coupon, $line['product_id'], $line['category_ids'])
            && ! $this->rules->blocksLine($line, $i->coupon)
            && $this->rules->lineMatches($i->coupon, $line, $line['product_id'], $context->reads)));
        $issues = $this->reduce($issues, $context, $line['remaining'], self::MAX_ITEM_COUPONS, $line['quantity']);

        $sets = [];
        foreach ($issues as $first) {
            $firstDiscount = $this->itemDiscount($first->coupon, $line['remaining'], $line['quantity'], $context);
            if ($firstDiscount === null || $firstDiscount <= 0) {
                continue;
            }
            $sets[] = ['issues' => [$first], 'discount' => $firstDiscount];
            foreach ($issues as $second) {
                if ($second === $first || ! $this->allCombinable([$first, $second]) || ! $this->withinUserLimit([$first, $second], $context)) {
                    continue;
                }
                $secondDiscount = $this->itemDiscount($second->coupon, $line['remaining'] - $firstDiscount, $line['quantity'], $context, $first->coupon === $second->coupon || $this->rules->terms($first->coupon)->id === $this->rules->terms($second->coupon)->id ? $firstDiscount : 0);
                if ($secondDiscount !== null && $secondDiscount > 0) {
                    $sets[] = ['issues' => [$first, $second], 'discount' => $firstDiscount + $secondDiscount];
                }
            }
        }

        return $sets;
    }

    /**
     * 상품 쿠폰 1장의 할인액을 구합니다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  int|float  $amount  이 쿠폰을 쓰기 전 줄 금액
     * @param  int  $quantity  줄 수량
     * @param  DiscountContext  $context  맥락
     * @param  int|float  $capUsed  같은 쿠폰이 이미 쓴 한도
     * @return int|float|null 할인액 (최소 주문금액 미달이면 null)
     */
    private function itemDiscount(Coupon $coupon, int|float $amount, int $quantity, DiscountContext $context, int|float $capUsed = 0): int|float|null
    {
        $money = $this->money();
        if ($money->of($this->rules->terms($coupon)->min) > $money->of($amount)) {
            return null;
        }
        $discount = $this->rules->discountAmount($coupon, $amount, $money, null, $quantity);
        $cap = $this->rules->conditionCap($coupon, $context, $money);

        return $cap === null ? $discount : max(0, min($discount, $cap - $capUsed));
    }

    /**
     * 주문 쿠폰의 할인액을 구합니다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array<int, array<string, mixed>>  $lines  줄
     * @param  array<int, int|float>  $itemDiscounts  상품옵션 ID → 상품 쿠폰 할인액
     * @param  DiscountContext  $context  맥락
     * @return int|float|null 할인액 (쓸 수 없으면 null)
     */
    private function orderDiscount(Coupon $coupon, array $lines, array $itemDiscounts, DiscountContext $context): int|float|null
    {
        $money = $this->money();
        $total = 0;
        $base = 0;
        foreach ($lines as $line) {
            $left = $line['remaining'] - ($itemDiscounts[$line['option_id']] ?? 0);
            $total += $left;
            if (! $line['coupon_blocked'] && $this->rules->lineMatches($coupon, $line, $line['product_id'], $context->reads)) {
                $base += $left;
            }
        }
        if ($base <= 0 || $money->of($this->rules->terms($coupon)->min) > $money->of($total)) {
            return null;
        }
        $discount = $this->rules->discountAmount($coupon, $base, $money);
        $cap = $this->rules->conditionCap($coupon, $context, $money);

        return $cap === null ? $discount : min($discount, $cap);
    }

    /**
     * 어떤 조합에서도 다른 쿠폰보다 나을 수 없는 쿠폰을 뺍니다.
     *
     * 모든 금액에서 자기 이상으로 깎는 서로 다른 쿠폰이 `$slots` 개 있으면, 그 쿠폰이 든 조합은 늘 바꿔 끼울 수 있다.
     * 쿠폰을 수십 장 가진 회원의 조합 수를 줄이면서 최대 혜택은 그대로 둔다.
     *
     * @param  array<int, CouponIssue>  $issues  같은 자리의 발급
     * @param  DiscountContext  $context  맥락
     * @param  int|float  $amount  가장 큰 적용 대상 금액
     * @param  int  $slots  이 자리에 함께 쓸 수 있는 수
     * @param  int  $quantity  정액 할인에 곱할 수량
     * @return array<int, CouponIssue> 남은 발급
     */
    private function reduce(array $issues, DiscountContext $context, int|float $amount, int $slots, int $quantity = 1): array
    {
        $money = $this->money();
        $rows = [];
        $perCoupon = [];
        foreach ($issues as $issue) {
            $coupon = $issue->coupon;
            $terms = $this->rules->terms($coupon);
            $perCoupon[$terms->id] = ($perCoupon[$terms->id] ?? 0) + 1;
            if ($perCoupon[$terms->id] > $slots) {
                continue;
            }
            $caps = array_filter([(float) ($terms->max ?? 0) ?: null, $this->rules->conditionCap($coupon, $context, $money)], fn ($v) => $v !== null);
            $rows[] = [
                'issue' => $issue,
                'coupon_id' => $terms->id,
                'fixed' => $terms->fixed,
                'value' => (float) $terms->value * ($terms->fixed ? $quantity : 1),
                'cap' => $caps === [] ? INF : (float) min($caps),
                'min' => (float) $terms->min,
                'combinable' => $terms->combinable,
            ];
        }
        $covers = function (array $a, array $b) use ($amount): bool {
            if ($a['min'] > $b['min'] || (! $a['combinable'] && $b['combinable'])) {
                return false;
            }
            if ($a['fixed']) {
                // audit:allow service-config-value-clamp 설정값을 자르는 것이 아니라 두 쿠폰의 할인액(값과 최대 할인액 중 작은 쪽)을 견준다
                return min($a['value'], $a['cap']) >= ($b['fixed'] ? min($b['value'], $b['cap']) : min($amount * $b['value'] / 100, $b['cap']));
            }

            return ! $b['fixed'] && $a['value'] >= $b['value'] && $a['cap'] >= $b['cap'];
        };

        $kept = [];
        foreach ($rows as $i => $row) {
            $betterIds = [];
            foreach ($rows as $j => $other) {
                if ($i !== $j && $other['coupon_id'] !== $row['coupon_id'] && $covers($other, $row) && ($j < $i || ! $covers($row, $other))) {
                    $betterIds[$other['coupon_id']] = true;
                }
            }
            if (count($betterIds) < $slots) {
                $kept[] = $row['issue'];
            }
        }

        return $kept;
    }

    /**
     * 쿠폰의 대상 등급·공통 조건·회원 사용 한도가 이 주문에 맞는지 판정합니다.
     *
     * 주문·배송비 쿠폰은 적용 대상 상품이 하나도 없으면 고르지 않는다 — 주문서 쿠폰 목록이 숨기는 쿠폰을 저절로 쓰지 않는다.
     * 상품 쿠폰의 적용 대상은 줄마다 `setsForLine` 이 본다.
     *
     * @param  CouponIssue  $issue  발급
     * @param  array<int, array<string, mixed>>  $lines  줄
     * @param  DiscountContext  $context  맥락
     * @return bool 맞으면 true
     */
    private function fitsOrder(CouponIssue $issue, array $lines, DiscountContext $context): bool
    {
        if (! $this->rules->contextMatches($issue->coupon, $context) || ! $this->withinUserLimit([$issue], $context)) {
            return false;
        }
        if ($issue->coupon->target_type !== CouponTargetType::PRODUCT_AMOUNT
            && array_filter($lines, fn (array $line) => $this->rules->coversProduct($issue->coupon, $line['product_id'], $line['category_ids'])) === []) {
            return false;
        }
        $targets = array_filter($lines, fn (array $line) => $this->rules->lineMatches($issue->coupon, $line, $line['product_id'], $context->reads));

        return $targets !== [] && $this->rules->amountMatches($issue->coupon, array_sum(array_column($targets, 'subtotal')), (int) array_sum(array_column($targets, 'quantity')), $context->reads);
    }

    /**
     * 회원 1인 사용 한도 안인지 판정합니다 (지난 사용 + 이번 주문의 같은 쿠폰).
     *
     * @param  array<int, CouponIssue>  $issues  함께 쓸 발급
     * @param  DiscountContext  $context  맥락
     * @return bool 한도 안이면 true
     */
    private function withinUserLimit(array $issues, DiscountContext $context): bool
    {
        $counts = [];
        foreach ($issues as $issue) {
            $coupon = $issue->coupon;
            $terms = $this->rules->terms($coupon);
            $counts[$terms->id] = ($counts[$terms->id] ?? 0) + 1;
            $limit = $terms->perUserLimit;
            if ($limit > 0) {
                $used = (int) $context->reads->remember("coupon_used:{$context->userId}:{$terms->id}", fn (): int => $this->issues->getUserUsedCountForCoupon((int) $context->userId, (int) $coupon->id));
                if ($used + $counts[$terms->id] > $limit) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * 계산에 쓸 옵션·발급·사용 횟수를 한 번에 읽어 보관함에 담습니다.
     *
     * @param  CalculationInput  $input  계산 입력
     * @param  array<int, CouponIssue>  $issues  발급
     * @return void 반환값 없음
     */
    private function prepareReads(CalculationInput $input, array $issues): void
    {
        $reads = $input->reads;
        $limited = [];
        foreach ($issues as $issue) {
            $reads->putCouponIssue($issue);
            if ((int) $issue->coupon->per_user_limit > 0) {
                $limited[(int) $issue->coupon->id] = true;
            }
        }
        if ($limited !== []) {
            $userId = (int) $input->userId;
            $unread = array_values(array_filter(array_keys($limited), fn (int $id) => ! $reads->has("coupon_used:{$userId}:{$id}")));
            $counts = $unread === [] ? [] : $this->issues->getUserUsedCountsByCoupon($userId, $unread);
            foreach ($unread as $couponId) {
                $reads->remember("coupon_used:{$userId}:{$couponId}", fn (): int => (int) ($counts[$couponId] ?? 0));
            }
        }

        $missing = array_values(array_unique(array_filter(
            array_map(fn ($item) => (int) $item->productOptionId, $input->items),
            fn (int $id) => $reads->option($id) === null
        )));
        foreach ($missing === [] ? [] : $this->options->findByIdsForCalculation($missing) as $option) {
            $reads->putOption($option);
        }
        $reads->expectProducts(array_map(fn ($item) => (int) $item->productId, $input->items));
    }

    /**
     * 쿠폰 없는 계산 결과에서 줄을 만듭니다 (같은 상품옵션은 한 줄).
     *
     * @param  OrderCalculationResult  $result  쿠폰 없는 결과
     * @param  CalculationReads  $reads  보관함
     * @return array<int, array<string, mixed>> 줄 {option_id, product_id, category_ids, quantity, subtotal, sale_discount, remaining, coupon_blocked}
     */
    private function linesOf(OrderCalculationResult $result, CalculationReads $reads): array
    {
        $lines = [];
        foreach ($result->items as $item) {
            if (isset($lines[$item->productOptionId])) {
                $lines[$item->productOptionId]['quantity'] += $item->quantity;

                continue;
            }
            $product = $reads->option($item->productOptionId)?->product;
            $lines[$item->productOptionId] = [
                'option_id' => $item->productOptionId,
                'product_id' => (int) ($product?->id ?? $item->productId),
                'category_ids' => $product?->categories->map(fn ($c) => (int) $c->id)->all() ?? [],
                'quantity' => $item->quantity,
                'subtotal' => $item->subtotal,
                'sale_discount' => $item->saleDiscountAmount,
                'remaining' => $item->subtotal - $item->saleDiscountAmount,
                'coupon_blocked' => $item->couponBlocked,
            ];
        }

        return $lines;
    }

    /**
     * 쿠폰을 넣어 계산합니다.
     *
     * @param  CalculationInput  $input  계산 입력
     * @param  array<int, array<int, int>>  $items  상품옵션별 쿠폰
     * @param  int|null  $order  주문 쿠폰 발급 ID
     * @param  int|null  $shipping  배송비 쿠폰 발급 ID
     * @param  bool  $priceOnly  상품 금액만 계산
     * @return OrderCalculationResult 결과
     */
    private function calculate(CalculationInput $input, array $items, ?int $order, ?int $shipping, bool $priceOnly = false): OrderCalculationResult
    {
        // 계산기는 입력의 쿠폰 칸을 고칠 수 있다 — 계산마다 사본을 준다
        $try = clone $input;
        $try->itemCoupons = $items;
        $try->couponIssueIds = array_values(array_filter([$order, $shipping]));
        $try->priceOnly = $priceOnly || $input->priceOnly;
        if ($try->priceOnly) {
            $try->usePoints = 0;
        }

        return $this->calculator->calculate($try);
    }

    /**
     * 고른 쿠폰이 오류 없이 모두 적용됐는지 판정합니다.
     *
     * @param  OrderCalculationResult  $result  계산 결과
     * @param  array<int, int|null>  $issueIds  고른 발급 ID
     * @return bool 모두 적용됐으면 true
     */
    private function isApplied(OrderCalculationResult $result, array $issueIds): bool
    {
        return ! $result->hasValidationErrors() && array_diff(array_filter($issueIds), $result->getAppliedCouponIds()) === [];
    }

    /**
     * 두 조합 중 싼 쪽을 반환합니다 (같으면 쿠폰을 적게 쓰는 쪽).
     *
     * @param  array<string, mixed>  $plan  새 조합
     * @param  array<string, mixed>  $current  지금까지의 조합
     * @return array<string, mixed> 싼 쪽
     */
    private function better(array $plan, array $current): array
    {
        return [$plan['price'], $plan['count']] < [$current['price'], $current['count']] ? $plan : $current;
    }

    /**
     * 대상이 같은 발급만 고릅니다.
     *
     * @param  array<int, CouponIssue>  $issues  발급
     * @param  CouponTargetType  $type  대상
     * @return array<int, CouponIssue> 발급
     */
    private function ofType(array $issues, CouponTargetType $type): array
    {
        return array_values(array_filter($issues, fn (CouponIssue $i) => $this->rules->terms($i->coupon)->targetType === $type));
    }

    /**
     * 모두 중복 가능한 쿠폰인지 판정합니다.
     *
     * @param  array<int, CouponIssue>  $issues  발급
     * @return bool 모두 중복 가능하면 true
     */
    private function allCombinable(array $issues): bool
    {
        return ! in_array(false, array_map(fn (CouponIssue $i) => $this->rules->terms($i->coupon)->combinable, $issues), true);
    }

    /**
     * 새 주문의 기준 통화 자릿수를 반환합니다.
     *
     * @return BaseMoney 자릿수
     */
    private function money(): BaseMoney
    {
        return BaseMoney::forBaseCurrency(null, $this->currency);
    }
}
