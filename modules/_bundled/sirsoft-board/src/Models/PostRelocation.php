<?php

namespace Modules\Sirsoft\Board\Models;

use App\Support\LocalizedValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Sirsoft\Board\Enums\RelocationAction;

/**
 * 게시글 이동·복사 기록 모델
 *
 * 원글과 함께 간 답변글마다 한 행이다. 원 게시판이 지워져도 표시할 수 있도록 이름과 슬러그 사본을 함께 둔다.
 *
 * @property int $id
 * @property RelocationAction $action
 * @property int $post_id
 * @property int|null $source_post_id
 * @property int|null $from_board_id
 * @property string $from_board_slug
 * @property array<string, string>|string|null $from_board_name
 * @property int $to_board_id
 * @property int|null $actor_id
 * @property string $actor_name
 * @property Carbon|null $created_at
 *
 * @since 1.3.3
 */
class PostRelocation extends Model
{
    /** 기록은 고치지 않으므로 수정 시각을 두지 않는다 */
    public const UPDATED_AT = null;

    protected $table = 'board_post_relocations';

    protected $fillable = [
        'action',
        'post_id',
        'source_post_id',
        'from_board_id',
        'from_board_slug',
        'from_board_name',
        'to_board_id',
        'actor_id',
        'actor_name',
        'created_at',
    ];

    /**
     * 속성 캐스팅
     *
     * @return array<string, string> 캐스팅 정의
     */
    protected function casts(): array
    {
        return [
            'action' => RelocationAction::class,
            'post_id' => 'integer',
            'source_post_id' => 'integer',
            'from_board_id' => 'integer',
            'from_board_name' => 'array',
            'to_board_id' => 'integer',
            'actor_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * 처리 당시의 원 게시판 이름을 지금 언어로 반환합니다.
     *
     * @return string 게시판 이름 (이름이 없으면 슬러그)
     */
    public function localizedFromBoardName(): string
    {
        $name = $this->from_board_name;
        $picked = is_array($name) ? LocalizedValue::pick($name) : $name;

        return is_string($picked) && $picked !== '' ? $picked : $this->from_board_slug;
    }
}
