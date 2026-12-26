<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Console;

use App\Helpers\TimezoneHelper;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 쿠폰 오적용 점검 명령 — 의심 사유 3종만 찾고 주문을 바꾸지 않는다.
 */
class AuditCouponApplicationsCommandTest extends ModuleTestCase
{
    /**
     * 상품 전용 쿠폰을 만듭니다.
     *
     * @param  int[]  $productIds  적용 상품
     * @return Coupon 쿠폰
     */
    private function productOnlyCoupon(array $productIds): Coupon
    {
        $coupon = Coupon::create([
            'name' => ['ko' => '전용 쿠폰', 'en' => 'Product coupon'],
            'target_type' => CouponTargetType::PRODUCT_AMOUNT,
            'target_scope' => CouponTargetScope::PRODUCTS,
            'discount_type' => CouponDiscountType::RATE,
            'discount_value' => 90,
            'min_order_amount' => 0,
            'is_combinable' => true,
        ]);
        $coupon->products()->attach(array_fill_keys($productIds, ['type' => 'include']));

        return $coupon;
    }

    /**
     * 옵션 하나를 가진 상품을 만듭니다.
     *
     * @return ProductOption 상품옵션
     */
    private function option(): ProductOption
    {
        return ProductOptionFactory::new()->forProduct(ProductFactory::new()->create())->create();
    }

    /**
     * 쿠폰 적용 기록이 있는 주문을 만듭니다.
     *
     * @param  string  $number  주문번호
     * @param  ProductOption  $option  주문한 옵션
     * @param  array<int, array<string, mixed>>  $applications  적용 기록 (빠진 칸은 정상 상품 쿠폰 값)
     * @param  array<string, mixed>  $attributes  주문 덮어쓰기
     * @return Order 주문
     */
    private function orderWith(string $number, ProductOption $option, array $applications, array $attributes = []): Order
    {
        $order = OrderFactory::new()->create($attributes + [
            'order_number' => $number,
            'promotions_applied_snapshot' => ['product_promotions' => ['coupons' => array_map(fn (array $row) => $row + [
                'coupon_id' => 0,
                'coupon_issue_id' => 1,
                'name' => '쿠폰',
                'target_type' => 'product_amount',
                'target_scope' => 'all',
                'total_discount' => 1000,
                'applied_items' => [['product_option_id' => $option->id, 'discount_amount' => 1000]],
            ], $applications)]],
        ]);
        OrderOptionFactory::new()->forOrder($order)->create(['product_id' => $option->product_id, 'product_option_id' => $option->id]);

        return $order;
    }

    /**
     * 점검 명령을 JSON 으로 실행합니다.
     *
     * @param  array<string, mixed>  $options  명령 옵션
     * @return array{scanned: int, orders: int, items: array<int, array<string, mixed>>} 결과
     */
    private function audit(array $options = []): array
    {
        $this->assertSame(0, Artisan::call('sirsoft-ecommerce:audit-coupon-applications', $options + ['--json' => true]));

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * 종류 불일치·적용 상품 불일치·중복 적용만 찾고 정상 주문과 자동 적용 쿠폰은 찾지 않는다. 쓰기는 없다.
     *
     * @scenario case=audit_coupon_applications
     *
     * @effects audit_reports_only_suspicious_coupon_applications
     *
     * @return void 반환값 없음
     */
    public function test_reports_three_reasons_without_writing(): void
    {
        $target = $this->option();
        $other = $this->option();
        $coupon = $this->productOnlyCoupon([$target->product_id]);
        $deleted = $this->productOnlyCoupon([$target->product_id]);
        $deleted->delete();
        $scoped = ['coupon_id' => $coupon->id, 'target_scope' => 'products'];

        $this->orderWith('AUD-TYPE', $other, [['target_type' => 'shipping_fee']]);
        $this->orderWith('AUD-SCOPE', $other, [$scoped]);
        $this->orderWith('AUD-TRASHED', $other, [['coupon_id' => $deleted->id] + $scoped]);
        $this->orderWith('AUD-DUP', $target, [$scoped, $scoped]);
        $this->orderWith('AUD-OK', $target, [$scoped, ['coupon_issue_id' => 2] + $scoped]);
        $this->orderWith('AUD-AUTO', $other, [['auto_applied' => true] + $scoped]);
        $this->orderWith('AUD-NONE', $target, []);

        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $result = $this->audit();

        $this->assertSame([], $writes);
        $this->assertSame([
            ['AUD-TYPE', 'target_type'],
            ['AUD-SCOPE', 'target_scope'],
            ['AUD-TRASHED', 'target_scope'],
            ['AUD-DUP', 'duplicate'],
        ], array_map(fn (array $row) => [$row['order_number'], $row['reason']], $result['items']));
        $this->assertSame(4, $result['orders']);
        $this->assertSame(7, $result['scanned']);
    }

    /**
     * 화면 출력에는 주문자 정보가 없고 사유가 문구로 나온다.
     *
     * @scenario case=audit_coupon_applications_output
     *
     * @effects audit_output_has_no_personal_data
     *
     * @return void 반환값 없음
     */
    public function test_output_has_no_personal_data(): void
    {
        $order = $this->orderWith('AUD-TYPE', $this->option(), [['target_type' => 'shipping_fee', 'name' => '배송비 쿠폰']]);
        $order->addresses()->create([
            'address_type' => 'shipping', 'orderer_name' => '홍길동점검', 'orderer_phone' => '010-9876-5432', 'orderer_email' => 'audit-person@example.com',
            'recipient_name' => '홍길동점검', 'recipient_phone' => '010-9876-5432', 'zipcode' => '06236', 'address' => '서울', 'address_detail' => '1',
        ]);

        $this->assertSame(0, Artisan::call('sirsoft-ecommerce:audit-coupon-applications'));
        $output = Artisan::output();

        $this->assertStringContainsString('AUD-TYPE', $output);
        $this->assertStringContainsString('배송비 쿠폰', $output);
        $this->assertStringContainsString('종류 불일치', $output);
        foreach (['홍길동점검', '010-9876-5432', 'audit-person'] as $personal) {
            $this->assertStringNotContainsString($personal, $output);
        }
    }

    /**
     * 기간은 사이트 시간대 날짜로 자르고 끝 날짜를 포함한다. 잘못된 날짜는 실패로 끝난다.
     *
     * @scenario case=audit_coupon_applications_period
     *
     * @effects audit_period_uses_site_days
     *
     * @return void 반환값 없음
     */
    public function test_period_and_invalid_date(): void
    {
        $option = $this->option();
        $bad = [['target_type' => 'order_amount']];
        $noon = fn (string $day) => TimezoneHelper::fromSiteDateStartOfDay($day)->copy()->addHours(23);
        $this->orderWith('AUD-0301', $option, $bad, ['ordered_at' => $noon('2026-03-01')]);
        $this->orderWith('AUD-0302', $option, $bad, ['ordered_at' => $noon('2026-03-02')]);
        $this->orderWith('AUD-0303', $option, $bad, ['ordered_at' => $noon('2026-03-03')]);

        $this->assertSame(['AUD-0302'], array_column($this->audit(['--from' => '2026-03-02', '--to' => '2026-03-02'])['items'], 'order_number'));
        $this->assertSame(['AUD-0302', 'AUD-0303'], array_column($this->audit(['--from' => '2026-03-02'])['items'], 'order_number'));
        $this->assertSame(1, Artisan::call('sirsoft-ecommerce:audit-coupon-applications', ['--from' => '2026-02-30']));
        $this->assertSame(1, Artisan::call('sirsoft-ecommerce:audit-coupon-applications', ['--to' => '어제']));
    }
}
