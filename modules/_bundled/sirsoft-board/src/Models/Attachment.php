<?php

namespace Modules\Sirsoft\Board\Models;

use App\Helpers\InlineMediaPolicy;
use App\Models\User;
use App\Support\AssetUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * 첨부파일 모델
 *
 * board_attachments 단일 테이블 사용. board_id 컬럼으로 게시판 구분.
 * board_id=0: 임시 업로드 (게시글 저장 완료 시 실제 board_id로 업데이트)
 *
 * @property int $id
 * @property int $board_id
 * @property int|null $post_id
 * @property string|null $temp_key
 * @property string $hash
 * @property string $original_filename
 * @property string $stored_filename
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property int $size
 * @property string $collection
 * @property string|null $field_key
 * @property int $order
 * @property array|null $meta
 * @property int|null $created_by
 * @property string|null $guest_owner_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string $download_url
 * @property-read string|null $preview_url
 * @property-read bool $is_image
 * @property-read string $size_formatted
 */
class Attachment extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * 본문 미디어(편집기 본문에 넣은 이미지·동영상) 컬렉션.
     *
     * 첨부 목록에 보이지 않고 첨부 개수 상한에도 세지 않는다. 일반 첨부 업로드(`UploadAttachmentRequest`)는
     * 이 이름을 쓸 수 없다 — 클라이언트가 컬렉션 이름을 정하면 상한을 피해 갈 수 있다.
     */
    public const COLLECTION_CONTENT_MEDIA = 'content_media';

    /**
     * 글 추가 항목의 파일·이미지 컬렉션 — 어느 항목인지는 `field_key` 에 있다.
     */
    public const COLLECTION_POST_FIELD = 'post_field';

    /**
     * 일반 첨부 업로드가 쓸 수 없는 예약 컬렉션 — 첨부 개수 상한 집계에서도 뺀다.
     *
     * @var array<int, string>
     */
    public const RESERVED_COLLECTIONS = [self::COLLECTION_CONTENT_MEDIA, self::COLLECTION_POST_FIELD];

    /**
     * 테이블명
     */
    protected $table = 'board_attachments';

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
     * 대량 할당 가능한 속성
     */
    protected $fillable = [
        'board_id',
        'post_id',
        'temp_key',
        'hash',
        'original_filename',
        // 첨부 파일 설명 (게시판의 파일 설명 사용이 켜졌을 때 글 저장 본문으로 받는다). download_count 는 원자적 증가로만 바꾼다.
        'description',
        'stored_filename',
        'disk',
        'path',
        'mime_type',
        'size',
        'collection',
        // 글 추가 항목의 파일이면 항목 키
        'field_key',
        'order',
        'meta',
        'created_by',
        'guest_owner_hash',
        'trigger_type',
    ];

    /**
     * 직렬화에서 숨길 속성
     *
     * 비회원 소유 증명 해시는 응답(첨부 목록·업로드 응답·메타)에 싣지 않는다 — 해시라도 소유 판정 재료다.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'guest_owner_hash',
    ];

    /**
     * 속성 캐스팅
     *
     * @return array
     */
    protected function casts(): array
    {
        return [
            'board_id' => 'integer',
            'size' => 'integer',
            'order' => 'integer',
            'download_count' => 'integer',
            'meta' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * 모델 부트 메서드
     *
     * @return void
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Attachment $attachment) {
            if (empty($attachment->hash)) {
                $attachment->hash = self::generateUniqueHash();
            }
        });
    }

    /**
     * 고유한 해시를 생성합니다.
     *
     * @return string 생성된 고유 해시
     */
    protected static function generateUniqueHash(): string
    {
        do {
            $hash = Str::random(12);
        } while (self::withTrashed()->where('hash', $hash)->exists());

        return $hash;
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
     * 게시글과의 관계를 정의합니다.
     *
     * @return BelongsTo 게시글 관계
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }

    /**
     * 업로더와의 관계를 정의합니다.
     *
     * @return BelongsTo 업로더 사용자 관계
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * 다운로드 URL 반환 (API 서빙 URL)
     *
     * @return string 다운로드 URL
     */
    public function getDownloadUrlAttribute(): string
    {
        $boardSlug = $this->relationLoaded('board')
            ? $this->board->slug
            : Board::find($this->board_id)?->slug;

        // route() 생성은 빈 슬러그(미해석 board)에서 예외가 되므로 문자열 조립을 유지한다
        // — 빈 슬러그 허용은 AttachmentPreviewUrlTest 가 고정한 기존 계약이다.
        //
        // 마운트 접두사는 손조립이 놓치는 축이다. 코어 형제(`App\Models\Attachment`)가
        // 같은 사유로 이미 `AssetUrl::basePrefix()` 를 붙였는데 이 확장만 빠져 있었다 —
        // 소비 지점이 `Img.src` 라 라우터를 거치지 않아 접두사를 붙일 주체가 여기밖에
        // 없고, 하위 폴더 배치에서는 오류 없이 첨부가 전부 깨진다.
        return AssetUrl::basePrefix().'/api/modules/sirsoft-board/boards/'.$boardSlug.'/attachment/'.$this->hash;
    }

    /**
     * 이미지 미리보기 URL 반환
     *
     * @return string|null 미리보기 URL 또는 null
     */
    public function getPreviewUrlAttribute(): ?string
    {
        if (! $this->is_image) {
            return null;
        }

        $boardSlug = $this->relationLoaded('board')
            ? $this->board->slug
            : Board::find($this->board_id)?->slug;

        return $this->previewUrlForSlug((string) $boardSlug);
    }

    /**
     * 슬러그가 이미 해석된 컨텍스트의 미리보기 URL 조립 단일 지점.
     *
     * 목록 직렬화(PostResource)처럼 slug 를 라우트/관계에서 이미 알고 있어
     * Board::find() 재조회(N+1)를 피해야 하는 호출측이 사용합니다.
     *
     * 브라우저 <img src> 는 Authorization 헤더를 실을 수 없으므로, 비밀글·삭제글
     * 첨부를 열람 권한자 화면에 표시할 때는 한시 서명 URL 을 발급한다($signed).
     * 서명 URL 은 게이트를 통과한 응답 직렬화 시점에만 발급되고(PostResource),
     * 서빙 엔드포인트가 유효 서명을 허용한다 — 무서명 게이트는 종전과 동일.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $signed  한시 서명 URL 발급 여부 (비밀글·삭제글 <img> 렌더용)
     * @return string 미리보기 URL
     */
    public function previewUrlForSlug(string $slug, bool $signed = false): string
    {
        return self::previewUrlFor($slug, (string) $this->hash, $signed);
    }

    /**
     * 슬러그와 첨부 해시만으로 미리보기 URL 을 조립합니다.
     *
     * 모델 인스턴스가 없는 호출측(캐시에서 해시만 꺼내 응답 시점에 URL 을 만드는 최근글 목록 —
     * 서명 URL 은 30분 한시라 24시간 공용 캐시에 담을 수 없다)을 위한 자리입니다.
     * 조립 규칙은 {@see previewUrlForSlug()} 와 같은 한 지점입니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $hash  첨부 해시
     * @param  bool  $signed  한시 서명 URL 발급 여부
     * @return string 미리보기 URL
     */
    public static function previewUrlFor(string $slug, string $hash, bool $signed = false): string
    {
        if ($signed) {
            // 상대 서명 URL 은 요청의 base URL(마운트 접두사)을 벗긴 경로에 서명된다
            // (`RouteUrlGenerator::to()`). 검증도 base 를 뺀 `'/'.$request->path()` 로 다시
            // 조립하므로(`UrlGenerator::hasCorrectSignature()`), 접두사는 서명된 값 **밖**에
            // 붙인다 — 붙여도 서명은 성립하고, 붙이지 않으면 하위 폴더 설치에서 사이트 밖을 가리킨다.
            return AssetUrl::sitePath(URL::temporarySignedRoute(
                'api.modules.sirsoft-board.boards.attachment.preview',
                now()->addMinutes(self::SIGNED_PREVIEW_TTL_MINUTES),
                ['slug' => $slug, 'hash' => $hash],
                absolute: false
            ));
        }

        // route() 생성은 빈 슬러그(미해석 board)에서 예외가 되므로 문자열 조립을 유지한다
        // — 빈 슬러그 허용은 AttachmentPreviewUrlTest 가 고정한 기존 계약이다.
        //
        // 접두사 사유는 위 `getDownloadUrlAttribute` 와 같다.
        return AssetUrl::basePrefix().'/api/modules/sirsoft-board/boards/'.$slug.'/attachment/'.$hash.'/preview';
    }

    /**
     * 서명 preview URL 의 유효 시간(분).
     *
     * 상세 화면이 열려 있는 동안 썸네일이 유지될 만큼 길고,
     * URL 유출 시 노출 창을 좁힐 만큼 짧은 값.
     */
    public const SIGNED_PREVIEW_TTL_MINUTES = 30;

    /**
     * 인라인 표시 가능한 이미지 여부 확인
     *
     * 스크립트를 품을 수 있는 SVG 는 이미지가 아닌 파일로 취급한다 (InlineMediaPolicy — KVE-2026-2366).
     *
     * @return bool 래스터 이미지 여부
     */
    public function getIsImageAttribute(): bool
    {
        return InlineMediaPolicy::isInlineImage($this->mime_type);
    }

    /**
     * 파일 크기 포맷팅 (KB, MB 등)
     *
     * @return string 포맷된 파일 크기
     */
    public function getSizeFormattedAttribute(): string
    {
        $bytes = $this->size;
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2).' '.$units[$i];
    }
}
