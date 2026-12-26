<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionSectionFactory;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionSectionType;

/**
 * 기획전 구역 모델
 *
 * 종류(본문·이미지·상품 묶음·쿠폰)마다 쓰는 칸이 다르다. 가둔 스타일(`content_css`)과 운영자 원문 스타일(`source_css`)은
 * 응답에 기본으로 싣지 않는다(`$hidden`) — 공개 응답은 스타일 파일 주소로, 관리자 응답은 원문을 본문 앞에 되살려 준다.
 */
class ExhibitionSection extends Model
{
    use HasFactory;

    protected $table = 'ecommerce_exhibition_sections';

    protected $fillable = [
        'exhibition_id',
        'exhibition_tab_id',
        'type',
        'sort_order',
        'title',
        'content',
        'content_css',
        'source_css',
        'scope_key',
        'initial_count',
        'link_url',
        'link_new_window',
    ];

    protected $casts = [
        'exhibition_id' => 'integer',
        'exhibition_tab_id' => 'integer',
        'type' => ExhibitionSectionType::class,
        'sort_order' => 'integer',
        'title' => AsUnicodeJson::class,
        'content' => AsUnicodeJson::class,
        'content_css' => AsUnicodeJson::class,
        'source_css' => AsUnicodeJson::class,
        'initial_count' => 'integer',
        'link_new_window' => 'boolean',
    ];

    protected $hidden = [
        'content_css',
        'source_css',
    ];

    /**
     * 이 모델의 팩토리 인스턴스를 반환합니다.
     *
     * @return ExhibitionSectionFactory 팩토리
     */
    protected static function newFactory(): ExhibitionSectionFactory
    {
        return ExhibitionSectionFactory::new();
    }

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
     * 위치 탭 관계 (null 이면 공통 구역)
     *
     * @return BelongsTo 탭
     */
    public function tab(): BelongsTo
    {
        return $this->belongsTo(ExhibitionTab::class, 'exhibition_tab_id');
    }

    /**
     * 상품 묶음의 상품 연결 관계 (진열 순서대로)
     *
     * @return HasMany 상품 연결
     */
    public function productLinks(): HasMany
    {
        return $this->hasMany(ExhibitionProduct::class, 'exhibition_section_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 쿠폰 구역의 쿠폰 연결 관계 (진열 순서대로)
     *
     * @return HasMany 쿠폰 연결
     */
    public function couponLinks(): HasMany
    {
        return $this->hasMany(ExhibitionCoupon::class, 'exhibition_section_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 이미지 구역의 이미지 관계 (section_pc·section_mobile)
     *
     * @return HasMany 이미지
     */
    public function images(): HasMany
    {
        return $this->hasMany(ExhibitionImage::class, 'exhibition_section_id');
    }

    /**
     * 요청 언어의 묶음 제목을 반환합니다 (비어 있으면 빈 문자열).
     *
     * @param  string|null  $locale  로케일
     * @return string 제목
     */
    public function getLocalizedTitle(?string $locale = null): string
    {
        return trim((string) (LocalizedValue::pick($this->title, $locale ?? app()->getLocale()) ?? ''));
    }

    /**
     * 사용자 화면 본문 감싸개에 붙일 가둠 클래스 이름 (`gxs-{열쇠}`).
     *
     * @return string 클래스 이름
     */
    public function scopeClass(): string
    {
        return 'gxs-'.$this->scope_key;
    }
}
