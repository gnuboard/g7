<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 복합 주문 경계 — 판매가 할인(타임세일 20%) 줄과 일반 줄을 섞었을 때 무료배송 기준·주문쿠폰 최소금액이 「판매가 할인·상품쿠폰 뒤 합계」
 * 로 −1·정확·+1 에서 갈리는지 확인한다.
 *
 * 자동 적용 상품쿠폰의 최소금액은 설계상 판매가 할인 전 전체 소계로 판정한다(아래 두 번째 시험).
 *
 * 줄 구성: 타임세일 상품 10,000 × 2(할인 뒤 16,000) + 일반 상품 x × 1. x 로 할인 뒤 합계를 경계에 맞춘다.
 */
class MixedKindBoundaryTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 등급·통화·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * 무료배송(50,000) × 주문쿠폰 최소금액(30,000) 경계.
     *
     * @return array<string, array{0: int, 1: string}> 이름 → [할인 뒤 합계, 판정 대상]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach ([49999, 50000, 50001] as $total) {
            $cases["shipping|{$total}"] = [$total, 'shipping'];
        }
        foreach ([29999, 30000, 30001] as $total) {
            $cases["order_coupon|{$total}"] = [$total, 'order_coupon'];
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * 할인 뒤 합계가 경계 −1·정확·+1 일 때 배송비·주문쿠폰이 기대대로 갈린다(판정 금액에 판매가 할인 전 금액을 쓰면 −1 에서 틀린다).
     *
     * @scenario case=mixed_kind_boundary_after_sale_discount
     *
     * @effects mixed_kind_boundary_after_sale_discount
     *
     * @param  int  $total  판매가 할인 뒤 합계
     * @param  string  $what  판정 대상
     * @return void 반환값 없음
     */
    public function test_boundary_uses_amount_after_sale_discount(int $total, string $what): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::CONDITIONAL_FREE, 3000, 50000);
        [$saleProduct, $saleOption] = $this->scenarioProduct(10000, 'taxable', 0, $policy);
        TimeSaleProduct::create(['time_sale_id' => TimeSale::create(['name' => ['ko' => '세일', 'en' => 'Sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'is_visible' => true])->id, 'product_id' => $saleProduct->id, 'discount_rate' => 20]);
        [, $plainOption] = $this->scenarioProduct($total - 16000, 'taxable', 0, $policy);
        $member = $this->scenarioMember();
        $coupons = [];
        if ($what === 'order_coupon') {
            $coupons['order'] = $this->scenarioCoupon($member, CouponTargetType::ORDER_AMOUNT, 'fixed', 5000, ['min_order_amount' => 30000])->id;
        }

        $result = $this->scenarioCalc($this->scenarioInput([[$saleOption, 2], [$plainOption, 1]], $member->id, $coupons));
        $s = $result->summary;
        $this->assertSame(4000, (int) $s->saleDiscount, '타임세일 20% × 20,000');
        if ($what === 'shipping') {
            $this->assertSame($total >= 50000 ? 0 : 3000, (int) $s->totalShipping, "할인 뒤 {$total} 배송비");
        } else {
            $this->assertSame($total >= 30000 ? 5000 : 0, (int) $s->orderCouponDiscount, "할인 뒤 {$total} 주문쿠폰");
            $this->assertSame($total >= 30000 ? 0 : 1, count($result->validationErrors ?? []) > 0 ? 1 : 0, '미달이면 최소금액 오류');
        }
    }

    /**
     * 자동 적용 상품쿠폰(주문 단위, 최소 30,000)의 최소금액은 **전체 소계(판매가 할인 전)** 로 판정한다 — 설계
     * (`autoCouponBase()`·`validateCoupon()` 「주문 단위 상품 쿠폰의 최소 주문금액은 전체 소계 기준」). 소계 29,998 은 미달,
     * 30,000 은 충족 — 둘 다 할인 뒤(23,998·24,000)는 30,000 미만이므로 할인 뒤 기준이었다면 둘 다 붙지 않는다.
     *
     * @scenario case=mixed_kind_auto_coupon_min_after_sale
     *
     * @effects mixed_kind_boundary_after_sale_discount
     *
     * @return void 반환값 없음
     */
    public function test_auto_product_coupon_min_amount_is_judged_after_sale_discount(): void
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        $member = $this->scenarioMember();
        $applied = [];
        foreach (['below' => 14999, 'exact' => 15000] as $label => $price) {
            [$product, $option] = $this->scenarioProduct($price, 'taxable', 0, $policy);
            TimeSaleProduct::create(['time_sale_id' => TimeSale::create(['name' => ['ko' => '세일', 'en' => 'Sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'is_visible' => true])->id, 'product_id' => $product->id, 'discount_rate' => 20]);
            $coupon = $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'fixed', 1000, ['issue_method' => CouponIssueMethod::AUTO_APPLY, 'target_scope' => CouponTargetScope::PRODUCTS, 'min_order_amount' => 30000]);
            $coupon->products()->attach($product->id, ['type' => 'include']);
            $summary = $this->scenarioCalc($this->scenarioInput([[$option, 2]], $member->id))->summary;
            $applied[$label] = (int) $summary->productCouponDiscount;
        }

        $this->assertSame(['below' => 0, 'exact' => 2000], $applied, '소계 29,998 은 미달, 30,000 은 충족(판매가 할인 전 기준)');
    }
}
