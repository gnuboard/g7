<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\ValidatesOrderExtraFields;
use Modules\Sirsoft\Ecommerce\Models\Order;

/**
 * 관리자의 주문서 추가 항목 수정 요청
 */
class UpdateOrderExtraFieldsRequest extends FormRequest
{
    use ValidatesOrderExtraFields;

    /**
     * 고칠 주문을 반환합니다.
     *
     * @return Order|null 라우트가 찾은 주문
     */
    public function targetOrder(): ?Order
    {
        $order = $this->route('order');

        return $order instanceof Order ? $order : null;
    }
}
