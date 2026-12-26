<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Http\Requests\Concerns\ValidatesOrderExtraFields;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRepositoryInterface;

/**
 * 회원의 주문서 추가 항목 수정 요청 (본인 주문만)
 */
class UpdateOrderExtraFieldsRequest extends FormRequest
{
    use ValidatesOrderExtraFields;

    /**
     * 찾아 둔 주문 (규칙, 항목 이름, 컨트롤러가 함께 쓴다)
     */
    private ?Order $order = null;

    /**
     * 고칠 주문을 반환합니다.
     *
     * @return Order|null 본인 주문 (없거나 남의 주문이면 null)
     */
    public function targetOrder(): ?Order
    {
        if ($this->order === null) {
            $order = app(OrderRepositoryInterface::class)->find((int) $this->route('id'));
            $this->order = $order !== null && Auth::id() !== null && (int) $order->user_id === (int) Auth::id() ? $order : null;
        }

        return $this->order;
    }
}
