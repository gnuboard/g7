<?php

namespace Modules\Sirsoft\Board\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Models\PostTemplate;
use Modules\Sirsoft\Board\Repositories\Contracts\PostTemplateRepositoryInterface;

/**
 * 게시판 글쓰기 양식 Repository
 *
 * 양식 표(`board_post_templates`)에 닿는 유일한 자리입니다. 서비스·컨트롤러는 모델을 직접
 * 다루지 않고 이 저장소를 지납니다.
 */
class PostTemplateRepository implements PostTemplateRepositoryInterface
{
    /**
     * 게시판의 양식을 표시 순서대로 조회합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  bool  $onlyActive  사용 중인 양식만
     * @return Collection<int, PostTemplate> 양식 목록
     */
    public function getByBoardId(int $boardId, bool $onlyActive = false): Collection
    {
        $query = PostTemplate::query()
            ->where('board_id', $boardId)
            ->ordered();

        if ($onlyActive) {
            $query->active();
        }

        return $query->get();
    }

    /**
     * 게시판에 속한 양식 한 개를 조회합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $id  양식 ID
     * @return PostTemplate|null 양식 (다른 게시판 것이면 null)
     */
    public function findForBoard(int $boardId, int $id): ?PostTemplate
    {
        return PostTemplate::query()
            ->where('board_id', $boardId)
            ->where('id', $id)
            ->first();
    }

    /**
     * 게시판의 기본 양식(사용 중인 것)을 조회합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return PostTemplate|null 기본 양식 (없거나 꺼졌으면 null)
     */
    public function findActiveDefault(int $boardId): ?PostTemplate
    {
        return PostTemplate::query()
            ->where('board_id', $boardId)
            ->where('is_default', true)
            ->active()
            ->ordered()
            ->first();
    }

    /**
     * 게시판의 양식 수를 셉니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 양식 수
     */
    public function countByBoardId(int $boardId): int
    {
        return PostTemplate::query()->where('board_id', $boardId)->count();
    }

    /**
     * 양식을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  속성
     * @return PostTemplate 만든 양식
     */
    public function create(array $attributes): PostTemplate
    {
        return PostTemplate::create($attributes);
    }

    /**
     * 양식을 저장합니다.
     *
     * @param  PostTemplate  $template  양식
     * @param  array<string, mixed>  $attributes  바꿀 속성
     * @return PostTemplate 저장한 양식
     */
    public function update(PostTemplate $template, array $attributes): PostTemplate
    {
        $template->fill($attributes);
        $template->save();

        return $template->refresh();
    }

    /**
     * 양식을 지웁니다.
     *
     * @param  PostTemplate  $template  양식
     * @return bool 성공 여부
     */
    public function delete(PostTemplate $template): bool
    {
        return (bool) $template->delete();
    }

    /**
     * 게시판의 양식을 모두 지웁니다 (게시판 영구 삭제).
     *
     * @param  int  $boardId  게시판 ID
     * @return int 지운 행 수
     */
    public function deleteByBoardId(int $boardId): int
    {
        return PostTemplate::query()->where('board_id', $boardId)->delete();
    }

    /**
     * 지정한 양식만 남기고 같은 게시판의 기본 양식 표시를 끕니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $keepId  기본으로 남길 양식 ID
     * @return int 끈 행 수
     */
    public function demoteOtherDefaults(int $boardId, int $keepId): int
    {
        return PostTemplate::query()
            ->where('board_id', $boardId)
            ->where('id', '!=', $keepId)
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}
