<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Resources;

use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Http\Resources\CheckoutItemResource;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문상품 판매가 할인 칸(타임세일·기획전·등급·합)과 영세 금액이 횡단 표면에 닿는다.
 *
 * - 주문서 상품 줄 응답(BaseOrderItemResource 공통 포맷)에 판매가 할인 칸이 실린다
 * - 주문상품 활동 로그 필드에 판매가 할인 칸·영세 금액이 들어 있어 전/후가 기록된다
 */
class OrderItemSaleDiscountFieldsTest extends ModuleTestCase
{
    /**
     * 주문서 상품 줄 응답이 계산 결과의 판매가 할인 칸을 싣는다.
     *
     * @scenario case=checkout_item_has_sale_discount_fields
     *
     * @effects checkout_item_has_sale_discount_fields
     *
     * @return void 반환값 없음
     */
    public function test_checkout_item_carries_sale_discount_fields(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 10, 'is_default' => true]);
        $items = [['cart_id' => 1, 'product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1]];
        $calculation = [[
            'product_option_id' => $option->id,
            'unit_price' => 10000,
            'timesale_discount_amount' => 1000,
            'exhibition_discount_amount' => 500,
            'grade_discount_amount' => 300,
            'sale_discount_amount' => 1800,
            'final_amount' => 8200,
            'sale_discounts' => [
                ['kind' => 'grade', 'rule_name' => ['ko' => '우대 할인'], 'grade_name' => ['ko' => '골드'], 'amount' => 300],
            ],
        ]];

        $row = CheckoutItemResource::collectionFromArray($items, $calculation)[0];

        $this->assertSame(1000, (int) $row['timesale_discount_amount']);
        $this->assertSame(500, (int) $row['exhibition_discount_amount']);
        $this->assertSame(300, (int) $row['grade_discount_amount']);
        $this->assertSame(1800, (int) $row['sale_discount_amount']);
        $this->assertArrayHasKey('sale_discount_formatted', $row);
        $line = $row['sale_discounts'][0];
        $this->assertSame(['grade', '우대 할인', '골드'], [$line['kind'], $line['label'], $line['grade_label']], '어느 할인인지 이름으로 싣는다');
        $this->assertSame(300, (int) $line['amount']);
        $this->assertStringContainsString('300', $line['amount_formatted']);
    }

    /**
     * 주문상품 활동 로그 필드에 판매가 할인 4칸과 영세 금액이 금액 형식으로 있다.
     *
     * @scenario case=order_option_activity_fields_have_sale_discounts
     *
     * @effects order_option_activity_fields_have_sale_discounts
     *
     * @return void 반환값 없음
     */
    public function test_order_option_activity_log_fields_include_sale_discounts(): void
    {
        foreach (['timesale_discount_amount', 'exhibition_discount_amount', 'grade_discount_amount', 'sale_discount_amount', 'subtotal_zero_rated_amount'] as $field) {
            $this->assertArrayHasKey($field, OrderOption::$activityLogFields, $field);
            $this->assertSame('currency', OrderOption::$activityLogFields[$field]['type'], $field);
            $this->assertNotSame(
                OrderOption::$activityLogFields[$field]['label_key'],
                __(OrderOption::$activityLogFields[$field]['label_key']),
                $field.' 라벨 문구',
            );
        }
    }
}
