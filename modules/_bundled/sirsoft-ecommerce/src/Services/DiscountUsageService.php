<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Helpers\TimezoneHelper;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Enums\DiscountUsageKind;
use Modules\Sirsoft\Ecommerce\Exceptions\OrderAmountChangedException;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleLimitExceededException;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\DiscountUsageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TimeSaleRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;

/**
 * 판매가 할인 사용 원장.
 *
 * 주문 생성 트랜잭션에서 타임세일 한정 수량·1인 한도·회원별 월 한도를 잠금으로 다시 확인하고 `active` 행을 쌓는다. 회원별 월
 * 한도 규칙(판매가 할인·쿠폰 공통 조건)은 할인 금액을 쌓는다. 취소(전체·부분)와 결제대기 자동취소가 푼다. 판정은 캐시가 아니라 원장으로 한다(마일리지 원장과 같은 원칙).
 */
class DiscountUsageService
{
    /**
     * @param  DiscountUsageRepositoryInterface  $usages  원장 저장소
     * @param  TimeSaleRepositoryInterface  $timeSales  타임세일 저장소
     * @param  OrderOptionRepositoryInterface  $orderOptions  주문상품 저장소 (살아 있는 줄 판정)
     * @param  CouponIssueRepositoryInterface  $couponIssues  쿠폰 발급 저장소 (재활성 때 다시 적용된 쿠폰의 월 한도)
     */
    public function __construct(
        private readonly DiscountUsageRepositoryInterface $usages,
        private readonly TimeSaleRepositoryInterface $timeSales,
        private readonly OrderOptionRepositoryInterface $orderOptions,
        private readonly CouponIssueRepositoryInterface $couponIssues,
    ) {}

    /**
     * 비회원 1인 한도 키 (주문서 연락처 이메일 소문자의 해시, S15).
     *
     * @param  string|null  $email  이메일
     * @return string|null 키
     */
    public function guestKey(?string $email): ?string
    {
        $email = $email !== null ? strtolower(trim($email)) : '';

        return $email !== '' ? hash('sha256', $email) : null;
    }

    /**
     * 주문의 판매가 할인 사용을 원장에 남깁니다 — 한정 수량·1인 한도는 잠금으로 다시 센다.
     *
     * @param  int  $orderId  주문 ID
     * @param  OrderCalculationResult  $result  줄 몫으로 나눈 계산 결과 (LineAmountAllocator)
     * @param  array<int, OrderOption>  $createdOptions  줄 순서의 주문상품
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $guestEmail  비회원 연락처 이메일
     * @return void 반환값 없음
     *
     * @throws TimeSaleLimitExceededException 한정 수량·1인 한도 초과
     * @throws OrderAmountChangedException 회원 월 한도를 다른 주문이 먼저 써서 이번 할인이 넘침 (S13)
     */
    public function recordForOrder(int $orderId, OrderCalculationResult $result, array $createdOptions, ?int $userId, ?string $guestEmail): void
    {
        // 규칙 원본 — 키 형식에 기대지 않고 (종류, 규칙 ID) 로 다시 색인한다
        $rules = [];
        foreach ($result->metadata['sale_discount_rules'] ?? [] as $source) {
            if (is_array($source) && isset($source['kind'], $source['rule_id'])) {
                $rules[$source['kind'].':'.(int) $source['rule_id']] = $source;
            }
        }
        $guestKey = $userId === null ? $this->guestKey($guestEmail) : null;
        // 회원 월 한도 기준 달 — 판정(SalePriceDiscountEngine 의 사이트 시간대 now)과 같은 사이트 시간대 달
        $periodKey = now()->setTimezone(TimezoneHelper::getSiteTimezone())->format('Y-m');
        $rows = [];
        $timesaleLines = [];
        $monthChecks = [];

        foreach (array_values($result->items) as $line => $item) {
            $option = $createdOptions[$line] ?? null;
            foreach ($item->saleDiscounts as $entry) {
                $kind = (string) ($entry['kind'] ?? '');
                $ruleId = (int) ($entry['rule_id'] ?? 0);
                $amount = (float) ($entry['amount'] ?? 0);
                if ($ruleId <= 0 || $amount <= 0) {
                    continue;
                }
                $source = $rules[$kind.':'.$ruleId] ?? [];
                $base = [
                    'rule_type' => $kind, 'rule_id' => $ruleId, 'product_id' => $item->productId,
                    'user_id' => $userId, 'guest_key' => $guestKey, 'order_id' => $orderId,
                    'order_option_id' => $option?->id, 'quantity' => $item->quantity,
                ];

                $monthCap = $source['conditions']['max_discount_per_member_month'] ?? null;
                if ($userId !== null && $monthCap !== null && (float) $monthCap > 0) {
                    $rows[] = $base + ['kind' => DiscountUsageKind::MEMBER_MONTH_CAP->value, 'amount' => $amount, 'period_key' => $periodKey];
                    $monthChecks[$kind.':'.$ruleId]['cap'] = (float) $monthCap;
                    $monthChecks[$kind.':'.$ruleId]['amount'] = ($monthChecks[$kind.':'.$ruleId]['amount'] ?? 0) + $amount;
                }

                if ($kind === 'timesale') {
                    $timesaleLines[] = $base + ['source' => $source, 'amount' => $amount];
                }
            }
        }

        // 쿠폰 공통 조건의 회원 월 한도 (쿠폰도 같은 원장)
        if ($userId !== null && $result->promotions !== null) {
            foreach ($result->promotions->getAllCoupons() as $coupon) {
                $monthCap = is_array($coupon->conditions) ? ($coupon->conditions['max_discount_per_member_month'] ?? null) : null;
                if ($monthCap === null || (float) $monthCap <= 0 || $coupon->totalDiscount <= 0 || $coupon->couponId <= 0) {
                    continue;
                }
                $rows[] = [
                    'kind' => DiscountUsageKind::MEMBER_MONTH_CAP->value, 'rule_type' => 'coupon', 'rule_id' => $coupon->couponId,
                    'product_id' => null, 'user_id' => $userId, 'guest_key' => null, 'order_id' => $orderId, 'order_option_id' => null,
                    'quantity' => 1, 'amount' => $coupon->totalDiscount, 'period_key' => $periodKey,
                ];
                $monthChecks['coupon:'.$coupon->couponId]['cap'] = (float) $monthCap;
                $monthChecks['coupon:'.$coupon->couponId]['amount'] = ($monthChecks['coupon:'.$coupon->couponId]['amount'] ?? 0) + $coupon->totalDiscount;
            }
        }

        // 회원 월 한도: 원장 행을 잠그고 이번 달 사용액을 다시 센다 (S13) — 계산 뒤 다른 주문이 먼저 써서 넘치면 금액이 바뀐다
        if ($userId !== null) {
            $this->checkMonthCaps($monthChecks, $userId, $periodKey, $result);
        }

        foreach ($this->checkTimeSales($timesaleLines, $userId, $guestKey) as $row) {
            $rows[] = $row;
        }

        if ($rows !== []) {
            $this->usages->createMany($rows);
        }
    }

    /**
     * 회원 월 한도를 잠금으로 다시 확인합니다.
     *
     * @param  array<string, array{cap: float, amount: float}>  $checks  `종류:규칙ID` → 한도·이번 주문 사용액
     * @param  int  $userId  회원 ID
     * @param  string  $periodKey  월 키 (YYYY-MM)
     * @param  OrderCalculationResult  $result  계산 결과 (금액 변동 안내용)
     * @return void 반환값 없음
     *
     * @throws OrderAmountChangedException 이번 주문까지 합쳐 월 한도를 넘음 — 다시 계산하면 할인이 줄어든다
     */
    private function checkMonthCaps(array $checks, int $userId, string $periodKey, OrderCalculationResult $result): void
    {
        foreach ($checks as $key => $check) {
            [$ruleType, $ruleId] = explode(':', $key, 2);
            $used = $this->usages->activeMonthAmount($ruleType, (int) $ruleId, $userId, $periodKey, true);
            $over = $used + $check['amount'] - $check['cap'];
            if ($over > 0.0001) {
                $stored = $result->summary->finalAmount ?? 0;

                throw new OrderAmountChangedException($stored, BaseMoney::tidy($stored + $over));
            }
        }
    }

    /**
     * 주문(또는 일부 주문상품)의 원장을 풉니다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<int, int>|null  $optionQuantities  주문상품 ID → 수량 (null 이면 전체)
     * @return int 바뀐 행 수
     */
    public function release(int $orderId, ?array $optionQuantities = null): int
    {
        $changed = $this->usages->release($orderId, $optionQuantities);

        // 주문상품이 모두 취소·반품으로 끝났으면 주문 단위 행(쿠폰 월 한도 — 주문상품 없이 걸린 행)도 푼다 (4-D-2·S13).
        // 일부만 끝난 주문은 쿠폰이 재계산된 금액으로 여전히 쓰이고 있어 그대로 둔다.
        if ($optionQuantities !== null && ! $this->orderOptions->hasLiveOptions($orderId)) {
            $changed += $this->usages->release($orderId, null);
        }

        return $changed;
    }

    /**
     * 되살린 주문의 풀린 원장을 한도가 남는 만큼 다시 active 로 돌립니다. (재활성·재결제 복구 공용 — 계획 9-5 P15·S14·INV-9)
     *
     * 판매가 할인 규칙은 주문 스냅샷(promotions_applied_snapshot.sale_discount_rules)으로, 다시 적용된 쿠폰의 주문 단위
     * 월 한도 행은 주문 당시 그 쿠폰의 월 한도로 판정한다.
     *
     * @param  Order  $order  되살린 주문
     * @param  array<int, int>  $liveOptionIds  살아 있는 주문상품 ID
     * @param  array<int, int>  $couponIssueIds  다시 적용된 쿠폰 발급 ID
     * @return int 다시 active 가 된 원장 행 수
     */
    public function reactivateForOrder(Order $order, array $liveOptionIds, array $couponIssueIds): int
    {
        return $this->reactivate(
            (int) $order->id,
            $liveOptionIds,
            (array) (((array) ($order->promotions_applied_snapshot ?? []))['sale_discount_rules'] ?? []),
            $this->couponMonthCaps($order, $couponIssueIds),
        );
    }

    /**
     * 다시 적용할 쿠폰의 회원 월 한도를 주문 당시 조건으로 모읍니다.
     *
     * 운영자가 주문 뒤에 쿠폰 한도를 바꿔도 판매가 할인 규칙과 같이 주문 스냅샷의 조건으로 판정한다. 부분취소 재계산이
     * 스냅샷을 다시 쓰므로 최초 취소 직전 스냅샷이 있으면 그것을 먼저 본다. 스냅샷에 조건 칸이 없는 쿠폰만 지금 조건을 읽는다.
     *
     * @param  Order  $order  주문
     * @param  array<int, int>  $couponIssueIds  쿠폰 발급 ID
     * @return array<int, float|null> 쿠폰 ID → 회원 월 한도 (없으면 null)
     */
    private function couponMonthCaps(Order $order, array $couponIssueIds): array
    {
        $snapshots = [];
        foreach ([$order->promotions_applied_snapshot, ($order->order_meta ?? [])['pre_cancel_snapshot']['promotions_applied_snapshot'] ?? null] as $promotions) {
            foreach (['product_promotions', 'order_promotions'] as $group) {
                foreach ((array) (((array) $promotions)[$group]['coupons'] ?? []) as $applied) {
                    if (is_array($applied) && array_key_exists('conditions', $applied)) {
                        $snapshots[(int) ($applied['coupon_issue_id'] ?? 0)] = $applied;
                    }
                }
            }
        }

        $caps = [];
        foreach ($couponIssueIds as $issueId) {
            $applied = $snapshots[(int) $issueId] ?? null;
            if ($applied !== null && (int) ($applied['coupon_id'] ?? 0) > 0) {
                $cap = is_array($applied['conditions']) ? ($applied['conditions']['max_discount_per_member_month'] ?? null) : null;
                $caps[(int) $applied['coupon_id']] = $cap !== null ? (float) $cap : null;

                continue;
            }
            $coupon = $this->couponIssues->findById((int) $issueId)?->coupon;
            if ($coupon !== null) {
                $cap = is_array($coupon->conditions) ? ($coupon->conditions['max_discount_per_member_month'] ?? null) : null;
                $caps[(int) $coupon->id] = $cap !== null ? (float) $cap : null;
            }
        }

        return $caps;
    }

    /**
     * 재활성된 주문의 풀린 원장을 한도가 남는 만큼 다시 active 로 돌립니다. (계획 9-5 P15 「원장 다시 active(한도 남을 때)」·INV-9)
     *
     * 살아 있는 주문상품에 걸린 released 행과, 다시 적용된 쿠폰의 주문 단위 월 한도 행이 대상이다. 한도는 주문 생성 판정과
     * 같은 원장(잠금)으로 다시 센다 — 한정 수량은 세일 상품 줄의 지금 수량, 1인·월 한도는 주문 스냅샷의 규칙 원본·쿠폰
     * 조건. 한도가 모자라는 행은 released 로 둔다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<int, int>  $liveOptionIds  살아 있는 주문상품 ID
     * @param  array<int, array<string, mixed>>  $saleRules  주문 스냅샷의 규칙 원본 (sale_discount_rules)
     * @param  array<int, float|null>  $couponMonthCaps  다시 적용된 쿠폰 ID → 회원 월 한도 (없으면 null)
     * @return int 다시 active 가 된 행 수
     */
    public function reactivate(int $orderId, array $liveOptionIds, array $saleRules, array $couponMonthCaps = []): int
    {
        [$ids] = $this->reactivatable($orderId, $liveOptionIds, $saleRules, $couponMonthCaps);

        return $ids !== [] ? $this->usages->activate($ids) : 0;
    }

    /**
     * 재결제 복구가 풀린 원장을 한도가 모자라 다 다시 잡지 못하는지 미리 봅니다 (원장은 바꾸지 않는다).
     *
     * 판정은 {@see reactivateForOrder()} 와 같은 규칙·잠금이다. 참이면 재결제 복구를 막는다(`discount_limit_exhausted`).
     *
     * @param  Order  $order  주문
     * @param  array<int, int>  $liveOptionIds  되살릴 주문상품 ID
     * @param  array<int, int>  $couponIssueIds  다시 적용할 쿠폰 발급 ID
     * @return bool 한도가 모자라 다시 잡지 못하는 행이 있으면 true
     */
    public function reactivationShortfall(Order $order, array $liveOptionIds, array $couponIssueIds): bool
    {
        [$ids, $total] = $this->reactivatable(
            (int) $order->id,
            $liveOptionIds,
            (array) (((array) ($order->promotions_applied_snapshot ?? []))['sale_discount_rules'] ?? []),
            $this->couponMonthCaps($order, $couponIssueIds),
        );

        return count($ids) < $total;
    }

    /**
     * 풀린 원장 가운데 한도가 남아 다시 active 로 돌릴 수 있는 행을 고릅니다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<int, int>  $liveOptionIds  살아 있는 주문상품 ID
     * @param  array<int, array<string, mixed>>  $saleRules  주문 스냅샷의 규칙 원본 (sale_discount_rules)
     * @param  array<int, float|null>  $couponMonthCaps  쿠폰 ID → 회원 월 한도
     * @return array{0: array<int, int>, 1: int} [다시 잡을 행 ID, 풀린 대상 행 수]
     */
    private function reactivatable(int $orderId, array $liveOptionIds, array $saleRules, array $couponMonthCaps): array
    {
        $rows = $this->usages->releasedForReactivation($orderId, $liveOptionIds, array_map('intval', array_keys($couponMonthCaps)));
        if ($rows->isEmpty()) {
            return [[], 0];
        }

        $rules = [];
        foreach ($saleRules as $source) {
            if (is_array($source) && isset($source['kind'], $source['rule_id'])) {
                $rules[$source['kind'].':'.(int) $source['rule_id']] = $source;
            }
        }

        $quotaRows = $rows->where('kind', DiscountUsageKind::TIMESALE_QUOTA->value);
        $saleIds = $quotaRows->pluck('rule_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $productIds = $quotaRows->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        $quotas = $this->timeSales->lockQuotas($saleIds, $productIds);
        $quotaUsed = $quotas !== [] ? $this->usages->activeQuantityByRuleProduct(DiscountUsageKind::TIMESALE_QUOTA->value, $saleIds, $productIds, true) : [];
        $perUserUsed = [];
        $monthUsed = [];
        $ids = [];

        foreach ($rows as $row) {
            $quantity = (int) $row->quantity;
            $ruleId = (int) $row->rule_id;

            if ($row->kind === DiscountUsageKind::TIMESALE_QUOTA->value) {
                $key = $ruleId.':'.(int) $row->product_id;
                if (array_key_exists($key, $quotas) && $quotas[$key] !== null) {
                    if ($quantity > (int) $quotas[$key] - (int) ($quotaUsed[$key] ?? 0)) {
                        continue;
                    }
                    $quotaUsed[$key] = ($quotaUsed[$key] ?? 0) + $quantity;
                }
            } elseif ($row->kind === DiscountUsageKind::TIMESALE_PER_USER->value) {
                $limit = $rules['timesale:'.$ruleId]['per_user_limit'] ?? null;
                if ($limit !== null && (int) $limit > 0) {
                    $perUserUsed[$ruleId] ??= $this->usages->activePerUserQuantity($ruleId, $row->user_id !== null ? (int) $row->user_id : null, $row->guest_key, true);
                    if ((int) $limit < $perUserUsed[$ruleId] + $quantity) {
                        continue;
                    }
                    $perUserUsed[$ruleId] += $quantity;
                }
            } elseif ($row->kind === DiscountUsageKind::MEMBER_MONTH_CAP->value && $row->user_id !== null) {
                $cap = $row->rule_type === 'coupon'
                    ? ($couponMonthCaps[$ruleId] ?? null)
                    : ($rules[$row->rule_type.':'.$ruleId]['conditions']['max_discount_per_member_month'] ?? null);
                if ($cap !== null && (float) $cap > 0) {
                    $key = $row->rule_type.':'.$ruleId.':'.$row->period_key;
                    $monthUsed[$key] ??= $this->usages->activeMonthAmount((string) $row->rule_type, $ruleId, (int) $row->user_id, (string) $row->period_key, true);
                    if ($monthUsed[$key] + (float) $row->amount - (float) $cap > 0.0001) {
                        continue;
                    }
                    $monthUsed[$key] += (float) $row->amount;
                }
            }

            $ids[] = (int) $row->id;
        }

        return [$ids, $rows->count()];
    }

    /**
     * 한 주문상품의 활성 원장을 다른 주문상품으로 수량만큼 옮깁니다. (교환품이 교환된 수량의 원장을 잇는다 — 계획 516)
     *
     * @param  int  $fromOptionId  원장을 가진 주문상품 ID
     * @param  int  $toOptionId  받을 주문상품 ID
     * @param  int  $quantity  옮길 수량
     * @param  int  $fromQuantity  원장을 가진 주문상품의 수량
     * @return int 옮긴 원장 행 수
     */
    public function followOption(int $fromOptionId, int $toOptionId, int $quantity, int $fromQuantity): int
    {
        if ($fromOptionId === $toOptionId) {
            return 0;
        }

        return $this->usages->splitOrderOption($fromOptionId, $toOptionId, $quantity, max($fromQuantity, $quantity));
    }

    /**
     * 타임세일 한정 수량·1인 한도를 잠금으로 확인하고 원장 행을 돌려줍니다.
     *
     * @param  array<int, array<string, mixed>>  $lines  타임세일 적용 줄
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $guestKey  비회원 키
     * @return array<int, array<string, mixed>> 원장 행
     *
     * @throws TimeSaleLimitExceededException 초과
     */
    private function checkTimeSales(array $lines, ?int $userId, ?string $guestKey): array
    {
        if ($lines === []) {
            return [];
        }

        $rows = [];
        $saleIds = array_values(array_unique(array_map(fn ($l) => (int) $l['rule_id'], $lines)));
        $productIds = array_values(array_unique(array_map(fn ($l) => (int) $l['product_id'], $lines)));

        // 한정 수량: 세일 상품 줄을 잠그고 원장 활성 수량을 다시 센다 (S14)
        $quotas = $this->timeSales->lockQuotas($saleIds, $productIds);
        $used = $quotas !== [] ? $this->usages->activeQuantityByRuleProduct(DiscountUsageKind::TIMESALE_QUOTA->value, $saleIds, $productIds, true) : [];
        $perUserUsed = [];

        foreach ($lines as $line) {
            $saleId = (int) $line['rule_id'];
            $key = $saleId.':'.$line['product_id'];
            $quantity = (int) $line['quantity'];
            $row = array_diff_key($line, ['source' => true, 'amount' => true]);

            if (array_key_exists($key, $quotas) && $quotas[$key] !== null) {
                $left = (int) $quotas[$key] - (int) ($used[$key] ?? 0);
                if ($quantity > $left) {
                    throw new TimeSaleLimitExceededException('quota', max(0, $left));
                }
                $used[$key] = ($used[$key] ?? 0) + $quantity;
                $rows[] = $row + ['kind' => DiscountUsageKind::TIMESALE_QUOTA->value, 'amount' => 0];
            }

            $limit = $line['source']['per_user_limit'] ?? null;
            if ($limit !== null && (int) $limit > 0 && ($userId !== null || $guestKey !== null)) {
                $perUserUsed[$saleId] ??= $this->usages->activePerUserQuantity($saleId, $userId, $guestKey, true);
                if ((int) $limit < $perUserUsed[$saleId] + $quantity) {
                    throw new TimeSaleLimitExceededException('per_user', (int) $limit);
                }
                $perUserUsed[$saleId] += $quantity;
                $rows[] = $row + ['kind' => DiscountUsageKind::TIMESALE_PER_USER->value, 'amount' => 0];
            }
        }

        return $rows;
    }
}
