<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionTab;

/**
 * 기획전 구성(탭·구역·구역의 상품·쿠폰 연결) Repository 인터페이스
 *
 * 기획전 한 건의 구성을 이 저장소가 함께 쓴다 — 저장 순서(탭 → 구역 → 연결)는 서비스가 정한다.
 */
interface ExhibitionSectionRepositoryInterface
{
    /**
     * 기획전의 탭을 순서대로 조회합니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return Collection<int, ExhibitionTab> 탭
     */
    public function tabsFor(int $exhibitionId): Collection;

    /**
     * 탭 하나를 만들거나 고칩니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  int|null  $tabId  기존 탭 ID (null 이면 새로 만든다)
     * @param  array<string, mixed>  $data  칸 값 (name·sort_order)
     * @return ExhibitionTab 탭
     */
    public function saveTab(int $exhibitionId, ?int $tabId, array $data): ExhibitionTab;

    /**
     * 남길 탭 밖의 탭을 지웁니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  array<int, int>  $keepIds  남길 탭 ID
     * @return int 지운 수
     */
    public function deleteTabsExcept(int $exhibitionId, array $keepIds): int;

    /**
     * 기획전의 구역을 위치·순서대로 조회합니다 (연결·이미지 관계 포함).
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  bool  $withLinks  상품·쿠폰 연결과 이미지를 함께 읽을지
     * @return Collection<int, ExhibitionSection> 구역
     */
    public function sectionsFor(int $exhibitionId, bool $withLinks = true): Collection;

    /**
     * 기획전에 속한 구역 하나를 조회합니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  int  $sectionId  구역 ID
     * @return ExhibitionSection|null 구역 (다른 기획전 것이면 null)
     */
    public function findSection(int $exhibitionId, int $sectionId): ?ExhibitionSection;

    /**
     * 기획전의 기존 구역 종류 맵을 조회합니다 (요청 검증용).
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return array<int, string> 구역 ID => 종류 값
     */
    public function sectionTypes(int $exhibitionId): array;

    /**
     * 구역 하나를 만들거나 고칩니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  ExhibitionSection|null  $section  기존 구역 (null 이면 새로 만든다)
     * @param  array<string, mixed>  $data  칸 값
     * @return ExhibitionSection 구역
     */
    public function saveSection(int $exhibitionId, ?ExhibitionSection $section, array $data): ExhibitionSection;

    /**
     * 구역들을 지웁니다 (딸린 상품·쿠폰 연결 포함 — 이미지는 서비스가 파일과 함께 먼저 지운다).
     *
     * @param  array<int, int>  $sectionIds  구역 ID
     * @return int 지운 구역 수
     */
    public function deleteSections(array $sectionIds): int;

    /**
     * 구역의 상품 연결을 보낸 순서로 전부 갈아 끼웁니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  int  $sectionId  구역 ID
     * @param  array<int, int>  $productIds  상품 ID (배열 순서가 진열 순서)
     * @return void 반환값 없음
     */
    public function replaceSectionProducts(int $exhibitionId, int $sectionId, array $productIds): void;

    /**
     * 구역의 쿠폰 연결을 보낸 순서로 전부 갈아 끼웁니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  int  $sectionId  구역 ID
     * @param  array<int, int>  $couponIds  쿠폰 ID (배열 순서가 진열 순서)
     * @return void 반환값 없음
     */
    public function replaceSectionCoupons(int $exhibitionId, int $sectionId, array $couponIds): void;

    /**
     * 기획전의 탭·구역·연결을 모두 지웁니다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return void 반환값 없음
     */
    public function deleteAllForExhibition(int $exhibitionId): void;

    /**
     * 상품이 들어 있는 모든 묶음에서 그 상품 연결을 지웁니다.
     *
     * @param  int  $productId  상품 ID
     * @return int 지운 줄 수
     */
    public function deleteProductLinksByProductId(int $productId): int;

    /**
     * 쿠폰이 들어 있는 모든 쿠폰 구역에서 그 쿠폰 연결을 지웁니다.
     *
     * @param  int  $couponId  쿠폰 ID
     * @return int 지운 줄 수
     */
    public function deleteCouponLinksByCouponId(int $couponId): int;

    /**
     * 상품이 들어 있는 기획전 수를 셉니다.
     *
     * @param  int  $productId  상품 ID
     * @return int 기획전 수
     */
    public function countExhibitionsByProductId(int $productId): int;
}
