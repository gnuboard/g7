<?php

namespace Modules\Sirsoft\Board\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * 여러 게시판을 가로지르는 쿼리에 게시판별 읽기 스코프(본인만·소유역할)를 거는 조건 조립기
 *
 * `posts.read` 의 스코프는 게시판마다 다르다 — 전체인 게시판은 그대로, 본인만인 게시판은 내 글만,
 * 소유역할인 게시판은 나와 역할을 공유하는 회원의 글만 남긴다(비회원 글은 닫힌다). 코어
 * `PermissionHelper::applyPermissionScope` 와 같은 의미를 게시판별로 OR 로 묶은 것이다.
 *
 * 통합검색(`PostRepository`)과 새글 모음(`BoardNewRepository`)이 **같은 의미**의 조건을 서로 다른
 * 테이블에 걸어야 해서 트레이트로 둔다 — 작성자 컬럼이 `board_posts.user_id` 와 `board_new.user_id`
 * 로 다르기만 하고 판정은 동일하다. 사본을 두면 한쪽만 고쳐져 같은 권한이 경로에 따라 갈린다.
 */
trait AppliesCrossBoardReadScope
{
    /**
     * 쿼리에 게시판별 읽기 스코프를 겁니다.
     *
     * 명세의 self·role 이 모두 비면 아무것도 덧붙이지 않는다(전 게시판이 전체 범위).
     *
     * @param  Builder  $query  대상 쿼리 (`board_id` 와 작성자 컬럼을 가진 표)
     * @param  array<string, mixed>  $readScope  읽기 스코프 명세 (`Support\BoardReadScope::resolve()`)
     * @param  string  $ownerColumn  작성자 회원 ID 컬럼 이름 (표마다 다르다)
     * @return void 반환값 없음
     */
    protected function applyCrossBoardReadScope(Builder $query, array $readScope, string $ownerColumn = 'user_id'): void
    {
        $self = $readScope['self'] ?? [];
        $role = $readScope['role'] ?? [];

        if ($self === [] && $role === []) {
            return;
        }

        $full = $readScope['full'] ?? [];
        $userId = $readScope['user_id'] ?? null;
        $roleIds = $readScope['role_ids'] ?? [];

        $query->where(function (Builder $w) use ($full, $self, $role, $userId, $roleIds, $ownerColumn) {
            // 조건이 하나도 붙지 않으면 행이 없어야 한다(fail-closed). raw 금지 규칙에 맞춰
            // 빈 집합 `whereIn` 으로 둔다 — 의미는 `1 = 0` 과 같다.
            $w->whereIn('board_id', []);

            if ($full !== []) {
                $w->orWhereIn('board_id', $full);
            }

            if ($self !== [] && $userId !== null) {
                $w->orWhere(fn (Builder $q) => $q->whereIn('board_id', $self)->where($ownerColumn, $userId));
            }

            if ($role !== [] && $roleIds !== []) {
                // 코어 PermissionHelper::applyPermissionScope 의 소유역할 판정과 같은 서브쿼리
                $w->orWhere(fn (Builder $q) => $q->whereIn('board_id', $role)->whereIn($ownerColumn, function ($sub) use ($roleIds) {
                    $sub->select('user_id')->from('user_roles')->whereIn('role_id', $roleIds);
                }));
            }
        });
    }
}
