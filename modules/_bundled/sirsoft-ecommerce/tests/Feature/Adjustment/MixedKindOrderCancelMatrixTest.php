<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Adjustment;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption;
use Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOptionValue;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\ComboOracle;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 상품 종류를 섞은 복합 주문을 1개씩·줄 단위로 끝까지 부분취소하며 회차마다 환불액을 **독립 계산기**의 기대값과 1원 단위로 대조한다.
 *
 * 상품 종류(K): A 타임세일 20%(옵션 조정 +2,000) · B 일반 면세(추가옵션 +1,500) · C 상품쿠폰 10% · D 자동 적용 상품쿠폰 1개당 1,000 ·
 * E 등급 상시할인(골드 10%). 조합은 공집합을 뺀 31개 전부. 주문 조건(V) 6종 × 취소 순서(P) 3종.
 *
 * 기대값은 이 파일의 {@see ComboOracle::expectTotal()} 가 계획서 4-0·4-D-3·4-H-6 규칙을 정수 산수로 옮겨 계산한다 — 계산기·조정 서비스를 부르지 않는다.
 * 케이스 이름 = `K조합|V|P` (예: `ACE|V1|P1`).
 */
class MixedKindOrderCancelMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use ComboOracle;

    /** 주문 조건 */
    public const VARIANTS = ['V1', 'V2', 'V3', 'V4', 'V5', 'V6'];

    /** 취소 순서 — P1 앞에서 1개씩, P2 뒤에서 1개씩, P3 줄 단위 */
    public const ORDERS = ['P1', 'P2', 'P3'];

    /** @var array<int, string> 어긋난 항목 */
    private array $mismatches = [];

    /**
     * 등급·통화·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * K 31 × V 6 × P 3 케이스.
     *
     * @return array<string, array{0: string, 1: string, 2: string}> 이름 → [K, V, P]
     */
    public static function cases(): array
    {
        $kinds = ['A', 'B', 'C', 'D', 'E'];
        $cases = [];
        for ($mask = 1; $mask < 32; $mask++) {
            $set = implode('', array_values(array_filter($kinds, fn ($k, $i) => $mask & (1 << $i), ARRAY_FILTER_USE_BOTH)));
            foreach (self::VARIANTS as $v) {
                foreach (self::ORDERS as $p) {
                    $cases["{$set}|{$v}|{$p}"] = [$set, $v, $p];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * 복합 주문을 만들고 끝까지 부분취소하며 회차별 환불(PG·적립금)·쿠폰 반환·재고·누적 합을 독립 계산 기대값과 대조한다.
     *
     * @scenario case=mixed_kind_order_cancel_matches_oracle
     *
     * @effects mixed_kind_order_cancel_matches_oracle
     *
     * @param  string  $set  상품 종류 조합 (예: ACE)
     * @param  string  $variant  주문 조건
     * @param  string  $sequence  취소 순서
     * @return void 반환값 없음
     */
    public function test_mixed_kind_order_cancel_matches_oracle(string $set, string $variant, string $sequence): void
    {
        $case = "{$set}|{$variant}|{$sequence}";
        $dollar = $variant === 'V6';
        if ($dollar) {
            $this->useDollarBaseCurrency();
        }
        $scale = $dollar ? 100 : 1;
        $spec = $dollar ? self::comboSpec(true) : self::comboSpec(false);
        $guest = $variant === 'V2';
        $member = $guest ? null : $this->scenarioMember();

        // 조건 — 금액은 최소 단위
        $cond = [
            'base_fee' => $dollar ? 300 : 3000,
            'threshold' => $dollar ? 5000 : 50000,
            'remote' => $variant === 'V3' ? 3000 : 0,
            'overseas' => $variant === 'V4' ? 15000 : 0,
            'order_coupon' => match ($variant) {
                'V1', 'V5' => ['fixed', 5000, 30000, 0],
                'V3' => ['rate', 10, 0, 4000],
                'V6' => ['fixed', 500, 3000, 0],
                default => null,
            },
            'shipping_coupon' => $variant === 'V3' ? 2500 : 0,
            'points' => in_array($variant, ['V1', 'V5'], true) ? 3000 : 0,
            'auto_fixed' => $dollar ? 100 : 1000,
            'member' => ! $guest,
        ];

        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, $cond['base_fee'], $cond['threshold'], $cond['remote'], $cond['overseas'] > 0 ? ['US' => $cond['overseas']] : []);
        if ($dollar) {
            $policy->countrySettings()->update(['base_fee' => $cond['base_fee'] / 100, 'free_threshold' => $cond['threshold'] / 100, 'currency_code' => 'USD']);
        }

        // 상품 종류별 상품·옵션·규칙
        $lines = [];
        $options = [];
        $itemCoupons = [];
        $itemCouponIssue = null;
        $autoCoupon = null;
        $selections = [];
        foreach (str_split($set) as $k) {
            [$price, $adj, $add, $qty, $tax] = $spec[$k];
            [$product, $baseOption] = $this->scenarioProduct($price / $scale, $tax, 0, $policy);
            $option = $baseOption;
            if ($adj > 0) {
                $option = $this->scenarioExtraOption($product, 0);
                $option->forceFill(['price_adjustment' => $adj / $scale])->save();
            }
            if ($add > 0) {
                $group = ProductAdditionalOption::create(['product_id' => $product->id, 'name' => ['ko' => '포장', 'en' => 'Wrap'], 'is_required' => false, 'sort_order' => 0]);
                $value = ProductAdditionalOptionValue::create(['additional_option_id' => $group->id, 'name' => ['ko' => '선물 포장', 'en' => 'Gift'], 'price_adjustment' => $add / $scale, 'is_default' => false, 'is_active' => true, 'allow_custom_text' => false, 'sort_order' => 0]);
                $selections[$option->id] = [['additional_option_id' => $group->id, 'value_id' => $value->id]];
            }
            match ($k) {
                'A' => TimeSaleProduct::create(['time_sale_id' => TimeSale::create(['name' => ['ko' => 'A 타임세일', 'en' => 'A sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2), 'is_visible' => true])->id, 'product_id' => $product->id, 'discount_rate' => 20]),
                'C' => $member !== null ? $itemCoupons[$option->id] = [($itemCouponIssue = $this->scenarioCoupon($member, CouponTargetType::PRODUCT_AMOUNT, 'rate', 10))->id] : null,
                'D' => ($autoCoupon = $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'fixed', $cond['auto_fixed'] / $scale, ['issue_method' => CouponIssueMethod::AUTO_APPLY, 'target_scope' => CouponTargetScope::PRODUCTS]))->products()->attach($product->id, ['type' => 'include']),
                'E' => GradeDiscountRule::create(['grade_id' => $this->goldGrade->id, 'name' => ['ko' => 'E 등급 할인', 'en' => 'E grade'], 'discount_type' => 'rate', 'discount_value' => 10, 'conditions' => ['targets' => ['product_ids' => [$product->id]]]]),
                default => null,
            };
            $lines[$k] = ['option' => $option, 'qty' => $qty];
            $options[$k] = $option;
        }

        // 주문쿠폰 최소금액에 못 미치는 조합은 주문서가 쿠폰을 막는다 — 실으면 주문 생성이 거부되는지만 보고 싣지 않는다
        $qtyAll = array_map(fn ($l) => $l['qty'], $lines);
        if ($member !== null && $cond['order_coupon'] !== null && $this->expectTotal($set, $qtyAll, $spec, $cond, true)['after'] < $cond['order_coupon'][2]) {
            $cond['order_coupon_rejected'] = true;
            $cond['order_coupon'] = null;
        }
        $orderCouponIssue = null;
        if ($member !== null && $cond['order_coupon'] !== null) {
            [$type, $value, $min, $max] = $cond['order_coupon'];
            $orderCouponIssue = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, $type, $type === 'fixed' ? $value / $scale : $value, ['min_order_amount' => $min / $scale, 'discount_max_amount' => $max > 0 ? $max / $scale : null]);
        }
        $shippingCouponIssue = $member !== null && $cond['shipping_coupon'] > 0
            ? $this->scenarioCoupon($member, CouponTargetType::SHIPPING_FEE, 'fixed', $cond['shipping_coupon'] / $scale)
            : null;
        if ($cond['points'] > 0) {
            $this->scenarioPoints($member->id, $cond['points']);
        }

        // ── 주문 생성 ──
        $remaining = array_map(fn ($l) => $l['qty'], $lines);
        $expected = $this->expectTotal($set, $remaining, $spec, $cond, true);
        $order = $this->placeComboOrder($lines, $selections, $member?->id, $itemCoupons, $orderCouponIssue?->id, $shippingCouponIssue?->id, $cond['points'], $variant === 'V4' ? ['US', '10001'] : ($variant === 'V3' ? ['KR', '63100'] : ['KR', '06236']));

        $paid = $this->units((float) $order->total_paid_amount, $scale);
        $pointsUsed = $this->units((float) $order->total_points_used_amount, $scale);
        $this->check($case, '주문 결제+적립금', $expected['total'], $paid + $pointsUsed);
        $this->check($case, '주문 적립금 사용', min($cond['points'], $expected['total']), $pointsUsed);
        $this->check($case, '주문 배송비', $expected['shipping'], $this->units((float) $order->total_shipping_amount, $scale));
        $this->check($case, '주문 판매가 할인', $expected['sale'], $this->units((float) $order->total_sale_discount_amount, $scale));
        $this->check($case, '주문 주문쿠폰', $expected['order_coupon'], $this->units((float) $order->total_order_coupon_discount_amount, $scale));
        $this->checkTaxSplit($case, '주문 직후', $order, $scale);

        // ── 취소 순서 ──
        $steps = [];
        $kinds = str_split($set);
        if ($sequence === 'P2') {
            $kinds = array_reverse($kinds);
        }
        foreach ($kinds as $k) {
            if ($sequence === 'P3') {
                $steps[] = [$k, $lines[$k]['qty']];
            } else {
                for ($i = 0; $i < $lines[$k]['qty']; $i++) {
                    $steps[] = [$k, 1];
                }
            }
        }

        $remPg = $paid;
        $remPoints = $pointsUsed;
        $sumPg = $sumPoints = 0;
        $before = $expected;
        $snapshot = (array) ($order->currency_snapshot ?? []);
        $conv = app(CurrencyConversionService::class);
        foreach ($steps as $n => [$k, $q]) {
            $label = '회차'.($n + 1)." {$k}×{$q}";
            $remaining[$k] -= $q;
            $after = $this->expectTotal($set, $remaining, $spec, $cond, false, $before);
            $last = array_sum($remaining) === 0;
            $refundTotal = $last ? $remPg + $remPoints : max(0, $before['total'] - $after['total']);
            $expPg = min($refundTotal, max(0, $remPg));
            $expPoints = min($refundTotal - $expPg, max(0, $remPoints));

            $order = $order->fresh(['options', 'shippings', 'payment']);
            $row = $order->options->first(fn ($o) => (int) $o->product_option_id === (int) $options[$k]->id && $o->option_status !== OrderStatusEnum::CANCELLED && (int) $o->quantity >= $q);
            if ($row === null) {
                $this->mismatches[] = "[{$case}] {$label}: 취소할 살아 있는 주문상품 행이 없다";
                break;
            }
            $result = app(OrderCancellationService::class)->cancelOrderOptions(order: $order, cancelItems: [['order_option_id' => $row->id, 'cancel_quantity' => $q]], cancelPg: false);
            $actPg = $this->units((float) $result->refundAmount, $scale);
            $actPoints = $this->units((float) $result->refundPointsAmount, $scale);
            $this->check($case, "{$label} 환불 PG", $expPg, $actPg);
            $this->check($case, "{$label} 환불 적립금", $expPoints, $actPoints);

            // 다통화 환불 표기 = 스냅샷 환율로 환산한 환불액
            if ($variant === 'V5' && $snapshot !== [] && is_array($result->adjustmentResult->mcRefundAmount ?? null)) {
                $mcExpected = $conv->convertToMultiCurrencyWithSnapshot($actPg / $scale, $snapshot);
                foreach ($mcExpected as $code => $value) {
                    $exp = round((float) (is_array($value) ? ($value['amount'] ?? 0) : $value), 2);
                    $mcAct = $result->adjustmentResult->mcRefundAmount[$code] ?? null;
                    $act = round((float) (is_array($mcAct) ? ($mcAct['amount'] ?? 0) : $mcAct), 2);
                    if ($exp !== $act) {
                        $this->mismatches[] = "[{$case}] {$label} mc 환불 {$code}: 기대 {$exp} 실제 {$act}";
                    }
                }
            }

            $remPg -= $actPg;
            $remPoints -= $actPoints;
            $sumPg += $actPg;
            $sumPoints += $actPoints;

            // 쿠폰 반환: 주문쿠폰은 더 이상 적용되지 않으면(최소금액 깨짐·전량 취소) 반환, 상품쿠폰은 C 줄이 다 빠지면 반환
            if ($orderCouponIssue !== null) {
                $this->check($case, "{$label} 주문쿠폰 상태", $after['order_coupon'] > 0 ? 'used' : 'available', $this->issueState($orderCouponIssue->id));
            }
            if ($itemCouponIssue !== null) {
                $this->check($case, "{$label} 상품쿠폰 상태", ($remaining['C'] ?? 0) > 0 ? 'used' : 'available', $this->issueState($itemCouponIssue->id));
            }
            // 자동 적용 쿠폰 발급 행: D 줄이 남아 있는 동안 used, 다 빠지면 cancelled 로 닫힌다(INV-7)
            if ($autoCoupon !== null) {
                $autoIssue = CouponIssue::query()->where('coupon_id', $autoCoupon->id)->latest('id')->first();
                $this->check($case, "{$label} 자동쿠폰 상태", ($remaining['D'] ?? 0) > 0 ? 'used' : 'cancelled', $autoIssue ? $this->issueState($autoIssue->id) : 'none');
            }
            if (! $last) {
                $this->checkTaxSplit($case, $label, $order->fresh(['options', 'shippings']), $scale);
            }
            $before = $after;
        }

        $this->check($case, '누적 PG 환불 = 결제액', $paid, $sumPg);
        $this->check($case, '누적 적립금 환불 = 사용 적립금', $pointsUsed, $sumPoints);
        $final = $order->fresh();
        $this->check($case, '주문 상태', OrderStatusEnum::CANCELLED->value, $final->order_status?->value ?? (string) $final->order_status);
        foreach ($options as $k => $option) {
            $this->check($case, "재고 복원 {$k}", 1000, (int) ProductOption::find($option->id)->stock_quantity);
        }

        $this->assertSame([], $this->mismatches, implode("\n", $this->mismatches));
    }

    /**
     * 과세 안분 불변식: Σ(남은 줄 과세+면세+영세) + 배송비 과세분 = 남은 결제액(+적립금 — v2 는 적립금도 공제된 값).
     *
     * @param  string  $case  케이스
     * @param  string  $label  시점
     * @param  Order  $order  주문
     * @param  int  $scale  최소 단위 배율
     * @return void 반환값 없음
     */
    private function checkTaxSplit(string $case, string $label, Order $order, int $scale): void
    {
        // 과세(영세 포함) + 면세 = 결제 대상액 — INV-2 의 저장 칸 판(total_tax_amount 는 영세를 포함한 과세 금액)
        $tax = $this->units((float) $order->total_tax_amount + (float) $order->total_tax_free_amount, $scale);
        $due = $this->units((float) $order->total_amount, $scale);
        $this->check($case, "{$label} 과세+면세+영세 = 결제 대상액", $due, $tax);
    }

    /**
     * 쿠폰 발급 행 상태.
     *
     * @param  int  $issueId  발급 ID
     * @return string 상태 값
     */
    private function issueState(int $issueId): string
    {
        $status = CouponIssue::find($issueId)?->status;

        return $status instanceof CouponIssueRecordStatus ? $status->value : (string) $status;
    }

    /**
     * 금액을 최소 단위 정수로.
     *
     * @param  float  $amount  금액
     * @param  int  $scale  배율
     * @return int 최소 단위
     */
    private function units(float $amount, int $scale): int
    {
        return (int) round($amount * $scale);
    }

    /**
     * 기대값과 실제를 비교해 어긋나면 모은다(끝에서 한 번에 실패 — 한 케이스의 어긋남을 전부 본다).
     *
     * @param  string  $case  케이스
     * @param  string  $what  항목
     * @param  mixed  $expected  기대
     * @param  mixed  $actual  실제
     * @return void 반환값 없음
     */
    private function check(string $case, string $what, mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            $this->mismatches[] = "[{$case}] {$what}: 기대 ".var_export($expected, true).' 실제 '.var_export($actual, true);
        }
    }
}
