<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Concerns;

use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;

/**
 * 라벨과 라벨이 붙은 상품을 만드는 시험 도우미
 */
trait LabelsProducts
{
    /**
     * 라벨을 만든다
     *
     * @param  string  $slug  주소 이름
     * @param  int  $sort  라벨 순서
     * @param  bool  $active  사용 여부
     * @return ProductLabel 만든 라벨
     */
    protected function makeLabel(string $slug, int $sort = 1, bool $active = true): ProductLabel
    {
        return ProductLabel::create([
            'name' => ['ko' => $slug.' 라벨', 'en' => $slug.' label'],
            'slug' => $slug,
            'color' => '#123456',
            'is_active' => $active,
            'sort_order' => $sort,
        ]);
    }

    /**
     * 상품에 라벨을 붙인다
     *
     * @param  Product  $product  상품
     * @param  ProductLabel  $label  라벨
     * @param  int|null  $from  시작일(오늘 기준 일수, null 이면 없음)
     * @param  int|null  $to  종료일(오늘 기준 일수, null 이면 없음)
     * @return Product 같은 상품
     */
    protected function attachLabel(Product $product, ProductLabel $label, ?int $from = null, ?int $to = null): Product
    {
        $product->labelAssignments()->create([
            'label_id' => $label->id,
            'start_date' => $from === null ? null : $this->siteDay($from),
            'end_date' => $to === null ? null : $this->siteDay($to),
        ]);

        return $product;
    }

    /**
     * 오늘(사이트 표준시)에서 며칠 떨어진 날짜
     *
     * @param  int  $days  일수
     * @return string 날짜 문자열 (Y-m-d)
     */
    protected function siteDay(int $days): string
    {
        return date('Y-m-d', strtotime(ProductLabelAssignment::siteToday()." {$days} days"));
    }
}
