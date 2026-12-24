<?php

// audit:allow api-doc-coverage reason: private 판정 메서드 4개에 누락됐던 `@return` PHPDoc 만 채운 내부 수정이다. 응답 키·타입·조건 모두 불변이라 docs/api 에 반영할 표면 변화가 없다(`api:docgen --scope=module:sirsoft-ecommerce --check` drift 0 확인).

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiResource;
use App\Support\LocalizedValue;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ProductTaxStatus;
use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\HasMultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\Models\ShippingType;
use Modules\Sirsoft\Ecommerce\Services\Calculation\LineAmountAllocator;
use Modules\Sirsoft\Ecommerce\Services\ClaimQuantityGuard;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\ReviewWritePolicy;
use Modules\Sirsoft\Ecommerce\Support\SaleDiscountLineLabel;
use Modules\Sirsoft\Ecommerce\Support\VatCalculator;

/**
 * 주문 옵션 리소스
 */
class OrderOptionResource extends BaseApiResource
{
    use HasMultiCurrencyPrices;

    /**
     * 부모가 주입한 클레임 점유 수량 (null 이면 스스로 구한다)
     */
    protected ?int $claimLockedQuantity = null;

    /**
     * 부모가 주입한 남은 적립 (null 이면 스스로 구한다)
     *
     * @var array{payable: float, allocated: float, root: int}|null
     */
    private ?array $earnState = null;

    /**
     * 비회원 주문의 품목인지 여부 (비회원 주문 응답이 지정)
     */
    private bool $guestOrder = false;

    /**
     * 부모가 한 번에 구한 남은 적립을 주입합니다. (줄마다 주문 전체를 다시 읽지 않게)
     *
     * @param  array{payable: float, allocated: float, root: int}|null  $state  남은 적립
     * @return static 체이닝용 자기 자신
     */
    public function withEarnState(?array $state): static
    {
        $this->earnState = $state;

        return $this;
    }

    /**
     * 비회원 주문의 품목으로 표시합니다.
     *
     * 비회원 주문 상세에는 리뷰 작성 창이 없고 리뷰 저장 API 는 로그인을 요구하므로,
     * guest 역할에 리뷰 작성 권한이 있어도 리뷰 작성 가능으로 내보내지 않는다.
     *
     * @return static 체이닝용 자기 자신
     */
    public function forGuestOrder(): static
    {
        $this->guestOrder = true;

        return $this;
    }

    /**
     * 리소스를 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array 주문 옵션 배열
     */
    public function toArray(Request $request): array
    {
        $listPrice = $this->resource->getSnapshotListPrice();
        $finalAmount = $this->getActualPaymentAmount();

        // reset() 은 참조 인자를 요구하므로 Eloquent overloaded property 를 바로 전달하면
        // "Indirect modification" 경고가 에러로 승격됨. 로컬 변수로 복사 후 사용.
        $productName = $this->product_name;
        $productOptionName = $this->product_option_name;
        $optionName = $this->option_name;
        $locale = app()->getLocale();
        $available = $this->claimAvailableQuantity();
        // 적립 상태(D22): 이 행에 적립 거래가 있는지 + 교환 후속 행이면 원 행 사슬이 이미 받은 적립
        $earnedSelf = (bool) ($this->purchase_earn_transactions_exists ?? false);
        $chainEarned = app(UserMileageService::class)->exchangeChainEarnedPoints($this->resource);
        // 취소·반품완료·교환완료(원 행)는 다시 적립 대상이 되지 않으므로 남은 몫도 0 이다(is_points_earn_cancelled 와 같은 기준).
        // 판정은 실제 지급·주문 합계 「남은 적립 예정」(Q13)과 같은 계산이다.
        $earnState = $this->earnState ?? app(UserMileageService::class)->earnStateOf($this->resource);
        $remainingEarn = $earnState['allocated'];
        // 이미 적립한 상품에서 나뉜 조각은 자기 거래가 없어도 받을 몫이 없다 — 「적립예정」 이라고 말하지 않는다.
        $coveredByFamily = $earnState['payable'] <= 0
            && (float) $this->subtotal_earned_points_amount > 0
            && ! in_array($this->option_status, [OrderStatusEnum::CANCELLED, OrderStatusEnum::RETURNED, OrderStatusEnum::EXCHANGED], true);

        return [
            'id' => $this->id,
            'option_status' => $this->option_status,
            'option_status_label' => $this->option_status ? $this->option_status->label() : null,
            'option_status_variant' => $this->option_status ? $this->option_status->variant() : null,
            // 아이콘 의미 토큰(status-*) — 상품 행 뱃지가 상태 아이콘을 함께 그린다.
            'option_status_icon' => $this->option_status ? $this->option_status->icon() : null,
            'product_id' => $this->product_id,
            'product_option_id' => $this->product_option_id,
            'sku' => $this->sku,
            'product_name' => is_array($productName)
                ? ($productName[$locale] ?? reset($productName) ?: '')
                : ($productName ?? ''),
            'product_option_name' => is_array($productOptionName)
                ? ($productOptionName[$locale] ?? reset($productOptionName) ?: '')
                : ($productOptionName ?? ''),
            'option_name' => is_array($optionName)
                ? ($optionName[$locale] ?? reset($optionName) ?: '')
                : ($optionName ?? ''),
            'quantity' => $this->quantity,
            'shipped_quantity' => $this->shipped_quantity,

            // S1-D16: 진행 중인 클레임이 선점한 수량을 뺀 신청 가능 수량.
            // 관리자 [주문취소] 모달이 수량 상한을 `quantity` 로 묶으면 고객이 먼저
            // 접수한 분을 모르고 고를 수 없는 수를 제시한다 — 서버는 선점을 알고 422 로
            // 거절하므로 운영자는 제출하고 나서야 한도를 알게 된다. 사용자 측
            // `claimable-options` 와 **같은 어휘**를 쓴다 — 두 화면이 다른 이름을 쓰면
            // 한쪽만 고치는 일이 반복된다.
            'available_quantity' => $available,
            'locked_quantity' => max(0, (int) $this->quantity - $available),

            // 재고 적용 여부 (재고 차감 완료 시 true)
            'is_stock_deducted' => (bool) $this->is_stock_deducted,
            // 실제 적립 발생 여부 (해당 옵션에 구매 적립 거래가 발행되었으면 true)
            // withExists('purchaseEarnTransactions') 로 로드된 집계 컬럼 사용 (미로드 경로에서는 false)
            // 교환 후속 행은 원 행이 이미 받은 적립을 이 구매의 적립으로 본다(D22) — 적립 계산과 같은 기준.
            'is_points_earned' => $earnedSelf || $coveredByFamily || ($chainEarned > 0 && $chainEarned >= (float) $this->subtotal_earned_points_amount),
            // S1-D19: 적립이 **끝내 일어나지 않을** 옵션인지.
            // 적립 여부는 두 값(발행됨/아직)으로 읽히지만 도메인 상태는 셋이다 — 취소된
            // 옵션은 `MileageTransactionListener` 가 기적립분을 회수하고
            // `getEarnableOptions` 의 `option_status = 적립트리거` 조건에 영원히 걸리지
            // 않으므로 **어떤 설정에서도 적립 대상이 아니다**. 그런데 화면은 「적립예정」을
            // 말한다 — 지켜질 수 없는 예정이다. 세 번째 상태를 화면이 아니라 여기서 판정한다.
            // 반품완료·교환완료(원 행)도 같다 — 적립 조건(`option_status = 적립트리거`)에 다시 걸리지 않는데 화면은
            // 「적립예정」을 말했다(S3-D20). 교환으로 받은 상품의 적립은 후속 행이 가진다.
            'is_points_earn_cancelled' => in_array($this->option_status, [
                OrderStatusEnum::CANCELLED,
                OrderStatusEnum::RETURNED,
                OrderStatusEnum::EXCHANGED,
            ], true)
                && ! (bool) ($this->purchase_earn_transactions_exists ?? false),
            'unit_price' => $this->roundToOrderCurrency($this->unit_price),
            'unit_price_formatted' => $this->formatOrderCurrency($this->unit_price),
            'subtotal_price' => $this->roundToOrderCurrency($this->subtotal_price),
            'subtotal_price_formatted' => $this->formatOrderCurrency($this->subtotal_price),
            'subtotal_discount_amount' => $this->roundToOrderCurrency($this->subtotal_discount_amount),
            // 비교용 숫자 보조 필드 — decimal:2 캐스트는 JSON 에 문자열("0.00")로 직렬화되어
            // 레이아웃의 `=== 0` strict 비교가 항상 거짓이 된다(무할인 항목 소계 미표시 U19②).
            // 레이아웃이 숫자로 비교하도록 float 값을 함께 노출한다(기존 문자열 필드는 호환 유지).
            'subtotal_discount_amount_value' => (float) $this->subtotal_discount_amount,
            'subtotal_discount_amount_formatted' => $this->formatOrderCurrency($this->subtotal_discount_amount),

            // 정가 (스냅샷 기준)
            'list_price' => $listPrice !== null ? $this->roundToOrderCurrency($listPrice) : null,
            'list_price_formatted' => $listPrice !== null ? $this->formatOrderCurrency($listPrice) : null,

            // 실결제 금액 (할인 후)
            'final_amount' => $this->roundToOrderCurrency($finalAmount),
            'final_amount_formatted' => $this->formatOrderCurrency($finalAmount),

            // 품목 과세 구분 — 주문 시점에 확정한 과세 종류와 그 행의 과세·영세·부가세 몫.
            // 관리자 주문상세 실결제 셀의 「과세: · 부가세: · 영세:」 줄과 품목 배지 재료다(S7 — 종전엔 미노출).
            ...$this->taxBreakdown(),

            // 할인 상세
            'product_coupon_discount_amount' => $this->roundToOrderCurrency($this->product_coupon_discount_amount),
            'product_coupon_discount_amount_formatted' => $this->formatOrderCurrency($this->product_coupon_discount_amount),
            'order_coupon_discount_amount' => $this->roundToOrderCurrency($this->order_coupon_discount_amount),
            'order_coupon_discount_amount_formatted' => $this->formatOrderCurrency($this->order_coupon_discount_amount),
            'coupon_discount_amount' => $this->roundToOrderCurrency($this->coupon_discount_amount),
            'coupon_discount_amount_formatted' => $this->formatOrderCurrency($this->coupon_discount_amount),
            // 판매가 할인 종류별 + 줄별 할인 내역(주문 때 동결한 규칙 줄)
            ...collect(['timesale_discount_amount', 'exhibition_discount_amount', 'grade_discount_amount', 'sale_discount_amount'])
                ->flatMap(fn (string $key) => [
                    $key => $this->roundToOrderCurrency((float) $this->{$key}),
                    $key.'_formatted' => $this->formatOrderCurrency((float) $this->{$key}),
                ])->all(),
            // 판매가 할인 내역 — 저장 스냅샷에 표시용 이름(label: 규칙 이름, grade_label: 등급 이름 — 현재 언어)·주문 통화 금액(amount_formatted)을 붙인다
            'sale_discounts' => array_map(fn ($line) => is_array($line) ? $line + [
                ...SaleDiscountLineLabel::of($line),
                'amount_formatted' => $this->formatOrderCurrency((float) ($line['amount'] ?? 0)),
            ] : $line, array_values((array) (($this->promotions_applied_snapshot ?? [])['sale_discounts'] ?? []))),
            'confirm_source' => $this->confirm_source instanceof \BackedEnum ? $this->confirm_source->value : $this->confirm_source,
            'code_discount_amount' => $this->roundToOrderCurrency($this->code_discount_amount),
            'code_discount_amount_formatted' => $this->formatOrderCurrency($this->code_discount_amount),

            // 마일리지/예치금
            'subtotal_points_used_amount' => $this->roundToOrderCurrency($this->subtotal_points_used_amount),
            'subtotal_points_used_amount_formatted' => $this->formatOrderCurrency($this->subtotal_points_used_amount),
            'subtotal_deposit_used_amount' => $this->roundToOrderCurrency($this->subtotal_deposit_used_amount),
            'subtotal_deposit_used_amount_formatted' => $this->formatOrderCurrency($this->subtotal_deposit_used_amount),
            'subtotal_earned_points_amount' => $this->roundToOrderCurrency($this->subtotal_earned_points_amount),
            'subtotal_earned_points_amount_formatted' => $this->formatEarnedPoints($this->subtotal_earned_points_amount),
            // 지금 확정하면 더 적립될 몫(D22) — 이미 적립된 행은 0, 교환 후속 행은 원 행 사슬의 기적립을 뺀다.
            'remaining_earn_points_amount' => $remainingEarn,
            'remaining_earn_points_amount_formatted' => $this->formatEarnedPoints($remainingEarn),

            // 이 줄에 걸린 쿠폰과 줄 몫 — 화면의 쿠폰 이름 옆 금액. 아래 스냅샷의 쿠폰 금액은 옵션 합계라 줄마다 같다
            'applied_coupons' => $this->appliedCoupons(),

            // 프로모션 스냅샷
            'promotions_applied_snapshot' => $this->promotions_applied_snapshot,

            'product_snapshot' => $this->product_snapshot,
            'option_snapshot' => $this->option_snapshot,

            // 추가옵션 (주문 시점 스냅샷 — 관리자 수정/삭제와 무관하게 고정 표시 D8/D14)
            'additional_options' => $this->formatAdditionalOptionsSnapshot($locale),
            'additional_options_total' => $this->roundToOrderCurrency((float) $this->additional_options_total),
            'additional_options_total_formatted' => $this->formatOrderCurrency((float) $this->additional_options_total),
            'mc_additional_options_total' => $this->formatStoredMultiCurrency($this->mc_additional_options_total),

            'thumbnail_url' => $this->product_snapshot['thumbnail_url'] ?? null,
            'parent_option_id' => $this->parent_option_id,
            'source_option_id' => $this->source_option_id,
            'source_type' => $this->source_type,

            // 배송 정보 (첫 번째 배송 레코드 기준)
            'shipping_policy_name' => $this->whenLoaded('shippings', function () {
                return $this->shippings->first()?->delivery_policy_snapshot['policy_name'] ?? null;
            }),
            'shipping_type_label' => $this->whenLoaded('shippings', function () {
                $shippingType = $this->shippings->first()?->shipping_type;

                return $shippingType
                    ? ShippingType::getCachedByCode($shippingType)?->getLocalizedName()
                    : null;
            }),
            'shipping_method_label' => $this->whenLoaded('shippings', function () {
                $shipping = $this->shippings->first();
                if (! $shipping) {
                    return null;
                }

                $snapshot = $shipping->delivery_policy_snapshot;
                $method = $snapshot['shipping_method'] ?? null;
                if (! $method) {
                    return null;
                }

                if ($method === 'custom') {
                    $name = $snapshot['custom_shipping_name'] ?? null;
                    if (is_array($name)) {
                        $locale = app()->getLocale();

                        return LocalizedValue::pick($name, $locale);
                    }

                    return null;
                }

                return ShippingType::getCachedByCode($method)?->getLocalizedName();
            }),
            // 배송비는 행들의 합 — 병합 이전분으로 배송 행이 여럿이면 재계산이 id 가 가장 작은 행에만 몫을
            // 쓰고 나머지는 0 으로 둔다(S-Q26-b). 첫 행만 읽으면 0 행이 앞설 때 몫이 사라진다.
            'shipping_amount' => $this->whenLoaded('shippings', function () {
                return $this->roundToOrderCurrency((float) $this->shippings->sum('total_shipping_amount'));
            }),
            'shipping_amount_formatted' => $this->whenLoaded('shippings', function () {
                return $this->formatOrderCurrency((float) $this->shippings->sum('total_shipping_amount'));
            }),
            'carrier_name' => $this->whenLoaded('shippings', function () {
                return $this->shippings->first()?->carrier?->getLocalizedName();
            }),
            'tracking_number' => $this->whenLoaded('shippings', function () {
                return $this->shippings->first()?->tracking_number;
            }),
            'tracking_url' => $this->whenLoaded('shippings', function () {
                return $this->shippings->first()?->getTrackingUrl();
            }),

            // 다중 통화 (주문 시점 스냅샷)
            'mc_unit_price' => $this->formatStoredMultiCurrency($this->mc_unit_price),
            'mc_subtotal_price' => $this->formatStoredMultiCurrency($this->mc_subtotal_price),
            'mc_final_amount' => $this->formatStoredMultiCurrency($this->mc_final_amount),
            'mc_product_coupon_discount_amount' => $this->formatStoredMultiCurrency($this->mc_product_coupon_discount_amount),
            'mc_order_coupon_discount_amount' => $this->formatStoredMultiCurrency($this->mc_order_coupon_discount_amount),
            'mc_coupon_discount_amount' => $this->formatStoredMultiCurrency($this->mc_coupon_discount_amount),
            'mc_code_discount_amount' => $this->formatStoredMultiCurrency($this->mc_code_discount_amount),
            'mc_subtotal_points_used_amount' => $this->formatStoredMultiCurrency($this->mc_subtotal_points_used_amount),
            'mc_subtotal_deposit_used_amount' => $this->formatStoredMultiCurrency($this->mc_subtotal_deposit_used_amount),

            // 구매확정/리뷰 관련
            // confirmed_at 은 화면 표시용이 아닌 클라이언트 계산용(리뷰 작성 기한 등) ISO8601 머신값
            'confirmed_at' => $this->confirmed_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: machine ISO8601 for client-side calc, not a display field
            'can_confirm' => $this->calculateCanConfirm(),
            'can_write_review' => $this->calculateCanWriteReview(),
            // 구매확정 + 미작성 상태인데 작성 기한만 지나 리뷰를 쓸 수 없는 경우 true
            // (버튼이 사라진 이유를 사용자에게 안내하기 위한 플래그)
            'review_deadline_passed' => $this->calculateReviewDeadlinePassed(),
            'has_review' => $this->review !== null,
        ];
    }

    /**
     * 이 줄에 걸린 쿠폰마다 줄이 받은 할인액을 만듭니다.
     *
     * 저장된 줄 할인액을 나누므로 줄을 나누기 전에 만든 주문과 일부 취소로 갈라진 줄에도 맞는다.
     *
     * @return array<int, array{coupon_issue_id: int, name: string, target_type: string, discount_amount: int|float, discount_amount_formatted: string}> 쿠폰별 줄 몫
     */
    private function appliedCoupons(): array
    {
        $coupons = (array) (($this->promotions_applied_snapshot ?? [])['coupons'] ?? []);
        if ($coupons === []) {
            return [];
        }

        return array_map(fn (array $coupon) => $coupon + [
            'discount_amount_formatted' => $this->formatOrderCurrency($coupon['discount_amount']),
        ], LineAmountAllocator::couponShares(
            $coupons,
            BaseMoney::tidy($this->product_coupon_discount_amount),
            BaseMoney::tidy($this->order_coupon_discount_amount),
            $this->order !== null ? BaseMoney::forOrder($this->order) : BaseMoney::forBaseCurrency(),
        ));
    }

    /**
     * 추가옵션 스냅샷을 표시용으로 변환합니다.
     *
     * 주문 시점 동결된 additional_options_snapshot 의 다국어 이름/추가금을
     * 현재 로케일로 해석합니다 (관리자 수정/삭제와 무관 — D8).
     *
     * @param  string  $locale  현재 로케일
     * @return array<int, array{additional_option_id: int, value_id: int, name: string, price_adjustment: int, custom_text: string}>
     */
    private function formatAdditionalOptionsSnapshot(string $locale): array
    {
        $snapshot = $this->additional_options_snapshot ?? [];

        if (! is_array($snapshot) || empty($snapshot)) {
            return [];
        }

        $result = [];
        foreach ($snapshot as $entry) {
            $name = $entry['name'] ?? '';
            if (is_array($name)) {
                $name = LocalizedValue::pick($name, $locale) ?? '';
            }

            $result[] = [
                'additional_option_id' => (int) ($entry['additional_option_id'] ?? 0),
                'value_id' => (int) ($entry['value_id'] ?? 0),
                'name' => (string) $name,
                'price_adjustment' => $this->roundToOrderCurrency(BaseMoney::tidy($entry['price_adjustment'] ?? 0)),
                'price_adjustment_formatted' => $this->formatOrderCurrency(BaseMoney::tidy($entry['price_adjustment'] ?? 0)),
                // 직접입력 텍스트 (주문 시점 동결 — 없으면 빈 문자열)
                'custom_text' => (string) ($entry['custom_text'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * 구매확정 가능 여부 계산
     *
     * @return bool 판정 결과
     */
    private function calculateCanConfirm(): bool
    {
        $confirmableStatuses = module_setting(
            'sirsoft-ecommerce',
            'order_settings.confirmable_statuses',
            ['shipping', 'delivered']
        );

        return in_array($this->option_status->value, $confirmableStatuses)
            && PermissionHelper::check('sirsoft-ecommerce.user-orders.confirm');
    }

    /**
     * 리뷰 작성 가능 여부 계산
     *
     * 마감일 계산은 ProductReviewService::canWrite 와 동일한 기준을 사용한다
     * (confirmed_at + N일 경계 비교, N=0 은 무제한). 버튼 노출과 제출 검증의
     * 판정이 어긋나지 않도록 단일 기준으로 통일.
     *
     * @return bool 판정 결과
     */
    private function calculateCanWriteReview(): bool
    {
        // 리뷰는 회원만 쓴다 — 비회원 주문(user_id 없음)의 품목은 권한과 무관하게 false
        if ($this->guestOrder
            || ($this->resource->relationLoaded('order') && $this->resource->order !== null && $this->resource->order->user_id === null)) {
            return false;
        }

        if ($this->option_status !== OrderStatusEnum::CONFIRMED) {
            return false;
        }

        if ($this->isReviewDeadlinePassed()) {
            return false;
        }

        if ($this->review !== null) {
            return false;
        }

        return PermissionHelper::check('sirsoft-ecommerce.user-reviews.write');
    }

    /**
     * 리뷰 작성 기한 만료 안내 노출 여부 계산
     *
     * 구매확정 + 미작성 상태에서 작성 기한만 지나 리뷰를 쓸 수 없는 경우 true.
     * (리뷰 작성 버튼이 사라진 이유를 사용자에게 안내하기 위한 플래그)
     *
     * @return bool 판정 결과
     */
    private function calculateReviewDeadlinePassed(): bool
    {
        if ($this->option_status !== OrderStatusEnum::CONFIRMED) {
            return false;
        }

        if ($this->review !== null) {
            return false;
        }

        return $this->isReviewDeadlinePassed();
    }

    /**
     * 구매확정 시점 기준 리뷰 작성 기한이 지났는지 판정
     *
     * 판정 규칙은 ReviewWritePolicy 단일 SSoT 를 따른다 — 화면 표시(이 리소스)와
     * 실제 저장 가능 여부(ProductReviewService::canWrite)가 어긋나지 않도록 한다.
     *
     * @return bool 판정 결과
     */
    private function isReviewDeadlinePassed(): bool
    {
        return ReviewWritePolicy::isDeadlinePassed($this->confirmed_at);
    }

    /**
     * 클레임 선점을 반영한 신청 가능 수량을 반환합니다. (S1-D16)
     *
     * 산정은 `ClaimQuantityGuard` 가 소유한다 — 사용자 측 `claimable-options` 와 같은
     * 계산을 써야 두 화면이 같은 수를 말한다.
     *
     * @return int 신청 가능 수량
     */
    private function claimAvailableQuantity(): int
    {
        if ($this->claimLockedQuantity !== null) {
            return max(0, (int) $this->quantity - $this->claimLockedQuantity);
        }

        return app(ClaimQuantityGuard::class)->availableQuantity($this->resource);
    }

    /**
     * 부모가 한 번에 구한 클레임 점유 수량을 주입합니다. (옵션당 3쿼리 방지)
     *
     * 주문 상세처럼 옵션을 여러 개 그리는 부모는 `ClaimQuantityGuard::lockedQuantities()` 로 점유
     * 수량을 한 번에 구해 넘긴다 — 주입이 없으면(단건 경로) 종전처럼 스스로 구한다. 산정은 같은
     * 가드가 소유하므로 두 경로의 숫자가 갈리지 않는다.
     *
     * @param  int|null  $lockedQuantity  활성 클레임 점유 수량 (null 이면 스스로 구한다)
     * @return static 자기 자신
     */
    public function withClaimLockedQuantity(?int $lockedQuantity): static
    {
        $this->claimLockedQuantity = $lockedQuantity;

        return $this;
    }

    /**
     * 옵션 컬렉션의 클레임 점유 수량을 한 번에 구합니다. (부모 리소스 공용)
     *
     * @param  iterable  $options  주문옵션 모델 목록
     * @return array<int, int> 주문옵션 ID => 점유 수량
     */
    public static function lockedQuantitiesFor(iterable $options): array
    {
        $ids = [];

        foreach ($options as $option) {
            $ids[] = (int) $option->id;
        }

        return $ids === [] ? [] : app(ClaimQuantityGuard::class)->lockedQuantities($ids);
    }

    /**
     * 이 주문상품 행의 과세 구분 필드를 만듭니다.
     *
     * 과세 행의 부가세는 주문 시점 세율(상품 스냅샷 `tax_rate`)로 그 행의 과세 금액에서 구한다 — 주문 헤더의
     * 부가세가 옵션별 부가세의 합이라 같은 식이다. 영세 행은 과세 금액 전부가 영세 몫이고 부가세는 0 이다.
     *
     * @return array<string, mixed> tax_status·tax_status_label·subtotal_tax/zero_rated/vat_amount(+_formatted)
     */
    private function taxBreakdown(): array
    {
        $status = $this->resource->getEffectiveTaxStatus();
        $taxAmount = (float) $this->subtotal_tax_amount;
        $zeroRated = $status === ProductTaxStatus::ZERO_RATED ? $taxAmount : 0.0;
        $productStatus = ProductTaxStatus::tryFrom((string) ($this->product_snapshot['tax_status'] ?? '')) ?? ProductTaxStatus::TAXABLE;
        $vat = $status === ProductTaxStatus::TAXABLE
            ? (float) VatCalculator::fromTaxableAmount(
                $taxAmount,
                VatCalculator::taxableRate(
                    $productStatus === ProductTaxStatus::TAXABLE,
                    isset($this->product_snapshot['tax_rate']) ? (float) $this->product_snapshot['tax_rate'] : null,
                ),
                $this->order !== null ? BaseMoney::forOrder($this->order) : null,
            )
            : 0.0;

        return [
            'tax_status' => $status->value,
            'tax_status_label' => $status->label(),
            'subtotal_tax_amount' => $this->roundToOrderCurrency($taxAmount),
            'subtotal_tax_amount_formatted' => $this->formatOrderCurrency($taxAmount),
            'subtotal_zero_rated_amount' => $this->roundToOrderCurrency($zeroRated),
            'subtotal_zero_rated_amount_formatted' => $this->formatOrderCurrency($zeroRated),
            'subtotal_vat_amount' => $this->roundToOrderCurrency($vat),
            'subtotal_vat_amount_formatted' => $this->formatOrderCurrency($vat),
            'subtotal_tax_free_amount' => $this->roundToOrderCurrency((float) $this->subtotal_tax_free_amount),
            'subtotal_tax_free_amount_formatted' => $this->formatOrderCurrency((float) $this->subtotal_tax_free_amount),
        ];
    }
}
