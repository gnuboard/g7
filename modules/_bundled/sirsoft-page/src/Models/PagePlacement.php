<?php

namespace Modules\Sirsoft\Page\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sirsoft\Page\Database\Factories\PagePlacementFactory;
use Modules\Sirsoft\Page\Enums\PlacementEmptyLocale;

/**
 * 페이지 화면 노출 배치 — 운영자가 페이지를 사이트 화면의 자리(사용자 템플릿 확장점)에 올린 한 줄.
 *
 * 자리 키(`position`)는 자리 레지스트리에 등록되지 않은 값도 남는다. 등록되지 않은 자리의 행은 지우지 않고 공개 응답에서만 뺀다.
 */
class PagePlacement extends Model
{
    use HasFactory;

    /**
     * 접는 높이(px) 입력 하한
     */
    public const MAX_HEIGHT_MIN = 80;

    /**
     * 접는 높이(px) 입력 상한
     */
    public const MAX_HEIGHT_MAX = 4000;

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'is_active' => ['label_key' => 'sirsoft-page::activity_log.fields.placement_is_active', 'type' => 'boolean'],
        'show_title' => ['label_key' => 'sirsoft-page::activity_log.fields.placement_show_title', 'type' => 'boolean'],
        'show_more_link' => ['label_key' => 'sirsoft-page::activity_log.fields.placement_show_more_link', 'type' => 'boolean'],
        'max_height' => ['label_key' => 'sirsoft-page::activity_log.fields.placement_max_height', 'type' => 'text'],
        'empty_locale' => ['label_key' => 'sirsoft-page::activity_log.fields.placement_empty_locale', 'type' => 'text'],
    ];

    /**
     * 테이블명
     *
     * @var string
     */
    protected $table = 'page_placements';

    /**
     * 대량 할당 가능한 속성
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'position',
        'page_id',
        'sort_order',
        'is_active',
        'show_title',
        'show_more_link',
        'max_height',
        'empty_locale',
        'created_by',
        'updated_by',
    ];

    /**
     * 팩토리 클래스를 반환합니다.
     *
     * @return PagePlacementFactory 배치 팩토리
     */
    protected static function newFactory(): PagePlacementFactory
    {
        return PagePlacementFactory::new();
    }

    /**
     * 속성 캐스팅
     *
     * @return array<string, string> 속성명 => 캐스트 타입
     */
    protected function casts(): array
    {
        return [
            'page_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'show_title' => 'boolean',
            'show_more_link' => 'boolean',
            'max_height' => 'integer',
            'empty_locale' => PlacementEmptyLocale::class,
        ];
    }

    /**
     * 노출할 페이지와의 관계를 정의합니다.
     *
     * @return BelongsTo<Page, PagePlacement> 노출할 페이지 관계
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }
}
