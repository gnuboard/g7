<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Mileage\Data;

use App\Contracts\Extension\HookPayloadInterface;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;

/**
 * 마일리지 장부 변동 한 건 (공개 계약 DTO — `sirsoft-ecommerce.mileage.after_balance_change` 의 인자)
 *
 * 회원 마일리지 잔액을 바꾼 거래 한 건이다. 실제로 쓴 거래에만 나고(멱등 재호출·0원은 없음), 커밋 뒤에 난다.
 * 큐 리스너도 같은 객체를 받는다(`HookPayloadInterface`). 외부 포인트 장부·회계 연동이 이 한 훅으로 모든 변동을 받는다.
 *
 * @since 1.4.2
 */
final readonly class MileageBalanceChange implements HookPayloadInterface
{
    /**
     * MileageBalanceChange 생성자
     *
     * @param  int  $transactionId  마일리지 거래 id (적립 증액이면 증액된 적립 거래)
     * @param  int  $userId  회원 id
     * @param  MileageTransactionTypeEnum  $type  거래 유형
     * @param  float  $signedAmount  부호 있는 변동액 (감소는 음수)
     * @param  string  $currency  통화 코드
     * @param  float  $balanceAfter  변동 직후 그 통화 잔액
     * @param  string|null  $reason  부가 사유 (소멸의 withdrawal·deletion 등, 없으면 null)
     * @param  int|null  $orderId  주문 id
     * @param  int|null  $orderCancelId  취소 신청서 id
     * @param  int|null  $orderRefundId  환불 신청서 id
     * @param  int|null  $claimPaymentId  클레임 추가결제 id
     */
    public function __construct(
        public int $transactionId,
        public int $userId,
        public MileageTransactionTypeEnum $type,
        public float $signedAmount,
        public string $currency,
        public float $balanceAfter,
        public ?string $reason,
        public ?int $orderId,
        public ?int $orderCancelId,
        public ?int $orderRefundId,
        public ?int $claimPaymentId,
    ) {}

    /**
     * 큐로 실을 값을 돌려줍니다.
     *
     * @return array<string, mixed> 필드 값
     */
    public function toHookPayload(): array
    {
        return get_object_vars($this);
    }

    /**
     * 실린 값으로 되살립니다.
     *
     * @param  array<string, mixed>  $data  `toHookPayload()` 값 (직렬화기가 복원한 뒤)
     * @return static 변동
     */
    public static function fromHookPayload(array $data): static
    {
        $type = $data['type'] ?? null;

        return new self(
            transactionId: (int) ($data['transactionId'] ?? 0),
            userId: (int) ($data['userId'] ?? 0),
            type: $type instanceof MileageTransactionTypeEnum ? $type : MileageTransactionTypeEnum::from((string) $type),
            signedAmount: (float) ($data['signedAmount'] ?? 0),
            currency: (string) ($data['currency'] ?? ''),
            balanceAfter: (float) ($data['balanceAfter'] ?? 0),
            reason: isset($data['reason']) ? (string) $data['reason'] : null,
            orderId: isset($data['orderId']) ? (int) $data['orderId'] : null,
            orderCancelId: isset($data['orderCancelId']) ? (int) $data['orderCancelId'] : null,
            orderRefundId: isset($data['orderRefundId']) ? (int) $data['orderRefundId'] : null,
            claimPaymentId: isset($data['claimPaymentId']) ? (int) $data['claimPaymentId'] : null,
        );
    }
}
