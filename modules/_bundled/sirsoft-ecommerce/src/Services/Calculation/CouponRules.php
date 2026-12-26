<?php

namespace Modules\Sirsoft\Ecommerce\Services\Calculation;

use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\DiscountUsageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;

/**
 * 쿠폰 하나의 판정·할인액 규칙.
 *
 * 주문 계산기와 최대 혜택 쿠폰 찾기가 같은 규칙을 쓴다 — 한쪽만 고치면 상품에 보인 쿠폰 적용가와 주문서 금액이 어긋난다.
 * 맥락과 자릿수는 부르는 쪽이 넘긴다. 갖고 있는 것은 쿠폰에서 푼 값(terms)의 보관뿐이다.
 */
class CouponRules
{
    /** @var \WeakMap<Coupon, array{0: array<string, mixed>, 1: \stdClass}> 쿠폰 → [푼 때의 원래 값, 푼 값] */
    private \WeakMap $terms;

    /**
     * @param  DiscountConditionEvaluator  $conditions  공통 조건 평가기
     * @param  DiscountUsageRepositoryInterface  $usages  할인 사용 원장 (회원 월 한도)
     */
    public function __construct(
        private readonly DiscountConditionEvaluator $conditions,
        private readonly DiscountUsageRepositoryInterface $usages,
    ) {
        $this->terms = new \WeakMap;
    }

    /**
     * 쿠폰의 할인·조건 값을 형 변환까지 마친 값으로 꺼냅니다.
     *
     * 목록 가격은 상품마다 보유 쿠폰을 모두 견준다. 모델 속성은 읽을 때마다 형을 바꾸므로 한 번 푼 값을 다시 쓴다 — 쿠폰의
     * 값이 바뀌면 새로 푼다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @return \stdClass {id, targetType, discountType, fixed, value, max, min, combinable, scope, allowOnSale, conditions, gradeIds, perUserLimit}
     */
    public function terms(Coupon $coupon): \stdClass
    {
        $raw = $coupon->getAttributes();
        $kept = $this->terms[$coupon] ?? null;
        if ($kept !== null && $kept[0] === $raw) {
            return $kept[1];
        }
        $type = $coupon->discount_type;
        $terms = (object) [
            'id' => (int) $coupon->id,
            'targetType' => $coupon->target_type,
            'discountType' => $type?->value,
            'fixed' => $type === CouponDiscountType::FIXED,
            'value' => $coupon->discount_value,
            'max' => $coupon->discount_max_amount,
            'min' => $coupon->min_order_amount,
            'combinable' => (bool) $coupon->is_combinable,
            'scope' => $coupon->target_scope,
            'allowOnSale' => $coupon->allow_on_sale_discounted,
            'conditions' => $coupon->conditions,
            'gradeIds' => $coupon->target_grade_ids,
            'perUserLimit' => (int) $coupon->per_user_limit,
        ];
        $this->terms[$coupon] = [$raw, $terms];

        return $terms;
    }

    /**
     * 할인액을 계산합니다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  int|float  $amount  적용 대상 금액
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @param  array<string, mixed>|null  $snapshot  스냅샷 오버라이드 [discount_type, discount_value, max_discount_amount]
     * @param  int  $quantity  정액 할인에 곱할 수량 (상품금액 쿠폰의 줄 수량)
     * @return int|float 할인액
     */
    public function discountAmount(Coupon $coupon, int|float $amount, BaseMoney $money, ?array $snapshot = null, int $quantity = 1): int|float
    {
        $terms = $this->terms($coupon);
        $discountType = $snapshot['discount_type'] ?? $terms->discountType;
        $discountValue = (float) ($snapshot['discount_value'] ?? $terms->value);
        $amount = $money->of($amount);

        $discount = $discountType === CouponDiscountType::FIXED->value
            // 정액 할인: 수량만큼 할인 (상품금액 쿠폰에서 수량 전달)
            ? ($money->scale === 0 ? (int) $discountValue * $quantity : $money->floor($discountValue * $quantity))
            // 정률 할인
            : $money->floor($amount * $discountValue / 100);

        // 최대 할인금액 제한 — 정률·정액 공통 (스냅샷 우선, 없으면 라이브 쿠폰 값, 0 = 무제한)
        $maxDiscountAmount = $money->of($snapshot['max_discount_amount'] ?? $terms->max ?? 0);
        if ($maxDiscountAmount > 0) {
            $discount = min($discount, $maxDiscountAmount);
        }

        // 대상 금액을 넘는 할인은 0원까지만 (넘는 몫은 버린다)
        return min($discount, $amount);
    }

    /**
     * 상품이 쿠폰의 적용 범위(전체·상품·분류, 제외 상품·분류)에 드는지 판정합니다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  int  $productId  상품 ID
     * @param  array<int, int>  $categoryIds  상품의 분류 ID
     * @return bool 범위 안이면 true
     */
    public function coversProduct(Coupon $coupon, int $productId, array $categoryIds): bool
    {
        $scope = $this->terms($coupon)->scope;
        if ($scope === CouponTargetScope::ALL) {
            return true;
        }
        if ($coupon->excludedProducts->contains('id', $productId)
            || array_intersect($categoryIds, $coupon->excludedCategories->pluck('id')->all()) !== []) {
            return false;
        }

        return match ($scope) {
            CouponTargetScope::PRODUCTS => $coupon->includedProducts->contains('id', $productId),
            CouponTargetScope::CATEGORIES => array_intersect($categoryIds, $coupon->includedCategories->pluck('id')->all()) !== [],
            default => true,
        };
    }

    /**
     * 이 줄에 쿠폰을 걸 수 없는지 판정합니다.
     *
     * 「쿠폰 사용 불가」 판매가 할인이 걸린 줄, 또는 쿠폰이 「판매가 할인 받은 상품 제외」인데 판매가 할인을 받은 줄.
     *
     * @param  array<string, mixed>  $line  줄 (sale_discount·coupon_blocked)
     * @param  Coupon|null  $coupon  쿠폰
     * @param  array<string, mixed>|null  $snapshot  쿠폰 스냅샷 (재계산)
     * @return bool 걸 수 없으면 true
     */
    public function blocksLine(array $line, ?Coupon $coupon, ?array $snapshot = null): bool
    {
        if (! empty($line['coupon_blocked'])) {
            return true;
        }
        $allow = $snapshot['allow_on_sale_discounted'] ?? ($coupon !== null ? $this->terms($coupon)->allowOnSale : null) ?? true;

        return ! $allow && (float) ($line['sale_discount'] ?? 0) > 0;
    }

    /**
     * 공통 조건의 상품 조건(대상·제외·이미 할인 중 제외)에 줄이 맞는지 판정합니다.
     *
     * 「이미 할인 중」은 정가보다 싼 판매가이거나 판매가 할인을 받은 줄.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array<string, mixed>  $line  줄 (sale_discount)
     * @param  int  $productId  상품 ID
     * @param  CalculationReads|null  $reads  자료 보관함
     * @return bool 맞으면 true
     */
    public function lineMatches(Coupon $coupon, array $line, int $productId, ?CalculationReads $reads = null): bool
    {
        $conditions = $this->terms($coupon)->conditions;
        if (! is_array($conditions) || $conditions === [] || $productId <= 0) {
            return true;
        }
        $facts = $this->conditions->loadFacts([$productId], $reads)[$productId] ?? ['product_id' => $productId];
        if ((float) ($line['sale_discount'] ?? 0) > 0) {
            $facts['is_discounted'] = true;
        }

        return $this->conditions->matchesProduct($conditions, $facts);
    }

    /**
     * 쿠폰 대상 등급과 공통 조건의 때·주문 맥락(생일 달·결제수단·배송 국가·기기)이 맞는지 판정합니다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  DiscountContext  $context  맥락
     * @return bool 맞으면 true
     */
    public function contextMatches(Coupon $coupon, DiscountContext $context): bool
    {
        $terms = $this->terms($coupon);
        $gradeIds = $terms->gradeIds;
        if (is_array($gradeIds) && $gradeIds !== []
            && ($context->gradeId() === null || ! in_array($context->gradeId(), array_map('intval', $gradeIds), true))) {
            return false;
        }

        return $this->conditions->matchesTime($terms->conditions, $context->now)
            && $this->conditions->matchesContext($terms->conditions, $context);
    }

    /**
     * 공통 조건의 최소 금액·수량에 맞는지 판정합니다 (대상 줄 합계 — 4-D-2).
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  int|float  $amount  대상 줄 소계 합 (판매가 할인 전)
     * @param  int  $quantity  대상 줄 수량 합
     * @param  CalculationReads|null  $reads  자료 보관함
     * @return bool 맞으면 true
     */
    public function amountMatches(Coupon $coupon, int|float $amount, int $quantity, ?CalculationReads $reads = null): bool
    {
        return $this->conditions->matchesAmount($this->terms($coupon)->conditions, $amount, $quantity, $reads);
    }

    /**
     * 발급이 지금 쓸 수 있는 상태인지 판정합니다 (만료·유효기간·사용 여부).
     *
     * @param  CouponIssue  $issue  발급
     * @return bool 쓸 수 있으면 true
     */
    public function isUsable(CouponIssue $issue): bool
    {
        return $issue->used_at === null && ! $this->isOutOfPeriod($issue);
    }

    /**
     * 발급이 유효기간 밖인지 판정합니다.
     *
     * @param  CouponIssue  $issue  발급
     * @return bool 만료됐거나 아직 시작 전이면 true
     */
    public function isOutOfPeriod(CouponIssue $issue): bool
    {
        $now = now();

        return $issue->isExpired()
            || ($issue->valid_from && $now->lt($issue->valid_from))
            || ($issue->valid_to && $now->gt($issue->valid_to));
    }

    /**
     * 함께 쓸 수 없는 쿠폰을 찾습니다 — 쿠폰이 둘 이상일 때의 「중복 불가」 쿠폰.
     *
     * @param  array<int, CouponIssue>  $issues  함께 쓸 발급 (같은 발급은 한 번만 센다)
     * @return array<int, CouponIssue> 위반 발급
     */
    public function nonCombinable(array $issues): array
    {
        $unique = [];
        foreach ($issues as $issue) {
            $unique[$issue->id] = $issue;
        }

        return count($unique) <= 1 ? [] : array_values(array_filter($unique, fn (CouponIssue $issue) => ! $this->terms($issue->coupon)->combinable));
    }

    /**
     * 회원 월 한도의 잔여를 구합니다 (이번 달 사용액을 뺀 값).
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  DiscountContext  $context  맥락
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @return int|float|null 잔여 (월 한도가 없거나 비회원이면 null)
     */
    public function monthCapLeft(Coupon $coupon, DiscountContext $context, BaseMoney $money): int|float|null
    {
        $limit = (float) ($this->terms($coupon)->conditions['max_discount_per_member_month'] ?? 0);
        if ($limit <= 0 || $context->userId === null) {
            return null;
        }
        // audit:allow datetime-display-user-timezone reason: 회원 월 한도 원장 키(기계값) — 맥락 now 는 사이트 시간대
        $period = $context->now->format('Y-m');
        $read = fn () => $this->usages->activeMonthAmount('coupon', (int) $coupon->id, (int) $context->userId, $period);
        $used = $context->reads !== null ? $context->reads->remember("month_used:coupon:{$coupon->id}:{$context->userId}:{$period}", $read) : $read();

        return max(0, $money->floor($limit - $used));
    }

    /**
     * 새 주문에서 이 쿠폰의 할인 상한(주문 1건 최대·회원 월 잔여 중 작은 값)을 구합니다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  DiscountContext  $context  맥락
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @return int|float|null 상한 (없으면 null)
     */
    public function conditionCap(Coupon $coupon, DiscountContext $context, BaseMoney $money): int|float|null
    {
        $perOrder = (float) ($this->terms($coupon)->conditions['max_discount_per_order'] ?? 0);
        $caps = array_filter([$perOrder > 0 ? $money->floor($perOrder) : null, $this->monthCapLeft($coupon, $context, $money)], fn ($v) => $v !== null);

        return $caps === [] ? null : min($caps);
    }
}
