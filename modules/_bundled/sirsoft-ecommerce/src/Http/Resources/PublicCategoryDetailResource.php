<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Fields\CategoryFields;

/**
 * 공개 카테고리 상세 API 리소스
 *
 * 단일 카테고리 조회 시 사용하며, 브레드크럼과 활성 자식 카테고리를 포함합니다.
 */
class PublicCategoryDetailResource extends BaseApiResource
{
    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  요청
     * @return array
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_localized' => $this->getLocalizedName(),
            'description' => $this->description,
            'description_localized' => $this->getLocalizedField('description'),
            'slug' => $this->slug,
            // 분류 추가 항목 — 값(extra_fields)과 이름·보기 글(extra_field_items). 운영자가 적은 항목만
            ...app(CategoryFields::class)->present($this->resource),
            'depth' => $this->depth,
            'parent_id' => $this->parent_id,
            'products_count' => $this->products_count ?? 0,
            'breadcrumb' => $this->getBreadcrumb(),
            // 카테고리 og:image 생산자 — 로드된 images 첫 건의 URL (재쿼리 금지,
            // 로드 여부는 Repository/Service 가 결정 — whenLoaded 단일 가드).
            // module.php seoOpenGraph 의 category.data.thumbnail_url 소비처가 읽는다.
            // 썸네일 기준 API 주소(preview_url) — 직접 URL 이면 og 썸네일(`?size=og`)이 걸리지 않는다.
            'thumbnail_url' => $this->whenLoaded('images', fn () => $this->images->first()?->preview_url, null),
            'images' => $this->whenLoaded('images', function () {
                return $this->images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'hash' => $image->hash,
                        'original_filename' => $image->original_filename,
                        'download_url' => $image->download_url,
                        'preview_url' => $image->preview_url,
                        'alt_text' => $image->alt_text,
                    ];
                });
            }),
            'children' => $this->whenLoaded('activeChildren', function () {
                return $this->activeChildren->map(fn ($child) => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'name_localized' => $child->getLocalizedName(),
                    'slug' => $child->slug,
                    'depth' => $child->depth,
                    'products_count' => $child->products_count ?? 0,
                ]);
            }),
        ];
    }
}
