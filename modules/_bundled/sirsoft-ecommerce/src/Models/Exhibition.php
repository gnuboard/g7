<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use App\Casts\AsUnicodeJson;
use App\Support\LocalizedValue;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionAfterEnd;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionStatus;

/**
 * 기획전 모델
 *
 * 기획전 하나는 머리 정보(제목·부제·기간·조회수)와 배너, 운영자가 쌓는 구역 목록(`sections`)으로 이루어진다.
 *
 * 노출 판정은 두 갈래로 나눈다 — 사용자에게 보이는가({@see self::scopePubliclyVisible()}: 노출 켬 · 시작함 ·
 * 끝나지 않았거나 종료 표시로 남김)와 지금 진행 중인가({@see self::scopeOngoing()}·{@see self::isOngoingAt()}: 시작했고 끝나지
 * 않음 — 종료 표시로 남은 기획전은 포함하지 않는다). 나중에 기획전 할인을 붙일 때 후자만 쓴다.
 */
class Exhibition extends Model
{
    use HasFactory;

    protected $table = 'ecommerce_exhibitions';

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'slug' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.exhibition_slug', 'type' => 'text'],
        'exhibition_category_id' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.exhibition_category_id', 'type' => 'number'],
        'starts_at' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.exhibition_starts_at', 'type' => 'text'],
        'ends_at' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.exhibition_ends_at', 'type' => 'text'],
        'after_end' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.exhibition_after_end', 'type' => 'text'],
        'is_visible' => ['label_key' => 'sirsoft-ecommerce::activity_log.fields.is_visible', 'type' => 'boolean'],
    ];

    protected $fillable = [
        'slug',
        'exhibition_category_id',
        'title',
        'subtitle',
        'starts_at',
        'ends_at',
        'after_end',
        'is_visible',
        'view_count',
        'style_version',
        'created_by',
    ];

    protected $casts = [
        'exhibition_category_id' => 'integer',
        'title' => AsUnicodeJson::class,
        'subtitle' => AsUnicodeJson::class,
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'after_end' => ExhibitionAfterEnd::class,
        'is_visible' => 'boolean',
        'view_count' => 'integer',
        'style_version' => 'integer',
        'created_by' => 'integer',
    ];

    /**
     * 이 모델의 팩토리 인스턴스를 반환합니다.
     *
     * @return ExhibitionFactory 팩토리
     */
    protected static function newFactory(): ExhibitionFactory
    {
        return ExhibitionFactory::new();
    }

    /**
     * 기획전 분류 관계
     *
     * @return BelongsTo 분류
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExhibitionCategory::class, 'exhibition_category_id');
    }

    /**
     * 탭 관계 (순서대로)
     *
     * @return HasMany 탭
     */
    public function tabs(): HasMany
    {
        return $this->hasMany(ExhibitionTab::class, 'exhibition_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 구역 관계 (위치·순서대로)
     *
     * @return HasMany 구역
     */
    public function sections(): HasMany
    {
        return $this->hasMany(ExhibitionSection::class, 'exhibition_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 상품 연결 관계 (모든 묶음)
     *
     * @return HasMany 상품 연결
     */
    public function productLinks(): HasMany
    {
        return $this->hasMany(ExhibitionProduct::class, 'exhibition_id');
    }

    /**
     * 기획전 자체 이미지 관계 (대표 이미지·배너 — 이미지 구역 이미지는 제외)
     *
     * @return HasMany 이미지
     */
    public function images(): HasMany
    {
        return $this->hasMany(ExhibitionImage::class, 'exhibition_id')->whereNull('exhibition_section_id');
    }

    /**
     * 지금(또는 주어진 시각) 진행 상태를 계산합니다.
     *
     * @param  CarbonInterface|null  $at  기준 시각 (null 이면 지금)
     * @return ExhibitionStatus 상태
     */
    public function status(?CarbonInterface $at = null): ExhibitionStatus
    {
        $at ??= now();

        if ($this->starts_at !== null && $this->starts_at->greaterThan($at)) {
            return ExhibitionStatus::SCHEDULED;
        }
        if ($this->ends_at !== null && $this->ends_at->lessThan($at)) {
            return ExhibitionStatus::ENDED;
        }

        return ExhibitionStatus::ONGOING;
    }

    /**
     * 주어진 시각에 진행 중인지 판정합니다 — 시작했고 끝나지 않음 (노출 여부와 무관).
     *
     * @param  CarbonInterface  $at  기준 시각
     * @return bool 진행 중이면 true
     */
    public function isOngoingAt(CarbonInterface $at): bool
    {
        return $this->status($at) === ExhibitionStatus::ONGOING;
    }

    /**
     * 사용자에게 보이는 기획전만 남깁니다 — 노출 켬 · 시작함 · (끝나지 않음 또는 종료 표시로 남김).
     *
     * @param  Builder  $query  대상 쿼리
     * @return Builder 좁혀진 쿼리
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        $now = now();

        return $query->where($this->qualifyColumn('is_visible'), true)
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('starts_at'))->orWhere($this->qualifyColumn('starts_at'), '<=', $now))
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('ends_at'))
                ->orWhere($this->qualifyColumn('ends_at'), '>=', $now)
                ->orWhere($this->qualifyColumn('after_end'), ExhibitionAfterEnd::SHOW_ENDED->value));
    }

    /**
     * 지금 진행 중인 기획전만 남깁니다 — 시작했고 끝나지 않음(종료 표시로 남은 기획전 제외, 노출 여부는 보지 않음).
     *
     * @param  Builder  $query  대상 쿼리
     * @return Builder 좁혀진 쿼리
     */
    public function scopeOngoing(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('starts_at'))->orWhere($this->qualifyColumn('starts_at'), '<=', $now))
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('ends_at'))->orWhere($this->qualifyColumn('ends_at'), '>=', $now));
    }

    /**
     * 이 기획전이 지금 사용자에게 보이는지 판정합니다 (스코프와 같은 조건).
     *
     * @return bool 보이면 true
     */
    public function isPubliclyVisible(): bool
    {
        if (! $this->is_visible) {
            return false;
        }

        return match ($this->status()) {
            ExhibitionStatus::SCHEDULED => false,
            ExhibitionStatus::ONGOING => true,
            ExhibitionStatus::ENDED => $this->after_end === ExhibitionAfterEnd::SHOW_ENDED,
        };
    }

    /**
     * 요청 언어의 제목을 반환합니다.
     *
     * @param  string|null  $locale  로케일
     * @return string 제목
     */
    public function getLocalizedTitle(?string $locale = null): string
    {
        return (string) (LocalizedValue::pick($this->title, $locale ?? app()->getLocale()) ?? '');
    }

    /**
     * 요청 언어의 부제를 반환합니다 (없으면 빈 문자열).
     *
     * @param  string|null  $locale  로케일
     * @return string 부제
     */
    public function getLocalizedSubtitle(?string $locale = null): string
    {
        return (string) (LocalizedValue::pick($this->subtitle, $locale ?? app()->getLocale()) ?? '');
    }
}
