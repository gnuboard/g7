<?php

namespace Modules\Sirsoft\Board\Http\Requests\Concerns;

use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;

/**
 * 글 작성과 수정 요청에 게시판의 글 추가 항목 규칙을 더합니다 (요청 키 `post_fields.{항목 키}`).
 *
 * 사용자 화면과 관리자 화면의 네 요청이 같은 규칙을 쓴다. 회원, 비회원, 관리자를 가리지 않는다.
 */
trait ValidatesPostFields
{
    /**
     * 글 추가 항목의 검증 규칙을 반환합니다.
     *
     * @param  Board|null  $board  게시판
     * @param  bool  $updating  수정 요청인지 여부
     * @return array<string, array<int, mixed>> 검증 규칙 (항목이 없는 게시판이면 빈 배열)
     */
    protected function postFieldRules(?Board $board, bool $updating = false): array
    {
        if ($board === null) {
            return [];
        }

        $post = $updating ? $this->postBeingUpdated($board) : null;

        // 없는 글의 수정 요청이다 — 404 는 컨트롤러가 낸다
        return $updating && $post === null ? [] : app(PostFields::class)->rules($board, $post, $this->all());
    }

    /**
     * 글 추가 항목의 검증 문구(속성 이름 또는 형식 오류 문구)를 반환합니다.
     *
     * @param  string  $kind  attributes | messages
     * @return array<string, string> 요청 속성 경로 => 문구
     */
    protected function postFieldTexts(string $kind): array
    {
        $board = app(BoardRepositoryInterface::class)->findBySlug((string) $this->route('slug'));
        if (! $board) {
            return [];
        }

        $fields = app(PostFields::class);

        return $kind === 'messages' ? $fields->messages($board) : $fields->attributes($board);
    }

    /**
     * 수정하는 글을 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return Post|null 글 (없으면 null)
     */
    protected function postBeingUpdated(Board $board): ?Post
    {
        $id = $this->route('id');

        return is_numeric($id) ? app(PostRepositoryInterface::class)->find($board->slug, (int) $id) : null;
    }
}
