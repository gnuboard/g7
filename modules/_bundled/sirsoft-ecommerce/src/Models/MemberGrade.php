<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 회원등급 모델
 *
 * 구매 실적 기반 쇼핑 등급(최대 10개). `rank` 가 클수록 높은 등급이고, 가장 낮은 `rank` 가 강등의 바닥이다.
 * 회원별 현재 등급은 `UserGrade`(행이 없으면 가입 등급 `is_signup_default`)다.
 */
class MemberGrade extends Model
{
    protected $table = 'ecommerce_member_grades';

    /**
     * 활동 로그 변경 감지 대상 필드
     *
     * @var array<string, array<string, string>>
     */
    public static array $activityLogFields = [
        'name' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.grade_name', 'type' => 'json'],
        'rank' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.grade_rank', 'type' => 'number'],
        'is_signup_default' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.is_signup_default', 'type' => 'boolean'],
        'is_invite_only' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.is_invite_only', 'type' => 'boolean'],
        'transition_mode' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.transition_mode', 'type' => 'text'],
        'conditions' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.grade_conditions', 'type' => 'json'],
    ];

    protected $fillable = [
        'name',
        'rank',
        'badge_color',
        'badge_icon_spec',
        'benefit_text',
        'is_signup_default',
        'is_invite_only',
        'transition_mode',
        'condition_logic',
        'conditions',
        'earn_bonus_type',
        'earn_bonus_value',
        'shipping_benefit_type',
        'shipping_benefit_threshold',
        'shipping_benefit_overseas',
        'periodic_mileage',
        'promotion_mileage',
    ];

    protected $casts = [
        'name' => AsUnicodeJson::class,
        'rank' => 'integer',
        'badge_icon_spec' => 'array',
        'benefit_text' => AsUnicodeJson::class,
        'is_signup_default' => 'boolean',
        'is_invite_only' => 'boolean',
        'conditions' => 'array',
        'earn_bonus_value' => 'decimal:2',
        'shipping_benefit_threshold' => 'decimal:2',
        'shipping_benefit_overseas' => 'boolean',
        'periodic_mileage' => 'array',
        'promotion_mileage' => 'decimal:2',
    ];

    /**
     * 현재 로케일의 등급 이름을 반환합니다.
     *
     * @param  string|null  $locale  로케일 (기본: 현재 로케일)
     * @return string 이름
     */
    public function getLocalizedName(?string $locale = null): string
    {
        return LocalizedValue::pick($this->name, $locale ?? app()->getLocale()) ?? '';
    }

    /**
     * 현재 로케일의 혜택 안내문을 반환합니다.
     *
     * @param  string|null  $locale  로케일 (기본: 현재 로케일)
     * @return string|null 안내문
     */
    public function getLocalizedBenefitText(?string $locale = null): ?string
    {
        return LocalizedValue::pick($this->benefit_text, $locale ?? app()->getLocale(), anyAsLast: false);
    }

    /**
     * 등급 상시할인 규칙 관계
     *
     * @return HasMany 규칙 목록
     */
    public function discountRules(): HasMany
    {
        return $this->hasMany(GradeDiscountRule::class, 'grade_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 주문 정책 스냅샷에 남길 혜택 값을 반환합니다(4-H-2-b).
     *
     * @param  bool  $earnBonusOnOptionValue  상품별 적립값이 정해진 줄에도 등급 추가 적립을 얹는지(설정값)
     * @return array<string, mixed> 혜택 스냅샷
     */
    public function benefitsSnapshot(bool $earnBonusOnOptionValue): array
    {
        return [
            'earn_bonus_type' => $this->earn_bonus_type,
            'earn_bonus_value' => (float) $this->earn_bonus_value,
            'earn_bonus_on_option_value' => $earnBonusOnOptionValue,
            'shipping_benefit_type' => $this->shipping_benefit_type,
            'shipping_benefit_threshold' => $this->shipping_benefit_threshold !== null ? (float) $this->shipping_benefit_threshold : null,
            'shipping_benefit_overseas' => (bool) $this->shipping_benefit_overseas,
        ];
    }
}
