<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Helpers\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderExchangeOption;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\ExchangeAccountingResolver;
use Modules\Sirsoft\Ecommerce\Support\EarnFamilyCalculator;

/**
 * 금액이 잘못 계산된 것으로 보이는 주문을 찾습니다 (조회 전용).
 *
 * 이 판 전에는 같은 상품을 여러 줄로 담은 주문의 쿠폰·줄 금액, 나뉜 상품의 적립, 다시 쓴 쿠폰의 복원, 교환 뒤의
 * 환불·재교환이 잘못 계산될 수 있었다. 돈이 이미 오간 주문이라 자동으로 고치지 않고, 운영자가 확인할 주문만
 * 골라 보여 준다. 주문·적립·쿠폰을 바꾸지 않는다.
 *
 * @example php artisan sirsoft-ecommerce:audit-order-amounts --from=2026-01-01 --to=2026-12-31
 */
class AuditOrderAmountsCommand extends Command
{
    /** 한 번에 읽는 주문 수 */
    private const CHUNK = 200;

    /** 금액 비교 허용 오차 */
    private const TOLERANCE = 0.01;

    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:audit-order-amounts
                            {--from= : 주문일 시작 (사이트 시간대, YYYY-MM-DD)}
                            {--to= : 주문일 끝 (사이트 시간대, YYYY-MM-DD, 그날 포함)}
                            {--json : 결과를 JSON 으로 출력}';

    /**
     * @var string
     */
    protected $description = '금액이 잘못 계산된 것으로 보이는 주문을 찾습니다 (조회 전용 — 주문을 바꾸지 않습니다).';

    /**
     * @var string
     */
    protected $help = <<<'HELP'
주문에 남은 기록에서 다음 다섯 가지를 찾습니다.

  product_coupon_repeated   같은 상품의 여러 줄에 쿠폰이 줄 수만큼 거듭 적용됨
  line_amount_duplicated    같은 상품의 여러 줄에 합계 금액이 줄마다 그대로 저장됨
  mileage_over_earned       나뉜 상품에 적립금이 받을 금액보다 많이 지급됨
  coupon_reused             쿠폰 한 장의 할인이 남아 있는 주문이 둘 이상임
  exchange_over_refund      차액을 돌려받은 교환품을 처음 값으로 환불하거나 다시 교환함

모두 「의심」입니다. 운영자가 금액을 직접 조정한 주문처럼 정상인 주문도 나올 수 있으므로 하나씩 확인해야 합니다.
coupon_reused 는 살펴본 기간 안의 주문끼리만 비교합니다. 주문자 이름과 연락처는 출력하지 않습니다.
HELP;

    /**
     * 발급 쿠폰마다 할인이 남아 있는 주문
     *
     * @var array<int, array<string, float>> 발급 ID → (주문번호 → 할인액)
     */
    private array $couponOrders = [];

    /**
     * @param  OrderRepositoryInterface  $orders  주문 저장소
     * @param  MileageTransactionRepositoryInterface  $ledger  마일리지 원장 저장소
     * @param  ExchangeAccountingResolver  $exchangeAccounting  교환 이력 회계 금액
     */
    public function __construct(
        protected OrderRepositoryInterface $orders,
        protected MileageTransactionRepositoryInterface $ledger,
        protected ExchangeAccountingResolver $exchangeAccounting,
    ) {
        parent::__construct();
    }

    /**
     * 커맨드 실행
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        foreach (['from', 'to'] as $name) {
            if (! $this->isValidDate($this->option($name))) {
                $this->error(__('sirsoft-ecommerce::messages.console.audit_order_amounts.invalid_date', ['option' => '--'.$name]));

                return Command::FAILURE;
            }
        }

        $this->couponOrders = [];
        $scanned = 0;
        $rows = [];
        $this->orders->chunkForAmountAudit(
            TimezoneHelper::fromSiteDateStartOfDay($this->option('from') ?: null),
            TimezoneHelper::fromSiteDateEndOfDay($this->option('to') ?: null),
            self::CHUNK,
            function (Collection $orders) use (&$scanned, &$rows): void {
                $scanned += $orders->count();
                $netEarned = $this->ledger->sumNetEarnedByOption(
                    $orders->flatMap(fn (Order $order) => $order->options->pluck('id'))->map(fn ($id) => (int) $id)->all()
                );
                foreach ($orders as $order) {
                    $this->collectCoupons($order);
                    foreach ([
                        'product_coupon_repeated' => $this->repeatedCouponAmount($order),
                        'line_amount_duplicated' => $this->duplicatedLineAmount($order),
                        'mileage_over_earned' => $this->overEarnedAmount($order, $netEarned),
                        'exchange_over_refund' => $this->exchangeOverRefundAmount($order),
                    ] as $reason => $difference) {
                        if ($difference > self::TOLERANCE) {
                            $rows[] = $this->row((string) $order->order_number, $reason, $difference);
                        }
                    }
                }
            }
        );

        $this->report([...$rows, ...$this->reusedCouponRows()], $scanned);

        return Command::SUCCESS;
    }

    /**
     * 날짜 옵션이 비었거나 달력에 있는 YYYY-MM-DD 인지 봅니다.
     *
     * @param  mixed  $value  옵션 값
     * @return bool 쓸 수 있으면 true
     */
    private function isValidDate(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        // 달력에 없는 날짜(2027-02-30)는 Carbon 이 다음 달로 굴리므로 형식과 함께 달력으로 확인한다
        return is_string($value)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && Carbon::canBeCreatedFromFormat($value, 'Y-m-d');
    }

    /**
     * 상품 쿠폰 적용 기록에서 같은 옵션에 두 번째부터 적용된 할인을 더합니다.
     *
     * @param  Order  $order  주문
     * @return float 거듭 적용된 할인액
     */
    private function repeatedCouponAmount(Order $order): float
    {
        $repeated = 0.0;
        foreach ((array) ($order->promotions_applied_snapshot['product_promotions']['coupons'] ?? []) as $coupon) {
            $seen = [];
            foreach ((array) ($coupon['applied_items'] ?? []) as $item) {
                $optionId = (string) ($item['product_option_id'] ?? '');
                if (isset($seen[$optionId])) {
                    $repeated += (float) ($item['discount_amount'] ?? 0);
                }
                $seen[$optionId] = true;
            }
        }

        return $repeated;
    }

    /**
     * 같은 옵션의 여러 줄에 옵션 합계가 줄마다 저장된 금액을 구합니다.
     *
     * @param  Order  $order  주문
     * @return float 줄 소계 합이 실제 상품 금액을 넘는 금액
     */
    private function duplicatedLineAmount(Order $order): float
    {
        $excess = 0.0;
        foreach ($this->duplicatedGroups($order) as $group) {
            $excess += (float) $group->sum(fn (OrderOption $row) => (float) $row->subtotal_price)
                - (float) $group->sum(fn (OrderOption $row) => $this->lineValue($row));
        }

        return $excess;
    }

    /**
     * 줄마다 옵션 합계 금액이 저장된 줄 묶음을 찾습니다.
     *
     * @param  Order  $order  주문
     * @return Collection<int, Collection<int, OrderOption>> 줄 묶음 목록
     */
    private function duplicatedGroups(Order $order): Collection
    {
        return $order->options
            ->filter(fn (OrderOption $row) => $row->source_type === null || $row->source_type === OrderOptionSourceTypeEnum::ORDER)
            ->groupBy(fn (OrderOption $row) => (int) $row->product_option_id)
            ->filter(function (Collection $group): bool {
                $total = (float) $group->sum(fn (OrderOption $row) => $this->lineValue($row));

                return $group->count() > 1
                    && $total > 0
                    && $group->every(fn (OrderOption $row) => abs((float) $row->subtotal_price - $total) < self::TOLERANCE);
            })
            ->values();
    }

    /**
     * 줄 하나의 실제 상품 금액((단가 + 추가옵션) × 수량)을 구합니다.
     *
     * @param  OrderOption  $row  주문상품
     * @return float 상품 금액
     */
    private function lineValue(OrderOption $row): float
    {
        return ((float) $row->unit_price + (float) ($row->additional_options_total ?? 0)) * (int) $row->quantity;
    }

    /**
     * 받을 금액보다 많이 지급된 적립금을 구합니다.
     *
     * 줄마다 옵션 합계가 저장된 주문은 적립 목표도 부풀어 있으므로 줄 몫으로 낮춰 견준다.
     *
     * @param  Order  $order  주문
     * @param  array<int, float>  $netEarned  주문상품 ID → 지급 순액
     * @return float 더 지급된 적립금
     */
    private function overEarnedAmount(Order $order, array $netEarned): float
    {
        $shares = [];
        foreach ($this->duplicatedGroups($order) as $group) {
            $total = (float) $group->sum(fn (OrderOption $row) => $this->lineValue($row));
            foreach ($group as $row) {
                $shares[(int) $row->id] = $this->lineValue($row) / $total;
            }
        }

        $rows = $order->options->map(fn (OrderOption $row) => (object) [
            'id' => $row->id,
            'parent_option_id' => $row->parent_option_id,
            'source_option_id' => $row->source_option_id,
            'source_type' => $row->source_type,
            'option_status' => $row->option_status,
            'subtotal_earned_points_amount' => (float) $row->subtotal_earned_points_amount * ($shares[(int) $row->id] ?? 1),
        ]);

        return EarnFamilyCalculator::overEarned($rows, $netEarned);
    }

    /**
     * 차액을 돌려받은 교환품을 회계 금액보다 비싸게 환불하거나 다시 교환한 금액을 구합니다.
     *
     * @param  Order  $order  주문
     * @return float 회계 금액을 넘은 금액
     */
    private function exchangeOverRefundAmount(Order $order): float
    {
        $accounting = array_filter($this->exchangeAccounting->resolve($order), static fn (array $row) => $row['ledger'] !== null);
        if ($accounting === []) {
            return 0.0;
        }

        $excess = 0.0;
        foreach ($order->refunds as $refund) {
            $excess += $this->refundExcess($refund, $accounting);
        }

        $reExchanges = $order->exchanges->flatMap(fn ($exchange) => $exchange->exchangeOptions);
        foreach ($reExchanges as $item) {
            $excess += $this->reExchangeShortage($item, $order->options->find((int) $item->order_option_id), $accounting);
        }

        return $excess;
    }

    /**
     * 교환품만 담은 환불신청서가 회계 금액보다 더 돌려준 금액을 구합니다.
     *
     * 다른 상품이 섞인 환불은 상품별 몫을 나눌 수 없어 판정하지 않는다. 교환 차액 환불 자체와 배송비는 뺀다.
     *
     * @param  OrderRefund  $refund  환불신청서
     * @param  array<int, array<string, mixed>>  $accounting  주문상품 ID → 회계 금액
     * @return float 더 돌려준 금액 (0 이상)
     */
    private function refundExcess(OrderRefund $refund, array $accounting): float
    {
        if ($refund->refund_source_type === RefundSourceTypeEnum::EXCHANGE
            || in_array($refund->refund_status, [RefundStatusEnum::REJECTED, RefundStatusEnum::WITHDRAWN], true)
            || $refund->refundOptions->isEmpty()) {
            return 0.0;
        }

        $limit = 0.0;
        foreach ($refund->refundOptions as $item) {
            $ledger = $accounting[(int) $item->order_option_id]['ledger'] ?? null;
            if ($ledger === null) {
                return 0.0;
            }
            $limit += ($ledger['unit_price'] + $ledger['additional_total']) * (int) $item->quantity;
        }

        $refunded = (float) $refund->refund_amount + (float) $refund->refund_points_amount - (float) $refund->refund_shipping_amount;

        return max(0.0, $refunded - $limit);
    }

    /**
     * 교환품을 다시 교환하면서 받지 않은 차액을 구합니다.
     *
     * 교환 차액에는 판매가 할인의 차이도 들어 있어 차액만으로는 가릴 수 없다. 교환 기록에 남은 비교 단가가 저장된
     * 처음 단가인지 본다. 단가는 같고 추가옵션만 달랐던 교환은 단가로 가려지지 않으므로 차액으로 견준다.
     *
     * @param  OrderExchangeOption  $item  교환 기록
     * @param  OrderOption|null  $row  다시 교환한 교환품
     * @param  array<int, array<string, mixed>>  $accounting  주문상품 ID → 회계 금액
     * @return float 덜 받은 금액 (0 이상)
     */
    private function reExchangeShortage(OrderExchangeOption $item, ?OrderOption $row, array $accounting): float
    {
        $current = $row !== null ? ($accounting[(int) $row->id]['current'] ?? null) : null;
        if ($current === null || $item->new_order_option_id === null || $item->new_unit_price === null) {
            return 0.0;
        }

        $quantity = (int) $item->exchange_quantity;
        $storedUnit = (float) $row->unit_price;
        $currentTotal = $current['unit_price'] + $current['additional_total'];

        if (abs($storedUnit - $current['unit_price']) >= self::TOLERANCE) {
            return abs((float) $item->unit_price - $storedUnit) < self::TOLERANCE
                ? max(0.0, $storedUnit + (float) ($row->additional_options_total ?? 0) - $currentTotal) * $quantity
                : 0.0;
        }

        $newTotal = (float) $item->new_unit_price + (float) (((array) $item->new_option_snapshot)['additional_options_total'] ?? 0);

        return max(0.0, ($newTotal - $currentTotal) * $quantity - (float) $item->price_difference);
    }

    /**
     * 할인이 남아 있는 쿠폰을 발급 ID 별로 모읍니다.
     *
     * 남은 상품이 없는 주문(전부 취소·반품)은 쿠폰을 돌려준 주문이라 뺀다.
     *
     * @param  Order  $order  주문
     * @return void 반환값 없음
     */
    private function collectCoupons(Order $order): void
    {
        $live = $order->options->contains(fn (OrderOption $row) => ! in_array($row->option_status, [
            OrderStatusEnum::CANCELLED, OrderStatusEnum::RETURNED, OrderStatusEnum::EXCHANGED,
        ], true));
        if (! $live) {
            return;
        }

        $snapshot = $order->promotions_applied_snapshot ?? [];
        foreach (['product_promotions', 'order_promotions'] as $group) {
            foreach ((array) ($snapshot[$group]['coupons'] ?? []) as $coupon) {
                $issueId = (int) ($coupon['coupon_issue_id'] ?? 0);
                $discount = (float) ($coupon['total_discount'] ?? 0);
                if ($issueId > 0 && $discount > 0) {
                    $number = (string) $order->order_number;
                    $this->couponOrders[$issueId][$number] = ($this->couponOrders[$issueId][$number] ?? 0) + $discount;
                }
            }
        }
    }

    /**
     * 쿠폰 한 장의 할인이 둘 이상의 주문에 남은 경우를 결과 줄로 만듭니다.
     *
     * 먼저 쓴 주문이 정당한 사용이므로 나중 주문의 할인을 차이 금액으로 적는다.
     *
     * @return array<int, array<string, mixed>> 결과 줄
     */
    private function reusedCouponRows(): array
    {
        $rows = [];
        foreach ($this->couponOrders as $discounts) {
            if (count($discounts) < 2) {
                continue;
            }
            $first = true;
            foreach ($discounts as $number => $discount) {
                $rows[] = $this->row((string) $number, 'coupon_reused', $first ? 0.0 : $discount);
                $first = false;
            }
        }

        return $rows;
    }

    /**
     * 결과 한 줄을 만듭니다.
     *
     * @param  string  $orderNumber  주문번호
     * @param  string  $reason  사유
     * @param  float  $difference  차이 금액
     * @return array{order_number: string, reason: string, reason_label: string, difference: float} 결과 줄
     */
    private function row(string $orderNumber, string $reason, float $difference): array
    {
        return [
            'order_number' => $orderNumber,
            'reason' => $reason,
            'reason_label' => __('sirsoft-ecommerce::messages.console.audit_order_amounts.reasons.'.$reason),
            'difference' => round($difference, 2),
        ];
    }

    /**
     * 결과를 출력합니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  의심 목록
     * @param  int  $scanned  살펴본 주문 수
     * @return void 반환값 없음
     */
    private function report(array $rows, int $scanned): void
    {
        $orderCount = count(array_unique(array_column($rows, 'order_number')));
        if ($this->option('json')) {
            $this->line((string) json_encode(
                ['scanned' => $scanned, 'orders' => $orderCount, 'items' => $rows],
                JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
            ));

            return;
        }

        $key = 'sirsoft-ecommerce::messages.console.audit_order_amounts.';
        if ($rows === []) {
            $this->info(__($key.'none', ['scanned' => $scanned]));

            return;
        }

        $this->table(
            array_map(fn (string $column) => __($key.'columns.'.$column), ['order_number', 'reason', 'difference']),
            array_map(fn (array $row) => [$row['order_number'], $row['reason_label'].' ('.$row['reason'].')', $row['difference']], $rows)
        );
        $this->warn(__($key.'found', ['scanned' => $scanned, 'orders' => $orderCount, 'items' => count($rows)]));
        $this->line(__($key.'notice'));
    }
}
