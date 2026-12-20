<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sirsoft\Ecommerce\Database\Factories\PersonalPaymentCashReceiptFactory;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptTransactionType;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptType;

/**
 * 개인결제 현금영수증 이력 모델 (주문용 OrderCashReceipt 와 같은 열 모양)
 */
class PersonalPaymentCashReceipt extends Model
{
    use HasFactory;

    /**
     * 모델 팩토리 인스턴스를 반환합니다.
     *
     * @return PersonalPaymentCashReceiptFactory 팩토리 인스턴스
     */
    protected static function newFactory()
    {
        return PersonalPaymentCashReceiptFactory::new();
    }

    /**
     * 테이블명
     *
     * @var string
     */
    protected $table = 'ecommerce_personal_payment_cash_receipts';

    /**
     * 대량 할당 가능 필드
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'personal_payment_id',
        'transaction_id',
        'provider',
        'receipt_key',
        'transaction_type',
        'receipt_type',
        'amount',
        'tax_free_amount',
        'identifier_masked',
        'receipt_url',
        'issue_number',
        'issue_status',
        'error_code',
        'error_message',
        'issued_at',
        'slot_released_at',
        'cancel_target_id',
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
            'amount' => 'decimal:2',
            'tax_free_amount' => 'decimal:2',
            'issued_at' => 'datetime',
            'slot_released_at' => 'datetime',
            'raw_response' => 'array',
            'transaction_type' => CashReceiptTransactionType::class,
            'receipt_type' => CashReceiptType::class,
            'issue_status' => CashReceiptIssueStatus::class,
            'cancel_target_id' => 'integer',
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
     * 활성(발급 완료·슬롯 보유) 발급 행인지 반환합니다.
     *
     * @return bool 활성 발급이면 true
     */
    public function isActiveIssue(): bool
    {
        return $this->transaction_type === CashReceiptTransactionType::ISSUE
            && $this->issue_status === CashReceiptIssueStatus::COMPLETED
            && $this->slot_released_at === null;
    }
}
