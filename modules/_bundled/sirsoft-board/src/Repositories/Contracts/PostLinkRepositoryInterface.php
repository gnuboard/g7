<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\PostLink;

/**
 * 게시글 링크 Repository 인터페이스
 */
interface PostLinkRepositoryInterface
{
    /**
     * 글의 링크를 순서대로 조회합니다.
     *
     * @param  int  $postId  게시글 ID
     * @return Collection<int, PostLink> 링크 목록
     */
    public function getByPost(int $postId): Collection;

    /**
     * 글에 속한 링크 한 개를 조회합니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  int  $linkId  링크 ID
     * @return PostLink|null 링크 또는 null
     */
    public function findForPost(int $postId, int $linkId): ?PostLink;

    /**
     * 글의 링크 수를 셉니다.
     *
     * @param  int  $postId  게시글 ID
     * @return int 링크 수
     */
    public function countByPost(int $postId): int;

    /**
     * 저장 본문의 링크 목록으로 글의 링크를 맞춥니다.
     *
     * 같은 id 는 갱신(주소가 바뀌면 클릭 수 0), 본문에 없는 기존 행은 삭제, id 없는 항목은 새 행으로 만든다.
     *
     * @param  Post  $post  게시글
     * @param  array<int, array{id?: int|null, url: string, title?: string|null}>  $links  링크 목록 (순서 = 표시 순서)
     * @return void 반환값 없음
     */
    public function syncForPost(Post $post, array $links): void;

    /**
     * 링크 클릭 수를 1 올리고 올린 뒤의 값을 돌려줍니다 (updated_at 은 바꾸지 않는다).
     *
     * @param  int  $linkId  링크 ID
     * @return int 올린 뒤 클릭 수
     */
    public function incrementClick(int $linkId): int;

    /**
     * 여러 글의 링크를 지웁니다.
     *
     * @param  array<int, int>  $postIds  게시글 ID 목록
     * @return int 지운 행 수
     */
    public function deleteByPostIds(array $postIds): int;

    /**
     * 게시판의 링크를 모두 지웁니다 (게시판 영구 삭제 — 글보다 먼저 부른다).
     *
     * @param  int  $boardId  게시판 ID
     * @return int 지운 행 수
     */
    public function deleteByBoardId(int $boardId): int;

    /**
     * 글들의 링크가 속한 게시판을 바꿉니다 (글 이동, 클릭 수는 그대로).
     *
     * @param  array<int, int>  $postIds  게시글 ID 목록
     * @param  int  $boardId  대상 게시판 ID
     * @return int 바뀐 행 수
     *
     * @since 1.3.3
     */
    public function moveToBoardByPostIds(array $postIds, int $boardId): int;

    /**
     * 글의 링크를 다른 글로 복제합니다 (글 복사, 클릭 수는 0 에서 시작).
     *
     * @param  int  $sourcePostId  원본 글 ID
     * @param  Post  $target  복사본 글
     * @return int 복제한 링크 수
     *
     * @since 1.3.3
     */
    public function copyForPost(int $sourcePostId, Post $target): int;

    /**
     * 글들 가운데 링크가 달린 글을 찾습니다.
     *
     * @param  array<int, int>  $postIds  게시글 ID 목록
     * @return array<int, int> 링크가 달린 글 ID 목록
     *
     * @since 1.3.3
     */
    public function postIdsHavingLinks(array $postIds): array;
}
