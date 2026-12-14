<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 분류 안 상품 수동 정렬 모델
 *
 * 분류 화면 「기본순」에서 맨 앞에 세울 상품과 순서를 분류마다 둔다. 지정하지 않은 상품은 최신순으로 뒤를 잇는다.
 */
class CategoryProductOrder extends Model
{
    protected $table = 'ecommerce_category_product_orders';

    protected $fillable = [
        'category_id',
        'product_id',
        'sort_order',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'product_id' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * 순서를 정한 분류 관계
     *
     * @return BelongsTo 분류
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * 앞에 세울 상품 관계
     *
     * @return BelongsTo 상품
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
