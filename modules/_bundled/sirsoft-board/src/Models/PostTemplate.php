<?php

namespace Modules\Sirsoft\Board\Models;

use App\Casts\AsUnicodeJson;
use App\Models\User;
use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sirsoft\Board\Database\Factories\PostTemplateFactory;
use Modules\Sirsoft\Board\Enums\PostTemplateContentMode;

/**
 * 게시판 글쓰기 양식
 *
 * 게시판마다 양식을 여러 개 두고, 그중 하나를 기본 양식으로 지정해 글쓰기 본문에 미리 깝니다.
 * 운영자 설정(`boards.allow_post_template_choice`)이 켜지면 회원이 다른 양식을 골라 부를 수도 있습니다.
 *
 * 기본 양식은 게시판당 최대 1개입니다 — DB 유니크 제약이 아니라
 * `PostTemplateService` 가 한 트랜잭션에서 보장합니다(NULL 다중 허용 꼴을 만들지 않으려고).
 *
 * 양식은 글·댓글과 달리 이력을 남길 대상이 아니라 설정의 일부이므로 소프트 삭제를 두지 않습니다.
 */
class PostTemplate extends Model
{
    use HasFactory;

    /**
     * 테이블명
     */
    protected $table = 'board_post_templates';

    /**
     * 기본키
     */
    protected $primaryKey = 'id';

    /**
     * 타임스탬프 사용 여부
     */
    public $timestamps = true;

    /**
     * 팩토리 생성
     *
     * @return PostTemplateFactory 양식 팩토리
     */
    protected static function newFactory(): PostTemplateFactory
    {
        return PostTemplateFactory::new();
    }

    /**
     * 대량 할당 가능한 속성
     */
    protected $fillable = [
        'board_id',
        'name',
        'content',
        'content_mode',
        'is_default',
        'is_active',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    /**
     * 속성 캐스팅
     *
     * @return array<string, mixed> 캐스팅 정의
     */
    protected function casts(): array
    {
        return [
            // 게시판 이름과 같은 방식 — 한글이 \uXXXX 로 저장되지 않게 AsUnicodeJson 을 쓴다.
            'name' => AsUnicodeJson::class,
            'content_mode' => PostTemplateContentMode::class,
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * 게시판과의 관계를 정의합니다.
     *
     * @return BelongsTo 게시판 관계
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }

    /**
     * 생성자와의 관계를 정의합니다.
     *
     * @return BelongsTo 생성자 관계
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * 수정자와의 관계를 정의합니다.
     *
     * @return BelongsTo 수정자 관계
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * 사용 중인 양식만 조회하는 스코프입니다.
     *
     * @param  Builder  $query  쿼리 빌더
     * @return Builder 쿼리 빌더
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * 표시 순서대로 조회하는 스코프입니다.
     *
     * 같은 sort_order 끼리는 id 오름차순으로 — 관리자 표와 글쓰기 드롭다운이 같은 순서를 보게 합니다.
     *
     * @param  Builder  $query  쿼리 빌더
     * @return Builder 쿼리 빌더
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * 지정된 로케일의 양식 이름 반환
     *
     * @param  string|null  $locale  로케일 (null 이면 현재 로케일)
     * @return string 해당 로케일의 양식 이름
     */
    public function getLocalizedName(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();

        if (! is_array($this->name)) {
            return (string) $this->name;
        }

        // 요청 언어 → 사이트 기본 언어 → 영어 → 첫 값 (공개 #148)
        return LocalizedValue::pick($this->name, $locale) ?? '';
    }

    /**
     * 현재 로케일의 양식 이름 반환
     *
     * @return Attribute 로케일 폴백이 적용된 양식 이름 접근자
     */
    protected function localizedName(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getLocalizedName()
        );
    }
}
