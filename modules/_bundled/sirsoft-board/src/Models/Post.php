<?php

namespace Modules\Sirsoft\Board\Models;

use App\Extension\HookManager;
use App\Helpers\InlineMediaPolicy;
use App\Models\User;
use App\Search\Contracts\FulltextSearchable;
use App\Support\HtmlImageExtractor;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\TriggerType;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;

/**
 * 게시글 모델
 *
 * board_posts 단일 테이블 사용. board_id 컬럼으로 게시판 구분.
 */
class Post extends Model implements FulltextSearchable
{
    use HasFactory, Searchable, SoftDeletes;

    /** @var array<string, array> 활동 로그 추적 필드 */
    public static array $activityLogFields = [
        'category' => ['label_key' => 'sirsoft-board::activity_log.fields.category', 'type' => 'text'],
        'title' => ['label_key' => 'sirsoft-board::activity_log.fields.title', 'type' => 'text'],
        'content_mode' => ['label_key' => 'sirsoft-board::activity_log.fields.content_mode', 'type' => 'text'],
        'is_notice' => ['label_key' => 'sirsoft-board::activity_log.fields.is_notice', 'type' => 'boolean'],
        'is_secret' => ['label_key' => 'sirsoft-board::activity_log.fields.is_secret', 'type' => 'boolean'],
        'status' => ['label_key' => 'sirsoft-board::activity_log.fields.status', 'type' => 'enum', 'enum' => PostStatus::class],
    ];

    /**
     * 테이블명
     */
    protected $table = 'board_posts';

    /**
     * 기본키
     *
     * 단일 PK(id). id는 AUTO_INCREMENT로 전역 유일.
     */
    protected $primaryKey = 'id';

    /**
     * 타임스탬프 사용 여부
     */
    public $timestamps = true;

    /**
     * API 응답에서 숨길 속성
     */
    protected $hidden = ['password'];

    /**
     * 대량 할당 가능한 속성
     */
    protected $fillable = [
        'board_id',
        'category',
        'title',
        'content',
        'content_mode',
        'content_thumbnail_url',
        'user_id',
        'author_name',
        'password',
        'ip_address',
        'is_notice',
        'is_secret',
        'status',
        'trigger_type',
        'action_logs',
        'view_count',
        'parent_id',
        'depth',
        'replies_count',
        'comments_count',
        'attachments_count',
        'scrap_count',
        'reaction_counts',
    ];

    /**
     * 속성 캐스팅
     *
     * @return array<string, string> 컬럼별 캐스팅 규칙
     */
    protected function casts(): array
    {
        return [
            'board_id' => 'integer',
            'content_mode' => 'string',
            'trigger_type' => TriggerType::class,
            'is_notice' => 'boolean',
            'is_secret' => 'boolean',
            'status' => PostStatus::class,
            'action_logs' => 'array',
            'view_count' => 'integer',
            'depth' => 'integer',
            'replies_count' => 'integer',
            'comments_count' => 'integer',
            'attachments_count' => 'integer',
            'scrap_count' => 'integer',
            // 반응 유형별 개수 (키는 유형 ID 문자열, 예: {"1":18,"2":2})
            'reaction_counts' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * 모델 이벤트 등록
     *
     * 본문 첫 내부 이미지 URL 캐시(content_thumbnail_url)는 저장 시점에만 계산한다 —
     * 목록 쿼리는 content 를 SELECT 하지 않으므로(컬럼 프루닝) 조회 시점 파싱이 불가하다.
     * Service 가 아닌 모델 saving 이벤트에 두는 이유: 시더·테스트의 Post::create() 직접
     * 호출과 이커머스 문의 훅 리스너 경유 경로까지 누락 없이 커버되는 유일 지점이기 때문.
     *
     * @return void 반환값 없음
     */
    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            if ($post->exists && ! $post->isDirty('content') && ! $post->isDirty('content_mode')) {
                return;
            }

            // text 모드 본문은 이스케이프되어 렌더된다(상세에 이미지 미표시) — 리터럴
            // img 마크업을 캐시하면 목록 썸네일만 떠서 상세와 어긋나므로 추출하지 않는다.
            if ($post->content_mode !== 'html') {
                $post->content_thumbnail_url = null;

                return;
            }

            $content = (string) $post->content;

            // 확장이 후보를 대체(CDN prefix 승격 등)하거나 차단(null)할 수 있는 필터 훅.
            // 특정 에디터 확장에 의존하지 않는다 — 페이로드는 일반 HTML 파싱 결과뿐이다.
            $value = HookManager::applyFilters(
                'sirsoft-board.post.filter_content_thumbnail',
                HtmlImageExtractor::firstInternal($content),
                $post,
                HtmlImageExtractor::candidates($content)
            );

            // 필터 반환값 방어 — 비문자열/빈 값/컬럼 상한 초과는 null(후보 없음)로 강등
            $post->content_thumbnail_url = is_string($value) && $value !== '' && mb_strlen($value) <= 1000
                ? $value
                : null;
        });
    }

    /**
     * 게시판과의 관계를 정의합니다.
     *
     * @return BelongsTo 게시판 모델과의 관계
     * @return BelongsTo<Board, Post>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }

    /**
     * 작성자와의 관계를 정의합니다 (회원).
     *
     * @return BelongsTo 작성자 모델과의 관계
     * @return BelongsTo<User, Post>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * 항목 값 테이블에서 이 모델을 가리키는 소유자 종류를 반환합니다 (비회원 작성자 항목의 값).
     *
     * @return string 소유자 종류
     */
    public function fieldOwnerType(): string
    {
        return GuestAuthorFields::OWNER_POST;
    }

    /**
     * 부모 게시글과의 관계를 정의합니다 (답글용).
     *
     * @return BelongsTo 부모 게시글과의 관계
     * @return BelongsTo<Post, Post>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * 답글 목록과의 관계를 정의합니다.
     *
     * board_id 조건은 Eager loading 호환을 위해 관계에서 제외하고
     * Repository의 Eager loading 클로저에서 명시적으로 전달합니다.
     *
     * @return HasMany 답글 목록과의 관계
     * @return HasMany<Post>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * 댓글 목록과의 관계를 정의합니다.
     *
     * board_id 조건은 Eager loading 호환을 위해 관계에서 제외하고
     * Repository의 Eager loading 클로저에서 명시적으로 전달합니다.
     *
     * @return HasMany 댓글 목록과의 관계
     * @return HasMany<Comment>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id')
            ->with(['user', 'parent']);
    }

    /**
     * 첨부파일 목록과의 관계를 정의합니다.
     *
     * board_id 조건은 Eager loading 호환을 위해 관계에서 제외하고
     * Repository의 Eager loading 클로저에서 명시적으로 전달합니다.
     *
     * @return HasMany 첨부파일 목록과의 관계
     * @return HasMany<Attachment>
     */
    public function attachments(): HasMany
    {
        // 본문 미디어(예약 컬렉션)는 본문의 일부라 첨부 목록에 넣지 않는다 — contentMedia() 로 따로 본다
        return $this->hasMany(Attachment::class, 'post_id')
            ->whereNotIn('collection', Attachment::RESERVED_COLLECTIONS)
            ->orderBy('order');
    }

    /**
     * 글 링크(board_post_links) 목록과의 관계를 정의합니다.
     *
     * 글 안 순서(sort_order)대로 돌려준다. 응답에 실을 때는 PostContentGate 로 본문 열람 가능 여부를 먼저 본다.
     *
     * @return HasMany<PostLink> 링크 목록과의 관계
     */
    public function links(): HasMany
    {
        return $this->hasMany(PostLink::class, 'post_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * 본문 미디어(편집기 본문에 넣은 이미지·동영상·오디오)와의 관계를 정의합니다.
     *
     * 첨부 목록·첨부 개수·목록 썸네일에 들지 않는다. 서빙은 본문 미디어 경로(글 읽기 권한·비밀·삭제·블라인드 게이트)가 맡는다.
     *
     * @return HasMany<Attachment> 본문 미디어 관계
     */
    public function contentMedia(): HasMany
    {
        return $this->hasMany(Attachment::class, 'post_id')
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->orderBy('order');
    }

    /**
     * 목록 썸네일용 첫 번째 이미지 첨부파일과의 관계를 정의합니다.
     *
     * 전체 attachments를 eager loading하는 대신 이미지 1건만 가져와 성능을 확보합니다.
     * 미리보기로 보여 줄 수 있는 일반 이미지(InlineMediaPolicy)만 고릅니다 — SVG 처럼 미리보기를 막은
     * 형식을 고르면 목록 썸네일이 깨진다(미리보기 400, 2026-10-07 실측).
     *
     * @return HasOne 첫 번째 일반 이미지 첨부 관계
     */
    public function thumbnailAttachment(): HasOne
    {
        return $this->hasOne(Attachment::class, 'post_id')
            ->whereIn('mime_type', InlineMediaPolicy::RASTER_IMAGE_MIME_TYPES)
            ->whereNotIn('collection', Attachment::RESERVED_COLLECTIONS)
            ->orderBy('order');
    }

    /**
     * 신규 게시글 여부를 확인합니다.
     *
     * @return bool 신규 게시글 여부
     */
    public function isNew(): bool
    {
        if (! $this->created_at) {
            return false;
        }

        // board relation이 로드되어 있으면 해당 설정 사용, 없으면 기본값 24시간
        $newDisplayHours = $this->relationLoaded('board')
            ? ($this->board->new_display_hours ?? 24)
            : 24;

        return $this->created_at->greaterThan(now()->subHours($newDisplayHours));
    }

    // ─── Scout 조건부 Searchable (외부 검색엔진용) ──────────

    /**
     * 외부 검색엔진(Meilisearch 등) 사용 시에만 검색 인덱스에 포함합니다.
     *
     * MySQL FULLTEXT는 board_posts에 이미 적용되어 있으며, 외부 검색엔진 플러그인
     * 설치 시 자동 활용됩니다.
     *
     * @return bool
     */
    public function shouldBeSearchable(): bool
    {
        return config('scout.driver') !== 'mysql-fulltext';
    }

    /**
     * MySQL FULLTEXT 엔진에서는 인덱스 업데이트가 불필요합니다.
     *
     * @return bool
     */
    public function searchIndexShouldBeUpdated(): bool
    {
        $default = config('scout.driver') !== 'mysql-fulltext';

        return HookManager::applyFilters(
            'sirsoft-board.search.post.index_should_update',
            $default,
            $this
        );
    }

    /**
     * 검색 인덱스용 배열을 반환합니다.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'content' => $this->content,
        ];
    }

    // ─── FulltextSearchable 구현 ─────────────────────────

    /**
     * FULLTEXT 검색 대상 컬럼 목록을 반환합니다.
     *
     * @return array<string>
     */
    public function searchableColumns(): array
    {
        return ['title', 'content'];
    }

    /**
     * 컬럼별 검색 가중치를 반환합니다.
     *
     * @return array<string, float>
     */
    public function searchableWeights(): array
    {
        return [
            'title' => 2.0,
            'content' => 1.0,
        ];
    }
}
