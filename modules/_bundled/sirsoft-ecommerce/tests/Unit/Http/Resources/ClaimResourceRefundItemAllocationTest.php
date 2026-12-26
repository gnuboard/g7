<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Http\Resources;

use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Resources\ClaimResource;
use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\HasMultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\OrderRefundOption;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 환불 신청서 상품 줄 「환불 예정」 = 실제 환불 몫 안분
 *
 * 회원 클레임 상세의 상품 줄 「환불 예정 18,085원」 은 그 상품의 결제 몫(저장값)이었고, 같은 화면 요약 「환불 −15,500원」 은
 * 취소로 빠지는 주문 쿠폰을 회수한 실제 환불이었다 — 두 수가 말이 맞지 않았다. 상품 줄은 실제 환불(현금 + 마일리지 −
 * 배송비 환불)을 저장된 줄 몫 비율로 나눠 보이고, 끝수는 마지막 줄이 받아 줄 합계 + 배송비 환불 = 요약이 되게 한다.
 * 저장값(정산 근거)은 바꾸지 않는다.
 */
class ClaimResourceRefundItemAllocationTest extends ModuleTestCase
{
    /**
     * 통화 설정 캐시를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        HasMultiCurrencyPrices::clearCurrencySettingsCache();
    }

    /**
     * 상품 줄 몫과 환불 합계로 환불 신청서를 만들고 응답의 상품 줄 환불액을 돌려줍니다.
     *
     * @param  array<int, float>  $lineShares  상품 줄 저장 몫
     * @param  float  $cash  현금 환불
     * @param  float  $points  마일리지 환불
     * @param  float  $shipping  배송비 환불
     * @return array{items: array<int, float>, total: float} 상품 줄 환불액 · 요약 합계
     */
    private function allocate(array $lineShares, float $cash, float $points = 0, float $shipping = 0): array
    {
        $refund = OrderRefund::make([
            'refund_number' => 'RF-Q8',
            'refund_status' => RefundStatusEnum::REQUESTED,
            'refund_amount' => $cash,
            'refund_points_amount' => $points,
            'refund_shipping_amount' => $shipping,
            'currency_code' => 'KRW',
        ]);
        $refund->setRelation('refundOptions', collect(array_map(
            fn (float $share, int $i) => OrderRefundOption::make(['quantity' => 1, 'refund_amount' => $share, 'order_option_id' => 900 + $i]),
            $lineShares,
            array_keys($lineShares),
        )));

        $request = Request::create('/');
        $array = (new ClaimResource($refund))->withReasonLabels([])->toArray($request);
        // `items` 는 상품 줄 리소스 묶음이다 — 응답 직렬화와 같게 줄마다 리소스를 해석해 읽는다(모델 원값을 읽지 않게).
        $items = collect($array['items'])->map(fn ($r) => (float) $r->toArray($request)['refund_amount'])->values()->all();

        return ['items' => $items, 'total' => (float) $array['refund_total']];
    }

    /**
     * 쿠폰 회수로 실제 환불이 줄 몫보다 적으면 상품 줄은 실제 환불이고 합계가 요약과 같다 (Q8 실측 사례).
     *
     * @scenario case=coupon_recovery_single
     *
     * @effects claim_item_refund_allocated_to_actual_refund
     *
     * @return void 반환값 없음
     */
    public function test_single_line_shows_actual_refund_not_payment_share(): void
    {
        $result = $this->allocate([18085], 15500);

        $this->assertSame([15500.0], $result['items']);
        $this->assertSame(15500.0, $result['total']);
    }

    /**
     * 여러 줄은 저장 몫 비율로 나누고 끝수는 마지막 줄이 받아 합계가 정확히 맞는다.
     *
     * @scenario case=multiple_lines
     *
     * @effects claim_item_refund_allocated_to_actual_refund
     *
     * @return void 반환값 없음
     */
    public function test_multiple_lines_split_proportionally_and_sum_matches(): void
    {
        $result = $this->allocate([63360, 38720], 100000);

        $this->assertSame(100000.0, array_sum($result['items']));
        $this->assertSame(62069.0, $result['items'][0]); // 100000 × 63360/102080 = 62068.97… → 원 단위 반올림
        $this->assertSame(37931.0, $result['items'][1]);  // 끝수는 마지막 줄 — 100000 − 62069
    }

    /**
     * 마일리지 환불은 포함하고 배송비 환불은 빼서 나눈다 — 상품 줄 + 배송비 줄 = 요약.
     *
     * @scenario case=points_and_shipping
     *
     * @effects claim_item_refund_allocated_to_actual_refund
     *
     * @return void 반환값 없음
     */
    public function test_points_included_and_shipping_excluded(): void
    {
        $result = $this->allocate([10000, 10000], 18000, 2000, 3000);

        $this->assertSame(17000.0, array_sum($result['items']));
        $this->assertSame(20000.0, $result['total']);
        $this->assertSame([8500.0, 8500.0], $result['items']);
    }
}
