<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;

/**
 * 판매가 할인 사용 원장 저장소 — 회원별 월 한도·타임세일 한정 수량·1인 한도.
 */
interface DiscountUsageRepositoryInterface
{
    /**
     * 활성 사용 수량을 (규칙, 상품)별로 셉니다.
     *
     * @param  string  $kind  원장 종류
     * @param  array<int, int>  $ruleIds  규칙 ID
     * @param  array<int, int>  $productIds  상품 ID
     * @param  bool  $lock  행 잠금 (주문 생성 재확인)
     * @return array<string, int> `규칙ID:상품ID` → 수량
     */
    public function activeQuantityByRuleProduct(string $kind, array $ruleIds, array $productIds, bool $lock = false): array;

    /**
     * 활성 사용 수량을 규칙별로 셉니다(관리자 목록의 남은 수량 표시).
     *
     * @param  string  $kind  원장 종류
     * @param  array<int, int>  $ruleIds  규칙 ID
     * @return array<int, int> 규칙ID → 수량
     */
    public function activeQuantityByRule(string $kind, array $ruleIds): array;

    /**
     * 회원별 월 한도의 활성 사용 금액.
     *
     * @param  string  $ruleType  규칙 종류 (timesale·exhibition·grade·coupon)
     * @param  int  $ruleId  규칙 ID
     * @param  int  $userId  회원 ID
     * @param  string  $periodKey  YYYY-MM
     * @param  bool  $lock  행 잠금 (주문 생성 트랜잭션의 재확인, S13)
     * @return float 사용 금액
     */
    public function activeMonthAmount(string $ruleType, int $ruleId, int $userId, string $periodKey, bool $lock = false): float;

    /**
     * 타임세일 1인 활성 사용 수량 (회원 ID 또는 비회원 키).
     *
     * @param  int  $timeSaleId  타임세일 ID
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $guestKey  비회원 키 (이메일 해시)
     * @param  bool  $lock  행 잠금
     * @return int 수량
     */
    public function activePerUserQuantity(int $timeSaleId, ?int $userId, ?string $guestKey, bool $lock = false): int;

    /**
     * 원장 행을 만듭니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  행
     * @return void 반환값 없음
     */
    public function createMany(array $rows): void;

    /**
     * 주문(또는 그 주문상품 일부)의 활성 행을 풉니다. 수량을 주면 그만큼 줄이고 0 이 되면 푼다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<int, int>|null  $optionQuantities  주문상품 ID → 푸는 수량 (null 이면 주문 전체)
     * @return int 바뀐 행 수
     */
    public function release(int $orderId, ?array $optionQuantities = null): int;

    /**
     * 주문상품 행이 갈릴 때 그 행의 활성 원장에서 떼어 낸 수량만큼을 새 행으로 옮깁니다.
     *
     * @param  int  $fromOptionId  원 주문상품 ID
     * @param  int  $toOptionId  떼어 낸 새 주문상품 ID
     * @param  int  $quantity  떼어 낸 수량
     * @param  int  $fromQuantity  분할 전 원 행 수량
     * @param  bool  $includeReleased  풀린(released) 행도 옮길지 — 취소 행의 일부 수량을 되살릴 때
     * @return int 옮긴 행 수
     */
    public function splitOrderOption(int $fromOptionId, int $toOptionId, int $quantity, int $fromQuantity, bool $includeReleased = false): int;

    /**
     * 병합으로 지워지는 주문상품 행의 원장을 남는 행으로 옮깁니다.
     *
     * @param  int  $fromOptionId  지워지는 주문상품 ID
     * @param  int  $toOptionId  남는 주문상품 ID
     * @return int 옮긴 행 수
     */
    public function transferOrderOption(int $fromOptionId, int $toOptionId): int;

    /**
     * 주문의 풀린(released) 원장 행을 잠가 읽습니다. (재활성 때 다시 active 로 돌릴 후보 — 계획 9-5 P15)
     *
     * @param  int  $orderId  주문 ID
     * @param  array<int, int>  $optionIds  주문상품 ID (이 행들에 걸린 원장)
     * @param  array<int, int>  $couponIds  주문 단위 쿠폰 원장의 쿠폰 ID (주문상품 없이 걸린 행)
     * @return Collection<int, DiscountUsage> 원장 행
     */
    public function releasedForReactivation(int $orderId, array $optionIds, array $couponIds): Collection;

    /**
     * 원장 행을 다시 active 로 돌립니다. 같은 주문상품에 같은 키의 active 행이 이미 있으면 그 행에 합칩니다.
     *
     * @param  array<int, int>  $ids  원장 행 ID
     * @return int 바뀐 행 수
     */
    public function activate(array $ids): int;
}
