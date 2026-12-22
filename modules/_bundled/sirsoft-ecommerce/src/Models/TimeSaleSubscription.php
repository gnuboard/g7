<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 타임세일 시작 알림 신청 모델 (회원만, 세일이 예정일 때만 신청)
 */
class TimeSaleSubscription extends Model
{
    protected $table = 'ecommerce_time_sale_subscriptions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'time_sale_id',
        'user_id',
        'notified_at',
        'created_at',
    ];

    protected $casts = [
        'time_sale_id' => 'integer',
        'user_id' => 'integer',
        'notified_at' => 'datetime',
    ];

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
     * 회원 관계
     *
     * @return BelongsTo 회원
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
