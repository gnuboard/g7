<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Support\EcommerceScreenUrl;

/**
 * 상품 라벨 API 리소스
 */
class ProductLabelResource extends BaseApiResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return array<string, mixed> 변환된 라벨
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'site_url' => $this->slug ? EcommerceScreenUrl::label((string) $this->slug, absolute: true) : null,
            'color' => $this->color,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'created_at' => $this->formatDateTimeStringForUser($this->created_at),
            'updated_at' => $this->formatDateTimeStringForUser($this->updated_at),

            // 통계 — 목록은 저장소가 withCount 로 실어 오고, 단건 응답만 여기서 한 번 센다(두 키가 같은 값을 쓴다)
            'assignments_count' => $this->assignmentsCount(),
            'products_count' => $this->assignmentsCount(),

            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 연결된 상품 수를 반환합니다.
     *
     * 저장소가 `withCount('assignments')` 로 실어 온 값을 먼저 쓰고, 관계를 이미 읽었으면 그 건수를,
     * 둘 다 없으면(단건 저장·수정 응답) `loadCount` 로 한 번 세어 모델에 남긴다.
     *
     * @return int 연결된 상품 수
     */
    private function assignmentsCount(): int
    {
        if ($this->resource->assignments_count === null) {
            if ($this->resource->relationLoaded('assignments')) {
                return $this->resource->assignments->count();
            }
            $this->resource->loadCount('assignments');
        }

        return (int) $this->resource->assignments_count;
    }

    /**
     * 리소스별 권한 매핑을 반환합니다.
     *
     * @return array<string, string>
     */
    protected function abilityMap(): array
    {
        return [
            'can_create' => 'sirsoft-ecommerce.product-labels.create',
            'can_update' => 'sirsoft-ecommerce.product-labels.update',
            'can_delete' => 'sirsoft-ecommerce.product-labels.delete',
        ];
    }
}
