<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Export;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Exports\Types\OrderExportType;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 주문 내보내기 조건 필터(`order.filter_export_params`) 연결 테스트 (1.4.2)
 *
 * 종전에는 이 필터를 내는 메서드(`OrderService::getForExport()`)에 호출처가 없어, 실제 내보내기 경로(내보내기 유형의 query)에서
 * 확장이 조건을 바꿀 수 없었다. 이제 `OrderExportType::query()` 첫머리(결제 조건 확장 앞)에서 낸다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/order-export-filter-params.yaml
 */
class OrderExportFilterParamsTest extends ModuleTestCase
{
    /**
     * 내보내기 조회가 필터를 한 번 내고, 필터가 돌려준 조건으로 조회한다.
     *
     * @scenario path=export_query
     *
     * @effects order_export_query_applies_filter_export_params
     *
     * @return void 반환값 없음
     */
    public function test_export_query_applies_filter(): void
    {
        $seen = [];
        $filter = function (array $filters) use (&$seen) {
            $seen[] = $filters;
            $filters['order_status'] = ['__filtered__'];

            return $filters;
        };
        HookManager::addFilter('sirsoft-ecommerce.order.filter_export_params', $filter);

        try {
            $query = app(OrderExportType::class)->query(['order_status' => ['pending_order']], null, $this->createAdminUser(['sirsoft-ecommerce.orders.read']), null);
        } finally {
            HookManager::removeFilter('sirsoft-ecommerce.order.filter_export_params', $filter);
        }

        $this->assertCount(1, $seen);
        $this->assertSame(['pending_order'], $seen[0]['order_status']);
        $this->assertContains('__filtered__', $query->getBindings(), '필터가 돌려준 조건으로 조회');
    }
}
