<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Enums\DiscountUsageKind;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\DiscountUsageRepositoryInterface;

/**
 * 판매가 할인 사용 원장 저장소.
 */
class DiscountUsageRepository implements DiscountUsageRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function activeQuantityByRuleProduct(string $kind, array $ruleIds, array $productIds, bool $lock = false): array
    {
        if ($ruleIds === [] || $productIds === []) {
            return [];
        }

        $query = DiscountUsage::query()
            ->where('kind', $kind)
            ->where('status', DiscountUsage::STATUS_ACTIVE)
            ->whereIn('rule_id', array_values(array_unique($ruleIds)))
            ->whereIn('product_id', array_values(array_unique($productIds)));

        if ($lock) {
            // 잠근 행을 읽은 뒤 합산한다 (집계 질의에 FOR UPDATE 를 거는 대신)
            $rows = $query->lockForUpdate()->get(['rule_id', 'product_id', 'quantity']);
            $map = [];
            foreach ($rows as $row) {
                $key = $row->rule_id.':'.$row->product_id;
                $map[$key] = ($map[$key] ?? 0) + (int) $row->quantity;
            }

            return $map;
        }

        $map = [];
        foreach ($query->groupBy('rule_id', 'product_id')->selectRaw('rule_id, product_id, SUM(quantity) as used')->get() as $row) {
            $map[$row->rule_id.':'.$row->product_id] = (int) $row->used;
        }

        return $map;
    }

    /**
     * {@inheritDoc}
     */
    public function activeQuantityByRule(string $kind, array $ruleIds): array
    {
        if ($ruleIds === []) {
            return [];
        }

        return DiscountUsage::query()
            ->where('kind', $kind)
            ->where('status', DiscountUsage::STATUS_ACTIVE)
            ->whereIn('rule_id', array_values(array_unique($ruleIds)))
            ->groupBy('rule_id')
            ->selectRaw('rule_id, SUM(quantity) as used')
            ->pluck('used', 'rule_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function activeMonthAmount(string $ruleType, int $ruleId, int $userId, string $periodKey, bool $lock = false): float
    {
        $query = DiscountUsage::query()
            ->where('kind', DiscountUsageKind::MEMBER_MONTH_CAP->value)
            ->where('rule_type', $ruleType)
            ->where('rule_id', $ruleId)
            ->where('user_id', $userId)
            ->where('period_key', $periodKey)
            ->where('status', DiscountUsage::STATUS_ACTIVE);

        // 잠근 행을 읽은 뒤 합산한다 (집계 질의에 FOR UPDATE 를 거는 대신)
        return $lock
            ? (float) $query->lockForUpdate()->get(['amount'])->sum('amount')
            : (float) $query->sum('amount');
    }

    /**
     * {@inheritDoc}
     */
    public function activePerUserQuantity(int $timeSaleId, ?int $userId, ?string $guestKey, bool $lock = false): int
    {
        if ($userId === null && $guestKey === null) {
            return 0;
        }

        $query = DiscountUsage::query()
            ->where('kind', DiscountUsageKind::TIMESALE_PER_USER->value)
            ->where('rule_id', $timeSaleId)
            ->where('status', DiscountUsage::STATUS_ACTIVE)
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId), fn ($q) => $q->where('guest_key', $guestKey));

        return $lock
            ? (int) $query->lockForUpdate()->get(['quantity'])->sum('quantity')
            : (int) $query->sum('quantity');
    }

    /**
     * {@inheritDoc}
     */
    public function createMany(array $rows): void
    {
        $now = now();
        foreach ($rows as $row) {
            DiscountUsage::query()->create(array_merge(['status' => DiscountUsage::STATUS_ACTIVE], $row, ['created_at' => $now, 'updated_at' => $now]));
        }
    }

    /**
     * {@inheritDoc}
     */
    public function release(int $orderId, ?array $optionQuantities = null): int
    {
        $base = DiscountUsage::query()->where('order_id', $orderId)->where('status', DiscountUsage::STATUS_ACTIVE);

        if ($optionQuantities === null) {
            $changed = 0;
            foreach ((clone $base)->orderBy('id')->lockForUpdate()->get() as $row) {
                $this->markReleased($row);
                $changed++;
            }

            return $changed;
        }

        $changed = 0;
        $rows = (clone $base)->whereIn('order_option_id', array_keys($optionQuantities))->lockForUpdate()->get();
        foreach ($rows as $row) {
            $release = (int) ($optionQuantities[(int) $row->order_option_id] ?? 0);
            if ($release <= 0) {
                continue;
            }
            $quantity = (int) $row->quantity;
            if ($release >= $quantity || $quantity <= 0) {
                $this->markReleased($row);
            } else {
                // 금액도 수량 비율만큼 줄인다 (월 한도 원장)
                $left = $quantity - $release;
                // 금액은 모델 decimal 캐스트를 지나므로 SQL 식(DB::raw)이 아니라 값으로 쓴다
                $row->update(['quantity' => $left, 'amount' => round((float) $row->amount * $left / $quantity, 2)]);
            }
            $changed++;
        }

        return $changed;
    }

    /**
     * {@inheritDoc}
     */
    public function splitOrderOption(int $fromOptionId, int $toOptionId, int $quantity, int $fromQuantity, bool $includeReleased = false): int
    {
        if ($quantity <= 0 || $fromQuantity <= 0) {
            return 0;
        }

        // 취소 행의 일부 수량을 되살리면(재활성) 그 수량의 풀린 원장도 되살린 조각으로 따라가야 재활성이 다시 active 로 돌린다
        $statuses = $includeReleased ? [DiscountUsage::STATUS_ACTIVE, DiscountUsage::STATUS_RELEASED] : [DiscountUsage::STATUS_ACTIVE];
        $moved = 0;
        $rows = DiscountUsage::query()->where('order_option_id', $fromOptionId)->whereIn('status', $statuses)->lockForUpdate()->get();
        foreach ($rows as $row) {
            $rowQuantity = (int) $row->quantity;
            // 원장 수량은 그 줄 수량을 따라 줄어 왔다 — 떼어 낸 몫은 행 수량을 넘지 않는다
            $take = min($rowQuantity, (int) round($rowQuantity * $quantity / $fromQuantity));
            if ($take <= 0) {
                continue;
            }
            $amount = (float) $row->amount;
            $takeAmount = $take >= $rowQuantity ? $amount : round($amount * $take / $rowQuantity, 2);
            if ($take >= $rowQuantity) {
                $row->update(['order_option_id' => $toOptionId]);
            } else {
                $copy = $row->replicate();
                $copy->order_option_id = $toOptionId;
                $copy->quantity = $take;
                $copy->amount = $takeAmount;
                $copy->save();
                $row->update(['quantity' => $rowQuantity - $take, 'amount' => round($amount - $takeAmount, 2)]);
            }
            $moved++;
        }

        return $moved;
    }

    /**
     * {@inheritDoc}
     */
    public function transferOrderOption(int $fromOptionId, int $toOptionId): int
    {
        // 남는 행에 같은 원장(같은 종류·규칙·상품·회원·월)이 이미 있으면 한 행으로 합친다 — 한 주문상품에 같은 원장이
        // 둘이면 해제·분할이 행마다 같은 수량을 적용해 과다 해제된다. 옮겨 온 active 조각이 뒤이어 풀릴 때 같은 키의 풀린
        // 행과 합치는 일은 markReleased 가 맡는다.
        $moved = 0;
        $rows = DiscountUsage::query()->where('order_option_id', $fromOptionId)->lockForUpdate()->get();
        foreach ($rows as $row) {
            $target = $row->status === DiscountUsage::STATUS_ACTIVE ? $this->sameKey($row, $toOptionId, DiscountUsage::STATUS_ACTIVE) : null;

            if ($target !== null) {
                $target->update([
                    'quantity' => (int) $target->quantity + (int) $row->quantity,
                    'amount' => round((float) $target->amount + (float) $row->amount, 2),
                ]);
                $row->delete();
            } else {
                $row->update(['order_option_id' => $toOptionId]);
            }
            $moved++;
        }

        return $moved;
    }

    /**
     * {@inheritDoc}
     */
    public function releasedForReactivation(int $orderId, array $optionIds, array $couponIds): Collection
    {
        if ($optionIds === [] && $couponIds === []) {
            return new Collection;
        }

        return DiscountUsage::query()
            ->where('order_id', $orderId)
            ->where('status', DiscountUsage::STATUS_RELEASED)
            ->where(function ($q) use ($optionIds, $couponIds) {
                $q->whereIn('order_option_id', $optionIds ?: [0])
                    ->orWhere(fn ($c) => $c->whereNull('order_option_id')->where('rule_type', 'coupon')->whereIn('rule_id', $couponIds ?: [0]));
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function activate(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        // 같은 주문상품에 같은 원장(같은 종류·규칙·상품·회원·월)이 이미 active 로 있으면 그 행에 합친다 — 한 주문상품에
        // 같은 원장이 둘이면 다음 해제·분할이 행마다 같은 수량을 적용해 과다 해제된다(transferOrderOption 과 같은 불변식).
        $changed = 0;
        $rows = DiscountUsage::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        foreach ($rows as $row) {
            $target = $this->sameKey($row, $row->order_option_id !== null ? (int) $row->order_option_id : null, DiscountUsage::STATUS_ACTIVE);
            if ($target !== null) {
                $target->update([
                    'quantity' => (int) $target->quantity + (int) $row->quantity,
                    'amount' => round((float) $target->amount + (float) $row->amount, 2),
                ]);
                $row->delete();
            } else {
                $row->update(['status' => DiscountUsage::STATUS_ACTIVE]);
            }
            $changed++;
        }

        return $changed;
    }

    /**
     * 원장 행 전량을 released 로 둡니다. 같은 주문상품(또는 주문 단위)에 같은 키의 released 행이 이미 있으면 그 행에 합칩니다.
     *
     * 취소 조각이 합쳐진 행(transferOrderOption 은 아직 active 인 조각 원장을 옮긴 뒤 해제가 뒤따른다)에 같은 원장의 풀린
     * 행이 여럿 남으면, 그 행 일부를 되살릴 때(splitOrderOption includeReleased) 행마다 따로 반올림해 몫이 넘치거나 0 이
     * 된다(계획 878 G 「연속 부분취소 2회·재활성」·9-5 P15).
     *
     * @param  DiscountUsage  $row  해제할 active 원장 행
     * @return void 반환값 없음
     */
    private function markReleased(DiscountUsage $row): void
    {
        $target = $this->sameKey($row, $row->order_option_id !== null ? (int) $row->order_option_id : null, DiscountUsage::STATUS_RELEASED);
        if ($target === null) {
            $row->update(['status' => DiscountUsage::STATUS_RELEASED]);

            return;
        }

        $target->update([
            'quantity' => (int) $target->quantity + (int) $row->quantity,
            'amount' => round((float) $target->amount + (float) $row->amount, 2),
        ]);
        $row->delete();
    }

    /**
     * 한 주문상품(또는 주문 단위)에 같은 원장 키·같은 상태로 이미 있는 행을 잠가 찾습니다.
     *
     * @param  DiscountUsage  $row  기준 원장 행 (키를 읽는다)
     * @param  int|null  $optionId  찾을 주문상품 ID (null 이면 같은 주문의 주문 단위 행)
     * @param  string  $status  찾을 상태 (active·released)
     * @return DiscountUsage|null 같은 키·같은 상태 행
     */
    private function sameKey(DiscountUsage $row, ?int $optionId, string $status): ?DiscountUsage
    {
        return DiscountUsage::query()
            ->where('id', '!=', $row->id)
            ->where('order_id', $row->order_id)
            ->where('order_option_id', $optionId)
            ->where('status', $status)
            ->where('kind', $row->kind)
            ->where('rule_type', $row->rule_type)
            ->where('rule_id', $row->rule_id)
            ->where('product_id', $row->product_id)
            ->where('user_id', $row->user_id)
            ->where('guest_key', $row->guest_key)
            ->where('period_key', $row->period_key)
            ->lockForUpdate()
            ->first();
    }
}
