<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Mileage;

use App\Models\User;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Resources\GuestOrderResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\OrderListResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\OrderResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\UserOrderListResource;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문 합계 적립을 클레임 뒤 실제 기준으로 센다 (교환품 적립과 같은 기준)
 *
 * 관리자 주문 B 결제정보 「적립예정 포인트 470P」 는 줄 목표액 합(반품완료 135 + 교환 원 행 200 + 확정 135)이었고, 실제 적립은
 * 335P 였다(교환품 줄은 원 행 적립으로 대체, 반품 줄 적립 없음). 구매확정이 끝난 주문에도 「예정」 이라고 했다.
 * 주문 응답에 「적립 완료」(구매 적립 거래 합)와 「남은 적립 예정」(상품 줄 남은 몫 합 — 주문상품 응답의
 * `remaining_earn_points_amount` 와 같은 판정)을 싣는다. 저장 목표액(`total_earned_points_amount`)은 그대로 둔다.
 */
class OrderEarnPointsSummaryTest extends ModuleTestCase
{
    private User $member;

    private Order $order;

    /**
     * 마일리지를 켜고 회원 주문을 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        app(EcommerceSettingsService::class)->setSetting('mileage.enabled', true);
        $this->member = User::factory()->create();
        $this->order = Order::factory()->create([
            'user_id' => $this->member->id,
            'currency' => 'KRW',
            'total_earned_points_amount' => 470,
        ]);
    }

    /**
     * 주문 상품 줄을 만듭니다.
     *
     * @param  array  $attributes  덮어쓸 속성
     * @return OrderOption 만든 줄
     */
    private function row(array $attributes): OrderOption
    {
        return OrderOption::factory()->forOrder($this->order)->create(array_merge(['quantity' => 1], $attributes));
    }

    /**
     * 그 줄에 구매 적립 거래를 남깁니다.
     *
     * @param  OrderOption  $row  적립된 줄
     * @param  int  $amount  적립액
     * @return void 반환값 없음
     */
    private function earned(OrderOption $row, int $amount): void
    {
        MileageTransaction::create([
            'user_id' => $this->member->id,
            'currency' => 'KRW',
            'type' => MileageTransactionTypeEnum::PURCHASE_EARN->value,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'balance_after' => $amount,
            'order_id' => $this->order->id,
            'order_option_id' => $row->id,
        ]);
    }

    /**
     * 네 주문 응답(관리자 상세·관리자 목록·회원 목록·비회원 상세)을 만듭니다.
     *
     * @return array<string, array> 응답 이름 → 배열
     */
    private function responses(): array
    {
        $order = $this->order->fresh();
        $request = Request::create('/');

        return [
            'order' => (new OrderResource($order))->toArray($request),
            'admin_list' => (new OrderListResource($order))->toArray($request),
            'user_list' => (new UserOrderListResource($order))->toArray($request),
            'guest' => (new GuestOrderResource($order))->toArray($request),
        ];
    }

    /**
     * 주문 B 사례 — 확정 135 적립 · 반품완료 135 · 교환 원 행 200 적립 · 교환품 줄(원 행 적립으로 대체) → 완료 335 · 예정 0.
     *
     *
     * @scenario case=after_claims_confirmed
     *
     * @effects order_earn_summary_counts_actual_after_claims
     *
     * @return void 반환값 없음
     */
    public function test_confirmed_order_after_claims_reports_actual_earned_and_no_expected(): void
    {
        $confirmed = $this->row(['option_status' => OrderStatusEnum::CONFIRMED, 'subtotal_earned_points_amount' => 135]);
        $this->earned($confirmed, 135);
        $this->row(['option_status' => OrderStatusEnum::RETURNED, 'subtotal_earned_points_amount' => 135]);
        $exchangedSource = $this->row(['option_status' => OrderStatusEnum::EXCHANGED, 'subtotal_earned_points_amount' => 200]);
        $this->earned($exchangedSource, 200);
        $this->row([
            'option_status' => OrderStatusEnum::CONFIRMED,
            'subtotal_earned_points_amount' => 200,
            'source_type' => OrderOptionSourceTypeEnum::EXCHANGE,
            'source_option_id' => $exchangedSource->id,
        ]);

        foreach ($this->responses() as $name => $array) {
            $this->assertSame(335.0, (float) $array['earned_points_done_amount'], "{$name}: 적립 완료는 실제 적립 거래 합");
            $this->assertSame(0.0, (float) $array['earned_points_remaining_amount'], "{$name}: 확정이 끝났으면 남은 예정 없음");
            $this->assertSame('335P', $array['earned_points_done_amount_formatted'], $name);
            $this->assertSame(470.0, (float) $array['total_earned_points_amount'], "{$name}: 저장 목표액은 그대로");
        }
    }

    /**
     * 아직 확정 전인 주문은 남은 예정이 줄 목표액 합이고 완료는 0 이다. 취소된 줄은 예정에서 빠진다.
     *
     *
     * @scenario case=before_confirm
     *
     * @effects order_earn_summary_counts_actual_after_claims
     *
     * @return void 반환값 없음
     */
    public function test_unconfirmed_order_reports_remaining_expected_excluding_cancelled(): void
    {
        $this->row(['option_status' => OrderStatusEnum::SHIPPING, 'subtotal_earned_points_amount' => 135]);
        $this->row(['option_status' => OrderStatusEnum::DELIVERED, 'subtotal_earned_points_amount' => 200]);
        $this->row(['option_status' => OrderStatusEnum::CANCELLED, 'subtotal_earned_points_amount' => 135]);

        $array = $this->responses()['order'];

        $this->assertSame(0.0, (float) $array['earned_points_done_amount']);
        $this->assertSame(335.0, (float) $array['earned_points_remaining_amount']);
        $this->assertSame('335P', $array['earned_points_remaining_amount_formatted']);
    }
}
