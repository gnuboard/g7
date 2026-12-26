<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ProductSalesStatus;
use Modules\Sirsoft\Ecommerce\Http\Middleware\ResolveShippingCountry;
use Modules\Sirsoft\Ecommerce\Http\Resources\Concerns\MasksPhoneInquiryPrice;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Services\PurchaseEligibilityService;

/**
 * 장바구니 아이템 리소스
 *
 * Cart 모델을 기반으로 주문 아이템 정보를 반환합니다.
 */
class CartItemResource extends BaseOrderItemResource
{
    use MasksPhoneInquiryPrice;

    /**
     * 리소스를 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array 장바구니 아이템 정보
     */
    public function toArray(Request $request): array
    {
        $product = $this->relationLoaded('product') ? $this->product : null;
        $productOption = $this->relationLoaded('productOption') ? $this->productOption : null;

        $additionalOptions = $this->resolveAdditionalOptions($product, $this->additional_option_selections ?? []);
        $additionalOptionsUnitTotal = array_sum(array_column($additionalOptions, 'price_adjustment'));

        $result = [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_option_id' => $this->product_option_id,
            'quantity' => $this->quantity,
            'additional_options' => $additionalOptions,
            'additional_options_total' => $additionalOptionsUnitTotal,
            'created_at' => $this->formatDateTimeStringForUser($this->created_at),
            'updated_at' => $this->formatDateTimeStringForUser($this->updated_at),

            // 상품 정보
            'product' => $product ? $this->formatProductInfo($product) : null,

            // 옵션 정보
            'product_option' => $productOption ? $this->formatOptionInfo($productOption) : null,

            // 판매 가능 여부 플래그 (U13②/U4 — 비정상 항목은 합계 제외되며 프론트가 구분 표시)
            'available' => $product ? ($product->isPurchasable() && (! $productOption || $productOption->is_active)) : false,
            'unavailable_reason' => $product ? $this->resolveUnavailableReason($product, $productOption) : null,

            // 등급 전용 상품 — {min_grade_name, mode, purchasable}. 지금 등급으로 못 사면 주문에서 빠지고(TempOrderService
            // grade_restricted) 화면은 체크를 막고 「○○ 등급부터 구매할 수 있어요 — 주문에서 빠집니다」 를 보인다. 최소 등급이 없으면 null
            'grade_restriction' => $product
                ? app(PurchaseEligibilityService::class)->gradeRestrictionOf($product, Auth::id() !== null ? (int) Auth::id() : null)
                : null,

            // 선택된 배송국가로 배송 가능한지 (D1 — layer 1, 카트 표시/주문 차단 플래그)
            'is_shippable_to_selected_country' => $product
                ? $this->isShippableToSelectedCountry($product)
                : false,
            'selected_shipping_country' => ResolveShippingCountry::getCountry(),
            // 담을 때와 지금 판매가 할인 뒤 단가가 다르면 {from, to} (세일이 끝나 가격이 바뀐 줄 안내)
            'price_changed' => $this->resource->priceChange !== null ? [
                'from' => $this->roundToOrderCurrency($this->resource->priceChange['from']),
                'from_formatted' => $this->formatOrderCurrency($this->resource->priceChange['from']),
                'to' => $this->roundToOrderCurrency($this->resource->priceChange['to']),
                'to_formatted' => $this->formatOrderCurrency($this->resource->priceChange['to']),
            ] : null,
            // 어느 할인이 얼마인지 — 줄마다 규칙 이름·등급 이름·금액(기준 통화 + 통화별)
            'sale_discounts' => $this->formatSaleDiscountLines($this->resource->saleDiscountLines),
        ];

        // 계산된 값 (옵션이 로드된 경우에만)
        // 안B: 표시 소계 = (원옵션가 + 추가옵션 단위 합계) × 수량 (D6)
        if ($productOption) {
            $sellingPrice = $productOption->getSellingPrice() + $additionalOptionsUnitTotal;
            $subtotalInfo = $this->formatSubtotalInfo($sellingPrice, $this->quantity);

            $result['subtotal'] = $subtotalInfo['subtotal'];
            $result['subtotal_formatted'] = $subtotalInfo['subtotal_formatted'];
            $result['multi_currency_subtotal'] = $subtotalInfo['multi_currency_subtotal'];
        }

        // 담은 뒤 전화 문의로 바뀐 상품 — 줄은 「구매 불가」로 남고 가격은 싣지 않는다
        return $this->maskPhoneInquiryPrice($result, $product);
    }

    /**
     * 구매 불가 사유를 반환합니다.
     *
     * 판매중이 아니면 판매상태 값(suspended/sold_out/coming_soon), 판매중이지만
     * 전시중지(hidden)면 전시상태 값(hidden), 전화 문의 상품이면 `phone_inquiry`, 구매 가능하면 null 을 반환합니다.
     *
     * 상품은 판매 중이지만 담은 옵션이 판매 중지(비활성)면 판매중지(suspended)로 본다.
     *
     * @param  Product  $product  상품 모델
     * @param  ProductOption|null  $productOption  담은 옵션
     * @return string|null 구매 불가 사유 (구매 가능 시 null)
     */
    protected function resolveUnavailableReason($product, $productOption = null): ?string
    {
        if ($product->isPurchasable()) {
            return ($productOption && ! $productOption->is_active) ? ProductSalesStatus::SUSPENDED->value : null;
        }

        if ($product->sales_status !== ProductSalesStatus::ON_SALE) {
            return $product->sales_status->value;
        }

        // 판매중·전시중인데 살 수 없으면 전화 문의 상품이다
        if ($product->display_status === ProductDisplayStatus::VISIBLE) {
            return 'phone_inquiry';
        }

        return $product->display_status->value;
    }
}
