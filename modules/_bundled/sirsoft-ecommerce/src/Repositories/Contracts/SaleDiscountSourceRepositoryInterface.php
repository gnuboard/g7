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
