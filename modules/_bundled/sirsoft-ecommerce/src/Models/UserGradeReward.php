<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 등급 혜택 지급 기록 모델
 *
 * `(user_id, reward_key)` 유니크로 같은 주기 두 번 지급·승급 축하 반복 지급을 막는다(D22).
 */
class UserGradeReward extends Model
{
    protected $table = 'ecommerce_user_grade_rewards';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'grade_id',
        'reward_type',
        'reward_key',
        'ref_id',
        'created_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'grade_id' => 'integer',
        'ref_id' => 'integer',
    ];
}
