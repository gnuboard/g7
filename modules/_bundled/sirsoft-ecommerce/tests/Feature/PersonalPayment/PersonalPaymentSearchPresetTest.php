<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 목록 검색 조건 저장(D9 ①) — 같은 화면 같은 이름 422·다른 화면 같은 이름 허용·화면별 목록 분리
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class PersonalPaymentSearchPresetTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const URL = '/api/modules/sirsoft-ecommerce/admin/presets';

    /**
     * 같은 화면에서 같은 이름은 422, 다른 화면(주문 목록)에서는 같은 이름을 쓸 수 있다 (D9 ①)
     *
     * @scenario preset=duplicate_same_screen|same_name_other_screen
     *
     * @effects personal_payment_preset_name_unique_per_screen
     *
     * @return void 반환값 없음
     */
    public function test_duplicate_name_is_per_screen(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.personal-payments.read', 'sirsoft-ecommerce.orders.read']);
        $this->actingAs($admin);
        $body = fn (string $screen) => ['name' => '[pp930] 결제 대기', 'target_screen' => $screen, 'conditions' => ['status' => ['pending']]];

        $this->postJson(self::URL, $body('personal_payments'))->assertStatus(201);
        $this->postJson(self::URL, $body('personal_payments'))->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson(self::URL, $body('orders'))->assertStatus(201);
    }

    /**
     * 화면별 목록 — 주문 목록 프리셋 목록에 개인결제 프리셋이 섞이지 않고, 그 반대도 같다 (D9 ①)
     *
     * @scenario preset=list_isolated_by_screen
     *
     * @effects personal_payment_presets_not_mixed_with_orders
     *
     * @return void 반환값 없음
     */
    public function test_lists_are_isolated_by_screen(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.personal-payments.read', 'sirsoft-ecommerce.orders.read']);
        $this->actingAs($admin);
        $this->postJson(self::URL, ['name' => '[pp930] 개인결제 프리셋', 'target_screen' => 'personal_payments', 'conditions' => ['status' => ['paid']]])->assertStatus(201);
        $this->postJson(self::URL, ['name' => '[pp930] 주문 프리셋', 'target_screen' => 'orders', 'conditions' => ['status' => ['paid']]])->assertStatus(201);

        $orders = array_column($this->getJson(self::URL.'?target_screen=orders')->assertOk()->json('data'), 'name');
        $personal = array_column($this->getJson(self::URL.'?target_screen=personal_payments')->assertOk()->json('data'), 'name');

        $this->assertSame(['[pp930] 주문 프리셋'], $orders);
        $this->assertSame(['[pp930] 개인결제 프리셋'], $personal);
    }
}
