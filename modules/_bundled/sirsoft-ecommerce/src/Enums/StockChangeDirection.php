<?php

namespace Modules\Sirsoft\Ecommerce\Enums;

/**
 * 재고 변동 방향 (공개 — `stock.after_change` 줄의 `direction`)
 *
 * - DEDUCT: 재고가 줄었다 (주문·결제·재발송·재활성 재차감·관리자 감소)
 * - RESTORE: 재고가 돌아왔다 (취소·환불·반품·교환 회수·수동 복구)
 * - SET: 관리자·외부가 재고 값을 직접 정했다 (등록·수정·일괄·삭제·외부 조정). 부호는 `delta` 로 본다
 *
 * @since 1.4.2
 */
enum StockChangeDirection: string
{
    case DEDUCT = 'deduct';
    case RESTORE = 'restore';
    case SET = 'set';
}
