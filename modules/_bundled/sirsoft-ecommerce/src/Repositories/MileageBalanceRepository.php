<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use App\Helpers\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageBalance;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageBalanceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\EarnFamilyCalculator;

/**
 * 마일리지 잔액 캐시 Repository 구현체 (단방향 파생 — 원장/옵션 → 캐시)
 */
class MileageBalanceRepository implements MileageBalanceRepositoryInterface
{
    /** 적립 예정을 계산할 때 한 번에 읽는 주문 수 */
    private const PENDING_CHUNK = 200;

    /**
     * {@inheritdoc}
     */
    public function getCachedBalance(int $userId, ?string $currency = null): array
    {
        $rows = MileageBalance::query()->where('user_id', $userId)->get();

        $byCurrency = [];
        foreach ($rows as $row) {
            $byCurrency[$row->currency] = [
                'available' => (float) $row->available,
                'pending' => (float) $row->pending,
                'total_earned' => (float) $row->total_earned,
                'total_used' => (float) $row->total_used,
                'expiring_soon' => (float) $row->expiring_soon,
                // audit:allow datetime-display-user-timezone reason: ISO8601(오프셋 포함) API 기계값 — 표시는 *_formatted
                'expiring_date' => $row->expiring_date?->toIso8601String(),
                // 마이페이지 카드 표시용 — 보는 사람 날짜
                'expiring_date_formatted' => TimezoneHelper::toUserDateString($row->expiring_date),
            ];
        }

        if ($currency !== null) {
            return ($byCurrency[$currency] ?? $this->emptyBalance()) + ['by_currency' => $byCurrency];
        }

        // 전체 통화 합산 + by_currency
        $summary = $this->emptyBalance();
        $earliest = null;
        foreach ($rows as $row) {
            $summary['available'] += (float) $row->available;
            $summary['pending'] += (float) $row->pending;
            $summary['total_earned'] += (float) $row->total_earned;
            $summary['total_used'] += (float) $row->total_used;
            $summary['expiring_soon'] += (float) $row->expiring_soon;
            if ($row->expiring_date !== null && ($earliest === null || $row->expiring_date < $earliest)) {
                $earliest = $row->expiring_date;
            }
        }
        // audit:allow datetime-display-user-timezone reason: ISO8601(오프셋 포함) API 기계값 — 표시는 *_formatted
        $summary['expiring_date'] = $earliest?->toIso8601String();
        $summary['expiring_date_formatted'] = TimezoneHelper::toUserDateString($earliest);
        $summary['by_currency'] = $byCurrency;

        return $summary;
    }

    /**
     * {@inheritdoc}
     */
    public function recalculateForUser(int $userId, ?string $currency = null): void
    {
        foreach ($this->resolveCurrencies($userId, $currency) as $cur) {
            $available = (float) MileageTransaction::query()
                ->forUserCurrency($userId, $cur)
                ->active()
                ->sum('remaining_amount');

            $totalEarned = (float) MileageTransaction::query()
                ->forUserCurrency($userId, $cur)
                ->whereIn('type', MileageTransactionTypeEnum::earningValues())
                ->sum('amount');

            $totalUsed = (float) abs((float) MileageTransaction::query()
                ->forUserCurrency($userId, $cur)
                ->whereIn('type', [
                    MileageTransactionTypeEnum::ORDER_USE->value,
                    MileageTransactionTypeEnum::ADMIN_DEDUCT->value,
                    MileageTransactionTypeEnum::EARN_CANCEL->value,
                ])
                ->sum('amount'));

            $this->upsert($userId, $cur, [
                'available' => $available,
                'total_earned' => $totalEarned,
                'total_used' => $totalUsed,
                'recalculated_at' => now(),
            ]);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function recalculatePending(int $userId, ?string $currency = null): void
    {
        foreach ($this->resolveCurrencies($userId, $currency) as $cur) {
            $pending = $this->computePending($userId, $cur);
            $this->upsert($userId, $cur, ['pending' => $pending]);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function recalculateExpiringWindow(int $daysBefore): void
    {
        $windowEnd = now()->addDays($daysBefore);

        // 활성 캐시 행이 있는 (user, currency) 단위로 소멸 예정 합/최근일 재계산
        MileageBalance::query()->chunkById(500, function ($balances) use ($windowEnd) {
            foreach ($balances as $balance) {
                $soon = (float) MileageTransaction::query()
                    ->forUserCurrency($balance->user_id, $balance->currency)
                    ->where('remaining_amount', '>', 0)
                    ->whereNull('expired_at')
                    ->whereNotNull('expires_at')
                    ->whereBetween('expires_at', [now(), $windowEnd])
                    ->sum('remaining_amount');

                $earliest = MileageTransaction::query()
                    ->forUserCurrency($balance->user_id, $balance->currency)
                    ->active()
                    ->whereNotNull('expires_at')
                    ->min('expires_at');

                $balance->expiring_soon = $soon;
                $balance->expiring_date = $earliest;
                $balance->save();
            }
        });
    }

    /**
     * {@inheritdoc}
     */
    public function recalculateAll(): void
    {
        // 원장에 거래가 있는 모든 (user, currency) 조합을 재산출한다. 조합 수는 회원 수에 비례하므로
        // 한꺼번에 올리지 않고 정렬된 청크로 흘린다 — 재산출은 잔액 캐시만 쓰고 원장은 건드리지 않아
        // 페이지 경계가 밀리지 않는다.
        $pairs = MileageTransaction::query()
            ->select('user_id', 'currency')
            // 회원 삭제로 연결이 끊긴 행(user_id NULL)은 잔액 주인이 없다 — 넘기면 recalculateForUser(int) 가 죽는다(E3)
            ->whereNotNull('user_id')
            ->distinct()
            ->orderBy('user_id')
            ->orderBy('currency')
            ->lazy(500);

        foreach ($pairs as $pair) {
            $this->recalculateForUser($pair->user_id, $pair->currency);
            $this->recalculatePending($pair->user_id, $pair->currency);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getExpiringTargets(Carbon $from, Carbon $to, ?int $limit = null): Collection
    {
        $balances = (new MileageBalance)->getTable();
        $lots = (new MileageTransaction)->getTable();

        $query = MileageBalance::query()
            ->with('user')
            // 아직 알리지 않은 적립 묶음이 하나라도 있는 회원만 — 같은 묶음을 날마다 알리지 않는다
            ->whereExists(MileageTransaction::query()
                ->selectRaw('1')
                ->whereColumn($lots.'.user_id', $balances.'.user_id')
                ->whereColumn($lots.'.currency', $balances.'.currency')
                ->unnotifiedExpiringBetween($from, $to)
                ->toBase())
            ->where('expiring_soon', '>', 0)
            ->whereNotNull('expiring_date')
            ->orderBy('expiring_date', 'asc');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get()->toBase();
    }

    /**
     * pending(적립 예정) 금액을 계산합니다.
     *
     * 받을 몫이 남은 행이 있는 주문만 골라, 지급 때와 같은 가족 한도로 남은 적립을 더한다.
     *
     * @param  int  $userId  회원 ID
     * @param  string  $currency  통화 코드
     * @return float 적립 예정 금액
     */
    private function computePending(int $userId, string $currency): float
    {
        // 테이블명은 모델에서 얻는다 (문자열 하드코딩 금지). 별칭은 빌더가 붙이므로
        // 프리픽스 처리도 빌더가 맡는다.
        $optionsTable = (new OrderOption)->getTable();
        $ordersTable = (new Order)->getTable();
        $transactionsTable = (new MileageTransaction)->getTable();
        $netTypes = [MileageTransactionTypeEnum::PURCHASE_EARN->value, MileageTransactionTypeEnum::EARN_CANCEL->value];

        $orderIds = DB::table("{$optionsTable} as opt")
            ->join("{$ordersTable} as ord", 'opt.order_id', '=', 'ord.id')
            ->where('ord.user_id', $userId)
            ->where('ord.currency', $currency)
            ->whereNotIn('opt.option_status', EarnFamilyCalculator::ENDED_STATUSES)
            ->where('opt.subtotal_earned_points_amount', '>', function ($sub) use ($transactionsTable, $netTypes) {
                $sub->from($transactionsTable)
                    ->selectRaw('COALESCE(SUM(amount), 0)')
                    ->whereColumn('order_option_id', 'opt.id')
                    ->whereIn('type', $netTypes);
            })
            ->distinct()
            ->pluck('opt.order_id');

        $pending = 0.0;
        foreach ($orderIds->chunk(self::PENDING_CHUNK) as $ids) {
            $rows = DB::table($optionsTable)->whereIn('order_id', $ids)->get(EarnFamilyCalculator::COLUMNS);
            $net = DB::table($transactionsTable)
                ->whereIn('order_option_id', $rows->pluck('id'))
                ->whereIn('type', $netTypes)
                ->groupBy('order_option_id')
                ->selectRaw('order_option_id, SUM(amount) as net')
                ->pluck('net', 'order_option_id')
                ->map(fn ($amount) => (float) $amount)
                ->all();

            $pending += array_sum(array_column(EarnFamilyCalculator::evaluate($rows, $net), 'allocated'));
        }

        return $pending;
    }

    /**
     * 캐시 행을 upsert 합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  string  $currency  통화 코드
     * @param  array  $values  갱신 값
     * @return void 반환값 없음
     */
    private function upsert(int $userId, string $currency, array $values): void
    {
        MileageBalance::query()->updateOrCreate(
            ['user_id' => $userId, 'currency' => $currency],
            $values,
        );
    }

    /**
     * 재계산 대상 통화 목록을 반환합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  string|null  $currency  통화 코드 (null 시 회원의 모든 통화)
     * @return array<int, string> 통화 코드 목록
     */
    private function resolveCurrencies(int $userId, ?string $currency): array
    {
        if ($currency !== null) {
            return [$currency];
        }

        // audit:allow query-unbounded-get reason: 한 회원의 통화 종류 목록이다 — 크기는 상점이 쓰는 통화 수로 묶인다.
        $fromLedger = MileageTransaction::query()
            ->where('user_id', $userId)
            ->distinct()
            ->pluck('currency')
            ->all();

        $fromCache = MileageBalance::query()
            ->where('user_id', $userId)
            ->distinct()
            ->pluck('currency')
            ->all();

        return array_values(array_unique(array_merge($fromLedger, $fromCache)));
    }

    /**
     * {@inheritdoc}
     */
    public function deleteForUser(int $userId): int
    {
        return MileageBalance::query()
            ->where('user_id', $userId)
            ->delete();
    }

    /**
     * 빈 잔액 배열을 반환합니다.
     *
     * @return array 빈 잔액 배열
     */
    private function emptyBalance(): array
    {
        return [
            'available' => 0.0,
            'pending' => 0.0,
            'total_earned' => 0.0,
            'total_used' => 0.0,
            'expiring_soon' => 0.0,
            'expiring_date' => null,
            'expiring_date_formatted' => null,
        ];
    }

    /**
     * 사용 가능 잔액 조건에 맞는 회원 ID 서브쿼리를 만듭니다 (회원 목록 확장 필터용).
     *
     * `(user_id, currency)` 유일 키가 있어 회원당 한 행이다 — 서브쿼리가 회원을 중복해 내지 않는다.
     *
     * @param  string  $currency  통화 코드
     * @param  string  $operator  비교 연산자 ('>=' 또는 '>')
     * @param  float  $amount  기준 금액
     * @return Builder user_id 한 열을 고르는 서브쿼리
     */
    public function userIdsByAvailableQuery(string $currency, string $operator, float $amount): Builder
    {
        $operator = in_array($operator, ['>=', '>'], true) ? $operator : '>=';

        return MileageBalance::query()
            ->select('user_id')
            ->where('currency', $currency)
            ->where('available', $operator, $amount)
            ->toBase();
    }
}
