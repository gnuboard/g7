<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Modules\Sirsoft\Ecommerce\Enums\CashReceiptIdentifierType;
use Modules\Sirsoft\Ecommerce\Enums\CashReceiptType;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderCashReceipt;
use Modules\Sirsoft\Ecommerce\Models\OrderPayment;

/**
 * 주문 결제 Repository 인터페이스
 */
interface OrderPaymentRepositoryInterface
{
    /**
     * 주문 ID로 결제 행을 잠금과 함께 조회합니다.
     *
     * 취소 누적액·취소 이력은 현재 값을 읽어 더하거나 덧붙이는 컬럼이라, 두 요청이 같은
     * 값을 읽으면 후행이 선행을 덮어씁니다. 트랜잭션 안에서 행을 잠근 뒤 갱신합니다.
     *
     * @param  int  $orderId  주문 ID
     * @return OrderPayment|null 잠긴 결제 모델 (없으면 null)
     */
    public function findByOrderIdForUpdate(int $orderId): ?OrderPayment;

    /**
     * 현금영수증 발급 성공 시 결제의 요약 컬럼을 갱신합니다.
     *
     * 원본 식별번호는 encrypted cast 로 암호화되어 저장되고, 표시용으로는 마스킹 값만 남는다.
     *
     * @param  OrderPayment  $payment  결제 모델
     * @param  OrderCashReceipt  $receipt  발급 이력
     * @param  CashReceiptType  $type  발급 용도
     * @param  string  $identifier  식별번호 원본
     * @param  string  $identifierMasked  마스킹된 식별번호
     * @param  CashReceiptIdentifierType|null  $identifierType  식별번호 종류
     * @return OrderPayment 갱신된 결제 모델
     */
    public function markCashReceiptIssued(
        OrderPayment $payment,
        OrderCashReceipt $receipt,
        CashReceiptType $type,
        string $identifier,
        string $identifierMasked,
        ?CashReceiptIdentifierType $identifierType,
    ): OrderPayment;

    /**
     * 현금영수증 전액취소 성공 시 결제의 요약 컬럼을 초기화합니다.
     *
     * @param  OrderPayment  $payment  결제 모델
     * @return OrderPayment 갱신된 결제 모델
     */
    public function markCashReceiptCancelled(OrderPayment $payment): OrderPayment;

    /**
     * 재발급용 식별번호 암호문을 폐기합니다. (구매확정 시점)
     *
     * 이력·영수증 URL·마스킹 값은 유지된다.
     *
     * @param  OrderPayment  $payment  결제 모델
     * @return OrderPayment 갱신된 결제 모델
     */
    public function purgeCashReceiptIdentifier(OrderPayment $payment): OrderPayment;

    /**
     * 암호화된 식별번호 원본을 복호화해 반환합니다.
     *
     * APP_KEY 로테이션 등으로 복호화가 실패하면 null 을 반환한다.
     *
     * @param  OrderPayment  $payment  결제 모델
     * @return string|null 식별번호 원본 (부재/복호화 실패 시 null)
     */
    public function resolveCashReceiptIdentifier(OrderPayment $payment): ?string;

    /**
     * 식별번호 암호문이 저장되어 있는지 확인합니다.
     *
     * @param  OrderPayment  $payment  결제 모델
     * @return bool 암호문 존재 여부
     */
    public function hasCashReceiptIdentifier(OrderPayment $payment): bool;

    /**
     * 환불 계좌 정보를 갱신합니다.
     *
     * 주문 취소 시점에 관리자가 입력·수정한 계좌를 반영한다. PG 환불(executePgRefund)이
     * 이 컬럼을 읽어 refundReceiveAccount 를 구성하므로 환불 실행 전에 갱신되어야 한다.
     *
     * @param  OrderPayment  $payment  결제 모델
     * @param  string  $bankCode  은행코드
     * @param  string  $bankName  은행명 (표시용)
     * @param  string  $accountNumber  계좌번호
     * @param  string  $holder  예금주
     * @return OrderPayment 갱신된 결제 모델
     */
    public function updateRefundBank(
        OrderPayment $payment,
        string $bankCode,
        string $bankName,
        string $accountNumber,
        string $holder,
    ): OrderPayment;

    /**
     * 미리 채워 둔 취소 누적을 결제행에 기록합니다.
     *
     * 환불 실행은 취소 누적을 **먼저 채우고 나중에 저장한다**. 채우기는 PG 환불 훅의 입력이기
     * 때문이고(리스너가 "이번이 잔액 전부인가" 를 이 행으로 판정한다), 저장을 미루는 것은 PG 가
     * 거절한 환불이 장부를 깎지 않게 하기 위해서다. 그래서 이 메서드는 **갱신할 값을 받지
     * 않는다** — 무엇을 쓸지는 이미 모델에 담겨 있고, 여기서 하는 일은 그 dirty 속성을 넘기는
     * 것뿐이다.
     *
     * @param  OrderPayment  $payment  채워 둔 결제 모델
     * @return OrderPayment 저장된 결제 모델
     */
    public function savePendingChanges(OrderPayment $payment): OrderPayment;

    /**
     * 동일 PG 거래 ID 가 이미 결제완료(PAID) 상태로 저장되어 있는지 확인합니다.
     *
     * PG 웹훅/콜백의 리플레이(중복 통보) 멱등 처리에 사용한다. transaction_id 컬럼에는
     * DB unique 제약이 없으므로, 중복 콜백이 completePayment 를 두 번 실행해 중복
     * 적립·알림이 발생하는 것을 방지하기 위해 콜백 진입 시점에 조회한다.
     *
     * @param  string|null  $transactionId  PG 거래 ID (빈 값이면 false)
     * @return bool 이미 PAID 로 저장된 거래이면 true
     */
    public function isTransactionPaid(?string $transactionId): bool;

    /**
     * 결제 행을 질의 갱신(모델 이벤트 없음, 배열은 모델 캐스트와 같은 JSON)으로 바꿉니다 — 관계 빌더 갱신과 같은 경로.
     *
     * 결제사 플러그인 공개 계약(가상계좌 발급 기록 등)이 부른다. 수정 시각은 Eloquent 질의 갱신 규칙대로 갱신된다.
     *
     * @param  int  $paymentId  결제 행 id
     * @param  array<string, mixed>  $attributes  컬럼 => 값
     * @return void 반환값 없음
     */
    public function updatePaymentColumns(int $paymentId, array $attributes): void;

    /**
     * 결제 meta 를 유니코드 비이스케이프 JSON 원문으로 씁니다. (모델 이벤트 없음)
     *
     * @param  int  $paymentId  결제 행 id
     * @param  array<string, mixed>  $meta  meta
     * @param  bool  $touch  수정 시각을 갱신할지
     * @return void 반환값 없음
     */
    public function writeUnescapedPaymentMeta(int $paymentId, array $meta, bool $touch): void;

    /**
     * 주문에 딸린 결제 행의 칸을 모델 이벤트·수정 시각 갱신 없이 덮어씁니다. (개인정보 보유기간 처리)
     *
     * 파기는 행의 변경이 아니라서 수정 시각을 건드리지 않는다. 무엇을 지울지는 호출한 서비스가 정한다.
     *
     * @param  int  $orderId  주문 ID
     * @param  array<string, mixed>  $values  컬럼 => 값
     * @return int 갱신된 행 수
     */
    public function updateColumnsQuietlyByOrderId(int $orderId, array $values): int;

    /**
     * 주문에 딸린 결제 행을 모두 삭제합니다. (개인정보 보유기간 삭제 — DB CASCADE 에 기대지 않는 명시 삭제)
     *
     * 현금영수증 이력이 결제를 참조하므로 호출자는 현금영수증 이력을 먼저 지운다. 모델 이벤트는 발행하지 않는다(질의 삭제).
     *
     * @param  int  $orderId  주문 ID
     * @return int 삭제된 행 수
     */
    public function deleteByOrderId(int $orderId): int;

    /**
     * 결제 행을 모델 저장(변경분만, 모델 이벤트 발생)으로 갱신합니다.
     *
     * 결제사 플러그인 공개 계약(결제 완료·실패·meta 갱신 등)이 부른다.
     *
     * @param  OrderPayment  $payment  결제 행
     * @param  array<string, mixed>  $attributes  컬럼 => 값
     * @return void 반환값 없음
     */
    public function updatePayment(OrderPayment $payment, array $attributes): void;

    /**
     * 결제 행 속성을 그대로 채워 저장합니다(fillable 무시, null 도 기록, 모델 이벤트 발생).
     *
     * @param  OrderPayment  $payment  결제 행
     * @param  array<string, mixed>  $attributes  컬럼 => 값
     * @return void 반환값 없음
     */
    public function forceSavePayment(OrderPayment $payment, array $attributes): void;

    /**
     * 주문에 결제사 샘플 결제 행이 없으면 팩토리로 만듭니다(개발 환경 전용 — API 문서 실측 샘플).
     *
     * @param  Order  $order  주문
     * @param  string  $provider  결제사 id
     * @param  array<string, mixed>  $attributes  결제 행 값
     * @return void 반환값 없음
     */
    public function ensureSamplePayment(Order $order, string $provider, array $attributes): void;
}
