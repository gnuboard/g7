<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 할인 사용 원장 모델 (월 한도·한정 수량·1인 한도의 금전 판정 근거, S13)
 */
class DiscountUsage extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_RELEASED = 'released';

    protected $table = 'ecommerce_discount_usages';

    protected $fillable = [
        'kind',
        'rule_type',
        'rule_id',
        'product_id',
        'user_id',
        'guest_key',
        'order_id',
        'order_option_id',
        'quantity',
        'amount',
        'period_key',
        'status',
    ];

    protected $casts = [
        'rule_id' => 'integer',
        'product_id' => 'integer',
        'user_id' => 'integer',
        'order_id' => 'integer',
        'order_option_id' => 'integer',
        'quantity' => 'integer',
        'amount' => 'decimal:2',
    ];
}
