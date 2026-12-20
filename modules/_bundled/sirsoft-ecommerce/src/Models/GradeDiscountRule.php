<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 등급 상시할인 규칙 모델 (판매가 할인)
 *
 * 등급마다 규칙 여러 개(S3). 규칙 = 율 또는 정액 + 공통 조건(`DiscountConditionSet`).
 */
class GradeDiscountRule extends Model
{
    protected $table = 'ecommerce_grade_discount_rules';

    protected $fillable = [
        'grade_id',
        'name',
        'discount_type',
        'discount_value',
        'max_discount_amount',
        'conditions',
        'exclusive',
        'rounding',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'grade_id' => 'integer',
        'name' => AsUnicodeJson::class,
        'discount_value' => 'decimal:2',
        'max_discount_amount' => 'decimal:2',
        'conditions' => 'array',
        'exclusive' => 'boolean',
        'rounding' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * 등급 관계
     *
     * @return BelongsTo 등급
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(MemberGrade::class, 'grade_id');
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
}
