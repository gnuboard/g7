<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Models\PostRelocation;

/**
 * 게시글 이동·복사 기록 저장소 인터페이스
 *
 * @since 1.3.3
 */
interface PostRelocationRepositoryInterface
{
    /**
     * 기록을 여러 건 남깁니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  기록 목록 (모델의 채울 수 있는 속성)
     * @return void 반환값 없음
     */
    public function record(array $rows): void;

    /**
     * 글 하나의 이동·복사 기록을 최신순으로 조회합니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  int  $limit  최대 건수
     * @return Collection<int, PostRelocation> 기록 목록
     */
    public function historyOf(int $postId, int $limit = 20): Collection;

    /**
     * 그 게시판에서 다른 게시판으로 옮겨진 적이 있는 글인지 확인합니다.
     *
     * @param  int  $boardId  원 게시판 ID
     * @param  int  $postId  게시글 ID
     * @return bool 옮겨진 기록이 있으면 true
     */
    public function wasMovedFrom(int $boardId, int $postId): bool;

    /**
     * 글들의 기록을 지웁니다 (글 영구 삭제).
     *
     * @param  array<int, int>  $postIds  게시글 ID 목록
     * @return int 지운 행 수
     */
    public function deleteByPostIds(array $postIds): int;
}
