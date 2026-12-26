<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Models\User;
use App\Search\Contracts\FulltextSearchable;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponFirstPurchaseTrigger;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\DecimalTrim;

/**
 * 쿠폰 모델
 */
class Coupon extends Model implements FulltextSearchable
{
    use HasFactory;
    use Searchable;
    use SoftDeletes;

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'target_type' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.target_type', 'type' => 'enum', 'enum' => CouponTargetType::class],
        'discount_type' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.discount_type', 'type' => 'enum', 'enum' => CouponDiscountType::class],
        'discount_value' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.discount_value', 'type' => 'currency'],
        'discount_max_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.discount_max_amount', 'type' => 'currency'],
        'min_order_amount' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.min_order_amount', 'type' => 'currency'],
        'issue_method' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.issue_method', 'type' => 'enum', 'enum' => CouponIssueMethod::class],
        'issue_condition' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.issue_condition', 'type' => 'enum', 'enum' => CouponIssueCondition::class],
        'issue_status' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.issue_status', 'type' => 'enum', 'enum' => CouponIssueStatus::class],
        'total_quantity' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.total_quantity', 'type' => 'number'],
        'per_user_limit' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.per_user_limit', 'type' => 'number'],
        'valid_type' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.valid_type', 'type' => 'text'],
        'valid_days' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.valid_days', 'type' => 'number'],
        'valid_from' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.valid_from', 'type' => 'datetime'],
        'valid_to' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.valid_to', 'type' => 'datetime'],
        'issue_from' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.issue_from', 'type' => 'datetime'],
        'issue_to' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.issue_to', 'type' => 'datetime'],
        'is_combinable' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.is_combinable', 'type' => 'boolean'],
        'first_purchase_trigger_status' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.first_purchase_trigger_status', 'type' => 'enum', 'enum' => CouponFirstPurchaseTrigger::class],
        'notify_enabled' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.notify_enabled', 'type' => 'boolean'],
        'notify_marketing_only' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.notify_marketing_only', 'type' => 'boolean'],
        'show_in_product_price' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.show_in_product_price', 'type' => 'boolean'],
    ];

    /** 쿠폰별 발급 알림 종류의 접두 */
    public const NOTIFICATION_TYPE_PREFIX = 'coupon_issued.';

    protected $table = 'ecommerce_promotion_coupons';

    protected $fillable = [
        'name',
        'description',
        'target_type',
        'discount_type',
        'discount_value',
        'discount_max_amount',
        'min_order_amount',
        'issue_method',
        'issue_condition',
        'first_purchase_trigger_status',
        'issue_status',
        'total_quantity',
        'issued_count',
        'per_user_limit',
        'valid_type',
        'valid_days',
        'valid_from',
        'valid_to',
        'issue_from',
        'issue_to',
        'is_combinable',
        'target_scope',
        'notify_enabled',
        'notify_marketing_only',
        'target_grade_ids',
        'conditions',
        'periodic_cycle',
        'allow_on_sale_discounted',
        'show_in_product_price',
        'created_by',
    ];

    /**
     * 직렬화에서 숨기는 컬럼
     *
     * 회원 받기 목록(`UserCouponService::getDownloadableCoupons()`)이 모델을 그대로 회원에게 직렬화하므로
     * 운영 설정(첫구매 발급 시점·알림 사용·광고성 여부)을 내보내지 않는다. 관리자 응답은 `CouponResource` 가 명시해 싣는다.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'first_purchase_trigger_status',
        'notify_enabled',
        'notify_marketing_only',
        'show_in_product_price',
    ];

    protected $casts = [
        'name' => AsUnicodeJson::class,
        'description' => AsUnicodeJson::class,
        'target_type' => CouponTargetType::class,
        'discount_type' => CouponDiscountType::class,
        'discount_value' => 'decimal:2',
        'discount_max_amount' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
        'issue_method' => CouponIssueMethod::class,
        'issue_condition' => CouponIssueCondition::class,
        'issue_status' => CouponIssueStatus::class,
        'total_quantity' => 'integer',
        'issued_count' => 'integer',
        'per_user_limit' => 'integer',
        'valid_days' => 'integer',
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
        'issue_from' => 'datetime',
        'issue_to' => 'datetime',
        'is_combinable' => 'boolean',
        'target_scope' => CouponTargetScope::class,
        'notify_enabled' => 'boolean',
        'notify_marketing_only' => 'boolean',
        'target_grade_ids' => 'array',
        'conditions' => 'array',
        'periodic_cycle' => 'array',
        'allow_on_sale_discounted' => 'boolean',
        'show_in_product_price' => 'boolean',
    ];

    /**
     * 모델의 배열/JSON 변환 시 자동 포함되는 접근자
     *
     * @var array<string>
     */
    protected $appends = [
        'benefit_formatted',
    ];

    // ==================== Relations ====================

    /**
     * 발급 내역 관계
     *
     * @return HasMany 발급 내역 모델과의 관계
     */
    public function issues(): HasMany
    {
        return $this->hasMany(CouponIssue::class, 'coupon_id');
    }

    /**
     * 적용 상품 관계 (포함)
     *
     * @return BelongsToMany 상품 모델과의 관계
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'ecommerce_promotion_coupon_products', 'coupon_id', 'product_id')
            ->withPivot('type');
    }

    /**
     * 포함 상품 관계
     *
     * @return BelongsToMany 포함된 상품 모델과의 관계
     */
    public function includedProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'ecommerce_promotion_coupon_products', 'coupon_id', 'product_id')
            ->wherePivot('type', 'include');
    }

    /**
     * 제외 상품 관계
     *
     * @return BelongsToMany 제외된 상품 모델과의 관계
     */
    public function excludedProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'ecommerce_promotion_coupon_products', 'coupon_id', 'product_id')
            ->wherePivot('type', 'exclude');
    }

    /**
     * 적용 카테고리 관계
     *
     * @return BelongsToMany 카테고리 모델과의 관계
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'ecommerce_promotion_coupon_categories', 'coupon_id', 'category_id')
            ->withPivot('type');
    }

    /**
     * 포함 카테고리 관계
     *
     * @return BelongsToMany 포함된 카테고리 모델과의 관계
     */
    public function includedCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'ecommerce_promotion_coupon_categories', 'coupon_id', 'category_id')
            ->wherePivot('type', 'include');
    }

    /**
     * 제외 카테고리 관계
     *
     * @return BelongsToMany 제외된 카테고리 모델과의 관계
     */
    public function excludedCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'ecommerce_promotion_coupon_categories', 'coupon_id', 'category_id')
            ->wherePivot('type', 'exclude');
    }

    /**
     * 등록자 관계
     *
     * @return BelongsTo 사용자 모델과의 관계
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ==================== Auto issue / Notification ====================

    /**
     * 첫구매 쿠폰의 발급 시점을 반환합니다. 저장값이 비어 있으면 구매확정입니다.
     *
     * @return CouponFirstPurchaseTrigger 발급 시점
     */
    public function firstPurchaseTrigger(): CouponFirstPurchaseTrigger
    {
        return CouponFirstPurchaseTrigger::fromStored($this->first_purchase_trigger_status);
    }

    /**
     * 활동 로그 변경 비교용 스냅샷을 반환합니다. 응답에서 숨긴 칸(`$hidden`)도 담는다.
     *
     * `toArray()` 는 `$hidden` 을 빼므로 그대로 쓰면 발급 시점·발급 알림 칸의 이전 값이 null 로 기록된다.
     *
     * @return array<string, mixed> 스냅샷
     */
    public function toActivitySnapshot(): array
    {
        return (clone $this)->makeVisible($this->getHidden())->toArray();
    }

    /**
     * 이 쿠폰 전용 발급 알림 종류(type)를 반환합니다.
     *
     * @return string 알림 종류 (`coupon_issued.{쿠폰ID}`)
     */
    public function notificationType(): string
    {
        return self::NOTIFICATION_TYPE_PREFIX.$this->id;
    }

    /**
     * 이 쿠폰 전용 발급 알림 훅 이름을 반환합니다. 쿠폰마다 훅을 나눠 발급 1건에 큐 작업이 1건만 생기게 한다.
     *
     * @return string 훅 이름
     */
    public function notificationHook(): string
    {
        return 'sirsoft-ecommerce.coupon.notify_issued.'.$this->id;
    }

    // ==================== Accessors ====================

    /**
     * 다국어 쿠폰명 반환
     *
     * @param  string|null  $locale  로케일 (기본: 현재 로케일)
     * @return string 쿠폰명
     */
    public function getLocalizedName(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();

        return LocalizedValue::pick($this->name, $locale, anyAsLast: false) ?? '';
    }

    /**
     * 다국어 설명 반환
     *
     * @param  string|null  $locale  로케일 (기본: 현재 로케일)
     * @return string|null 설명
     */
    public function getLocalizedDescription(?string $locale = null): ?string
    {
        if (! $this->description) {
            return null;
        }
        $locale = $locale ?? app()->getLocale();

        return LocalizedValue::pick($this->description, $locale, anyAsLast: false);
    }

    /**
     * 최대 할인액이 걸려 있는지 반환합니다 — 빈칸과 0 은 무제한이다.
     *
     * 칸이 소수 형변환이라 0 이 "0.00"(참)으로 읽히므로 숫자로 비교한다.
     *
     * @return bool 상한이 있으면 true
     */
    private function hasDiscountCap(): bool
    {
        return (float) ($this->discount_max_amount ?? 0) > 0;
    }

    /**
     * 혜택 금액 포맷팅 반환
     *
     * @return string 포맷팅된 혜택 금액 (예: "정률 20% (최대 15,000원)")
     */
    public function getBenefitFormattedAttribute(): string
    {
        if ($this->discount_type === CouponDiscountType::FIXED) {
            // 정액에도 최대 할인액이 있으면 함께 보인다
            return $this->hasDiscountCap()
                ? __($this->fixedBenefitKey(true), [
                    'amount' => ecommerce_format_price($this->discount_value),
                    'max' => ecommerce_format_price($this->discount_max_amount),
                ])
                : __($this->fixedBenefitKey(false), [
                    'amount' => ecommerce_format_price($this->discount_value),
                ]);
        }

        // 정률
        if ($this->hasDiscountCap()) {
            return __('sirsoft-ecommerce::messages.coupons.benefit_rate_with_max_format', [
                'rate' => DecimalTrim::trim($this->discount_value),
                'max' => ecommerce_format_price($this->discount_max_amount),
            ]);
        }

        return __('sirsoft-ecommerce::messages.coupons.benefit_rate_format', [
            'rate' => DecimalTrim::trim($this->discount_value),
        ]);
    }

    /**
     * 정액 할인 문구의 번역 키를 반환합니다. 상품금액 쿠폰은 수량만큼 깎이므로 「상품 1개당」 문구를 쓴다.
     *
     * @param  bool  $withMax  최대 할인액을 함께 보일지
     * @return string 번역 키
     */
    private function fixedBenefitKey(bool $withMax): string
    {
        return 'sirsoft-ecommerce::messages.coupons.benefit_fixed_'
            .($this->target_type === CouponTargetType::PRODUCT_AMOUNT ? 'per_item_' : '')
            .($withMax ? 'with_max_format' : 'format');
    }

    /**
     * 통화별 혜택 금액 포맷 맵을 반환합니다.
     *
     * benefit_formatted 와 동일한 i18n 템플릿을 쓰되, 정액 할인액·정률 최대금액을
     * 통화별 환산값으로 렌더한다(정률 % 자체는 통화 무관). 상품상세 쿠폰 칩·모달이
     * 선택 통화로 베네핏을 표시할 때 사용한다(KRW 고정 결함 D4 해소).
     *
     * @param  CurrencyConversionService  $converter  통화 환산 서비스
     * @return array<string, string> 통화코드 => 포맷 문자열 (예: {'KRW': '1,000원 할인', 'USD': '$0.85 할인'})
     */
    public function buildMultiCurrencyBenefitFormatted(CurrencyConversionService $converter): array
    {
        $result = [];

        if ($this->discount_type === CouponDiscountType::FIXED) {
            // 정액: 할인액을 통화별 환산(환율 미설정 통화는 convertToMultiCurrency 가 자동 제외)
            $maxes = $this->hasDiscountCap() ? $converter->convertToMultiCurrency(BaseMoney::tidy($this->discount_max_amount)) : [];
            foreach ($converter->convertToMultiCurrency(BaseMoney::tidy($this->discount_value ?? 0)) as $code => $amount) {
                $result[$code] = isset($maxes[$code])
                    ? __($this->fixedBenefitKey(true), [
                        'amount' => $amount['formatted'],
                        'max' => $maxes[$code]['formatted'],
                    ])
                    : __($this->fixedBenefitKey(false), [
                        'amount' => $amount['formatted'],
                    ]);
            }

            return $result;
        }

        // 정률: % 는 통화 무관. 최대 할인 금액만 통화별 환산.
        if ($this->hasDiscountCap()) {
            foreach ($converter->convertToMultiCurrency(BaseMoney::tidy($this->discount_max_amount)) as $code => $max) {
                $result[$code] = __('sirsoft-ecommerce::messages.coupons.benefit_rate_with_max_format', [
                    'rate' => DecimalTrim::trim($this->discount_value),
                    'max' => $max['formatted'],
                ]);
            }

            return $result;
        }

        // 정률(최대금액 없음): 전 통화 동일 문자열. 기본 통화 코드 1건만 채워 폴백 기준 제공.
        $result[$converter->getDefaultCurrency()] = __('sirsoft-ecommerce::messages.coupons.benefit_rate_format', [
            'rate' => DecimalTrim::trim($this->discount_value),
        ]);

        return $result;
    }

    /**
     * 유효기간 포맷팅 반환
     *
     * 저장값은 UTC 라 그대로 찍으면 사이트 자정으로 받은 시작일이 하루 이르게 보인다 — 사이트 시간대 날짜로 찍는다.
     *
     * @return string 포맷팅된 유효기간
     */
    public function getValidPeriodFormattedAttribute(): string
    {
        if ($this->valid_type === 'days_from_issue') {
            return trans_choice('sirsoft-ecommerce::messages.coupons.valid_days_format', (int) $this->valid_days, [
                'days' => $this->valid_days,
            ]);
        }

        if ($this->valid_from && $this->valid_to) {
            return TimezoneHelper::toSiteDateString($this->valid_from).' ~ '.TimezoneHelper::toSiteDateString($this->valid_to);
        }

        if ($this->valid_from) {
            return TimezoneHelper::toSiteDateString($this->valid_from).' ~';
        }

        if ($this->valid_to) {
            return '~ '.TimezoneHelper::toSiteDateString($this->valid_to);
        }

        return '-';
    }

    /**
     * 발급기간 포맷팅 반환
     *
     * @return string 포맷팅된 발급기간
     */
    public function getIssuePeriodFormattedAttribute(): string
    {
        if ($this->issue_from && $this->issue_to) {
            return TimezoneHelper::toSiteDateString($this->issue_from).' ~ '.TimezoneHelper::toSiteDateString($this->issue_to);
        }

        if ($this->issue_from) {
            return TimezoneHelper::toSiteDateString($this->issue_from).' ~';
        }

        if ($this->issue_to) {
            return '~ '.TimezoneHelper::toSiteDateString($this->issue_to);
        }

        return __('sirsoft-ecommerce::messages.coupons.issue_period_unlimited');
    }

    /**
     * 발급수량 포맷팅 반환
     *
     * @return string 포맷팅된 발급수량 (예: "3/5" 또는 "3/무제한")
     */
    public function getIssueCountFormattedAttribute(): string
    {
        if ($this->total_quantity === null) {
            return $this->issued_count.'/'.__('sirsoft-ecommerce::messages.coupons.unlimited');
        }

        return $this->issued_count.'/'.$this->total_quantity;
    }

    /**
     * 유효기간 설정이 만료일을 계산할 수 있는 상태인지 확인
     *
     * valid_days 는 nullable 컬럼이라 (valid_type=days_from_issue, valid_days=NULL) 조합이
     * 저장될 수 있습니다. 그대로 발급하면 만료일이 발급 시각과 같아져 사실상 즉시 만료된
     * 쿠폰이 조용히 나갑니다. 발급 전에 이 조합을 걸러내기 위한 판정입니다.
     *
     * @return bool 만료일 계산이 가능한 설정이면 true
     */
    public function hasResolvableValidity(): bool
    {
        if ($this->valid_type !== 'days_from_issue') {
            return true;
        }

        return is_numeric($this->valid_days) && (int) $this->valid_days > 0;
    }

    /**
     * 발급 가능 여부 확인
     *
     * @return bool 발급 가능 여부
     */
    public function isIssuable(): bool
    {
        // 발급 중단 상태
        if ($this->issue_status !== CouponIssueStatus::ISSUING) {
            return false;
        }

        // 발급 수량 초과
        if ($this->total_quantity !== null && $this->issued_count >= $this->total_quantity) {
            return false;
        }

        // 유효기간 미설정 (발급일 기준인데 일수가 비어 있음)
        if (! $this->hasResolvableValidity()) {
            return false;
        }

        // 발급 기간 확인
        $now = now();
        if ($this->issue_from && $now->lt($this->issue_from)) {
            return false;
        }
        if ($this->issue_to && $now->gt($this->issue_to)) {
            return false;
        }

        return true;
    }

    // ==================== Scopes ====================

    /**
     * 발급중 쿠폰 스코프
     *
     * @param  Builder  $query  쿼리 빌더
     * @return Builder 필터링된 쿼리 빌더
     */
    public function scopeIssuing(Builder $query): Builder
    {
        return $query->where('issue_status', CouponIssueStatus::ISSUING);
    }

    /**
     * 발급중단 쿠폰 스코프
     *
     * @param  Builder  $query  쿼리 빌더
     * @return Builder 필터링된 쿼리 빌더
     */
    public function scopeStopped(Builder $query): Builder
    {
        return $query->where('issue_status', CouponIssueStatus::STOPPED);
    }

    /**
     * 적용대상별 스코프
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  string  $type  적용대상 타입
     * @return Builder 필터링된 쿼리 빌더
     */
    public function scopeByTargetType(Builder $query, string $type): Builder
    {
        return $query->where('target_type', $type);
    }

    /**
     * 발급방법별 스코프
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  string  $method  발급방법
     * @return Builder 필터링된 쿼리 빌더
     */
    public function scopeByIssueMethod(Builder $query, string $method): Builder
    {
        return $query->where('issue_method', $method);
    }

    /**
     * 발급조건별 스코프
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  string  $condition  발급조건
     * @return Builder 필터링된 쿼리 빌더
     */
    public function scopeByIssueCondition(Builder $query, string $condition): Builder
    {
        return $query->where('issue_condition', $condition);
    }

    // ─── FulltextSearchable 구현 ─────────────────────────

    /**
     * FULLTEXT 검색 대상 컬럼 목록을 반환합니다.
     *
     * @return array<string> 검색 대상 컬럼 이름 목록
     */
    public function searchableColumns(): array
    {
        return ['name', 'description'];
    }

    /**
     * 컬럼별 검색 가중치를 반환합니다.
     *
     * @return array<string, float> 컬럼별 검색 가중치
     */
    public function searchableWeights(): array
    {
        return [
            'name' => 2.0,
            'description' => 1.0,
        ];
    }

    /**
     * MySQL FULLTEXT 엔진에서는 인덱스 업데이트가 불필요합니다.
     *
     * @return bool 검색 인덱스를 갱신해야 하면 true
     */
    public function searchIndexShouldBeUpdated(): bool
    {
        $default = config('scout.driver') !== 'mysql-fulltext';

        return HookManager::applyFilters(
            'sirsoft-ecommerce.search.coupon.index_should_update',
            $default,
            $this
        );
    }

    /**
     * 검색 인덱스용 배열을 반환합니다.
     *
     * @return array<string, mixed> 검색 인덱스에 넣을 값
     */
    public function toSearchableArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
        ];
    }
}
