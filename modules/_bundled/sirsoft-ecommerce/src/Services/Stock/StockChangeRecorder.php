<?php

namespace Modules\Sirsoft\Ecommerce\Services\Stock;

use App\Extension\HookManager;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\StockChangeLine;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;
use Modules\Sirsoft\Ecommerce\Models\Order;

/**
 * 재고 변동 수집기 (내부) — `sirsoft-ecommerce.stock.after_change` 와 주문 재고 생애 훅을 한 작업당 한 번 낸다.
 *
 * 재고를 쓰는 코드는 `capture()` 안에서 쓴다. 안쪽 `capture()` 는 줄을 바깥으로 넘기기만 하고, **가장 바깥** 작업이 끝날 때
 * 줄이 1개 이상이면 한 번 낸다 — 주문 하나의 취소가 옵션 여러 개를 복원해도 훅은 한 번이다.
 *
 * 발화 순서(가장 바깥 작업):
 *  1. 첫 쓰기 직전 — 복원 사유면 `stock.before_restore(Order, [], reason)`, 생애 훅을 켠 차감 사유면 `stock.before_deduct(Order, [], reason)`
 *  2. 작업 끝(상품 재고 동기화 뒤, 호출부 트랜잭션 안) — `stock.after_change(lines, context)`
 *  3. 이어서 복원이면 `stock.after_restore(Order, lines, reason)`, 차감이면 `stock.after_deduct(Order, lines, reason)`
 *
 * 변동이 없으면(0 줄) 아무 훅도 내지 않는다. 작업이 예외로 끝나면 모은 줄을 버린다.
 * `stock.after_change` 는 호출부 트랜잭션 안에서 나므로 sync 구독자의 예외는 그 작업을 되돌리고, 큐 구독자는 커밋 뒤에만 실린다.
 */
class StockChangeRecorder
{
    /**
     * 열린 작업 묶음 (안쪽이 뒤)
     *
     * @var array<int, array{reason: StockChangeReason, order: ?Order, lifecycle: bool, lines: array<int, StockChangeLine>, beforeFired: bool, context: array<string, mixed>}>
     */
    private array $frames = [];

    /**
     * 재고를 쓰는 작업을 묶습니다.
     *
     * @template T
     *
     * @param  StockChangeReason  $reason  사유
     * @param  Order|null  $order  주문 (주문 경로가 아니면 null)
     * @param  callable(): T  $work  재고를 쓰는 작업
     * @param  bool  $lifecycle  가장 바깥일 때 주문 재고 생애 훅(before/after_restore·deduct)을 낼지
     * @param  array<string, mixed>  $context  `after_change` 문맥에 더할 값
     * @return T 작업 결과
     */
    public function capture(StockChangeReason $reason, ?Order $order, callable $work, bool $lifecycle = true, array $context = []): mixed
    {
        $depth = $this->open($reason, $order, $lifecycle, $context);

        try {
            $result = $work();
        } catch (\Throwable $e) {
            $this->abandon($depth);

            throw $e;
        }

        $this->close($depth);

        return $result;
    }

    /**
     * 작업 묶음을 엽니다 — 클로저로 감싸기 어려운 긴 반복문은 `open()` → `close()`(예외면 `abandon()`)로 감쌉니다.
     *
     * @param  StockChangeReason  $reason  사유
     * @param  Order|null  $order  주문
     * @param  bool  $lifecycle  가장 바깥일 때 주문 재고 생애 훅을 낼지
     * @param  array<string, mixed>  $context  `after_change` 문맥에 더할 값
     * @return int 묶음 깊이 (`close()`·`abandon()` 에 넘긴다)
     */
    public function open(StockChangeReason $reason, ?Order $order, bool $lifecycle = true, array $context = []): int
    {
        $this->frames[] = [
            'reason' => $reason,
            'order' => $order,
            'lifecycle' => $lifecycle,
            'lines' => [],
            'beforeFired' => false,
            'context' => $context,
        ];

        return count($this->frames) - 1;
    }

    /**
     * 작업 묶음을 닫습니다 — 안쪽이면 줄을 바깥으로 넘기고, 가장 바깥이면 훅을 냅니다.
     *
     * @param  int  $depth  `open()` 이 돌려준 깊이
     * @return void 반환값 없음
     */
    public function close(int $depth): void
    {
        if (! isset($this->frames[$depth])) {
            return;
        }

        $frame = $this->frames[$depth];
        array_splice($this->frames, $depth);

        if ($depth > 0) {
            // 안쪽 작업 — 줄을 바깥으로 넘긴다
            foreach ($frame['lines'] as $line) {
                $this->frames[$depth - 1]['lines'][] = $line;
            }

            return;
        }

        $this->flush($frame);
    }

    /**
     * 예외로 끝난 작업 묶음을 버립니다 (모은 줄도 버린다).
     *
     * @param  int  $depth  `open()` 이 돌려준 깊이
     * @return void 반환값 없음
     */
    public function abandon(int $depth): void
    {
        array_splice($this->frames, $depth);
    }

    /**
     * 재고를 쓰기 직전에 부릅니다 — 가장 바깥 작업의 before 생애 훅을 한 번 냅니다.
     *
     * @return void 반환값 없음
     */
    public function beforeWrite(): void
    {
        if ($this->frames === [] || $this->frames[0]['beforeFired']) {
            return;
        }

        $this->frames[0]['beforeFired'] = true;
        $frame = $this->frames[0];

        // 훅 이름은 리터럴로 쓴다 — 훅 카탈로그 스캐너가 발화 지점을 잡는다
        match ($this->lifecycleKind($frame)) {
            'restore' => HookManager::doAction('sirsoft-ecommerce.stock.before_restore', $frame['order'], [], $frame['reason']->value),
            'deduct' => HookManager::doAction('sirsoft-ecommerce.stock.before_deduct', $frame['order'], [], $frame['reason']->value),
            default => null,
        };
    }

    /**
     * 변동 한 줄을 모읍니다 (열린 작업이 없으면 바로 냅니다).
     *
     * @param  StockChangeLine  $line  변동 줄
     * @return void 반환값 없음
     */
    public function record(StockChangeLine $line): void
    {
        if ($this->frames === []) {
            $this->flush([
                'reason' => $line->reason,
                'order' => null,
                'lifecycle' => false,
                'lines' => [$line],
                'beforeFired' => true,
                'context' => [],
            ]);

            return;
        }

        $this->frames[count($this->frames) - 1]['lines'][] = $line;
    }

    /**
     * 주문과 무관한 재고 값 변경(관리자·외부 조정) 한 줄을 만들어 모읍니다.
     *
     * 변동량 0 이면 줄을 만들지 않는다. 멱등 키는 주어지지 않으면 `{reason}:{uuid}` 다.
     *
     * @param  int  $productOptionId  상품 옵션 id
     * @param  int  $productId  상품 id
     * @param  string|null  $sku  현재 옵션 SKU
     * @param  int  $delta  부호 있는 변동량
     * @param  int  $stockAfter  변경 직후 옵션 재고
     * @param  StockChangeReason  $reason  사유
     * @param  string|null  $eventKey  멱등 키
     * @return StockChangeLine|null 만든 줄 (변동 0 이면 null)
     */
    public function recordSet(int $productOptionId, int $productId, ?string $sku, int $delta, int $stockAfter, StockChangeReason $reason, ?string $eventKey = null): ?StockChangeLine
    {
        if ($delta === 0) {
            return null;
        }

        $line = new StockChangeLine(
            productOptionId: $productOptionId,
            productId: $productId,
            optionSku: $sku !== null && $sku !== '' ? $sku : null,
            delta: $delta,
            stockAfter: $stockAfter,
            direction: $reason->direction(),
            reason: $reason,
            orderNumber: null,
            orderOptionId: null,
            claimType: null,
            claimId: null,
            eventKey: $eventKey ?? $reason->value.':'.Str::uuid()->toString(),
        );

        $this->record($line);

        return $line;
    }

    /**
     * 열린 작업 중 가장 안쪽의 주문 번호를 돌려줍니다.
     *
     * @return string|null 주문 번호 (없으면 null)
     */
    public function currentOrderNumber(): ?string
    {
        for ($i = count($this->frames) - 1; $i >= 0; $i--) {
            if ($this->frames[$i]['order'] !== null) {
                return $this->frames[$i]['order']->order_number;
            }
        }

        return null;
    }

    /**
     * 가장 바깥 작업이 끝났을 때 훅을 냅니다.
     *
     * @param  array{reason: StockChangeReason, order: ?Order, lifecycle: bool, lines: array<int, StockChangeLine>, beforeFired: bool, context: array<string, mixed>}  $frame  작업 묶음
     * @return void 반환값 없음
     */
    private function flush(array $frame): void
    {
        if ($frame['lines'] === []) {
            return;
        }

        $order = $frame['order'];

        HookManager::doAction('sirsoft-ecommerce.stock.after_change', $frame['lines'], array_merge([
            'reason' => $frame['reason']->value,
            'orderId' => $order?->id,
            'orderNumber' => $order?->order_number ?? $frame['lines'][0]->orderNumber,
        ], $frame['context']));

        // 훅 이름은 리터럴로 쓴다 — 훅 카탈로그 스캐너가 발화 지점을 잡는다
        match ($this->lifecycleKind($frame)) {
            'restore' => HookManager::doAction('sirsoft-ecommerce.stock.after_restore', $order, $frame['lines'], $frame['reason']->value),
            'deduct' => HookManager::doAction('sirsoft-ecommerce.stock.after_deduct', $order, $frame['lines'], $frame['reason']->value),
            default => null,
        };
    }

    /**
     * 작업 묶음의 생애 훅 종류를 정합니다.
     *
     * @param  array{reason: StockChangeReason, order: ?Order, lifecycle: bool}  $frame  작업 묶음
     * @return string|null restore|deduct (대상이 아니면 null)
     */
    private function lifecycleKind(array $frame): ?string
    {
        if (! $frame['lifecycle'] || $frame['order'] === null) {
            return null;
        }

        return match (true) {
            $frame['reason']->isRestore() => 'restore',
            $frame['reason']->isDeduct() => 'deduct',
            default => null,
        };
    }
}
