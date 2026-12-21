<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sirsoft\Ecommerce\Database\Factories\PersonalPaymentRefundFactory;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentRefundMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentRefundStatusEnum;

/**
 * 개인결제 환불 모델 (환불 1회당 1행)
 */
class PersonalPaymentRefund extends Model
{
    use HasFactory;

    /**
     * 모델 팩토리 인스턴스를 반환합니다.
     *
     * @return PersonalPaymentRefundFactory 팩토리 인스턴스
     */
    protected static function newFactory()
    {
        return PersonalPaymentRefundFactory::new();
    }

    /**
     * 테이블명
     *
     * @var string
     */
    protected $table = 'ecommerce_personal_payment_refunds';

    /**
     * 대량 할당 가능 필드
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'personal_payment_id',
        'transaction_id',
        'refund_number',
        'amount',
        'pg_amount',
        'mileage_restore_amount',
        'mileage_earn_reclaim_amount',
        'reason',
        'method',
        'status',
        'refund_bank_name',
        'refund_bank_account',
        'refund_bank_holder',
        'pg_transaction_id',
        'pg_error_code',
        'pg_error_message',
        'processed_by',
        'refunded_at',
    ];

    /**
     * 직렬화에서 숨길 필드
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'refund_bank_account',
    ];

    /**
     * 타입 캐스팅
     *
     * @return array<string, string> 캐스트 맵
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'pg_amount' => 'decimal:2',
            'mileage_restore_amount' => 'decimal:2',
            'mileage_earn_reclaim_amount' => 'decimal:2',
            'method' => PersonalPaymentRefundMethodEnum::class,
            'status' => PersonalPaymentRefundStatusEnum::class,
            'refund_bank_account' => 'encrypted',
            'refunded_at' => 'datetime',
            'personal_payment_id' => 'integer',
            'transaction_id' => 'integer',
        ];
    }

    /**
     * 개인결제
     *
     * @return BelongsTo 개인결제 관계
     */
    public function personalPayment(): BelongsTo
    {
        return $this->belongsTo(PersonalPayment::class, 'personal_payment_id');
    }

    /**
     * 환불 대상 거래
     *
     * @return BelongsTo 거래 관계
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PersonalPaymentTransaction::class, 'transaction_id');
    }

    /**
     * 처리한 관리자
     *
     * @return BelongsTo 회원 관계
     */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
