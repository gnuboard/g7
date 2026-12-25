<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations\ReportItemScopedOrderCoupons;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Psr\Log\AbstractLogger;

/**
 * 특정 상품으로 저장된 주문금액·배송비 쿠폰은 업데이트 기록에 알리기만 하고 값은 바꾸지 않는다.
 */
class ReportItemScopedOrderCouponsTest extends ModuleTestCase
{
    /**
     * 종류와 적용 범위만 다른 쿠폰을 만듭니다.
     *
     * @param  CouponTargetType  $type  쿠폰 종류
     * @param  CouponTargetScope  $scope  적용 범위
     * @return Coupon 쿠폰
     */
    private function coupon(CouponTargetType $type, CouponTargetScope $scope): Coupon
    {
        return Coupon::create([
            'name' => ['ko' => '시험 쿠폰', 'en' => 'Test coupon'],
            'discount_type' => CouponDiscountType::FIXED->value,
            'discount_value' => 1000,
            'min_order_amount' => 0,
            'issue_status' => CouponIssueStatus::ISSUING->value,
            'target_type' => $type->value,
            'target_scope' => $scope->value,
        ]);
    }

    /**
     * 해당 쿠폰의 번호만 기록하고 쿠폰은 그대로 둔다.
     *
     * @scenario step=report_item_scoped_order_coupons
     *
     * @effects upgrade_reports_item_scoped_order_coupons_without_change
     *
     * @return void 반환값 없음
     */
    public function test_reports_without_changing_values(): void
    {
        DB::table('ecommerce_promotion_coupons')->update(['target_scope' => 'all']);
        $order = $this->coupon(CouponTargetType::ORDER_AMOUNT, CouponTargetScope::PRODUCTS);
        $shipping = $this->coupon(CouponTargetType::SHIPPING_FEE, CouponTargetScope::CATEGORIES);
        $this->coupon(CouponTargetType::PRODUCT_AMOUNT, CouponTargetScope::PRODUCTS);
        $this->coupon(CouponTargetType::ORDER_AMOUNT, CouponTargetScope::ALL);

        $logger = new class extends AbstractLogger
        {
            /** @var list<string> */
            public array $lines = [];

            /**
             * 업데이트 기록 한 줄을 모은다.
             *
             * @param  mixed  $level  기록 수준
             * @param  string|\Stringable  $message  메시지
             * @param  array  $context  덧붙인 값
             * @return void 없음
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = $level.' '.$message;
            }
        };
        Log::shouldReceive('channel')->with('extension-upgrade')->andReturn($logger);
        $context = new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade');

        require_once __DIR__.'/../../../upgrades/data/1.5.0/migrations/07_ReportItemScopedOrderCoupons.php';
        (new ReportItemScopedOrderCoupons)->run($context);

        $this->assertCount(1, $logger->lines);
        $this->assertStringContainsString('쿠폰 2건', $logger->lines[0]);
        $this->assertStringContainsString("번호: {$order->id}, {$shipping->id})", $logger->lines[0]);
        $this->assertSame(CouponTargetScope::PRODUCTS, $order->fresh()->target_scope);
        $this->assertSame(CouponTargetScope::CATEGORIES, $shipping->fresh()->target_scope);
    }
}
