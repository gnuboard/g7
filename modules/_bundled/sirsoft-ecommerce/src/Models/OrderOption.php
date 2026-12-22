<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderOptionFactory;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ProductTaxStatus;

/**
 * 주문 옵션 모델
 *
 * @property int $quantity 이 행이 지금 가진 수량(분할로 떼어 낸 수량은 빠져 있음)
 * @property int $cancelled_quantity 이 행에서 취소로 떼어 낸 수량의 누적(이력 — 집계 감산항 아님)
 */
class OrderOption extends Model
{
    use HasFactory;

    /**
     * 활동 로그 추적 대상 필드 정의
     *
     * @var array<string, array>
     */
    public static array $activityLogFields = [
        'option_status' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.option_status', 'type' => 'enum', 'enum' => OrderStatusEnum::class],
        'quantity' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.quantity', 'type' => 'number'],
        'cancelled_quantity' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.cancelled_quantity', 'type' => 'number'],
        // 판매가 할인 칸·영세 금액 — 부분취소·교환 재계산이 바꾸면 전/후가 남는다
        'timesale_discount_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.timesale_discount_amount', 'type' => 'currency'],
        'exhibition_discount_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.exhibition_discount_amount', 'type' => 'currency'],
        'grade_discount_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.grade_discount_amount', 'type' => 'currency'],
        'sale_discount_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.sale_discount_amount', 'type' => 'currency'],
        'subtotal_zero_rated_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.subtotal_zero_rated_amount', 'type' => 'currency'],
    ];

    /**
     * 모델 팩토리를 반환합니다.
     *
     * @return OrderOptionFactory 주문 옵션 팩토리
     */
    protected static function newFactory()
    {
        return OrderOptionFactory::new();
    }

    protected $table = 'ecommerce_order_options';

    protected $fillable = [
        'order_id',
        'parent_option_id',
        'product_id',
        'product_option_id',
        'option_status',
        'is_stock_deducted',
        'source_type',
        'source_option_id',
        'sku',
        'product_name',
        'product_option_name',
        'option_name',
        'option_value',
        'quantity',
        'cancelled_quantity',
        'cancel_reason',
        'unit_weight',
        'unit_volume',
        'subtotal_weight',
        'subtotal_volume',
        'unit_price',
        'additional_options_total',
        'subtotal_price',
        'subtotal_discount_amount',
        'product_coupon_discount_amount',
        'order_coupon_discount_amount',
        'coupon_discount_amount',
        'code_discount_amount',
        'subtotal_points_used_amount',
        'subtotal_deposit_used_amount',
        'subtotal_paid_amount',
        'subtotal_cash_equivalent_amount',
        'subtotal_tax_amount',
        'subtotal_tax_free_amount',
        // 주문 시점 확정 과세 종류
        'tax_status',
        'subtotal_earned_points_amount',
        'product_snapshot',
        'option_snapshot',
        'additional_options_snapshot',
        'promotions_applied_snapshot',
        'confirmed_at',
        'delivered_at',
        'external_option_id',
        'external_meta',
        // 다중 통화 컬럼 (JSON)
        'mc_unit_price',
        'mc_additional_options_total',
        'mc_subtotal_price',
        'mc_product_coupon_discount_amount',
        'mc_order_coupon_discount_amount',
        'mc_coupon_discount_amount',
        'mc_code_discount_amount',
        'mc_subtotal_points_used_amount',
        'mc_subtotal_earned_points_amount',
        'mc_subtotal_deposit_used_amount',
        'mc_subtotal_tax_amount',
        'mc_subtotal_tax_free_amount',
        'mc_final_amount',
        'mc_subtotal_cash_equivalent_amount',
        // 판매가 할인·영세·확정 출처
        'timesale_discount_amount',
        'exhibition_discount_amount',
        'grade_discount_amount',
        'sale_discount_amount',
        'subtotal_zero_rated_amount',
        'mc_timesale_discount_amount',
        'mc_exhibition_discount_amount',
        'mc_grade_discount_amount',
        'mc_sale_discount_amount',
        'mc_subtotal_zero_rated_amount',
        'confirm_source',
        'auto_confirm_notified_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'cancelled_quantity' => 'integer',
        'unit_weight' => 'decimal:3',
        'unit_volume' => 'decimal:3',
        'subtotal_weight' => 'decimal:3',
        'subtotal_volume' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'additional_options_total' => 'decimal:2',
        'subtotal_price' => 'decimal:2',
        'subtotal_discount_amount' => 'decimal:2',
        'product_coupon_discount_amount' => 'decimal:2',
        'order_coupon_discount_amount' => 'decimal:2',
        'coupon_discount_amount' => 'decimal:2',
        'code_discount_amount' => 'decimal:2',
        'subtotal_points_used_amount' => 'decimal:2',
        'subtotal_deposit_used_amount' => 'decimal:2',
        'subtotal_paid_amount' => 'decimal:2',
        'subtotal_cash_equivalent_amount' => 'decimal:2',
        'subtotal_tax_amount' => 'decimal:2',
        'subtotal_tax_free_amount' => 'decimal:2',
        'timesale_discount_amount' => 'decimal:2',
        'exhibition_discount_amount' => 'decimal:2',
        'grade_discount_amount' => 'decimal:2',
        'sale_discount_amount' => 'decimal:2',
        'subtotal_zero_rated_amount' => 'decimal:2',
        'mc_timesale_discount_amount' => 'array',
        'mc_exhibition_discount_amount' => 'array',
        'mc_grade_discount_amount' => 'array',
        'mc_sale_discount_amount' => 'array',
        'mc_subtotal_zero_rated_amount' => 'array',
        'auto_confirm_notified_at' => 'datetime',
        'tax_status' => ProductTaxStatus::class,
        'subtotal_earned_points_amount' => 'decimal:2',
        'product_name' => 'array',
        'product_option_name' => 'array',
        'option_name' => 'array',
        'option_value' => 'array',
        'product_snapshot' => 'array',
        'option_snapshot' => 'array',
        'additional_options_snapshot' => 'array',
        'promotions_applied_snapshot' => 'array',
        'external_meta' => 'array',
        'confirmed_at' => 'datetime',
        'delivered_at' => 'datetime',
        'option_status' => OrderStatusEnum::class,
        'is_stock_deducted' => 'boolean',
        'source_type' => OrderOptionSourceTypeEnum::class,
        // 다중 통화 컬럼 (JSON)
        'mc_unit_price' => 'array',
        'mc_additional_options_total' => 'array',
        'mc_subtotal_price' => 'array',
        'mc_product_coupon_discount_amount' => 'array',
        'mc_order_coupon_discount_amount' => 'array',
        'mc_coupon_discount_amount' => 'array',
        'mc_code_discount_amount' => 'array',
        'mc_subtotal_points_used_amount' => 'array',
        'mc_subtotal_earned_points_amount' => 'array',
        'mc_subtotal_deposit_used_amount' => 'array',
        'mc_subtotal_tax_amount' => 'array',
        'mc_subtotal_tax_free_amount' => 'array',
        'mc_final_amount' => 'array',
        'mc_subtotal_cash_equivalent_amount' => 'array',
    ];

    /**
     * 주문 관계
     *
     * @return BelongsTo 주문 모델과의 관계
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * 부모 옵션 관계 (self-referencing)
     *
     * @return BelongsTo 부모 옵션 모델과의 관계
     */
    public function parentOption(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_option_id');
    }

    /**
     * 자식 옵션 관계 (self-referencing)
     *
     * @return HasMany 자식 옵션 모델과의 관계
     */
    public function childOptions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_option_id');
    }

    /**
     * 수량 분할된 옵션 관계
     *
     * @return HasMany 분할 생성된 자식 옵션과의 관계
     */
    public function splitOptions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_option_id')
            ->where('source_type', OrderOptionSourceTypeEnum::SPLIT);
    }

    /**
     * 발송 수량 접근자
     *
     * 자신의 상태가 발송 이후이면 자신의 수량을, 그렇지 않으면
     * 분할된 자식 옵션 중 발송 상태인 수량을 합산합니다.
     *
     * @return int 발송 처리된 수량
     */
    public function getShippedQuantityAttribute(): int
    {
        // 자신의 상태가 발송 이후이면 자신의 수량 전체가 발송 수량
        if ($this->option_status->isShipped()) {
            return $this->quantity;
        }

        // 분할된 자식 옵션 중 발송 상태인 수량 합산
        $shippedValues = array_map(fn ($s) => $s->value, OrderStatusEnum::shippedStatuses());

        return (int) $this->splitOptions()
            ->whereIn('option_status', $shippedValues)
            ->sum('quantity');
    }

    /**
     * 상품 관계
     *
     * @return BelongsTo 상품 모델과의 관계
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * 상품 옵션 관계
     *
     * @return BelongsTo 상품 옵션 모델과의 관계
     */
    public function productOption(): BelongsTo
    {
        return $this->belongsTo(ProductOption::class, 'product_option_id');
    }

    /**
     * 교환 원본 옵션 관계
     *
     * @return BelongsTo 원본 옵션 모델과의 관계
     */
    public function sourceOption(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_option_id');
    }

    /**
     * 배송 관계
     *
     * @return HasMany 배송 모델과의 관계
     */
    public function shippings(): HasMany
    {
        return $this->hasMany(OrderShipping::class, 'order_option_id');
    }

    /**
     * 교환 상품 여부 확인
     *
     * @return bool 교환 상품 여부
     */
    public function isExchanged(): bool
    {
        return $this->source_type === OrderOptionSourceTypeEnum::EXCHANGE && $this->source_option_id !== null;
    }

    /**
     * 이 주문상품에 확정된 과세 종류를 반환합니다.
     *
     * 주문 시점에 기록한 값(`tax_status` 컬럼)을 쓰고, 그 컬럼이 없던 시절의 행은 상품 스냅샷의
     * 과세 종류로 떨어진다. 둘 다 읽을 수 없으면 과세로 본다(「없으면 과세」 규약).
     *
     * @return ProductTaxStatus 확정 과세 종류
     */
    public function getEffectiveTaxStatus(): ProductTaxStatus
    {
        if ($this->tax_status instanceof ProductTaxStatus) {
            return $this->tax_status;
        }

        $snapshotValue = $this->product_snapshot['tax_status'] ?? null;

        return (is_string($snapshotValue) ? ProductTaxStatus::tryFrom($snapshotValue) : null)
            ?? ProductTaxStatus::TAXABLE;
    }

    /**
     * 주문 시점 스냅샷 기준 단가 정가를 구합니다.
     *
     * 옵션 스냅샷에 정가가 있으면 그 값을, 없으면 상품 정가에 옵션 조정액을 더한다 — 판매가가
     * 조정액을 더해 저장되므로 정가도 같은 규칙이어야 한다(ProductOption::getListPrice,
     * CalculationSnapshotPresenter 와 같은 식). 조정액을 빼먹으면 블루(+3,000) 옵션의 정가가
     * 판매가보다 낮게 찍힌다(실측 2026-10-03: 정가 ¥4,000 / 판매가 ¥5,000).
     *
     * @return float|null 정가 (스냅샷에 정가 근거가 없으면 null)
     */
    public function getSnapshotListPrice(): ?float
    {
        return self::resolveListPriceFromSnapshots($this->option_snapshot ?? [], $this->product_snapshot ?? []);
    }

    /**
     * 옵션·상품 스냅샷으로 단가 정가를 구합니다 — 주문 상품 정가 규칙의 단일 원천.
     *
     * 옵션 스냅샷 정가가 있으면 그 값, 없으면 상품 정가 + 옵션 조정액이다. 상품 정가도 없으면 null.
     * 주문 상세 리소스(getSnapshotListPrice)와 클레임 비교 카드(CalculationSnapshotPresenter)가 함께 쓴다.
     *
     * @param  array  $optionSnapshot  옵션 스냅샷
     * @param  array  $productSnapshot  상품 스냅샷
     * @return float|null 정가 (근거가 없으면 null)
     */
    public static function resolveListPriceFromSnapshots(array $optionSnapshot, array $productSnapshot): ?float
    {
        if (isset($optionSnapshot['list_price'])) {
            return (float) $optionSnapshot['list_price'];
        }

        $productListPrice = $productSnapshot['list_price'] ?? null;
        if ($productListPrice === null) {
            return null;
        }

        return (float) $productListPrice + (float) ($optionSnapshot['price_adjustment'] ?? 0);
    }

    /**
     * 정가가 없으면 판매 단가(상품 판매가 + 옵션 조정액)로 대신한 단가 정가를 구합니다.
     *
     * 주문 상세가 정가 근거가 없을 때 판매 단가로 대신하는 것과 같은 규칙이다 — 클레임 비교 카드가 0 + 조정액을
     * 정가로 쓰면 같은 주문의 두 화면 값이 갈린다.
     *
     * @param  array  $optionSnapshot  옵션 스냅샷
     * @param  array  $productSnapshot  상품 스냅샷
     * @return float 정가 또는 판매 단가
     */
    public static function resolveListOrUnitPriceFromSnapshots(array $optionSnapshot, array $productSnapshot): float
    {
        return self::resolveListPriceFromSnapshots($optionSnapshot, $productSnapshot)
            ?? (float) ($productSnapshot['selling_price'] ?? 0) + (float) ($optionSnapshot['price_adjustment'] ?? 0);
    }

    /**
     * 할인 후 실결제 금액 계산
     *
     * @return float 실결제 금액
     */
    public function getActualPaymentAmount(): float
    {
        return $this->subtotal_price
            - $this->subtotal_discount_amount
            - $this->subtotal_points_used_amount
            - $this->subtotal_deposit_used_amount;
    }

    /**
     * 상품 리뷰 관계
     *
     * @return HasOne 상품 리뷰 모델과의 관계
     */
    public function review(): HasOne
    {
        return $this->hasOne(ProductReview::class, 'order_option_id');
    }

    /**
     * 구매 적립 마일리지 거래 관계
     *
     * 이 주문옵션에 대해 실제 발행된 구매 적립(purchase_earn) 거래입니다.
     * FK 없이 order_option_id 컬럼만 참조하며, 적립예정액의 실제 적립 여부 판정에 사용됩니다.
     *
     * @return HasMany 구매 적립 거래와의 관계
     */
    public function purchaseEarnTransactions(): HasMany
    {
        return $this->hasMany(MileageTransaction::class, 'order_option_id')
            ->where('type', MileageTransactionTypeEnum::PURCHASE_EARN->value);
    }
}
