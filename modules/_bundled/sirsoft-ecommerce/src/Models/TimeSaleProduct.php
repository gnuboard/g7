<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 타임세일 상품 모델 — 줄 할인 방식(null = 세일 방식)과 세일가·정율·정액 값, 최대 할인액, 한정 수량.
 */
class TimeSaleProduct extends Model
{
    protected $table = 'ecommerce_time_sale_products';

    protected $fillable = [
        'time_sale_id',
        'product_id',
        'discount_type',
        'sale_price',
        'discount_rate',
        'discount_amount',
        'max_discount_amount',
        'quota',
        'sort_order',
    ];

    protected $casts = [
        'time_sale_id' => 'integer',
        'product_id' => 'integer',
        'sale_price' => 'decimal:2',
        'discount_rate' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'max_discount_amount' => 'decimal:2',
        'quota' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * 이 줄에 실제로 쓰는 할인 방식 — 줄 방식이 없으면 세일 방식을 따른다.
     *
     * @param  string|null  $saleType  세일 방식 (price·rate·fixed)
     * @return string|null 줄 방식
     */
    public function effectiveDiscountType(?string $saleType): ?string
    {
        return $this->discount_type !== null && $this->discount_type !== '' ? $this->discount_type : $saleType;
    }

    /**
     * 타임세일 관계
     *
     * @return BelongsTo 타임세일
     */
    public function timeSale(): BelongsTo
    {
        return $this->belongsTo(TimeSale::class, 'time_sale_id');
    }

    /**
     * 상품 관계
     *
     * @return BelongsTo 상품
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
