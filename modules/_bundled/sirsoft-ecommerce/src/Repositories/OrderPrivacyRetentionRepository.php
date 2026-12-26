<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderPrivacyRetentionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\OrderPrivacyRetentionService;

/**
 * 종결 주문 개인정보 보유기간 처리 Repository
 *
 * 주문 옵션 ID 조회(`optionIds()`)만 맡는다. 무엇을·어떤 순서로 지우는지는
 * 서비스({@see OrderPrivacyRetentionService})가 정하고, 각 표의 쓰기는 그 표의 전용 저장소가 한다 — 전용 저장소가 없는
 * 주문 배송지·세금계산서는 부모인 주문 저장소(`OrderRepositoryInterface`)가 쓴다.
 */
class OrderPrivacyRetentionRepository implements OrderPrivacyRetentionRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function optionIds(int $orderId): array
    {
        return OrderOption::query()->where('order_id', $orderId)->pluck('id')->all();
    }
}
