<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources\Concerns;

use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Enums\GradeRestrictionMode;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\PurchaseEligibilityService;

/**
 * 전화 문의 상품의 가격을 사용자용 응답에서 뺍니다.
 *
 * 화면 글자만 「전화 문의」로 바꾸면 응답 본문과 페이지 소스에 가격이 그대로 남는다. 그래서 값을 null 로 바꿔 내보낸다.
 * 관리자 컨트롤러에 도달한 요청에는 그대로 싣는다(상품 관리 화면은 판매가를 알아야 한다).
 *
 * 상품·옵션의 가격 키를 응답에 새로 실으면 {@see self::phoneInquiryPriceKeys()} 에도 더한다.
 */
trait MasksPhoneInquiryPrice
{
    /**
     * 전화 문의 상품에서 값을 빼는 가격 계열 응답 키를 반환합니다 (상품·옵션·추가옵션·장바구니와 주문서 줄 공통).
     *
     * @return array<int, string> 응답 키 목록
     */
    public static function phoneInquiryPriceKeys(): array
    {
        return [
            // 상품·옵션의 정가와 판매가
            'list_price', 'list_price_formatted', 'multi_currency_list_price',
            'selling_price', 'selling_price_formatted', 'multi_currency_selling_price',
            'final_price', 'final_price_formatted',
            'discount_rate',
            // 판매가 할인 견적 (할인가·할인액·할인율에서 판매가를 짐작할 수 있다)
            'sale_price', 'sale_price_formatted', 'multi_currency_sale_price',
            'sale_discount_rate', 'sale_discount_amount', 'sale_discount_amount_formatted', 'multi_currency_sale_discount_amount',
            // 쿠폰 적용가·적립 예정·결제수단별과 수량별 금액 (모두 판매가에서 나온 값이다)
            'base_price', 'base_price_formatted', 'multi_currency_base_price',
            'coupon_price', 'coupon_price_formatted', 'multi_currency_coupon_price',
            'coupon_discount_amount', 'coupon_discount_amount_formatted', 'multi_currency_coupon_discount_amount',
            'coupon_applied', 'applied_coupons', 'points_earning_formatted', 'payment_prices', 'quantity_prices',
            // 할인 배지(`sale_badges[]`)의 1개 할인액 — 기획전 화면이 보이는 할인율과 함께 쓰면 판매가가 나온다
            'discount_amount', 'discount_amount_formatted', 'multi_currency_discount_amount',
            // 옵션·추가옵션의 추가금 (더한 값으로 판매가를 짐작할 수 있다)
            'price_adjustment', 'price_adjustment_formatted', 'price_adjustment_type', 'multi_currency_price_adjustment',
            // 장바구니 줄의 소계
            'sale_discounts', 'sale_discount_formatted', 'timesale_discount_amount', 'exhibition_discount_amount', 'grade_discount_amount',
            'subtotal', 'subtotal_formatted', 'multi_currency_subtotal', 'additional_options_total',
            // 주문서 줄의 계산 금액 (할인·적립·안분액도 판매가에서 나온 값이다)
            'unit_price', 'unit_price_formatted', 'multi_currency_unit_price',
            'product_coupon_discount_amount', 'product_coupon_discount_formatted', 'multi_currency_product_coupon_discount',
            'code_discount_amount', 'code_discount_formatted',
            'order_coupon_discount_share', 'order_coupon_discount_share_formatted',
            'total_discount', 'total_discount_formatted', 'multi_currency_total_discount',
            'points_used_share', 'points_used_share_formatted', 'points_earning',
            'final_amount', 'final_amount_formatted', 'multi_currency_final_amount',
        ];
    }

    /**
     * 이 응답에서 상품의 가격을 빼야 하는지 반환합니다.
     *
     * @param  mixed  $product  상품 (모델이 아니거나 전화 문의 여부를 읽지 않은 상품이면 false)
     * @return bool 전화 문의 상품이고 관리자 화면의 요청이 아니면 true
     */
    protected function shouldMaskPhoneInquiryPrice(mixed $product): bool
    {
        // 목록 컬렉션은 상품을 리소스로 한 번 싸서 넘긴다 — 싼 채로 견주면 전화 문의 상품의 가격이 그대로 나간다
        while ($product instanceof JsonResource) {
            $product = $product->resource;
        }

        return $product instanceof Product
            && (bool) $product->is_phone_inquiry
            && ! request()->route()?->getController() instanceof AdminBaseController;
    }

    /**
     * 전화 문의 상품이면 응답 배열의 가격 계열 값을 null 로 바꿉니다 (안쪽 배열·리소스까지).
     *
     * @param  array<string|int, mixed>  $data  응답 배열
     * @param  mixed  $product  이 응답의 상품
     * @return array<string|int, mixed> 가격을 뺀 응답 배열 (전화 문의 상품이 아니면 그대로)
     */
    protected function maskPhoneInquiryPrice(array $data, mixed $product): array
    {
        return $this->shouldMaskPhoneInquiryPrice($product) ? $this->withoutPriceValues($data) : $data;
    }

    /**
     * 「숨기기」로 둔 등급 전용 상품이고 보는 사람의 등급이 모자란지 반환합니다.
     *
     * 목록은 {@see Product::scopeVisibleToViewer()} 가 상품째 빼지만 상세 주소 직접 진입은 열린다. 그 화면은 「가격 대신
     * 안내만」 보이므로 응답에서도 가격을 뺀다. 장바구니·주문서 줄은 담을 때 이미 본 값이라 여기에 넣지 않는다.
     *
     * @param  mixed  $product  상품 (모델이 아니면 false)
     * @return bool 가격을 빼야 하면 true
     */
    protected function shouldMaskGradeHiddenPrice(mixed $product): bool
    {
        return $product instanceof Product
            && $product->min_grade_id !== null
            && $product->grade_restriction_mode === GradeRestrictionMode::HIDDEN->value
            && ! request()->route()?->getController() instanceof AdminBaseController
            && ! app(PurchaseEligibilityService::class)->gradeAllows($product, Auth::id() !== null ? (int) Auth::id() : null);
    }

    /**
     * 보는 사람에게 숨긴 등급 전용 상품의 응답에서 가격과 재고 수량을 뺍니다.
     *
     * @param  array<string|int, mixed>  $data  응답 배열
     * @return array<string|int, mixed> 가격과 재고를 뺀 배열
     */
    protected function withoutGradeHiddenValues(array $data): array
    {
        return $this->withoutPriceValues($data, [
            ...self::phoneInquiryPriceKeys(),
            // 재고 수량과 한정 수량 — 화면이 보이지 않는 값이라 응답에도 싣지 않는다 (품절 여부 `is_sold_out` 은 남긴다)
            'stock_quantity', 'safe_stock_quantity', 'time_sale_quota',
        ]);
    }

    /**
     * 배열을 끝까지 훑어 가격 계열 키의 값을 null 로 바꿉니다.
     *
     * @param  array<string|int, mixed>  $data  응답 배열
     * @param  array<int, string>|null  $keys  뺄 키 목록 (null 이면 가격 계열)
     * @return array<string|int, mixed> 가격을 뺀 배열
     */
    private function withoutPriceValues(array $data, ?array $keys = null): array
    {
        $keys ??= self::phoneInquiryPriceKeys();

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $keys, true)) {
                $data[$key] = null;

                continue;
            }

            // 옵션 묶음처럼 아직 풀지 않은 하위 리소스 — 불러오지 않은 관계(MissingValue)는 프레임워크가 뺀다
            if ($value instanceof JsonResource && ! $value->resource instanceof MissingValue && $value->resource !== null) {
                $value = $value->resolve(request());
            } elseif ($value instanceof Collection) {
                $value = $value->all();
            }

            $data[$key] = is_array($value) ? $this->withoutPriceValues($value, $keys) : $value;
        }

        return $data;
    }
}
