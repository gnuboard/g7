<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 기획전 쿠폰 구역의 쿠폰 연결 모델
 */
class ExhibitionCoupon extends Model
{
    protected $table = 'ecommerce_exhibition_coupons';

    protected $fillable = [
        'exhibition_id',
        'exhibition_section_id',
        'coupon_id',
        'sort_order',
    ];

    protected $casts = [
        'exhibition_id' => 'integer',
        'exhibition_section_id' => 'integer',
        'coupon_id' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * 연결된 쿠폰 관계
     *
     * @return BelongsTo 쿠폰
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }
}
