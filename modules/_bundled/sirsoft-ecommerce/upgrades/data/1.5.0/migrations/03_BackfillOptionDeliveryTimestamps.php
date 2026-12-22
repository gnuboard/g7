<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 배송완료·구매확정 상태인데 시각이 빈 주문상품에 시각을 채웁니다(결함 ①, S37).
 *
 * 1.4.x 까지 관리자 주문 단위 상태 변경(주문 상세 단건 수정·주문 목록 일괄)은 주문상품을 상태만 옮기고 시각을 쓰지 않았다.
 * 시각이 비면 자동 구매확정·지연 적립 대상에서 빠진다.
 *
 * 우선순위: `delivered_at` = 같은 주문 배송 행의 `delivered_at` → 주문 `confirmed_at` → 행 `updated_at`.
 * `confirmed_at` = 주문 `confirmed_at` → 배송 행 `delivered_at` → 행 `updated_at`.
 * 이미 값이 있는 행은 건드리지 않는다. **적립금은 소급 지급하지 않는다** — 운영자가 모르는 돈이 나가기 때문이다.
 * 채운 칸 이름을 `backfilled_timestamps`(쉼표 구분)에 남겨, 지연 적립 스케줄러(`earn-mileage`)가 그 칸을 적립 기준으로
 * 삼는 행을 건너뛴다(`MileageTransactionRepository::getEarnableOptions`). 업그레이드 전부터 있던 시각은 표시하지 않으므로
 * 그 행의 지연 적립은 그대로 지급된다.
 *
 * idempotent: 채운 뒤에는 빈 행이 없어 다시 바뀌지 않는다.
 * V-1 안전: Illuminate 파사드만 쓴다.
 */
class BackfillOptionDeliveryTimestamps implements DataMigration
{
    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'BackfillOptionDeliveryTimestamps';
    }

    /**
     * 빈 시각을 채웁니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable('ecommerce_order_options') || ! Schema::hasColumn('ecommerce_order_options', 'delivered_at')) {
            $context->logger->info('[ecommerce:1.5.0] 주문상품 표 또는 배송완료 시각 칸 없음 — 시각 백필 건너뜀');

            return;
        }

        $delivered = 0;
        $confirmed = 0;
        $markBackfill = Schema::hasColumn('ecommerce_order_options', 'backfilled_timestamps');

        DB::table('ecommerce_order_options as oo')
            ->join('ecommerce_orders as o', 'o.id', '=', 'oo.order_id')
            ->whereIn('oo.option_status', ['delivered', 'confirmed'])
            ->where(fn ($q) => $q->whereNull('oo.delivered_at')->orWhere(fn ($q2) => $q2->where('oo.option_status', 'confirmed')->whereNull('oo.confirmed_at')))
            ->select(['oo.id', 'oo.order_id', 'oo.option_status', 'oo.delivered_at', 'oo.confirmed_at', 'oo.updated_at', 'o.confirmed_at as order_confirmed_at'])
            // 콜백이 필터 조건(delivered_at·confirmed_at 이 빔)을 채워 행이 결과에서 빠진다 — OFFSET 순회는 다음 묶음을 건너뛰므로 키셋 순회
            ->chunkById(500, function ($rows) use (&$delivered, &$confirmed, $markBackfill) {
                $shippingDelivered = DB::table('ecommerce_order_shippings')
                    ->whereIn('order_id', $rows->pluck('order_id')->unique()->all())
                    ->whereNotNull('delivered_at')
                    ->groupBy('order_id')
                    ->selectRaw('order_id, MAX(delivered_at) as delivered_at')
                    ->pluck('delivered_at', 'order_id');

                foreach ($rows as $row) {
                    $update = [];
                    $shipAt = $shippingDelivered[$row->order_id] ?? null;
                    if ($row->delivered_at === null) {
                        $update['delivered_at'] = $shipAt ?? $row->order_confirmed_at ?? $row->updated_at;
                    }
                    if ($row->option_status === 'confirmed' && $row->confirmed_at === null) {
                        $update['confirmed_at'] = $row->order_confirmed_at ?? $shipAt ?? $row->updated_at;
                    }
                    if ($update === []) {
                        continue;
                    }
                    if ($markBackfill) {
                        $update['backfilled_timestamps'] = implode(',', array_keys($update));
                    }
                    // 행 수정 시각은 그대로 둔다 — 백필은 사실 기록이지 운영자 수정이 아니다
                    DB::table('ecommerce_order_options')->where('id', $row->id)->update($update);
                    $delivered += isset($update['delivered_at']) ? 1 : 0;
                    $confirmed += isset($update['confirmed_at']) ? 1 : 0;
                }
            }, 'oo.id', 'id');

        $context->logger->info("[ecommerce:1.5.0] 주문상품 시각 백필 — 배송완료 {$delivered}건, 구매확정 {$confirmed}건 (적립금 소급 없음)");
    }
}
