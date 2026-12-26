<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Helpers\PermissionHelper;
use App\Repositories\Concerns\FiltersByDateRange;
use App\Repositories\Concerns\PaginatesWithDeferredJoin;
use App\Support\Query\PaginationLimits;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductReviewRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;

/**
 * 상품 리뷰 Repository 구현체
 */
class ProductReviewRepository implements ProductReviewRepositoryInterface
{
    use FiltersByDateRange;
    use PaginatesWithDeferredJoin;

    /**
     * @param  ProductReview  $model  리뷰 모델
     */
    public function __construct(
        protected ProductReview $model
    ) {}

    /**
     * {@inheritDoc}
     */
    public function findById(int $id): ?ProductReview
    {
        return $this->model->with(['user', 'product', 'images', 'orderOption.order', 'replyAdmin'])->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function getListWithFilters(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        // 관계는 아래 relations: 인자로만 넘긴다 — 여기서 with() 해도 지연 조인 트레이트가
        // 지우므로 실제로 로드되지 않는다(중복 선언은 계약을 오해하게 만든다).
        $query = $this->model->newQuery();

        // 권한 스코프 필터링 — 관리자 리뷰 목록 전용 쿼리다(호출부: ProductReviewService::getAdminList 하나).
        // 공개 리뷰 목록은 findByProduct 등 별도 메서드가 맡는다.
        PermissionHelper::applyPermissionScope($query, 'sirsoft-ecommerce.reviews.read');

        // 검색 키워드
        if (! empty($filters['search_keyword'])) {
            $keyword = $filters['search_keyword'];
            $field = $filters['search_field'] ?? 'product_name';

            $query->where(function ($q) use ($keyword, $field) {
                if ($field === 'product_name') {
                    $locales = config('app.translatable_locales', ['ko', 'en']);
                    $q->whereHas('product', function ($pq) use ($keyword, $locales) {
                        $pq->where(function ($inner) use ($keyword, $locales) {
                            foreach ($locales as $locale) {
                                $inner->orWhere("name->{$locale}", 'like', "%{$keyword}%");
                            }
                        });
                    });
                } elseif ($field === 'reviewer') {
                    // 회원 작성자는 이름과 닉네임을 모두 찾는다(관리자 화면의 회원 검색 공통 규칙). 이메일도 종전대로 찾는다.
                    $q->whereHas('user', fn ($uq) => MemberDisplayName::constrainUsersForAdmin($uq, (string) $keyword, withEmail: true))
                        // 회원 없이 등록한 후기(다른 쇼핑몰에서 이관)는 저장된 작성자 이름으로 찾는다
                        ->orWhere('author_name', 'like', "%{$keyword}%");
                } elseif ($field === 'content') {
                    $q->where('content', 'like', "%{$keyword}%");
                } elseif ($field === 'order_number') {
                    $q->whereHas('orderOption.order', function ($oq) use ($keyword) {
                        $oq->where('order_number', 'like', "%{$keyword}%");
                    });
                } elseif ($field === 'option_name') {
                    // option_snapshot JSON에서 옵션명 검색 (Laravel JSON 문법 사용)
                    $q->where('option_snapshot->option_name', 'like', "%{$keyword}%");
                }
            });
        }

        // 회원 한정 — 이름은 겹치므로 회원 고유번호로 거른다
        if (! empty($filters['user_uuid'])) {
            $query->whereHas('user', fn ($uq) => $uq->where('uuid', (string) $filters['user_uuid']));
        }

        // 별점 필터
        if (! empty($filters['rating'])) {
            $query->where('rating', (int) $filters['rating']);
        }

        // 답변 상태 필터
        if (isset($filters['reply_status']) && $filters['reply_status'] !== '') {
            if ($filters['reply_status'] === 'replied') {
                $query->whereNotNull('replied_at');
            } elseif ($filters['reply_status'] === 'unreplied') {
                $query->whereNull('replied_at');
            }
        }

        // 포토리뷰 필터
        if (isset($filters['photo']) && $filters['photo'] !== '') {
            if ($filters['photo'] === 'photo') {
                $query->whereHas('images');
            } elseif ($filters['photo'] === 'normal') {
                $query->whereDoesntHave('images');
            }
        }

        // 상태 필터
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // 기간 필터 — whereDate 는 컬럼에 DATE() 를 씌워 인덱스를 못 쓰게 만든다.
        // 같은 결과를 내는 범위 조건으로 바꿔 created_at 인덱스를 살린다
        // (종료일은 그날 23:59:59.999999 까지 포함해야 whereDate 와 동일한 경계를 갖는다).
        // 목록이 작성일을 보는 사람의 시간대로 그리므로 그 하루로 자른다.
        $this->applyViewerDateRangeFilter($query, 'created_at', $filters['start_date'] ?? null, $filters['end_date'] ?? null);

        // 정렬 — 선택지가 닫힌 집합이라 match 로 충분하다
        $sort = match ($filters['sort'] ?? 'created_at_desc') {
            'created_at_asc' => [['column' => 'created_at', 'direction' => 'asc']],
            'rating_desc' => [['column' => 'rating', 'direction' => 'desc']],
            'rating_asc' => [['column' => 'rating', 'direction' => 'asc']],
            default => [['column' => 'created_at', 'direction' => 'desc']],
        };

        // `images` 는 관리자 목록에서 의도적으로 유지한다. 공개 리뷰 목록(`getPublicListByProduct`)도
        // 같은 이유로 유지하므로, 한쪽만 뺄 수 있다고 읽지 말 것.
        //
        // 소비처 실측: `admin_ecommerce_product_review_index.json` 의 확장 행이 썸네일을 최대
        // 3장 그리고(`:2199`, `:2237`, `:2275`), 클릭 시 미리보기 모달에 배열 전체를 넘긴다
        // (`:2218`, `:2256`, `:2294`). 목록에서 빼면 그 화면이 그대로 기능을 잃는다.
        //
        // 줄이려면 페이로드를 깎는 것이 아니라 확장 시 지연 로드하는 경로(상품 옵션과 같은
        // 방식)를 먼저 만들어야 하며, 그것은 이 변경의 범위 밖이다.
        return $this->paginateWithDeferredJoin(
            query: $query,
            columns: ['*'],
            sort: $sort,
            perPage: $perPage,
            // `product.images` 는 상품 썸네일 산출용이다. 미로드 시 `getThumbnailUrl()` 이
            // 행마다 관계를 최대 2회 재조회한다. 썸네일 조립 컬럼만 읽어 페이로드는 늘리지 않는다.
            relations: [
                'user',
                'product',
                'product.images:id,product_id,hash,is_thumbnail,sort_order',
                'images',
                'orderOption.order',
                'replyAdmin',
            ],
            resultCap: PaginationLimits::resultCap('admin.product_reviews'),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function findByProduct(int $productId, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        // 관계는 아래 relations: 인자로만 넘긴다 (위 getListWithFilters 와 같은 이유)
        $query = $this->model->newQuery()
            ->where('product_id', $productId)
            ->where('status', ReviewStatus::VISIBLE->value);

        $this->applyPublicReviewFilters($query, $filters);

        // 옵션 필터 (키-값별 product_option_id IN 방식)
        if (! empty($filters['option_filters']) && is_array($filters['option_filters'])) {
            foreach ($filters['option_filters'] as $key => $value) {
                if ($value === '' || $value === null) {
                    continue;
                }
                $optionIds = DB::table((new ProductOption)->getTable())
                    ->where('product_id', $productId)
                    ->whereRaw(
                        "JSON_CONTAINS(option_values, JSON_OBJECT('key', JSON_OBJECT('ko', ?), 'value', JSON_OBJECT('ko', ?)))",
                        [$key, $value]
                    )
                    ->pluck('id')
                    ->toArray();

                if (empty($optionIds)) {
                    // 일치 옵션 없음 → 빈 결과. 빈 whereIn 은 `0 = 1` 로 컴파일된다
                    $query->whereIn($query->getModel()->getKeyName(), []);
                    break;
                }

                $query->whereHas('orderOption', function ($q) use ($optionIds) {
                    $q->whereIn('product_option_id', $optionIds);
                });
            }
        }

        return $this->paginateWithDeferredJoin(
            query: $query,
            columns: ['*'],
            sort: $this->resolvePublicReviewSort($filters),
            perPage: $perPage,
            // 리뷰 첨부 이미지는 로드한다 — 상품 상세의 리뷰 탭이 실제로 그린다.
            //
            // 소비처 실측: `templates/_bundled/sirsoft-basic/layouts/partials/shop/detail/
            // _tab_reviews.json` 이 썸네일 3장을 인덱스로 직접 읽고(`review.images[0..2]
            // .download_url`), 클릭 시 이미지 모달에 배열 전체를 넘긴다. 이 파셜은
            // `shop/show.json` 이 include 하므로 그 파일만 열어보면 참조가 보이지 않는다.
            //
            // 빼면 조용히 깨진다. 썸네일이 `(review.images ?? []).length > 0` 가드 뒤에 있어
            // 예외도 콘솔 경고도 없이 자리만 빈다. 게다가 바깥 컨테이너는 `image_count > 0` 로
            // 열리므로 "빈 상자" 가 남는다.
            //
            // 개수는 배열 길이 대신 DB 집계를 그대로 쓴다(Resource 가 집계를 우선한다).
            relations: ['user', 'images'],
            withCount: ['images as image_count'],
            resultCap: PaginationLimits::resultCap('shop.product_reviews'),
        );
    }

    /**
     * 전체 공개 후기 목록 조회 (리뷰 모아보기, 페이지네이션)
     *
     * 노출 상태 후기 중 전시 중이고 삭제되지 않은 상품의 것만 돌려준다.
     *
     * @param  array  $filters  필터 조건 (sort, photo_only, rating, per_page)
     * @return LengthAwarePaginator 페이지네이션된 후기 목록
     */
    public function paginatePublicFeed(array $filters = []): LengthAwarePaginator
    {
        $query = $this->model->newQuery()
            ->where('status', ReviewStatus::VISIBLE->value)
            // 숨긴 상품·삭제한 상품의 후기는 모아보기에 싣지 않는다 (SoftDeletes 는 관계 조건이 걸러 준다)
            ->whereHas('product', fn ($product) => $product->visible());

        $this->applyPublicReviewFilters($query, $filters);

        return $this->paginateWithDeferredJoin(
            query: $query,
            columns: ['*'],
            sort: $this->resolvePublicReviewSort($filters),
            perPage: (int) ($filters['per_page'] ?? 10),
            // 상품 요약(이름·대표 이미지)을 카드 위에 그린다 — images 를 함께 읽어 줄마다 다시 묻지 않게 한다
            relations: ['user', 'images', 'product.images'],
            withCount: ['images as image_count'],
            resultCap: PaginationLimits::resultCap('shop.product_reviews'),
        );
    }

    /**
     * 공개 후기 목록 공통 필터(사진 후기만·별점)를 적용합니다.
     *
     * @param  Builder  $query  대상 쿼리
     * @param  array  $filters  필터 조건
     * @return void 반환값 없음
     */
    protected function applyPublicReviewFilters(Builder $query, array $filters): void
    {
        // 포토리뷰만 보기 (문자열 'false' 방어: truthy 값만 적용)
        $photoOnly = $filters['photo_only'] ?? false;
        if ($photoOnly === true || $photoOnly === '1' || $photoOnly === 'true') {
            $query->whereHas('images');
        }

        // 별점 필터
        if (! empty($filters['rating'])) {
            $query->where('rating', (int) $filters['rating']);
        }
    }

    /**
     * 공개 후기 목록의 정렬 기준을 돌려줍니다.
     *
     * @param  array  $filters  필터 조건 (sort)
     * @return array<int, array{column: string, direction: string}> 정렬 기준
     */
    protected function resolvePublicReviewSort(array $filters): array
    {
        // 선택지가 닫힌 집합이라 match 로 충분하다
        return match ($filters['sort'] ?? 'created_at_desc') {
            'rating_desc' => [['column' => 'rating', 'direction' => 'desc']],
            'rating_asc' => [['column' => 'rating', 'direction' => 'asc']],
            'created_at_asc' => [['column' => 'created_at', 'direction' => 'asc']],
            default => [['column' => 'created_at', 'direction' => 'desc']],
        };
    }

    /**
     * {@inheritDoc}
     */
    public function getRatingStats(int $productId): array
    {
        $rows = $this->model->newQuery()
            ->where('product_id', $productId)
            ->where('status', ReviewStatus::VISIBLE->value)
            ->selectRaw('rating, COUNT(*) as count')
            ->groupBy('rating')
            ->pluck('count', 'rating')
            ->toArray();

        $total = array_sum($rows);
        $stats = [];

        $weightedSum = 0;
        for ($i = 5; $i >= 1; $i--) {
            $count = $rows[$i] ?? 0;
            $weightedSum += $i * $count;
            $stats[(string) $i] = [
                'count' => $count,
                'percent' => $total > 0 ? round($count / $total * 100) : 0,
            ];
        }

        $stats['avg'] = $total > 0 ? round($weightedSum / $total, 1) : 0;

        return $stats;
    }

    /**
     * {@inheritDoc}
     */
    public function getTotalCount(int $productId): int
    {
        return $this->model->newQuery()
            ->where('product_id', $productId)
            ->where('status', ReviewStatus::VISIBLE->value)
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function getOptionFilters(int $productId): array
    {
        // 상품의 모든 옵션 조회 (기준: product_options 전체)
        $options = DB::table((new ProductOption)->getTable())
            ->where('product_id', $productId)
            ->orderBy('sort_order')
            ->pluck('option_values', 'id')
            ->toArray();

        if (empty($options)) {
            return [];
        }

        // 옵션별 리뷰 건수 집계 (option_id → review count)
        // 테이블명은 모델에서 얻는다 (문자열 하드코딩 금지)
        $reviewCounts = DB::table((new ProductReview)->getTable().' as r')
            ->join((new OrderOption)->getTable().' as oo', 'r.order_option_id', '=', 'oo.id')
            ->where('r.product_id', $productId)
            ->where('r.status', ReviewStatus::VISIBLE->value)
            ->whereNull('r.deleted_at')
            ->whereIn('oo.product_option_id', array_keys($options))
            ->groupBy('oo.product_option_id')
            ->pluck(DB::raw('COUNT(*)'), 'oo.product_option_id')
            ->toArray();

        // 키별 고유값 + 건수 집계 (기본 옵션 제외)
        // 동일 키+값 조합이 여러 option_id에 중복될 수 있으므로 건수 합산
        $filters = [];
        foreach ($options as $optionId => $optionValuesJson) {
            $optionValues = json_decode($optionValuesJson, true);
            if (! is_array($optionValues)) {
                continue;
            }
            $count = (int) ($reviewCounts[$optionId] ?? 0);
            foreach ($optionValues as $item) {
                $keyKo = $item['key']['ko'] ?? '';
                $valueKo = $item['value']['ko'] ?? '';
                if ($keyKo === '기본' && $valueKo === '기본') {
                    continue;
                }
                if ($keyKo === '' || $valueKo === '') {
                    continue;
                }
                if (! isset($filters[$keyKo])) {
                    $filters[$keyKo] = [];
                }
                if (! isset($filters[$keyKo][$valueKo])) {
                    $filters[$keyKo][$valueKo] = 0;
                }
                $filters[$keyKo][$valueKo] += $count;
            }
        }

        // [['key' => '색상', 'values' => [['value' => '블랙', 'count' => 12], ...]], ...] 형태로 변환
        $result = [];
        foreach ($filters as $key => $valueCounts) {
            $values = [];
            foreach ($valueCounts as $value => $count) {
                $values[] = ['value' => $value, 'count' => $count];
            }
            $result[] = ['key' => $key, 'values' => $values];
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function findByOrderOptionId(int $orderOptionId): ?ProductReview
    {
        return $this->model->where('order_option_id', $orderOptionId)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): ProductReview
    {
        return $this->model->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(ProductReview $review, array $data): ProductReview
    {
        $review->update($data);

        return $review->fresh();
    }

    /**
     * {@inheritDoc}
     */
    public function delete(ProductReview $review): bool
    {
        return (bool) $review->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function bulkUpdateStatus(array $ids, array $attributes): int
    {
        return $this->model->whereIn('id', $ids)->update($attributes);
    }

    /**
     * {@inheritDoc}
     */
    public function transitionStatus(int $id, string $from, string $to): ?ProductReview
    {
        $changed = $this->model->newQuery()->whereKey($id)->where('status', $from)->update(['status' => $to]);

        return $changed === 1 ? $this->model->newQuery()->find($id) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function countPending(): int
    {
        $query = $this->model->newQuery()->where('status', ReviewStatus::PENDING->value);
        PermissionHelper::applyPermissionScope($query, 'sirsoft-ecommerce.reviews.read');

        return $query->count();
    }

    /**
     * {@inheritDoc}
     */
    public function getByIdsWithImages(array $ids): Collection
    {
        return $this->model->with('images')->whereIn('id', $ids)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function bulkSoftDeleteByIds(array $ids): int
    {
        if (empty($ids)) {
            return 0;
        }

        return $this->model->whereIn('id', $ids)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function transferByOrderOptionId(int $fromOrderOptionId, int $toOrderOptionId): int
    {
        return $this->model->where('order_option_id', $fromOrderOptionId)
            ->update(['order_option_id' => $toOrderOptionId]);
    }

    /**
     * {@inheritDoc}
     */
    public function getRecentAcrossProducts(int $limit): Collection
    {
        return $this->model->newQuery()
            ->with(['product', 'user'])
            ->where('status', ReviewStatus::VISIBLE)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getWithTrashedByOrderOptionIds(array $orderOptionIds): Collection
    {
        if ($orderOptionIds === []) {
            return new Collection;
        }

        return $this->model->newQuery()
            ->withTrashed()
            ->with(['images' => fn ($query) => $query->withTrashed()])
            ->whereIn('order_option_id', $orderOptionIds)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function forceDeleteWithImages(ProductReview $review): bool
    {
        // 이미지 레코드를 먼저 — DB CASCADE 에 기대지 않고 명시 삭제한다.
        $review->images()->withTrashed()->forceDelete();

        return (bool) $review->forceDelete();
    }

    /**
     * {@inheritDoc}
     */
    public function findImported(int $productId, string $authorName, Carbon $createdAt): ?ProductReview
    {
        // 지운 후기도 찾는다 — 재이관이 관리자가 지운 후기를 새 행으로 되살리지 않게
        return $this->model->newQuery()
            ->withTrashed()
            ->where('product_id', $productId)
            ->whereNull('user_id')
            ->where('author_name', $authorName)
            // audit:allow datetime-display-user-timezone reason: UTC DB 질의값 — 기계값
            ->where('created_at', $createdAt->format('Y-m-d H:i:s'))
            ->orderBy('id')
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function saveImported(ProductReview $review, array $attributes): ProductReview
    {
        // 작성일·수정일을 원래 값으로 두기 위해 자동 시각 기록을 끄고 저장한다.
        // 입력 키는 서비스가 고정해 만들므로 대량 할당 보호(created_at 은 fillable 밖)를 거치지 않는다.
        $review->forceFill($attributes);
        $review->timestamps = false;

        try {
            $review->save();
        } finally {
            $review->timestamps = true;
        }

        return $review;
    }

    /**
     * {@inheritDoc}
     */
    public function getWithTrashedByUserId(int $userId): Collection
    {
        // audit:allow query-unbounded-get reason: 삭제되는 회원 한 명이 쓴 리뷰만 고른다 — 행 수가 그 회원의 작성 행위에 묶인다
        return $this->model->newQuery()
            ->withTrashed()
            ->with(['images' => fn ($query) => $query->withTrashed()])
            ->where('user_id', $userId)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getWithTrashedByProductId(int $productId): Collection
    {
        // audit:allow query-unbounded-get reason: 삭제되는 상품 한 개의 리뷰만 고른다 — 주문 이력이 있는 상품은 삭제가 막혀 이관 후기만 남는다
        return $this->model->newQuery()
            ->withTrashed()
            ->with(['images' => fn ($query) => $query->withTrashed()])
            ->where('product_id', $productId)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function paginateByUser(int $userId, int $perPage = 10): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with(['product', 'images', 'orderOption.order'])
            ->withCount('images as image_count')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            // audit:allow repository-paginate-column-pruning reason: 회원 한 명이 쓴 리뷰만 고른다 — 행 수가 그 회원의 작성 행위에 묶여 OFFSET 이 깊어지지 않고, 카드가 리뷰 본문·옵션·답글을 모두 그린다
            ->paginate($perPage);
    }
}
