<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Listeners\FirstPurchaseCouponListener;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\OptionStockAdjustment;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 결제 완료(D1·S16) — 완료해도 재고 조정·쿠폰 발급·주문·마일리지 장부 행 수가 그대로이고(부록 A-2), 첫 구매 쿠폰 리스너가 듣는 훅이 발화하지 않는다
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PersonalPaymentApproveTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const PUBLIC = '/api/modules/sirsoft-ecommerce/personal-payments/';

    /**
     * 설정·PG 승인 흉내를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
        HookManager::addFilter('sirsoft-ecommerce.personal_payment.approve', fn (array $d, $p, PersonalPaymentTransaction $t, array $c) => array_merge($d, [
            'handled' => true, 'success' => true, 'status' => 'paid', 'transaction_id' => $c['paymentKey'] ?? 'TX', 'paid_amount' => (int) $t->pg_amount,
        ]));
    }

    /**
     * 부록 A-2 의 행 수를 셉니다.
     *
     * @return array<string, int> 테이블별 행 수
     */
    private function sideEffectCounts(): array
    {
        return [
            'mileage_transactions' => MileageTransaction::query()->count(),
            'coupon_issues' => CouponIssue::query()->count(),
            'orders' => Order::query()->count(),
            'option_stock_adjustments' => OptionStockAdjustment::query()->count(),
        ];
    }

    /**
     * 카드 승인·무통장 입금 확인으로 결제를 완료해도 부록 A-2 테이블 행 수 변화가 0 이고, 첫 구매 쿠폰 리스너가 듣는 주문 훅은 0회다 (D1)
     *
     * @scenario approve=paid|dbank_confirm
     *
     * @effects approve_completes_without_order_side_effects
     *
     * @return void 반환값 없음
     */
    public function test_completion_leaves_order_ledgers_untouched(): void
    {
        $listened = array_keys(FirstPurchaseCouponListener::getSubscribedHooks());
        $this->assertNotEmpty($listened);
        $fired = [];
        foreach ($listened as $hook) {
            HookManager::addAction($hook, function () use ($hook, &$fired) {
                $fired[] = $hook;
            });
        }
        $completed = 0;
        HookManager::addAction('sirsoft-ecommerce.personal_payment.after_payment_complete', function () use (&$completed) {
            $completed++;
        });
        $before = $this->sideEffectCounts();

        [$card, $cardToken] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$cardToken.'/pay', ['payment_method' => 'card', 'expected_amount' => 5000])->assertOk();
        $this->assertSame(PersonalPaymentStatusEnum::PAID, app(PersonalPaymentCheckoutService::class)->approve($card->fresh(), ['paymentKey' => 'TX-CARD'])->status);

        [$dbank, $dbankToken] = $this->makePersonalPayment();
        $this->postJson(self::PUBLIC.$dbankToken.'/pay', ['payment_method' => 'dbank', 'expected_amount' => 5000])->assertOk();
        $this->actingAs($this->personalPaymentAdmin())->postJson('/api/modules/sirsoft-ecommerce/admin/personal-payments/'.$dbank->payment_number.'/confirm-deposit', ['amount' => 5000])->assertOk();
        $this->assertSame(PersonalPaymentStatusEnum::PAID, $dbank->fresh()->status);

        $this->assertSame(2, $completed, '개인결제 완료 훅은 건마다 1회');
        $this->assertSame($before, $this->sideEffectCounts(), '부록 A-2 테이블 행 수가 바뀌었다');
        $this->assertSame([], $fired, '첫 구매 쿠폰 리스너가 듣는 주문 훅이 발화했다');
    }
}
