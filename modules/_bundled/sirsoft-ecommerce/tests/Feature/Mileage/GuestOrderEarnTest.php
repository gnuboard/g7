<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Mileage;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 비회원 주문은 적립 대상이 아니다 — 적립 발행(`UserMileageService`)은 `user_id` 가 없으면 건너뛰므로, 주문서의 「적립 예정」과
 * 주문·주문상품의 적립 예정액도 0 이어야 한다. 0 이 아니면 비회원 주문서·완료 화면·관리자 주문 상세가 받지 못할 적립금을 보여 준다.
 */
class GuestOrderEarnTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 적립금 사용(기본 1%)을 켠다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * 같은 장바구니를 회원은 적립 예정 1%, 비회원은 0 으로 계산하고, 비회원 주문의 적립 예정액은 생성·부분취소 재계산 뒤에도 0 이다.
     *
     * @scenario case=guest_order_has_no_earn
     *
     * @effects guest_order_has_no_earn
     *
     * @return void 반환값 없음
     */
    public function test_guest_order_has_no_expected_earn(): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 50000);
        [, $a] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
        [, $b] = $this->scenarioProduct(15000, 'taxable', 0, $policy);
        $member = $this->scenarioMember();

        $memberEarn = (int) $this->scenarioCalc($this->scenarioInput([[$a, 2], [$b, 1]], $member->id))->summary->pointsEarning;
        $guestEarn = (int) $this->scenarioCalc($this->scenarioInput([[$a, 2], [$b, 1]]))->summary->pointsEarning;
        $this->assertSame(550, $memberEarn, '회원: 55,000 × 1%');
        $this->assertSame(0, $guestEarn, '비회원 주문서 적립 예정');

        $order = $this->placeScenarioOrder($this->scenarioInput([[$a, 2], [$b, 1]]));
        $this->assertNull($order->user_id);
        $this->assertSame(0, (int) $order->total_earned_points_amount, '비회원 주문 적립 예정액');
        $this->assertSame([0, 0], $order->options->map(fn ($o) => (int) $o->subtotal_earned_points_amount)->values()->all(), '비회원 주문상품 적립 예정액');

        $row = $order->options->firstWhere('product_option_id', $a->id);
        $this->cancelScenarioLines($order, [['order_option_id' => $row->id, 'cancel_quantity' => 1]]);
        $order = $order->fresh(['options']);
        $this->assertSame(0, (int) $order->total_earned_points_amount, '부분취소 재계산 뒤 비회원 주문 적립 예정액');
        $this->assertSame(0, (int) $order->options->sum(fn ($o) => (int) $o->subtotal_earned_points_amount), '부분취소 재계산 뒤 주문상품 적립 예정액');
    }
}
