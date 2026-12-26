<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;

/**
 * 마일리지 거래(원장) 모델
 *
 * 잔액 SSoT = SUM(remaining_amount WHERE remaining_amount > 0 AND 미만료).
 * 거래 행은 불변(ChangeDetector 미사용 — $activityLogFields 불요).
 *
 * @property int|null $user_id 회원 ID (회원 완전 삭제 시 NULL — 거래 기록은 보존, E3)
 */
class MileageTransaction extends Model
{
    protected $table = 'ecommerce_mileage_transactions';

    protected $fillable = [
        'user_id',
        'currency',
        'type',
        'amount',
        'remaining_amount',
        'balance_after',
        'order_id',
        'order_option_id',
        'order_cancel_id',
        'claim_payment_id',
        'personal_payment_id',
        'personal_payment_refund_id',
        'order_refund_id',
        'source_transaction_id',
        'granted_by',
        'description',
        'memo',
        'expires_at',
        'expired_at',
        'expiry_notified_at',
        'metadata',
    ];

    /**
     * 캐스트 정의
     *
     * @return array<string, string> 캐스트 맵
     */
    protected function casts(): array
    {
        return [
            'type' => MileageTransactionTypeEnum::class,
            'claim_payment_id' => 'integer',
            'personal_payment_id' => 'integer',
            'personal_payment_refund_id' => 'integer',
            'order_refund_id' => 'integer',
            'amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'expires_at' => 'datetime',
            'expired_at' => 'datetime',
            'expiry_notified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * 회원 관계
     *
     * @return BelongsTo 회원 관계
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 주문 관계
     *
     * @return BelongsTo 주문 관계
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * 클레임 추가결제 관계
     *
     * 클레임 배송비·차액을 마일리지로 결제하거나 그 건을 환급할 때의 멱등 기준이다.
     *
     * @return BelongsTo 클레임 추가결제 관계
     */
    public function claimPayment(): BelongsTo
    {
        return $this->belongsTo(ClaimPayment::class, 'claim_payment_id');
    }

    /**
     * 개인결제 관계
     *
     * 개인결제 적립·사용·복원·회수의 멱등 기준이다(적립은 건당 1회, 회수·복원은 환불 행당 1회).
     *
     * @return BelongsTo 개인결제 관계
     */
    public function personalPayment(): BelongsTo
    {
        return $this->belongsTo(PersonalPayment::class, 'personal_payment_id');
    }

    /**
     * 주문옵션 관계 (FK 없음 — order_option_id 컬럼만 참조)
     *
     * @return BelongsTo 주문옵션 관계
     */
    public function orderOption(): BelongsTo
    {
        return $this->belongsTo(OrderOption::class, 'order_option_id');
    }

    /**
     * 부여 주체(관리자) 관계 — 관리자 셀 컨텍스트 메뉴용 (eager load 로 N+1 회피)
     *
     * @return BelongsTo 부여 관리자 관계
     */
    public function grantedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /**
     * 원본 적립건 관계 (차감 시 FIFO 추적)
     *
     * @return BelongsTo 원본 적립건 관계
     */
    public function sourceTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_transaction_id');
    }

    /**
     * 사용 가능한 적립건(lot) 스코프: 잔여금액 > 0, 미소멸, 미만료
     *
     * @param  Builder  $query  쿼리 빌더
     * @return Builder 적용된 쿼리 빌더
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('remaining_amount', '>', 0)
            ->whereNull('expired_at')
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    /**
     * 특정 시점 이전 만료 예정 적립건 스코프 (잔여금액 > 0, 미소멸)
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  Carbon  $before  기준 시각
     * @return Builder 적용된 쿼리 빌더
     */
    public function scopeExpiringBefore(Builder $query, $before): Builder
    {
        return $query->where('remaining_amount', '>', 0)
            ->whereNull('expired_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $before);
    }

    /**
     * 소멸 예정 알림을 아직 보내지 않은 적립건 스코프 (만료일이 구간 안, 잔여금액 > 0, 미소멸)
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  Carbon  $from  만료일 하한 (포함)
     * @param  Carbon  $to  만료일 상한 (포함)
     * @return Builder 적용된 쿼리 빌더
     */
    public function scopeUnnotifiedExpiringBetween(Builder $query, $from, $to): Builder
    {
        return $query->where('remaining_amount', '>', 0)
            ->whereNull('expired_at')
            ->whereNull('expiry_notified_at')
            ->whereBetween('expires_at', [$from, $to]);
    }

    /**
     * 회원 + 통화 한정 스코프
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  int  $userId  회원 ID
     * @param  string  $currency  통화 코드
     * @return Builder 적용된 쿼리 빌더
     */
    public function scopeForUserCurrency(Builder $query, int $userId, string $currency): Builder
    {
        return $query->where('user_id', $userId)->where('currency', $currency);
    }
}
