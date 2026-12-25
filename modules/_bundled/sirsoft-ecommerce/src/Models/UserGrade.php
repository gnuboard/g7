<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 회원별 현재 등급 모델
 *
 * 행이 없으면 가입 등급이다(S43) — 업데이트·가입 때 행을 미리 만들지 않는다.
 * 승인 대기는 회원당 1건(`pending_*`, S32).
 */
class UserGrade extends Model
{
    protected $table = 'ecommerce_user_grades';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'grade_id',
        'assigned_at',
        'last_promoted_at',
        'locked',
        'locked_until',
        'pending_grade_id',
        'pending_direction',
        'pending_since',
        'pending_rejected_at',
        'pending_metrics',
        'metrics',
        'evaluated_at',
        'demotion_notified_for',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'grade_id' => 'integer',
        'assigned_at' => 'datetime',
        'last_promoted_at' => 'datetime',
        'locked' => 'boolean',
        'locked_until' => 'date',
        'pending_grade_id' => 'integer',
        'pending_since' => 'datetime',
        'pending_rejected_at' => 'datetime',
        'pending_metrics' => 'array',
        'metrics' => 'array',
        'evaluated_at' => 'datetime',
        'demotion_notified_for' => 'date',
    ];

    /**
     * 회원 관계
     *
     * @return BelongsTo 회원
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * 현재 등급 관계
     *
     * @return BelongsTo 등급
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(MemberGrade::class, 'grade_id');
    }

    /**
     * 대기 대상 등급 관계
     *
     * @return BelongsTo 등급
     */
    public function pendingGrade(): BelongsTo
    {
        return $this->belongsTo(MemberGrade::class, 'pending_grade_id');
    }

    /**
     * 지금 고정 중인지 판정합니다(끝나는 날이 비었거나 오늘 이후).
     *
     * @return bool 고정 중이면 true
     */
    public function isLockedNow(): bool
    {
        if (! $this->locked) {
            return false;
        }

        return $this->locked_until === null || $this->locked_until->endOfDay()->isFuture();
    }
}
