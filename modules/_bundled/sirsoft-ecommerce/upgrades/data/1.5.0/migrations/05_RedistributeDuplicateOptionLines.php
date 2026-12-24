<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 같은 옵션을 여러 줄로 담은 옛 주문의 줄별 금액 부풀림을 바로잡습니다(결함 D11, L29).
 *
 * 1.4.x 까지 계산 엔진은 같은 상품옵션을 여러 줄로 담으면 줄마다 "옵션 전체 합"을 실었다.
 * 주문 합계·결제액은 맞지만 주문상품 각 줄의 소계·할인·세금·적립·결제 몫이 그룹 전체 값으로 중복되어,
 * 부분취소·교환·반품·환불·적립의 줄 단위 계산과 화면이 부풀려진 값을 읽었다.
 * 1.5.0 의 LineAmountAllocator 가 저장·표시 모두 줄 몫으로 나눠 신규 주문은 바르지만, 이미 저장된 주문은 그대로다.
 *
 * 대상(모두 만족하는 주문만):
 *   1) 같은 `product_option_id` 가 2줄 이상이고, 주문의 모든 줄이 최초 주문 행이다(분할·교환 행이 하나도 없다).
 *   2) 취소 수량, 취소·교환·반품·환불 기록(철회·반려된 신청 포함), 구매 적립 거래가 주문에 하나도 없다.
 *   3) 그 옵션의 줄마다 `subtotal_price` 가 모두 "줄 소계 합"(Σ (단가+추가옵션)×수량)과 같다 — 부풀림의 증거.
 *
 * 보정: 그룹이 이고 있던 합계를 LineAmountAllocator 와 같은 규칙으로 다시 나눈다 — 비중 = (단가+추가옵션)×수량,
 * 주문 기준 통화의 자릿수로 내리고(적립은 주문 시점 적립 절사 기준) 마지막 줄이 나머지를 받아 합이 그룹 합과 같다.
 * 다통화 칸(`mc_*`)은 통화별 금액을 담은 JSON 이라 통화마다 그 통화의 자릿수로 나눈다.
 * 줄에 함께 저장된 할인·적립의 내역 기록(판매가 할인 `sale_discounts`, 등급 추가 적립 `grade_earn_bonus`)은 나누지 않는다 —
 * 둘 다 1.5.0 에서 생긴 기록이라 공개된 1.4.x 까지의 주문에는 없다.
 * 무게·부피는 처음부터 줄 수량분으로 저장됐으므로 건드리지 않는다. 주문 합계·배송 행·시각도 바꾸지 않는다.
 *
 * 보정한 회원의 적립 예정액은 줄 적립의 합이라 함께 다시 계산한다.
 *
 * idempotent: 보정 뒤에는 조건 3)이 거짓이 되어(줄 소계가 그룹 합보다 작다) 다시 실행해도 아무 줄도 바뀌지 않는다.
 * V-1 안전: Illuminate 파사드만 쓴다(배분·절사·적립 가족 규칙은 1.5.0 시점 동결본). 주문 단위 트랜잭션으로 처리하고,
 * 실패한 주문은 경고로 남기고 다음 주문으로 넘어간다.
 */
class RedistributeDuplicateOptionLines implements DataMigration
{
    /** 한 번에 읽는 주문 수 */
    private const CHUNK = 500;

    /** 그룹 합을 이고 있어 줄 몫으로 나눠야 하는 금액 칸(기준 통화) */
    private const AMOUNT_COLUMNS = [
        'subtotal_price', 'subtotal_discount_amount', 'coupon_discount_amount',
        'product_coupon_discount_amount', 'order_coupon_discount_amount', 'code_discount_amount',
        'subtotal_points_used_amount', 'subtotal_deposit_used_amount', 'subtotal_paid_amount',
        'subtotal_tax_amount', 'subtotal_tax_free_amount', 'subtotal_zero_rated_amount',
        'timesale_discount_amount', 'exhibition_discount_amount', 'grade_discount_amount', 'sale_discount_amount',
        'subtotal_cash_equivalent_amount',
    ];

    /** 통화별 금액을 JSON 으로 담은 칸 — 통화마다 나눈다 */
    private const MULTI_CURRENCY_COLUMNS = [
        'mc_subtotal_price', 'mc_product_coupon_discount_amount', 'mc_order_coupon_discount_amount',
        'mc_coupon_discount_amount', 'mc_code_discount_amount', 'mc_subtotal_points_used_amount',
        'mc_subtotal_deposit_used_amount', 'mc_final_amount', 'mc_subtotal_tax_amount', 'mc_subtotal_tax_free_amount',
        'mc_subtotal_zero_rated_amount', 'mc_timesale_discount_amount', 'mc_exhibition_discount_amount',
        'mc_grade_discount_amount', 'mc_sale_discount_amount', 'mc_subtotal_cash_equivalent_amount',
        self::MC_EARN_COLUMN,
    ];

    /** 적립 칸 — 주문 시점 적립 절사 기준으로 나눈다 */
    private const EARN_COLUMN = 'subtotal_earned_points_amount';

    private const MC_EARN_COLUMN = 'mc_subtotal_earned_points_amount';

    /** 신청·환불 기록 표 — 한 건이라도 있으면(철회·반려 포함) 그 주문은 대상이 아니다 */
    private const CLAIM_TABLES = [
        'ecommerce_order_cancels', 'ecommerce_order_cancel_options',
        'ecommerce_order_returns', 'ecommerce_order_return_options',
        'ecommerce_order_exchanges', 'ecommerce_order_exchange_options',
        'ecommerce_order_refunds', 'ecommerce_order_refund_options',
    ];

    /** 더 이상 적립이 일어나지 않는 상태(적립 예정액 계산에서 뺀다) */
    private const ENDED_STATUSES = ['cancelled', 'returned', 'exchanged'];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'RedistributeDuplicateOptionLines';
    }

    /**
     * 부풀려 저장된 줄 금액을 줄 몫으로 나누고 해당 회원의 적립 예정액을 다시 계산합니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable('ecommerce_order_options') || ! Schema::hasTable('ecommerce_orders')) {
            $context->logger->info('[ecommerce:1.5.0] 주문·주문상품 표 없음 — 여러 줄 보정 건너뜀');

            return;
        }

        $has = fn (string $column): bool => Schema::hasColumn('ecommerce_order_options', $column);
        $amountColumns = array_values(array_filter([...self::AMOUNT_COLUMNS, self::EARN_COLUMN], $has));
        $currencyColumns = array_values(array_filter(self::MULTI_CURRENCY_COLUMNS, $has));
        $claimTables = array_values(array_filter(self::CLAIM_TABLES, fn (string $table): bool => Schema::hasTable($table)));

        $fixedOrders = 0;
        $fixedRows = 0;
        $failed = 0;
        $balances = [];
        $lastId = 0;

        do {
            $orderIds = $this->candidateOrderIds($lastId);
            foreach ($orderIds as $orderId) {
                $lastId = $orderId;
                try {
                    [$rows, $owner] = DB::transaction(fn (): array => $this->fixOrder($orderId, $amountColumns, $currencyColumns, $claimTables));
                } catch (\Throwable $e) {
                    $failed++;
                    $context->logger->warning('[ecommerce:1.5.0] 여러 줄 소계 보정 실패(주문 #'.$orderId.', 건너뜀): '.$e->getMessage());

                    continue;
                }
                if ($rows > 0) {
                    $fixedOrders++;
                    $fixedRows += $rows;
                    if ($owner !== null) {
                        $balances[implode('|', $owner)] = $owner;
                    }
                }
            }
        } while (count($orderIds) === self::CHUNK);

        foreach ($balances as [$userId, $currency]) {
            try {
                $this->recalculatePending($userId, $currency);
            } catch (\Throwable $e) {
                $failed++;
                $context->logger->warning('[ecommerce:1.5.0] 적립 예정액 재계산 실패(다음 적립 때 갱신됨): '.$e->getMessage());
            }
        }

        $context->logger->info('[ecommerce:1.5.0] 여러 줄 소계 보정 완료 — 주문 '.$fixedOrders.'건, 주문상품 '.$fixedRows.'행, 적립 예정액 '.count($balances).'건, 실패 '.$failed.'건');
    }

    /**
     * 같은 옵션이 2줄 이상인 주문 ID 를 번호 순서로 모읍니다(1차 거름).
     *
     * @param  int  $afterId  이 번호보다 큰 주문만
     * @return array<int, int> 주문 ID 목록 (최대 CHUNK 건)
     */
    private function candidateOrderIds(int $afterId): array
    {
        $duplicated = DB::table('ecommerce_order_options')
            ->select('order_id')
            ->where('order_id', '>', $afterId)
            ->groupBy('order_id', 'product_option_id')
            ->havingRaw('COUNT(*) >= 2');

        return DB::query()
            ->fromSub($duplicated, 'dup')
            ->distinct()
            ->orderBy('order_id')
            ->limit(self::CHUNK)
            ->pluck('order_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * 주문 하나를 잠그고 조건을 확인한 뒤 줄 금액을 나눕니다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<int, string>  $amountColumns  기준 통화 칸
     * @param  array<int, string>  $currencyColumns  다통화 칸
     * @param  array<int, string>  $claimTables  신청·환불 기록 표
     * @return array{0: int, 1: array{0: int, 1: string}|null} 고친 행 수와 적립 예정액을 다시 셀 [회원, 통화]
     */
    private function fixOrder(int $orderId, array $amountColumns, array $currencyColumns, array $claimTables): array
    {
        $order = DB::table('ecommerce_orders')->where('id', $orderId)->lockForUpdate()->first();
        $rows = DB::table('ecommerce_order_options')->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get()->all();

        if ($order === null || $this->isExcluded($orderId, $rows, $claimTables)) {
            return [0, null];
        }

        $snapshot = json_decode((string) ($order->currency_snapshot ?? ''), true) ?: [];
        $base = (string) ($snapshot['base_currency'] ?? $order->currency ?? '');
        $scale = $this->baseScale($order, $snapshot, $base);
        $rounding = (json_decode((string) ($order->mileage_policy_snapshot ?? ''), true) ?: [])['rule'] ?? [];
        $rounding = is_array($rounding) ? $rounding : [];
        $fixed = 0;

        foreach ($this->inflatedGroups($rows) as $group) {
            $weights = array_map($this->lineSubtotal(...), $group);
            $updates = array_fill(0, count($group), []);

            foreach ($amountColumns as $column) {
                $shares = $this->split((float) $group[0]->{$column}, $weights, $scale, $column === self::EARN_COLUMN ? $rounding : null);
                foreach ($shares as $i => $share) {
                    $updates[$i][$column] = $share;
                }
            }
            foreach ($currencyColumns as $column) {
                $totals = json_decode((string) ($group[0]->{$column} ?? ''), true);
                if (! is_array($totals)) {
                    continue; // 다통화 값이 없는 옛 주문 — 그대로 둔다
                }
                $lines = array_fill(0, count($group), []);
                foreach ($totals as $code => $total) {
                    $isBase = $code === $base;
                    $currencyScale = $isBase ? $scale : max(0, min(4, (int) ($snapshot['exchange_rates'][$code]['decimal_places'] ?? 2)));
                    foreach ($this->split((float) $total, $weights, $currencyScale, $isBase && $column === self::MC_EARN_COLUMN ? $rounding : null) as $i => $share) {
                        $lines[$i][$code] = $share;
                    }
                }
                foreach ($lines as $i => $line) {
                    $updates[$i][$column] = json_encode($line);
                }
            }

            foreach ($group as $i => $row) {
                DB::table('ecommerce_order_options')->where('id', $row->id)->update($updates[$i]);
                $fixed++;
            }
        }

        return [$fixed, $fixed > 0 && $order->user_id !== null ? [(int) $order->user_id, (string) $order->currency] : null];
    }

    /**
     * 분할·교환 행, 취소 수량, 신청·환불 기록, 구매 적립 거래가 있으면 참(대상 제외).
     *
     * @param  int  $orderId  주문 ID
     * @param  array<int, object>  $rows  주문의 모든 상품 행
     * @param  array<int, string>  $claimTables  신청·환불 기록 표
     * @return bool 대상에서 빼면 true
     */
    private function isExcluded(int $orderId, array $rows, array $claimTables): bool
    {
        foreach ($rows as $row) {
            $parent = $row->parent_option_id ?? null;
            if (($parent !== null && (int) $parent !== (int) $row->id)
                || ($row->source_option_id ?? null) !== null
                || ! in_array((string) ($row->source_type ?? ''), ['', 'order'], true)
                || (int) ($row->cancelled_quantity ?? 0) > 0
                || in_array((string) $row->option_status, [...self::ENDED_STATUSES, 'exchange_in_progress', 'return_in_progress'], true)) {
                return true;
            }
        }

        foreach ($claimTables as $table) {
            if (DB::table($table)->where('order_id', $orderId)->exists()) {
                return true;
            }
        }

        return Schema::hasTable('ecommerce_mileage_transactions')
            && DB::table('ecommerce_mileage_transactions')
                ->where('type', 'purchase_earn')
                ->where(fn ($query) => $query->where('order_id', $orderId)->orWhereIn('order_option_id', array_map(fn ($row): int => (int) $row->id, $rows)))
                ->exists();
    }

    /**
     * 줄마다 소계가 모두 줄 소계 합과 같은(부풀려진) 옵션 그룹만 돌려줍니다.
     *
     * @param  array<int, object>  $rows  주문의 모든 상품 행
     * @return array<int, array<int, object>> 옵션별 행 묶음
     */
    private function inflatedGroups(array $rows): array
    {
        $byOption = [];
        foreach ($rows as $row) {
            $byOption[(int) $row->product_option_id][] = $row;
        }

        return array_values(array_filter($byOption, function (array $group): bool {
            $sum = array_sum(array_map($this->lineSubtotal(...), $group));
            if (count($group) < 2 || $sum <= 0) {
                return false;
            }
            foreach ($group as $row) {
                if (abs((float) $row->subtotal_price - $sum) > 0.001) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * 줄 소계((단가 + 추가옵션) × 수량)를 구합니다 — 배분 비중으로도 쓴다.
     *
     * @param  object  $row  상품 행
     * @return float 줄 소계
     */
    private function lineSubtotal(object $row): float
    {
        return max(0.0, ((float) $row->unit_price + (float) ($row->additional_options_total ?? 0)) * (int) $row->quantity);
    }

    /**
     * 주문 기준 통화의 소수 자릿수를 구합니다 — 계산 판이 없는 주문은 정수로 계산해 저장했다(BaseMoney::forOrder 동결본).
     *
     * @param  object  $order  주문 행
     * @param  array<string, mixed>  $snapshot  통화 스냅샷
     * @param  string  $base  기준 통화 코드
     * @return int 소수 자릿수 (0~2)
     */
    private function baseScale(object $order, array $snapshot, string $base): int
    {
        $meta = json_decode((string) ($order->order_meta ?? ''), true) ?: [];
        if ((int) ($meta['calculation_version'] ?? 1) < 2) {
            return 0;
        }

        return max(0, min(2, (int) ($snapshot['exchange_rates'][$base]['decimal_places'] ?? 0)));
    }

    /**
     * 합계를 비중으로 나눕니다(LineAmountAllocator::splitByWeight 동결본) — 마지막 몫이 나머지를 받아 합이 같습니다.
     *
     * @param  float  $total  나눌 합계
     * @param  array<int, float>  $weights  줄별 비중 (합이 0 보다 크다)
     * @param  int  $scale  소수 자릿수
     * @param  array<string, mixed>|null  $rounding  적립 절사 기준 (적립 칸일 때만)
     * @return array<int, int|float> 줄별 몫
     */
    private function split(float $total, array $weights, int $scale, ?array $rounding = null): array
    {
        $sum = array_sum($weights);
        $last = count($weights) - 1;
        $allocated = 0.0;
        $shares = [];
        foreach ($weights as $i => $weight) {
            if ($i === $last) {
                $share = round($total - $allocated, 4);
            } else {
                $raw = $total * $weight / $sum;
                $share = $rounding !== null ? $this->roundEarn($raw, $rounding) : floor(round($raw * 10 ** $scale, 6)) / 10 ** $scale;
                $allocated += $share;
            }
            $shares[] = $share === floor($share) ? (int) $share : $share;
        }

        return $shares;
    }

    /**
     * 주문 시점 적립 절사 기준을 적용합니다(MileageRounding::apply 동결본).
     *
     * @param  float  $points  절사 전 포인트
     * @param  array<string, mixed>  $rule  적립 규칙 (없으면 1점 단위 버림)
     * @return float 절사한 포인트
     */
    private function roundEarn(float $points, array $rule): float
    {
        $unit = in_array((string) ($rule['earn_rounding_unit'] ?? '1'), ['10', '100'], true) ? (int) $rule['earn_rounding_unit'] : 1;
        $divided = round($points / $unit, 9);

        return $unit * match ((string) ($rule['earn_rounding_method'] ?? 'floor')) {
            'ceil' => ceil($divided),
            'round' => round($divided),
            default => floor($divided),
        };
    }

    /**
     * 회원의 적립 예정액을 원장과 주문상품에서 다시 계산합니다(잔액 행이 없으면 만들지 않는다).
     *
     * @param  int  $userId  회원 ID
     * @param  string  $currency  통화 코드
     * @return void 반환값 없음
     */
    private function recalculatePending(int $userId, string $currency): void
    {
        if (! Schema::hasTable('ecommerce_mileage_balances') || ! Schema::hasTable('ecommerce_mileage_transactions')) {
            return;
        }

        $pending = 0.0;
        DB::table('ecommerce_orders')->select('id')->where('user_id', $userId)->where('currency', $currency)
            ->chunkById(self::CHUNK, function ($orders) use (&$pending): void {
                $rows = DB::table('ecommerce_order_options')->whereIn('order_id', $orders->pluck('id'))->orderBy('id')
                    ->get(['id', 'order_id', 'parent_option_id', 'source_option_id', 'source_type', 'option_status', self::EARN_COLUMN]);
                $paid = DB::table('ecommerce_mileage_transactions')->whereIn('order_option_id', $rows->pluck('id'))
                    ->whereIn('type', ['purchase_earn', 'earn_cancel'])->groupBy('order_option_id')
                    ->selectRaw('order_option_id, SUM(amount) as net')->pluck('net', 'order_option_id')->all();
                foreach ($rows->groupBy('order_id') as $orderRows) {
                    $pending += $this->pendingOfOrder($orderRows->all(), $paid);
                }
            });

        DB::table('ecommerce_mileage_balances')->where('user_id', $userId)->where('currency', $currency)->update(['pending' => $pending]);
    }

    /**
     * 주문 하나의 남은 적립을 구합니다 — 나뉜 행과 교환품은 한 가족으로 묶어 가족 한도로 셉니다(EarnFamilyCalculator 동결본).
     *
     * @param  array<int, object>  $orderRows  주문의 상품 행 (번호 순서)
     * @param  array<int, mixed>  $paid  행 ID → 지급 순액
     * @return float 남은 적립
     */
    private function pendingOfOrder(array $orderRows, array $paid): float
    {
        $rows = [];
        foreach ($orderRows as $row) {
            $id = (int) $row->id;
            $rows[$id] = [
                'parent' => $row->parent_option_id !== null && (int) $row->parent_option_id !== $id ? (int) $row->parent_option_id : null,
                'source' => $row->source_type === 'exchange' && $row->source_option_id !== null ? (int) $row->source_option_id : null,
                'ended' => in_array((string) $row->option_status, self::ENDED_STATUSES, true),
                'target' => max(0.0, (float) $row->{self::EARN_COLUMN}),
                'paid' => (float) ($paid[$id] ?? 0),
            ];
        }

        // 이어진 행(부모·교환 원 행)끼리 같은 묶음 번호를 갖게 한다
        $family = array_combine(array_keys($rows), array_keys($rows));
        foreach ($rows as $id => $row) {
            foreach (array_filter([$row['parent'], $row['source']]) as $linked) {
                $family[$linked] ??= $linked;
                [$from, $to] = [$family[$id], $family[$linked]];
                $family = array_map(fn (int $key): int => $key === $from ? $to : $key, $family);
            }
        }

        $limits = [];
        $wanted = [];
        foreach ($rows as $id => $row) {
            $key = $family[$id];
            $base = $row['ended'] ? min($row['target'], $row['paid']) : $row['target'];
            $limits[$key] = ($limits[$key] ?? 0.0) + max(0.0, $base - $this->carriedTarget($rows, $id)) - $row['paid'];
            $wanted[$key] = ($wanted[$key] ?? 0.0) + ($row['ended'] ? 0.0 : max(0.0, $row['target'] - $row['paid']));
        }

        $pending = 0.0;
        foreach ($limits as $key => $limit) {
            $pending += max(0.0, min($limit, $wanted[$key]));
        }

        return $pending;
    }

    /**
     * 이 행을 교환해 보낸 상품 가운데 아직 살아 있는 행들의 적립 목표 합을 구합니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  정리한 행
     * @param  int  $sourceId  교환 원 행 ID
     * @return float 살아 있는 교환품의 목표 합
     */
    private function carriedTarget(array $rows, int $sourceId): float
    {
        $sum = 0.0;
        $visited = [$sourceId => true];
        $queue = array_keys(array_filter($rows, fn (array $row): bool => $row['source'] === $sourceId));
        while ($queue !== []) {
            $id = array_shift($queue);
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            $next = array_keys(array_filter($rows, fn (array $row): bool => $row['source'] === $id));
            if (! $rows[$id]['ended'] && $next === []) {
                $sum += $rows[$id]['target'];
            }
            $queue = [...$queue, ...$next, ...array_keys(array_filter($rows, fn (array $row): bool => $row['parent'] === $id))];
        }

        return $sum;
    }
}
