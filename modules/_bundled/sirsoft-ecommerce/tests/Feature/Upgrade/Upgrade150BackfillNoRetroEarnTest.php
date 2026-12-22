<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\HookManager;
use App\Extension\UpgradeContext;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_5_0;

/**
 * 1.5.0 시각 백필 뒤 지연 적립 스케줄러가 적립금을 소급 지급하지 않는다.
 *
 * 백필이 채운 시각(`backfilled_timestamps` 에 표시)은 적립 기준으로 삼지 않고, 업그레이드 전부터 정상 시각이 있던
 * 행의 지연 적립은 그대로 지급된다.
 */
class Upgrade150BackfillNoRetroEarnTest extends ModuleTestCase
{
    /**
     * 적립 트리거로 마일리지 설정 파일을 씁니다.
     *
     * @param  string  $trigger  적립 시점 (delivered·confirmed)
     * @param  int  $delayDays  적립 지연 일수 (0 = 바로 적립)
     * @return void 반환값 없음
     */
    private function writeMileageSettings(string $trigger, int $delayDays = 1): void
    {
        $path = storage_path('framework/testing/modules/sirsoft-ecommerce/settings');
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
        file_put_contents($path.'/mileage.json', json_encode([
            'enabled' => true,
            'default_earn_rate' => 1,
            'earn_trigger' => $trigger,
            'earn_delay_days' => $delayDays,
            'currency_rules' => [['currency_code' => 'KRW', 'point_value' => 1, 'min_use_amount' => 0, 'use_unit' => 1, 'max_use_type' => 'percent', 'max_use_percent' => 100, 'max_use_value' => 0]],
            'expiry_enabled' => true,
            'expiry_days' => 365,
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * 마일리지 설정 파일을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $file = storage_path('framework/testing/modules/sirsoft-ecommerce/settings/mileage.json');
        if (file_exists($file)) {
            unlink($file);
        }
        parent::tearDown();
    }

    /**
     * 적립 대상 주문상품을 만들고 시각 칸을 원값으로 덮어씁니다.
     *
     * @param  OrderStatusEnum  $status  상품 상태
     * @param  string|null  $deliveredAt  배송완료 시각 (null = 빔)
     * @param  string|null  $confirmedAt  구매확정 시각 (null = 빔)
     * @return int 주문상품 ID
     */
    private function makeRow(OrderStatusEnum $status, ?string $deliveredAt, ?string $confirmedAt): int
    {
        $order = Order::factory()->create(['user_id' => User::factory()->create()->id, 'currency' => 'KRW', 'confirmed_at' => null]);
        $option = OrderOption::factory()->forOrder($order)->create(['option_status' => $status, 'subtotal_earned_points_amount' => 500]);
        DB::table('ecommerce_order_options')->where('id', $option->id)->update([
            'delivered_at' => $deliveredAt,
            'confirmed_at' => $confirmedAt,
            'updated_at' => now()->subDays(20)->toDateTimeString(),
        ]);

        return (int) $option->id;
    }

    /**
     * 1.5.0 업그레이드 뒤 지연 적립 스케줄러를 돌립니다.
     *
     * @return void 반환값 없음
     */
    private function upgradeThenEarn(): void
    {
        (new Upgrade_1_5_0)->run(new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade'));
        Artisan::call('sirsoft-ecommerce:earn-mileage');
    }

    /**
     * 주문상품의 구매 적립 거래 수를 셉니다.
     *
     * @param  int  $optionId  주문상품 ID
     * @return int 거래 수
     */
    private function earnCount(int $optionId): int
    {
        return MileageTransaction::where('order_option_id', $optionId)
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value)
            ->count();
    }

    /**
     * 구매확정 적립: 백필이 채운 확정 시각으로는 소급 적립하지 않고, 업그레이드 전부터 확정 시각이 있던 행은 적립한다.
     *
     * @scenario step=backfill_timestamps
     *
     * @effects backfill_creates_no_mileage
     *
     * @return void 반환값 없음
     */
    public function test_confirmed_trigger_skips_backfilled_rows(): void
    {
        $this->writeMileageSettings('confirmed');
        $backfilled = $this->makeRow(OrderStatusEnum::CONFIRMED, null, null);
        $normal = $this->makeRow(OrderStatusEnum::CONFIRMED, null, now()->subDays(3)->toDateTimeString());

        $this->upgradeThenEarn();

        $this->assertSame(0, $this->earnCount($backfilled), '백필 시각으로 적립금이 소급 지급됐다');
        $this->assertSame(1, $this->earnCount($normal), '업그레이드 전부터 확정 시각이 있던 행의 지연 적립이 빠졌다');
    }

    /**
     * 배송완료 적립: 백필이 채운 배송완료 시각으로는 소급 적립하지 않고, 업그레이드 전부터 배송완료 시각이 있던 행은 적립한다.
     *
     * @scenario step=backfill_timestamps
     *
     * @effects backfill_creates_no_mileage
     *
     * @return void 반환값 없음
     */
    public function test_delivered_trigger_skips_backfilled_rows(): void
    {
        $this->writeMileageSettings('delivered');
        $backfilled = $this->makeRow(OrderStatusEnum::DELIVERED, null, null);
        $normal = $this->makeRow(OrderStatusEnum::CONFIRMED, now()->subDays(3)->toDateTimeString(), null);

        $this->upgradeThenEarn();

        $this->assertSame(0, $this->earnCount($backfilled), '백필 시각으로 적립금이 소급 지급됐다');
        $this->assertSame(1, $this->earnCount($normal), '업그레이드 전부터 배송완료 시각이 있던 행의 지연 적립이 빠졌다');
    }

    /**
     * 지연 없이 바로 적립하는 설정에서도 업그레이드가 채운 시각은 적립 기준이 아니다 — 구매확정 훅이 다시 와도 소급 적립하지 않고, 업그레이드 뒤 정상 확정한 행은 적립한다.
     *
     * @scenario step=backfill_timestamps
     *
     * @effects backfill_blocks_immediate_earn
     *
     * @return void 반환값 없음
     */
    public function test_immediate_earn_skips_backfilled_rows(): void
    {
        $this->writeMileageSettings('confirmed', 0);
        $backfilled = OrderOption::findOrFail($this->makeRow(OrderStatusEnum::CONFIRMED, null, null));
        $normal = OrderOption::findOrFail($this->makeRow(OrderStatusEnum::CONFIRMED, null, now()->toDateTimeString()));
        (new Upgrade_1_5_0)->run(new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade'));

        foreach ([$backfilled, $normal] as $option) {
            $option->refresh();
            HookManager::doAction('sirsoft-ecommerce.order-option.after_confirm', $option->order, $option);
        }

        $this->assertNotNull($backfilled->backfilled_timestamps, '업그레이드가 채운 행이라는 표식');
        $this->assertSame(0, $this->earnCount((int) $backfilled->id), '채운 시각으로 즉시 적립됐다');
        $this->assertSame(1, $this->earnCount((int) $normal->id), '정상 확정 행의 즉시 적립이 빠졌다');
    }

    /**
     * 업그레이드가 채운 행과 정상 행은 상태가 같아져도 한 행으로 합치지 않는다 — 합치면 소급 적립되거나 정상 적립이 빠진다.
     *
     * @scenario step=backfill_timestamps
     *
     * @effects backfilled_row_not_merged_with_normal_row
     *
     * @return void 반환값 없음
     */
    public function test_backfilled_row_is_not_merged_with_normal_row(): void
    {
        $this->writeMileageSettings('delivered');
        $option = OrderOption::findOrFail($this->makeRow(OrderStatusEnum::SHIPPING, null, null));
        $option->forceFill(['quantity' => 2])->save();
        $service = app(OrderOptionService::class);
        $first = $service->changeStatusWithQuantity($option->fresh(), OrderStatusEnum::DELIVERED, 1)['split'];
        DB::table('ecommerce_order_options')->where('id', $first->id)->update(['backfilled_timestamps' => 'delivered_at']);

        $service->changeStatusWithQuantity($option->fresh(), OrderStatusEnum::DELIVERED, 1);

        $rows = OrderOption::query()->where('order_id', $option->order_id)->orderBy('id')->get();
        $this->assertSame([1, 1], $rows->map(fn ($row) => (int) $row->quantity)->all());
        $this->assertEqualsCanonicalizing([null, 'delivered_at'], $rows->pluck('backfilled_timestamps')->all());
    }
}
