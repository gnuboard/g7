<?php

namespace Modules\Sirsoft\Board\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 게시판 그룹 접근 명단 행
 *
 * 그룹의 접근 제한이 켜져 있을 때 그룹 게시판을 볼 수 있는 대상이다.
 * `subject_type` 은 `user`(회원 ID) 또는 `role`(역할 ID)이다.
 *
 * @property int $id
 * @property int $board_group_id
 * @property string $subject_type
 * @property int $subject_id
 */
class BoardGroupAccess extends Model
{
    /** 대상 종류: 회원 */
    public const SUBJECT_USER = 'user';

    /** 대상 종류: 역할 */
    public const SUBJECT_ROLE = 'role';

    /**
     * 테이블명
     */
    protected $table = 'board_group_access';

    /**
     * 대량 할당 가능한 속성
     */
    protected $fillable = [
        'board_group_id',
        'subject_type',
        'subject_id',
        'created_by',
    ];

    /**
     * 속성 캐스팅
     *
     * @return array<string, mixed> 캐스팅 정의
     */
    protected function casts(): array
    {
        return [
            'board_group_id' => 'integer',
            'subject_id' => 'integer',
        ];
    }

    /**
     * 그룹 관계
     *
     * @return BelongsTo 그룹 관계
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(BoardGroup::class, 'board_group_id');
    }
}
