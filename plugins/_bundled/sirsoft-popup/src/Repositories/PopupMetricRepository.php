<?php

namespace Plugins\Sirsoft\Popup\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Plugins\Sirsoft\Popup\Models\PopupMetricDaily;
use Plugins\Sirsoft\Popup\Repositories\Contracts\PopupMetricRepositoryInterface;

/**
 * 팝업 일별 성과 저장소
 */
class PopupMetricRepository implements PopupMetricRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function increment(int $popupId, string $date, int $impressions, int $clicks): void
    {
        $impressions = max(0, $impressions);
        $clicks = max(0, $clicks);

        if ($impressions === 0 && $clicks === 0) {
            return;
        }

        $now = Carbon::now('UTC');

        // INSERT … ON DUPLICATE KEY UPDATE — 같은 팝업·같은 날의 동시 보고가 행을 둘 만들거나 서로 덮지 않는다.
        // 더하는 값은 위에서 정수로 고정했다.
        PopupMetricDaily::query()->upsert(
            [[
                'popup_id' => $popupId,
                'date' => $date,
                'impressions' => $impressions,
                'clicks' => $clicks,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['popup_id', 'date'],
            [
                'impressions' => DB::raw('impressions + '.$impressions),
                'clicks' => DB::raw('clicks + '.$clicks),
                'updated_at' => $now,
            ]
        );
    }

    /**
     * {@inheritDoc}
     */
    public function totalsFor(array $popupIds, string $from, string $to): array
    {
        if ($popupIds === []) {
            return [];
        }

        return PopupMetricDaily::query()
            ->selectRaw('popup_id, SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->whereIn('popup_id', $popupIds)
            ->whereBetween('date', [$from, $to])
            ->groupBy('popup_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->popup_id => ['impressions' => (int) $row->impressions, 'clicks' => (int) $row->clicks]])
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteForPopups(array $popupIds): int
    {
        return $popupIds === [] ? 0 : PopupMetricDaily::query()->whereIn('popup_id', $popupIds)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function daily(int $popupId, string $from, string $to): array
    {
        return PopupMetricDaily::query()
            ->where('popup_id', $popupId)
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->get(['date', 'impressions', 'clicks'])
            ->map(fn (PopupMetricDaily $row) => [
                // audit:allow datetime-display-user-timezone reason: 사이트 표준시로 저장한 일자 키 — 기계값
                'date' => $row->date->toDateString(),
                'impressions' => (int) $row->impressions,
                'clicks' => (int) $row->clicks,
            ])
            ->values()
            ->all();
    }
}