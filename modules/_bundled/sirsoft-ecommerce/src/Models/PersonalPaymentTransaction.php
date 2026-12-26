<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sirsoft\Ecommerce\Database\Factories\PersonalPaymentTransactionFactory;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTransactionStatusEnum;

/**
 * 개인결제 거래(결제 시도) 모델
 *
 * 결제 시작마다 1행. 결제 완료는 한 개인결제에 최대 1행이다.
 */
class PersonalPaymentTransaction extends Model
{
    use HasFactory;

    /**
     * 모델 팩토리 인스턴스를 반환합니다.
     *
     * @return PersonalPaymentTransactionFactory 팩토리 인스턴스
     */
    protected static function newFactory()
    {
        return PersonalPaymentTransactionFactory::new();
    }

    /**
     * 테이블명
     *
     * @var string
     */
    protected $table = 'ecommerce_personal_payment_transactions';

    /**
     * 대량 할당 가능 필드
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'personal_payment_id',
        'payment_method',
        'pg_provider',
        'status',
        'amount',
        'pg_amount',
        'mileage_amount',
        'transaction_id',
        'approval_number',
        'card_name',
        'card_number_masked',
        'installment_months',
        'vbank_name',
        'vbank_number',
        'vbank_holder',
        'vbank_due_at',
        'depositor_name',
        'deposit_bank_account',
        'receipt_url',
        'pg_error_code',
        'pg_error_message',
        'raw_response',
        'cash_receipt_request',
        'paid_at',
        'cancelled_at',
    ];

    /**
     * 직렬화에서 숨길 필드 — 현금영수증 식별번호 원문(암호화)은 응답에 싣지 않는다.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'cash_receipt_request',
        'raw_response',
    ];

    /**
     * 타입 캐스팅
     *
     * @return array<string, string> 캐스트 맵
     */
    protected function casts(): array
    {
        return [
            'status' => PersonalPaymentTransactionStatusEnum::class,
            'amount' => 'decimal:2',
            'pg_amount' => 'decimal:2',
            'mileage_amount' => 'decimal:2',
            'installment_months' => 'integer',
            'vbank_due_at' => 'datetime',
            'deposit_bank_account' => 'array',
            'raw_response' => 'array',
            'cash_receipt_request' => 'array',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'personal_payment_id' => 'integer',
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
     * 결제 완료 여부를 반환합니다.
     *
     * @return bool 결제 완료이면 true
     */
    public function isPaid(): bool
    {
        return $this->status === PersonalPaymentTransactionStatusEnum::PAID;
    }

    /**
     * 현금성 결제수단(현금영수증 대상)인지 반환합니다.
     *
     * @return bool 계좌이체·가상계좌·무통장이면 true
     */
    public function isCashLike(): bool
    {
        return in_array($this->payment_method, ['bank', 'vbank', 'dbank'], true);
    }
}
