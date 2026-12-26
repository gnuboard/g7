<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Helpers\PermissionHelper;
use App\Repositories\Concerns\PaginatesWithDeferredJoin;
use App\Support\Query\PaginationLimits;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueSource;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;

/**
 * 쿠폰 발급 Repository 구현체
 */
class CouponIssueRepository implements CouponIssueRepositoryInterface
{
    use PaginatesWithDeferredJoin;

    /**
     * 쿠폰 발급 모델을 주입받습니다.
     *
     * @param  CouponIssue  $model  쿠폰 발급 모델
     */
    public function __construct(
        protected CouponIssue $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?CouponIssue
    {
        return $this->model->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function findByIdsWithRelations(array $ids, array $with = []): array
    {
        if (empty($ids)) {
            return [];
        }

        return $this->model
            ->with($with)
            ->whereIn('id', $ids)
            ->get()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getAvailableCouponsForUser(int $userId, array $productIds = []): array
    {
        $now = Carbon::now();

        $query = $this->model
            ->with(['coupon', 'coupon.includedProducts', 'coupon.excludedProducts', 'coupon.includedCategories', 'coupon.excludedCategories'])
            ->where('user_id', $userId)
            ->where('status', CouponIssueRecordStatus::AVAILABLE->value)
            ->where(function ($q) use ($now) {
                $q->whereNull('expired_at')
                    ->orWhere('expired_at', '>', $now);
            })
            ->whereHas('coupon', function ($q) use ($now) {
                // 쿠폰 유효기간만 체크 (issue_status는 신규 발급 시에만 확인)
                $q->where(function ($subQ) use ($now) {
                    $subQ->whereNull('valid_from')
                        ->orWhere('valid_from', '<=', $now);
                })
                    ->where(function ($subQ) use ($now) {
                        $subQ->whereNull('valid_to')
                            ->orWhere('valid_to', '>=', $now);
                    });
            });

        // 상품 ID가 제공된 경우, 해당 상품에 적용 가능한 쿠폰만 필터링
        if (! empty($productIds)) {
            // 상품들의 카테고리 ID 조회
            $categoryIds = Product::whereIn('id', $productIds)
                ->with('categories:id')
                ->get()
                ->pluck('categories')
                ->flatten()
                ->pluck('id')
                ->unique()
                ->values()
                ->all();

            $query->whereHas('coupon', function ($q) use ($productIds, $categoryIds) {
                $q->where(function ($scopeQuery) use ($productIds, $categoryIds) {
                    // target_scope = 'all': 모든 상품에 적용 가능
                    $scopeQuery->where('target_scope', 'all')
                        // target_scope = 'products': 특정 상품만 적용
                        ->orWhere(function ($productQuery) use ($productIds) {
                            $productQuery->where('target_scope', 'products')
                                // 포함 상품 목록에 있어야 함
                                ->whereHas('includedProducts', function ($incQ) use ($productIds) {
                                    $incQ->whereIn('ecommerce_products.id', $productIds);
                                })
                                // 제외 상품 목록에 없어야 함
                                ->whereDoesntHave('excludedProducts', function ($excQ) use ($productIds) {
                                    $excQ->whereIn('ecommerce_products.id', $productIds);
                                });
                        })
                        // target_scope = 'categories': 특정 카테고리만 적용
                        ->orWhere(function ($categoryQuery) use ($categoryIds) {
                            $categoryQuery->where('target_scope', 'categories');
                            if (! empty($categoryIds)) {
                                $categoryQuery
                                    // 포함 카테고리 목록에 있어야 함
                                    ->whereHas('includedCategories', function ($incQ) use ($categoryIds) {
                                        $incQ->whereIn('ecommerce_categories.id', $categoryIds);
                                    })
                                    // 제외 카테고리 목록에 없어야 함
                                    ->whereDoesntHave('excludedCategories', function ($excQ) use ($categoryIds) {
                                        $excQ->whereIn('ecommerce_categories.id', $categoryIds);
                                    });
                            }
                        });
                });
            });
        }

        return $query->orderBy('expired_at', 'asc')
            ->get()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getUserCoupons(int $userId, ?string $status = null, int $perPage = 10): LengthAwarePaginator
    {
        $now = Carbon::now();

        // 관계는 relations: 로 넘긴다 — 쿼리에 미리 with() 하면 지연 조인 트레이트가
        // outer 에서도 지워 관계가 로드되지 않는다.
        $query = $this->model
            ->newQuery()
            ->where('user_id', $userId)
            // 자동 적용 쿠폰은 쿠폰함에 나오지 않는다 (주문 생성 때 사용 완료로 남긴 기록 행)
            ->where(fn ($q) => $q->whereNull('issue_source')->orWhere('issue_source', '!=', CouponIssueSource::AUTO_APPLY->value));

        // 상태별 필터링
        if ($status !== null) {
            switch ($status) {
                case 'available':
                    $query->where('status', CouponIssueRecordStatus::AVAILABLE->value)
                        ->where(function ($q) use ($now) {
                            $q->whereNull('expired_at')
                                ->orWhere('expired_at', '>', $now);
                        })
                        // 쿠폰의 유효기간 끝을 앞당기면 주문서에서 못 쓰므로 여기서도 만료로 센다
                        ->whereDoesntHave('coupon', fn ($q) => $q->where('valid_to', '<', $now))
                        // 사용 시작일이 오지 않은 쿠폰은 주문서에 나오지 않으므로 「사용 예정」으로 나눈다
                        ->whereDoesntHave('coupon', fn ($q) => $q->where('valid_from', '>', $now));
                    break;

                case 'upcoming':
                    $query->where('status', CouponIssueRecordStatus::AVAILABLE->value)
                        ->where(function ($q) use ($now) {
                            $q->whereNull('expired_at')
                                ->orWhere('expired_at', '>', $now);
                        })
                        ->whereHas('coupon', fn ($q) => $q->where('valid_from', '>', $now)
                            ->where(fn ($end) => $end->whereNull('valid_to')->orWhere('valid_to', '>=', $now)));
                    break;

                case 'used':
                    $query->where('status', CouponIssueRecordStatus::USED->value);
                    break;

                case 'expired':
                    $query->where(function ($q) use ($now) {
                        $q->where('status', CouponIssueRecordStatus::EXPIRED->value)
                            ->orWhere(function ($subQ) use ($now) {
                                $subQ->where('status', CouponIssueRecordStatus::AVAILABLE->value)
                                    ->where(function ($endQ) use ($now) {
                                        $endQ->where('expired_at', '<=', $now)
                                            ->orWhereHas('coupon', fn ($couponQ) => $couponQ->where('valid_to', '<', $now));
                                    });
                            });
                    });
                    break;
            }
        }

        // 쿠폰 발급 내역은 발급량에 비례해 계속 늘어난다
        return $this->paginateWithDeferredJoin(
            query: $query,
            columns: ['*'],
            sort: [['column' => 'created_at', 'direction' => 'desc']],
            perPage: $perPage,
            // audit:allow list-repository-eager-load-vs-resource reason: CouponIssueResource 는
            // coupon 관계를 직렬화하지 않지만, 이 목록은 훅
            // `sirsoft-ecommerce.user_coupon.filter_list_result` 로 확장에 그대로 전달된다.
            // 제3자 확장이 쿠폰 원본 정의(쿠폰명·할인율·사용조건)를 읽고 있을 수 있어 현행 유지
            // (프로젝트 결정 2026-08-04). 번들 템플릿의 마이페이지 쿠폰함이 쿠폰 블록을 그린다.
            // 쿠폰함 카드가 적용 대상 이름(3개)과 사용 주문번호를 그린다
            relations: ['coupon', 'coupon.includedProducts', 'coupon.includedCategories', 'order:id,order_number'],
            resultCap: PaginationLimits::resultCap('ecommerce.coupon_issues'),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function findByIdsForUser(array $couponIssueIds, int $userId): Collection
    {
        if (empty($couponIssueIds)) {
            return collect();
        }

        $now = Carbon::now();

        return $this->model
            ->with(['coupon'])
            ->whereIn('id', $couponIssueIds)
            ->where('user_id', $userId)
            ->where('status', CouponIssueRecordStatus::AVAILABLE->value)
            ->where(function ($q) use ($now) {
                $q->whereNull('expired_at')
                    ->orWhere('expired_at', '>', $now);
            })
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): CouponIssue
    {
        return $this->model->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function getUserIssuedCountForCoupon(int $userId, int $couponId): int
    {
        return $this->model
            ->where('user_id', $userId)
            ->where('coupon_id', $couponId)
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function getUserIssuedCountsForCoupons(int $userId, array $couponIds): array
    {
        if ($couponIds === []) {
            return [];
        }

        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->whereIn('coupon_id', $couponIds)
            ->groupBy('coupon_id')
            ->selectRaw('coupon_id, COUNT(*) as issued_count')
            ->pluck('issued_count', 'coupon_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getUserUsedCountForCoupon(int $userId, int $couponId): int
    {
        return $this->model
            ->where('user_id', $userId)
            ->where('coupon_id', $couponId)
            ->whereNotNull('used_at')
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function update(int $id, array $data): bool
    {
        return $this->model
            ->where('id', $id)
            ->update($data) > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function updateIfStatus(int $id, CouponIssueRecordStatus $expected, array $data): int
    {
        // 상태 판정을 WHERE 절에 실어 단일 UPDATE 로 수행한다 (compare-and-set).
        // 조회 후 갱신하면 두 요청이 같은 상태를 읽어 서로를 덮어쓴다.
        return $this->model
            ->where('id', $id)
            ->where('status', $expected->value)
            ->update($data);
    }

    /**
     * {@inheritDoc}
     */
    public function updateIfUsedByOrder(int $id, int $orderId, array $data): int
    {
        return $this->model
            ->where('id', $id)
            ->where('status', CouponIssueRecordStatus::USED->value)
            ->where(fn ($query) => $query->where('order_id', $orderId)->orWhereNull('order_id'))
            ->update($data);
    }

    /**
     * {@inheritDoc}
     */
    public function findByIds(array $ids): \Illuminate\Database\Eloquent\Collection
    {
        if (empty($ids)) {
            return $this->model->newCollection();
        }

        return $this->model->whereIn('id', $ids)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function countIssuedByCouponForUser(int $userId): array
    {
        return $this->model->newQuery()
            ->where('user_id', $userId)
            ->whereNotIn('status', [CouponIssueRecordStatus::CANCELLED->value, CouponIssueRecordStatus::USED->value])
            ->selectRaw('coupon_id, COUNT(*) as issued')
            ->groupBy('coupon_id')
            ->pluck('issued', 'coupon_id')
            ->mapWithKeys(fn ($count, $couponId) => [(int) $couponId => (int) $count])
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByUserId(int $userId): int
    {
        return (int) $this->model->newQuery()->where('user_id', $userId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function existsByAutoIssueKey(int $couponId, int $userId, string $autoIssueKey): bool
    {
        return $this->model->newQuery()
            ->where('coupon_id', $couponId)
            ->where('user_id', $userId)
            ->where('auto_issue_key', $autoIssueKey)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function getAvailableAutoIssuesBySourceOrder(int $orderId): Collection
    {
        // audit:allow query-unbounded-get reason: 한 주문이 원천인 첫구매 자동발급 건만 고른다 — 행 수가 운영자가 만든 첫구매 자동 쿠폰 수에 묶여 데이터 증가에 비례하지 않는다
        return $this->model->newQuery()
            ->with('coupon')
            ->where('source_order_id', $orderId)
            ->where('auto_issue_key', 'first_purchase')
            ->where('status', CouponIssueRecordStatus::AVAILABLE->value)
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getExpiringUnnotifiedIssues(\DateTimeInterface $from, \DateTimeInterface $to, int $limit = 5000): Collection
    {
        return $this->model->newQuery()
            ->with(['coupon', 'user'])
            ->where('status', CouponIssueRecordStatus::AVAILABLE->value)
            ->whereNotNull('expired_at')
            ->where('expired_at', '>=', $from)
            ->where('expired_at', '<=', $to)
            ->whereNull('expiry_notified_at')
            ->orderBy('user_id')
            ->orderBy('expired_at')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function markExpiryNotified(array $issueIds): int
    {
        if ($issueIds === []) {
            return 0;
        }

        return $this->model->newQuery()
            ->whereIn('id', array_map('intval', $issueIds))
            ->whereNull('expiry_notified_at')
            ->update(['expiry_notified_at' => now()]);
    }

    /**
     * 주문에 딸린 쿠폰 발급 행의 칸을 모델 이벤트·수정 시각 갱신 없이 덮어씁니다. (개인정보 보유기간 처리)
     *
     * @param  int  $orderId  주문 ID
     * @param  array<string, mixed>  $values  컬럼 => 값
     * @return int 갱신된 행 수
     */
    public function updateColumnsQuietlyByOrderId(int $orderId, array $values): int
    {
        return $this->model->newQuery()->where('order_id', $orderId)->toBase()->update($values);
    }

    /**
     * {@inheritDoc}
     */
    public function assignOrder(array $issueIds, int $orderId): int
    {
        if ($issueIds === []) {
            return 0;
        }

        return CouponIssue::query()->whereIn('id', $issueIds)->update(['order_id' => $orderId]);
    }

    /**
     * {@inheritDoc}
     */
    public function getUserUsedCountsByCoupon(int $userId, array $couponIds): array
    {
        if ($couponIds === []) {
            return [];
        }

        return $this->model
            ->where('user_id', $userId)
            ->whereIn('coupon_id', $couponIds)
            ->whereNotNull('used_at')
            ->groupBy('coupon_id')
            ->selectRaw('coupon_id, COUNT(*) as used_count')
            ->pluck('used_count', 'coupon_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function countIssuedBetween(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        return $this->couponScopedQuery()
            ->where('issued_at', '>=', $from)
            ->where('issued_at', '<', $to)
            ->where('status', '!=', CouponIssueRecordStatus::CANCELLED->value)
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function countUsedBetween(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        return $this->couponScopedQuery()
            ->where('used_at', '>=', $from)
            ->where('used_at', '<', $to)
            ->where('status', CouponIssueRecordStatus::USED->value)
            ->count();
    }

    /**
     * 지금 관리자가 조회할 수 있는 쿠폰의 발급 내역 쿼리 (삭제한 쿠폰의 발급 내역도 센다).
     *
     * @return Builder 쿼리
     */
    private function couponScopedQuery(): Builder
    {
        $coupons = Coupon::withTrashed()->select('id');
        $unscoped = $coupons->toSql();
        PermissionHelper::applyPermissionScope($coupons, 'sirsoft-ecommerce.promotion-coupon.read');

        // 범위가 전체면 쿠폰 표를 거치지 않는다
        return $this->model->newQuery()->when($coupons->toSql() !== $unscoped, fn (Builder $q) => $q->whereIn('coupon_id', $coupons));
    }
}
