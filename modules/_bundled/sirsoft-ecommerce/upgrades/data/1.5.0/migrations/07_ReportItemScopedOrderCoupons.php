<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 특정 상품·분류를 골라 저장한 주문금액·배송비 쿠폰을 업데이트 기록에 알립니다.
 *
 * 이 종류의 할인은 주문 전체에 걸려 이제 전체 상품만 고를 수 있다. 저장된 값은 바꾸지 않는다 — 전체 상품으로 바꾸면 지금까지
 * 고른 상품이 든 주문에서만 쓰던 쿠폰을 모든 주문에서 쓸 수 있게 되어 할인이 늘어난다. 운영자가 쿠폰 수정 화면의 안내를 보고
 * 저장할 때 바뀐다.
 *
 * idempotent: 읽기만 한다.
 * V-1 안전: Illuminate 파사드만 쓰고 모듈 클래스를 참조하지 않는다.
 */
class ReportItemScopedOrderCoupons implements DataMigration
{
    private const COUPONS = 'ecommerce_promotion_coupons';

    /** 기록에 번호를 적는 쿠폰 수 상한 */
    private const LISTED = 50;

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'ReportItemScopedOrderCoupons';
    }

    /**
     * 해당 쿠폰의 수와 번호를 기록합니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable(self::COUPONS)) {
            $context->logger->info('[ecommerce:1.5.0] 쿠폰 표가 없어 적용 범위 확인을 건너뜀');

            return;
        }

        $query = DB::table(self::COUPONS)
            ->whereNull('deleted_at')
            ->whereIn('target_type', ['order_amount', 'shipping_fee'])
            ->whereIn('target_scope', ['products', 'categories']);
        $count = (clone $query)->count();

        if ($count === 0) {
            $context->logger->info('[ecommerce:1.5.0] 특정 상품·카테고리로 저장된 주문금액·배송비 쿠폰 없음');

            return;
        }

        $ids = $query->orderBy('id')->limit(self::LISTED)->pluck('id')->implode(', ');
        $context->logger->warning("[ecommerce:1.5.0] 주문금액·배송비 쿠폰 {$count}건이 특정 상품·카테고리로 저장되어 있음(번호: {$ids}). 할인은 주문 전체에 적용됩니다. 쿠폰 수정 화면에서 저장하면 전체 상품으로 바뀝니다.");
    }
}
