<?php

namespace Modules\Sirsoft\Board\Fields;

use App\Fields\FieldSet;
use App\Helpers\PermissionHelper;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 게시판마다 하나씩 있는 글 추가 항목 집합의 목록을 만듭니다.
 *
 * 항목 등록소가 집합을 모을 때 한 번 부른다(게시판 ID 조회 한 번).
 *
 * @since 1.3.3
 */
class PostFieldSetCatalog
{
    /**
     * @param  BoardRepositoryInterface  $boards  게시판 저장소
     * @param  Request  $request  지금 요청 (항목 관리 API 인지 본다)
     */
    public function __construct(
        protected BoardRepositoryInterface $boards,
        protected Request $request,
    ) {}

    /**
     * 게시판 집합을 모두 반환합니다.
     *
     * 항목 관리 API 요청이면 요청자가 볼(고칠) 수 없는 게시판의 집합은 뺀다. 코어는 집합의 권한을 가졌는지만 보므로,
     * 「본인이 만든 게시판만」처럼 범위가 걸린 관리자가 남의 게시판 항목을 바꾸지 못하게 여기서 막는다(집합 없음 = 404).
     *
     * @return array<string, FieldSet> 집합 식별자 => 집합
     */
    public function all(): array
    {
        $sets = PostFields::fieldSets($this->boards->getAllIds());

        $requested = $this->request->routeIs('api.admin.field-sets.*') ? (string) $this->request->route('set') : '';
        if (isset($sets[$requested]) && ! $this->isAccessible((int) PostFields::boardIdOf($requested))) {
            unset($sets[$requested]);
        }

        return $sets;
    }

    /**
     * 요청자의 권한 범위 안에 있는 게시판인지 반환합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return bool 볼(고칠) 수 있으면 true
     */
    private function isAccessible(int $boardId): bool
    {
        $board = $this->boards->find($boardId);

        return $board !== null && PermissionHelper::checkScopeAccess(
            $board,
            $this->request->isMethodSafe() ? 'sirsoft-board.boards.read' : 'sirsoft-board.boards.update',
        );
    }
}
