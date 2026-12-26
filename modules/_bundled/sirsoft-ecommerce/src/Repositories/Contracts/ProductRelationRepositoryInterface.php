<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ProductRelation;

/**
 * 상품 관련상품 수동 지정 Repository 인터페이스
 */
interface ProductRelationRepositoryInterface
{
    /**
     * 상품의 수동 관련상품 줄을 순서대로 조회합니다 (관련상품 요약 관계 포함).
     *
     * @param  int  $productId  기준 상품 ID
     * @return Collection 관련상품 줄 컬렉션
     */
    public function getForProduct(int $productId): Collection;

    /**
     * 상품의 수동 관련상품 줄을 보낸 순서로 전부 갈아 끼웁니다.
     *
     * @param  int  $productId  기준 상품 ID
     * @param  array<int, array{product_id: int, is_mutual: bool}>  $rows  새 줄 (배열 순서가 진열 순서)
     * @return void 반환값 없음
     */
    public function replaceForProduct(int $productId, array $rows): void;

    /**
     * 사용자 목록에 실릴 수 있는(전시 중·판매중지 아님) 수동 관련상품 ID 를 진열 순서대로 조회합니다.
     *
     * @param  int  $productId  기준 상품 ID
     * @return array<int, int> 관련상품 ID
     */
    public function listableRelatedIds(int $productId): array;

    /**
     * 상대 상품 쪽 줄(상대 → 기준)을 조회합니다.
     *
     * @param  int  $productId  상대 상품 ID
     * @param  int  $relatedProductId  기준 상품 ID
     * @return ProductRelation|null 줄 (없으면 null)
     */
    public function findPair(int $productId, int $relatedProductId): ?ProductRelation;

    /**
     * 상품의 수동 관련상품 줄 수를 셉니다.
     *
     * @param  int  $productId  기준 상품 ID
     * @return int 줄 수
     */
    public function countForProduct(int $productId): int;

    /**
     * 상품의 맨 끝에 줄 하나를 붙입니다 (마지막 순서 + 1).
     *
     * @param  int  $productId  기준 상품 ID
     * @param  int  $relatedProductId  붙일 관련상품 ID
     * @param  bool  $isMutual  서로 연결 여부
     * @return void 반환값 없음
     */
    public function appendForProduct(int $productId, int $relatedProductId, bool $isMutual): void;

    /**
     * 「서로 연결」로 붙은 상대 줄(상대 → 기준, is_mutual = true)을 지웁니다.
     *
     * @param  int  $productId  상대 상품 ID
     * @param  int  $relatedProductId  기준 상품 ID
     * @return int 지운 줄 수
     */
    public function deleteMutualPair(int $productId, int $relatedProductId): int;

    /**
     * 활동 로그에 남길 수동 관련상품 요약을 만듭니다 (상품 코드를 진열 순서로, 서로 연결은 「↔」).
     *
     * @param  int  $productId  기준 상품 ID
     * @return string 요약 (지정이 없으면 빈 문자열)
     */
    public function logSummaryForProduct(int $productId): string;

    /**
     * 상품이 기준이거나 관련상품인 줄을 모두 지웁니다 (양방향).
     *
     * @param  int  $productId  상품 ID
     * @return int 지운 줄 수
     */
    public function deleteByProductId(int $productId): int;
}
