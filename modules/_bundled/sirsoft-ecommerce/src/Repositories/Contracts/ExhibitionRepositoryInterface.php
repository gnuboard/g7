<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;

/**
 * 기획전 Repository 인터페이스
 */
interface ExhibitionRepositoryInterface
{
    /**
     * 관리자 목록을 페이지로 조회합니다.
     *
     * @param  array<string, mixed>  $filters  필터 (status·is_visible·exhibition_category_id·search·sort_by·sort_order)
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지 결과 (구역 수·상품 연결 수 포함)
     */
    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * ID 로 조회합니다.
     *
     * @param  int  $id  기획전 ID
     * @param  array<int, string>  $relations  함께 읽을 관계
     * @return Exhibition|null 기획전
     */
    public function findById(int $id, array $relations = []): ?Exhibition;

    /**
     * 여러 ID 로 조회합니다 (일괄 노출·삭제의 대상 확인용, 받은 ID 순서는 지키지 않는다).
     *
     * @param  array<int, int>  $ids  기획전 ID 목록
     * @return Collection<int, Exhibition> 기획전 목록
     */
    public function findByIds(array $ids): Collection;

    /**
     * 고른 기획전들의 노출 여부를 한 번에 바꿉니다.
     *
     * @param  array<int, int>  $ids  기획전 ID 목록
     * @param  bool  $isVisible  노출 여부
     * @return int 바뀐 행 수
     */
    public function updateVisibility(array $ids, bool $isVisible): int;

    /**
     * 사용자에게 보이는 기획전을 주소 식별자로 조회합니다.
     *
     * @param  string  $slug  주소 식별자
     * @return Exhibition|null 기획전 (보이지 않으면 null)
     */
    public function findPublicBySlug(string $slug): ?Exhibition;

    /**
     * 사용자 목록을 페이지로 조회합니다 — 진행 중(시작일 최근순) 먼저, 그 뒤 종료(종료일 최근순).
     *
     * @param  int|null  $categoryId  기획전 분류 ID (null 이면 전체)
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지 결과
     */
    public function paginatePublic(?int $categoryId, int $perPage): LengthAwarePaginator;

    /**
     * 기획전을 만듭니다.
     *
     * @param  array<string, mixed>  $data  칸 값
     * @return Exhibition 기획전
     */
    public function create(array $data): Exhibition;

    /**
     * 기획전을 고칩니다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  array<string, mixed>  $data  칸 값
     * @return Exhibition 고친 기획전
     */
    public function update(Exhibition $exhibition, array $data): Exhibition;

    /**
     * 기획전 행을 지웁니다 (딸린 행은 서비스가 먼저 지운다).
     *
     * @param  Exhibition  $exhibition  기획전
     * @return bool 지웠으면 true
     */
    public function delete(Exhibition $exhibition): bool;

    /**
     * 조회수를 1 올립니다 (수정 시각은 바꾸지 않는다).
     *
     * @param  int  $id  기획전 ID
     * @return void 반환값 없음
     */
    public function incrementViewCount(int $id): void;

    /**
     * 분류가 지워질 때 그 분류의 기획전을 분류 없음으로 바꿉니다.
     *
     * @param  int  $categoryId  기획전 분류 ID
     * @return int 바꾼 기획전 수
     */
    public function clearCategory(int $categoryId): int;

    /**
     * 상품별로 노출이 켜진 진행 중 기획전 ID 를 찾습니다 (기획전 할인 확장 대비).
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return array<int, array<int, int>> 상품 ID => 기획전 ID 목록
     */
    public function ongoingExhibitionIdsByProduct(array $productIds): array;

    /**
     * 사이트맵에 실을 보이는 기획전을 순회합니다 (slug·updated_at 만).
     *
     * @return iterable<Exhibition> 기획전 순회자
     */
    public function streamPublicForSitemap(): iterable;
}
