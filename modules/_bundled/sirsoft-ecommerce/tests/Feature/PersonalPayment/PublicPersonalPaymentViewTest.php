<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 결제 링크 화면 데이터(S13) — 원 주문 번호 미노출(주문 연결 건)·취소/만료 상태 표시·요청 제한 429
 *
 * 시나리오 매니페스트: `tests/scenarios/personal-payment-checkout.yaml`
 */
class PublicPersonalPaymentViewTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const PUBLIC = '/api/modules/sirsoft-ecommerce/personal-payments/';

    /**
     * 설정을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
    }

    /**
     * 원 주문을 연결한 건이어도 링크 화면 응답에 원 주문 번호·주문 ID 가 실리지 않는다 (S13)
     *
     * @scenario view=order_linked
     *
     * @effects public_view_hides_order_number
     *
     * @return void 반환값 없음
     */
    public function test_linked_order_number_is_not_exposed(): void
    {
        $order = Order::factory()->create();
        [$payment, $token] = $this->makePersonalPayment(['order_number' => $order->order_number]);
        $this->assertSame($order->id, $payment->order_id, '주문이 연결된 픽스처여야 한다');

        $response = $this->getJson(self::PUBLIC.$token)->assertOk();
        $body = (string) $response->getContent();

        $this->assertStringNotContainsString((string) $order->order_number, $body);
        $this->assertArrayNotHasKey('order_number', $response->json('data'));
        $this->assertArrayNotHasKey('order_id', $response->json('data'));
        $this->assertArrayNotHasKey('order', $response->json('data'));
    }

    /**
     * 취소·만료 건은 상태와 라벨을 싣고 결제할 수 없다(결제수단·계좌 비움) (S13)
     *
     * @scenario view=cancelled|expired
     *
     * @effects public_view_shows_closed_status
     *
     * @return void 반환값 없음
     */
    public function test_cancelled_and_expired_status(): void
    {
        [$cancelled, $tokenA] = $this->makePersonalPayment();
        $cancelled->forceFill(['status' => PersonalPaymentStatusEnum::CANCELLED, 'cancelled_at' => now()])->save();
        [$expired, $tokenB] = $this->makePersonalPayment();
        $expired->forceFill(['status' => PersonalPaymentStatusEnum::EXPIRED, 'expired_at_marked' => now()])->save();

        $a = $this->getJson(self::PUBLIC.$tokenA)->assertOk();
        $this->assertSame('cancelled', $a->json('data.status'));
        $this->assertSame(PersonalPaymentStatusEnum::CANCELLED->label(), $a->json('data.status_label'));
        $this->assertFalse($a->json('data.can_pay'));
        $this->assertFalse($a->json('data.is_expired'));
        $this->assertSame([], $a->json('data.payment_methods'));
        $this->assertSame([], $a->json('data.bank_accounts'));

        $b = $this->getJson(self::PUBLIC.$tokenB)->assertOk();
        $this->assertSame('expired', $b->json('data.status'));
        $this->assertTrue($b->json('data.is_expired'));
        $this->assertFalse($b->json('data.can_pay'));
    }

    /**
     * 요청 제한 — 같은 곳에서 1분에 30번까지, 31번째는 429 (C 공개 API throttle:30,1)
     *
     * @scenario view=throttled
     *
     * @effects public_view_throttled
     *
     * @return void 반환값 없음
     */
    public function test_throttle_429_on_31st_request(): void
    {
        [, $token] = $this->makePersonalPayment();

        for ($i = 1; $i <= 30; $i++) {
            $this->getJson(self::PUBLIC.$token)->assertOk();
        }

        $this->getJson(self::PUBLIC.$token)->assertStatus(429);
    }
}
