<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations\ClearDeletedShippingPolicyFromProducts;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Services\ShippingPolicyService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 지운 배송정책이 상품에 남지 않는다 — 지울 때 비우고(단건·일괄), 이미 남은 번호는 1.5.0 보정 스텝이 비운다.
 *
 * 번호가 남으면 다른 칸만 고쳐도 「존재하지 않는 배송정책입니다.」로 상품 저장이 막히고 기본 배송정책도 쓰지 못한다.
 */
class ClearDeletedShippingPolicyFromProductsTest extends ModuleTestCase
{
    /**
     * 이름만 다른 배송정책을 만듭니다.
     *
     * @return ShippingPolicy 배송정책
     */
    private function policy(): ShippingPolicy
    {
        return ShippingPolicy::create(['name' => ['ko' => '시험 정책', 'en' => 'Test policy'], 'is_active' => true, 'is_default' => false, 'sort_order' => 0]);
    }

    /**
     * 단건·일괄 삭제가 그 정책을 쓰던 상품(지운 상품 포함)만 비우고 다른 정책의 상품은 그대로 둔다.
     *
     * @scenario area=delete
     *
     * @effects deleting_policy_clears_it_from_products
     *
     * @return void 반환값 없음
     */
    public function test_deleting_a_policy_clears_it_from_products(): void
    {
        [$one, $two, $keep] = [$this->policy(), $this->policy(), $this->policy()];
        $single = Product::factory()->create(['shipping_policy_id' => $one->id]);
        $trashed = Product::factory()->create(['shipping_policy_id' => $one->id]);
        $trashed->delete();
        $bulk = Product::factory()->create(['shipping_policy_id' => $two->id]);
        $other = Product::factory()->create(['shipping_policy_id' => $keep->id]);
        $service = app(ShippingPolicyService::class);

        $this->assertTrue($service->delete($one));
        $this->assertSame(1, $service->bulkDelete([$two->id]));

        $this->assertNull($single->fresh()->shipping_policy_id);
        $this->assertNull(Product::withTrashed()->find($trashed->id)->shipping_policy_id);
        $this->assertNull($bulk->fresh()->shipping_policy_id);
        $this->assertSame($keep->id, (int) $other->fresh()->shipping_policy_id);
    }

    /**
     * 보정 스텝은 없는 정책을 가리키는 상품만 비우고, 두 번 돌려도 결과가 같다.
     *
     * @scenario area=delete
     *
     * @effects upgrade_clears_dangling_policy_from_products
     *
     * @return void 반환값 없음
     */
    public function test_upgrade_step_clears_dangling_policies(): void
    {
        $gone = $this->policy();
        $goneId = $gone->id;
        $gone->delete();
        $keep = $this->policy();
        $dangling = Product::factory()->create(['shipping_policy_id' => $goneId]);
        $linked = Product::factory()->create(['shipping_policy_id' => $keep->id]);

        require_once __DIR__.'/../../../upgrades/data/1.5.0/migrations/06_ClearDeletedShippingPolicyFromProducts.php';
        foreach ([1, 2] as $ignored) {
            (new ClearDeletedShippingPolicyFromProducts)->run(new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade'));
        }

        $this->assertNull($dangling->fresh()->shipping_policy_id);
        $this->assertSame($keep->id, (int) $linked->fresh()->shipping_policy_id);
    }
}
