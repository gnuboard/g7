<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\ValidatesOrderExtraFields;
use Modules\Sirsoft\Ecommerce\Models\Order;

/**
 * 비회원의 주문서 추가 항목 수정 요청 (주문 소유는 VerifyGuestOrderToken 미들웨어가 확인한다)
 */
class GuestUpdateExtraFieldsRequest extends FormRequest
{
    use ValidatesOrderExtraFields;

    /**
     * 고칠 주문을 반환합니다.
     *
     * @return Order|null 주문 조회 토큰으로 확인한 주문
     */
    public function targetOrder(): ?Order
    {
        $order = $this->attributes->get('guest_order');

        return $order instanceof Order ? $order : null;
    }
}
