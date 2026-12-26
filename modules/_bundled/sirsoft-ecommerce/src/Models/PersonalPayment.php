<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Sirsoft\Ecommerce\Database\Factories\PersonalPaymentFactory;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTaxTypeEnum;

/**
 * 개인결제 모델
 *
 * 운영자가 금액·내용을 정해 만든 결제 요청 한 건이다. 주문과 분리된 결제 건이라 상품·재고·쿠폰·
 * 주문 훅을 타지 않는다. `payment_number`(PP 채번)가 PG merchant_order_id 이고, 고객은 링크
 * 토큰으로 만든 주소(`/{shop}/personal-payment/{token}`)로 로그인 없이 결제한다.
 *
 * 금액 누적: `paid_amount` 는 받은 돈(마일리지 포함), `refunded_amount` 는 환불 누적(마일리지 복원 포함)이다.
 */
class PersonalPayment extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * 결제번호(PP 채번) 접두사
     *
     * `SequenceType::PERSONAL_PAYMENT` 의 prefix 와 같은 값이다. 결제 플러그인 콜백이 주문번호 자리에
     * 실려 온 값이 개인결제 건인지 판별하는 계약 접두사이므로, 채번 쪽을 바꾸면 이 상수와 판별 헬퍼도
     * 함께 바꿔야 한다.
     *
     * @var string
     */
    public const NUMBER_PREFIX = 'PP';

    /** 결제 진행 중으로 보는 시간(분) — 결제 시작 뒤 이 시간 안에는 수정·만료·일괄 취소를 미룬다 */
    public const IN_PROGRESS_MINUTES = 10;

    /**
     * 모델 팩토리 인스턴스를 반환합니다.
     *
     * @return PersonalPaymentFactory 팩토리 인스턴스
     */
    protected static function newFactory()
    {
        return PersonalPaymentFactory::new();
    }

    /**
     * 주문번호 자리에 실린 값이 개인결제 번호(PP 채번)인지 판별합니다.
     *
     * 주문번호는 숫자로 시작하는 채번이고 클레임 결제는 CP 라 접두사가 겹치지 않는다.
     *
     * @param  string  $number  PG 콜백의 merchant_order_id 값
     * @return bool 개인결제 번호이면 true
     */
    public static function isPersonalPaymentNumber(string $number): bool
    {
        return str_starts_with($number, self::NUMBER_PREFIX);
    }

    /**
     * 테이블명
     *
     * @var string
     */
    protected $table = 'ecommerce_personal_payments';

    /**
     * 대량 할당 가능 필드
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'payment_number',
        'status',
        'title',
        'content',
        'amount',
        'currency',
        'tax_type',
        'user_id',
        'recipient_name',
        'recipient_phone',
        'recipient_email',
        'recipient_locale',
        'order_id',
        'allowed_payment_methods',
        'expires_at',
        'link_token_hash',
        'link_token_encrypted',
        'admin_memo',
        'paid_amount',
        'refunded_amount',
        'paid_at',
        'refunded_at',
        'cancelled_at',
        'expired_at_marked',
        'payment_started_at',
        'allow_mileage_use',
        'mileage_earn_amount',
        'mileage_used_amount',
        'mileage_earned_amount',
        'mileage_earn_reclaimed_amount',
        'mileage_use_restored_amount',
        'created_by',
        'updated_by',
    ];

    /**
     * 직렬화에서 숨길 필드 — 링크 토큰은 관리자 상세 응답이 명시적으로만 싣는다.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'link_token_hash',
        'link_token_encrypted',
    ];

    /**
     * 타입 캐스팅
     *
     * @return array<string, string> 캐스트 맵
     */
    protected function casts(): array
    {
        return [
            'status' => PersonalPaymentStatusEnum::class,
            'tax_type' => PersonalPaymentTaxTypeEnum::class,
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'allowed_payment_methods' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at_marked' => 'datetime',
            'payment_started_at' => 'datetime',
            'link_token_encrypted' => 'encrypted',
            'allow_mileage_use' => 'boolean',
            'mileage_earn_amount' => 'decimal:2',
            'mileage_used_amount' => 'decimal:2',
            'mileage_earned_amount' => 'decimal:2',
            'mileage_earn_reclaimed_amount' => 'decimal:2',
            'mileage_use_restored_amount' => 'decimal:2',
            'user_id' => 'integer',
            'order_id' => 'integer',
        ];
    }

    /**
     * 결제 시도(거래) 목록
     *
     * @return HasMany 거래 관계
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(PersonalPaymentTransaction::class, 'personal_payment_id');
    }

    /**
     * 환불 목록
     *
     * @return HasMany 환불 관계
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PersonalPaymentRefund::class, 'personal_payment_id');
    }

    /**
     * 현금영수증 이력
     *
     * @return HasMany 현금영수증 관계
     */
    public function cashReceipts(): HasMany
    {
        return $this->hasMany(PersonalPaymentCashReceipt::class, 'personal_payment_id');
    }

    /**
     * 이 개인결제에 묶인 마일리지 거래
     *
     * @return HasMany 마일리지 거래 관계
     */
    public function mileageTransactions(): HasMany
    {
        return $this->hasMany(MileageTransaction::class, 'personal_payment_id');
    }

    /**
     * 연결한 원 주문
     *
     * @return BelongsTo 주문 관계
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * 회원 받는 사람
     *
     * @return BelongsTo 회원 관계
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * 만든 관리자
     *
     * @return BelongsTo 회원 관계
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * 결제 완료된 거래를 반환합니다. (한 건에 최대 1개)
     *
     * @return PersonalPaymentTransaction|null 결제 완료 거래
     */
    public function paidTransaction(): ?PersonalPaymentTransaction
    {
        return $this->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid());
    }

    /**
     * 결제 기한이 지났는지 반환합니다. (상태가 아니라 항상 시각으로 판정 — 만료 스케줄이 늦어도 결제를 막는다)
     *
     * @return bool 기한이 지났으면 true
     */
    public function isPastDue(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * 고객이 결제창을 열어 둔 상태인지 반환합니다. (결제 시작 뒤 10분 이내)
     *
     * @return bool 결제 진행 중이면 true
     */
    public function isPaymentInProgress(): bool
    {
        return $this->status === PersonalPaymentStatusEnum::PENDING
            && $this->payment_started_at !== null
            && $this->payment_started_at->gt(now()->subMinutes(self::IN_PROGRESS_MINUTES));
    }

    /**
     * 환불할 수 있는 남은 금액을 반환합니다. (마일리지 포함)
     *
     * @return float 환불 가능액
     */
    public function refundableAmount(): float
    {
        return max(0.0, round((float) $this->paid_amount - (float) $this->refunded_amount, 2));
    }

    /**
     * 비회원 받는 사람인지 반환합니다.
     *
     * @return bool 회원 연결이 없으면 true
     */
    public function isGuestRecipient(): bool
    {
        return $this->user_id === null;
    }

    /**
     * 상태로 조회 범위를 좁힙니다.
     *
     * @param  Builder  $query  쿼리
     * @param  string|PersonalPaymentStatusEnum  $status  상태
     * @return Builder 쿼리
     */
    public function scopeOfStatus($query, string|PersonalPaymentStatusEnum $status)
    {
        return $query->where('status', $status instanceof PersonalPaymentStatusEnum ? $status->value : $status);
    }
}
