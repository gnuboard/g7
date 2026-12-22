<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Support\LocalizedValue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Http\Middleware\ResolveShippingCountry;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationReads;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\SaleDiscountLineLabel;

/**
 * 목록·상세 가격 — 기본 옵션 1개만 사는 주문의 상품 금액.
 *
 * 따로 계산하지 않고 주문 계산기(`OrderCalculationService`)에 상품마다 1줄짜리 주문을 넣은 결과를 쓴다. 그래서 확장이 계산기에
 * 건 훅(`sirsoft-ecommerce.calculation.*`)과 판매가 할인 공급자(`sirsoft-ecommerce.sale_discount.providers`)가 표시가에도 그대로
 * 걸린다. 자료는 `CalculationReads` 에 한 번만 읽어 상품 수가 늘어도 조회 수가 늘지 않는다.
 *
 * 쿠폰 적용가(`coupon_price`)는 같은 1개 주문에 회원이 가진 쿠폰과 자동 적용 쿠폰을 가장 유리하게 쓴 금액이다. 어느 쿠폰을 쓸지는
 * 주문서 미리 선택과 같은 `BestCouponSelector` 가 고른다. 배송비 쿠폰과 「상품 화면에 반영」을 끈 쿠폰은 넣지 않는다.
 *
 * 최소 금액·기기·배송 국가·생일 조건은 보는 사람의 값으로 판정하고, 결제수단 조건은 고르기 전이라 넣지 않는다. 등급 할인은
 * 로그인 회원에게만 넣고(S29), 등급 정책 `show_grade_price` 를 끄면 회원도 등급 없이 계산한다(D37). 금액 확정은 주문서가 한다.
 */
class PriceQuoteService
{
    /** 상세에 보일 수량별 금액의 최대 줄 수 */
    private const MAX_QUANTITY_ROWS = 3;

    /**
     * @param  OrderCalculationService  $calculator  주문 계산기
     * @param  ProductOptionRepositoryInterface  $options  상품 옵션 저장소
     * @param  PurchaseEligibilityService  $eligibility  등급 전용 판정
     * @param  BestCouponSelector  $couponSelector  최대 혜택 쿠폰 찾기
     * @param  AutoCouponResolver  $autoCoupons  자동 적용 쿠폰
     * @param  CouponIssueRepositoryInterface  $couponIssues  쿠폰 발급 저장소
     */
    public function __construct(
        private readonly OrderCalculationService $calculator,
        private readonly ProductOptionRepositoryInterface $options,
        private readonly PurchaseEligibilityService $eligibility,
        private readonly BestCouponSelector $couponSelector,
        private readonly AutoCouponResolver $autoCoupons,
        private readonly CouponIssueRepositoryInterface $couponIssues,
    ) {}

    /**
     * 상품마다 가격 견적·등급 제한을 붙입니다 (`price_quote`·`grade_restriction` 속성).
     *
     * @param  Collection<int, Product>  $products  상품
     * @param  int|null  $viewerId  보는 회원 ID (비회원 null)
     * @param  bool  $withVariants  결제수단별·수량별 금액도 싣는다 (상품 상세 — 상품마다 계산이 늘어 목록에는 쓰지 않는다)
     * @return void 반환값 없음
     */
    public function attach(Collection $products, ?int $viewerId, bool $withVariants = false): void
    {
        $products = $products->filter(fn ($p) => $p instanceof Product)->values();
        if ($products->isEmpty()) {
            return;
        }

        foreach ($products as $product) {
            $product->setAttribute('grade_restriction', $this->eligibility->gradeRestrictionOf($product, $viewerId));
        }

        $priced = $products->filter(fn (Product $p) => (float) $p->selling_price > 0)->values();
        if ($priced->isEmpty()) {
            return;
        }

        try {
            $now = CarbonImmutable::now(TimezoneHelper::getSiteTimezone());
            $reads = new CalculationReads;
            $options = $this->readDefaultOptions($priced, $reads);
            // 확장이 자기 계산에 쓸 상품별 자료를 한 번에 읽어 두는 자리 — 계산 훅에서는 `$input->reads` 로 꺼낸다
            HookManager::doAction('sirsoft-ecommerce.price_quote.preload', $reads, $priced, $viewerId);
            $issues = $this->priceCoupons($viewerId);
            $hiddenAutoCoupons = $this->autoCoupons->candidatesAt($now, $reads)
                ->reject(fn (Coupon $c) => (bool) ($c->show_in_product_price ?? true))
                ->map(fn (Coupon $c) => (int) $c->id)->values()->all();

            foreach ($priced as $product) {
                $input = $this->inputFor($options[(int) $product->id], $viewerId, $now, $reads, $hiddenAutoCoupons);
                $result = $this->couponSelector->select($input, $issues)->result;
                if (($result?->items[0] ?? null) === null) {
                    continue;
                }
                $quote = $this->quoteFrom($result);
                if ($withVariants) {
                    $quote['payment_prices'] = $this->paymentPrices($input, $issues, $result);
                    $quote['quantity_prices'] = $this->quantityPrices($input, $issues, $product);
                }
                $product->setAttribute('price_quote', HookManager::applyFilters(
                    'sirsoft-ecommerce.price_quote.filter_result',
                    $quote,
                    $product,
                    $result,
                    $viewerId
                ));
            }
        } catch (\Throwable $e) {
            // 가격 견적 실패가 목록을 깨지 않는다 — 판매가만 보인다 (주문 금액은 주문서가 확정)
            Log::warning('PriceQuoteService: 가격 견적 실패', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 상품가에 넣을 회원 보유 쿠폰을 읽습니다.
     *
     * @param  int|null  $viewerId  보는 회원 ID
     * @return array<int, CouponIssue> 발급 (배송비 쿠폰과 상품 화면 반영을 끈 쿠폰은 뺀다)
     */
    private function priceCoupons(?int $viewerId): array
    {
        if ($viewerId === null) {
            return [];
        }

        return array_values(array_filter(
            $this->couponIssues->getAvailableCouponsForUser($viewerId),
            fn (CouponIssue $i) => $i->coupon !== null && $i->coupon->target_type !== CouponTargetType::SHIPPING_FEE && (bool) ($i->coupon->show_in_product_price ?? true)
        ));
    }

    /**
     * 결제수단 조건 할인이 있으면 그 결제수단으로 살 때의 금액을 계산합니다.
     *
     * 어느 결제수단을 볼지는 기본 계산이 만난 조건에서 안다 — 확장이 더한 할인 규칙의 결제수단도 들어온다.
     * 주문서가 내놓지 않는 수단(꺼진 수단, 입금 계좌가 없는 무통장입금)의 금액은 싣지 않는다.
     *
     * @param  CalculationInput  $input  1개 주문 입력
     * @param  array<int, CouponIssue>  $issues  상품가에 넣을 쿠폰
     * @param  OrderCalculationResult  $base  결제수단 없이 계산한 결과
     * @return array<int, array{method: string, label: string, price: int|float, discount: int|float}> 더 싼 결제수단 (싼 것부터)
     */
    private function paymentPrices(CalculationInput $input, array $issues, OrderCalculationResult $base): array
    {
        $resolver = app(PaymentMethodResolver::class);
        $filter = app(CheckoutPaymentMethodFilter::class);
        $methods = array_filter($input->reads->paymentMethodHints(), fn (string $m) => $resolver->isOrderable($m) && $resolver->isCustomerSelectable($m));
        $offered = $methods === [] ? [] : array_column(array_filter(
            (array) (app(EcommerceSettingsService::class)->getPublicPaymentSettings()['payment_methods'] ?? []),
            fn ($method) => is_array($method) && ! empty($method['is_active'])
        ), 'id');
        $methods = array_intersect($methods, $offered);
        $rows = [];
        foreach ($methods === [] ? [] : $filter->allowedFor(array_values($methods), $filter->currentCurrency()) as $method) {
            $try = clone $input;
            $try->paymentMethod = $method;
            $price = $this->couponSelector->select($try, $issues)->result->summary->paymentAmount;
            if ($price < $base->summary->paymentAmount) {
                $rows[] = [
                    'method' => $method,
                    'label' => $resolver->label($method),
                    'price' => BaseMoney::tidy($price),
                    'discount' => BaseMoney::tidy($base->summary->paymentAmount - $price),
                ];
            }
        }
        usort($rows, fn (array $a, array $b) => $a['price'] <=> $b['price']);

        return $rows;
    }

    /**
     * 최소 수량 조건 할인이 있으면 그 수량을 살 때의 금액을 계산합니다.
     *
     * 같은 수량을 수량 조건이 없는 것처럼 계산한 금액보다 쌀 때만 싣는다 — 여러 개를 사서 최소 금액이 채워진 할인을
     * 수량 할인으로 보이지 않는다.
     *
     * @param  CalculationInput  $input  1개 주문 입력
     * @param  array<int, CouponIssue>  $issues  상품가에 넣을 쿠폰
     * @param  Product  $product  상품
     * @return array<int, array{quantity: int, total: int|float, unit_price: int|float, discount: int|float}> 수량별 금액 (적은 수량부터)
     */
    private function quantityPrices(CalculationInput $input, array $issues, Product $product): array
    {
        $limit = (int) ($product->max_purchase_qty ?? 0);
        $quantities = array_filter($input->reads->quantityHints(), fn (int $n) => $n > 1 && ($limit <= 0 || $n <= $limit));
        $money = BaseMoney::forBaseCurrency(null, app(CurrencyConversionService::class));
        $rows = [];
        foreach (array_slice($quantities, 0, self::MAX_QUANTITY_ROWS) as $quantity) {
            $try = clone $input;
            $try->items = [new CalculationItem(productId: $input->items[0]->productId, productOptionId: $input->items[0]->productOptionId, quantity: $quantity)];
            $total = $this->couponSelector->select($try, $issues)->result->summary->paymentAmount;
            try {
                $input->reads->limitConditionQuantity($quantity - 1);
                $without = $this->couponSelector->select($try, $issues)->result->summary->paymentAmount;
            } finally {
                $input->reads->limitConditionQuantity(null);
            }
            if ($total < $without) {
                $rows[] = [
                    'quantity' => $quantity,
                    'total' => BaseMoney::tidy($total),
                    'unit_price' => $money->floor($total / $quantity),
                    'discount' => BaseMoney::tidy($without - $total),
                ];
            }
        }

        return $rows;
    }

    /**
     * 상품마다 기본 옵션을 한 번에 읽어 보관함에 담습니다.
     *
     * 응답에 실릴 상품에는 관계를 더하지 않는다 — 계산에는 사본을 쓴다. 활성 옵션이 없는 상품은 추가금 없는 임시 옵션으로 계산한다.
     *
     * @param  Collection<int, Product>  $products  상품
     * @param  CalculationReads  $reads  보관함
     * @return array<int, ProductOption> 상품 ID → 옵션
     */
    private function readDefaultOptions(Collection $products, CalculationReads $reads): array
    {
        $ids = $products->map(fn (Product $p) => (int) $p->id)->unique()->values()->all();
        $reads->expectProducts($ids);
        $copies = (new Product)->newCollection($products->map(fn (Product $p) => clone $p)->all());
        $copies->loadMissing('categories');
        $defaults = $this->options->defaultOptionsByProduct($ids);

        $options = [];
        foreach ($copies as $copy) {
            $productId = (int) $copy->id;
            $option = $defaults->get($productId);
            if ($option === null) {
                $option = new ProductOption(['product_id' => $productId, 'price_adjustment' => 0, 'is_default' => true]);
                $option->id = -$productId;
            }
            $option->setRelation('product', $copy);
            $reads->putOption($option);
            $options[$productId] = $option;
        }

        return $options;
    }

    /**
     * 기본 옵션 1개만 사는 주문의 계산 입력을 만듭니다.
     *
     * @param  ProductOption  $option  옵션
     * @param  int|null  $viewerId  보는 회원 ID
     * @param  CarbonImmutable  $now  판정 시각 (한 응답의 상품이 모두 같은 시각)
     * @param  CalculationReads  $reads  보관함
     * @param  array<int, int>  $optOuts  넣지 않을 자동 적용 쿠폰 ID
     * @return CalculationInput 입력
     */
    private function inputFor(ProductOption $option, ?int $viewerId, CarbonImmutable $now, CalculationReads $reads, array $optOuts): CalculationInput
    {
        return new CalculationInput(
            items: [new CalculationItem(productId: (int) $option->product_id, productOptionId: (int) $option->id, quantity: 1)],
            shippingAddress: new ShippingAddress(countryCode: ResolveShippingCountry::getCountry()),
            userId: $viewerId,
            device: DiscountContext::requestDevice(),
            autoCouponOptOuts: $optOuts,
            saleDiscountContext: [
                'mode' => DiscountContext::MODE_QUOTE,
                'now' => $now->toIso8601String(),
                'without_grade' => ! (bool) module_setting('sirsoft-ecommerce', 'member_grade.show_grade_price', true),
            ],
            reads: $reads,
            priceOnly: true,
        );
    }

    /**
     * 계산 결과를 견적으로 바꿉니다.
     *
     * @param  OrderCalculationResult  $result  1줄 주문의 계산 결과
     * @return array<string, mixed> 견적 {base_price, sale_price, sale_discount, sale_discount_rate, sale_discount_display, sale_badges, coupon_price, coupon_discount, coupon_applied, points_earning}
     */
    private function quoteFrom(OrderCalculationResult $result): array
    {
        $item = $result->items[0];
        $base = (float) $item->subtotal;
        $discount = BaseMoney::tidy($item->saleDiscountAmount);
        $salePrice = max(0, round($base - $discount, BaseMoney::MAX_SCALE));
        // 판매가 할인 뒤에 더 빠진 금액 — 쿠폰과, 확장이 계산기에 더한 할인
        $couponPrice = min($salePrice, max(0, $result->summary->paymentAmount));

        return [
            // 할인 전 금액 — 기본 옵션 추가금을 더한 판매가
            'base_price' => BaseMoney::tidy($base),
            'sale_price' => $salePrice,
            'sale_discount' => $discount,
            'sale_discount_rate' => $base > 0 && $discount > 0 ? (int) round($discount / $base * 100) : 0,
            // 정액이 든 할인은 금액으로 보인다 — 율만이면 rate
            'sale_discount_display' => $this->usesFixedAmount($item->saleDiscounts) ? 'amount' : 'rate',
            'sale_badges' => $this->badges($item->saleDiscounts),
            'coupon_price' => BaseMoney::tidy($couponPrice),
            'coupon_discount' => BaseMoney::tidy($salePrice - $couponPrice),
            'coupon_applied' => $this->appliedCoupons($result),
            // 이 금액으로 샀을 때 쌓일 적립금 (비회원 0)
            'points_earning' => (int) $result->summary->pointsEarning,
        ];
    }

    /**
     * 쿠폰 적용가에 쓴 쿠폰을 반환합니다.
     *
     * @param  OrderCalculationResult  $result  계산 결과
     * @return array<int, array{coupon_id: int, name: string, target_type: string, discount_amount: int|float, auto_applied: bool}> 쿠폰
     */
    private function appliedCoupons(OrderCalculationResult $result): array
    {
        $rows = [];
        foreach ($result->promotions?->getAllCoupons() ?? [] as $coupon) {
            if ($coupon->totalDiscount > 0) {
                $rows[] = [
                    'coupon_id' => $coupon->couponId,
                    'name' => $coupon->name,
                    'target_type' => $coupon->targetType,
                    'discount_amount' => BaseMoney::tidy($coupon->totalDiscount),
                    'auto_applied' => $coupon->autoApplied,
                ];
            }
        }

        return $rows;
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
     * 적용 규칙을 배지 목록으로 바꿉니다 (`{type, discount_display, discount_amount, label, grade_label, grade_badge, badge_text, ends_at, server_time}`).
     *
     * 끝나는 시각이 있는 배지는 응답 순간의 서버 시각(`server_time`)을 함께 싣는다 — 상품 카드가 남은 시간을
     * 고객 기기 시계가 아니라 서버 시각으로 센다(상품 상세의 `server_time` 과 같은 기준).
     *
     * @param  array<int, array<string, mixed>>  $saleDiscounts  줄의 판매가 할인 기록
     * @return array<int, array{type: string, discount_display: string, discount_amount: int|float, label: string, grade_label: string|null, grade_badge: array<string, mixed>|null, badge_text: string|null, ends_at: string|null, server_time: string|null}> 배지
     */
    private function badges(array $saleDiscounts): array
    {
        $badges = [];
        foreach ($saleDiscounts as $entry) {
            $endsAt = $entry['ends_at'] ?? null;
            $badges[] = [
                'type' => (string) $entry['kind'],
                // 그 규칙의 1개 할인액과 보일 방식 — 정액이 들면 금액(amount), 아니면 율(rate)
                'discount_display' => ($entry['basis'] ?? null) === SaleDiscountRule::BASIS_FIXED || ($entry['grade_extra_basis'] ?? null) === SaleDiscountRule::BASIS_FIXED ? 'amount' : 'rate',
                'discount_amount' => BaseMoney::tidy($entry['amount'] ?? 0),
                // 규칙 이름(label)과, 등급이라서 받은 할인이면 그 등급 이름(grade_label)·엠블럼 값(grade_badge)
                ...SaleDiscountLineLabel::of($entry),
                'badge_text' => LocalizedValue::pick($entry['badge_text'] ?? null),
                'ends_at' => $endsAt instanceof \DateTimeInterface ? $endsAt->format(DATE_ATOM) : ($endsAt !== null ? (string) $endsAt : null),
                'server_time' => $endsAt !== null ? now()->toIso8601String() : null,
            ];
        }

        return $badges;
    }
}
