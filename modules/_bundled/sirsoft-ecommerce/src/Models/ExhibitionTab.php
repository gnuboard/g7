<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 기획전 탭 모델
 *
 * 탭을 쓰는 기획전에서 구역의 위치가 된다. 기획전 저장 때 보낸 값으로 전체 교체된다.
 */
class ExhibitionTab extends Model
{
    protected $table = 'ecommerce_exhibition_tabs';

    protected $fillable = [
        'exhibition_id',
        'name',
        'sort_order',
    ];

    protected $casts = [
        'exhibition_id' => 'integer',
        'name' => AsUnicodeJson::class,
        'sort_order' => 'integer',
    ];

    /**
     * 소속 기획전 관계
     *
     * @return BelongsTo 기획전
     */
    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class, 'exhibition_id');
    }

    /**
     * 이 탭에 놓인 구역 관계 (순서대로)
     *
     * @return HasMany 구역
     */
    public function sections(): HasMany
    {
        return $this->hasMany(ExhibitionSection::class, 'exhibition_tab_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 요청 언어의 탭 이름을 반환합니다.
     *
     * @param  string|null  $locale  로케일 (null 이면 현재 로케일)
     * @return string 이름
     */
    public function getLocalizedName(?string $locale = null): string
    {
        return (string) (LocalizedValue::pick($this->name, $locale ?? app()->getLocale()) ?? '');
    }
}
