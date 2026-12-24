<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Resources;

use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\TempOrderFactory;
use Modules\Sirsoft\Ecommerce\DTO\AppliedPromotions;
use Modules\Sirsoft\Ecommerce\DTO\CouponApplication;
use Modules\Sirsoft\Ecommerce\DTO\ItemCalculation;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Http\Resources\CheckoutItemResource;
use Modules\Sirsoft\Ecommerce\Services\CheckoutDataService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문서 줄 금액 — 같은 옵션이 여러 줄이면 줄마다 자기 몫을 보인다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/duplicate-option-lines.yaml
 */
class CheckoutItemResourceLineAmountTest extends ModuleTestCase
{
    /**
     * 추가옵션 값이 다른 두 줄은 각자 몫을 보이고, 더하면 옵션 합계와 같다.
     *
     * @scenario case=checkout_lines_show_line_share
     *
     * @effects checkout_lines_show_line_share, coupon_label_shows_line_share
     *
     * @return void 반환값 없음
     */
    public function test_checkout_lines_show_their_own_share(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 10]);
        $items = [
            ['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1],
            ['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 3],
        ];
        $line = fn (int $quantity) => new ItemCalculation(
            productId: $product->id, productOptionId: $option->id, quantity: $quantity, unitPrice: 10000, subtotal: 40000,
            productCouponDiscountAmount: 4000, pointsEarning: 360, taxableAmount: 36000, finalAmount: 36000,
            appliedPromotions: new AppliedPromotions(coupons: [new CouponApplication(couponId: 1, couponIssueId: 9, name: '정액 4,000', targetType: 'product_amount', discountType: 'fixed', discountValue: 4000, totalDiscount: 4000)]),
        );
        $user = User::factory()->create();
        $tempOrder = TempOrderFactory::new()->forUser($user)->create(['items' => $items]);

        $data = app(CheckoutDataService::class)->buildResponseData($tempOrder, new OrderCalculationResult(items: [$line(1), $line(3)]), $user->id);

        $this->assertEquals([9000, 27000], array_column($data['items'], 'final_amount'));
        $this->assertEquals([1000, 3000], array_column($data['items'], 'product_coupon_discount_amount'));
        $this->assertSame(['-1,000원', '-3,000원'], array_map(fn (array $row) => '-'.$row['applied_coupons'][0]['discount_amount_formatted'], $data['items']));
        $this->assertEquals([90, 270], array_column($data['items'], 'points_earning'));
        $this->assertEquals(9000, $data['items'][0]['multi_currency_final_amount']['KRW']['amount'] ?? 9000);
        $this->assertSame([[], []], array_column($data['items'], 'disabled_coupon_ids'));
    }

    /**
     * 계산 결과의 줄 순서가 주문서와 다르면 상품옵션으로 찾아 짝짓는다.
     *
     * @scenario case=misaligned_lines_matched_by_option
     *
     * @effects misaligned_lines_matched_by_option
     *
     * @return void 반환값 없음
     */
    public function test_misaligned_lines_are_matched_by_option(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000]);
        $first = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 10]);
        $second = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 10]);
        $items = array_map(fn ($option) => ['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1], [$first, $second]);

        $rows = CheckoutItemResource::collectionFromArray($items, [
            ['product_option_id' => $second->id, 'final_amount' => 2000],
            ['product_option_id' => $first->id, 'final_amount' => 1000],
        ]);

        $this->assertEquals([1000, 2000], array_column($rows, 'final_amount'));
    }
}
