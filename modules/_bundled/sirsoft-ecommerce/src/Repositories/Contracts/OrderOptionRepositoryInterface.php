<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;

/**
 * 주문 옵션 리포지토리 인터페이스
 *
 * 주문 옵션의 데이터 접근을 위한 인터페이스입니다.
 */
interface OrderOptionRepositoryInterface
{
    /**
     * ID로 주문 옵션을 조회합니다.
     *
     * @param  int  $id  주문 옵션 ID
     * @return OrderOption 조회된 주문 옵션
     *
     * @throws ModelNotFoundException 조회 실패 시
     */
    public function findOrFail(int $id): OrderOption;

    /**
     * 주문 옵션을 업데이트합니다.
     *
     * @param  OrderOption  $option  대상 옵션
     * @param  array  $data  업데이트 데이터
     * @return bool 업데이트 성공 여부
     */
    public function update(OrderOption $option, array $data): bool;

    /**
     * 주문 옵션을 저장합니다.
     *
     * @param  OrderOption  $option  대상 옵션
     * @return bool 저장 성공 여부
     */
    public function save(OrderOption $option): bool;

    /**
     * 상품 ID로 주문 옵션 개수를 조회합니다.
     *
     * @param  int  $productId  상품 ID
     * @return int 주문 옵션 개수
     */
    public function countByProductId(int $productId): int;

    /**
     * 상품 옵션 ID 배열에 연결된 주문 옵션이 하나라도 존재하는지 확인합니다.
     *
     * 옵션 삭제 시 주문 이력 존재 여부 검증에 사용됩니다.
     *
     * @param  array  $productOptionIds  상품 옵션 ID 배열
     * @return bool 주문 이력 존재 여부
     */
    public function existsByProductOptionIds(array $productOptionIds): bool;

    /**
     * 병합 후보 옵션을 검색합니다.
     *
     * 동일 주문, 동일 상품, 동일 상품옵션, 동일 상태이며
     * 형제 관계(같은 parent_option_id 또는 부모-자식)인 레코드를 찾습니다.
     *
     * @param  OrderOption  $option  기준 옵션
     * @param  OrderStatusEnum  $status  대상 상태
     * @return OrderOption|null 병합 후보 (없으면 null)
     */
    public function findMergeCandidate(OrderOption $option, OrderStatusEnum $status): ?OrderOption;

    /**
     * 주문 옵션을 삭제합니다.
     *
     * @param  OrderOption  $option  삭제 대상
     * @return bool 삭제 성공 여부
     */
    public function delete(OrderOption $option): bool;

    /**
     * ID 목록으로 주문 옵션을 조회하고 ID 키 맵으로 반환합니다 (bulk activity log lookup).
     *
     * @param  array<int, int>  $ids  주문 옵션 ID 목록
     * @return Collection<int, OrderOption> id => OrderOption 매핑
     */
    public function findByIdsKeyed(array $ids): Collection;

    /**
     * ID 목록으로 주문 옵션 스냅샷(배열)을 조회하고 ID 키 맵으로 반환합니다 (ChangeDetector용).
     *
     * @param  array<int, int>  $ids  주문 옵션 ID 목록
     * @return array<int, array> id => 주문 옵션 속성 배열 매핑
     */
    public function getSnapshotsByIds(array $ids): array;

    /**
     * 주문 옵션 ID 목록으로 고유한 주문 ID 목록을 조회합니다.
     *
     * @param  array<int, int>  $optionIds  주문 옵션 ID 목록
     * @return array<int, int> 고유 주문 ID 목록
     */
    public function getOrderIdsByOptionIds(array $optionIds): array;

    /**
     * 피흡수 옵션의 분할 자식 옵션들을 생존 옵션으로 이전합니다.
     *
     * @param  int  $fromParentId  기존 부모 옵션 ID
     * @param  int  $toParentId  이전 대상 부모 옵션 ID
     * @return int 업데이트된 레코드 수
     */
    public function transferChildren(int $fromParentId, int $toParentId): int;

    /**
     * 병합으로 사라지는 옵션을 가리키던 클레임 신청상품 행을 생존 옵션으로 옮깁니다.
     *
     * 환불·취소·반품·교환 신청상품 4종은 모두 `order_option_id` 에 `cascadeOnDelete()` 가 걸려
     * 있어, 옮기지 않고 피흡수 행을 지우면 접수 때 기록한 신청상품이 함께 지워진다.
     *
     * @param  int  $fromOrderOptionId  피흡수 옵션 ID
     * @param  int  $toOrderOptionId  생존 옵션 ID
     * @return int 옮긴 신청상품 행 수 (4종 합계)
     */
    public function transferClaimOptionReferences(int $fromOrderOptionId, int $toOrderOptionId): int;

    /**
     * 취소(복원)된 옵션의 재고 차감 플래그를 해제합니다.
     *
     * 주문 취소 재고 복원 후, 해당 주문·상품옵션의 CANCELLED 상태 행 중
     * is_stock_deducted=true 인 행을 false 로 정리합니다 (잔여 미취소 행은 유지).
     *
     * @param  int  $orderId  주문 ID
     * @param  int  $productOptionId  상품 옵션 ID
     * @return int 업데이트된 레코드 수
     */
    public function clearStockDeductedForCancelledOptions(int $orderId, int $productOptionId): int;

    /**
     * 특정 주문일의 상품 순매출을 합산합니다 (대시보드 집계).
     *
     * 매출 반영 상태(option_status)의 주문상품만 대상으로, 옵션별
     * unit_price × quantity 를 합산합니다(quantity 는 분할 뒤 잔여 수량 — cancelled_quantity 는
     * 이력이라 빼지 않는다).
     * 날짜는 주문(orders.ordered_at) 기준으로 귀속합니다.
     *
     * @param  string  $date  집계 기준 날짜 (Y-m-d, 사이트 표준시의 하루)
     * @return float 상품 순매출 합계
     */
    public function sumNetSalesOnDate(string $date): float;

    /**
     * 특정 주문일의 판매 수량을 합산합니다 (대시보드 집계).
     *
     * 매출 반영 상태(option_status)의 주문상품만 대상으로, quantity 합을 냅니다
     * (cancelled_quantity 는 이력 카운터라 빼지 않는다).
     *
     * @param  string  $date  집계 기준 날짜 (Y-m-d, 사이트 표준시의 하루)
     * @return int 판매 수량 합계
     */
    public function sumNetQuantityOnDate(string $date): int;

    /**
     * 특정 주문일의 옵션 상태별 판매 수량을 집계합니다 (일 집계의 상태별 수량 기록 — 「오늘」 배지는 주문 수를 따로 센다).
     *
     * 당일 주문(orders.ordered_at)의 모든 주문상품을 option_status 로
     * 그룹화하여 상태별 수량(quantity 합)을 반환합니다.
     *
     * @param  string  $date  집계 기준 날짜 (Y-m-d, 사이트 표준시의 하루)
     * @return array<string, int> option_status 값 => 수량 합 매핑
     */
    public function countByOptionStatusOnDate(string $date): array;

    /**
     * 주문에 속한 주문옵션 ID 를 모두 조회합니다 (주문 삭제 정리용).
     *
     * @param  int  $orderId  주문 ID
     * @return array<int, int> 주문옵션 ID 목록
     */
    public function getIdsByOrderId(int $orderId): array;

    /**
     * 여러 주문의 주문옵션 행을 한 번에 조회합니다 (주문 목록의 합계 적립 계산용).
     *
     * @param  array<int, int>  $orderIds  주문 ID 목록
     * @return Collection<int, OrderOption> 주문옵션 행 (빈 목록이면 빈 컬렉션)
     */
    public function getByOrderIds(array $orderIds): Collection;

    /**
     * 주문상품 한 행을 배타 잠금합니다. (트랜잭션 안에서만 뜻이 있다)
     *
     * @param  int  $id  주문상품 ID
     * @return OrderOption|null 잠근 행의 최신 값 (없으면 null)
     */
    public function lockById(int $id): ?OrderOption;

    /**
     * 한 주문의 상품 행 전부를 잠그며 최신 값으로 읽습니다.
     *
     * 이미 열린 트랜잭션 안에서는 일반 조회가 트랜잭션을 연 시점의 값을 돌려주므로, 잠근 뒤의 판단에는 이 조회를 쓴다.
     *
     * @param  int  $orderId  주문 ID
     * @return Collection<int, OrderOption> 상품 행 (ID 오름차순)
     */
    public function getByOrderIdForUpdate(int $orderId): Collection;

    /**
     * 주문에 아직 살아 있는(취소·반품완료·교환완료가 아닌) 주문상품 행이 있는지 봅니다.
     *
     * @param  int  $orderId  주문 ID
     * @return bool 살아 있는 행이 하나라도 있으면 true
     */
    public function hasLiveOptions(int $orderId): bool;

    /**
     * 주문에서 취소 상태인 주문상품 행 ID 를 가져옵니다.
     *
     * @param  int  $orderId  주문 ID
     * @return array<int, int> 주문옵션 ID 목록
     */
    public function getCancelledIdsByOrderId(int $orderId): array;

    /**
     * 주문에 딸린 주문 옵션 행의 칸을 모델 이벤트·수정 시각 갱신 없이 덮어씁니다. (개인정보 보유기간 처리)
     *
     * 파기는 행의 변경이 아니라서 수정 시각을 건드리지 않는다. 무엇을 지울지는 호출한 서비스가 정한다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<string, mixed>  $values  컬럼 => 값
     * @return int 갱신된 행 수
     */
    public function updateColumnsQuietlyByOrderId(int $orderId, array $values): int;

    /**
     * 주문에 딸린 주문 옵션 행을 모두 삭제합니다. (개인정보 보유기간 삭제 — DB CASCADE 에 기대지 않는 명시 삭제)
     *
     * 행 자신의 주문 ID(order_id) 로 고른다. 모델 이벤트는 발행하지 않는다(질의 삭제).
     *
     * @param  int  $orderId  주문 ID
     * @return int 삭제된 행 수
     */
    public function deleteByOrderId(int $orderId): int;

    /**
     * 자동 구매확정(또는 예고) 대상 후보 주문상품을 조회합니다.
     *
     * 배송완료 상태이고 기산 시각(주문상품 → 배송 행의 마지막 delivered_at)이 기준 시각 이전이며 주문이 취소·환불 계열이 아닌 행.
     * 열린 클레임 수량은 호출자가 `ClaimQuantityGuard` 로 거른다. 결과 행에 `auto_confirm_basis_at`(기산 시각)이 실린다.
     *
     * @param  CarbonImmutable  $dueBefore  기산 시각 상한 (지금 − N×24시간)
     * @param  int  $limit  최대 행 수
     * @param  bool  $onlyUnnotified  예고를 보내지 않은 행만
     * @param  OrderOption|null  $after  이 행 다음부터 (주문 ID·행 ID 순 이어 읽기, null 이면 처음부터)
     * @param  CarbonImmutable|null  $dueAfter  기산 시각 하한 (이 시각보다 뒤, null 이면 제한 없음)
     * @return Collection<int, OrderOption> 후보 (주문 로드, 주문 ID·행 ID 순)
     */
    public function findAutoConfirmCandidates(CarbonImmutable $dueBefore, int $limit, bool $onlyUnnotified = false, ?OrderOption $after = null, ?CarbonImmutable $dueAfter = null): Collection;

    /**
     * 자동 구매확정 예고를 보낸 시각을 기록합니다.
     *
     * @param  array<int, int>  $optionIds  주문상품 ID
     * @return int 갱신 행 수
     */
    public function markAutoConfirmNotified(array $optionIds): int;

    /**
     * 지정한 주문상품 행의 상태만 옮깁니다.
     *
     * 주문 단위 배송완료·구매확정 동기화에서 상품 단위 전이 규칙으로 갈 수 없는 행을 종전 raw 동기화와 같게
     * 옮길 때 쓴다. 취소·클레임 등 동기화 제외 상태의 행은 건드리지 않는다. 시각은 비어 있을 때만 채우고,
     * 이미 확정된 행의 확정 주체는 덮지 않는다.
     *
     * @param  array<int, int>  $optionIds  주문상품 ID 배열
     * @param  string  $status  변경할 상태값
     * @return int 변경된 옵션 개수
     */
    public function bulkSyncStatusByIds(array $optionIds, string $status): int;
}
