<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Models\ActivityLog;
use App\Models\User;
use App\Repositories\Concerns\FiltersByDateRange;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptTransactionType;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentRefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;

/**
 * 개인결제 Repository
 *
 * 목록·상태 칩·내보내기가 **같은 필터 메서드**(`applyListFilters()`)를 지난다 — 필터를 복제하면
 * 화면은 걸러진 건수인데 파일은 전건이 되는 어긋남이 조용히 생긴다.
 */
class PersonalPaymentRepository implements PersonalPaymentRepositoryInterface
{
    use FiltersByDateRange;

    /** 개인정보를 가린 받는 사람 이름 */
    public const MASK = '***';

    /** 정렬 화이트리스트 */
    private const SORTS = [
        'created_at_desc' => ['created_at', 'desc'],
        'created_at_asc' => ['created_at', 'asc'],
        'amount_desc' => ['amount', 'desc'],
        'amount_asc' => ['amount', 'asc'],
        'expires_at_asc' => ['expires_at', 'asc'],
    ];

    /** 날짜 종류 화이트리스트 */
    private const DATE_TYPES = ['created_at', 'expires_at', 'paid_at'];

    /** 쪽 크기 화이트리스트 */
    private const PER_PAGES = [10, 20, 50, 100];

    /**
     * 관리자·마이페이지 목록이 읽는 컬럼 — 넓은 text 컬럼(`content`·`admin_memo`·`link_token_encrypted`)을 뺀 나머지.
     *
     * 목록 행(PersonalPaymentListResource)과 수정·삭제 가능 판정(editBlockReason·deleteBlockReason —
     * status·payment_started_at·id)이 쓰는 값이 모두 여기 있다. 마이페이지 카드는 결제 링크를 다시 만들므로
     * `link_token_encrypted` 를 더해 읽는다(USER_LIST_EXTRA_COLUMNS).
     *
     * @var array<int, string>
     */
    private const LIST_COLUMNS = [
        'id', 'payment_number', 'status', 'title', 'amount', 'currency', 'tax_type',
        'user_id', 'recipient_name', 'recipient_phone', 'recipient_email', 'recipient_locale', 'order_id',
        'allowed_payment_methods', 'expires_at', 'paid_amount', 'refunded_amount',
        'paid_at', 'refunded_at', 'cancelled_at', 'expired_at_marked', 'payment_started_at',
        'allow_mileage_use', 'mileage_earn_amount', 'mileage_used_amount', 'mileage_earned_amount',
        'mileage_earn_reclaimed_amount', 'mileage_use_restored_amount',
        'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at',
    ];

    /**
     * 마이페이지 목록이 목록 컬럼에 더해 읽는 컬럼 (카드의 결제 링크 주소)
     *
     * @var array<int, string>
     */
    private const USER_LIST_EXTRA_COLUMNS = ['link_token_encrypted'];

    /**
     * 보유기간(개인정보 파기) 대상 목록이 읽는 컬럼 — 대상 행(번호·받는 사람·상태·종결 시각)과 삭제 여부
     *
     * @var array<int, string>
     */
    private const RETENTION_COLUMNS = [
        'id', 'payment_number', 'recipient_name', 'status',
        'refunded_at', 'paid_at', 'cancelled_at', 'expired_at_marked', 'updated_at', 'deleted_at',
    ];

    /**
     * {@inheritDoc}
     */
    public function create(array $data): PersonalPayment
    {
        return PersonalPayment::create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(PersonalPayment $payment, array $data): PersonalPayment
    {
        $payment->fill($data)->save();

        return $payment;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(PersonalPayment $payment): void
    {
        $payment->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function findByNumber(string $paymentNumber): ?PersonalPayment
    {
        return PersonalPayment::query()->where('payment_number', $paymentNumber)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findByNumberForUpdate(string $paymentNumber): ?PersonalPayment
    {
        return PersonalPayment::query()->where('payment_number', $paymentNumber)->lockForUpdate()->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findForUpdate(int $id): ?PersonalPayment
    {
        return PersonalPayment::query()->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findByTokenHash(string $tokenHash): ?PersonalPayment
    {
        return PersonalPayment::query()->where('link_token_hash', $tokenHash)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findManyByNumbers(array $paymentNumbers): Collection
    {
        if ($paymentNumbers === []) {
            return collect();
        }

        return PersonalPayment::query()->whereIn('payment_number', array_values(array_unique($paymentNumbers)))->get();
    }

    /**
     * {@inheritDoc}
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        $query = PersonalPayment::query()
            ->with(['user:'.User::displayColumns(), 'order:id,order_number', 'creator:'.User::displayColumns(), 'transactions']);

        $this->applyListFilters($query, $filters);

        [$column, $direction] = self::SORTS[$filters['sort'] ?? 'created_at_desc'] ?? self::SORTS['created_at_desc'];
        $query->orderBy($column, $direction)->orderBy('id', $direction);

        $perPage = (int) ($filters['per_page'] ?? 20);
        if (! in_array($perPage, self::PER_PAGES, true)) {
            $perPage = 20;
        }

        return $query->paginate($perPage, self::LIST_COLUMNS);
    }

    /**
     * {@inheritDoc}
     */
    public function statusCounts(array $filters): array
    {
        unset($filters['status']);

        $query = PersonalPayment::query();
        $this->applyListFilters($query, $filters);

        $rows = $query->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->all();

        $counts = ['all' => 0];
        foreach (PersonalPaymentStatusEnum::values() as $value) {
            $counts[$value] = (int) ($rows[$value] ?? 0);
            $counts['all'] += $counts[$value];
        }

        return $counts;
    }

    /**
     * {@inheritDoc}
     */
    public function newExportQuery(array $filters, ?array $ids = null): Builder
    {
        $query = PersonalPayment::query()->with(['user:id,uuid', 'order:id,order_number', 'transactions', 'refunds']);

        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        $this->applyListFilters($query, $filters);

        return $query->orderBy('id');
    }

    /**
     * 목록·상태 칩·내보내기 공용 필터를 적용합니다.
     *
     * @param  Builder  $query  쿼리
     * @param  array<string, mixed>  $filters  필터
     * @return void
     */
    private function applyListFilters(Builder $query, array $filters): void
    {
        $statuses = array_values(array_intersect((array) ($filters['status'] ?? []), PersonalPaymentStatusEnum::values()));
        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        // 결제수단: 결제 완료 건은 실제 결제한 수단, 아직 결제 전 건은 허용 목록에 그 수단이 있는지로 본다.
        $methods = array_values(array_filter((array) ($filters['payment_method'] ?? []), 'is_string'));
        if ($methods !== []) {
            $query->where(function (Builder $q) use ($methods) {
                $q->whereHas('transactions', function (Builder $t) use ($methods) {
                    $t->whereIn('payment_method', $methods)
                        ->whereIn('status', [PersonalPaymentTransactionStatusEnum::PAID->value, PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT->value]);
                })->orWhere(function (Builder $open) use ($methods) {
                    $open->whereIn('status', [PersonalPaymentStatusEnum::PENDING->value]);
                    $open->where(function (Builder $any) use ($methods) {
                        foreach ($methods as $method) {
                            $any->orWhereJsonContains('allowed_payment_methods', $method);
                        }
                    });
                });
            });
        }

        $dateType = in_array($filters['date_type'] ?? null, self::DATE_TYPES, true) ? $filters['date_type'] : 'created_at';
        if (! empty($filters['start_date']) || ! empty($filters['end_date'])) {
            $this->applyViewerDateRangeFilter($query, $dateType, $filters['start_date'] ?? null, $filters['end_date'] ?? null);
        }

        if (isset($filters['min_amount']) && is_numeric($filters['min_amount'])) {
            $query->where('amount', '>=', (float) $filters['min_amount']);
        }
        if (isset($filters['max_amount']) && is_numeric($filters['max_amount'])) {
            $query->where('amount', '<=', (float) $filters['max_amount']);
        }

        if (! empty($filters['user_uuid'])) {
            $query->whereHas('user', fn (Builder $u) => $u->where('uuid', $filters['user_uuid']));
        }

        $orderLink = $filters['order_link'] ?? null;
        if ($orderLink === 'linked') {
            $query->whereNotNull('order_id');
        } elseif ($orderLink === 'unlinked') {
            $query->whereNull('order_id');
        }

        $recipientType = $filters['recipient_type'] ?? null;
        if ($recipientType === 'member') {
            $query->whereNotNull('user_id');
        } elseif ($recipientType === 'guest') {
            $query->whereNull('user_id');
        }

        $keyword = trim((string) ($filters['search_keyword'] ?? ''));
        if ($keyword !== '') {
            $like = '%'.addcslashes($keyword, '%_\\').'%';
            $field = $filters['search_field'] ?? 'all';

            $query->where(function (Builder $q) use ($field, $keyword, $like) {
                if ($field === 'all' || $field === 'payment_number') {
                    $q->orWhere('payment_number', 'like', $like);
                }
                if ($field === 'all' || $field === 'recipient_name') {
                    $q->orWhere('recipient_name', 'like', $like);
                }
                if ($field === 'all' || $field === 'recipient_phone') {
                    $digits = preg_replace('/\D/', '', $keyword);
                    if ($digits !== '') {
                        $q->orWhere('recipient_phone', 'like', '%'.$digits.'%');
                    }
                }
                if ($field === 'all' || $field === 'member_email') {
                    $q->orWhere('recipient_email', 'like', $like)
                        ->orWhereHas('user', fn (Builder $u) => $u->where('email', 'like', $like));
                }
                if ($field === 'all' || $field === 'title') {
                    $q->orWhere('title', 'like', $like);
                }
                if ($field === 'all' || $field === 'order_number') {
                    $q->orWhereHas('order', fn (Builder $o) => $o->where('order_number', 'like', $like));
                }
            });
        }
    }

    /**
     * {@inheritDoc}
     */
    public function listForOrder(int $orderId): Collection
    {
        return PersonalPayment::query()
            ->with('transactions')
            ->where('order_id', $orderId)
            ->orderBy('id')
            // audit:allow query-unbounded-get reason: 원 주문 한 건에 운영자가 손으로 연결한 개인결제만이라 행 수가 그 주문의 추가 결제 건수에 묶인다 — 주문 상세 카드가 전부 그린다
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function listGroupedByOrders(array $orderIds): Collection
    {
        if ($orderIds === []) {
            return collect();
        }

        return PersonalPayment::query()
            ->with('transactions')
            ->whereIn('order_id', $orderIds)
            ->orderBy('id')
            ->get()
            ->groupBy('order_id');
    }

    /**
     * {@inheritDoc}
     */
    public function paginateForUser(int $userId, array $filters): LengthAwarePaginator
    {
        $query = PersonalPayment::query()->with('transactions')->where('user_id', $userId);

        $status = $filters['status'] ?? null;
        if (is_string($status) && in_array($status, PersonalPaymentStatusEnum::values(), true)) {
            $query->where('status', $status);
        }

        $perPage = (int) ($filters['per_page'] ?? 10);

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate(max(1, min(50, $perPage)), [...self::LIST_COLUMNS, ...self::USER_LIST_EXTRA_COLUMNS]);
    }

    /**
     * {@inheritDoc}
     */
    public function listPastDueOpen(CarbonInterface $now, int $limit): Collection
    {
        return PersonalPayment::query()
            ->whereIn('status', [PersonalPaymentStatusEnum::PENDING->value, PersonalPaymentStatusEnum::WAITING_DEPOSIT->value])
            ->where('expires_at', '<=', $now)
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function createTransaction(array $data): PersonalPaymentTransaction
    {
        return PersonalPaymentTransaction::create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function updateTransaction(PersonalPaymentTransaction $transaction, array $data): PersonalPaymentTransaction
    {
        $transaction->fill($data)->save();

        return $transaction;
    }

    /**
     * {@inheritDoc}
     */
    public function openTransactions(int $personalPaymentId): Collection
    {
        return PersonalPaymentTransaction::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->whereIn('status', [PersonalPaymentTransactionStatusEnum::IN_PROGRESS->value, PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT->value])
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function latestTransaction(int $personalPaymentId): ?PersonalPaymentTransaction
    {
        return PersonalPaymentTransaction::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function paidTransaction(int $personalPaymentId): ?PersonalPaymentTransaction
    {
        return PersonalPaymentTransaction::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where('status', PersonalPaymentTransactionStatusEnum::PAID->value)
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findTransactionByPgId(string $transactionId): ?PersonalPaymentTransaction
    {
        return PersonalPaymentTransaction::query()->where('transaction_id', $transactionId)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function hasPaymentRecord(int $personalPaymentId): bool
    {
        return PersonalPaymentTransaction::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where(function (Builder $q) {
                $q->whereIn('status', [PersonalPaymentTransactionStatusEnum::PAID->value, PersonalPaymentTransactionStatusEnum::WAITING_DEPOSIT->value])
                    ->orWhereNotNull('paid_at');
            })
            ->exists()
            || PersonalPaymentRefund::query()->where('personal_payment_id', $personalPaymentId)->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function createRefund(array $data): PersonalPaymentRefund
    {
        return PersonalPaymentRefund::create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function updateRefund(PersonalPaymentRefund $refund, array $data): PersonalPaymentRefund
    {
        $refund->fill($data)->save();

        return $refund;
    }

    /**
     * {@inheritDoc}
     */
    public function hasPendingRefund(int $personalPaymentId): bool
    {
        return PersonalPaymentRefund::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where('status', PersonalPaymentRefundStatusEnum::PENDING->value)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function createCashReceipt(array $data): PersonalPaymentCashReceipt
    {
        return PersonalPaymentCashReceipt::create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function updateCashReceipt(PersonalPaymentCashReceipt $receipt, array $data): PersonalPaymentCashReceipt
    {
        $receipt->fill($data)->save();

        return $receipt;
    }

    /**
     * {@inheritDoc}
     */
    public function activeCashReceipt(int $personalPaymentId): ?PersonalPaymentCashReceipt
    {
        return PersonalPaymentCashReceipt::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where('transaction_type', CashReceiptTransactionType::ISSUE->value)
            ->where('issue_status', CashReceiptIssueStatus::COMPLETED->value)
            ->whereNull('slot_released_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function countCashReceiptIssuesUpTo(int $personalPaymentId, int $receiptId): int
    {
        return PersonalPaymentCashReceipt::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where('transaction_type', CashReceiptTransactionType::ISSUE->value)
            ->where('id', '<=', $receiptId)
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function sumCompletedRefundPgAmount(int $personalPaymentId): float
    {
        return (float) PersonalPaymentRefund::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where('status', PersonalPaymentRefundStatusEnum::COMPLETED->value)
            ->sum('pg_amount');
    }

    /**
     * {@inheritDoc}
     */
    public function sumCompletedRefundMileageAmount(int $personalPaymentId): float
    {
        return (float) PersonalPaymentRefund::query()
            ->where('personal_payment_id', $personalPaymentId)
            ->where('status', PersonalPaymentRefundStatusEnum::COMPLETED->value)
            ->sum('mileage_restore_amount');
    }

    /**
     * {@inheritDoc}
     */
    public function paginateActivityLogs(PersonalPayment $payment, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $sortOrder = ($filters['sort_order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $refundIds = $payment->refunds()->pluck('id')->all();

        return ActivityLog::query()
            ->with('user:'.User::displayColumns())
            ->where(function (Builder $q) use ($payment, $refundIds) {
                $q->where(function (Builder $sub) use ($payment) {
                    $sub->where('loggable_type', $payment->getMorphClass())->where('loggable_id', $payment->getKey());
                });

                if ($refundIds !== []) {
                    $q->orWhere(function (Builder $sub) use ($refundIds) {
                        $sub->where('loggable_type', (new PersonalPaymentRefund)->getMorphClass())->whereIn('loggable_id', $refundIds);
                    });
                }
            })
            ->orderBy('created_at', $sortOrder)
            ->orderBy('id', $sortOrder)
            // audit:allow repository-paginate-column-pruning reason: 개인결제 한 건과 그 환불의 이력만 고른다 — 행 수가 한 건의 처리 이력에 묶여 OFFSET 이 깊어지지 않고, 활동 로그 리소스가 변경 내역(properties)을 그대로 그린다
            ->paginate($perPage);
    }

    /**
     * {@inheritDoc}
     */
    public function sumPaidBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        $row = PersonalPaymentTransaction::query()
            ->where('status', PersonalPaymentTransactionStatusEnum::PAID->value)
            ->where('paid_at', '>=', $from)
            ->where('paid_at', '<', $to)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as amt, COALESCE(SUM(mileage_amount), 0) as mil')
            ->first();

        return [
            'count' => (int) ($row->cnt ?? 0),
            'amount' => (float) ($row->amt ?? 0),
            'mileage' => (float) ($row->mil ?? 0),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function sumRefundedBetween(CarbonInterface $from, CarbonInterface $to): float
    {
        return (float) PersonalPaymentRefund::query()
            ->where('status', PersonalPaymentRefundStatusEnum::COMPLETED->value)
            ->where('refunded_at', '>=', $from)
            ->where('refunded_at', '<', $to)
            ->sum('amount');
    }

    /**
     * {@inheritDoc}
     */
    public function listRetentionDue(CarbonInterface $closedBefore, int $limit): Collection
    {
        return $this->retentionQuery($closedBefore)->orderBy('id')->limit($limit)->get();
    }

    /**
     * {@inheritDoc}
     */
    public function countRetentionDue(CarbonInterface $closedBefore): int
    {
        return $this->retentionQuery($closedBefore)->count();
    }

    /**
     * {@inheritDoc}
     */
    public function paginateRetentionDue(CarbonInterface $closedBefore, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->retentionQuery($closedBefore)
            ->orderByRaw('COALESCE(refunded_at, paid_at, cancelled_at, expired_at_marked, updated_at)')
            ->orderBy('id')
            ->paginate($perPage, self::RETENTION_COLUMNS, 'page', $page);
    }

    /**
     * 보유기간 대상 쿼리 — 종결 상태 + 종결 시각이 기준 전 + 아직 가리지 않음 + 처리 중 환불 없음 (S22)
     *
     * @param  CarbonInterface  $closedBefore  기준 시각
     * @return Builder 쿼리
     */
    private function retentionQuery(CarbonInterface $closedBefore): Builder
    {
        $closed = array_map(fn ($s) => $s->value, array_filter(PersonalPaymentStatusEnum::cases(), fn ($s) => $s->isClosed()));
        $table = (new PersonalPayment)->getTable();

        return PersonalPayment::withTrashed()
            ->whereIn('status', $closed)
            ->where('recipient_name', '!=', self::MASK)
            ->whereRaw('COALESCE(refunded_at, paid_at, cancelled_at, expired_at_marked, updated_at) < ?', [$closedBefore])
            ->whereNotExists(function ($q) use ($table) {
                $q->selectRaw('1')
                    ->from((new PersonalPaymentRefund)->getTable())
                    ->whereColumn('personal_payment_id', $table.'.id')
                    ->where('status', PersonalPaymentRefundStatusEnum::PENDING->value);
            });
    }

    /**
     * {@inheritDoc}
     */
    public function anonymize(PersonalPayment $payment): void
    {
        PersonalPayment::withTrashed()->whereKey($payment->id)->update([
            'recipient_name' => self::MASK,
            'recipient_phone' => '',
            'recipient_email' => null,
        ]);

        PersonalPaymentTransaction::query()->where('personal_payment_id', $payment->id)->update([
            'cash_receipt_request' => null,
            'depositor_name' => null,
            'raw_response' => null,
        ]);

        PersonalPaymentRefund::query()->where('personal_payment_id', $payment->id)->update([
            'refund_bank_account' => null,
            'refund_bank_holder' => null,
        ]);

        PersonalPaymentCashReceipt::query()->where('personal_payment_id', $payment->id)->update([
            'identifier_masked' => null,
            'raw_response' => null,
        ]);
    }
}
