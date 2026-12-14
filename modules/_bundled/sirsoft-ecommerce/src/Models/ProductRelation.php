<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 상품 관련상품 수동 지정 모델
 *
 * 기준 상품(`product_id`)에 관리자가 직접 고른 관련상품(`related_product_id`)과 진열 순서, 「서로 연결」 여부를 둔다.
 * 「서로 연결」로 상대 상품에 자동으로 붙은 줄도 `is_mutual = true` 로 남아, 체크를 풀면 그 줄만 지운다.
 */
class ProductRelation extends Model
{
    protected $table = 'ecommerce_product_relations';

    protected $fillable = [
        'product_id',
        'related_product_id',
        'sort_order',
        'is_mutual',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'related_product_id' => 'integer',
        'sort_order' => 'integer',
        'is_mutual' => 'boolean',
    ];

    /**
     * 기준 상품 관계
     *
     * @return BelongsTo 기준 상품
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * 관련상품으로 지정한 상품 관계
     *
     * @return BelongsTo 관련상품
     */
    public function relatedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'related_product_id');
    }
}
