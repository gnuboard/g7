<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\Product;

/**
 * 고객 화면에 보이는 쿠폰 적용 범위(상품·분류 이름과 수).
 *
 * 쿠폰함과 쿠폰존 카드가 같은 규칙을 쓴다. 상품은 고객이 볼 수 있는 것만 센다(1.4.3) — 숨김·판매중지 상품 이름이 나오지
 * 않게 하는 표시용 거름이며, 쿠폰의 실제 적용 범위·할인 계산은 바꾸지 않는다.
 */
final class CouponScopeSummary
{
    /** 이름을 보이는 최대 수 — 나머지는 「외 N개」 */
    public const NAME_LIMIT = 3;

    /**
     * 쿠폰의 적용 범위를 이름과 수로 요약합니다.
     *
     * @param  Coupon  $coupon  쿠폰 (포함 상품·분류 관계 로드)
     * @return array{included_product_names: array<int, string>, included_product_count: int, included_category_names: array<int, string>, included_category_count: int} 적용 범위
     */
    public static function of(Coupon $coupon): array
    {
        $products = ($coupon->relationLoaded('includedProducts') ? $coupon->includedProducts : collect())
            ->filter(fn ($product) => $product instanceof Product && $product->isListable())
            ->values();
        $categories = $coupon->relationLoaded('includedCategories') ? $coupon->includedCategories : collect();

        return [
            'included_product_names' => $products->take(self::NAME_LIMIT)->map(fn ($p) => $p->getLocalizedName())->values()->all(),
            'included_product_count' => $products->count(),
            'included_category_names' => $categories->take(self::NAME_LIMIT)->map(fn ($c) => $c->getLocalizedName())->values()->all(),
            'included_category_count' => $categories->count(),
        ];
    }
}
