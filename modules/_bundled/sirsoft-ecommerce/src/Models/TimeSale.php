<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Support\LocalizedValue;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 타임세일 모델 (판매가 할인)
 *
 * 상태(예정·진행·종료)는 저장하지 않고 시각으로 계산한다(S35).
 */
class TimeSale extends Model
{
    use SoftDeletes;

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_ONGOING = 'ongoing';

    public const STATUS_ENDED = 'ended';

    /** @var string 소진 동작 — 한정 수량이 다 팔린 상품을 세일 목록에서 숨기고 세일가를 멈춘다 (저장값은 종전 `end_sale`) */
    public const SOLD_OUT_HIDE = 'end_sale';

    /** @var string 소진 동작 — 한정 수량이 다 팔린 상품을 세일 목록에 두고 원래 가격으로 판다 */
    public const SOLD_OUT_REGULAR_PRICE = 'regular_price';

    protected $table = 'ecommerce_time_sales';

    /**
     * 활동 로그 변경 감지 대상 필드
     *
     * @var array<string, array<string, string>>
     */
    public static array $activityLogFields = [
        'name' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.time_sale_name', 'type' => 'json'],
        'starts_at' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.starts_at', 'type' => 'datetime'],
        'ends_at' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.ends_at', 'type' => 'datetime'],
        'is_visible' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.is_visible', 'type' => 'boolean'],
    ];

    protected $fillable = [
        'name',
        'description',
        'starts_at',
        'ends_at',
        'is_visible',
        'discount_type',
        'grade_rates',
        'conditions',
        'exclusive',
        'coupon_blocked',
        'quota_mode',
        'sold_out_action',
        'per_user_limit',
        'allow_guest',
        'badge_text',
        'notify_enabled',
        'started_processed_at',
        'ended_processed_at',
        'rounding',
        'created_by',
    ];

    protected $casts = [
        'name' => AsUnicodeJson::class,
        'description' => AsUnicodeJson::class,
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_visible' => 'boolean',
        'grade_rates' => 'array',
        'conditions' => 'array',
        'exclusive' => 'boolean',
        'coupon_blocked' => 'boolean',
        'per_user_limit' => 'integer',
        'allow_guest' => 'boolean',
        'badge_text' => AsUnicodeJson::class,
        'notify_enabled' => 'boolean',
        'started_processed_at' => 'datetime',
        'ended_processed_at' => 'datetime',
        'rounding' => 'array',
        'created_by' => 'integer',
    ];

    /**
     * 세일 상품 관계
     *
     * @return HasMany 세일 상품
     */
    public function products(): HasMany
    {
        return $this->hasMany(TimeSaleProduct::class, 'time_sale_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 시작 알림 신청 관계
     *
     * @return HasMany 신청
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TimeSaleSubscription::class, 'time_sale_id');
    }

    /**
     * 현재 로케일 이름을 반환합니다.
     *
     * @param  string|null  $locale  로케일
     * @return string 이름
     */
    public function getLocalizedName(?string $locale = null): string
    {
        return LocalizedValue::pick($this->name, $locale ?? app()->getLocale()) ?? '';
    }

    /**
     * 주어진 시각의 상태를 반환합니다.
     *
     * @param  CarbonInterface|null  $at  기준 시각 (기본 지금)
     * @return string upcoming|ongoing|ended
     */
    public function status(?CarbonInterface $at = null): string
    {
        $at ??= now();
        if ($this->starts_at !== null && $at->lt($this->starts_at)) {
            return self::STATUS_UPCOMING;
        }
        if ($this->ends_at !== null && $at->gte($this->ends_at)) {
            return self::STATUS_ENDED;
        }

        return self::STATUS_ONGOING;
    }

    /**
     * 진행 중인 세일만 남깁니다(시작 ≤ 지금 < 끝).
     *
     * @param  Builder  $query  쿼리
     * @param  CarbonInterface|null  $at  기준 시각
     * @return Builder 좁힌 쿼리
     */
    public function scopeOngoingAt(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return $query->where($this->qualifyColumn('starts_at'), '<=', $at)->where($this->qualifyColumn('ends_at'), '>', $at);
    }

    /**
     * 등급별 추가 할인(정율)의 율을 반환합니다(세일가·율에 추가로 얹는다 — 4-F-2).
     *
     * @param  int|null  $gradeId  등급 ID
     * @return float 추가율(%)
     */
    public function gradeExtraRate(?int $gradeId): float
    {
        $row = $this->gradeExtraFor($gradeId);

        return $row !== null && $row['discount_type'] === 'rate' ? $row['value'] : 0.0;
    }

    /**
     * 등급별 추가 할인 줄을 반환합니다 — 줄마다 율(`rate`)·1개당 정액(`amount`)을 섞어 쓴다.
     *
     * 옛 줄(`{grade_id, rate}`)은 율 줄이다. 최대 할인액(`max_discount_amount`)은 줄마다 추가 할인의 상한이다(비우면 무제한).
     *
     * @param  int|null  $gradeId  등급 ID
     * @return array{discount_type: string, value: float, max_discount_amount: float|null, grade_id: int|null}|null 줄 — 없거나 값이 0 이하면 null
     */
    public function gradeExtraFor(?int $gradeId): ?array
    {
        if ($gradeId === null) {
            return null;
        }
        foreach ((array) $this->grade_rates as $row) {
            if (! is_array($row) || (int) ($row['grade_id'] ?? 0) !== $gradeId) {
                continue;
            }
            $parsed = ExhibitionDiscount::parseRow($row);

            return $parsed !== null && $parsed['value'] > 0 ? $parsed : null;
        }

        return null;
    }
}
