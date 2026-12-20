<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Helpers\TimezoneHelper;
use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;

/**
 * 사용자 기획전 리소스 — 목록 카드와 상세 머리 정보
 *
 * 목록 카드는 대표 상품 3개(`preview_products`)를, 상세는 서비스가 만든 구역 값(`detail`)을 함께 싣는다.
 */
class PublicExhibitionResource extends BaseApiResource
{
    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 기획전
     */
    public function toArray(Request $request): array
    {
        /** @var Exhibition $exhibition */
        $exhibition = $this->resource;
        $status = $exhibition->status();
        $images = $exhibition->relationLoaded('images') ? $exhibition->images : collect();

        return [
            'id' => (int) $exhibition->id,
            'slug' => $exhibition->slug,
            'title' => $exhibition->getLocalizedTitle(),
            'subtitle' => $exhibition->getLocalizedSubtitle(),
            'thumbnail_url' => $images->firstWhere('collection', 'thumbnail')?->preview_url,
            'starts_at' => TimezoneHelper::toUserTimezone($exhibition->starts_at),
            'ends_at' => TimezoneHelper::toUserTimezone($exhibition->ends_at),
            'starts_on' => TimezoneHelper::toSiteDateString($exhibition->starts_at),
            'ends_on' => TimezoneHelper::toSiteDateString($exhibition->ends_at),
            'status' => $status->value,
            'status_label' => $status->label(),
            'is_ended' => $status->value === 'ended',
            'view_count' => (int) $exhibition->view_count,
            'preview_products' => $this->when($exhibition->relationLoaded('previewProducts'), fn () => $exhibition->previewProducts->map(fn ($product) => [
                'id' => (int) $product->id,
                'product_code' => $product->product_code,
                'name' => $product->getLocalizedName(),
                'thumbnail_url' => $product->getThumbnailUrl(),
                'is_phone_inquiry' => (bool) $product->is_phone_inquiry,
                'selling_price' => $product->is_phone_inquiry ? null : $product->selling_price,
                'selling_price_formatted' => $product->is_phone_inquiry ? null : ecommerce_format_price($product->selling_price ?? 0),
                // 판매가 할인 후 가격 — 할인이 없으면 판매가와 같다
                'sale_price' => $product->is_phone_inquiry ? null : ($product->getAttribute('price_quote')['sale_price'] ?? null),
                'sale_price_formatted' => $product->is_phone_inquiry || ! isset($product->getAttribute('price_quote')['sale_price']) ? null : ecommerce_format_price($product->getAttribute('price_quote')['sale_price']),
            ])->values()->all()),
        ];
    }
}
