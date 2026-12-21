<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentRefund;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;

/**
 * 개인결제 Repository 인터페이스
 *
 * 개인결제 요청·거래·환불·현금영수증 네 테이블의 데이터 접근을 한 곳에 둔다 — 네 테이블은 언제나
 * 요청 한 건을 축으로 함께 읽히고 쓰인다.
 */
interface PersonalPaymentRepositoryInterface
{
    /**
     * 개인결제를 만듭니다.
     *
     * @param  array<string, mixed>  $data  값
     * @return PersonalPayment 만든 개인결제
     */
    public function create(array $data): PersonalPayment;

    /**
     * 개인결제를 고칩니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $data  값
     * @return PersonalPayment 고친 개인결제
     */
    public function update(PersonalPayment $payment, array $data): PersonalPayment;

    /**
     * 개인결제를 소프트 삭제합니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function delete(PersonalPayment $payment): void;

    /**
     * 번호로 찾습니다.
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @return PersonalPayment|null 없으면 null
     */
    public function findByNumber(string $paymentNumber): ?PersonalPayment;

    /**
     * 번호로 행을 잠가 찾습니다. (트랜잭션 안에서 부른다)
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @return PersonalPayment|null 없으면 null
     */
    public function findByNumberForUpdate(string $paymentNumber): ?PersonalPayment;

    /**
     * id 로 행을 잠가 찾습니다. (트랜잭션 안에서 부른다)
     *
     * @param  int  $id  개인결제 ID
     * @return PersonalPayment|null 없으면 null
     */
    public function findForUpdate(int $id): ?PersonalPayment;

    /**
     * 링크 토큰 해시로 찾습니다. (삭제 건은 찾지 않는다)
     *
     * @param  string  $tokenHash  sha256 해시
     * @return PersonalPayment|null 없으면 null
     */
    public function findByTokenHash(string $tokenHash): ?PersonalPayment;

    /**
     * 여러 번호로 찾습니다. (일괄 처리)
     *
     * @param  array<int, string>  $paymentNumbers  번호 목록
     * @return Collection<int, PersonalPayment> 개인결제 목록
     */
    public function findManyByNumbers(array $paymentNumbers): Collection;

    /**
     * 관리자 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $filters  필터
     * @return LengthAwarePaginator 페이지
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator;

    /**
     * 상태 칩 숫자를 셉니다. (상태 필터를 뺀 나머지 필터 기준)
     *
     * @param  array<string, mixed>  $filters  필터
     * @return array<string, int> 상태 값 => 건수 (+ all)
     */
    public function statusCounts(array $filters): array;

    /**
     * 내보내기 대상 쿼리를 만듭니다. (목록과 같은 필터를 지난다)
     *
     * @param  array<string, mixed>  $filters  필터
     * @param  array<int, int>|null  $ids  선택 id (null 이면 필터 전체)
     * @return Builder 쿼리
     */
    public function newExportQuery(array $filters, ?array $ids = null): Builder;

    /**
     * 원 주문에 연결된 개인결제 목록을 반환합니다.
     *
     * @param  int  $orderId  주문 ID
     * @return Collection<int, PersonalPayment> 목록
     */
    public function listForOrder(int $orderId): Collection;

    /**
     * 여러 주문의 연결 개인결제를 주문별로 묶어 반환합니다.
     *
     * @param  array<int, int>  $orderIds  주문 ID 목록
     * @return Collection<int, Collection<int, PersonalPayment>> 주문 ID => 목록
     */
    public function listGroupedByOrders(array $orderIds): Collection;

    /**
     * 회원 본인의 개인결제 목록을 조회합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  array<string, mixed>  $filters  필터 (status, per_page)
     * @return LengthAwarePaginator 페이지
     */
    public function paginateForUser(int $userId, array $filters): LengthAwarePaginator;

    /**
     * 기한이 지난 열린 건(결제 대기·입금 대기)을 반환합니다.
     *
     * @param  CarbonInterface  $now  기준 시각
     * @param  int  $limit  최대 건수
     * @return Collection<int, PersonalPayment> 목록
     */
    public function listPastDueOpen(CarbonInterface $now, int $limit): Collection;

    /**
     * 거래를 만듭니다.
     *
     * @param  array<string, mixed>  $data  값
     * @return PersonalPaymentTransaction 거래
     */
    public function createTransaction(array $data): PersonalPaymentTransaction;

    /**
     * 거래를 고칩니다.
     *
     * @param  PersonalPaymentTransaction  $transaction  거래
     * @param  array<string, mixed>  $data  값
     * @return PersonalPaymentTransaction 거래
     */
    public function updateTransaction(PersonalPaymentTransaction $transaction, array $data): PersonalPaymentTransaction;

    /**
     * 열린 거래(진행 중·입금 대기)를 반환합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return Collection<int, PersonalPaymentTransaction> 거래 목록
     */
    public function openTransactions(int $personalPaymentId): Collection;

    /**
     * 가장 최근 거래를 반환합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return PersonalPaymentTransaction|null 거래
     */
    public function latestTransaction(int $personalPaymentId): ?PersonalPaymentTransaction;

    /**
     * 결제 완료 거래를 반환합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return PersonalPaymentTransaction|null 거래
     */
    public function paidTransaction(int $personalPaymentId): ?PersonalPaymentTransaction;

    /**
     * PG 거래 ID 로 거래를 찾습니다.
     *
     * @param  string  $transactionId  PG 거래 ID
     * @return PersonalPaymentTransaction|null 거래
     */
    public function findTransactionByPgId(string $transactionId): ?PersonalPaymentTransaction;

    /**
     * 결제 기록(입금 대기 이상으로 간 거래)이 있는지 확인합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return bool 있으면 true
     */
    public function hasPaymentRecord(int $personalPaymentId): bool;

    /**
     * 환불을 만듭니다.
     *
     * @param  array<string, mixed>  $data  값
     * @return PersonalPaymentRefund 환불
     */
    public function createRefund(array $data): PersonalPaymentRefund;

    /**
     * 환불을 고칩니다.
     *
     * @param  PersonalPaymentRefund  $refund  환불
     * @param  array<string, mixed>  $data  값
     * @return PersonalPaymentRefund 환불
     */
    public function updateRefund(PersonalPaymentRefund $refund, array $data): PersonalPaymentRefund;

    /**
     * 처리 중 환불이 있는지 확인합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return bool 있으면 true
     */
    public function hasPendingRefund(int $personalPaymentId): bool;

    /**
     * 현금영수증 이력을 만듭니다.
     *
     * @param  array<string, mixed>  $data  값
     * @return PersonalPaymentCashReceipt 이력
     */
    public function createCashReceipt(array $data): PersonalPaymentCashReceipt;

    /**
     * 현금영수증 이력을 고칩니다.
     *
     * @param  PersonalPaymentCashReceipt  $receipt  이력
     * @param  array<string, mixed>  $data  값
     * @return PersonalPaymentCashReceipt 이력
     */
    public function updateCashReceipt(PersonalPaymentCashReceipt $receipt, array $data): PersonalPaymentCashReceipt;

    /**
     * 활성 발급 이력을 반환합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return PersonalPaymentCashReceipt|null 이력
     */
    public function activeCashReceipt(int $personalPaymentId): ?PersonalPaymentCashReceipt;

    /**
     * 이 발급 행까지의 발급 이력 수를 셉니다. (공급자 발급 회차)
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @param  int  $receiptId  발급 행 ID
     * @return int 회차
     */
    public function countCashReceiptIssuesUpTo(int $personalPaymentId, int $receiptId): int;

    /**
     * 완료된 환불의 현금(PG·송금) 몫 합계를 반환합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return float 합계
     */
    public function sumCompletedRefundPgAmount(int $personalPaymentId): float;

    /**
     * 완료된 환불의 마일리지 복원 몫 합계를 반환합니다.
     *
     * @param  int  $personalPaymentId  개인결제 ID
     * @return float 합계
     */
    public function sumCompletedRefundMileageAmount(int $personalPaymentId): float;

    /**
     * 활동 로그를 쪽나눔으로 반환합니다. (요청·거래·환불 로그 합산)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $filters  필터 (per_page, sort_order)
     * @return LengthAwarePaginator 페이지
     */
    public function paginateActivityLogs(PersonalPayment $payment, array $filters): LengthAwarePaginator;

    /**
     * 날짜별 결제 집계를 반환합니다. (거래 결제 시각 기준)
     *
     * @param  CarbonInterface  $from  시작(UTC)
     * @param  CarbonInterface  $to  끝(UTC, 미포함)
     * @return array{count: int, amount: float, mileage: float} 집계
     */
    public function sumPaidBetween(CarbonInterface $from, CarbonInterface $to): array;

    /**
     * 날짜별 환불 합계를 반환합니다. (환불 완료 시각 기준)
     *
     * @param  CarbonInterface  $from  시작(UTC)
     * @param  CarbonInterface  $to  끝(UTC, 미포함)
     * @return float 환불액
     */
    public function sumRefundedBetween(CarbonInterface $from, CarbonInterface $to): float;

    /**
     * 보유기간이 지난 종결 건을 반환합니다. (개인정보 가림 대상)
     *
     * @param  CarbonInterface  $closedBefore  이 시각 전에 종결된 건
     * @param  int  $limit  최대 건수
     * @return Collection<int, PersonalPayment> 목록
     */
    public function listRetentionDue(CarbonInterface $closedBefore, int $limit): Collection;

    /**
     * 보유기간이 지난 종결 건 수를 셉니다.
     *
     * @param  CarbonInterface  $closedBefore  이 시각 전에 종결된 건
     * @return int 건수
     */
    public function countRetentionDue(CarbonInterface $closedBefore): int;

    /**
     * 보유기간이 지난 종결 건을 쪽나눔으로 반환합니다. (개인정보 보유기간 화면 대상 목록)
     *
     * @param  CarbonInterface  $closedBefore  이 시각 전에 종결된 건
     * @param  int  $page  쪽
     * @param  int  $perPage  쪽 크기
     * @return LengthAwarePaginator 페이지
     */
    public function paginateRetentionDue(CarbonInterface $closedBefore, int $page, int $perPage): LengthAwarePaginator;

    /**
     * 개인결제의 받는 사람 개인정보를 가립니다. (이름·휴대폰·이메일·현금영수증 식별번호·환불 계좌·입금자명)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return void
     */
    public function anonymize(PersonalPayment $payment): void;
}
