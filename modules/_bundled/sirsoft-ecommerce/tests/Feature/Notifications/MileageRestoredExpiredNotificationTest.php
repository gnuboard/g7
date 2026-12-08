<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Notifications;

use App\Extension\HookManager;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Listeners\EcommerceNotificationDataListener;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 마일리지 복원·소멸 고객 알림 테스트 (1.4.2)
 *
 * 알림 정의 `mileage_restored`·`mileage_expired` 가 각각 `mileage.after_restore`·`mileage.after_expire` 를 구독하고, 채널·기본 활성값이
 * 적립 알림(mileage_earned)과 같으며, 알림 데이터에 금액·잔액·복원 사유가 실린다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/mileage-balance-change-hook.yaml
 */
class MileageRestoredExpiredNotificationTest extends ModuleTestCase
{
    /**
     * 정의 두 개가 적립 알림과 같은 채널·기본 활성값으로 선언되고, 복원·소멸 훅 인자로 알림 데이터가 만들어진다.
     *
     * @scenario path=notification_dispatch
     *
     * @effects mileage_restored_and_expired_notifications_delivered
     *
     * @return void 반환값 없음
     */
    public function test_definitions_and_notification_data(): void
    {
        $definitions = collect(app(Module::class)->getNotificationDefinitions())->keyBy('type');
        $earned = $definitions['mileage_earned'];

        foreach (['mileage_restored' => 'sirsoft-ecommerce.mileage.after_restore', 'mileage_expired' => 'sirsoft-ecommerce.mileage.after_expire'] as $type => $hook) {
            $definition = $definitions[$type] ?? null;
            $this->assertNotNull($definition, $type.' 정의');
            $this->assertSame([$hook], $definition['hooks']);
            $this->assertSame($earned['channels'], $definition['channels'], '채널은 적립 알림과 같다');
            $this->assertSame(
                array_column($earned['templates'], 'is_active', 'channel'),
                array_column($definition['templates'], 'is_active', 'channel'),
                '기본 활성값은 적립 알림과 같다'
            );
        }

        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id, 'currency' => 'KRW']);
        $restoreArgs = null;
        $capture = function (...$args) use (&$restoreArgs) {
            $restoreArgs = $args;
        };
        HookManager::addAction('sirsoft-ecommerce.mileage.after_restore', $capture);
        try {
            app(UserMileageService::class)->restoreForCancel($user->id, $order->id, 901, 1500, 'KRW');
        } finally {
            HookManager::removeAction('sirsoft-ecommerce.mileage.after_restore', $capture);
        }

        $restored = app(EcommerceNotificationDataListener::class)->extractData(
            ['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []],
            'mileage_restored',
            $restoreArgs,
        );
        $this->assertSame('1,500', $restored['data']['amount']);
        $this->assertSame('1,500', $restored['data']['balance']);
        $this->assertSame(__('sirsoft-ecommerce::messages.mileage.notification.restore_reason.cancel'), $restored['data']['reason_label']);
        $this->assertSame((int) $user->id, $restored['context']['trigger_user_id']);

        $lot = MileageTransaction::create([
            'user_id' => $user->id, 'currency' => 'KRW', 'type' => MileageTransactionTypeEnum::PURCHASE_EARN->value,
            'amount' => 300, 'remaining_amount' => 300, 'balance_after' => 1800, 'expires_at' => now()->subDay(),
        ]);
        $expireArgs = null;
        $capture = function (...$args) use (&$expireArgs) {
            $expireArgs = $args;
        };
        HookManager::addAction('sirsoft-ecommerce.mileage.after_expire', $capture);
        try {
            app(UserMileageService::class)->expireLots(now());
        } finally {
            HookManager::removeAction('sirsoft-ecommerce.mileage.after_expire', $capture);
        }

        $expired = app(EcommerceNotificationDataListener::class)->extractData(
            ['notifiable' => null, 'notifiables' => null, 'data' => [], 'context' => []],
            'mileage_expired',
            $expireArgs,
        );
        $this->assertSame('300', $expired['data']['amount']);
        $this->assertArrayNotHasKey('memo', $expired['data']);
        $this->assertSame((int) $user->id, $expired['context']['trigger_user_id']);
        $this->assertNotNull($lot->fresh()->expired_at);
    }
}
