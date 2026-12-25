<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;

/**
 * 판매가 할인 원천 저장소.
 */
class SaleDiscountSourceRepository implements SaleDiscountSourceRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function productsForFacts(array $productIds): Collection
    {
        return Product::query()->whereIn('id', $productIds)->with('categories:id,path')->get(['id', 'brand_id', 'list_price', 'selling_price']);
    }

    /**
     * {@inheritDoc}
     */
    public function activeLabelAssignments(array $productIds): Collection
    {
        return ProductLabelAssignment::query()->currentlyActive()->whereIn('product_id', $productIds)->get(['product_id', 'label_id']);
    }

    /**
     * {@inheritDoc}
     */
    public function productsPricedUpTo(?float $maxPrice, ?array $productIds, bool $gradeDiscountOnly, int $afterId, int $limit): Collection
    {
        return Product::query()
            ->where('id', '>', $afterId)
            ->where('selling_price', '>', 0)
            ->when($maxPrice !== null, fn ($query) => $query->where('selling_price', '<=', $maxPrice))
            ->when($productIds !== null, fn ($query) => $query->whereIn('id', $productIds))
            ->when($gradeDiscountOnly, fn ($query) => $query->where('exclude_grade_discount', false))
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'name', 'product_code']);
    }

    /**
     * {@inheritDoc}
     */
    public function excludedFromGradeDiscount(array $productIds): array
    {
        return Product::query()->whereIn('id', $productIds)->where('exclude_grade_discount', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * {@inheritDoc}
     */
    public function activeGradeRules(int $gradeId): Collection
    {
        return GradeDiscountRule::query()->where('grade_id', $gradeId)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function activeGradeRulesByGrade(array $gradeIds): Collection
    {
        return GradeDiscountRule::query()->whereIn('grade_id', $gradeIds)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get()
            ->groupBy(fn (GradeDiscountRule $rule) => (int) $rule->grade_id);
    }

    /**
     * {@inheritDoc}
     */
    public function ongoingExhibitionLinks(array $productIds): Collection
    {
        return ExhibitionProduct::query()
            ->whereIn('product_id', $productIds)
            ->whereHas('exhibition', fn ($q) => $q->where('is_visible', true)->ongoing())
            ->get(['exhibition_id', 'exhibition_section_id', 'product_id']);
    }

    /**
     * {@inheritDoc}
     */
    public function activeExhibitionDiscounts(array $exhibitionIds): Collection
    {
        return ExhibitionDiscount::query()->whereIn('exhibition_id', $exhibitionIds)->where('is_active', true)->with('exhibition')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function ongoingTimeSaleRows(array $productIds, CarbonImmutable $now): Collection
    {
        return TimeSaleProduct::query()
            ->whereIn('product_id', $productIds)
            // DB 시각은 앱 시간대로 저장된다 — 사이트 시간대 시각을 그대로 넘기면 문자열 비교가 시차만큼 어긋난다
            ->whereHas('timeSale', fn ($q) => $q->where('is_visible', true)->ongoingAt($now->setTimezone((string) config('app.timezone', 'UTC'))))
            ->with('timeSale')
            ->get();
    }
}
