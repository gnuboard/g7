<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Models\ProductReviewImage;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGradeHistory;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;

/**
 * 회원 등급 배정·이력·실적 저장소 구현.
 */
class UserGradeRepository implements UserGradeRepositoryInterface
{
    /** 승인 대기를 비우는 값 */
    private const EMPTY_PENDING = [
        'pending_grade_id' => null,
        'pending_direction' => null,
        'pending_since' => null,
        'pending_metrics' => null,
    ];

    /**
     * {@inheritDoc}
     */
    public function findByUser(int $userId): ?UserGrade
    {
        return UserGrade::query()->with(['grade', 'pendingGrade'])->find($userId);
    }

    /**
     * {@inheritDoc}
     */
    public function findManyByUsers(array $userIds): Collection
    {
        if ($userIds === []) {
            return new Collection;
        }

        return UserGrade::query()->whereIn('user_id', $userIds)->get()->keyBy('user_id');
    }

    /**
     * {@inheritDoc}
     */
    public function upsert(int $userId, array $data): UserGrade
    {
        $row = UserGrade::query()->find($userId);
        if ($row === null) {
            $row = new UserGrade(['user_id' => $userId]);
            $row->user_id = $userId;
        }
        $row->fill($data);
        $row->save();

        return $row;
    }

    /**
     * {@inheritDoc}
     */
    public function createHistory(array $data): UserGradeHistory
    {
        return UserGradeHistory::query()->create($data + ['created_at' => now()]);
    }

    /**
     * {@inheritDoc}
     */
    public function paginateHistory(int $userId, int $perPage): LengthAwarePaginator
    {
        return UserGradeHistory::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            // 이력 표(고객 내 등급·관리자 회원 등급 탭)가 쓰는 컬럼만 — 산정 지표(metrics)는 읽지 않는다
            ->paginate($perPage, ['id', 'user_id', 'from_grade_id', 'to_grade_id', 'from_grade_name', 'to_grade_name', 'reason_type', 'reason', 'actor_id', 'created_at']);
    }

    /**
     * {@inheritDoc}
     */
    public function paginatePending(array $filters): LengthAwarePaginator
    {
        return UserGrade::query()
            // audit:allow list-repository-eager-load-vs-resource reason: 대기 목록은 Resource 없이 모델 직렬화로 나가고 관리자 대기 탭이 pending_grade.name 을 그린다
            ->with(['grade', 'pendingGrade', 'user:id,uuid,name,nickname,email,status,display_name_kind'])
            ->whereNotNull('pending_grade_id')
            ->when(! empty($filters['direction']), fn ($q) => $q->where('pending_direction', $filters['direction']))
            // 회원 한정(「이 회원으로 검색」) — 회원 uuid 하나로 좁힌다
            ->when(! empty($filters['user_uuid']), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('uuid', $filters['user_uuid'])))
            ->orderBy('pending_since')
            // audit:allow repository-pagination-key-tiebreak reason: 이 표의 기본키는 user_id 다(UserGrade::$primaryKey) — 기본키로 닫는다
            ->orderBy('user_id')
            // 대기 탭이 쓰는 컬럼만 — 지난 산정 지표(metrics)는 읽지 않는다
            ->paginate((int) ($filters['per_page'] ?? 20), ['user_id', 'grade_id', 'pending_grade_id', 'pending_direction', 'pending_since', 'pending_rejected_at', 'pending_metrics']);
    }

    /**
     * {@inheritDoc}
     */
    public function findPendingByUsers(array $userIds): Collection
    {
        return UserGrade::query()->with(['grade', 'pendingGrade'])
            ->whereIn('user_id', $userIds)
            ->whereNotNull('pending_grade_id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function countPending(): int
    {
        return UserGrade::query()->whereNotNull('pending_grade_id')->count();
    }

    /**
     * {@inheritDoc}
     */
    public function clearPendingTo(int $gradeId): int
    {
        return UserGrade::query()->where('pending_grade_id', $gradeId)->update(self::EMPTY_PENDING);
    }

    /**
     * {@inheritDoc}
     */
    public function moveGrade(int $fromGradeId, int $toGradeId): array
    {
        $userIds = UserGrade::query()->where('grade_id', $fromGradeId)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($userIds !== []) {
            UserGrade::query()->whereIn('user_id', $userIds)->update(['grade_id' => $toGradeId, 'assigned_at' => now()]);

            // 옮긴 등급과 같거나 방향이 어긋난 승인 대기는 비운다 — 남기면 같은 등급으로 「변경」되거나 승급 대기가 강등이 된다
            $toRank = (int) MemberGrade::query()->whereKey($toGradeId)->value('rank');
            UserGrade::query()
                ->whereIn('user_id', $userIds)
                ->whereNotNull('pending_grade_id')
                ->where(fn ($q) => $q->where('pending_grade_id', $toGradeId)
                    ->orWhere(fn ($up) => $up->where('pending_direction', 'up')
                        ->whereIn('pending_grade_id', MemberGrade::query()->where('rank', '<=', $toRank)->select('id')))
                    ->orWhere(fn ($down) => $down->where('pending_direction', 'down')
                        ->whereIn('pending_grade_id', MemberGrade::query()->where('rank', '>=', $toRank)->select('id'))))
                ->update(self::EMPTY_PENDING);
        }

        return $userIds;
    }

    /**
     * {@inheritDoc}
     */
    public function countByGrade(?int $signupGradeId): array
    {
        return $this->groupCountByGrade($this->membersQuery(), $signupGradeId);
    }

    /**
     * {@inheritDoc}
     */
    public function countNotEvaluatedByGrade(?int $signupGradeId): array
    {
        // 산정 대상(chunkActiveUserIds)은 활성 회원뿐 — 목록 회원 수(탈퇴 제외)에서 그 나머지
        return $this->groupCountByGrade($this->membersQuery()->where('u.status', '!=', UserStatus::Active->value), $signupGradeId);
    }

    /**
     * 회원 질의를 등급별로 셉니다 (행 없는 회원은 가입 등급으로).
     *
     * @param  QueryBuilder  $query  회원 질의 (u·ug 별칭)
     * @param  int|null  $signupGradeId  가입 등급 ID
     * @return array<int, int> 등급 ID => 회원 수
     */
    private function groupCountByGrade(QueryBuilder $query, ?int $signupGradeId): array
    {
        $w = $this->wrapper();
        $rows = $query
            ->selectRaw('COALESCE('.$w('ug.grade_id').', ?) as gid, COUNT(*) as cnt', [$signupGradeId ?? 0])
            ->groupBy('gid')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->gid] = (int) $row->cnt;
        }

        return $counts;
    }

    /**
     * {@inheritDoc}
     */
    public function paginateMembers(int $gradeId, ?int $signupGradeId, array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $w = $this->wrapper();

        return $this->membersQuery()
            ->whereRaw('COALESCE('.$w('ug.grade_id').', ?) = ?', [$signupGradeId ?? 0, $gradeId])
            ->when($search !== '', fn (QueryBuilder $q) => $q->where(fn (QueryBuilder $w) => $w
                ->where('u.name', 'like', '%'.$search.'%')
                ->orWhere('u.email', 'like', '%'.$search.'%')
                ->orWhere('u.nickname', 'like', '%'.$search.'%')))
            ->orderByDesc('u.id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['u.id', 'u.uuid', 'u.name', 'u.nickname', 'u.email', 'u.created_at', 'ug.locked', 'ug.locked_until', 'ug.assigned_at', 'ug.pending_grade_id']);
    }

    /**
     * {@inheritDoc}
     */
    public function chunkActiveUserIds(int $size, callable $callback, ?array $onlyUserIds = null): void
    {
        User::query()
            ->where('status', UserStatus::Active->value)
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('id', $onlyUserIds))
            ->select('id')
            ->chunkById($size, fn ($users) => $callback($users->pluck('id')->map(fn ($id) => (int) $id)->all()));
    }

    /**
     * {@inheritDoc}
     */
    public function countActiveUsers(): int
    {
        return User::query()->where('status', UserStatus::Active->value)->count();
    }

    /**
     * {@inheritDoc}
     */
    public function purchaseMetrics(array $userIds, ?CarbonImmutable $from, ?CarbonImmutable $to, string $amountBasis, float $minOrderAmount): array
    {
        if ($userIds === []) {
            return [];
        }

        $w = $this->wrapper();
        $amountExpr = match ($amountBasis) {
            'paid' => $w('oo.subtotal_paid_amount'),
            'list' => $w('oo.subtotal_price'),
            default => '('.$w('oo.subtotal_paid_amount').' + '.$w('oo.subtotal_points_used_amount').')',
        };
        $appTz = (string) config('app.timezone');

        // 주문 단위 합을 먼저 낸다 — 주문 수는 그 합이 최소 금액 이상인 주문만 센다(D5)
        $perOrder = DB::table((new OrderOption)->getTable().' as oo')
            ->join((new Order)->getTable().' as o', 'o.id', '=', 'oo.order_id')
            ->whereIn('o.user_id', $userIds)
            ->where('oo.option_status', OrderStatusEnum::CONFIRMED->value)
            ->whereNotNull('oo.confirmed_at')
            ->when($from !== null, fn ($q) => $q->where('oo.confirmed_at', '>=', $from->setTimezone($appTz)->toDateTimeString()))
            ->when($to !== null, fn ($q) => $q->where('oo.confirmed_at', '<=', $to->setTimezone($appTz)->toDateTimeString()))
            ->groupBy('o.user_id', 'o.id')
            ->selectRaw($w('o.user_id').' as uid, '.$w('o.id').' as oid, SUM('.$amountExpr.') as amount, MAX('.$w('oo.confirmed_at').') as last_at')
            ->get();

        $metrics = [];
        foreach ($perOrder as $row) {
            $uid = (int) $row->uid;
            $metrics[$uid] ??= ['purchase_amount' => 0.0, 'order_count' => 0, 'last_confirmed_at' => null];
            $metrics[$uid]['purchase_amount'] += (float) $row->amount;
            if ((float) $row->amount >= $minOrderAmount) {
                $metrics[$uid]['order_count']++;
            }
            if ($metrics[$uid]['last_confirmed_at'] === null || $row->last_at > $metrics[$uid]['last_confirmed_at']) {
                $metrics[$uid]['last_confirmed_at'] = $row->last_at;
            }
        }

        return $metrics;
    }

    /**
     * {@inheritDoc}
     */
    public function reviewCounts(array $userIds, ?CarbonImmutable $from, ?CarbonImmutable $to, bool $photoOnly): array
    {
        if ($userIds === []) {
            return [];
        }

        $appTz = (string) config('app.timezone');
        $w = $this->wrapper();
        $reviewTable = (new ProductReview)->getTable();
        $rows = DB::table($reviewTable.' as r')
            ->whereIn('r.user_id', $userIds)
            ->whereNull('r.deleted_at')
            ->when($from !== null, fn ($q) => $q->where('r.created_at', '>=', $from->setTimezone($appTz)->toDateTimeString()))
            ->when($to !== null, fn ($q) => $q->where('r.created_at', '<=', $to->setTimezone($appTz)->toDateTimeString()))
            ->when($photoOnly, fn ($q) => $q->whereExists(fn ($e) => $e->selectRaw('1')
                ->from((new ProductReviewImage)->getTable().' as ri')
                ->whereColumn('ri.review_id', 'r.id')))
            ->groupBy('r.user_id')
            ->selectRaw($w('r.user_id').' as uid, COUNT(*) as cnt')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->uid] = (int) $row->cnt;
        }

        return $counts;
    }

    /**
     * {@inheritDoc}
     */
    public function joinedAt(array $userIds): array
    {
        return User::query()->whereIn('id', $userIds)->pluck('created_at', 'id')
            // audit:allow datetime-display-user-timezone reason: 산정 엔진이 다시 parse 하는 기계값(UTC) — 표시하지 않는다
            ->map(fn ($at) => $at?->toDateTimeString())->all();
    }

    /**
     * {@inheritDoc}
     */
    public function findExpiredLocks(CarbonImmutable $today): Collection
    {
        return UserGrade::query()
            ->where('locked', true)
            ->whereNotNull('locked_until')
            // audit:allow datetime-display-user-timezone reason: locked_until(사이트 날짜 컬럼) 비교 기계값 — $today 는 사이트 시간대
            ->where('locked_until', '<', $today->toDateString())
            // audit:allow query-unbounded-get reason: 고정 기간이 지난 회원만 — 매일 풀어 locked=false 가 되므로 하루치 만료 수에 묶인다
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function chunkUserIdsInGrade(int $gradeId, bool $includeRowless, int $size, callable $callback): void
    {
        $query = $this->membersQuery()
            ->where('u.status', UserStatus::Active->value)
            ->when($includeRowless,
                fn ($q) => $q->where(fn ($w) => $w->where('ug.grade_id', $gradeId)->orWhereNull('ug.user_id')),
                fn ($q) => $q->where('ug.grade_id', $gradeId))
            ->select('u.id');

        $query->orderBy('u.id')->chunk($size, fn ($rows) => $callback($rows->pluck('id')->map(fn ($id) => (int) $id)->all()));
    }

    /**
     * {@inheritDoc}
     */
    public function purgeUser(int $userId): void
    {
        UserGradeHistory::query()->where('user_id', $userId)->delete();
        UserGrade::query()->where('user_id', $userId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function userIdsWithGradeQuery(array $gradeIds, bool $in): QueryBuilder
    {
        return DB::table((new UserGrade)->getTable())->select('user_id')
            ->when($in, fn (QueryBuilder $q) => $q->whereIn('grade_id', $gradeIds), fn (QueryBuilder $q) => $q->whereNotIn('grade_id', $gradeIds));
    }

    /**
     * {@inheritDoc}
     */
    public function lockedUserIdsQuery(CarbonImmutable $today): QueryBuilder
    {
        // UserGrade::isLockedNow() 와 같은 기준 — 고정 켜짐 + (끝나는 날 없음 또는 오늘 이후)
        return DB::table((new UserGrade)->getTable())->select('user_id')
            ->where('locked', true)
            // audit:allow datetime-display-user-timezone reason: locked_until(사이트 날짜 컬럼) 비교 기계값 — $today 는 사이트 시간대
            ->where(fn (QueryBuilder $q) => $q->whereNull('locked_until')->orWhere('locked_until', '>=', $today->toDateString()));
    }

    /**
     * {@inheritDoc}
     */
    public function monthlyGradeSales(CarbonImmutable $from): array
    {
        $w = $this->wrapper();
        $month = 'DATE_FORMAT('.$w('oo.confirmed_at').", '%Y-%m')";

        return DB::table((new OrderOption)->getTable().' as oo')
            ->join((new Order)->getTable().' as o', 'o.id', '=', 'oo.order_id')
            ->whereNotNull('oo.confirmed_at')
            ->where('oo.confirmed_at', '>=', $from->setTimezone(config('app.timezone'))->toDateTimeString())
            ->groupByRaw($month.', COALESCE('.$w('o.user_grade_id').', 0)')
            ->selectRaw($month.' as month, COALESCE('.$w('o.user_grade_id').', 0) as grade_id, '
                .'SUM('.$w('oo.subtotal_paid_amount').') as confirmed_amount, '
                .'SUM('.$w('oo.timesale_discount_amount').') as timesale, '
                .'SUM('.$w('oo.exhibition_discount_amount').') as exhibition, '
                .'SUM('.$w('oo.grade_discount_amount').') as grade')
            ->orderBy('month')
            ->get()
            ->map(fn ($r) => [
                'month' => (string) $r->month,
                'grade_id' => (int) $r->grade_id,
                'confirmed_amount' => (float) $r->confirmed_amount,
                'timesale' => (float) $r->timesale,
                'exhibition' => (float) $r->exhibition,
                'grade' => (float) $r->grade,
            ])->all();
    }

    /**
     * {@inheritDoc}
     */
    public function newExportQuery(array $filters, ?array $ids, ?int $signupGradeId): EloquentBuilder
    {
        $userTable = (new User)->getTable();
        $w = $this->wrapper();
        $search = trim((string) ($filters['search'] ?? ''));
        $gradeExpr = 'COALESCE('.$w('ug.grade_id').', '.(int) ($signupGradeId ?? 0).')';

        return User::query()
            ->from($userTable)
            ->leftJoin((new UserGrade)->getTable().' as ug', 'ug.user_id', '=', $userTable.'.id')
            ->where($userTable.'.status', '!=', UserStatus::Withdrawn->value)
            ->select([$userTable.'.*', 'ug.locked as ug_locked', 'ug.locked_until as ug_locked_until', 'ug.assigned_at as ug_assigned_at',
                'ug.last_promoted_at as ug_last_promoted_at', 'ug.evaluated_at as ug_evaluated_at', 'ug.metrics as ug_metrics'])
            ->selectRaw($gradeExpr.' as ug_grade_id')
            ->when($ids !== null, fn (EloquentBuilder $q) => $q->whereIn($userTable.'.id', $ids))
            ->when(! empty($filters['grade_id']), fn (EloquentBuilder $q) => $q->whereRaw($gradeExpr.' = ?', [(int) $filters['grade_id']]))
            ->when(isset($filters['locked']) && $filters['locked'] !== '', fn (EloquentBuilder $q) => (bool) $filters['locked']
                ? $q->where('ug.locked', true)
                : $q->where(fn (EloquentBuilder $w) => $w->whereNull('ug.locked')->orWhere('ug.locked', false)))
            ->when($search !== '', fn (EloquentBuilder $q) => $q->where(fn (EloquentBuilder $s) => $s
                ->where($userTable.'.name', 'like', '%'.$search.'%')
                ->orWhere($userTable.'.email', 'like', '%'.$search.'%')
                ->orWhere($userTable.'.nickname', 'like', '%'.$search.'%')));
    }

    /**
     * 회원 + 등급 행 left join (탈퇴 제외).
     *
     * @return QueryBuilder 질의
     */
    private function membersQuery(): QueryBuilder
    {
        return DB::table((new User)->getTable().' as u')
            ->leftJoin((new UserGrade)->getTable().' as ug', 'ug.user_id', '=', 'u.id')
            ->where('u.status', '!=', UserStatus::Withdrawn->value);
    }

    /**
     * 원시 식 안의 별칭 열 이름을 테이블 접두사까지 붙여 감쌉니다 (별칭도 접두사가 붙는다).
     *
     * @return callable(string): string 감싸기
     */
    private function wrapper(): callable
    {
        $grammar = DB::connection()->getQueryGrammar();

        return fn (string $column): string => $grammar->wrap($column);
    }
}
