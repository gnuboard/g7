<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SalePriceDiscountEngine;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;

/**
 * 목록·상세 가격.
 *
 * 상품 상세·목록은 계산기를 부르지 않는다 — 판매가 할인 엔진을 가격(quote) 모드로 한 번에 돌려 상품마다 `price_quote` 속성을
 * 붙인다. 주문 맥락 조건(최소 금액·결제수단·배송 국가)이 있는 규칙은 엔진이 quote 모드에서 뺀다. 등급 규칙은 로그인 회원에게만
 * 넣는다(S29) — 비회원·검색봇·SEO 미리 렌더는 비회원 가격만 본다. 등급 정책 `show_grade_price` 를 끄면 회원도 비회원 가격만 본다(D37).
 * 금액 확정은 계산기가 한다.
 */
class PriceQuoteService
{
    /**
     * @param  SalePriceDiscountEngine  $engine  판매가 할인 엔진
     * @param  MemberGradeService  $grades  회원 등급
     * @param  PurchaseEligibilityService  $eligibility  등급 전용 판정
     */
    public function __construct(
        private readonly SalePriceDiscountEngine $engine,
        private readonly MemberGradeService $grades,
        private readonly PurchaseEligibilityService $eligibility,
    ) {}

    /**
     * 상품마다 가격 견적·등급 제한을 붙입니다 (`price_quote`·`grade_restriction` 속성).
     *
     * @param  Collection<int, Product>  $products  상품
     * @param  int|null  $viewerId  보는 회원 ID (비회원 null)
     * @return void 반환값 없음
     */
    public function attach(Collection $products, ?int $viewerId): void
    {
        $products = $products->filter(fn ($p) => $p instanceof Product)->values();
        if ($products->isEmpty()) {
            return;
        }

        foreach ($products as $product) {
            $product->setAttribute('grade_restriction', $this->eligibility->gradeRestrictionOf($product, $viewerId));
        }

        $lines = [];
        foreach ($products as $product) {
            $price = (float) $product->selling_price;
            if ($price <= 0) {
                continue;
            }
            $lines[(int) $product->id] = [
                'product_id' => (int) $product->id,
                'unit_price' => $price,
                'quantity' => 1,
                'selling_price' => $price,
            ];
        }
        if ($lines === []) {
            return;
        }

        // 등급 정책 「상품 화면에 내 등급가 표시」(member_grade.show_grade_price, D37)를 끄면 회원에게도 등급 규칙을 넣지 않는다 —
        // 화면은 비회원 가격만 보이고, 등급 할인은 장바구니·주문서 계산기가 그대로 적용한다.
        $showGradePrice = (bool) module_setting('sirsoft-ecommerce', 'member_grade.show_grade_price', true);
        $context = new DiscountContext(
            userId: $viewerId,
            grade: $viewerId !== null && $showGradePrice ? $this->grades->gradeOf($viewerId) : null,
            now: CarbonImmutable::now(TimezoneHelper::getSiteTimezone()),
            mode: DiscountContext::MODE_QUOTE,
        );

        try {
            $result = $this->engine->apply($lines, $context);
        } catch (\Throwable $e) {
            // 가격 견적 실패가 목록을 깨지 않는다 — 판매가만 보인다 (주문 금액은 계산기가 확정)
            Log::warning('PriceQuoteService: 가격 견적 실패', ['error' => $e->getMessage()]);

            return;
        }

        foreach ($products as $product) {
            $row = $result['lines'][(int) $product->id] ?? null;
            if ($row === null) {
                continue;
            }
            $selling = (float) $product->selling_price;
            $discount = BaseMoney::tidy($row['amount'] ?? 0);
            $product->setAttribute('price_quote', [
                'sale_price' => max(0, round($selling - $discount, BaseMoney::MAX_SCALE)),
                'sale_discount' => $discount,
                'sale_discount_rate' => $selling > 0 && $discount > 0 ? (int) round($discount / $selling * 100) : 0,
                // 정액이 든 할인은 금액으로 보인다 — 율만이면 rate
                'sale_discount_display' => $this->usesFixedAmount($row['sale_discounts'] ?? []) ? 'amount' : 'rate',
                'sale_badges' => $this->badges($row['sale_discounts'] ?? []),
            ]);
        }
    }

    /**
     * 적용 규칙 중 정액(기본 할인 또는 등급 추가 할인)이 있는지 반환합니다.
     *
     * @param  array<int, array<string, mixed>>  $saleDiscounts  줄의 판매가 할인 기록
     * @return bool 정액이 하나라도 있으면 true
     */
    private function usesFixedAmount(array $saleDiscounts): bool
    {
        foreach ($saleDiscounts as $entry) {
            if (($entry['basis'] ?? null) === SaleDiscountRule::BASIS_FIXED || ($entry['grade_extra_basis'] ?? null) === SaleDiscountRule::BASIS_FIXED) {
                return true;
            }
        }

        return false;
    }

    /**
     * 적용 규칙을 배지 목록으로 바꿉니다 (`{type, discount_display, discount_amount, label, ends_at, server_time}`).
     *
     * 끝나는 시각이 있는 배지는 응답 순간의 서버 시각(`server_time`)을 함께 싣는다 — 상품 카드가 남은 시간을
     * 고객 기기 시계가 아니라 서버 시각으로 센다(상품 상세의 `server_time` 과 같은 기준).
     *
     * @param  array<int, array<string, mixed>>  $saleDiscounts  줄의 판매가 할인 기록
     * @return array<int, array{type: string, discount_display: string, discount_amount: int|float, label: string, ends_at: string|null, server_time: string|null}> 배지
     */
    private function badges(array $saleDiscounts): array
    {
        $badges = [];
        foreach ($saleDiscounts as $entry) {
            $name = $entry['rule_name'] ?? null;
            $label = is_array($name)
                ? (string) ($name[app()->getLocale()] ?? $name[config('app.fallback_locale')] ?? reset($name) ?: '')
                : (string) ($name ?? '');
            $endsAt = $entry['ends_at'] ?? null;
            $badges[] = [
                'type' => (string) $entry['kind'],
                // 그 규칙의 1개 할인액과 보일 방식 — 정액이 들면 금액(amount), 아니면 율(rate)
                'discount_display' => ($entry['basis'] ?? null) === SaleDiscountRule::BASIS_FIXED || ($entry['grade_extra_basis'] ?? null) === SaleDiscountRule::BASIS_FIXED ? 'amount' : 'rate',
                'discount_amount' => BaseMoney::tidy($entry['amount'] ?? 0),
                'label' => $label,
                'ends_at' => $endsAt instanceof \DateTimeInterface ? $endsAt->format(DATE_ATOM) : ($endsAt !== null ? (string) $endsAt : null),
                'server_time' => $endsAt !== null ? now()->toIso8601String() : null,
            ];
        }

        return $badges;
    }
}
