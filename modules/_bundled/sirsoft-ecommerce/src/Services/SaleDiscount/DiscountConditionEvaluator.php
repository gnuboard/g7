<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount;

use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationReads;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;

/**
 * 쿠폰·판매가 할인 공통 조건(DiscountConditionSet) 평가기.
 *
 * 조건 형식:
 * ```
 * {targets:{product_ids,category_ids,exhibition_ids,brand_ids,label_ids}, excludes:{product_ids,category_ids,brand_ids},
 *  exclude_already_discounted, period:{from,to}, recurrence:{type,days}, time_window:{from,to}, birthday_month,
 *  min_amount, min_quantity, max_discount_per_order, max_discount_per_member_month, payment_methods, shipping_countries, devices}
 * ```
 *
 * - targets 가 모두 비면 전체 상품, 여러 종류가 차 있으면 OR. excludes 는 대상에서 뺀다. 분류는 하위 분류 포함.
 * - 판정은 세 갈래로 나뉜다: 상품(matchesProduct) · 시각(matchesTime) · 주문 맥락(matchesContext) · 금액(matchesAmount).
 */
class DiscountConditionEvaluator
{
    /**
     * @param  ExhibitionRepositoryInterface  $exhibitions  기획전 저장소 (진행 중 기획전 상품)
     * @param  SaleDiscountSourceRepositoryInterface  $sources  판매가 할인 원천 저장소
     */
    public function __construct(
        protected ExhibitionRepositoryInterface $exhibitions,
        protected SaleDiscountSourceRepositoryInterface $sources,
    ) {}

    /**
     * 조건이 상품 하나에 맞는지 판정합니다.
     *
     * @param  array<string, mixed>|null  $conditions  조건 (null = 조건 없음)
     * @param  array<string, mixed>  $facts  상품 사실 (loadFacts 결과 한 항목)
     * @return bool 대상이면 true
     */
    public function matchesProduct(?array $conditions, array $facts): bool
    {
        if (empty($conditions)) {
            return true;
        }

        $productId = (int) ($facts['product_id'] ?? 0);
        $categoryIds = array_map('intval', (array) ($facts['category_ids'] ?? []));
        $brandId = isset($facts['brand_id']) ? (int) $facts['brand_id'] : null;

        $excludes = (array) ($conditions['excludes'] ?? []);
        if (in_array($productId, $this->ids($excludes['product_ids'] ?? []), true)
            || array_intersect($categoryIds, $this->ids($excludes['category_ids'] ?? [])) !== []
            || ($brandId !== null && in_array($brandId, $this->ids($excludes['brand_ids'] ?? []), true))) {
            return false;
        }

        if (! empty($conditions['exclude_already_discounted']) && ! empty($facts['is_discounted'])) {
            return false;
        }

        $targets = (array) ($conditions['targets'] ?? []);
        $productTargets = $this->ids($targets['product_ids'] ?? []);
        $categoryTargets = $this->ids($targets['category_ids'] ?? []);
        $exhibitionTargets = $this->ids($targets['exhibition_ids'] ?? []);
        $brandTargets = $this->ids($targets['brand_ids'] ?? []);
        $labelTargets = $this->ids($targets['label_ids'] ?? []);

        if ($productTargets === [] && $categoryTargets === [] && $exhibitionTargets === [] && $brandTargets === [] && $labelTargets === []) {
            return true;
        }

        return in_array($productId, $productTargets, true)
            || array_intersect($categoryIds, $categoryTargets) !== []
            || array_intersect(array_map('intval', (array) ($facts['exhibition_ids'] ?? [])), $exhibitionTargets) !== []
            || ($brandId !== null && in_array($brandId, $brandTargets, true))
            || array_intersect(array_map('intval', (array) ($facts['label_ids'] ?? [])), $labelTargets) !== [];
    }

    /**
     * 기간·반복·시간대 조건을 판정합니다 (사이트 시간대).
     *
     * @param  array<string, mixed>|null  $conditions  조건
     * @param  CarbonImmutable  $now  판정 시각 (사이트 시간대)
     * @return bool 지금 적용되면 true
     */
    public function matchesTime(?array $conditions, CarbonImmutable $now): bool
    {
        if (empty($conditions)) {
            return true;
        }

        $period = (array) ($conditions['period'] ?? []);
        if (! empty($period['from']) && $now->lt(CarbonImmutable::parse((string) $period['from'], $now->getTimezone()))) {
            return false;
        }
        if (! empty($period['to']) && $now->gt(CarbonImmutable::parse((string) $period['to'], $now->getTimezone()))) {
            return false;
        }

        $recurrence = (array) ($conditions['recurrence'] ?? []);
        $days = array_map('intval', (array) ($recurrence['days'] ?? []));
        $type = (string) ($recurrence['type'] ?? 'none');
        if ($type === 'monthly_days' && $days !== [] && ! in_array((int) $now->day, $days, true)) {
            return false;
        }
        if ($type === 'weekdays' && $days !== [] && ! in_array((int) $now->dayOfWeekIso, $days, true)) {
            return false;
        }

        $window = (array) ($conditions['time_window'] ?? []);
        if (! empty($window['from']) && ! empty($window['to'])) {
            // audit:allow datetime-display-user-timezone reason: 사이트 시간대 시각의 HH:MM 비교용 기계값 — 화면에 표시하지 않는다
            $hm = $now->format('H:i');
            $from = (string) $window['from'];
            $to = (string) $window['to'];
            $inside = $from <= $to ? ($hm >= $from && $hm < $to) : ($hm >= $from || $hm < $to);
            if (! $inside) {
                return false;
            }
        }

        return true;
    }

    /**
     * 주문 맥락 조건(생일 달·결제수단·배송 국가·기기)을 판정합니다.
     *
     * 목록·상세 가격(quote)은 그 상품 1개만 사는 주문으로 본다 — 생일 달·배송 국가·기기는 보는 사람의 값으로 판정하고,
     * 결제수단은 아직 고르지 않았으므로 불충족이다. 결제수단을 고르기 전(null)의 주문서도 같다(4-H-4).
     *
     * @param  array<string, mixed>|null  $conditions  조건
     * @param  DiscountContext  $context  맥락
     * @return bool 충족하면 true
     */
    public function matchesContext(?array $conditions, DiscountContext $context): bool
    {
        if (empty($conditions)) {
            return true;
        }

        if (! empty($conditions['birthday_month'])
            && ($context->userId === null || $context->birthdayMonth === null || $context->birthdayMonth !== (int) $context->now->month)) {
            return false;
        }

        if (! $context->deferPaymentMethod && ! $this->matchesPaymentMethod($conditions, $context)) {
            return false;
        }

        $countries = array_values(array_filter(array_map('strtoupper', (array) ($conditions['shipping_countries'] ?? []))));
        if ($countries !== [] && ($context->shippingCountry === null || ! in_array(strtoupper($context->shippingCountry), $countries, true))) {
            return false;
        }

        $devices = array_values(array_filter((array) ($conditions['devices'] ?? [])));
        if ($devices !== [] && ($context->device === null || ! in_array($context->device, $devices, true))) {
            return false;
        }

        return true;
    }

    /**
     * 최소 금액·수량 조건을 규칙의 대상 줄 합계로 판정합니다 (판매가 할인 전 소계).
     *
     * @param  array<string, mixed>|null  $conditions  조건
     * @param  int|float  $amount  대상 줄 소계 합
     * @param  int  $quantity  대상 줄 수량 합
     * @param  CalculationReads|null  $reads  자료 보관함 (모자란 최소 수량을 남긴다)
     * @return bool 충족하면 true
     */
    public function matchesAmount(?array $conditions, int|float $amount, int $quantity, ?CalculationReads $reads = null): bool
    {
        if (empty($conditions)) {
            return true;
        }

        // 소수 통화의 줄 합계에는 이진 잔차가 남는다(16.99+17.39+15.62 = 49.99999999999999) — 다듬어서 비교한다
        $amount = BaseMoney::tidy($amount);
        $minAmount = (float) ($conditions['min_amount'] ?? 0);
        $minQuantity = (int) ($conditions['min_quantity'] ?? 0);
        if ($reads !== null) {
            $quantity = $reads->conditionQuantity($quantity);
            if ($minQuantity > $quantity) {
                $reads->hintQuantity($minQuantity);
            }
        }

        return ! (($minAmount > 0 && $amount < $minAmount) || ($minQuantity > 0 && $quantity < $minQuantity));
    }

    /**
     * 결제수단 조건을 판정합니다 (비면 무관, 고르기 전은 불충족 — 4-D-2).
     *
     * 목록·상세 가격은 결제수단 없이 계산하므로 불충족이고, 「○○ 결제 시」 금액은 그 결제수단을 넣어 계산한다.
     *
     * @param  array<string, mixed>|null  $conditions  조건
     * @param  DiscountContext  $context  맥락
     * @return bool 충족하면 true
     */
    public function matchesPaymentMethod(?array $conditions, DiscountContext $context): bool
    {
        $methods = array_values(array_filter((array) ($conditions['payment_methods'] ?? [])));
        if ($methods !== []) {
            $context->reads?->hintPaymentMethods($methods);
        }

        return $methods === [] || ($context->paymentMethod !== null && in_array($context->paymentMethod, $methods, true));
    }

    /**
     * 조건이 결제수단에 따라 달라지는가 (주문서가 결제수단을 고를 때 다시 계산할지 판정, 4-H-4).
     *
     * @param  array<string, mixed>|null  $conditions  조건
     * @return bool 결제수단 조건이 있으면 true
     */
    public function dependsOnPaymentMethod(?array $conditions): bool
    {
        return array_values(array_filter((array) ($conditions['payment_methods'] ?? []))) !== [];
    }

    /**
     * 상품 사실(분류 조상 포함·브랜드·지금 붙은 라벨·진행 중 기획전·이미 할인 중)을 한 번에 모읍니다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  CalculationReads|null  $reads  이 계산의 자료 보관함 — 주면 이미 읽은 상품은 다시 읽지 않는다
     * @return array<int, array<string, mixed>> 상품 ID → 사실
     */
    public function loadFacts(array $productIds, ?CalculationReads $reads = null): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($productIds === []) {
            return [];
        }
        if ($reads !== null) {
            return $reads->facts($productIds, fn (array $ids): array => $this->loadFacts($ids));
        }

        $facts = [];
        $products = $this->sources->productsForFacts($productIds);
        foreach ($products as $product) {
            $categoryIds = [];
            foreach ($product->categories as $category) {
                $path = (string) ($category->path ?? '');
                $ids = $path !== '' ? array_map('intval', explode('/', $path)) : [(int) $category->id];
                $categoryIds = array_merge($categoryIds, $ids);
            }
            $facts[(int) $product->id] = [
                'product_id' => (int) $product->id,
                'brand_id' => $product->brand_id !== null ? (int) $product->brand_id : null,
                'category_ids' => array_values(array_unique($categoryIds)),
                'label_ids' => [],
                'exhibition_ids' => [],
                'is_discounted' => (float) $product->list_price > (float) $product->selling_price,
                'selling_price' => (float) $product->selling_price,
            ];
        }

        foreach ($this->sources->activeLabelAssignments(array_keys($facts)) as $row) {
            $facts[(int) $row->product_id]['label_ids'][] = (int) $row->label_id;
        }

        foreach ($this->exhibitions->ongoingExhibitionIdsByProduct(array_keys($facts)) as $productId => $exhibitionIds) {
            if (isset($facts[(int) $productId])) {
                $facts[(int) $productId]['exhibition_ids'] = array_map('intval', $exhibitionIds);
            }
        }

        return $facts;
    }

    /**
     * ID 목록을 정수 배열로 다듬습니다.
     *
     * @param  mixed  $value  값
     * @return array<int, int> 정수 ID
     */
    private function ids(mixed $value): array
    {
        return array_values(array_filter(array_map('intval', (array) $value), fn (int $id) => $id > 0));
    }
}
