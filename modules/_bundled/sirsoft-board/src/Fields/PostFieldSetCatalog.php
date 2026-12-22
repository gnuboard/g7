<?php

namespace Modules\Sirsoft\Board\Fields;

use App\Fields\FieldSet;
use App\Helpers\PermissionHelper;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardCopyService;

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
     */
    public function __construct(
        protected BoardRepositoryInterface $boards,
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

        // 요청은 부를 때마다 지금 것을 읽는다 — 이 객체가 프로세스에 남아 있으면 주입받은 요청은 앞 요청의 것이 된다
        $request = app(Request::class);
        $requested = $request->routeIs('api.admin.field-sets.*') ? (string) $request->route('set') : '';
        if (isset($sets[$requested]) && ! $this->isAccessible((int) PostFields::boardIdOf($requested))) {
            unset($sets[$requested]);
        }

        return $sets;
    }

    /**
     * 요청자의 권한 범위 안에 있고 지금 고칠 수 있는 게시판인지 반환합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return bool 볼(고칠) 수 있으면 true
     */
    private function isAccessible(int $boardId): bool
    {
        $board = $this->boards->find($boardId);
        $request = app(Request::class);

        // 글 포함 복사로 채워지는 중인 복사본의 항목은 고치지 못한다(S17) — 화면은 잠겨 있고, 직접 요청은 집합 없음(404)이다
        if (! $request->isMethodSafe() && app(BoardCopyService::class)->activeJobForTarget($boardId) !== null) {
            return false;
        }

        return $board !== null && PermissionHelper::checkScopeAccess(
            $board,
            $request->isMethodSafe() ? 'sirsoft-board.boards.read' : 'sirsoft-board.boards.update',
        );
    }
}
