<?php

namespace Plugins\Sirsoft\HeroSection\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Plugins\Sirsoft\HeroSection\Models\BannerMetricDaily;
use Plugins\Sirsoft\HeroSection\Repositories\Contracts\BannerMetricRepositoryInterface;

/**
 * 배너 일별 성과 저장소
 */
class BannerMetricRepository implements BannerMetricRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function increment(int $bannerId, string $date, int $impressions, int $clicks): void
    {
        $impressions = max(0, $impressions);
        $clicks = max(0, $clicks);

        if ($impressions === 0 && $clicks === 0) {
            return;
        }

        $now = Carbon::now('UTC');

        // INSERT … ON DUPLICATE KEY UPDATE — 같은 배너·같은 날의 동시 보고가 행을 둘 만들거나 서로 덮지 않는다.
        // 더하는 값은 위에서 정수로 고정했다.
        BannerMetricDaily::query()->upsert(
            [[
                'banner_id' => $bannerId,
                'date' => $date,
                'impressions' => $impressions,
                'clicks' => $clicks,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['banner_id', 'date'],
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
    public function totalsFor(array $bannerIds, string $from, string $to): array
    {
        if ($bannerIds === []) {
            return [];
        }

        return BannerMetricDaily::query()
            ->selectRaw('banner_id, SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->whereIn('banner_id', $bannerIds)
            ->whereBetween('date', [$from, $to])
            ->groupBy('banner_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->banner_id => ['impressions' => (int) $row->impressions, 'clicks' => (int) $row->clicks]])
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteForBanners(array $bannerIds): int
    {
        return $bannerIds === [] ? 0 : BannerMetricDaily::query()->whereIn('banner_id', $bannerIds)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function daily(int $bannerId, string $from, string $to): array
    {
        return BannerMetricDaily::query()
            ->where('banner_id', $bannerId)
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->get(['date', 'impressions', 'clicks'])
            ->map(fn (BannerMetricDaily $row) => [
                // audit:allow datetime-display-user-timezone reason: 사이트 표준시로 저장한 일자 키 — 기계값
                'date' => $row->date->toDateString(),
                'impressions' => (int) $row->impressions,
                'clicks' => (int) $row->clicks,
            ])
            ->values()
            ->all();
    }
}