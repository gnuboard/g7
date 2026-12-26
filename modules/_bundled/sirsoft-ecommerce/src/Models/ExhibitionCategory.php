<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 기획전 분류 모델
 *
 * 사용자 기획전 목록의 분류 탭에 쓰는, 운영자가 이름을 붙이는 목록이다(상품 분류와 무관).
 */
class ExhibitionCategory extends Model
{
    protected $table = 'ecommerce_exhibition_categories';

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'is_active' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.is_active', 'type' => 'boolean'],
        'sort_order' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.sort_order', 'type' => 'number'],
    ];

    protected $fillable = [
        'name',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'name' => AsUnicodeJson::class,
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * 이 분류의 기획전 관계
     *
     * @return HasMany 기획전
     */
    public function exhibitions(): HasMany
    {
        return $this->hasMany(Exhibition::class, 'exhibition_category_id');
    }

    /**
     * 요청 언어의 분류 이름을 반환합니다 (요청 언어 → 사이트 기본 언어 → 영어).
     *
     * @param  string|null  $locale  로케일 (null 이면 현재 로케일)
     * @return string 이름
     */
    public function getLocalizedName(?string $locale = null): string
    {
        return (string) (LocalizedValue::pick($this->name, $locale ?? app()->getLocale()) ?? '');
    }
}
