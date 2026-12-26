<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Mileage;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Mileage\Concerns\BuildsMileagePolicyFixtures;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use ReflectionMethod;

/**
 * 「적립하지 않을 결제수단」 정책
 */
class NoEarnPaymentMethodsTest extends ModuleTestCase
{
    use BuildsMileagePolicyFixtures;

    /**
     * 회원이 50,000원을 무통장으로 주문합니다.
     *
     * @param  array<string, mixed>  $extra  주문 요청에 더할 값
     * @return array{0: Order, 1: array} 만든 주문, 주문서 응답
     */
    private function dbankOrder(array $extra = []): array
    {
        $user = $this->createUser();
        $cart = $this->cartFor($user, 50000);
        $this->actingAs($user, 'sanctum')->postJson('/api/modules/sirsoft-ecommerce/checkout', ['item_ids' => [$cart->id]])->assertStatus(201);
        $checkout = $this->actingAs($user, 'sanctum')->getJson('/api/modules/sirsoft-ecommerce/checkout')->assertOk()->json('data');
        $this->actingAs($user, 'sanctum')->postJson('/api/modules/sirsoft-ecommerce/user/orders', array_merge($this->memberOrderPayload(50000), $extra))->assertStatus(201);

        return [Order::query()->where('user_id', $user->id)->firstOrFail(), $checkout];
    }

    /**
     * 비워 두면 종전대로 적립하고, 고른 수단이 목록에 있으면 적립이 0 이며 주문 스냅샷에 근거가 남는다. 다른 수단은 적립한다.
     *
     * @scenario case=order
     *
     * @effects empty_list_earns_as_before, excluded_method_earns_nothing, other_method_earns, checkout_response_carries_excluded_methods
     *
     * @return void 반환값 없음
     */
    public function test_excluded_method_earns_nothing(): void
    {
        $this->writeMileageSettings();
        [$order, $checkout] = $this->dbankOrder();
        $this->assertSame(5000.0, (float) $order->total_earned_points_amount);
        $this->assertSame([], $checkout['no_earn_payment_methods']);

        $this->writeMileageSettings(['no_earn_payment_methods' => ['dbank']]);
        [$order, $checkout] = $this->dbankOrder();
        $this->assertSame(0.0, (float) $order->total_earned_points_amount);
        $this->assertSame(['dbank'], $checkout['no_earn_payment_methods']);
        $this->assertSame('dbank', $order->mileage_policy_snapshot['earn_policy']['payment_method']);
        $this->assertSame(['dbank'], $order->mileage_policy_snapshot['earn_policy']['no_earn_payment_methods']);

        $this->writeMileageSettings(['no_earn_payment_methods' => ['card']]);
        $this->assertSame(5000.0, (float) $this->dbankOrder()[0]->total_earned_points_amount);
    }

    /**
     * 구매자가 고른 수단 id 그대로 견준다 — 같은 코어 수단을 쓰는 다른 간편결제는 빠지지 않는다.
     *
     * @scenario case=exact_id
     *
     * @effects excluded_method_compared_by_exact_id
     *
     * @return void 반환값 없음
     */
    public function test_method_is_compared_by_exact_id(): void
    {
        $this->assertTrue(UserMileageService::isEarnExcludedMethod('demo_easypay', ['demo_easypay']));
        $this->assertFalse(UserMileageService::isEarnExcludedMethod('card', ['demo_easypay']));
        $this->assertFalse(UserMileageService::isEarnExcludedMethod(null, ['card']));
    }

    /**
     * 플러그인 수단은 주문 요청에 코어 수단으로 바뀌어 오므로, 함께 온 고른 수단 id 로 판정한다. 짝이 맞지 않는 id 는 믿지 않는다.
     *
     * @scenario case=plugin_method
     *
     * @effects plugin_method_judged_by_selected_id, mismatched_selected_id_ignored
     *
     * @return void 반환값 없음
     */
    public function test_plugin_method_is_judged_by_selected_id(): void
    {
        $append = fn (array $methods): array => [...$methods, [
            'id' => 'demo_easypay', 'name' => ['ko' => '데모페이'], 'source' => ['identifier' => 'sirsoft-demo', 'type' => 'plugin'],
            'defaults' => ['is_active' => true, 'core_payment_method' => 'dbank'],
        ]];
        HookManager::addFilter('sirsoft-ecommerce.settings.filter_available_payment_methods', $append, 90);

        try {
            $this->writeMileageSettings(['no_earn_payment_methods' => ['demo_easypay']]);
            $order = $this->dbankOrder(['payment_method_id' => 'demo_easypay'])[0];
            $this->assertSame(0.0, (float) $order->total_earned_points_amount);
            $this->assertSame('demo_easypay', $order->mileage_policy_snapshot['earn_policy']['payment_method']);
            $this->assertSame(5000.0, (float) $this->dbankOrder(['payment_method_id' => 'dbank'])[0]->total_earned_points_amount);

            $this->writeMileageSettings(['no_earn_payment_methods' => ['dbank']]);
            $this->assertSame(0.0, (float) $this->dbankOrder(['payment_method_id' => 'card'])[0]->total_earned_points_amount);
        } finally {
            HookManager::removeFilter('sirsoft-ecommerce.settings.filter_available_payment_methods', $append);
        }
    }

    /**
     * 부분취소 같은 재계산은 지금 설정이 아니라 주문 스냅샷을 따른다.
     *
     * @scenario case=recalculation
     *
     * @effects recalculation_uses_order_snapshot
     *
     * @return void 반환값 없음
     */
    public function test_recalculation_follows_snapshot(): void
    {
        $method = new ReflectionMethod(OrderCalculationService::class, 'calculatePointsEarning');
        $earn = fn (array $policy): int => (int) $method->invoke(
            app(OrderCalculationService::class),
            [['product_option_id' => 1, 'product_option' => (object) ['mileage_value' => null, 'mileage_type' => null], 'quantity' => 1]],
            [1 => ['discounted_subtotal' => 10000, 'order_discount_share' => 0]],
            ['points_by_option' => [], 'actual_points' => 0],
            new CalculationInput(mileagePolicySnapshot: ['rule' => ['earn_rounding_unit' => '1', 'earn_rounding_method' => 'floor'], 'used_points' => 0, 'earn_policy' => $policy], paymentMethod: 'dbank'),
        )[1];

        $this->writeMileageSettings(['no_earn_payment_methods' => []]);
        $this->assertSame(0, $earn(['payment_method' => 'dbank', 'no_earn_payment_methods' => ['dbank']]));

        $this->writeMileageSettings(['no_earn_payment_methods' => ['dbank']]);
        $this->assertSame(1000, $earn(['payment_method' => 'dbank', 'no_earn_payment_methods' => []]));
        $this->assertSame(1000, $earn([]), '1.4.3 이전 주문(키 없음)은 종전대로');
    }

    /**
     * 주문서에서 결제수단을 바꿔 다시 계산하면 제외된 수단은 적립 예정이 0, 다른 수단은 원래 값이다.
     *
     * @scenario case=recalculate_on_change
     *
     * @effects checkout_recalculates_earning_per_method
     *
     * @return void 반환값 없음
     */
    public function test_checkout_update_recalculates_for_selected_method(): void
    {
        $this->writeMileageSettings(['no_earn_payment_methods' => ['dbank']]);
        $user = $this->createUser();
        $cart = $this->cartFor($user, 50000);
        $url = '/api/modules/sirsoft-ecommerce/checkout';
        $this->actingAs($user, 'sanctum')->postJson($url, ['item_ids' => [$cart->id]])->assertStatus(201);
        $earning = fn (array $body): int => (int) $this->actingAs($user, 'sanctum')->putJson($url, $body)->assertOk()->json('data.calculation.summary.points_earning');

        $this->assertSame(5000, $earning([]));
        $this->assertSame(0, $earning(['payment_method' => 'dbank']));
        $this->assertSame(5000, $earning(['payment_method' => 'card']));
        $this->assertSame(0, $earning(['payment_method' => 'dbank', 'use_points' => 0]));
        // 1.5.0: 고른 수단은 임시주문에 보관하고 다시 연 주문서(show)도 그 수단으로 계산한다
        $this->assertSame(0, (int) $this->actingAs($user, 'sanctum')->getJson($url)->json('data.calculation.summary.points_earning'));
        $this->assertSame(5000, $earning(['payment_method' => 'card']));
        $this->assertSame(5000, (int) $this->actingAs($user, 'sanctum')->getJson($url)->json('data.calculation.summary.points_earning'));
    }

    /**
     * 결제 통화에서 고를 수 없는 수단이 요청에 남아 있으면(통화를 바꾼 뒤) 그 수단으로 적립 예정을 계산하지 않는다 —
     * 화면은 고를 수 있는 첫 수단을 보이므로, 남은 수단이 적립 제외 수단이면 적립 예정이 엉뚱하게 0 이 된다.
     *
     * @scenario case=recalculate_on_change
     *
     * @effects method_not_allowed_in_currency_ignored_for_earning
     *
     * @return void 반환값 없음
     */
    public function test_method_not_allowed_in_currency_is_ignored(): void
    {
        $this->writeMileageSettings(['no_earn_payment_methods' => ['dbank']]);
        $user = $this->createUser();
        $cart = $this->cartFor($user, 50000);
        $url = '/api/modules/sirsoft-ecommerce/checkout';
        $this->actingAs($user, 'sanctum')->postJson($url, ['item_ids' => [$cart->id]])->assertStatus(201);
        $earning = fn (array $body): int => (int) $this->actingAs($user, 'sanctum')->putJson($url, $body)->assertOk()->json('data.calculation.summary.points_earning');

        $this->assertSame(0, $earning(['payment_method' => 'dbank']));

        $hook = 'sirsoft-ecommerce.checkout.filter_payment_methods_for_currency';
        $dropDbank = fn (array $ids): array => array_values(array_diff($ids, ['dbank']));
        HookManager::addFilter($hook, $dropDbank, 20);
        try {
            $this->assertSame(5000, $earning(['payment_method' => 'dbank']), '통화에서 고를 수 없는 수단으로 적립 예정을 계산했다');
        } finally {
            HookManager::removeFilter($hook, $dropDbank);
        }
    }

    /**
     * 제외된 수단으로 낸 주문은 구매확정 뒤 적립을 실행해도 거래가 생기지 않는다.
     *
     * @scenario case=order
     *
     * @effects excluded_order_grants_no_mileage
     *
     * @return void 반환값 없음
     */
    public function test_excluded_order_grants_no_mileage(): void
    {
        $grant = function (array $excluded): array {
            $this->writeMileageSettings(['no_earn_payment_methods' => $excluded]);
            $order = $this->dbankOrder()[0];
            $result = app(UserMileageService::class)->earnForOrderOption($order, $order->options()->firstOrFail(), MileageTransactionTypeEnum::PURCHASE_EARN);

            return [$result !== null, MileageTransaction::where('user_id', $order->user_id)->where('type', 'purchase_earn')->count()];
        };

        $this->assertSame([false, 0], $grant(['dbank']));
        $this->assertSame([true, 1], $grant([]));
    }
}
