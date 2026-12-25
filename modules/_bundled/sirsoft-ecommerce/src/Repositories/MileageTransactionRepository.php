<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Helpers\PermissionHelper;
use App\Models\User;
use App\Repositories\Concerns\FiltersByDateRange;
use App\Repositories\Concerns\PaginatesWithDeferredJoin;
use App\Support\Query\PaginationLimits;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Models\ClaimPayment;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\EarnFamilyCalculator;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;

/**
 * 마일리지 거래(원장) Repository 구현체
 */
class MileageTransactionRepository implements MileageTransactionRepositoryInterface
{
    /** 적립 배치가 한 번에 살펴보는 후보 행 수 */
    private const EARNABLE_CHUNK = 500;

    /** 구매 적립 순액을 이루는 거래 유형 (지급은 양수, 회수는 음수) */
    private const EARN_NET_TYPES = [
        MileageTransactionTypeEnum::PURCHASE_EARN->value,
        MileageTransactionTypeEnum::EARN_CANCEL->value,
    ];

    use FiltersByDateRange;
    use PaginatesWithDeferredJoin;

    /**
     * {@inheritdoc}
     */
    public function getBalance(int $userId): float
    {
        return (float) MileageTransaction::query()
            ->where('user_id', $userId)
            ->active()
            ->sum('remaining_amount');
    }

    /**
     * {@inheritdoc}
     */
    public function getBalanceByCurrency(int $userId, string $currency): float
    {
        return (float) MileageTransaction::query()
            ->forUserCurrency($userId, $currency)
            ->active()
            ->sum('remaining_amount');
    }

    /**
     * {@inheritdoc}
     */
    public function getActiveLotsForUpdate(int $userId, string $currency): Collection
    {
        // 잠금 순서 고정 — 항상 트랜잭션 내에서 호출 (만료 임박 순)
        // audit:allow query-unbounded-get reason: 차감 대상 lot 을 만료 임박 순으로 소진해야
        // 하므로 잔액이 있는 활성 lot 전량이 한 트랜잭션에 필요하다. 상한을 걸면 뒤쪽 lot 이
        // 차감에서 누락돼 잔액이 틀어진다. 모수는 한 사용자·한 통화의 미소진 lot 으로 한정된다
        return MileageTransaction::query()
            ->forUserCurrency($userId, $currency)
            ->active()
            ->orderByRaw('expires_at IS NULL, expires_at ASC')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get();
    }

    /**
     * {@inheritdoc}
     */
    public function createTransaction(array $data): MileageTransaction
    {
        return MileageTransaction::create($data);
    }

    /**
     * {@inheritdoc}
     */
    public function decrementRemaining(MileageTransaction $lot, float $amount): void
    {
        // 값을 PHP 에서 빼고 모델 전체를 저장하면, 스냅샷을 읽은 뒤 다른 요청이 반영한
        // 증감이 통째로 사라진다. 컬럼 연산으로 위임해 커밋된 값에서 차감한다.
        MileageTransaction::query()->where('id', $lot->id)->decrement('remaining_amount', $amount);

        $lot->refresh();
    }

    /**
     * {@inheritdoc}
     */
    public function existsForUserByTypeForUpdate(int $userId, string $type): bool
    {
        // 같은 회원의 같은 유형 거래 구간을 잠근 채 확인한다 — 「한 회원에 한 번」 지급의 경합 방지
        return MileageTransaction::query()
            ->where('user_id', $userId)
            ->where('type', $type)
            ->lockForUpdate()
            ->exists();
    }

    /**
     * {@inheritdoc}
     */
    public function existsEarnForOption(int $orderOptionId): bool
    {
        return MileageTransaction::query()
            ->where('order_option_id', $orderOptionId)
            ->whereIn('type', MileageTransactionTypeEnum::earningValues())
            ->exists();
    }

    /**
     * {@inheritdoc}
     */
    public function sumPurchaseEarnedForOption(int $orderOptionId): float
    {
        return (float) MileageTransaction::query()
            ->where('order_option_id', $orderOptionId)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->sum('amount');
    }

    /**
     * {@inheritdoc}
     */
    public function sumPurchaseEarnedByOptionForOrder(int $orderId): array
    {
        return $this->sumPurchaseEarnedByOptionForOrders([$orderId])[$orderId] ?? [];
    }

    /**
     * {@inheritdoc}
     */
    public function sumNetEarnedByOption(array $orderOptionIds, bool $lock = false): array
    {
        if ($orderOptionIds === []) {
            return [];
        }

        return MileageTransaction::query()
            ->whereIn('order_option_id', $orderOptionIds)
            ->whereIn('type', self::EARN_NET_TYPES)
            ->groupBy('order_option_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->selectRaw('order_option_id, SUM(amount) as net')
            ->pluck('net', 'order_option_id')
            ->map(fn ($net) => (float) $net)
            ->all();
    }

    /**
     * {@inheritdoc}
     */
    public function sumPurchaseEarnedByOptionForOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $result = [];
        $rows = MileageTransaction::query()
            ->whereIn('order_id', $orderIds)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->whereNotNull('order_option_id')
            ->groupBy('order_id', 'order_option_id')
            ->selectRaw('order_id, order_option_id, SUM(amount) as earned')
            ->get();

        foreach ($rows as $row) {
            $result[(int) $row->order_id][(int) $row->order_option_id] = (float) $row->earned;
        }

        return $result;
    }

    /**
     * {@inheritdoc}
     */
    public function transferPurchaseEarnByOrderOptionId(int $fromOrderOptionId, int $toOrderOptionId): int
    {
        return MileageTransaction::query()
            ->where('order_option_id', $fromOrderOptionId)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->update(['order_option_id' => $toOrderOptionId]);
    }

    /**
     * {@inheritdoc}
     */
    public function incrementEarnLotAmount(MileageTransaction $lot, float $delta): void
    {
        // 스냅샷 기준 재계산 대신 컬럼 연산 — 그 사이 반영된 다른 증감을 덮어쓰지 않는다.
        MileageTransaction::query()->where('id', $lot->id)->incrementEach([
            'amount' => $delta,
            'remaining_amount' => $delta,
        ]);

        // 호출부가 이 모델을 그대로 반환·기록하므로 반영된 값으로 되읽는다
        $lot->refresh();
    }

    /**
     * {@inheritdoc}
     */
    public function resolveUserIdByUuid(string $uuid): ?int
    {
        $id = User::query()->where('uuid', $uuid)->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * {@inheritdoc}
     */
    public function existsRestoreForCancel(int $orderCancelId): bool
    {
        return MileageTransaction::query()
            ->where('order_cancel_id', $orderCancelId)
            ->whereIn('type', [
                MileageTransactionTypeEnum::REFUND_RESTORE->value,
                MileageTransactionTypeEnum::ORDER_CANCEL_RESTORE->value,
            ])
            ->exists();
    }

    /**
     * {@inheritdoc}
     */
    public function existsRestoreForRefund(int $orderRefundId): bool
    {
        return MileageTransaction::query()
            ->where('order_refund_id', $orderRefundId)
            ->whereIn('type', [
                MileageTransactionTypeEnum::REFUND_RESTORE->value,
                MileageTransactionTypeEnum::ORDER_CANCEL_RESTORE->value,
            ])
            ->exists();
    }

    /**
     * {@inheritdoc}
     */
    public function existsCreditForRefund(int $orderRefundId): bool
    {
        return MileageTransaction::query()
            ->where('order_refund_id', $orderRefundId)
            ->where('type', MileageTransactionTypeEnum::REFUND_CREDIT->value)
            ->exists();
    }

    /**
     * {@inheritdoc}
     */
    public function sumCancellationRestoredForOrder(int $orderId, array $cancelSourceValues): float
    {
        return (float) MileageTransaction::query()
            ->where('order_id', $orderId)
            ->whereNull('claim_payment_id')
            ->whereIn('type', [
                MileageTransactionTypeEnum::ORDER_CANCEL_RESTORE->value,
                MileageTransactionTypeEnum::REFUND_RESTORE->value,
            ])
            ->where(function (Builder $query) use ($orderId, $cancelSourceValues) {
                $query->whereNotNull('order_cancel_id')
                    ->orWhereIn('order_refund_id', OrderRefund::query()
                        ->select('id')
                        ->where('order_id', $orderId)
                        ->whereIn('refund_source_type', $cancelSourceValues));
            })
            ->sum('amount');
    }

    /**
     * {@inheritdoc}
     */
    public function sumReactivationUsageForOrder(int $orderId): float
    {
        return abs((float) MileageTransaction::query()
            ->where('order_id', $orderId)
            ->whereNull('claim_payment_id')
            ->where('type', MileageTransactionTypeEnum::ORDER_USE->value)
            ->where('metadata->reason', 'reactivation')
            ->sum('amount'));
    }

    /**
     * {@inheritdoc}
     */
    public function linkUsageToCancel(int $orderId, int $orderCancelId): int
    {
        // 해당 주문의 사용 거래 중 아직 취소에 묶이지 않은 건에 cancel_id 를 채워
        // 복원 거래와 동일 order_cancel_id 로 연결되게 한다 (getLinkedTransactions 정합).
        return MileageTransaction::query()
            ->where('order_id', $orderId)
            ->where('type', MileageTransactionTypeEnum::ORDER_USE->value)
            ->whereNull('order_cancel_id')
            ->update(['order_cancel_id' => $orderCancelId]);
    }

    /**
     * {@inheritdoc}
     */
    public function linkUsageToRefund(int $orderId, int $orderRefundId): int
    {
        // 취소 축과 동형 — 해당 주문의 사용 거래 중 아직 환불에 묶이지 않은 건에
        // refund_id 를 채워 환급 거래와 동일 order_refund_id 로 연결되게 한다.
        return MileageTransaction::query()
            ->where('order_id', $orderId)
            ->where('type', MileageTransactionTypeEnum::ORDER_USE->value)
            ->whereNull('order_refund_id')
            ->update(['order_refund_id' => $orderRefundId]);
    }

    /**
     * {@inheritdoc}
     */
    public function paginateWithFilters(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        // 적립 lot 의 소멸 합 eager 집계 (N+1 회피) — 이 lot 을 source 로 하는 expired 거래 amount 합(음수).
        // 소멸분 합계는 같은 테이블을 다시 보는 상관 서브쿼리다. 별칭은 빌더가 만들고
        // (grammar 가 프리픽스를 별칭에도 붙인다), raw 는 집계 함수 한 곳만 남긴다.
        // 서브쿼리 FROM 이 한 테이블뿐이라 집계 대상 컬럼은 한정 없이 써도 모호하지 않다.
        $table = (new MileageTransaction)->getTable();

        $expiredAmount = DB::table("{$table} as exp")
            ->select(DB::raw('COALESCE(SUM(ABS(amount)), 0)'))
            ->where('exp.type', MileageTransactionTypeEnum::EXPIRED->value)
            ->whereColumn('exp.source_transaction_id', "{$table}.id");

        // 관계·집계·정렬은 쿼리에 붙이지 않는다 — 지연 조인 계약상 여기에는 필터/where 만 둔다.
        // 관계는 relations: 인자로, 소멸합 집계는 outerUsing 으로 outer 에서만 붙인다
        // (inner 에 두면 건너뛸 행 전체에 상관 서브쿼리가 돌아 깊은 OFFSET 비용이 그대로 남는다).
        $query = MileageTransaction::query();

        // 권한 스코프 필터링 (`mileage.read` 의 본인·역할 범위) — 관리자 내역 목록 전용 쿼리다
        // (호출부: UserMileageService::paginateAdminHistory 하나. 회원 본인 내역은 paginateForUser).
        PermissionHelper::applyPermissionScope($query, 'sirsoft-ecommerce.mileage.read');

        // 필터 — 내보내기와 같은 한 경로(applyListFilters)를 지난다
        $this->applyListFilters($query, $filters);

        // 적립/사용 이력은 계속 쌓이므로 지연 조인으로 뒤쪽 페이지 비용을 고정한다.
        //
        // columns 를 ['*'] 로 두는 이유: 목록 응답(MileageTransactionResource)이 금액·잔액·
        // 만료·메모·연결 주문까지 거의 모든 컬럼을 그대로 노출해 뺄 컬럼이 없다. 이 목록의
        // 이득은 컬럼 프루닝이 아니라 "넓은 컬럼을 읽는 행 수를 이번 페이지로 고정" 하는 쪽이다.
        return $this->paginateWithDeferredJoin(
            query: $query,
            columns: ['*'],
            sort: $this->sortSpec($filters['sort'] ?? 'created_at_desc'),
            perPage: $perPage,
            relations: ['user', 'grantedByUser', 'order'],
            // 소멸합 집계는 결과 집합을 좁히지 않으므로 outer 에서만 실행한다.
            // `addSelect('*')` 를 함께 부르는 이유: outer 의 select 목록이 한 번 설정되면
            // `get(['*'])` 가 그것을 보존하므로, 명시하지 않으면 본 컬럼이 통째로 빠진다.
            outerUsing: fn (Builder $outer) => $outer
                ->addSelect('*')
                ->addSelect(['expired_amount' => $expiredAmount]),
            resultCap: PaginationLimits::resultCap('admin.mileage_transactions'),
        );
    }

    /**
     * 정렬 조건을 쿼리에 적용합니다.
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  string  $sort  정렬 슬러그
     * @return void 반환값 없음
     */
    protected function applySort($query, string $sort): void
    {
        foreach ($this->sortSpec($sort) as $spec) {
            $query->orderBy($spec['column'], $spec['direction']);
        }
    }

    /**
     * 정렬 슬러그를 정렬 스펙으로 해석합니다.
     *
     * 지연 조인은 정렬이 적용되지 않은 쿼리와 정렬 스펙을 따로 받으므로, 쿼리에 직접
     * `orderBy` 를 붙이는 대신 스펙을 돌려준다. 선택지가 닫힌 슬러그 집합이라 요청 값이
     * 그대로 컬럼명으로 새지 않는다.
     *
     * @param  string  $sort  정렬 슬러그
     * @return array<int, array{column: string, direction: string}> 정렬 스펙
     */
    protected function sortSpec(string $sort): array
    {
        return match ($sort) {
            'created_at_asc' => [['column' => 'created_at', 'direction' => 'asc'], ['column' => 'id', 'direction' => 'asc']],
            'amount_desc' => [['column' => 'amount', 'direction' => 'desc'], ['column' => 'id', 'direction' => 'desc']],
            'amount_asc' => [['column' => 'amount', 'direction' => 'asc'], ['column' => 'id', 'direction' => 'asc']],
            default => [['column' => 'created_at', 'direction' => 'desc'], ['column' => 'id', 'direction' => 'desc']],
        };
    }

    /**
     * {@inheritDoc}
     */
    public function newExportQuery(array $filters, ?array $ids, User $requester): Builder
    {
        $query = MileageTransaction::query();
        PermissionHelper::applyPermissionScope($query, 'sirsoft-ecommerce.mileage.read', $requester);

        if ($ids !== null) {
            // 「선택한 행」은 그 선택이 대상이다 — 목록 필터를 덧씌우지 않는다
            return $query->whereIn('id', $ids);
        }

        $this->applyListFilters($query, $filters);

        return $query;
    }

    /**
     * 목록 필터 조건을 쿼리에 겁니다 — 목록 조회와 내보내기 원천 쿼리(`newExportQuery`)가 같은 이 한 경로를 지난다.
     *
     * 축을 두 곳에 복제하면 한쪽에만 필터가 늘어나는 순간 화면 건수와 파일 행 수가 조용히 어긋난다. 권한 범위는 걸지
     * 않는다 — 필터가 아니라 호출자의 열람 범위이므로 호출부가 각자 건다.
     *
     * @param  Builder  $query  쿼리
     * @param  array  $filters  검증된 목록 필터
     * @return void 반환값 없음 (쿼리에 직접 조건을 건다)
     */
    protected function applyListFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        // 거래유형: UI 4분류 슬러그(earn/use/expire/adjust)를 8종 enum으로 역매핑
        if (! empty($filters['type'])) {
            $query->whereIn('type', $this->typesForCategory($filters['type']));
        }

        if (! empty($filters['currency'])) {
            $query->where('currency', $filters['currency']);
        }

        // 기간 필터 — whereDate 는 컬럼에 DATE() 를 씌워 인덱스를 못 쓰게 만든다.
        // 같은 결과를 내는 범위 조건으로 바꿔 created_at 인덱스를 살린다
        // (종료일은 그날 23:59:59.999999 까지 포함해야 whereDate 와 동일한 경계를 갖는다).
        // 목록이 일시를 보는 사람의 시간대로 그리므로 그 하루로 자른다.
        $this->applyViewerDateRangeFilter($query, 'created_at', $filters['start_date'] ?? null, $filters['end_date'] ?? null);

        // 검색: search_field 별 대상 컬럼/관계 분기 (member/member_id/email/order)
        if (! empty($filters['search_keyword'])) {
            $keyword = $filters['search_keyword'];
            $field = $filters['search_field'] ?? 'member';

            $query->where(function ($outer) use ($field, $keyword) {
                switch ($field) {
                    case 'member_id':
                        $outer->where('user_id', $keyword);
                        break;
                    case 'email':
                        $outer->whereHas('user', function ($q) use ($keyword) {
                            $q->where('email', 'like', "%{$keyword}%");
                        });
                        break;
                    case 'order':
                        $outer->whereHas('order', function ($q) use ($keyword) {
                            $q->where('order_number', 'like', "%{$keyword}%");
                        });
                        break;
                    case 'member':
                    default:
                        // 회원 검색은 이름과 닉네임을 모두 찾는다(화면에 보이는 표시 이름이 어느 쪽이든 찾을 수 있게)
                        $outer->whereHas('user', fn ($q) => MemberDisplayName::constrainUsersForAdmin($q, (string) $keyword));
                        break;
                }
            });
        }
    }

    /**
     * {@inheritdoc}
     */
    public function paginateForUser(int $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = MileageTransaction::query()->where('user_id', $userId);

        if (! empty($filters['category'])) {
            $query->whereIn('type', $this->typesForCategory($filters['category']));
        }

        if (! empty($filters['currency'])) {
            $query->where('currency', $filters['currency']);
        }

        // 회원 마일리지 내역 — 계속 쌓이는 이력이라 지연 조인으로 뒤쪽 페이지 비용을 고정한다
        return $this->paginateWithDeferredJoin(
            query: $query,
            columns: ['*'],
            sort: [['column' => 'id', 'direction' => 'desc']],
            perPage: $perPage,
            resultCap: PaginationLimits::resultCap('admin.mileage_transactions'),
        );
    }

    /**
     * {@inheritdoc}
     */
    public function getExpiringLots(Carbon $now, ?int $limit = null): Collection
    {
        $query = MileageTransaction::query()
            ->expiringBefore($now)
            // 회원 삭제로 연결이 끊긴 행은 잔여를 0 으로 정리한 뒤라 대상이 아니다(E3 — 방어)
            ->whereNotNull('user_id')
            ->orderBy('id', 'asc');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * {@inheritdoc}
     */
    public function markExpired(MileageTransaction $lot, Carbon $now): void
    {
        $lot->remaining_amount = 0;
        $lot->expired_at = $now;
        $lot->save();
    }

    /**
     * {@inheritdoc}
     */
    public function updateAdminFields(MileageTransaction $transaction, array $fields): MileageTransaction
    {
        if (array_key_exists('memo', $fields)) {
            $transaction->memo = $fields['memo'];
        }
        if (array_key_exists('expires_at', $fields)) {
            $transaction->expires_at = $fields['expires_at'];
            $this->resetExpiryNoticeWhenMoved($transaction);
        }
        $transaction->save();

        return $transaction;
    }

    /**
     * {@inheritdoc}
     */
    public function getLinkedTransactions(MileageTransaction $transaction): Collection
    {
        return MileageTransaction::query()
            ->with(['user', 'grantedByUser', 'order'])
            ->where(function ($q) use ($transaction) {
                // 이 거래가 소비한 원본 적립건 + 이 적립건을 소비한 차감 거래
                $q->where('id', $transaction->source_transaction_id)
                    ->orWhere('source_transaction_id', $transaction->id);

                // 동일 주문취소로 연결된 거래
                if ($transaction->order_cancel_id !== null) {
                    $q->orWhere('order_cancel_id', $transaction->order_cancel_id);
                }

                // 동일 주문환불로 연결된 거래 (클레임 환불 발 환급 축 — 취소 축과 대칭)
                if ($transaction->order_refund_id !== null) {
                    $q->orWhere('order_refund_id', $transaction->order_refund_id);
                }
            })
            ->where('id', '!=', $transaction->id)
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * {@inheritdoc}
     */
    public function findById(int $id): ?MileageTransaction
    {
        return MileageTransaction::query()->find($id);
    }

    /**
     * {@inheritdoc}
     */
    public function makeOwnedBy(int $userId): MileageTransaction
    {
        return (new MileageTransaction)->forceFill(['user_id' => $userId]);
    }

    /**
     * {@inheritdoc}
     */
    public function getEarnableOptions(string $triggerColumn, string|array $triggerStatus, int $delayDays, Carbon $now, ?int $limit = null): \Illuminate\Support\Collection
    {
        $threshold = $now->copy()->subDays($delayDays);

        // 테이블명은 모델에서 얻는다 (문자열 하드코딩 금지)
        $query = DB::table((new OrderOption)->getTable().' as opt')
            ->join((new Order)->getTable().' as ord', 'opt.order_id', '=', 'ord.id')
            ->whereNotNull('ord.user_id')
            // 트리거 상태를 지난 상품도 대상이다(F4) — 호출부가 트리거 이후 상태 집합을 넘긴다.
            ->whereIn('opt.option_status', (array) $triggerStatus)
            ->whereNotNull("opt.{$triggerColumn}")
            ->where("opt.{$triggerColumn}", '<=', $threshold)
            // 1.5.0 업그레이드 백필이 채운 시각은 적립 기준으로 삼지 않는다 — 적립금 소급 지급 금지
            ->where(fn ($q) => $q->whereNull('opt.backfilled_timestamps')
                ->orWhere('opt.backfilled_timestamps', 'not like', '%'.$triggerColumn.'%'))
            ->where('opt.subtotal_earned_points_amount', '>', 0)
            // 금액 델타 멱등: 목표 적립액보다 기적립 purchase_earn 합계가 적은 옵션을 대상으로 삼는다.
            // (나눠 확정·병합으로 목표액이 늘어난 옵션의 잔여분까지 스케줄러가 포착)
            // 빌더 서브쿼리로 표현 — raw SQL/테이블 별칭은 prefix 자동 적용을 받지 못하므로 별칭 없이 컬럼만 참조.
            ->where('opt.subtotal_earned_points_amount', '>', function ($sub) {
                $sub->from((new MileageTransaction)->getTable())
                    ->selectRaw('COALESCE(SUM(amount), 0)')
                    ->whereColumn('order_option_id', 'opt.id')
                    ->whereIn('type', self::EARN_NET_TYPES);
            })
            ->orderBy('opt.id', 'asc')
            ->select([
                'opt.id as option_id',
                'opt.order_id as order_id',
                'ord.user_id as user_id',
            ]);

        // 행만 보면 받을 몫이 있어도 나뉜 묶음(가족)이 이미 다 받은 행은 뺀다 — 남기면 지급되지 않는 행이
        // 매 실행의 처리 건수를 차지해 뒤의 정상 적립이 밀린다. 건수 제한은 거른 뒤의 개수로 센다.
        $targets = collect();
        $lastId = 0;
        do {
            $chunk = (clone $query)->where('opt.id', '>', $lastId)->limit(self::EARNABLE_CHUNK)->get();
            if ($chunk->isEmpty()) {
                break;
            }
            $lastId = (int) $chunk->last()->option_id;

            $payable = $this->payableByOption($chunk->pluck('order_id')->unique()->map(fn ($id) => (int) $id)->values()->all());
            foreach ($chunk as $row) {
                if (($payable[(int) $row->option_id] ?? 0.0) > 0) {
                    $targets->push($row);
                }
                if ($limit !== null && $targets->count() >= $limit) {
                    return $targets;
                }
            }
        } while ($chunk->count() === self::EARNABLE_CHUNK);

        return $targets;
    }

    /**
     * 주문들의 상품 행마다 지금 지급될 적립을 계산합니다.
     *
     * @param  array<int, int>  $orderIds  주문 ID 목록 (한 묶음)
     * @return array<int, float> 주문옵션 ID → 지급될 금액
     */
    private function payableByOption(array $orderIds): array
    {
        // audit:allow query-unbounded-get reason: 한 묶음(EARNABLE_CHUNK)의 주문에 속한 상품 행만 읽는다
        $rows = OrderOption::query()
            ->whereIn('order_id', $orderIds)
            ->toBase()
            ->get(EarnFamilyCalculator::COLUMNS);

        return array_map(
            static fn (array $state): float => $state['payable'],
            EarnFamilyCalculator::evaluate($rows, $this->sumNetEarnedByOption($rows->pluck('id')->map(fn ($id) => (int) $id)->all())),
        );
    }

    /**
     * {@inheritdoc}
     */
    public function findEarnLotForOption(int $orderOptionId): ?MileageTransaction
    {
        return MileageTransaction::query()
            ->where('order_option_id', $orderOptionId)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->first();
    }

    /**
     * {@inheritdoc}
     */
    public function findEarnLotForOptionForUpdate(int $orderOptionId): ?MileageTransaction
    {
        // 잠금은 트랜잭션 안에서만 의미가 있다 — 적립/회수 갱신 트랜잭션에서 호출한다
        return MileageTransaction::query()
            ->where('order_option_id', $orderOptionId)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->lockForUpdate()
            ->first();
    }

    /**
     * {@inheritdoc}
     */
    public function getActiveLotsForUser(int $userId): Collection
    {
        // audit:allow query-unbounded-get reason: 한 사용자의 잔액 산정용 활성 lot 전량 —
        // 잔액은 미소진 lot 의 합이라 일부만 읽으면 값이 틀린다. 소진된 lot 은 active()
        // 스코프에서 빠지므로 모수가 사용 이력에 비례해 늘지 않는다
        return MileageTransaction::query()
            ->where('user_id', $userId)
            ->active()
            ->get();
    }

    /**
     * {@inheritdoc}
     */
    public function getRemainingLotsByIds(?int $userId, array $lotIds): Collection
    {
        return MileageTransaction::query()
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->whereIn('id', $lotIds)
            ->where('remaining_amount', '>', 0)
            ->get();
    }

    /**
     * {@inheritdoc}
     */
    public function updateExpiry(MileageTransaction $lot, Carbon $expiresAt): void
    {
        $lot->expires_at = $expiresAt;
        $this->resetExpiryNoticeWhenMoved($lot);
        $lot->save();
    }

    /**
     * 만료일이 바뀌면 소멸 예정 알림을 보낸 표시를 비웁니다. (새 만료일 앞에서 다시 한 번 알린다)
     *
     * @param  MileageTransaction  $lot  만료일을 고쳐 담은 적립건 (저장 전)
     * @return void 반환값 없음
     */
    private function resetExpiryNoticeWhenMoved(MileageTransaction $lot): void
    {
        if ($lot->isDirty('expires_at')) {
            $lot->expiry_notified_at = null;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getUnnotifiedExpiringLots(int $userId, string $currency, Carbon $from, Carbon $to): Collection
    {
        // audit:allow query-unbounded-get reason: 회원 한 명의 한 통화에서 알릴 기간에 소멸할 묶음뿐이다 — 데이터 전체에 비례하지 않는다
        return MileageTransaction::query()
            ->forUserCurrency($userId, $currency)
            ->unnotifiedExpiringBetween($from, $to)
            ->orderBy('expires_at')
            ->get(['id', 'remaining_amount', 'expires_at']);
    }

    /**
     * {@inheritdoc}
     */
    public function markExpiryNotified(array $lotIds): int
    {
        if ($lotIds === []) {
            return 0;
        }

        return MileageTransaction::query()
            ->whereIn('id', array_map('intval', $lotIds))
            ->whereNull('expiry_notified_at')
            ->update(['expiry_notified_at' => now()]);
    }

    /**
     * {@inheritdoc}
     */
    public function detachUser(int $userId): int
    {
        return MileageTransaction::query()
            ->where('user_id', $userId)
            ->update(['user_id' => null]);
    }

    /**
     * {@inheritdoc}
     */
    public function getActiveLotsForUserForUpdate(int $userId): Collection
    {
        // audit:allow query-unbounded-get reason: 탈퇴 소멸은 활성 lot 전량을 0 으로 만들어야 한다 —
        // 일부만 읽으면 잔액이 남는다. 소진된 lot 은 active() 에서 빠져 모수가 사용 이력에 비례해 늘지 않는다
        return MileageTransaction::query()
            ->where('user_id', $userId)
            ->active()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * {@inheritdoc}
     */
    public function sumRemainingByType(int $userId, string $type, string $currency): float
    {
        return (float) MileageTransaction::query()
            ->where('user_id', $userId)
            ->where('type', $type)
            ->where('currency', $currency)
            ->where('remaining_amount', '>', 0)
            ->whereNull('expired_at')
            ->sum('remaining_amount');
    }

    /**
     * 사용자 표시 분류(earn/use/expire/adjust)에 해당하는 거래 유형 목록을 반환합니다.
     *
     * @param  string  $category  표시 분류
     * @return array<int, string> 거래 유형 값 목록
     */
    private function typesForCategory(string $category): array
    {
        $map = [];
        foreach (MileageTransactionTypeEnum::cases() as $case) {
            $map[$case->userDisplayCategory()][] = $case->value;
        }

        return $map[$category] ?? [];
    }

    /**
     * {@inheritDoc}
     */
    public function existsRestoreForClaimPayment(int $claimPaymentId): bool
    {
        return MileageTransaction::query()
            ->where('claim_payment_id', $claimPaymentId)
            ->where('type', MileageTransactionTypeEnum::REFUND_RESTORE->value)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function sumRestoredForClaimPayment(int $claimPaymentId): float
    {
        return (float) MileageTransaction::query()
            ->where('claim_payment_id', $claimPaymentId)
            ->where('type', MileageTransactionTypeEnum::REFUND_RESTORE->value)
            ->sum('amount');
    }

    /**
     * {@inheritDoc}
     */
    public function findUsageForClaimPayment(int $claimPaymentId): ?MileageTransaction
    {
        return MileageTransaction::query()
            ->where('claim_payment_id', $claimPaymentId)
            ->where('type', MileageTransactionTypeEnum::ORDER_USE->value)
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function sumAbsForPersonalPayment(int $personalPaymentId, string $type): float
    {
        return abs((float) MileageTransaction::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where('type', $type)
            ->sum('amount'));
    }

    /**
     * {@inheritDoc}
     */
    public function existsForPersonalPaymentRefund(int $personalPaymentRefundId, string $type): bool
    {
        return MileageTransaction::query()
            ->where('personal_payment_refund_id', $personalPaymentRefundId)
            ->where('type', $type)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function listForPersonalPayment(int $personalPaymentId): \Illuminate\Support\Collection
    {
        return MileageTransaction::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->orderBy('id')
            // audit:allow query-unbounded-get reason: 개인결제 한 건의 마일리지 거래(사용·적립·환불별 복원·회수)만이라 행 수가 그 건의 결제·환불 횟수에 묶인다
            ->get();
    }

    /**
     * 주문에 딸린 마일리지 거래 행의 칸을 모델 이벤트·수정 시각 갱신 없이 덮어씁니다. (개인정보 보유기간 삭제)
     *
     * @param  int  $orderId  주문 ID
     * @param  array<string, mixed>  $values  컬럼 => 값
     * @return int 갱신된 행 수
     */
    public function updateColumnsQuietlyByOrderId(int $orderId, array $values): int
    {
        return MileageTransaction::query()->where('order_id', $orderId)->toBase()->update($values);
    }

    /**
     * 그 주문의 클레임 추가결제를 가리키는 거래 행에서 추가결제 연결만 끊습니다. (수정 시각 보존)
     *
     * @param  int  $orderId  주문 ID
     * @return int 연결을 끊은 행 수
     */
    public function detachClaimPaymentsByOrderId(int $orderId): int
    {
        // 이 주문의 결제 ID 는 목록으로 끌어오지 않고 서브쿼리로 넘긴다.
        $claimPaymentIds = ClaimPayment::query()->select('id')->where('order_id', $orderId);

        return MileageTransaction::query()->whereIn('claim_payment_id', $claimPaymentIds)->toBase()->update(['claim_payment_id' => null]);
    }

    /**
     * 그 주문의 환불신청서를 가리키는 거래 행에서 환불 연결만 끊습니다. (수정 시각 보존)
     *
     * @param  int  $orderId  주문 ID
     * @return int 연결을 끊은 행 수
     */
    public function detachOrderRefundsByOrderId(int $orderId): int
    {
        // 이 주문의 신청서 ID 는 목록으로 끌어오지 않고 서브쿼리로 넘긴다.
        $refundIds = OrderRefund::query()->select('id')->where('order_id', $orderId);

        return MileageTransaction::query()->whereIn('order_refund_id', $refundIds)->toBase()->update(['order_refund_id' => null]);
    }
}
