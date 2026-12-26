<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Payment;

use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\ChargeAmount;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\PersonalPaymentRecord;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;

/**
 * 개인결제 조회·기록 공개 계약 (결제사 플러그인용)
 *
 * 콜백이 PP 번호를 받으면 이 계약으로 개인결제를 찾고(`findPersonalPaymentModel`), 승인은 공개 Support
 * `PersonalPaymentCallback::approveAndRedirect()` 에 맡긴다. 가상계좌 입금 통보·결제창 닫힘은 이 계약의 기록 메서드를 부른다.
 *
 * @since 1.4.3
 */
interface PersonalPaymentLookup
{
    /** 계약 판 — 메서드 추가는 판을 올리지 않는다(구현은 이커머스만) */
    public const VERSION = 1;

    /**
     * 결제사 콜백의 주문번호가 개인결제 번호인지 확인합니다.
     *
     * @param  string  $number  콜백 주문번호
     * @return bool 개인결제 번호면 true
     */
    public function isPersonalPaymentNumber(string $number): bool;

    /**
     * 번호로 개인결제 Model 을 찾습니다. (그 PG 로 시도한 건이거나 아직 시도가 없는 건만, 읽기 전용)
     *
     * @param  string  $number  번호
     * @param  string|array<int, string>  $pg  결제사 id
     * @return PersonalPayment|null 없으면 null
     */
    public function findPersonalPaymentModel(string $number, string|array $pg): ?PersonalPayment;

    /**
     * 개인결제를 DTO 로 바꿉니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return PersonalPaymentRecord DTO
     */
    public function describePersonalPayment(PersonalPayment $payment): PersonalPaymentRecord;

    /**
     * 이 시도의 결제 통화 청구액(최소 단위 정수)을 계산합니다. (승인 전 대조용)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  PersonalPaymentTransaction|null  $transaction  시도 (null 이면 최근 시도)
     * @return ChargeAmount 청구액
     */
    public function resolvePersonalPaymentCharge(PersonalPayment $payment, ?PersonalPaymentTransaction $transaction = null): ChargeAmount;

    /**
     * 가상계좌 입금 통보를 반영합니다.
     *
     * @param  string  $number  번호
     * @param  string  $pg  결제사 id
     * @param  float  $amount  입금액 (기준 통화)
     * @param  string|null  $transactionId  PG 거래 ID
     * @param  string|null  $depositorName  입금자명
     * @return bool 반영(또는 이미 반영)이면 true
     */
    public function recordPersonalPaymentDeposit(string $number, string $pg, float $amount, ?string $transactionId, ?string $depositorName): bool;

    /**
     * 기한이 지났거나 취소된 뒤 들어온 입금을 기록합니다. (결제 완료로 바꾸지 않고 운영자에게 알린다)
     *
     * @param  string  $number  번호
     * @param  string  $pg  결제사 id
     * @param  float  $amount  입금액
     * @param  string|null  $transactionId  PG 거래 ID
     * @param  string|null  $depositorName  입금자명
     * @return bool 기록했으면 true
     */
    public function recordPersonalPaymentDepositAfterClose(string $number, string $pg, float $amount, ?string $transactionId, ?string $depositorName): bool;

    /**
     * 결제창 닫힘·실패를 기록합니다. (결제 대기로 남아 다시 결제할 수 있다)
     *
     * @param  string  $number  번호
     * @param  string  $pg  결제사 id
     * @param  string|null  $code  닫힘·실패 코드
     * @return bool 기록했으면 true
     */
    public function markPersonalPaymentWindowClosed(string $number, string $pg, ?string $code): bool;
}
