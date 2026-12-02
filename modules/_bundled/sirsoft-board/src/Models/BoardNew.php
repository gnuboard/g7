<?php

namespace Modules\Sirsoft\Board\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * 새글 모음 집계 행
 *
 * 전체 게시판의 새 글과 댓글을 한 줄씩 담아 시간순 통합 정렬·쪽나눔을 단일 인덱스로 끝낸다.
 * 대상은 라라벨 다형성 관례(`newable_type`·`newable_id`)로 글 또는 댓글 하나를 가리킨다.
 *
 * **이 모델은 상태를 들고 있지 않다.** `status`·`deleted_at`·`is_secret` 은 원본(글·댓글)에만 있고
 * 조회는 `whereHasMorph()` 로 원본을 본다 — 상태를 베끼면 동기화 지점이 늘고 한 곳만 빠지면 지운
 * 글이 목록에 남는다. 조회 스코프는 `BoardNewRepository` 가 소유하므로 모델에는 두지 않는다.
 *
 * `updated_at` 은 의미가 없다(집계 행은 만들고 지울 뿐 고치지 않는다) — `$timestamps` 를 끄고
 * `created_at` 만 쓴다. 그 값은 **원본이 쓰인 시각**이고 집계 행을 만든 시각이 아니다.
 *
 * @property int $id 집계 행 ID
 * @property int $board_id 게시판 ID
 * @property string $newable_type 대상 유형 (모델 클래스)
 * @property int $newable_id 대상 ID
 * @property int|null $user_id 작성자 회원 ID (비회원은 null)
 * @property \Illuminate\Support\Carbon|null $created_at 글·댓글이 쓰인 시각
 */
class BoardNew extends Model
{
    /**
     * 테이블 이름
     *
     * @var string
     */
    protected $table = 'board_new';

    /**
     * 자동 타임스탬프 사용 여부 — `created_at` 만 직접 채우므로 끈다.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * 대량 할당 허용 컬럼
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'board_id',
        'newable_type',
        'newable_id',
        'user_id',
        'created_at',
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
            'newable_id' => 'integer',
            'user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * 집계 행이 가리키는 대상 (게시글 또는 댓글).
     *
     * @return MorphTo 다형성 관계
     */
    public function newable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * 집계 행이 속한 게시판.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Board, BoardNew> 게시판 관계
     */
    public function board(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }
}
