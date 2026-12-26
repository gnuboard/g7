<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 이미 지운 배송정책을 가리키는 상품의 지정을 비웁니다.
 *
 * 1.4.x 까지 배송정책을 지워도 상품에 번호가 남아, 그 상품은 다른 칸만 고쳐도 「존재하지 않는 배송정책입니다.」로
 * 저장이 막히고 기본 배송정책도 쓰지 못했다. 비우면 기본 배송정책을 따른다.
 *
 * idempotent: 있는 정책을 가리키거나 이미 빈 상품은 건드리지 않는다.
 * V-1 안전: Illuminate 파사드만 쓰고 모듈 클래스를 참조하지 않는다.
 */
class ClearDeletedShippingPolicyFromProducts implements DataMigration
{
    private const PRODUCTS = 'ecommerce_products';

    private const POLICIES = 'ecommerce_shipping_policies';

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'ClearDeletedShippingPolicyFromProducts';
    }

    /**
     * 없는 정책을 가리키는 상품의 지정을 비웁니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable(self::PRODUCTS) || ! Schema::hasTable(self::POLICIES)) {
            return;
        }

        $cleared = DB::table(self::PRODUCTS)
            ->whereNotNull('shipping_policy_id')
            ->whereNotIn('shipping_policy_id', DB::table(self::POLICIES)->select('id'))
            ->update(['shipping_policy_id' => null]);

        $context->logger->info("[ecommerce:1.5.0] 지운 배송정책을 가리키던 상품 {$cleared}건의 지정을 비움");
    }
}
