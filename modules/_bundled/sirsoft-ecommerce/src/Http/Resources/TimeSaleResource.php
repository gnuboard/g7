<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Helpers\TimezoneHelper;
use App\Http\Resources\BaseApiResource;
use App\Support\LocalizedValue;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;

/**
 * 타임세일 응답 — 관리자 목록·폼과 공개 목록·상세가 함께 쓴다.
 *
 * 공개 응답(`public` 속성)은 상품 줄 대신 상품 카드(`products` — ProductListResource, 견적 포함)를 싣고 관리용 값(조건·한도
 * 설정 등)을 싣지 않는다.
 */
class TimeSaleResource extends BaseApiResource
{
    /**
     * 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 응답
     */
    public function toArray(Request $request): array
    {
        /** @var TimeSale $sale */
        $sale = $this->resource;
        $status = $sale->status();
        $isPublic = (bool) $sale->getAttribute('public_view');

        $base = [
            'id' => (int) $sale->id,
            'name' => $isPublic ? $sale->getLocalizedName() : $sale->name,
            'name_localized' => $sale->getLocalizedName(),
            'description' => $isPublic ? LocalizedValue::pick($sale->description, app()->getLocale()) : $sale->description,
            // audit:allow datetime-display-user-timezone reason: ISO8601(오프셋 포함) API 기계값 — 표시는 *_display
            'starts_at' => $sale->starts_at?->toIso8601String(),
            // audit:allow datetime-display-user-timezone reason: ISO8601(오프셋 포함) API 기계값 — 표시는 *_display
            'ends_at' => $sale->ends_at?->toIso8601String(),
            'starts_at_display' => TimezoneHelper::toSiteDateTimeString($sale->starts_at),
            'ends_at_display' => TimezoneHelper::toSiteDateTimeString($sale->ends_at),
            'status' => $status,
            'status_label' => __('sirsoft-ecommerce::enums.time_sale_status.'.$status),
            // 진행 중이면 끝날 때까지 남은 초 — 관리자 목록 상태 칸 「남은 시간」(V1). 그 밖에는 null
            'remaining_seconds' => $status === TimeSale::STATUS_ONGOING && $sale->ends_at !== null ? max(0, (int) now()->diffInSeconds($sale->ends_at, false)) : null,
            'badge_text' => $isPublic ? LocalizedValue::pick($sale->badge_text, app()->getLocale()) : $sale->badge_text,
            'quota_mode' => $sale->quota_mode,
            // 관리자 목록에서만 계산해 싣는다(한정 수량 세일) — 그 밖에는 null
            'quota_total' => $sale->getAttribute('quota_total') !== null && $sale->getAttribute('quota_remaining') !== null ? (int) $sale->getAttribute('quota_total') : null,
            'quota_remaining' => $sale->getAttribute('quota_remaining') !== null ? (int) $sale->getAttribute('quota_remaining') : null,
            'per_user_limit' => $sale->per_user_limit,
            'allow_guest' => (bool) $sale->allow_guest,
            'products_count' => (int) ($sale->products_count ?? ($sale->relationLoaded('products') ? $sale->products->count() : 0)),
        ];

        if ($isPublic) {
            return $base + [
                'subscribed' => (bool) $sale->getAttribute('subscribed'),
                'notify_enabled' => (bool) $sale->notify_enabled,
                'products' => ProductListResource::collection(collect($sale->getAttribute('public_products') ?? []))->resolve($request),
            ];
        }

        return $base + [
            'is_visible' => (bool) $sale->is_visible,
            // 관리자 목록의 「알림 신청 인원」 열 (V1) — 목록 조회가 셀 때만(withCount) 싣는다
            'subscriptions_count' => $sale->getAttribute('subscriptions_count') !== null ? (int) $sale->getAttribute('subscriptions_count') : null,
            'discount_type' => $sale->discount_type,
            'grade_rates' => $sale->grade_rates ?? [],
            'conditions' => $sale->conditions,
            'exclusive' => (bool) $sale->exclusive,
            'coupon_blocked' => (bool) $sale->coupon_blocked,
            'sold_out_action' => $sale->sold_out_action,
            'notify_enabled' => (bool) $sale->notify_enabled,
            'rounding' => $sale->rounding,
            'products' => $this->when($sale->relationLoaded('products'), fn () => $sale->products->map(fn ($row) => [
                'product_id' => (int) $row->product_id,
                'name' => $row->product?->getLocalizedName(),
                'product_code' => $row->product?->product_code,
                'thumbnail_url' => $row->product?->getThumbnailUrl(),
                'selling_price' => $row->product?->selling_price,
                'discount_type' => $row->discount_type,
                'sale_price' => $row->sale_price,
                'discount_rate' => $row->discount_rate,
                'discount_amount' => $row->discount_amount,
                'max_discount_amount' => $row->max_discount_amount,
                'quota' => $row->quota,
                'sort_order' => (int) $row->sort_order,
            ])->values()->all()),
            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 행 단위 권한 메타(관리자 목록의 [수정]·[삭제]·[복사]).
     *
     * @return array<string, string> 권한 키 → 권한 식별자
     */
    protected function abilityMap(): array
    {
        if ((bool) $this->resource->getAttribute('public_view')) {
            return [];
        }

        return [
            'can_update' => 'sirsoft-ecommerce.time-sales.update',
            'can_delete' => 'sirsoft-ecommerce.time-sales.delete',
            'can_create' => 'sirsoft-ecommerce.time-sales.create',
        ];
    }
}
