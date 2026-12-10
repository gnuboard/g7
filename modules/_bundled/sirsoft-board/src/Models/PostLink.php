<?php

namespace Modules\Sirsoft\Board\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 게시글 링크 모델
 *
 * board_post_links 테이블. 글 하나에 게시판 설정(link_count, 1~5) 만큼의 링크를 두고
 * 링크마다 클릭 수(click_count)를 센다. 클릭 수는 원자적 증가(PostLinkRepository::incrementClick)로만 바꾼다.
 */
class PostLink extends Model
{
    /**
     * 테이블명
     */
    protected $table = 'board_post_links';

    /**
     * 대량 할당 가능한 속성 (click_count 는 제외 — 저장 본문으로 클릭 수를 바꿀 수 없다)
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'board_id',
        'post_id',
        'sort_order',
        'url',
        'title',
    ];

    /**
     * 속성 캐스팅
     *
     * @return array<string, string> 캐스팅 정의
     */
    protected function casts(): array
    {
        return [
            'board_id' => 'integer',
            'post_id' => 'integer',
            'sort_order' => 'integer',
            'click_count' => 'integer',
        ];
    }

    /**
     * 이 링크가 속한 게시글과의 관계를 정의합니다.
     *
     * @return BelongsTo<Post, PostLink> 게시글 관계
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }

    /**
     * 화면에 보일 글자 (표시 이름이 비면 주소)
     *
     * @return string 표시 글자
     */
    public function displayText(): string
    {
        $title = trim((string) $this->title);

        return $title !== '' ? $title : (string) $this->url;
    }
}
