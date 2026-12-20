<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Concerns;

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;

/**
 * 주문상품 상태 동기화 갱신 컬럼 공용 트레이트
 *
 * 주문 단위 동기화(`OrderRepository::bulkUpdateOptionStatus`)와 상품 행 지정 동기화
 * (`OrderOptionRepository::bulkSyncStatusByIds`)가 같은 컬럼 규칙을 써야 한다 — 시각은 비어 있을 때만
 * 채우고, 이미 확정된 행의 확정 주체는 덮지 않는다. 두 벌로 두면 한쪽만 고쳐져 조용히 어긋난다.
 */
trait BuildsOptionStatusSyncColumns
{
    /**
     * 주문상품 상태 동기화에 쓸 컬럼 값을 만듭니다.
     *
     * @param  string  $status  목표 상태 값
     * @return array<string, mixed> 갱신 컬럼
     */
    protected function optionStatusSyncData(string $status): array
    {
        $data = [];
        // 배송완료·구매확정 진입 시각 — 상품 단위 경로(changeStatusWithQuantity)와 같게 비어 있을 때만 채운다.
        // 비면 자동 구매확정·지연 적립 대상에서 빠진다.
        if ($status === OrderStatusEnum::DELIVERED->value) {
            // 배송완료를 배송 전·배송중으로 정정했다가 다시 배송완료하면 자동 확정 기산을 새로 시작하고 예고 표식을 비운다
            //. 이미 배송완료인 행·클레임 상태에서 돌아온 행은 처음 시각을 유지한다.
            // MySQL 은 SET 을 왼쪽부터 적용해 뒤 식이 바뀐 option_status 를 읽으므로, 이 두 칸을 option_status 보다 앞에 둔다.
            $restart = 'option_status IN ('.implode(', ', array_map(fn (string $v) => DB::getPdo()->quote($v), OrderStatusEnum::deliveryRestartValues())).')';
            // audit:allow datetime-display-user-timezone reason: DB 저장 기계값(UTC) — 표시하지 않는다
            $data['delivered_at'] = DB::raw('CASE WHEN delivered_at IS NULL OR '.$restart.' THEN '.DB::getPdo()->quote(now()->toDateTimeString()).' ELSE delivered_at END');
            $data['auto_confirm_notified_at'] = DB::raw('CASE WHEN '.$restart.' THEN NULL ELSE auto_confirm_notified_at END');
        }
        $data['option_status'] = $status;
        $data['updated_at'] = now();
        if ($status === OrderStatusEnum::CONFIRMED->value) {
            // audit:allow datetime-display-user-timezone reason: DB 저장 기계값(UTC) — 표시하지 않는다
            $data['delivered_at'] = DB::raw('COALESCE(delivered_at, '.DB::getPdo()->quote(now()->toDateTimeString()).')');
            // audit:allow datetime-display-user-timezone reason: DB 저장 기계값(UTC) — 표시하지 않는다
            $data['confirmed_at'] = DB::raw('COALESCE(confirmed_at, '.DB::getPdo()->quote(now()->toDateTimeString()).')');
            // 이미 확정된 행(고객·자동 확정)의 확정 주체는 덮지 않는다
            $data['confirm_source'] = DB::raw('COALESCE(confirm_source, '.DB::getPdo()->quote('admin').')');
        }

        return $data;
    }
}
