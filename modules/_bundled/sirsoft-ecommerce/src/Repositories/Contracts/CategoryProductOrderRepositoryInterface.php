<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;

/**
 * 분류 안 상품 수동 정렬 Repository 인터페이스
 */
interface CategoryProductOrderRepositoryInterface
{
    /**
     * 분류의 순서 줄을 순서대로 조회합니다 — 지금도 그 분류(하위 포함)에 속한 상품만, 상품 요약 관계 포함.
     *
     * @param  int  $categoryId  분류 ID
     * @return Collection 순서 줄 컬렉션
     */
    public function getForCategory(int $categoryId): Collection;

    /**
     * 분류의 순서를 보낸 상품 ID 순서로 전부 갈아 끼웁니다 (빈 배열이면 순서 지정 해제).
     *
     * @param  int  $categoryId  분류 ID
     * @param  array<int, int>  $productIds  상품 ID (배열 순서가 진열 순서)
     * @return void 반환값 없음
     */
    public function replaceForCategory(int $categoryId, array $productIds): void;

    /**
     * 분류에 순서 지정이 하나라도 있는지 확인합니다.
     *
     * @param  int  $categoryId  분류 ID
     * @return bool 있으면 true
     */
    public function hasAny(int $categoryId): bool;

    /**
     * 상품의 순서 줄을 모든 분류에서 지웁니다.
     *
     * @param  int  $productId  상품 ID
     * @return int 지운 줄 수
     */
    public function deleteByProductId(int $productId): int;

    /**
     * 분류의 순서 줄을 모두 지웁니다.
     *
     * @param  int  $categoryId  분류 ID
     * @return int 지운 줄 수
     */
    public function deleteByCategoryId(int $categoryId): int;

    /**
     * 순서 줄 표 이름을 반환합니다 (공개 목록의 정렬 조인용).
     *
     * @return string 표 이름 (접두 없는 이름)
     */
    public function tableName(): string;
}
