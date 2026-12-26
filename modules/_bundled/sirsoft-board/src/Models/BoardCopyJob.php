<?php

namespace Modules\Sirsoft\Board\Models;

use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * 게시판 글 포함 복사 작업 모델 (1.3.3, 계획 S14)
 *
 * @property int $id
 * @property int|null $source_board_id
 * @property string $source_board_slug
 * @property array<string, string>|string|null $source_board_name
 * @property int|null $target_board_id
 * @property string $target_board_slug
 * @property array<string, string>|string|null $target_board_name
 * @property string $status
 * @property int $total_roots
 * @property int $processed_roots
 * @property int $snapshot_max_post_id
 * @property int $last_root_id
 * @property bool $target_is_active
 * @property array<string, int>|null $counts
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int|null $started_by
 * @property Carbon|null $started_at
 * @property Carbon|null $heartbeat_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $dismissed_at
 *
 * @since 1.3.3
 */
class BoardCopyJob extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    /** 실패 사유 — 원본 게시판이 지워졌다 */
    public const ERROR_SOURCE_DELETED = 'source_deleted';

    /** 실패 사유 — 30분 넘게 진행이 없다 */
    public const ERROR_STALLED = 'stalled';

    /** 실패 사유 — 복사 중 오류(파일 복사 실패 등) */
    public const ERROR_COPY = 'copy_error';

    /** 실패 사유 — 복사 작업을 큐에 넣지 못했다 */
    public const ERROR_QUEUE = 'queue_error';

    protected $table = 'board_copy_jobs';

    protected $fillable = [
        'source_board_id',
        'source_board_slug',
        'source_board_name',
        'target_board_id',
        'target_board_slug',
        'target_board_name',
        'status',
        'total_roots',
        'processed_roots',
        'snapshot_max_post_id',
        'last_root_id',
        'target_is_active',
        'counts',
        'error_code',
        'error_message',
        'started_by',
        'started_at',
        'heartbeat_at',
        'finished_at',
        'dismissed_at',
    ];

    /**
     * 속성 캐스팅
     *
     * @return array<string, string> 캐스팅 정의
     */
    protected function casts(): array
    {
        return [
            'source_board_id' => 'integer',
            'source_board_name' => 'array',
            'target_board_id' => 'integer',
            'target_board_name' => 'array',
            'total_roots' => 'integer',
            'processed_roots' => 'integer',
            'snapshot_max_post_id' => 'integer',
            'last_root_id' => 'integer',
            'target_is_active' => 'boolean',
            'counts' => 'array',
            'started_by' => 'integer',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'finished_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    /**
     * 진행 중(대기·진행)인지 반환합니다.
     *
     * @return bool 진행 중이면 true
     */
    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_RUNNING], true);
    }

    /**
     * 실패했는데 복사본 게시판을 지우지 못해 남아 있는지 반환합니다 (안내 문구가 갈린다).
     *
     * @return bool 남아 있으면 true
     */
    public function isTargetLeftBehind(): bool
    {
        return $this->status === self::STATUS_FAILED && $this->target_board_id !== null;
    }

    /**
     * 원본 게시판 이름을 현재 언어로 반환합니다.
     *
     * @return string 이름
     */
    public function localizedSourceName(): string
    {
        return (string) (LocalizedValue::pick($this->source_board_name) ?? $this->source_board_slug);
    }

    /**
     * 복사본 게시판 이름을 현재 언어로 반환합니다.
     *
     * @return string 이름
     */
    public function localizedTargetName(): string
    {
        return (string) (LocalizedValue::pick($this->target_board_name) ?? $this->target_board_slug);
    }
}
