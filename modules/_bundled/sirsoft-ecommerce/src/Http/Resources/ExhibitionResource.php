<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Helpers\TimezoneHelper;
use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\ContentMediaOwnerType;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionSectionType;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionImage;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Services\ContentMediaService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionDiscountService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionService;

/**
 * 관리자 기획전 리소스
 *
 * 목록 행(상태·분류·구역 수/상품 수·조회수·주소)과, 구성(tabs·sections)이 실린 상세(수정 폼)를 함께 낸다.
 * 상세의 본문 구역은 운영자가 쓴 모양(원문 `<style>` + 접두사 없는 class)으로 되살려 준다.
 */
class ExhibitionResource extends BaseApiResource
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
            'exhibition_category_id' => $exhibition->exhibition_category_id,
            'category_name' => $exhibition->relationLoaded('category') ? $exhibition->category?->getLocalizedName() : null,
            'title' => $exhibition->title,
            'title_localized' => $exhibition->getLocalizedTitle(),
            'subtitle' => $exhibition->subtitle,
            'subtitle_localized' => $exhibition->getLocalizedSubtitle(),
            'starts_at' => TimezoneHelper::toSiteDateTimeLocalString($exhibition->starts_at),
            'ends_at' => TimezoneHelper::toSiteDateTimeLocalString($exhibition->ends_at),
            'starts_at_formatted' => TimezoneHelper::toSiteDateTimeString($exhibition->starts_at),
            'ends_at_formatted' => TimezoneHelper::toSiteDateTimeString($exhibition->ends_at),
            'after_end' => $exhibition->after_end?->value,
            'after_end_label' => $exhibition->after_end?->label(),
            'is_visible' => (bool) $exhibition->is_visible,
            'status' => $status->value,
            'status_label' => $status->label(),
            'view_count' => (int) $exhibition->view_count,
            'sections_count' => (int) ($exhibition->sections_count ?? ($exhibition->relationLoaded('sections') ? $exhibition->sections->count() : 0)),
            'products_count' => (int) ($exhibition->product_links_count ?? 0),
            'thumbnail_url' => $images->firstWhere('collection', 'thumbnail')?->preview_url,
            'images' => [
                'thumbnail' => $this->imageArray($images->firstWhere('collection', 'thumbnail')),
                'banner_pc' => $this->imageArray($images->firstWhere('collection', 'banner_pc')),
                'banner_mobile' => $this->imageArray($images->firstWhere('collection', 'banner_mobile')),
            ],
            'site_url' => app(ExhibitionService::class)->siteUrl($exhibition),
            'created_at' => TimezoneHelper::toSiteDateTimeString($exhibition->created_at),
            'tabs' => $this->when($exhibition->relationLoaded('tabs'), fn () => $exhibition->tabs->map(fn ($tab) => [
                'key' => (string) $tab->id,
                'id' => (int) $tab->id,
                'name' => $tab->name,
            ])->values()->all()),
            'sections' => $this->when($exhibition->relationLoaded('sections'), fn () => $exhibition->sections
                ->map(fn (ExhibitionSection $section) => $this->sectionArray($exhibition, $section))
                ->values()->all()),
            // 기획전 할인 — 수정 폼(구역을 실은 응답)에만
            'discount' => $this->when($exhibition->relationLoaded('sections'), fn () => $this->discountForm($exhibition)['base']),
            'can_edit_discount' => $this->when($exhibition->relationLoaded('sections'), fn () => $this->discountForm($exhibition)['can_edit']),
            ...$this->resourceMeta($request),
        ];
    }

    /** @var array<string, mixed>|null 기획전 할인 폼 값 (한 응답에 한 번 읽는다) */
    private ?array $discountFormCache = null;

    /**
     * 기획전 할인 폼 값.
     *
     * @param  Exhibition  $exhibition  기획전
     * @return array{base: array<string, mixed>|null, sections: array<int, array<string, mixed>>, can_edit: bool} 폼 값
     */
    private function discountForm(Exhibition $exhibition): array
    {
        return $this->discountFormCache ??= app(ExhibitionDiscountService::class)->forForm((int) $exhibition->id);
    }

    /**
     * 수정 폼에 실을 구역 하나.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  ExhibitionSection  $section  구역
     * @return array<string, mixed> 구역 값
     */
    private function sectionArray(Exhibition $exhibition, ExhibitionSection $section): array
    {
        $type = $section->type;
        $content = null;
        if ($type === ExhibitionSectionType::CONTENT) {
            $content = app(ContentMediaService::class)->presentContent(
                app(ExhibitionService::class)->restoreContent($section),
                $exhibition->isPubliclyVisible(),
                ContentMediaOwnerType::Exhibition,
                (int) $exhibition->id
            );
        }

        $products = $section->relationLoaded('productLinks') ? $section->productLinks : collect();
        $coupons = $section->relationLoaded('couponLinks') ? $section->couponLinks : collect();
        $images = $section->relationLoaded('images') ? $section->images : collect();

        return [
            'key' => (string) $section->id,
            'id' => (int) $section->id,
            'tab_key' => $section->exhibition_tab_id !== null ? (string) $section->exhibition_tab_id : null,
            'type' => $type->value,
            'type_label' => $type->label(),
            'title' => $section->title,
            'content' => $content,
            'initial_count' => (int) $section->initial_count,
            'link_url' => $section->link_url,
            'link_new_window' => (bool) $section->link_new_window,
            'discount' => $this->discountForm($exhibition)['sections'][(int) $section->id] ?? null,
            'product_ids' => $products->pluck('product_id')->map(fn ($id) => (int) $id)->values()->all(),
            'products' => $products->filter(fn ($link) => $link->product !== null)->map(fn ($link) => [
                'product_id' => (int) $link->product_id,
                'product_code' => $link->product->product_code,
                'name' => $link->product->getLocalizedName(),
                'thumbnail_url' => $link->product->getThumbnailUrl(),
                'selling_price' => $link->product->selling_price,
                'sales_status' => $link->product->sales_status?->value,
                'sales_status_label' => $link->product->sales_status?->label(),
                'display_status' => $link->product->display_status?->value,
                'is_listable' => $link->product->isListable() && $link->product->deleted_at === null,
            ])->values()->all(),
            'coupon_ids' => $coupons->pluck('coupon_id')->map(fn ($id) => (int) $id)->values()->all(),
            'coupons' => $coupons->filter(fn ($link) => $link->coupon !== null)->map(fn ($link) => [
                'coupon_id' => (int) $link->coupon_id,
                'name' => $link->coupon->getLocalizedName(),
                'benefit_formatted' => $link->coupon->benefit_formatted,
                'target_type' => $link->coupon->target_type?->value,
                'issue_status' => $link->coupon->issue_status?->value,
            ])->values()->all(),
            'images' => [
                'section_pc' => $this->imageArray($images->firstWhere('collection', 'section_pc')),
                'section_mobile' => $this->imageArray($images->firstWhere('collection', 'section_mobile')),
            ],
        ];
    }

    /**
     * 업로더에 실을 이미지 한 장.
     *
     * @param  ExhibitionImage|null  $image  이미지
     * @return array<string, mixed>|null 이미지 값
     */
    private function imageArray(?ExhibitionImage $image): ?array
    {
        if ($image === null) {
            return null;
        }

        return [
            'id' => (int) $image->id,
            'hash' => $image->hash,
            'collection' => $image->collection,
            'original_filename' => $image->original_filename,
            'mime_type' => $image->mime_type,
            'size' => (int) $image->file_size,
            'download_url' => $image->download_url,
            'preview_url' => $image->preview_url,
            'is_image' => str_starts_with((string) $image->mime_type, 'image/'),
        ];
    }

    /**
     * 행 단위 능력 매핑 (can_*).
     *
     * @return array<string, string> 능력 매핑
     */
    protected function abilityMap(): array
    {
        return [
            'can_update' => 'sirsoft-ecommerce.exhibitions.update',
            'can_delete' => 'sirsoft-ecommerce.exhibitions.delete',
            'can_edit_discount' => 'sirsoft-ecommerce.exhibitions.discount',
        ];
    }
}
