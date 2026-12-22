<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * 기획전 할인 저장소.
 */
interface ExhibitionDiscountRepositoryInterface
{
    /**
     * 기획전 기본(구역 null) 또는 구역 할인을 만들거나 고칩니다. 값이 null 이면 지운다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  int|null  $sectionId  구역 ID (null = 기획전 기본)
     * @param  array<string, mixed>|null  $values  저장 값
     * @return void 반환값 없음
     */
    public function upsert(int $exhibitionId, ?int $sectionId, ?array $values): void;

    /**
     * 기획전의 할인 행 (기본 + 구역).
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return Collection<int, \Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount> 행
     */
    public function forExhibition(int $exhibitionId): Collection;

    /**
     * 시작(또는 종료)했는데 아직 처리하지 않은 활성 할인.
     *
     * @param  string  $edge  start|end
     * @param  CarbonInterface  $now  기준 시각
     * @return Collection<int, \Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount> 행 (기획전 로드)
     */
    public function dueTransitions(string $edge, CarbonInterface $now): Collection;

    /**
     * 처리 시각 기록.
     *
     * @param  int  $id  행 ID
     * @param  string  $column  started_processed_at|ended_processed_at
     * @return void 반환값 없음
     */
    public function markProcessed(int $id, string $column): void;

    /**
     * 할인 대상 상품 ID (구역이면 그 구역, 아니면 기획전 전체).
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  int|null  $sectionId  구역 ID
     * @return array<int, int> 상품 ID
     */
    public function productIds(int $exhibitionId, ?int $sectionId): array;

    /**
     * 기획전의 할인 행을 모두 지웁니다 (기획전 삭제 — DB CASCADE 에 기대지 않는다).
     *
     * @param  int  $exhibitionId  기획전 ID
     * @return int 지운 건수
     */
    public function deleteForExhibition(int $exhibitionId): int;

    /**
     * 구역들의 할인 행을 지웁니다 (구역 삭제 — DB CASCADE 에 기대지 않는다).
     *
     * @param  array<int, int>  $sectionIds  구역 ID
     * @return int 지운 건수
     */
    public function deleteForSections(array $sectionIds): int;

    /**
     * 지운 등급의 줄을 등급별 할인율 표에서 뺍니다 (등급 삭제).
     *
     * @param  int  $gradeId  지운 등급 ID
     * @return int 고친 행 수
     */
    public function removeGradeRates(int $gradeId): int;
}
