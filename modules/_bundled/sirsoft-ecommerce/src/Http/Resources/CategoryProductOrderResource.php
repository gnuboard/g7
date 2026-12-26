<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

/**
 * 분류 안 상품 순서 줄 리소스
 *
 * 관리자 분류 「상품 순서」 창의 담긴 목록 한 줄이다.
 */
class CategoryProductOrderResource extends BaseApiResource
{
    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 순서 줄
     */
    public function toArray(Request $request): array
    {
        $product = $this->relationLoaded('product') ? $this->product : null;

        return [
            'product_id' => (int) $this->product_id,
            'sort_order' => (int) $this->sort_order,
            'product_code' => $product?->product_code,
            'name' => $product?->getLocalizedName(),
            'thumbnail_url' => $product?->getThumbnailUrl(),
            'sales_status' => $product?->sales_status?->value,
            'sales_status_label' => $product?->sales_status?->label(),
            'display_status' => $product?->display_status?->value,
            'is_listable' => $product?->isListable() ?? false,
        ];
    }
}
