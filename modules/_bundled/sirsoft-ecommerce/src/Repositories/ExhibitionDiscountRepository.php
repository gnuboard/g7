<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionDiscountRepositoryInterface;

/**
 * 기획전 할인 저장소.
 */
class ExhibitionDiscountRepository implements ExhibitionDiscountRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function upsert(int $exhibitionId, ?int $sectionId, ?array $values): void
    {
        $query = ExhibitionDiscount::query()->where('exhibition_id', $exhibitionId)
            ->when($sectionId === null, fn ($q) => $q->whereNull('exhibition_section_id'), fn ($q) => $q->where('exhibition_section_id', $sectionId));

        if ($values === null) {
            $query->delete();

            return;
        }

        $row = $query->first() ?? new ExhibitionDiscount(['exhibition_id' => $exhibitionId, 'exhibition_section_id' => $sectionId]);
        $row->fill($values)->save();
    }

    /**
     * {@inheritDoc}
     */
    public function forExhibition(int $exhibitionId): Collection
    {
        return ExhibitionDiscount::query()->where('exhibition_id', $exhibitionId)->orderBy('id')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function dueTransitions(string $edge, CarbonInterface $now): Collection
    {
        $column = $edge === 'start' ? 'started_processed_at' : 'ended_processed_at';
        $at = $edge === 'start' ? 'starts_at' : 'ends_at';

        // 기간: custom 이면 할인 기간, follow 면 기획전 기간
        return ExhibitionDiscount::query()
            ->where('is_active', true)
            ->whereNull($column)
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('period_mode', 'custom')->whereNotNull($at)->where($at, '<=', $now))
                ->orWhere(fn ($w) => $w->where('period_mode', 'follow')->whereHas('exhibition', fn ($e) => $e->whereNotNull($at)->where($at, '<=', $now))))
            ->with('exhibition')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function markProcessed(int $id, string $column): void
    {
        ExhibitionDiscount::query()->whereKey($id)->update([$column => now()]);
    }

    /**
     * {@inheritDoc}
     */
    public function productIds(int $exhibitionId, ?int $sectionId): array
    {
        return ExhibitionProduct::query()->where('exhibition_id', $exhibitionId)
            ->when($sectionId !== null, fn ($q) => $q->where('exhibition_section_id', $sectionId))
            ->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteForExhibition(int $exhibitionId): int
    {
        return ExhibitionDiscount::query()->where('exhibition_id', $exhibitionId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteForSections(array $sectionIds): int
    {
        if ($sectionIds === []) {
            return 0;
        }

        return ExhibitionDiscount::query()->whereIn('exhibition_section_id', $sectionIds)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function removeGradeRates(int $gradeId): int
    {
        $count = 0;
        ExhibitionDiscount::query()->whereNotNull('rates')
            ->select(['id', 'rates'])
            ->chunkById(200, function ($rows) use ($gradeId, &$count) {
                foreach ($rows as $row) {
                    $rates = (array) $row->rates;
                    $kept = array_values(array_filter($rates, fn ($rate) => ! is_array($rate)
                        || ! isset($rate['grade_id']) || (int) $rate['grade_id'] !== $gradeId));
                    if (count($kept) === count($rates)) {
                        continue;
                    }
                    $row->forceFill(['rates' => $kept])->save();
                    $count++;
                }
            });

        return $count;
    }
}
