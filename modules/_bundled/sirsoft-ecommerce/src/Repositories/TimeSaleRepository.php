<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Enums\UserStatus;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleSubscription;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TimeSaleRepositoryInterface;

/**
 * 타임세일 저장소.
 */
class TimeSaleRepository implements TimeSaleRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function lockQuotas(array $timeSaleIds, array $productIds): array
    {
        if ($timeSaleIds === [] || $productIds === []) {
            return [];
        }

        $rows = TimeSaleProduct::query()
            ->whereIn('time_sale_id', $timeSaleIds)
            ->whereIn('product_id', $productIds)
            ->whereHas('timeSale', fn ($q) => $q->where('quota_mode', 'limited'))
            ->whereNotNull('quota')
            ->lockForUpdate()
            ->get(['time_sale_id', 'product_id', 'quota']);

        $map = [];
        foreach ($rows as $row) {
            $map[$row->time_sale_id.':'.$row->product_id] = $row->quota !== null ? (int) $row->quota : null;
        }

        return $map;
    }

    /**
     * {@inheritDoc}
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $now = now();

        return TimeSale::query()
            ->withCount(['products', 'subscriptions'])
            ->withSum('products as quota_total', 'quota')
            ->when(! empty($filters['search']), fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%'))
            ->when(($filters['status'] ?? null) === TimeSale::STATUS_UPCOMING, fn ($q) => $q->where('starts_at', '>', $now))
            ->when(($filters['status'] ?? null) === TimeSale::STATUS_ONGOING, fn ($q) => $q->where('starts_at', '<=', $now)->where('ends_at', '>', $now))
            ->when(($filters['status'] ?? null) === TimeSale::STATUS_ENDED, fn ($q) => $q->where('ends_at', '<=', $now))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            // audit:allow repository-paginate-column-pruning reason: 타임세일 "정의" 목록 — 행 수가 운영자가 만든 세일 수에 묶이고 목록 Resource 가 거의 모든 컬럼을 쓴다
            ->paginate((int) ($filters['per_page'] ?? 20));
    }

    /**
     * {@inheritDoc}
     */
    public function findUpcomingForProduct(int $productId, CarbonInterface $now): ?TimeSale
    {
        return TimeSale::query()
            ->where('is_visible', true)
            ->where('starts_at', '>', $now)
            ->whereHas('products', fn ($q) => $q->where('product_id', $productId))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function publicList(string $status, CarbonInterface $now): Collection
    {
        return TimeSale::query()
            ->where('is_visible', true)
            ->when($status === TimeSale::STATUS_UPCOMING,
                fn ($q) => $q->where('starts_at', '>', $now)->orderBy('starts_at'),
                fn ($q) => $q->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->orderBy('ends_at'))
            ->with(['products' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->limit(50)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function find(int $id): ?TimeSale
    {
        return TimeSale::query()->with(['products' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'products.product'])->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function save(?TimeSale $sale, array $data, ?array $products): TimeSale
    {
        $sale ??= new TimeSale;
        $sale->fill($data)->save();

        if ($products !== null) {
            $keep = [];
            foreach (array_values($products) as $i => $row) {
                $line = TimeSaleProduct::query()->updateOrCreate(
                    ['time_sale_id' => $sale->id, 'product_id' => (int) $row['product_id']],
                    [
                        // 줄 방식 — 비우면 null(세일 방식을 따름, 상품별 할인 방식)
                        'discount_type' => isset($row['discount_type']) && $row['discount_type'] !== '' ? $row['discount_type'] : null,
                        'sale_price' => $row['sale_price'] ?? null,
                        'discount_rate' => $row['discount_rate'] ?? null,
                        'discount_amount' => $row['discount_amount'] ?? null,
                        'max_discount_amount' => isset($row['max_discount_amount']) && $row['max_discount_amount'] !== '' && (float) $row['max_discount_amount'] > 0 ? $row['max_discount_amount'] : null,
                        'quota' => $row['quota'] ?? null,
                        'sort_order' => (int) ($row['sort_order'] ?? $i),
                    ]
                );
                $keep[] = $line->id;
            }
            // audit:allow repository-foreign-model-write reason: TimeSaleProduct 는 이 저장소가 맡는 딸린 행 — 전용 저장소가 없고 이름 휴리스틱이 ProductRepository 로 오인한다
            TimeSaleProduct::query()->where('time_sale_id', $sale->id)->whereNotIn('id', $keep)->delete();
        }

        return $this->find((int) $sale->id) ?? $sale;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(TimeSale $sale): void
    {
        // 세일은 소프트 삭제라 신청 행의 FK cascade 가 나지 않는다 — 「세일을 지우면 신청도 같이 지운다」
        TimeSaleSubscription::query()->where('time_sale_id', $sale->id)->delete();
        $sale->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function findOverlapping(array $productIds, CarbonInterface $startsAt, CarbonInterface $endsAt, ?int $exceptId): ?TimeSale
    {
        if ($productIds === []) {
            return null;
        }

        return TimeSale::query()
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->whereHas('products', fn ($q) => $q->whereIn('product_id', $productIds))
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function overlappingProductNames(CarbonInterface $startsAt, CarbonInterface $endsAt, ?int $exceptId): array
    {
        // 기간이 겹치는 세일 "정의"와 그 상품 줄만 읽는다 — 세일당 상품 최대 500, 겹치는 세일 수는 운영자가 만든 세일 수에 묶인다
        // audit:allow query-unbounded-get reason: 위 주석 — 겹치는 세일 정의만
        $sales = TimeSale::query()
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->with(['products' => fn ($q) => $q->select(['id', 'time_sale_id', 'product_id'])])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get(['id', 'name', 'starts_at']);

        $map = [];
        foreach ($sales as $sale) {
            foreach ($sale->products as $row) {
                $map[(int) $row->product_id] ??= $sale->getLocalizedName();
            }
        }

        return $map;
    }

    /**
     * {@inheritDoc}
     */
    public function dueTransitions(string $edge, CarbonInterface $now): Collection
    {
        // 아직 전환 처리하지 않은 타임세일 "정의"만 읽는다 — 처리하면 *_processed_at 이 차서 빠지므로 운영자가 만든 세일 수에 묶인다
        if ($edge === 'start') {
            // audit:allow query-unbounded-get reason: 미처리 시작 전환 세일 정의만 (위 주석)
            return TimeSale::query()->whereNull('started_processed_at')->where('starts_at', '<=', $now)->get();
        }

        // audit:allow query-unbounded-get reason: 미처리 종료 전환 세일 정의만 (위 주석)
        return TimeSale::query()->whereNull('ended_processed_at')->where('ends_at', '<=', $now)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function markProcessed(int $id, string $column): void
    {
        TimeSale::query()->whereKey($id)->update([$column => now()]);
    }

    /**
     * {@inheritDoc}
     */
    public function productIds(int $id): array
    {
        return TimeSaleProduct::query()->where('time_sale_id', $id)->pluck('product_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteSubscriptionsByUser(int $userId): int
    {
        return TimeSaleSubscription::query()->where('user_id', $userId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteProductLinksByProductId(int $productId): int
    {
        // audit:allow repository-foreign-model-write reason: TimeSaleProduct 는 이 저장소가 맡는 딸린 행 — 전용 저장소가 없고 이름 휴리스틱이 ProductRepository 로 오인한다
        return TimeSaleProduct::query()->where('product_id', $productId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function setSubscription(int $id, int $userId, bool $subscribe): void
    {
        if ($subscribe) {
            TimeSaleSubscription::query()->firstOrCreate(['time_sale_id' => $id, 'user_id' => $userId], ['created_at' => now()]);

            return;
        }
        TimeSaleSubscription::query()->where('time_sale_id', $id)->where('user_id', $userId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function subscribedSaleIds(int $userId, array $saleIds): array
    {
        if ($saleIds === []) {
            return [];
        }

        return TimeSaleSubscription::query()->where('user_id', $userId)->whereIn('time_sale_id', $saleIds)
            ->pluck('time_sale_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * {@inheritDoc}
     */
    public function unnotifiedSubscriptions(int $id, int $limit): Collection
    {
        return TimeSaleSubscription::query()
            ->where('time_sale_id', $id)
            ->whereNull('notified_at')
            ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active->value))
            ->with('user')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function markNotified(array $subscriptionIds): void
    {
        if ($subscriptionIds !== []) {
            TimeSaleSubscription::query()->whereIn('id', $subscriptionIds)->update(['notified_at' => now()]);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function removeGradeRates(int $gradeId): int
    {
        $count = 0;
        TimeSale::query()->withTrashed()->whereNotNull('grade_rates')
            ->select(['id', 'grade_rates'])
            ->chunkById(200, function ($rows) use ($gradeId, &$count) {
                foreach ($rows as $row) {
                    $rates = (array) $row->grade_rates;
                    $kept = array_values(array_filter($rates, fn ($rate) => ! is_array($rate)
                        || ! isset($rate['grade_id']) || (int) $rate['grade_id'] !== $gradeId));
                    if (count($kept) === count($rates)) {
                        continue;
                    }
                    $row->forceFill(['grade_rates' => $kept])->save();
                    $count++;
                }
            });

        return $count;
    }
}
