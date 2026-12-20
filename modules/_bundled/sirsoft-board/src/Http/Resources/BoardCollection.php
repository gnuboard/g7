<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiCollection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 게시판 목록 리소스 컬렉션
 *
 * 게시판 목록을 페이지네이션과 함께 반환합니다.
 */
class BoardCollection extends BaseApiCollection
{
    use ChecksBoardPermission;

    /**
     * 리소스 컬렉션을 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection->map(function ($board) {
                return new BoardResource($board);
            }),
            'pagination' => $this->resource instanceof LengthAwarePaginator ? [
                'current_page' => $this->resource->currentPage(),
                'last_page' => $this->resource->lastPage(),
                'per_page' => $this->resource->perPage(),
                'total' => $this->resource->total(),
                'from' => $this->resource->firstItem(),
                'to' => $this->resource->lastItem(),
                'has_more_pages' => $this->resource->hasMorePages(),
            ] : null,
        ];
    }

    /**
     * 권한 정보가 포함된 형태의 배열을 반환합니다.
     *
     * @return array<string, mixed> 권한 정보가 포함된 게시판 컬렉션
     */
    public function withPermissions(): array
    {
        $managedGroupIds = BoardGroupAccess::managedGroupIds(Auth::user());
        $groupScoped = $managedGroupIds !== [] && PermissionHelper::getEffectiveScope('sirsoft-board.boards.read') !== null;

        return [
            // 목록은 경량 표현만 내려준다. 전체 표현(toArray)은 게시판마다
            // 매니저/스텝 역할과 그 소속 사용자 전원을 조회해 붙이는데(행당 추가 쿼리),
            // 관리자 목록 화면은 그 값을 쓰지 않는다 — 역할 편집은 게시판 상세/설정이 공급한다.
            'data' => $this->collection->map(function ($board) {
                return (new BoardResource($board))->toAdminListArray(request());
            }),
            'pagination' => $this->resource instanceof LengthAwarePaginator ? [
                'current_page' => $this->resource->currentPage(),
                'last_page' => $this->resource->lastPage(),
                'per_page' => $this->resource->perPage(),
                'total' => $this->resource->total(),
                'from' => $this->resource->firstItem(),
                'to' => $this->resource->lastItem(),
                'has_more_pages' => $this->resource->hasMorePages(),
            ] : null,
            // 그룹 필터 선택지(1.3.4) — 사용 중·사용 안 함 모두, 순서대로. 화면이 「전체·그룹 없음·각 그룹」을 그린다
            // 그룹 관리자(「본인만」 범위)는 자기 그룹만 고른다 — 다른 그룹 이름을 선택지로 내보내지 않는다
            'available_groups' => app(BoardGroupService::class)->allOrdered()
                ->when($groupScoped, fn ($groups) => $groups->whereIn('id', $managedGroupIds))
                ->map(fn ($group) => [
                    'id' => (int) $group->id,
                    'slug' => (string) $group->slug,
                    'name' => $group->getLocalizedName(),
                    'is_active' => (bool) $group->is_active,
                    'use_access_restriction' => (bool) $group->use_access_restriction,
                ])->values()->all(),
            'abilities' => [
                'can_create' => $this->checkModulePermission('boards', 'create'),
                'can_update' => $this->checkModulePermission('boards', 'update'),
                'can_delete' => $this->checkModulePermission('boards', 'delete'),
                // 표시 순서는 게시판 전체에 걸친 값이라 게시판 조회·수정 권한을 모두 범위 제한 없이 가진 사람만 바꾼다
                // (조회 범위가 좁으면 모달 목록이 전체 게시판이 아니어서 저장이 늘 거부된다)
                'can_reorder' => $this->checkModulePermission('boards', 'update')
                    && PermissionHelper::getEffectiveScope('sirsoft-board.boards.update') === null
                    && PermissionHelper::getEffectiveScope('sirsoft-board.boards.read') === null,
                // 그룹 관리자로서 「본인만」 범위로 받은 목록인가 — 화면이 「자기 그룹 게시판만 보입니다」 안내를 단다
                'group_scoped' => $groupScoped,
            ],
        ];
    }
}
