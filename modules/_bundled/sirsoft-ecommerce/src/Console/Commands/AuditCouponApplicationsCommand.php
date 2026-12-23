<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Helpers\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CouponRules;

/**
 * 상품 쿠폰이 잘못 적용된 것으로 보이는 주문을 찾습니다 (조회 전용).
 *
 * 1.5.0 전에는 상품별 쿠폰 자리가 쿠폰 종류·적용 상품·중복 사용을 검사하지 않았다. 그때 만들어진 주문 가운데 확인이
 * 필요한 것을 골라 보여 준다. 주문을 고치거나 취소하지 않는다.
 *
 * 판정은 쿠폰이 적용된 줄마다 남은 기록(`product_promotions.coupons`)으로 한다. `coupon_issue_ids`·`item_coupons` 는
 * 발급 ID 를 합쳐 저장하므로 그것만 보면 한 장을 두 번 쓴 주문을 놓친다.
 *
 * @example php artisan sirsoft-ecommerce:audit-coupon-applications --from=2026-01-01 --to=2026-12-31
 */
class AuditCouponApplicationsCommand extends Command
{
    /** 한 번에 읽는 주문 수 */
    private const CHUNK = 200;

    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:audit-coupon-applications
                            {--from= : 주문일 시작 (사이트 시간대, YYYY-MM-DD)}
                            {--to= : 주문일 끝 (사이트 시간대, YYYY-MM-DD, 그날 포함)}
                            {--json : 결과를 JSON 으로 출력}';

    /**
     * @var string
     */
    protected $description = '상품 쿠폰이 잘못 적용된 것으로 보이는 주문을 찾습니다 (조회 전용 — 주문을 바꾸지 않습니다).';

    /**
     * @var string
     */
    protected $help = <<<'HELP'
주문에 남은 쿠폰 적용 기록에서 다음 세 가지를 찾습니다.

  종류 불일치        배송비·주문금액 쿠폰이 상품 금액을 깎음
  적용 상품 불일치   특정 상품·분류 전용 쿠폰이 지금의 적용 범위 밖 상품을 깎음
  중복 적용          발급 쿠폰 한 장이 두 번 이상 적용됨

「적용 상품 불일치」는 쿠폰의 현재 적용 범위와 비교합니다. 주문 뒤에 쿠폰의 적용 범위나 상품의 분류를 바꿨다면
정상 주문도 나올 수 있으므로 직접 확인해야 합니다.
부분취소로 쿠폰 적용 기록이 바뀐 주문은 남은 기록으로만 판정합니다.
고객이 고르지 않은 자동 적용 쿠폰은 제외합니다. 주문자 이름과 연락처는 출력하지 않습니다.
HELP;

    /**
     * @param  OrderRepositoryInterface  $orders  주문 저장소
     * @param  CouponRepositoryInterface  $coupons  쿠폰 저장소
     * @param  CouponRules  $rules  쿠폰 규칙 (적용 상품 판정)
     */
    public function __construct(
        protected OrderRepositoryInterface $orders,
        protected CouponRepositoryInterface $coupons,
        protected CouponRules $rules,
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
                $this->error(__('sirsoft-ecommerce::messages.console.audit_coupon_applications.invalid_date', ['option' => '--'.$name]));

                return Command::FAILURE;
            }
        }

        $scanned = 0;
        $rows = [];
        $this->orders->chunkForCouponAudit(
            TimezoneHelper::fromSiteDateStartOfDay($this->option('from') ?: null),
            TimezoneHelper::fromSiteDateEndOfDay($this->option('to') ?: null),
            self::CHUNK,
            function (Collection $orders) use (&$scanned, &$rows): void {
                $scanned += $orders->count();
                $coupons = $this->coupons->findWithTargetsIncludingTrashed($this->couponIdsOf($orders));
                foreach ($orders as $order) {
                    array_push($rows, ...$this->inspect($order, $coupons));
                }
            }
        );

        $this->report($rows, $scanned);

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
     * 주문에 남은 고객 쿠폰의 적용 기록을 꺼냅니다.
     *
     * @param  Order  $order  주문
     * @return array<int, array<string, mixed>> 적용 기록 (자동 적용 쿠폰 제외)
     */
    private function applicationsOf(Order $order): array
    {
        $applications = $order->promotions_applied_snapshot['product_promotions']['coupons'] ?? [];

        return array_values(array_filter(
            is_array($applications) ? $applications : [],
            fn ($row) => is_array($row) && empty($row['auto_applied'])
        ));
    }

    /**
     * 주문 묶음에 쓰인 쿠폰 ID 를 모읍니다.
     *
     * @param  Collection<int, Order>  $orders  주문
     * @return int[] 쿠폰 ID
     */
    private function couponIdsOf(Collection $orders): array
    {
        return $orders
            ->flatMap(fn (Order $order) => array_column($this->applicationsOf($order), 'coupon_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * 주문 한 건에서 의심되는 쿠폰 적용을 찾습니다.
     *
     * @param  Order  $order  주문
     * @param  Collection<int, Coupon>  $coupons  쿠폰 ID → 쿠폰
     * @return array<int, array<string, mixed>> 의심 적용 목록
     */
    private function inspect(Order $order, Collection $coupons): array
    {
        $rows = [];
        $seen = [];
        foreach ($this->applicationsOf($order) as $application) {
            $issueId = (int) ($application['coupon_issue_id'] ?? 0);
            $reasons = [];

            $type = $application['target_type'] ?? null;
            if ($type !== null && $type !== CouponTargetType::PRODUCT_AMOUNT->value) {
                $reasons[] = 'target_type';
            } elseif ($this->isOutOfScope($order, $application, $coupons->get((int) ($application['coupon_id'] ?? 0)))) {
                $reasons[] = 'target_scope';
            }
            if ($issueId !== 0 && isset($seen[$issueId])) {
                $reasons[] = 'duplicate';
            }
            $seen[$issueId] = true;

            foreach ($reasons as $reason) {
                $rows[] = [
                    'order_number' => $order->order_number,
                    'order_status' => $order->order_status?->value,
                    'order_status_label' => $order->order_status?->label(),
                    'coupon_name' => (string) ($application['name'] ?? ''),
                    'coupon_issue_id' => $issueId,
                    'discount' => $application['total_discount'] ?? 0,
                    'reason' => $reason,
                    'reason_label' => __('sirsoft-ecommerce::messages.console.audit_coupon_applications.reasons.'.$reason),
                ];
            }
        }

        return $rows;
    }

    /**
     * 할인된 상품이 쿠폰의 현재 적용 범위 밖인지 판정합니다.
     *
     * 쿠폰이 완전히 지워졌거나 주문 상품을 찾을 수 없으면 비교할 것이 없으므로 의심으로 보지 않는다.
     *
     * @param  Order  $order  주문
     * @param  array<string, mixed>  $application  쿠폰 적용 기록
     * @param  Coupon|null  $coupon  쿠폰 (삭제한 쿠폰 포함)
     * @return bool 범위 밖 상품이 하나라도 있으면 true
     */
    private function isOutOfScope(Order $order, array $application, ?Coupon $coupon): bool
    {
        if ($coupon === null || in_array($application['target_scope'] ?? null, [null, CouponTargetScope::ALL->value], true)) {
            return false;
        }

        $optionIds = array_map('intval', array_column($application['applied_items'] ?? [], 'product_option_id'));
        foreach ($order->options as $line) {
            if ($line->product === null || ! in_array((int) $line->product_option_id, $optionIds, true)) {
                continue;
            }
            if (! $this->rules->coversProduct($coupon, (int) $line->product_id, $line->product->categories->pluck('id')->all())) {
                return true;
            }
        }

        return false;
    }

    /**
     * 결과를 출력합니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  의심 적용 목록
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

        $key = 'sirsoft-ecommerce::messages.console.audit_coupon_applications.';
        if ($rows === []) {
            $this->info(__($key.'none', ['scanned' => $scanned]));

            return;
        }

        $this->table(
            array_map(fn (string $column) => __($key.'columns.'.$column), ['order_number', 'order_status', 'coupon_name', 'coupon_issue_id', 'discount', 'reason']),
            array_map(fn (array $row) => [
                $row['order_number'], $row['order_status_label'], $row['coupon_name'], $row['coupon_issue_id'], $row['discount'], $row['reason_label'],
            ], $rows)
        );
        $this->warn(__($key.'found', ['scanned' => $scanned, 'orders' => $orderCount, 'items' => count($rows)]));
    }
}
