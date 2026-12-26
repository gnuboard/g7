<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;

/**
 * 판매자 주문 알림 발화기
 *
 * 주문의 상품마다 판매자 이메일(상품에 적힌 주소, 비면 대표 분류의 주소)을 찾아 같은 주소끼리 묶고, 주소마다 알림 훅
 * `sirsoft-ecommerce.order.after_seller_notify` 를 한 번 발화한다. 판매자는 회원이 아니라 주소 하나이므로 메일만 받고,
 * 자기 상품만 본다 — 주문 전체 금액과 다른 판매자의 상품은 훅 인수로도 넘기지 않는다.
 *
 * @since 1.4.3
 */
class SellerOrderNotifier
{
    /** 판매자 한 곳마다 한 번 발화하는 훅 (인수: 주문, 판매자 이메일, 그 판매자의 주문 상품 ID 목록) */
    public const HOOK = 'sirsoft-ecommerce.order.after_seller_notify';

    /**
     * 주문 상품을 판매자 이메일별로 묶습니다.
     *
     * 지워진 상품과 판매자 이메일이 없는 상품은 빠진다. 주소는 앞뒤 공백을 빼고 소문자로 맞춰 묶는다.
     *
     * @param  Order  $order  주문
     * @return array<string, array<int, int>> 판매자 이메일 => 주문 상품 ID 목록
     */
    public function groupBySeller(Order $order): array
    {
        $order->loadMissing('options.product.primaryCategory');
        $groups = [];

        foreach ($order->options as $option) {
            $email = $this->sellerEmail($option);
            if ($email !== null) {
                $groups[$email][] = (int) $option->id;
            }
        }

        return $groups;
    }

    /**
     * 판매자마다 알림 훅을 발화합니다.
     *
     * @param  Order  $order  새 주문
     * @return int 발화한 수 (판매자 이메일이 하나도 없으면 0)
     */
    public function notify(Order $order): int
    {
        $groups = $this->groupBySeller($order);

        foreach ($groups as $email => $orderOptionIds) {
            HookManager::doAction(self::HOOK, $order, $email, $orderOptionIds);
        }

        return count($groups);
    }

    /**
     * 주문 상품의 판매자 이메일을 찾습니다.
     *
     * @param  OrderOption  $option  주문 상품
     * @return string|null 판매자 이메일 (없거나 형식이 틀리면 null)
     */
    private function sellerEmail(OrderOption $option): ?string
    {
        $product = $option->product;
        if ($product === null) {
            return null;
        }

        $email = mb_strtolower(trim((string) $product->seller_email));
        if ($email === '') {
            $email = mb_strtolower(trim((string) $product->primaryCategory->first()?->seller_email));
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
