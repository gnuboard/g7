<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Dashboard;

use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 기본 배송정책이 없을 때의 경고 값 — 대시보드와 배송정책 목록이 같은 판정을 쓴다
 */
class ShippingPolicyWarningTest extends ModuleTestCase
{
    /**
     * 사용 중인 기본 정책이 있을 때만 경고가 꺼진다.
     *
     * @scenario step=shipping_warning
     *
     * @effects no_default_shipping_policy_warned
     *
     * @return void 반환값 없음
     */
    public function test_warning_follows_active_default_policy(): void
    {
        ShippingPolicy::query()->delete();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.dashboard.view', 'sirsoft-ecommerce.shipping-policies.read']);
        $expect = function (bool $hasDefault) use ($admin): void {
            $this->actingAs($admin, 'sanctum')->getJson('/api/modules/sirsoft-ecommerce/admin/dashboard/overview')
                ->assertOk()->assertJsonPath('data.warnings.no_default_shipping_policy', ! $hasDefault);
            $this->actingAs($admin, 'sanctum')->getJson('/api/modules/sirsoft-ecommerce/admin/shipping-policies')
                ->assertOk()->assertJsonPath('data.meta.has_active_default', $hasDefault);
        };

        $expect(false);

        $policy = ShippingPolicy::create(['name' => ['ko' => '기본 배송'], 'is_default' => true, 'is_active' => false]);
        $expect(false);

        $policy->update(['is_active' => true]);
        $expect(true);

        $policy->update(['is_default' => false]);
        $expect(false);
    }
}
