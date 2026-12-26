<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\GuestOrderAuthService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsClaimFlowOrders;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 원 주문 연결(S14·S15·S23) — 회원 주문 상세·비회원 주문 조회 API 의 personal_payments[], 주문 취소가 연결 개인결제를 건드리지 않음
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentOrderLinkTest extends ModuleTestCase
{
    use BuildsClaimFlowOrders;
    use BuildsPersonalPayments;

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
     * 회원 주문 상세 API(주문 번호 조회)가 그 주문에 연결된 개인결제 요약을 싣는다 — 관리 메모는 없다 (S23)
     *
     * @scenario order_link=member_order_detail
     *
     * @effects order_detail_lists_linked_personal_payments
     *
     * @return void 반환값 없음
     */
    public function test_member_order_detail_lists_personal_payments(): void
    {
        $member = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $member->id]);
        [$payment] = $this->makePersonalPayment(['recipient_type' => 'member', 'user_uuid' => $member->uuid, 'order_number' => $order->order_number, 'admin_memo' => '비밀 메모']);
        $this->makePersonalPayment(['title' => '[pp930] 다른 건']);

        $response = $this->actingAs($member)->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number)->assertOk();

        $rows = $response->json('data.personal_payments');
        $this->assertSame([$payment->payment_number], array_column($rows, 'payment_number'));
        $this->assertArrayNotHasKey('admin_memo', $rows[0]);
        $this->assertStringNotContainsString('비밀 메모', (string) $response->getContent());
    }

    /**
     * 비회원 주문 조회 API(조회 토큰)도 연결된 개인결제 요약을 싣는다 (S23)
     *
     * @scenario order_link=guest_order_lookup
     *
     * @effects order_detail_lists_linked_personal_payments
     *
     * @return void 반환값 없음
     */
    public function test_guest_order_lookup_lists_personal_payments(): void
    {
        $order = Order::factory()->create(['user_id' => null, 'guest_lookup_password_hash' => Hash::make('guest12'), 'is_first_order' => false]);
        [$payment] = $this->makePersonalPayment(['order_number' => $order->order_number]);
        $token = app(GuestOrderAuthService::class)->issueForOrder($order)['token'];

        $this->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number)->assertNotFound();
        $response = $this->getJson('/api/modules/sirsoft-ecommerce/user/orders/'.$order->order_number, ['X-Guest-Order-Token' => $token])->assertOk();

        $this->assertSame([$payment->payment_number], array_column($response->json('data.personal_payments'), 'payment_number'));
    }

    /**
     * 원 주문을 취소해도 연결된 개인결제의 상태·금액·연결은 그대로다 (S15)
     *
     * @scenario order_link=order_cancelled
     *
     * @effects order_cancel_leaves_personal_payment_untouched
     *
     * @return void 반환값 없음
     */
    public function test_order_cancel_does_not_touch_personal_payment(): void
    {
        $order = $this->paidClaimOrder(29000, 1);
        [$pending] = $this->makePersonalPayment(['order_number' => $order->order_number]);
        [$paid] = $this->makePersonalPayment(['order_number' => $order->order_number]);
        $paid->forceFill(['status' => PersonalPaymentStatusEnum::PAID, 'paid_amount' => 5000, 'paid_at' => now()])->save();
        $before = [$pending->fresh()->only(['status', 'amount', 'order_id', 'updated_at']), $paid->fresh()->only(['status', 'amount', 'paid_amount', 'order_id', 'updated_at'])];

        app(OrderCancellationService::class)->cancelOrder(order: $order->fresh(['options', 'payment', 'shippings']), cancelPg: false);

        $this->assertNotSame($order->getOriginal('order_status'), $order->fresh()->order_status, '주문은 취소 상태로 바뀌어야 한다(픽스처 확인)');
        $this->assertEquals($before[0], $pending->fresh()->only(['status', 'amount', 'order_id', 'updated_at']));
        $this->assertEquals($before[1], $paid->fresh()->only(['status', 'amount', 'paid_amount', 'order_id', 'updated_at']));
    }
}
