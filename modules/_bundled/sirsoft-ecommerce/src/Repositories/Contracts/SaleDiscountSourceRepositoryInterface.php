<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * 판매가 할인 공급자·조건 평가기가 읽는 원천 — 서비스가 모델을 직접 질의하지 않게 모은다.
 */
interface SaleDiscountSourceRepositoryInterface
{
    /**
     * 조건 평가용 상품(분류 경로 포함).
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return Collection 상품 (id·brand_id·list_price·selling_price, categories:id,path)
     */
    public function productsForFacts(array $productIds): Collection;

    /**
     * 지금 붙어 있는 라벨 연결.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return Collection 행 (product_id·label_id)
     */
    public function activeLabelAssignments(array $productIds): Collection;

    /**
     * 판매가가 0보다 크고 주어진 금액 이하인 상품 — 할인으로 0원이 되는 상품을 저장 전에 찾는 데 쓴다.
     *
     * @param  float|null  $maxPrice  판매가 상한 (null = 상한 없음)
     * @param  array<int, int>|null  $productIds  이 상품들만 (null = 전체 상품)
     * @param  bool  $gradeDiscountOnly  등급 할인에서 빠지는 상품은 뺄지
     * @param  int  $afterId  이 ID 다음부터 (이어 읽기)
     * @param  int  $limit  최대 건수
     * @return Collection 상품 (id·name·product_code, ID 순)
     */
    public function productsPricedUpTo(?float $maxPrice, ?array $productIds, bool $gradeDiscountOnly, int $afterId, int $limit): Collection;

    /**
     * 등급 할인에서 빠지는 상품 ID.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return array<int, int> 상품 ID
     */
    public function excludedFromGradeDiscount(array $productIds): array;

    /**
     * 등급의 켜진 상시할인 규칙 (정렬 순).
     *
     * @param  int  $gradeId  등급 ID
     * @return Collection 규칙
     */
    public function activeGradeRules(int $gradeId): Collection;

    /**
     * 여러 등급의 켜진 상시할인 규칙을 등급별로 묶어 반환합니다 (정렬 순).
     *
     * @param  array<int, int>  $gradeIds  등급 ID
     * @return Collection 등급 ID => 규칙 목록
     */
    public function activeGradeRulesByGrade(array $gradeIds): Collection;

    /**
     * 진행 중·노출 기획전에 걸린 상품 연결.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return Collection 행 (exhibition_id·exhibition_section_id·product_id)
     */
    public function ongoingExhibitionLinks(array $productIds): Collection;

    /**
     * 켜진 기획전 할인(기획전 로드).
     *
     * @param  array<int, int>  $exhibitionIds  기획전 ID
     * @return Collection 할인
     */
    public function activeExhibitionDiscounts(array $exhibitionIds): Collection;

    /**
     * 지금 진행 중·노출 타임세일 상품 행(세일 로드).
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  CarbonImmutable  $now  기준 시각 (앱 시간대로 바꿔 비교)
     * @return Collection 행
     */
    public function ongoingTimeSaleRows(array $productIds, CarbonImmutable $now): Collection;
}
