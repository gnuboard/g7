<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use Modules\Sirsoft\Ecommerce\Models\OrderOption;

/**
 * 교환·반품 신청 가능 기간 판정
 *
 * 신청을 거절하는 쪽(교환·반품 서비스)과 신청 단추를 여는 쪽(신청 가능 상품 응답)이 같은 기준을 쓰도록 한 곳에 둔다.
 */
final class ClaimRequestPeriod
{
    /**
     * 주문 상품의 신청 가능 기간이 지났는지 판정합니다.
     *
     * 기산점은 배송완료 시각이 정본이지만, `배송중 → 구매확정` 직접 전이가 허용되므로
     * `delivered_at` 이 영영 null 인 옵션이 실재한다. 그것을 "판정 불가" 로 넘기면 기한 게이트가
     * 그 옵션에 한해 영구히 열린 채가 된다. 확정 시각으로, 그마저 없으면(두 컬럼이 생기기 전
     * 주문) 마지막 변경 시각으로 내려간다 — 어느 경우에도 창이 닫히고, 정상 신청은 막지 않는다.
     *
     * @param  OrderOption  $option  주문 상품
     * @param  int  $days  신청 가능 기간(일). 0 이하면 기한 없음
     * @return bool 기간이 지났으면 true
     */
    public static function expired(OrderOption $option, int $days): bool
    {
        if ($days <= 0) {
            return false;
        }

        $baseline = $option->delivered_at ?? $option->confirmed_at ?? $option->updated_at;

        return $baseline !== null && $baseline->copy()->addDays($days)->isPast();
    }
}
