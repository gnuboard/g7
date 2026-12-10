<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Mileage;

use App\Extension\HookManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Contracts\Mileage\Data\MileageBalanceChange;
use Modules\Sirsoft\Ecommerce\DTO\MileageAdminDeductDto;
use Modules\Sirsoft\Ecommerce\DTO\MileageAdminEarnDto;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\ClaimPayment;
use Modules\Sirsoft\Ecommerce\Models\MileageBalance;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 마일리지 장부 훅·복원/소멸 알림 훅 테스트 (1.4.2)
 *
 * - `mileage.after_balance_change(MileageBalanceChange)` 는 잔액을 바꾼 거래 1건마다 커밋 뒤에 한 번 나고, 멱등 재호출(기존 행·null)에는
 *   나지 않는다. 롤백되면 나지 않는다.
 * - `mileage.after_restore` 는 취소 복원·환불 복원·환불 마일리지 지급·결제 실패 복원에서, `mileage.after_expire` 는 유효기간 소멸에서만 난다
 *   (탈퇴 몰수에는 없다). 각각 알림 정의 `mileage_restored`·`mileage_expired` 가 구독한다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/mileage-balance-change-hook.yaml
 */
class MileageBalanceChangeHookTest extends ModuleTestCase
{
    /**
     * 잡은 훅 — 이름 => 인자 목록
     *
     * @var array<string, array<int, array<int, mixed>>>
     */
    private array $fired = [];

    /**
     * 잡을 훅
     */
    private const HOOKS = [
        'sirsoft-ecommerce.mileage.after_balance_change',
        'sirsoft-ecommerce.mileage.after_restore',
        'sirsoft-ecommerce.mileage.after_expire',
    ];

    /**
     * 마일리지 설정과 훅 캡처를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $path = storage_path('framework/testing/modules/sirsoft-ecommerce/settings');
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
        file_put_contents(storage_path('framework/testing/modules/sirsoft-ecommerce/settings/mileage.json'), json_encode([
            'enabled' => true,
            'default_earn_rate' => 1,
            'earn_trigger' => 'confirmed',
            'earn_delay_days' => 0,
            'currency_rules' => [['currency_code' => 'KRW', 'point_value' => 1, 'min_use_amount' => 0, 'use_unit' => 1, 'max_use_type' => 'fixed', 'max_use_percent' => 100, 'max_use_value' => 1000000]],
            'expiry_enabled' => true,
            'expiry_days' => 365,
        ]));

        foreach (self::HOOKS as $hook) {
            HookManager::addAction($hook, function (...$args) use ($hook) {
                $this->fired[$hook][] = $args;
            });
        }
    }

    /**
     * 훅 캡처와 설정 파일을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        foreach (self::HOOKS as $hook) {
            HookManager::clearAction($hook);
        }
        @unlink(storage_path('framework/testing/modules/sirsoft-ecommerce/settings/mileage.json'));

        parent::tearDown();
    }

    /**
     * 장부 훅 발화 목록을 돌려줍니다.
     *
     * @return array<int, MileageBalanceChange> 변동 목록
     */
    private function changes(): array
    {
        return array_map(fn (array $args) => $args[0], $this->fired['sirsoft-ecommerce.mileage.after_balance_change'] ?? []);
    }

    /**
     * 적립 묶음을 직접 심습니다(장부 훅을 거치지 않는다).
     *
     * @param  int  $userId  회원 ID
     * @param  float  $amount  금액
     * @param  mixed  $expiresAt  만료일
     * @return MileageTransaction 적립 묶음
     */
    private function seedLot(int $userId, float $amount, mixed $expiresAt): MileageTransaction
    {
        return MileageTransaction::create([
            'user_id' => $userId, 'currency' => 'KRW', 'type' => MileageTransactionTypeEnum::PURCHASE_EARN->value,
            'amount' => $amount, 'remaining_amount' => $amount, 'balance_after' => $amount, 'expires_at' => $expiresAt,
        ]);
    }

    /**
     * 환불 신청서 행을 만듭니다(마일리지 거래의 외래키 대상).
     *
     * @param  Order  $order  주문
     * @return OrderRefund 환불 신청서
     */
    private function makeRefund(Order $order): OrderRefund
    {
        return OrderRefund::create([
            'order_id' => $order->id,
            'refund_source_type' => RefundSourceTypeEnum::DIRECT,
            'refund_number' => 'RF-TEST-'.uniqid(),
            'refund_status' => RefundStatusEnum::REQUESTED,
            'refund_method' => RefundMethodEnum::PG,
            'refund_amount' => 0,
            'refund_points_amount' => 0,
            'refund_shipping_amount' => 0,
        ]);
    }

    /**
     * 사용·취소 복원·환불 복원·환불 지급·결제 실패 복원 — 경로마다 장부 훅 1회(부호·잔액·신청서 id), 멱등 재호출은 0회,
     * 복원 4경로는 복원 알림 훅을 사유와 함께 낸다.
     *
     * @scenario path=use_and_restore
     *
     * @effects mileage_balance_change_fires_once_per_written_transaction, mileage_restore_notification_hook_fires_with_reason
     *
     * @return void 반환값 없음
     */
    public function test_use_and_restore_paths(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id, 'currency' => 'KRW']);
        $this->seedLot($user->id, 1000, now()->addYear());
        $service = app(UserMileageService::class);

        $service->deductFifo($user->id, 300, 'KRW', $order);
        $service->restoreForCancel($user->id, $order->id, 501, 100, 'KRW');
        $this->assertNull($service->restoreForCancel($user->id, $order->id, 501, 100, 'KRW'), '멱등 재호출');
        $refundA = $this->makeRefund($order);
        $refundB = $this->makeRefund($order);
        $service->restoreForRefund($user->id, $order->id, (int) $refundA->id, 50, 'KRW');
        $service->creditForRefund($user->id, $order->id, (int) $refundB->id, 20, 'KRW');
        $service->restoreForFailedPayment($user->id, $order->id, 30, 'KRW');

        $changes = $this->changes();
        $this->assertCount(5, $changes, '멱등 재호출은 장부 훅이 없다');
        $this->assertContainsOnlyInstancesOf(MileageBalanceChange::class, $changes);
        $this->assertSame(MileageTransactionTypeEnum::ORDER_USE, $changes[0]->type);
        $this->assertSame(-300.0, $changes[0]->signedAmount);
        $this->assertSame(700.0, $changes[0]->balanceAfter);
        $this->assertSame(100.0, $changes[1]->signedAmount);
        $this->assertSame(501, $changes[1]->orderCancelId);
        $this->assertSame((int) $refundA->id, $changes[2]->orderRefundId);
        $this->assertSame((int) $user->id, $changes[3]->userId);
        $this->assertSame((int) $order->id, $changes[4]->orderId);

        $reasons = array_map(fn (array $args) => $args[4], $this->fired['sirsoft-ecommerce.mileage.after_restore'] ?? []);
        $this->assertSame(['cancel', 'refund', 'refund_credit', 'failed_payment'], $reasons);
    }

    /**
     * 구매 적립(새 묶음·증액)·관리자 지급/차감·재활성 재차감·클레임 추가결제 차감/환급 — 경로마다 장부 훅 1회(부호·유형),
     * 멱등 재호출(적립 델타 0·같은 결제 건 차감·환급할 몫 없음)은 0회. 클레임 환급은 복원 알림 훅을 사유 claim_payment 로 낸다.
     *
     * @scenario path=use_and_restore
     *
     * @effects mileage_balance_change_fires_once_per_written_transaction, mileage_restore_notification_hook_fires_with_reason
     *
     * @return void 반환값 없음
     */
    public function test_earn_admin_reactivation_and_claim_payment_paths(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id, 'currency' => 'KRW']);
        $option = OrderOption::factory()->forOrder($order)->create(['subtotal_earned_points_amount' => 300]);
        $service = app(UserMileageService::class);

        $service->earnForOrderOption($order, $option, MileageTransactionTypeEnum::PURCHASE_EARN);
        $option->forceFill(['subtotal_earned_points_amount' => 450])->save();
        $service->earnForOrderOption($order, $option->fresh(), MileageTransactionTypeEnum::PURCHASE_EARN);
        $this->assertNull($service->earnForOrderOption($order, $option->fresh(), MileageTransactionTypeEnum::PURCHASE_EARN), '델타 0 재호출');
        $service->adminEarn($user->id, new MileageAdminEarnDto(amount: 1000, currency: 'KRW', grantedBy: $admin->id, memo: '지급', useDefaultExpiry: false));
        $service->adminDeduct($user->id, new MileageAdminDeductDto(amount: 200, currency: 'KRW', grantedBy: $admin->id));
        $service->deductForReactivation($user->id, 100, 'KRW', $order);
        $payment = ClaimPayment::factory()->withPoints(300)->create(['order_id' => $order->id]);
        $first = $service->deductForClaimPayment($user->id, 300, 'KRW', $payment);
        $this->assertSame($first->id, $service->deductForClaimPayment($user->id, 300, 'KRW', $payment)->id, '같은 결제 건 재차감은 기존 행');
        $service->restoreForClaimPayment($user->id, 300, 'KRW', $payment);
        $this->assertNull($service->restoreForClaimPayment($user->id, 300, 'KRW', $payment), '환급할 몫이 없다');

        $changes = $this->changes();
        $this->assertSame(
            [
                ['purchase_earn', 300.0], ['purchase_earn', 150.0], ['admin_earn', 1000.0], ['admin_deduct', -200.0],
                ['order_use', -100.0], ['order_use', -300.0], ['refund_restore', 300.0],
            ],
            array_map(fn (MileageBalanceChange $c) => [$c->type->value, $c->signedAmount], $changes),
            '경로마다 한 번 — 증액은 늘어난 몫만, 멱등 재호출은 없다'
        );
        $this->assertSame((int) $payment->id, $changes[5]->claimPaymentId);
        $this->assertSame((int) $payment->id, $changes[6]->claimPaymentId);
        $this->assertSame(['claim_payment'], array_map(fn (array $args) => $args[4], $this->fired['sirsoft-ecommerce.mileage.after_restore'] ?? []));
    }

    /**
     * 시스템 지급(가입 적립 등)과 회원 삭제 몰수 — 장부 훅은 각 한 번, 회원 삭제는 알림 훅이 없다.
     *
     * @scenario path=expire
     *
     * @effects mileage_balance_change_fires_once_per_written_transaction, mileage_expire_notification_hook_fires_only_for_expiry
     *
     * @return void 반환값 없음
     */
    public function test_system_earn_and_user_deletion_forfeit(): void
    {
        $user = User::factory()->create();
        $service = app(UserMileageService::class);

        $service->systemEarn($user->id, MileageTransactionTypeEnum::SIGNUP_EARN, 500, '가입 적립');
        $service->detachForUserDeletion($user->id);

        $this->assertSame(
            [['signup_earn', 500.0], ['expired', -500.0]],
            array_map(fn (MileageBalanceChange $c) => [$c->type->value, $c->signedAmount], $this->changes())
        );
        $this->assertSame([], $this->fired['sirsoft-ecommerce.mileage.after_expire'] ?? [], '회원 삭제 몰수는 소멸 알림 훅이 없다');
        $this->assertSame([], $this->fired['sirsoft-ecommerce.mileage.after_restore'] ?? []);
    }

    /**
     * 유효기간 소멸 — 장부 훅과 소멸 알림 훅이 묶음마다 한 번, 탈퇴 몰수는 장부 훅만 나고 알림 훅은 없다.
     *
     * @scenario path=expire
     *
     * @effects mileage_expire_notification_hook_fires_only_for_expiry
     *
     * @return void 반환값 없음
     */
    public function test_expire_and_withdrawal_forfeit(): void
    {
        $user = User::factory()->create();
        $this->seedLot($user->id, 400, now()->subDay());
        $service = app(UserMileageService::class);

        $this->assertSame(1, $service->expireLots(now()));
        $this->assertCount(1, $this->changes());
        $this->assertSame(MileageTransactionTypeEnum::EXPIRED, $this->changes()[0]->type);
        $this->assertSame(-400.0, $this->changes()[0]->signedAmount);
        $expire = $this->fired['sirsoft-ecommerce.mileage.after_expire'] ?? [];
        $this->assertCount(1, $expire);
        $this->assertSame(400.0, $expire[0][1]);

        $other = User::factory()->create();
        $this->seedLot($other->id, 200, now()->addYear());
        $service->forfeitForWithdrawal($other->id);

        $this->assertCount(2, $this->changes(), '탈퇴 몰수도 장부 변동이다');
        $this->assertCount(1, $this->fired['sirsoft-ecommerce.mileage.after_expire'] ?? [], '탈퇴 몰수는 알림 훅이 없다');
    }

    /**
     * 유효기간 소멸 거래의 변동 후 잔액은 소멸 뒤 실제로 쓸 수 있는 잔액이다 — 이미 만료 시각이 지난 묶음은 잔액 합계에서
     * 빠져 있으므로 소멸액을 한 번 더 빼지 않는다. 묶음이 여럿이어도 행마다, 통화마다 맞고 장부 훅·소멸 알림 훅·잔액 캐시가
     * 같은 값을 낸다.
     *
     * @scenario path=expire
     *
     * @effects mileage_expire_balance_after_equals_spendable_balance
     *
     * @return void 반환값 없음
     */
    public function test_expire_balance_after_equals_spendable_balance(): void
    {
        $user = User::factory()->create();
        $only = User::factory()->create();
        $this->seedLot($user->id, 5000, null);
        $first = $this->seedLot($user->id, 300, now()->subDay());
        $second = $this->seedLot($user->id, 200, now()->subDays(2));
        $this->seedLot($user->id, 50, null)->update(['currency' => 'USD']);
        $usd = $this->seedLot($user->id, 7, now()->subDay());
        $usd->update(['currency' => 'USD']);
        $sole = $this->seedLot($only->id, 1234, now()->subDay());
        $service = app(UserMileageService::class);

        $this->assertSame(4, $service->expireLots(now()));

        $rows = MileageTransaction::query()
            ->where('type', MileageTransactionTypeEnum::EXPIRED->value)
            ->orderBy('id')
            ->get()
            ->keyBy('source_transaction_id');
        $this->assertSame(5000.0, (float) $rows[$first->id]->balance_after, '첫 묶음 소멸 뒤 잔액');
        $this->assertSame(5000.0, (float) $rows[$second->id]->balance_after, '둘째 묶음 소멸 뒤 잔액');
        $this->assertSame(50.0, (float) $rows[$usd->id]->balance_after, '다른 통화는 그 통화 잔액');
        $this->assertSame(0.0, (float) $rows[$sole->id]->balance_after, '소멸분뿐이던 회원은 0 — 음수가 아니다');

        $hook = [];
        foreach ($this->changes() as $change) {
            $hook[$change->transactionId] = $change->balanceAfter;
        }
        $notified = [];
        foreach ($this->fired['sirsoft-ecommerce.mileage.after_expire'] ?? [] as $args) {
            $notified[$args[4]->id] = $args[3];
        }
        foreach ($rows as $row) {
            $this->assertSame((float) $row->balance_after, $hook[$row->id], '장부 훅 잔액 = 원장 행 잔액');
            $this->assertSame((float) $row->balance_after, $notified[$row->id], '소멸 알림 훅 잔액 = 원장 행 잔액');
        }

        $cached = fn (int $userId, string $currency) => (float) MileageBalance::query()
            ->where('user_id', $userId)->where('currency', $currency)->value('available');
        $this->assertSame(5000.0, $cached($user->id, 'KRW'));
        $this->assertSame(50.0, $cached($user->id, 'USD'));
        $this->assertSame(0.0, $cached($only->id, 'KRW'));
    }

    /**
     * 기준 시각을 앞당겨 소멸시키면(묶음이 아직 잔액 합계에 들어 있는 상태) 행마다 그 묶음만큼 순서대로 줄어든 잔액이 남는다.
     *
     * @scenario path=expire
     *
     * @effects mileage_expire_balance_after_equals_spendable_balance
     *
     * @return void 반환값 없음
     */
    public function test_expire_balance_after_steps_down_per_lot_when_cutoff_is_ahead(): void
    {
        $user = User::factory()->create();
        $this->seedLot($user->id, 5000, null);
        $first = $this->seedLot($user->id, 300, now()->addDays(3));
        $second = $this->seedLot($user->id, 200, now()->addDays(5));
        $service = app(UserMileageService::class);

        $this->assertSame(2, $service->expireLots(now()->addDays(10)));

        $rows = MileageTransaction::query()
            ->where('type', MileageTransactionTypeEnum::EXPIRED->value)
            ->get()
            ->keyBy('source_transaction_id');
        $this->assertSame(5200.0, (float) $rows[$first->id]->balance_after);
        $this->assertSame(5000.0, (float) $rows[$second->id]->balance_after);
        $this->assertSame([5200.0, 5000.0], array_map(fn (MileageBalanceChange $c) => $c->balanceAfter, $this->changes()));
        $this->assertSame(5000.0, (float) MileageBalance::query()->where('user_id', $user->id)->where('currency', 'KRW')->value('available'));
    }

    /**
     * 롤백된 거래는 장부 훅을 내지 않는다(커밋 뒤 발화).
     *
     * @scenario path=rollback
     *
     * @effects mileage_balance_change_not_fired_on_rollback
     *
     * @return void 반환값 없음
     */
    public function test_rolled_back_transaction_fires_nothing(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id, 'currency' => 'KRW']);

        try {
            DB::transaction(function () use ($user, $order) {
                app(UserMileageService::class)->restoreForCancel($user->id, $order->id, 701, 100, 'KRW');
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame([], $this->changes());
    }
}
