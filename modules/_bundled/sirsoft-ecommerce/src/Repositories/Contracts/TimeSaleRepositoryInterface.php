<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

/**
 * 타임세일 저장소.
 */
interface TimeSaleRepositoryInterface
{
    /**
     * 한정 수량 세일 상품 줄을 잠그고 수량을 돌려줍니다 (주문 생성 재확인, S14).
     *
     * @param  array<int, int>  $timeSaleIds  타임세일 ID
     * @param  array<int, int>  $productIds  상품 ID
     * @return array<string, int|null> `세일ID:상품ID` → 한정 수량 (한정 수량 세일만)
     */
    public function lockQuotas(array $timeSaleIds, array $productIds): array;

    /**
     * 관리자 목록.
     *
     * @param  array<string, mixed>  $filters  status(upcoming|ongoing|ended)·search·per_page
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator 페이지
     */
    public function paginate(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    /**
     * 공개 목록 (보이는 세일, 진행 중 또는 예정).
     *
     * @param  string  $status  ongoing|upcoming
     * @param  \Carbon\CarbonInterface  $now  기준 시각
     * @return \Illuminate\Support\Collection<int, \Modules\Sirsoft\Ecommerce\Models\TimeSale> 세일 (상품 로드)
     */
    public function publicList(string $status, \Carbon\CarbonInterface $now): \Illuminate\Support\Collection;

    /**
     * 한 건 (상품 줄 로드).
     *
     * @param  int  $id  ID
     * @return \Modules\Sirsoft\Ecommerce\Models\TimeSale|null 세일
     */
    public function find(int $id): ?\Modules\Sirsoft\Ecommerce\Models\TimeSale;

    /**
     * 만들거나 고치고 상품 줄을 맞춥니다.
     *
     * @param  \Modules\Sirsoft\Ecommerce\Models\TimeSale|null  $sale  고칠 세일 (null 이면 새로)
     * @param  array<string, mixed>  $data  세일 값
     * @param  array<int, array<string, mixed>>|null  $products  상품 줄 (null 이면 그대로)
     * @return \Modules\Sirsoft\Ecommerce\Models\TimeSale 세일
     */
    public function save(?\Modules\Sirsoft\Ecommerce\Models\TimeSale $sale, array $data, ?array $products): \Modules\Sirsoft\Ecommerce\Models\TimeSale;

    /**
     * 지웁니다 (소프트 삭제).
     *
     * @param  \Modules\Sirsoft\Ecommerce\Models\TimeSale  $sale  세일
     * @return void 반환값 없음
     */
    public function delete(\Modules\Sirsoft\Ecommerce\Models\TimeSale $sale): void;

    /**
     * 기간이 겹치는 다른 세일에 들어 있는 상품을 찾습니다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  \Carbon\CarbonInterface  $startsAt  시작
     * @param  \Carbon\CarbonInterface  $endsAt  끝
     * @param  int|null  $exceptId  제외할 세일 ID
     * @return \Modules\Sirsoft\Ecommerce\Models\TimeSale|null 겹치는 세일 하나
     */
    public function findOverlapping(array $productIds, \Carbon\CarbonInterface $startsAt, \Carbon\CarbonInterface $endsAt, ?int $exceptId): ?\Modules\Sirsoft\Ecommerce\Models\TimeSale;

    /**
     * 기간이 겹치는 다른 세일에 든 상품 — 상품 ID → 그 세일 이름(먼저 시작하는 세일 하나). 상품 고르기 창의 「다른 세일과 기간 겹침」 배지용 (V2).
     *
     * @param  \Carbon\CarbonInterface  $startsAt  이 세일 시작(UTC)
     * @param  \Carbon\CarbonInterface  $endsAt  이 세일 끝(UTC)
     * @param  int|null  $exceptId  자기 자신(수정 중인 세일)
     * @return array<int, string> 상품 ID → 세일 이름
     */
    public function overlappingProductNames(\Carbon\CarbonInterface $startsAt, \Carbon\CarbonInterface $endsAt, ?int $exceptId): array;

    /**
     * 시작했는데 아직 시작 처리하지 않은 세일 / 끝났는데 종료 처리하지 않은 세일.
     *
     * @param  string  $edge  start|end
     * @param  \Carbon\CarbonInterface  $now  기준 시각
     * @return \Illuminate\Support\Collection<int, \Modules\Sirsoft\Ecommerce\Models\TimeSale> 세일
     */
    public function dueTransitions(string $edge, \Carbon\CarbonInterface $now): \Illuminate\Support\Collection;

    /**
     * 처리 시각을 기록합니다.
     *
     * @param  int  $id  세일 ID
     * @param  string  $column  started_processed_at|ended_processed_at
     * @return void 반환값 없음
     */
    public function markProcessed(int $id, string $column): void;

    /**
     * 세일 상품 ID.
     *
     * @param  int  $id  세일 ID
     * @return array<int, int> 상품 ID
     */
    public function productIds(int $id): array;

    /**
     * 회원의 시작 알림 신청을 모두 지웁니다 (탈퇴·삭제 파기 D26).
     *
     * @param  int  $userId  회원 ID
     * @return int 지운 건수
     */
    public function deleteSubscriptionsByUser(int $userId): int;

    /**
     * 상품이 걸린 세일 상품 연결을 지웁니다 (상품 영구 삭제 — DB CASCADE 에 기대지 않는다).
     *
     * @param  int  $productId  상품 ID
     * @return int 지운 건수
     */
    public function deleteProductLinksByProductId(int $productId): int;

    /**
     * 시작 알림 신청을 만들거나 지웁니다.
     *
     * @param  int  $id  세일 ID
     * @param  int  $userId  회원 ID
     * @param  bool  $subscribe  신청(true)·취소(false)
     * @return void 반환값 없음
     */
    public function setSubscription(int $id, int $userId, bool $subscribe): void;

    /**
     * 회원이 신청한 세일 ID.
     *
     * @param  int  $userId  회원 ID
     * @param  array<int, int>  $saleIds  세일 ID
     * @return array<int, int> 신청한 세일 ID
     */
    public function subscribedSaleIds(int $userId, array $saleIds): array;

    /**
     * 상품이 든 가장 이른 예정 세일(공개)을 찾습니다(상품 상세의 「곧 시작」 줄·알림 신청).
     *
     * @param  int  $productId  상품 ID
     * @param  \Carbon\CarbonInterface  $now  기준 시각
     * @return \Modules\Sirsoft\Ecommerce\Models\TimeSale|null 세일
     */
    public function findUpcomingForProduct(int $productId, \Carbon\CarbonInterface $now): ?\Modules\Sirsoft\Ecommerce\Models\TimeSale;

    /**
     * 아직 알리지 않은 신청자 (활성 회원).
     *
     * @param  int  $id  세일 ID
     * @param  int  $limit  최대
     * @return \Illuminate\Support\Collection<int, \Modules\Sirsoft\Ecommerce\Models\TimeSaleSubscription> 신청 (user 로드)
     */
    public function unnotifiedSubscriptions(int $id, int $limit): \Illuminate\Support\Collection;

    /**
     * 알림 시각을 기록합니다.
     *
     * @param  array<int, int>  $subscriptionIds  신청 ID
     * @return void 반환값 없음
     */
    public function markNotified(array $subscriptionIds): void;

    /**
     * 지운 등급의 줄을 타임세일 등급별 할인율(`grade_rates`, 지운 세일 포함)에서 뺍니다 (등급 삭제).
     *
     * @param  int  $gradeId  지운 등급 ID
     * @return int 고친 행 수
     */
    public function removeGradeRates(int $gradeId): int;
}
