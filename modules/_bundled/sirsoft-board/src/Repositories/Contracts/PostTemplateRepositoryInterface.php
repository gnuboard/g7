<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Models\PostTemplate;

/**
 * 게시판 글쓰기 양식 Repository 인터페이스
 */
interface PostTemplateRepositoryInterface
{
    /**
     * 게시판의 양식을 표시 순서대로 조회합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  bool  $onlyActive  사용 중인 양식만
     * @return Collection<int, PostTemplate> 양식 목록
     */
    public function getByBoardId(int $boardId, bool $onlyActive = false): Collection;

    /**
     * 게시판에 속한 양식 한 개를 조회합니다.
     *
     * 게시판을 함께 보는 이유: 양식 번호만 받으면 다른 게시판의 양식을 이 게시판의 권한으로
     * 고치거나 지울 수 있습니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $id  양식 ID
     * @return PostTemplate|null 양식 (다른 게시판 것이면 null)
     */
    public function findForBoard(int $boardId, int $id): ?PostTemplate;

    /**
     * 게시판의 기본 양식(사용 중인 것)을 조회합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return PostTemplate|null 기본 양식 (없거나 꺼졌으면 null)
     */
    public function findActiveDefault(int $boardId): ?PostTemplate;

    /**
     * 게시판의 양식 수를 셉니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 양식 수
     */
    public function countByBoardId(int $boardId): int;

    /**
     * 양식을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  속성
     * @return PostTemplate 만든 양식
     */
    public function create(array $attributes): PostTemplate;

    /**
     * 양식을 저장합니다.
     *
     * @param  PostTemplate  $template  양식
     * @param  array<string, mixed>  $attributes  바꿀 속성
     * @return PostTemplate 저장한 양식
     */
    public function update(PostTemplate $template, array $attributes): PostTemplate;

    /**
     * 양식을 지웁니다.
     *
     * @param  PostTemplate  $template  양식
     * @return bool 성공 여부
     */
    public function delete(PostTemplate $template): bool;

    /**
     * 게시판의 양식을 모두 지웁니다 (게시판 영구 삭제).
     *
     * @param  int  $boardId  게시판 ID
     * @return int 지운 행 수
     */
    public function deleteByBoardId(int $boardId): int;

    /**
     * 지정한 양식만 남기고 같은 게시판의 기본 양식 표시를 끕니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $keepId  기본으로 남길 양식 ID
     * @return int 끈 행 수
     */
    public function demoteOtherDefaults(int $boardId, int $keepId): int;
}
