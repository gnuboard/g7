<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 재고 변동 사유 (공개 — `stock.after_change` 줄의 `reason`)
 *
 * | 사유 | 경로 | 방향 |
 * | --- | --- | --- |
 * | ORDER | 주문 생성 시 차감(무통장 등 주문 시점 차감 설정) | deduct |
 * | PAYMENT | 결제 완료 시 차감 | deduct |
 * | MANUAL_PAID | 관리자가 결제 전 주문을 결제완료로 올림 | deduct |
 * | REACTIVATE | 취소된 주문·줄을 판매 상태로 되살림(재차감) | deduct |
 * | CANCEL | 주문 전체 취소 복원 | restore |
 * | PARTIAL_CANCEL | 부분 취소 복원 | restore |
 * | REFUND | 환불 신청 실행 복원 | restore |
 * | RETURN | 반품 회수 완료 복원 | restore |
 * | EXCHANGE_COLLECT | 교환 회수 완료 복원 | restore |
 * | EXCHANGE_RESHIP | 교환 재발송 차감 | deduct |
 * | CLAIM_MANUAL_RESTORE | 관리자 클레임 수동 재고 복구 | restore |
 * | ADMIN_CREATE | 관리자 상품 등록(옵션 생성) | set |
 * | ADMIN_EDIT | 관리자 상품 편집·옵션 개별 수정 | set |
 * | ADMIN_DELETE | 관리자 옵션·상품 삭제 | set |
 * | ADMIN_BULK | 관리자 일괄 재고 변경 | set |
 * | EXTERNAL_ADJUST | 다른 확장이 공개 계약 `OptionStock::adjust()` 로 증감 | set |
 *
 * @since 1.4.2
 */
enum StockChangeReason: string
{
    case ORDER = 'order';
    case PAYMENT = 'payment';
    case MANUAL_PAID = 'manual_paid';
    case REACTIVATE = 'reactivate';
    case CANCEL = 'cancel';
    case PARTIAL_CANCEL = 'partial_cancel';
    case REFUND = 'refund';
    case RETURN = 'return';
    case EXCHANGE_COLLECT = 'exchange_collect';
    case EXCHANGE_RESHIP = 'exchange_reship';
    case CLAIM_MANUAL_RESTORE = 'claim_manual_restore';
    case ADMIN_CREATE = 'admin_create';
    case ADMIN_EDIT = 'admin_edit';
    case ADMIN_DELETE = 'admin_delete';
    case ADMIN_BULK = 'admin_bulk';
    case EXTERNAL_ADJUST = 'external_adjust';

    /**
     * 이 사유가 재고 복원(`stock.before/after_restore` 대상)인지 판정합니다.
     *
     * @return bool 복원 사유면 true
     */
    public function isRestore(): bool
    {
        return in_array($this, [
            self::CANCEL, self::PARTIAL_CANCEL, self::REFUND, self::RETURN,
            self::EXCHANGE_COLLECT, self::CLAIM_MANUAL_RESTORE,
        ], true);
    }

    /**
     * 이 사유가 주문 경로의 재고 차감(`stock.before/after_deduct` 대상)인지 판정합니다.
     *
     * @return bool 차감 사유면 true
     */
    public function isDeduct(): bool
    {
        return in_array($this, [
            self::ORDER, self::PAYMENT, self::MANUAL_PAID, self::REACTIVATE, self::EXCHANGE_RESHIP,
        ], true);
    }

    /**
     * 이 사유의 기본 방향을 돌려줍니다.
     *
     * @return StockChangeDirection 방향
     */
    public function direction(): StockChangeDirection
    {
        return match (true) {
            $this->isRestore() => StockChangeDirection::RESTORE,
            $this->isDeduct() => StockChangeDirection::DEDUCT,
            default => StockChangeDirection::SET,
        };
    }
}
