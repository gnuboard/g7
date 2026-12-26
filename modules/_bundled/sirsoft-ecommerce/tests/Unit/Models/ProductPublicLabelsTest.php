<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Models;

use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 사용자 화면 뱃지의 단일 판정 `Product::publicLabels()`
 *
 * @scenario-manifest tests/scenarios/product-label-fixes.yaml
 */
class ProductPublicLabelsTest extends ModuleTestCase
{
    /**
     * 꺼진 라벨·만료·예정은 빠지고 라벨 순서대로 나온다
     *
     * @scenario case=public_labels_rule
     *
     * @effects public_labels_single_rule
     *
     * @return void 반환값 없음
     */
    public function test_only_active_and_current_labels_in_label_order(): void
    {
        $product = Product::factory()->onSale()->create();
        $today = ProductLabelAssignment::siteToday();
        $yesterday = date('Y-m-d', strtotime($today.' -1 day'));
        $tomorrow = date('Y-m-d', strtotime($today.' +1 day'));

        $second = $this->assign($product, '둘째', 2);
        $first = $this->assign($product, '첫째', 1, ['start_date' => $today, 'end_date' => $today]);
        $this->assign($product, '꺼짐', 0, [], false);
        $this->assign($product, '만료', 0, ['end_date' => $yesterday]);
        $this->assign($product, '예정', 0, ['start_date' => $tomorrow]);

        $labels = $product->fresh()->load('activeLabelAssignments.label')->publicLabels();

        $this->assertSame([
            ['slug' => $first->slug, 'name' => '첫째', 'color' => '#123456'],
            ['slug' => $second->slug, 'name' => '둘째', 'color' => '#123456'],
        ], $labels);
    }

    /**
     * 라벨을 만들어 상품에 붙인다
     *
     * @param  Product  $product  상품
     * @param  string  $name  한국어 이름
     * @param  int  $sort  라벨 순서
     * @param  array<string, string>  $period  기간
     * @param  bool  $active  사용 여부
     * @return ProductLabel 만든 라벨
     */
    private function assign(Product $product, string $name, int $sort, array $period = [], bool $active = true): ProductLabel
    {
        $label = ProductLabel::create([
            'name' => ['ko' => $name, 'en' => $name],
            'color' => '#123456',
            'slug' => 'pl-'.substr(md5($name), 0, 8),
            'is_active' => $active,
            'sort_order' => $sort,
        ]);
        $product->labelAssignments()->create(['label_id' => $label->id] + $period);

        return $label;
    }
}
