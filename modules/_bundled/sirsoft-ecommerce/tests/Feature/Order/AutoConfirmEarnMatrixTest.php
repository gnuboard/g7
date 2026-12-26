<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Order;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Services\OrderService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 구매확정 경로 × 적립 매트릭스.
 *
 * 차원: 확정 경로 7(고객·비회원·관리자 상품 단위·주문 단건 수정·주문 목록 일괄변경·상태 일괄변경·자동) × 적립 시점 2(즉시·지연 3일)
 * × 판매가 할인 2(없음·타임세일 15%) × 등급 추가 적립 2(없음·2%, 비회원은 없음만) × 부분취소 뒤 확정 2(없음·수량 일부 취소).
 *
 * 주문은 실제 생성 경로(`placeScenarioOrder`)로 만들고 부분취소는 실제 취소 경로로 돌린다. 확정 뒤 단언:
 * - 남은 주문상품마다 confirmed_at·confirm_source(경로별)·after_confirm 1회
 * - 적립 예정(subtotal_earned_points_amount) = 남은 줄 재계산 값(INV-8) = 기본 1% + 등급 추가분, 판매가 할인 뒤 금액 기준
 * - 즉시: 확정 직후 적립 거래 1건 = 적립 예정, 스케줄러가 다시 돌아도 1건
 * - 지연: 확정 직후 0건, 지연 경과 뒤 스케줄러가 1건 = 적립 예정, 두 번 돌려도 1건
 * - 취소된 줄은 취소 상태 그대로, 적립 없음. 비회원은 적립 없음
 *
 * 시나리오 매니페스트: `tests/scenarios/auto-confirm-purchases.yaml`
 */
class AutoConfirmEarnMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** 지연 적립 일수 */
    private const DELAY_DAYS = 3;

    /** 등급 추가 적립율(%) */
    private const GRADE_BONUS_RATE = 2;

    /** 기본 적립율(%) — bootSaleScenario 와 같다 */
    private const BASE_RATE = 1;

    /**
     * 등급·통화·적립금 정책(기본 1%)과 구매확정 가능 상태·자동 확정(7일)을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();

        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('mileage.earn_trigger', 'confirmed');
        $settings->setSetting('order_settings.confirmable_statuses', ['shipping', 'delivered']);
        $settings->setSetting('order_settings.auto_confirm_enabled', true);
        $settings->setSetting('order_settings.auto_confirm_days', 7);
        $settings->setSetting('order_settings.auto_confirm_notice_days', 2);
    }

    /**
     * 확정 경로 → 기대 confirm_source.
     *
     * @return array<string, string> 경로 → 확정 주체
     */
    private static function paths(): array
    {
        return [
            'member' => 'user',
            'guest' => 'guest',
            'admin_option_bulk' => 'admin',
            'order_update' => 'admin',
            'order_bulk_update' => 'admin',
            'order_bulk_status' => 'admin',
            'auto' => 'auto',
        ];
    }

    /**
     * 차원 조합 — 이름은 「경로|적립 시점|판매가 할인|등급 추가 적립|부분취소」.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool, 4: bool}> 이름 → [경로, 시점, 할인, 등급 추가, 부분취소]
     */
    public static function matrix(): array
    {
        $cases = [];
        foreach (array_keys(self::paths()) as $path) {
            foreach (['immediate', 'delayed'] as $timing) {
                foreach (['none', 'timesale_rate'] as $sale) {
                    // 비회원은 등급이 없다 — 등급 추가 적립 「없음」만
                    foreach ($path === 'guest' ? [false] : [false, true] as $bonus) {
                        foreach ([false, true] as $partial) {
                            $name = implode('|', [$path, $timing, $sale, $bonus ? 'gradeBonus' : 'noBonus', $partial ? 'partialCancel' : 'full']);
                            $cases[$name] = [$path, $timing, $sale, $bonus, $partial];
                        }
                    }
                }
            }
        }

        return $cases;
    }

    /**
     * 확정 경로 × 적립 시점 × 판매가 할인 × 등급 추가 적립 × 부분취소 조합마다 확정 기록·훅·적립액·적립 시점이 맞다.
     *
     * @scenario case=confirm_earn_matrix
     *
     * @effects confirm_earn_matrix_amount_timing_once
     *
     * @param  string  $path  확정 경로
     * @param  string  $timing  적립 시점(immediate·delayed)
     * @param  string  $sale  판매가 할인 종류
     * @param  bool  $bonus  등급 추가 적립 켬
     * @param  bool  $partial  확정 전 부분취소
     * @return void 반환값 없음
     */
    #[DataProvider('matrix')]
    public function test_confirm_path_earns_once_with_sale_and_grade_bonus(string $path, string $timing, string $sale, bool $bonus, bool $partial): void
    {
        $case = implode('|', [$path, $timing, $sale, $bonus ? 'gradeBonus' : 'noBonus', $partial ? 'partialCancel' : 'full']);
        $isGuest = $path === 'guest';
        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('mileage.earn_delay_days', $timing === 'delayed' ? self::DELAY_DAYS : 0);
        $this->goldGrade->update($bonus
            ? ['earn_bonus_type' => 'percent', 'earn_bonus_value' => self::GRADE_BONUS_RATE]
            : ['earn_bonus_type' => 'none', 'earn_bonus_value' => 0]);
        app()->forgetInstance(MemberGradeService::class);

        $policy = $this->scenarioShippingPolicy();
        [$p1, $o1] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(15000, 'taxable', 0, $policy);
        $member = $isGuest ? null : $this->scenarioMember();
        $this->applySaleKind($sale, [$p1, $p2]);

        $order = $this->placeScenarioOrder($this->scenarioInput([[$o1, 2], [$o2, 1]], $member?->id));
        $this->assertStoredOrderInvariants($order, $case);

        $remaining = [[$o1, 2], [$o2, 1]];
        if ($partial) {
            $row = $order->options->firstWhere('product_option_id', $o1->id);
            $this->cancelScenarioLines($order, [['order_option_id' => $row->id, 'cancel_quantity' => 1]]);
            $remaining = [[$o1, 1], [$o2, 1]];
        }

        // 남은 줄을 배송완료(자동 확정 기간 경과)로 둔다
        $order = $order->fresh('options');
        $live = $order->options->filter(fn (OrderOption $o) => $o->option_status !== OrderStatusEnum::CANCELLED)->values();
        $cancelledIds = $order->options->filter(fn (OrderOption $o) => $o->option_status === OrderStatusEnum::CANCELLED)->pluck('id')->all();
        $this->assertCount(2, $live, "[{$case}] 남은 줄 2개");
        $this->assertCount($partial ? 1 : 0, $cancelledIds, "[{$case}] 취소 줄 수");
        foreach ($live as $o) {
            $o->forceFill(['option_status' => OrderStatusEnum::DELIVERED, 'delivered_at' => now()->subDays(8), 'confirmed_at' => null, 'confirm_source' => null])->save();
        }
        $order->forceFill(['order_status' => OrderStatusEnum::DELIVERED, 'confirmed_at' => null])->save();
        $order = $order->fresh('options');

        // INV-8 — 적립 예정 = 남은 줄 재계산 값, 그리고 「기본 1% + 등급 추가분」(판매가 할인 뒤 금액 기준)
        $recalc = $this->scenarioCalc($this->scenarioInput($remaining, $member?->id));
        $this->assertEarnMatchesRecalc($order, $recalc, $case);
        $expectedEarn = [];
        foreach ($recalc->items as $item) {
            // 비회원 주문은 적립 대상이 아니라 예정액도 0 이다
            $base = $isGuest ? 0 : (int) floor($item->finalAmount * self::BASE_RATE / 100);
            $extra = $bonus ? (int) floor($item->finalAmount * self::GRADE_BONUS_RATE / 100) : 0;
            $this->assertSame($base + $extra, (int) $item->pointsEarning, "[{$case}] 줄 {$item->productOptionId} 적립 = 기본 {$base} + 등급 {$extra}");
            $this->assertSame($extra === 0 ? null : $extra, $item->metadata['grade_earn_bonus']['amount'] ?? null, "[{$case}] 줄 {$item->productOptionId} 등급 적립 메타");
            if ($sale !== 'none') {
                $this->assertGreaterThan(0, (float) $item->saleDiscountAmount, "[{$case}] 줄 {$item->productOptionId} 판매가 할인 있음");
            }
        }
        foreach ($live as $o) {
            $expectedEarn[$o->id] = (float) $order->options->firstWhere('id', $o->id)->subtotal_earned_points_amount;
            if ($isGuest) {
                $this->assertSame(0.0, $expectedEarn[$o->id], "[{$case}] 비회원 주문상품 {$o->id} 적립 예정 0");
            } else {
                $this->assertGreaterThan(0, $expectedEarn[$o->id], "[{$case}] 주문상품 {$o->id} 적립 예정 > 0");
            }
        }

        $confirms = [];
        HookManager::addAction('sirsoft-ecommerce.order-option.after_confirm', function (...$args) use (&$confirms) {
            $confirms[] = $args;
        }, 99);

        $this->runPath($path, $order, $member);

        // 확정 기록·훅 1회
        $expectedSource = self::paths()[$path];
        $order = $order->fresh('options');
        foreach ($order->options as $o) {
            if (in_array($o->id, $cancelledIds, true)) {
                $this->assertSame(OrderStatusEnum::CANCELLED, $o->option_status, "[{$case}] 취소 줄 {$o->id} 은 취소 그대로");
                $this->assertNull($o->confirmed_at, "[{$case}] 취소 줄 {$o->id} confirmed_at 없음");

                continue;
            }
            $this->assertSame(OrderStatusEnum::CONFIRMED, $o->option_status, "[{$case}] 줄 {$o->id} 구매확정");
            $this->assertNotNull($o->confirmed_at, "[{$case}] 줄 {$o->id} confirmed_at");
            $this->assertSame($expectedSource, $o->confirm_source, "[{$case}] 줄 {$o->id} confirm_source");
            $fired = array_values(array_filter($confirms, fn (array $a) => (int) ($a[1]->id ?? 0) === $o->id));
            $this->assertCount(1, $fired, "[{$case}] 줄 {$o->id} after_confirm 1회");
            $this->assertSame($expectedSource, $fired[0][3]['source'] ?? null, "[{$case}] 줄 {$o->id} after_confirm 문맥 source");
        }
        $this->assertCount($live->count(), $confirms, "[{$case}] after_confirm 총 횟수 = 남은 줄 수");
        $this->assertSame(OrderStatusEnum::CONFIRMED, $order->order_status, "[{$case}] 주문 상태 구매확정");

        // 적립 시점·금액·1회
        if ($timing === 'delayed') {
            $this->assertEarned($order, $isGuest ? [] : array_fill_keys(array_keys($expectedEarn), null), "{$case}|확정 직후(지연)", 0);
        } else {
            $this->assertEarned($order, $isGuest ? [] : $expectedEarn, "{$case}|확정 직후(즉시)");
        }

        $this->travel(self::DELAY_DAYS + 1)->days();
        $this->artisan('sirsoft-ecommerce:earn-mileage')->assertSuccessful();
        $this->assertEarned($order, $isGuest ? [] : $expectedEarn, "{$case}|스케줄러 1회 뒤");
        $this->artisan('sirsoft-ecommerce:earn-mileage')->assertSuccessful();
        $this->assertEarned($order, $isGuest ? [] : $expectedEarn, "{$case}|스케줄러 2회 뒤");

        foreach ($cancelledIds as $id) {
            $this->assertSame(0, MileageTransaction::query()->where('order_option_id', $id)
                ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)->count(), "[{$case}] 취소 줄 {$id} 적립 없음");
        }
    }

    /**
     * 경로 이름으로 남은 줄 전부를 구매확정한다.
     *
     * @param  string  $path  확정 경로
     * @param  Order  $order  주문(options 로드)
     * @param  User|null  $member  주문 회원
     * @return void 반환값 없음
     */
    private function runPath(string $path, Order $order, ?User $member): void
    {
        $live = $order->options->filter(fn (OrderOption $o) => $o->option_status !== OrderStatusEnum::CANCELLED)->values();
        if ($path === 'member') {
            $this->actingAs($member);
        } elseif (! in_array($path, ['guest', 'auto'], true)) {
            $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.orders.update']));
        }

        switch ($path) {
            case 'member':
            case 'guest':
                foreach ($live as $o) {
                    app(OrderService::class)->confirmOption($order->fresh(), $o->fresh());
                }
                break;
            case 'admin_option_bulk':
                app(OrderOptionService::class)->bulkChangeStatusWithQuantity(
                    $live->map(fn (OrderOption $o) => ['option_id' => $o->id, 'quantity' => (int) $o->quantity])->all(),
                    OrderStatusEnum::CONFIRMED,
                    (int) $order->id,
                );
                break;
            case 'order_update':
                app(OrderService::class)->update($order, ['order_status' => OrderStatusEnum::CONFIRMED->value]);
                break;
            case 'order_bulk_update':
                app(OrderService::class)->bulkUpdate(['ids' => [$order->id], 'order_status' => OrderStatusEnum::CONFIRMED->value]);
                break;
            case 'order_bulk_status':
                app(OrderService::class)->bulkUpdateStatus([$order->id], OrderStatusEnum::CONFIRMED->value);
                break;
            case 'auto':
                $this->artisan('sirsoft-ecommerce:auto-confirm-purchases')->assertSuccessful();
                break;
        }
    }

    /**
     * 주문의 구매 적립 거래를 단언한다 — 기대 줄마다 1건(금액 = 기대값), 그 밖의 줄 0건. `$perLine = 0` 이면 기대 줄도 0건.
     *
     * @param  Order  $order  주문
     * @param  array<int, float|null>  $expected  주문상품 ID → 적립액
     * @param  string  $case  케이스 이름
     * @param  int  $perLine  기대 줄당 거래 수
     * @return void 반환값 없음
     */
    private function assertEarned(Order $order, array $expected, string $case, int $perLine = 1): void
    {
        $rows = MileageTransaction::query()->where('order_id', $order->id)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)->get();
        $this->assertCount(count($expected) * $perLine, $rows, "[{$case}] 구매 적립 거래 수");
        if ($perLine === 0) {
            return;
        }
        foreach ($expected as $optionId => $amount) {
            $mine = $rows->where('order_option_id', $optionId);
            $this->assertCount(1, $mine, "[{$case}] 줄 {$optionId} 적립 1건");
            $this->assertEquals($amount, (float) $mine->first()->amount, "[{$case}] 줄 {$optionId} 적립액");
        }
    }
}
