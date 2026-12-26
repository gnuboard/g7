<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Board\Models\BoardGroup;

/**
 * 게시판 그룹 저장소 인터페이스
 */
interface BoardGroupRepositoryInterface
{
    /**
     * 그룹 쿼리 빌더를 돌려줍니다.
     *
     * @return Builder 쿼리 빌더
     */
    public function query(): Builder;

    /**
     * ID 로 그룹을 찾습니다.
     *
     * @param  int  $id  그룹 ID
     * @return BoardGroup|null 그룹 (없으면 null)
     */
    public function findById(int $id): ?BoardGroup;

    /**
     * slug 로 그룹을 찾습니다.
     *
     * @param  string  $slug  그룹 slug
     * @return BoardGroup|null 그룹 (없으면 null)
     */
    public function findBySlug(string $slug): ?BoardGroup;

    /**
     * ID 목록으로 그룹을 찾습니다.
     *
     * @param  array<int, int>  $ids  그룹 ID 목록
     * @return Collection<int, BoardGroup> 그룹 컬렉션 (id 키)
     */
    public function findByIds(array $ids): Collection;

    /**
     * 모든 그룹을 표시 순서로 돌려줍니다.
     *
     * @return Collection<int, BoardGroup> 그룹 컬렉션
     */
    public function allOrdered(): Collection;

    /**
     * 사용 중인 그룹을 표시 순서로 돌려줍니다.
     *
     * @return Collection<int, BoardGroup> 그룹 컬렉션
     */
    public function activeOrdered(): Collection;

    /**
     * 관리자 목록을 쪽으로 나눠 돌려줍니다 (게시판 수·명단 수 집계 포함).
     *
     * @param  Builder  $query  범위가 적용된 쿼리
     * @param  array<string, mixed>  $filters  필터 (search, is_active, use_access_restriction, per_page)
     * @return LengthAwarePaginator 쪽 목록
     */
    public function paginateForAdmin(Builder $query, array $filters): LengthAwarePaginator;

    /**
     * 그룹을 만듭니다.
     *
     * @param  array<string, mixed>  $data  속성
     * @return BoardGroup 만든 그룹
     */
    public function create(array $data): BoardGroup;

    /**
     * 그룹을 고칩니다.
     *
     * @param  BoardGroup  $group  대상 그룹
     * @param  array<string, mixed>  $data  속성
     * @return BoardGroup 고친 그룹
     */
    public function update(BoardGroup $group, array $data): BoardGroup;

    /**
     * 그룹을 지웁니다.
     *
     * @param  BoardGroup  $group  대상 그룹
     * @return void 반환값 없음
     */
    public function delete(BoardGroup $group): void;

    /**
     * 표시 순서를 ID 목록 순서대로 다시 매깁니다.
     *
     * @param  array<int, int>  $ids  전체 그룹 ID (새 순서)
     * @return void 반환값 없음
     */
    public function reorder(array $ids): void;

    /**
     * 다음 표시 순서 값을 돌려줍니다.
     *
     * @return int 표시 순서
     */
    public function nextDisplayOrder(): int;

    /**
     * 모든 그룹 slug 를 돌려줍니다.
     *
     * @return array<int, string> slug 목록
     */
    public function allSlugs(): array;

    /**
     * 접근 제한이 켜진 그룹의 id => slug 를 돌려줍니다.
     *
     * @return array<int, string> 그룹 ID => slug
     */
    public function restrictedSlugsById(): array;

    /**
     * 여러 그룹에 든 게시판의 id·slug·그룹 id 를 돌려줍니다 (판정용 좁은 조회).
     *
     * @param  array<int, int>  $groupIds  그룹 ID
     * @return \Illuminate\Support\Collection<int, object{id: int, slug: string, board_group_id: int}> 게시판 행
     */
    public function boardRowsInGroups(array $groupIds): \Illuminate\Support\Collection;

    /**
     * slug 목록을 그룹 ID 목록으로 풉니다.
     *
     * @param  array<int, string>  $slugs  그룹 slug
     * @return array<int, int> 그룹 ID
     */
    public function idsBySlugs(array $slugs): array;
}
