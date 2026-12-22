<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderFactory;
use Modules\Sirsoft\Ecommerce\Enums\DeviceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;

/**
 * 주문 모델
 */
class Order extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'order_status' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.order_status', 'type' => 'enum', 'enum' => OrderStatusEnum::class],
        'total_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.total_amount', 'type' => 'currency'],
        'total_paid_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.total_paid_amount', 'type' => 'currency'],
        'total_discount_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.total_discount_amount', 'type' => 'currency'],
        'total_shipping_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.total_shipping_amount', 'type' => 'currency'],
        'total_cancelled_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.total_cancelled_amount', 'type' => 'currency'],
        'total_refunded_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.total_refunded_amount', 'type' => 'currency'],
        'desired_delivery_date' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.desired_delivery_date', 'type' => 'text'],
        'admin_memo' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.admin_memo', 'type' => 'text'],
        'paid_at' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.paid_at', 'type' => 'datetime'],
        'confirmed_at' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.confirmed_at', 'type' => 'datetime'],
    ];

    /**
     * 팩토리 클래스 반환
     *
     * @return string
     */
    protected static function newFactory()
    {
        return OrderFactory::new();
    }

    /**
     * 라우트 모델 바인딩 시 ID 또는 order_number로 주문을 조회합니다.
     *
     * @param  mixed  $value  라우트 파라미터 값 (ID 또는 order_number)
     * @param  string|null  $field  검색할 필드명
     * @return Model|null
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field) {
            return $this->where($field, $value)->firstOrFail();
        }

        if (is_numeric($value)) {
            return $this->where('id', $value)->firstOrFail();
        }

        return $this->where('order_number', $value)->firstOrFail();
    }

    protected $table = 'ecommerce_orders';

    protected $fillable = [
        'user_id',
        'order_number',
        'guest_lookup_password_hash',
        'order_status',
        'order_device',
        'is_first_order',
        'ip_address',
        'currency',
        'currency_snapshot',
        'subtotal_amount',
        'total_discount_amount',
        'total_product_coupon_discount_amount',
        'total_order_coupon_discount_amount',
        'total_coupon_discount_amount',
        'total_code_discount_amount',
        'base_shipping_amount',
        'extra_shipping_amount',
        'shipping_discount_amount',
        'total_shipping_amount',
        'total_amount',
        'total_tax_amount',
        'total_vat_amount',
        'total_zero_rated_amount',
        'total_tax_free_amount',
        'total_points_used_amount',
        'is_mileage_deducted',
        'total_deposit_used_amount',
        'total_paid_amount',
        'total_due_amount',
        'total_cash_equivalent_amount',
        'total_cancelled_amount',
        'total_refunded_amount',
        'total_refunded_points_amount',
        'total_earned_points_amount',
        'cancellation_count',
        'item_count',
        'total_weight',
        'total_volume',
        'ordered_at',
        'desired_delivery_date',
        'paid_at',
        'payment_due_at',
        'confirmed_at',
        'cancelled_at',
        'admin_memo',
        'promotions_applied_snapshot',
        'shipping_policy_applied_snapshot',
        'promotions_available_snapshot',
        'mileage_policy_snapshot',
        'order_meta',
        // 다중 통화 컬럼 (JSON)
        'mc_subtotal_amount',
        'mc_total_discount_amount',
        'mc_total_product_coupon_discount_amount',
        'mc_total_order_coupon_discount_amount',
        'mc_total_coupon_discount_amount',
        'mc_total_code_discount_amount',
        'mc_base_shipping_amount',
        'mc_extra_shipping_amount',
        'mc_shipping_discount_amount',
        'mc_total_shipping_amount',
        'mc_total_points_used_amount',
        'mc_total_deposit_used_amount',
        'mc_total_tax_amount',
        'mc_total_tax_free_amount',
        'mc_total_zero_rated_amount',
        'mc_total_amount',
        'mc_total_paid_amount',
        'mc_total_cash_equivalent_amount',
        // 판매가 할인·등급 배송비·주문 당시 등급
        'total_timesale_discount_amount',
        'total_exhibition_discount_amount',
        'total_grade_discount_amount',
        'total_sale_discount_amount',
        'total_grade_shipping_discount_amount',
        'mc_total_timesale_discount_amount',
        'mc_total_exhibition_discount_amount',
        'mc_total_grade_discount_amount',
        'mc_total_sale_discount_amount',
        'mc_total_grade_shipping_discount_amount',
        'user_grade_id',
        'user_grade_snapshot',
    ];

    /**
     * 직렬화 시 숨길 속성 (API 응답·배열 변환 노출 차단)
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'guest_lookup_password_hash',
    ];

    protected $casts = [
        'is_first_order' => 'boolean',
        'currency_snapshot' => 'array',
        'subtotal_amount' => 'decimal:2',
        'total_discount_amount' => 'decimal:2',
        'total_product_coupon_discount_amount' => 'decimal:2',
        'total_order_coupon_discount_amount' => 'decimal:2',
        'total_coupon_discount_amount' => 'decimal:2',
        'total_code_discount_amount' => 'decimal:2',
        'base_shipping_amount' => 'decimal:2',
        'extra_shipping_amount' => 'decimal:2',
        'shipping_discount_amount' => 'decimal:2',
        'total_shipping_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'total_tax_amount' => 'decimal:2',
        'total_vat_amount' => 'decimal:2',
        'total_zero_rated_amount' => 'decimal:2',
        'total_tax_free_amount' => 'decimal:2',
        'total_points_used_amount' => 'decimal:2',
        'is_mileage_deducted' => 'boolean',
        'total_deposit_used_amount' => 'decimal:2',
        'total_paid_amount' => 'decimal:2',
        'total_due_amount' => 'decimal:2',
        'total_cash_equivalent_amount' => 'decimal:2',
        'total_cancelled_amount' => 'decimal:2',
        'total_refunded_amount' => 'decimal:2',
        'total_refunded_points_amount' => 'decimal:2',
        'total_earned_points_amount' => 'decimal:2',
        'cancellation_count' => 'integer',
        'item_count' => 'integer',
        'total_weight' => 'decimal:3',
        'total_volume' => 'decimal:3',
        'ordered_at' => 'datetime',
        'paid_at' => 'datetime',
        'payment_due_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'promotions_applied_snapshot' => 'array',
        'shipping_policy_applied_snapshot' => 'array',
        'promotions_available_snapshot' => 'array',
        'mileage_policy_snapshot' => 'array',
        'order_meta' => 'array',
        'order_status' => OrderStatusEnum::class,
        'order_device' => DeviceTypeEnum::class,
        // 다중 통화 컬럼 (JSON)
        'mc_subtotal_amount' => 'array',
        'mc_total_discount_amount' => 'array',
        'mc_total_product_coupon_discount_amount' => 'array',
        'mc_total_order_coupon_discount_amount' => 'array',
        'mc_total_coupon_discount_amount' => 'array',
        'mc_total_code_discount_amount' => 'array',
        'mc_base_shipping_amount' => 'array',
        'mc_extra_shipping_amount' => 'array',
        'mc_shipping_discount_amount' => 'array',
        'mc_total_shipping_amount' => 'array',
        'mc_total_points_used_amount' => 'array',
        'mc_total_deposit_used_amount' => 'array',
        'mc_total_tax_amount' => 'array',
        'mc_total_tax_free_amount' => 'array',
        'mc_total_zero_rated_amount' => 'array',
        'mc_total_amount' => 'array',
        'mc_total_paid_amount' => 'array',
        'mc_total_cash_equivalent_amount' => 'array',
        'total_timesale_discount_amount' => 'decimal:2',
        'total_exhibition_discount_amount' => 'decimal:2',
        'total_grade_discount_amount' => 'decimal:2',
        'total_sale_discount_amount' => 'decimal:2',
        'total_grade_shipping_discount_amount' => 'decimal:2',
        'mc_total_timesale_discount_amount' => 'array',
        'mc_total_exhibition_discount_amount' => 'array',
        'mc_total_grade_discount_amount' => 'array',
        'mc_total_sale_discount_amount' => 'array',
        'mc_total_grade_shipping_discount_amount' => 'array',
        'user_grade_id' => 'integer',
        'user_grade_snapshot' => 'array',
    ];

    /**
     * 결제사(PG)·현금영수증에 「면세 금액」으로 넘길 기준 통화 금액을 반환합니다.
     *
     * 영세(세율 0%)는 쇼핑몰 장부에서는 과세표준에 들지만, 결제사에는 부가세가 없는 금액으로
     * 넘겨야 결제사가 부가세를 매기지 않는다 — 면세와 합산해 넘긴다.
     * 결제 플러그인은 장부 컬럼을 직접 조합하지 말고 이 메서드를 쓴다.
     *
     * @return float 면세 금액 + 영세 금액
     */
    public function pgTaxFreeAmount(): float
    {
        return (float) ($this->total_tax_free_amount ?? 0) + (float) ($this->total_zero_rated_amount ?? 0);
    }

    /**
     * 결제사(PG)·현금영수증에 「과세 금액(부가세 포함)」으로 넘길 기준 통화 금액을 반환합니다.
     *
     * 과세표준(`total_tax_amount`)에서 영세 몫을 뺀 값이다 — 부가세(`total_vat_amount`)는
     * 이 금액에만 들어 있다. `pgTaxFreeAmount() + pgTaxableAmount()` 는 마일리지 차감 전 합계와 같다.
     *
     * @return float 과세 금액(영세 제외, 부가세 포함)
     */
    public function pgTaxableAmount(): float
    {
        return max(0.0, (float) ($this->total_tax_amount ?? 0) - (float) ($this->total_zero_rated_amount ?? 0));
    }

    /**
     * 회원 관계
     *
     * @return BelongsTo 회원 모델과의 관계
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * 주문 옵션 관계
     *
     * @return HasMany 주문 옵션 모델과의 관계
     */
    public function options(): HasMany
    {
        return $this->hasMany(OrderOption::class, 'order_id');
    }

    /**
     * 대표 주문 옵션 관계 (가장 먼저 담긴 1건)
     *
     * 목록 화면은 대표 상품 1건만 그린다. `options` 를 통째로 eager load 한 뒤 `first()` 로
     * 1건만 쓰면 한 페이지를 여는 것만으로 그 페이지 전 주문의 모든 옵션이 메모리에 올라온다.
     * eager load 의 `limit(1)` 은 부모별이 아니라 배치 쿼리 전체에 걸리므로 쓸 수 없고,
     * 관계 자체를 "가장 오래된 1건" 으로 좁히는 이 방식이라야 주문별 1건이 보장된다.
     *
     * @return HasOne 대표 주문 옵션과의 관계
     */
    public function firstOption(): HasOne
    {
        return $this->hasOne(OrderOption::class, 'order_id')->oldestOfMany();
    }

    /**
     * 항목 값의 소유자 종류를 반환합니다 (공용 값 테이블 `field_values.owner_type`).
     *
     * 주문서 항목 집합(`sirsoft-ecommerce.order_contact`)의 추가 항목 값이 이 종류로 저장된다.
     *
     * @return string 소유자 종류 (`ecommerce_order`)
     */
    public function fieldOwnerType(): string
    {
        return 'ecommerce_order';
    }

    /**
     * 배송지 관계 (모든 주소 유형)
     *
     * @return HasMany 배송지 모델과의 관계
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(OrderAddress::class, 'order_id');
    }

    /**
     * 배송지 관계 (shipping 타입만)
     *
     * @return HasOne 배송지 모델과의 관계
     */
    public function shippingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::class, 'order_id')
            ->where('address_type', 'shipping');
    }

    /**
     * 청구지 관계 (billing 타입만)
     *
     * @return HasOne 청구지 모델과의 관계
     */
    public function billingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::class, 'order_id')
            ->where('address_type', 'billing');
    }

    /**
     * 결제 관계
     *
     * @return HasOne 결제 모델과의 관계
     */
    public function payment(): HasOne
    {
        return $this->hasOne(OrderPayment::class, 'order_id');
    }

    /**
     * 결제 관계 (복수)
     *
     * @return HasMany 결제 모델과의 관계
     */
    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class, 'order_id');
    }

    /**
     * 현금영수증 이력 관계
     *
     * @return HasMany 현금영수증 이력 모델과의 관계
     */
    public function cashReceipts(): HasMany
    {
        return $this->hasMany(OrderCashReceipt::class, 'order_id');
    }

    /**
     * 배송 관계
     *
     * @return HasMany 배송 모델과의 관계
     */
    public function shippings(): HasMany
    {
        return $this->hasMany(OrderShipping::class, 'order_id');
    }

    /**
     * 대표 배송 관계 (가장 먼저 생성된 1건)
     *
     * 목록 화면은 배송 정보 중 대표 1건(배송유형·배송방법·택배사·송장번호)만 그린다.
     * `shippings` 를 통째로 eager load 한 뒤 `first()` 로 1건만 쓰면, 분할 배송이 많은 주문일수록
     * 쓰지 않는 배송 행이 페이지 전체에 실린다. `firstOption` 과 같은 이유로 `oldestOfMany()` 를
     * 쓴다 — eager load 의 `limit(1)` 은 배치 쿼리 전체에 걸려 첫 주문만 대표를 갖게 된다.
     *
     * @return HasOne 대표 배송과의 관계
     */
    public function firstShipping(): HasOne
    {
        return $this->hasOne(OrderShipping::class, 'order_id')->oldestOfMany();
    }

    /**
     * 세금계산서 관계
     *
     * @return HasMany 세금계산서 모델과의 관계
     */
    public function taxInvoices(): HasMany
    {
        return $this->hasMany(OrderTaxInvoice::class, 'order_id');
    }

    /**
     * 취소 이력 관계
     *
     * @return HasMany 취소 모델과의 관계
     */
    public function cancels(): HasMany
    {
        return $this->hasMany(OrderCancel::class, 'order_id');
    }

    /**
     * 환불 이력 관계
     *
     * @return HasMany 환불 모델과의 관계
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class, 'order_id');
    }

    /**
     * 교환 신청 이력 관계
     *
     * @return HasMany 교환 신청서 모델과의 관계
     */
    public function exchanges(): HasMany
    {
        return $this->hasMany(OrderExchange::class, 'order_id');
    }

    /**
     * 반품 신청 이력 관계
     *
     * @return HasMany 반품 신청서 모델과의 관계
     */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class, 'order_id');
    }

    /**
     * 클레임 추가결제 이력 관계
     *
     * @return HasMany 클레임 추가결제 모델과의 관계
     */
    public function claimPayments(): HasMany
    {
        return $this->hasMany(ClaimPayment::class, 'order_id');
    }

    /**
     * 주문자명 반환 (배송지 기준)
     *
     * @return string|null 주문자명
     */
    public function getOrdererName(): ?string
    {
        return $this->shippingAddress?->orderer_name;
    }

    /**
     * 주문자 이메일 반환 (배송지 기준)
     *
     * @return string|null 주문자 이메일
     */
    public function getOrdererEmail(): ?string
    {
        return $this->shippingAddress?->orderer_email;
    }

    /**
     * 주문자 선호 언어를 반환합니다. (배송지 기준)
     *
     * 주문 시점의 화면 언어 스냅샷으로, 비회원 알림 발송 언어를 결정하는 데 사용됩니다.
     * 저장값이 없으면(구버전 주문) null 을 반환해 수신 측에서 기본 로케일로 폴백합니다.
     *
     * @return string|null 주문자 선호 언어 또는 null
     */
    public function getOrdererLocale(): ?string
    {
        return $this->shippingAddress?->orderer_locale;
    }

    /**
     * 비회원 주문 여부를 반환합니다.
     *
     * @return bool 회원 미연결(user_id = null) 주문이면 true
     */
    public function isGuestOrder(): bool
    {
        return $this->user_id === null;
    }

    /**
     * 수령인명 반환 (배송지 기준)
     *
     * @return string|null 수령인명
     */
    public function getRecipientName(): ?string
    {
        return $this->shippingAddress?->recipient_name;
    }

    /**
     * 첫 번째 상품명 반환
     *
     * @return string|null 첫 번째 상품명
     */
    public function getFirstProductName(): ?string
    {
        return $this->options->first()?->product_name;
    }

    /**
     * 상품 요약 반환 (상품명 외 N건)
     *
     * @return string 상품 요약
     */
    public function getProductSummary(): string
    {
        $firstProduct = $this->getFirstProductName();
        if (! $firstProduct) {
            return '';
        }

        $count = $this->options->count();
        if ($count <= 1) {
            return $firstProduct;
        }

        return sprintf('%s 외 %d건', $firstProduct, $count - 1);
    }

    /**
     * 결제 수단명 반환
     *
     * @return string|null 결제 수단명
     */
    public function getPaymentMethodLabel(): ?string
    {
        return $this->payment?->paymentMethodLabel();
    }

    /**
     * 취소 가능 여부 확인
     *
     * 환경설정의 cancellable_statuses 기반으로 판단합니다.
     * 설정이 없으면 기본값(결제완료까지)을 사용합니다.
     *
     * @param  array|null  $cancellableStatuses  취소 가능 상태 목록 (null이면 기본값)
     * @return bool 취소 가능 여부
     */
    public function isCancellable(?array $cancellableStatuses = null): bool
    {
        if ($this->order_status === OrderStatusEnum::CANCELLED) {
            return false;
        }

        // 부분취소는 별도 상태가 아니라 잔여 옵션 기준 진행 상태(payment_complete 등)로 환원되므로,
        // 잔여 항목 재취소는 그 진행 상태가 이미 취소 가능 목록에 있어 자연히 허용된다(partial_cancelled 제거).
        $defaultStatuses = [
            OrderStatusEnum::PENDING_ORDER,
            OrderStatusEnum::PENDING_PAYMENT,
            OrderStatusEnum::PAYMENT_COMPLETE,
        ];

        if ($cancellableStatuses === null) {
            return in_array($this->order_status, $defaultStatuses);
        }

        $statusEnums = array_filter(
            array_map(fn ($s) => OrderStatusEnum::tryFrom($s), $cancellableStatuses)
        );

        // 기본 상태(미결제)는 항상 취소 가능
        $allStatuses = array_unique(array_merge($defaultStatuses, $statusEnums), SORT_REGULAR);

        return in_array($this->order_status, $allStatuses);
    }

    /**
     * 취소 불가 시 상세 사유 메시지를 반환합니다.
     *
     * @param  array|null  $cancellableStatuses  취소 가능 상태 목록 (null이면 기본값)
     * @return string 취소 불가 사유 메시지
     */
    public function getCancelDeniedReason(?array $cancellableStatuses = null): string
    {
        if ($this->order_status === OrderStatusEnum::CANCELLED) {
            return __('sirsoft-ecommerce::exceptions.order_already_cancelled');
        }

        $allowedStatuses = $this->getCancellableStatuses($cancellableStatuses);
        $allowedLabels = array_map(fn (OrderStatusEnum $s) => $s->label(), $allowedStatuses);

        return __('sirsoft-ecommerce::exceptions.order_not_cancellable_detail', [
            'current_status' => $this->order_status->label(),
            'allowed_statuses' => implode(', ', $allowedLabels),
        ]);
    }

    /**
     * 취소 가능한 상태 목록을 반환합니다.
     *
     * @param  array|null  $cancellableStatuses  설정값 (null이면 기본값)
     * @return array<OrderStatusEnum> 취소 가능 상태 Enum 배열
     */
    public function getCancellableStatuses(?array $cancellableStatuses = null): array
    {
        $defaultStatuses = [
            OrderStatusEnum::PENDING_ORDER,
            OrderStatusEnum::PENDING_PAYMENT,
            OrderStatusEnum::PAYMENT_COMPLETE,
        ];

        if ($cancellableStatuses === null) {
            return $defaultStatuses;
        }

        $statusEnums = array_filter(
            array_map(fn ($s) => OrderStatusEnum::tryFrom($s), $cancellableStatuses)
        );

        return array_values(array_unique(array_merge($defaultStatuses, $statusEnums), SORT_REGULAR));
    }

    /**
     * 부분취소 가능 여부 확인
     *
     * 활성 옵션이 2개 이상이어야 부분취소가 가능합니다.
     *
     * @param  array|null  $cancellableStatuses  취소 가능 상태 목록
     * @return bool 부분취소 가능 여부
     */
    public function isPartialCancellable(?array $cancellableStatuses = null): bool
    {
        if (! $this->isCancellable($cancellableStatuses)) {
            return false;
        }

        $activeOptionCount = $this->options()
            ->where('option_status', '!=', OrderStatusEnum::CANCELLED->value)
            ->count();

        return $activeOptionCount >= 2;
    }

    /**
     * 구매 확정 가능 여부 확인
     *
     * @return bool 구매 확정 가능 여부
     */
    public function isConfirmable(): bool
    {
        return $this->order_status === OrderStatusEnum::DELIVERED;
    }

    /**
     * 부분취소 상태 여부를 반환합니다 (파생 플래그).
     *
     * 부분취소는 별도 주문 상태(partial_cancelled)가 아니라 "취소된 옵션이 있으면서
     * 잔여 활성 옵션도 존재"하는 파생 상태다. 주문 상태(order_status)는 잔여 활성 옵션 기준으로
     * 결정되고, "일부가 취소되었다"는 사실은 이 플래그로 노출한다 (2026-06-22, partial_cancelled 제거).
     *
     * @return bool 일부 옵션만 취소된 주문이면 true
     */
    public function isPartiallyCancelled(): bool
    {
        $cancelledCount = $this->options
            ? $this->options->where('option_status', OrderStatusEnum::CANCELLED)->count()
            : $this->options()->where('option_status', OrderStatusEnum::CANCELLED->value)->count();

        if ($cancelledCount === 0) {
            return false;
        }

        $activeCount = $this->options
            ? $this->options->where('option_status', '!=', OrderStatusEnum::CANCELLED)->count()
            : $this->options()->where('option_status', '!=', OrderStatusEnum::CANCELLED->value)->count();

        return $activeCount > 0;
    }

    /**
     * 주문 금액을 지금 덮고 있는 행(회계 주체)만 돌려줍니다.
     *
     * 재계산 입력(`OrderAdjustmentService::buildRecalcInput()`)과 같은 판정이다 — 취소 행과 교환완료
     * (`EXCHANGED`)로 닫힌 원 행은 빼고(후속 행이 승계), 원 행이 아직 교환 진행 중인 후속 행도 뺀다
     * (원 행이 주체). 반품 행은 금액을 덮은 채 남으므로 포함한다. 헤더 합계(판매가·결제액)가 이 행들의
     * 값이므로, 화면의 정가·수량 합계도 이 행들로 세어야 같은 기준이 된다.
     *
     * @return Collection<int, OrderOption> 회계 주체 행
     */
    public function accountableOptions(): Collection
    {
        $exchangedSourceIds = $this->options
            ->filter(fn (OrderOption $option) => $option->option_status === OrderStatusEnum::EXCHANGED)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->options
            ->reject(fn (OrderOption $option) => in_array($option->option_status, [OrderStatusEnum::CANCELLED, OrderStatusEnum::EXCHANGED], true))
            ->reject(fn (OrderOption $option) => $option->isExchanged() && ! in_array((int) $option->source_option_id, $exchangedSourceIds, true))
            ->values();
    }

    /**
     * 희망배송일을 요일과 함께 보기용 글자로 반환합니다 (예: 2026-12-20 (일)).
     *
     * 희망배송일 컬럼은 캐스트하지 않는다 — 시각이 없는 달력 날짜라 시간대 변환 대상이 아니고, DB 가 주는 `Y-m-d` 글자
     * 그대로여야 활동 로그의 변경 비교가 저장할 때마다 「바뀜」으로 나오지 않는다.
     *
     * @return string|null 보기용 글자 (희망배송일이 없으면 null)
     */
    public function desiredDeliveryDateLabel(): ?string
    {
        return $this->desired_delivery_date
            ? Carbon::parse($this->desired_delivery_date)->locale(app()->getLocale())->isoFormat('YYYY-MM-DD (dd)')
            : null;
    }
}
