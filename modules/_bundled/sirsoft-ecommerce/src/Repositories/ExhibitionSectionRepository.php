<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCoupon;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionTab;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionSectionRepositoryInterface;

/**
 * 기획전 구성 Repository 구현체
 */
class ExhibitionSectionRepository implements ExhibitionSectionRepositoryInterface
{
    /**
     * ExhibitionSectionRepository 생성자
     *
     * @param  ExhibitionSection  $model  구역 모델
     */
    public function __construct(
        protected ExhibitionSection $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function tabsFor(int $exhibitionId): Collection
    {
        return ExhibitionTab::query()->where('exhibition_id', $exhibitionId)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function saveTab(int $exhibitionId, ?int $tabId, array $data): ExhibitionTab
    {
        $tab = $tabId !== null
            ? ExhibitionTab::query()->where('exhibition_id', $exhibitionId)->whereKey($tabId)->first()
            : null;

        $tab ??= new ExhibitionTab(['exhibition_id' => $exhibitionId]);
        $tab->fill($data);
        $tab->exhibition_id = $exhibitionId;
        $tab->save();

        return $tab;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteTabsExcept(int $exhibitionId, array $keepIds): int
    {
        return ExhibitionTab::query()->where('exhibition_id', $exhibitionId)
            ->when($keepIds !== [], fn ($q) => $q->whereNotIn('id', $keepIds))
            ->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function sectionsFor(int $exhibitionId, bool $withLinks = true): Collection
    {
        return $this->model->newQuery()
            ->when($withLinks, fn ($q) => $q->with([
                'productLinks.product' => fn ($p) => $p->withTrashed()->with('images'),
                'couponLinks.coupon',
                'images',
            ]))
            ->where('exhibition_id', $exhibitionId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findSection(int $exhibitionId, int $sectionId): ?ExhibitionSection
    {
        return $this->model->newQuery()->where('exhibition_id', $exhibitionId)->whereKey($sectionId)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function sectionTypes(int $exhibitionId): array
    {
        return $this->model->newQuery()->where('exhibition_id', $exhibitionId)->get(['id', 'type'])
            ->mapWithKeys(fn (ExhibitionSection $s) => [(int) $s->id => $s->type->value])->all();
    }

    /**
     * {@inheritDoc}
     */
    public function saveSection(int $exhibitionId, ?ExhibitionSection $section, array $data): ExhibitionSection
    {
        $section ??= new ExhibitionSection;
        $section->fill($data);
        $section->exhibition_id = $exhibitionId;
        $section->save();

        return $section;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteSections(array $sectionIds): int
    {
        if ($sectionIds === []) {
            return 0;
        }

        ExhibitionProduct::query()->whereIn('exhibition_section_id', $sectionIds)->delete();
        ExhibitionCoupon::query()->whereIn('exhibition_section_id', $sectionIds)->delete();

        return $this->model->newQuery()->whereIn('id', $sectionIds)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function replaceSectionProducts(int $exhibitionId, int $sectionId, array $productIds): void
    {
        ExhibitionProduct::query()->where('exhibition_section_id', $sectionId)->delete();

        $now = now();
        $rows = [];
        foreach (array_values(array_unique(array_map('intval', $productIds))) as $index => $productId) {
            $rows[] = ['exhibition_id' => $exhibitionId, 'exhibition_section_id' => $sectionId, 'product_id' => $productId, 'sort_order' => $index, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            ExhibitionProduct::query()->insert($chunk);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function replaceSectionCoupons(int $exhibitionId, int $sectionId, array $couponIds): void
    {
        ExhibitionCoupon::query()->where('exhibition_section_id', $sectionId)->delete();

        $now = now();
        $rows = [];
        foreach (array_values(array_unique(array_map('intval', $couponIds))) as $index => $couponId) {
            $rows[] = ['exhibition_id' => $exhibitionId, 'exhibition_section_id' => $sectionId, 'coupon_id' => $couponId, 'sort_order' => $index, 'created_at' => $now, 'updated_at' => $now];
        }
        if ($rows !== []) {
            ExhibitionCoupon::query()->insert($rows);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function deleteAllForExhibition(int $exhibitionId): void
    {
        ExhibitionProduct::query()->where('exhibition_id', $exhibitionId)->delete();
        ExhibitionCoupon::query()->where('exhibition_id', $exhibitionId)->delete();
        $this->model->newQuery()->where('exhibition_id', $exhibitionId)->delete();
        ExhibitionTab::query()->where('exhibition_id', $exhibitionId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteProductLinksByProductId(int $productId): int
    {
        return ExhibitionProduct::query()->where('product_id', $productId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteCouponLinksByCouponId(int $couponId): int
    {
        return ExhibitionCoupon::query()->where('coupon_id', $couponId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function countExhibitionsByProductId(int $productId): int
    {
        return ExhibitionProduct::query()->where('product_id', $productId)->distinct()->count('exhibition_id');
    }
}
