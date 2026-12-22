<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueSource;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationReads;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CouponRules;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;

/**
 * 자동 적용 쿠폰 선택.
 *
 * 장바구니·주문서·주문 생성이 같은 계산기 안에서 이 선택을 쓴다. 후보 = 자동 적용 + 발급중 + 적용 기간 안 + 대상 등급 +
 * 조건(4-D-2) + 한도 남음. 자리(상품/주문/배송비)마다 중복 가능 후보는 함께, 아니면 할인액 큰 하나.
 *
 * 선택된 쿠폰은 저장하지 않은 발급(`CouponIssue`, id = −쿠폰 ID, `auto_applied` 속성)으로 돌려준다 — 계산기가 기존 슬롯과
 * 같은 코드로 적용하고, 주문 생성이 실제 발급 행으로 바꾼다(S21).
 */
class AutoCouponResolver
{
    /**
     * 마지막 resolve() 의 후보 중 결제수단 조건이 걸린 쿠폰이 있었는가
     */
    private bool $dependsOnPaymentMethod = false;

    /**
     * @param  CouponRepositoryInterface  $coupons  쿠폰 저장소
     * @param  CouponIssueRepositoryInterface  $issues  발급 저장소
     * @param  DiscountConditionEvaluator  $conditions  조건 판정
     * @param  CouponRules  $rules  쿠폰 할인액 규칙 (계산기와 같은 것)
     * @param  CurrencyConversionService  $currency  통화 서비스 (기준 통화 자릿수)
     */
    public function __construct(
        private readonly CouponRepositoryInterface $coupons,
        private readonly CouponIssueRepositoryInterface $issues,
        private readonly DiscountConditionEvaluator $conditions,
        private readonly CouponRules $rules,
        private readonly CurrencyConversionService $currency,
    ) {}

    /**
     * 자리별 자동 적용 쿠폰을 고릅니다.
     *
     * @param  DiscountContext  $context  판정 문맥 (회원·등급·결제수단·기기 등)
     * @param  array<string, float>  $bases  자리별 추정 기준액 [target_type => 금액]
     * @param  int  $totalQuantity  총수량 (조건 판정)
     * @param  array<int, int>  $optOuts  고객이 끈 쿠폰 ID
     * @param  callable|null  $applicable  쿠폰 자체 제한(적용 범위·최소 주문금액·쿠폰 사용 불가 줄)·공통 조건 판정
     *                                     `fn (Coupon): ?float` — 그 쿠폰의 기준액, 걸 수 없으면 null (계산기가 준다)
     * @param  callable|null  $quantityOf  쿠폰이 걸리는 줄의 수량 합 `fn (Coupon): int` — 상품금액 정액 쿠폰은 1개당 금액이라
     *                                     추정에 수량을 곱한다. 없으면 총수량
     * @return array<string, array<int, CouponIssue>> 자리(target_type 값) => 임시 발급
     */
    public function resolve(DiscountContext $context, array $bases, int $totalQuantity, array $optOuts = [], ?callable $applicable = null, ?callable $quantityOf = null): array
    {
        $now = CarbonImmutable::instance($context->now);
        // 조건 최소 금액은 상품 금액으로 판정한다 — 배송비 자리의 추정 기준(넉넉히 둔 값)을 더하지 않는다
        $orderAmount = (float) ($bases['order_amount'] ?? $bases['product_amount'] ?? array_sum($bases));
        $couponBases = [];
        // 결제수단 조건은 미뤄 판정한다 — 조건이 걸린 후보가 있었는지(4-H-4 payment_method_affects_price)를 먼저 남긴다
        $deferred = $context->withDeferredPaymentMethod();
        $this->dependsOnPaymentMethod = false;
        $candidates = $this->candidatesAt($now, $context->reads)
            ->filter(fn (Coupon $c) => ! in_array((int) $c->id, $optOuts, true))
            ->filter(fn (Coupon $c) => $this->eligible($c, $deferred, $orderAmount, $totalQuantity))
            ->filter(function (Coupon $c) use ($context) {
                $conditions = is_array($c->conditions) ? $c->conditions : null;
                if (! $this->conditions->dependsOnPaymentMethod($conditions)) {
                    return true;
                }
                $this->dependsOnPaymentMethod = true;

                return $this->conditions->matchesPaymentMethod($conditions, $context);
            })
            ->filter(function (Coupon $c) use ($applicable, &$couponBases) {
                if ($applicable === null) {
                    return true;
                }
                $base = $applicable($c);
                if ($base === null) {
                    return false;
                }
                $couponBases[(int) $c->id] = (float) $base;

                return true;
            })
            ->values();

        $couponQuantities = [];
        foreach ($candidates as $candidate) {
            $couponQuantities[(int) $candidate->id] = $quantityOf !== null ? (int) $quantityOf($candidate) : $totalQuantity;
        }

        $candidates = HookManager::applyFilters('sirsoft-ecommerce.coupon.filter_auto_apply_candidates', $candidates, $context);

        $selection = [];
        foreach ($candidates->groupBy(fn (Coupon $c) => $c->target_type->value) as $slot => $slotCoupons) {
            $base = (float) ($bases[$slot] ?? 0);
            $chosen = $this->chooseForSlot($slotCoupons->all(), $base, $couponBases, $couponQuantities);
            $selection[$slot] = array_map(fn (Coupon $c) => $this->temporaryIssue($c, $context->userId), $chosen);
        }

        return $selection;
    }

    /**
     * 그 시각에 적용 기간인 자동 적용 쿠폰을 읽습니다 (회원·조건 판정 전).
     *
     * @param  CarbonImmutable  $now  판정 시각
     * @param  CalculationReads|null  $reads  자료 보관함 (있으면 한 번만 읽는다)
     * @return Collection<int, Coupon> 쿠폰
     */
    public function candidatesAt(CarbonImmutable $now, ?CalculationReads $reads = null): Collection
    {
        $read = fn (): Collection => $this->coupons->findAutoApplyCandidates($now);

        return $reads?->remember('auto_coupons:'.$now->getTimestamp(), $read) ?? $read();
    }

    /**
     * 마지막 resolve() 의 후보 중 결제수단 조건이 걸린 자동 적용 쿠폰이 있었는지 반환합니다.
     *
     * 지금 고른 결제수단으로 걸러지기 전 기준이다 — 주문서가 결제수단을 바꿀 때 다시 계산할지 정한다.
     *
     * @return bool 결제수단 조건 후보가 있었으면 true
     */
    public function dependsOnPaymentMethod(): bool
    {
        return $this->dependsOnPaymentMethod;
    }

    /**
     * 쿠폰 하나의 추정 할인액 (자리 선택·고객 쿠폰과 비교용).
     *
     * @param  Coupon  $coupon  쿠폰
     *                          상품금액 정액 쿠폰은 1개당 금액이라 걸리는 줄의 수량을 곱한다 — 실제 계산(줄 수량 × 정액)과 같은 기준으로
     *                          비교해야 더 큰 쿠폰을 고른다.
     * @param  Coupon  $coupon  쿠폰
     * @param  float  $base  기준액
     * @param  int  $quantity  쿠폰이 걸리는 줄의 수량 합 (상품금액 정액 쿠폰만 쓴다)
     * @return float 추정 할인액
     */
    public function estimate(Coupon $coupon, float $base, int $quantity = 1): float
    {
        // 소수 통화 줄 합계의 이진 잔차를 지우고 비교한다
        $base = (float) BaseMoney::tidy($base);
        if ($base <= 0 || $base < (float) $coupon->min_order_amount) {
            return 0.0;
        }

        return (float) $this->rules->discountAmount(
            $coupon,
            $base,
            BaseMoney::forBaseCurrency(null, $this->currency),
            null,
            $coupon->target_type === CouponTargetType::PRODUCT_AMOUNT ? max(1, $quantity) : 1,
        );
    }

    /**
     * 대상 등급·조건·회원별 한도 판정.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  DiscountContext  $context  문맥
     * @param  float  $amount  주문 금액
     * @param  int  $quantity  총수량
     * @return bool 적용 가능
     */
    private function eligible(Coupon $coupon, DiscountContext $context, float $amount, int $quantity): bool
    {
        $gradeIds = $coupon->target_grade_ids;
        if (is_array($gradeIds) && $gradeIds !== []) {
            $gradeId = $context->gradeId();
            if ($gradeId === null || ! in_array($gradeId, array_map('intval', $gradeIds), true)) {
                return false;
            }
        }

        $conditions = $coupon->conditions;
        if (! $this->conditions->matchesTime($conditions, CarbonImmutable::instance($context->now))
            || ! $this->conditions->matchesContext($conditions, $context)
            || ! $this->conditions->matchesAmount($conditions, $amount, $quantity, $context->reads)) {
            return false;
        }

        // 회원별 사용 한도 (발급 행 수 — S23). 비회원은 주문 1건에 1회라 여기서 막지 않는다.
        $limit = (int) $coupon->per_user_limit;
        if ($limit > 0 && $context->userId !== null) {
            $read = fn (): int => $this->issues->getUserUsedCountForCoupon($context->userId, (int) $coupon->id);
            $used = $context->reads?->remember("coupon_used:{$context->userId}:{$coupon->id}", $read) ?? $read();
            if ($used >= $limit) {
                return false;
            }
        }

        return true;
    }

    /**
     * 한 자리의 후보 중 고릅니다 — 중복 가능 묶음 합과 중복 불가 하나 중 큰 쪽.
     *
     * @param  array<int, Coupon>  $coupons  후보
     * @param  float  $base  기준액
     * @param  array<int, float>  $couponBases  쿠폰별 기준액 (적용 범위로 좁힌 값, 없으면 자리 기준액)
     * @param  array<int, int>  $couponQuantities  쿠폰별 걸리는 줄 수량 합 (상품금액 정액 추정용, 없으면 1)
     * @return array<int, Coupon> 선택
     */
    private function chooseForSlot(array $coupons, float $base, array $couponBases = [], array $couponQuantities = []): array
    {
        $combinable = array_values(array_filter($coupons, fn (Coupon $c) => $c->is_combinable));
        $exclusive = array_values(array_filter($coupons, fn (Coupon $c) => ! $c->is_combinable));

        $combinableSum = array_sum(array_map(fn (Coupon $c) => $this->estimate($c, $couponBases[(int) $c->id] ?? $base, $couponQuantities[(int) $c->id] ?? 1), $combinable));
        $bestExclusive = null;
        $bestExclusiveAmount = -1.0;
        foreach ($exclusive as $coupon) {
            $amount = $this->estimate($coupon, $couponBases[(int) $coupon->id] ?? $base, $couponQuantities[(int) $coupon->id] ?? 1);
            if ($amount > $bestExclusiveAmount) {
                $bestExclusive = $coupon;
                $bestExclusiveAmount = $amount;
            }
        }

        if ($bestExclusive !== null && $bestExclusiveAmount > $combinableSum) {
            return [$bestExclusive];
        }

        return $combinable;
    }

    /**
     * 저장하지 않은 임시 발급을 만듭니다 (id = −쿠폰 ID).
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  int|null  $userId  회원 ID
     * @return CouponIssue 임시 발급
     */
    private function temporaryIssue(Coupon $coupon, ?int $userId): CouponIssue
    {
        $issue = new CouponIssue([
            'coupon_id' => $coupon->id,
            'user_id' => $userId,
            'issue_source' => CouponIssueSource::AUTO_APPLY->value,
            'status' => CouponIssueRecordStatus::AVAILABLE,
        ]);
        $issue->id = -1 * (int) $coupon->id;
        $issue->setRelation('coupon', $coupon);
        $issue->setAttribute('auto_applied', true);

        return $issue;
    }
}
