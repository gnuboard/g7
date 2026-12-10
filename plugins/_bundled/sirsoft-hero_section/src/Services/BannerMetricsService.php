<?php

namespace Plugins\Sirsoft\HeroSection\Services;

use App\Helpers\TimezoneHelper;
use Illuminate\Support\Carbon;
use Plugins\Sirsoft\HeroSection\Models\Banner;
use Plugins\Sirsoft\HeroSection\Repositories\Contracts\BannerMetricRepositoryInterface;

/**
 * 배너 성과 조회 — 관리자 목록 열(노출·클릭·클릭률)과 수정 화면 성과 카드
 *
 * 기간은 사이트 표준시 일자다. 클릭률은 노출 0 이면 null(「-」), 아니면 클릭/노출을 % 소수 1자리로 낸다.
 */
class BannerMetricsService
{
    /** 목록 성과 기간 프리셋 → 일수 (all 은 최대 조회 일수) */
    public const PERIODS = ['7d' => 7, '30d' => 30, '90d' => 90, '12m' => 365, 'all' => self::MAX_RANGE_DAYS];

    /** 한 번에 조회할 수 있는 최대 기간(일) */
    public const MAX_RANGE_DAYS = 3660;

    /**
     * BannerMetricsService 생성자
     *
     * @param  BannerMetricRepositoryInterface  $metrics  성과 Repository
     */
    public function __construct(
        private BannerMetricRepositoryInterface $metrics,
    ) {}

    /**
     * 프리셋·시작·종료일로 실제 조회 기간을 정합니다 — 날짜를 직접 주면 프리셋보다 우선합니다.
     *
     * @param  string|null  $period  프리셋 (7d·30d·90d·12m·all, 기본 30d)
     * @param  string|null  $from  시작일 (Y-m-d)
     * @param  string|null  $to  종료일 (Y-m-d)
     * @return array{0: string, 1: string} [시작일, 종료일]
     */
    public function resolveRange(?string $period, ?string $from = null, ?string $to = null): array
    {
        // audit:allow datetime-display-user-timezone reason: 사이트 표준시 오늘 — 일 집계 기준(기계값)
        $today = Carbon::now(TimezoneHelper::getSiteTimezone())->startOfDay();

        if (is_string($from) && $from !== '') {
            // audit:allow datetime-display-user-timezone reason: 사이트 표준시로 만든 오늘의 일자 키 — 기계값
            return [$from, is_string($to) && $to !== '' ? $to : $today->toDateString()];
        }

        $period = isset(self::PERIODS[$period ?? '']) ? $period : '30d';

        if ($period === '12m') {
            // audit:allow datetime-display-user-timezone reason: 사이트 표준시로 만든 일자 키 — 기계값
            return [$today->copy()->subMonthsNoOverflow(11)->startOfMonth()->toDateString(), $today->toDateString()];
        }

        // audit:allow datetime-display-user-timezone reason: 사이트 표준시로 만든 일자 키 — 기계값
        return [$today->copy()->subDays(self::PERIODS[$period] - 1)->toDateString(), $today->toDateString()];
    }

    /**
     * 배너들의 기간 합계와 클릭률을 돌려줍니다 — 기록이 없는 배너도 0 으로 채운다.
     *
     * @param  list<int>  $bannerIds  배너 ID
     * @param  string  $from  시작일
     * @param  string  $to  종료일
     * @return array<int, array{impressions: int, clicks: int, ctr: ?float}> 배너 ID → 성과
     */
    public function totals(array $bannerIds, string $from, string $to): array
    {
        $rows = $this->metrics->totalsFor($bannerIds, $from, $to);
        $result = [];

        foreach ($bannerIds as $id) {
            $row = $rows[$id] ?? ['impressions' => 0, 'clicks' => 0];
            $result[$id] = $row + ['ctr' => self::ctr($row['impressions'], $row['clicks'])];
        }

        return $result;
    }

    /**
     * 배너 하나의 성과 카드 — 합계와 일·월 단위 추이(기록 없는 칸은 0, 기간 일부만 합한 칸은 partial).
     *
     * @param  Banner  $banner  배너
     * @param  string  $from  시작일
     * @param  string  $to  종료일
     * @param  string  $unit  day·month
     * @return array{totals: array{impressions: int, clicks: int, ctr: ?float}, unit: string, from: string, to: string, points: list<array<string, mixed>>} 성과
     */
    public function detail(Banner $banner, string $from, string $to, string $unit): array
    {
        $rows = $this->metrics->daily((int) $banner->id, $from, $to);
        $unit = $unit === 'month' ? 'month' : 'day';
        $points = [];
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        for ($day = $start->copy(); $day->lessThanOrEqualTo($end); $day->addDay()) {
            // audit:allow datetime-display-user-timezone reason: 사이트 표준시 일자 키 — 기계값
            $key = $unit === 'month' ? $day->format('Y-m-01') : $day->toDateString();
            $points[$key] ??= ['ts' => $key, 'impressions' => 0, 'clicks' => 0, 'partial' => false];
        }

        foreach ($rows as $row) {
            $key = $unit === 'month' ? substr($row['date'], 0, 7).'-01' : $row['date'];
            $points[$key] ??= ['ts' => $key, 'impressions' => 0, 'clicks' => 0, 'partial' => false];
            $points[$key]['impressions'] += $row['impressions'];
            $points[$key]['clicks'] += $row['clicks'];
        }

        ksort($points);

        if ($unit === 'month') {
            foreach ($points as $key => $point) {
                $monthStart = Carbon::parse($key)->startOfDay();
                $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
                $points[$key]['partial'] = $monthStart->lessThan($start) || $monthEnd->greaterThan($end);
            }
        }

        $impressions = array_sum(array_column($rows, 'impressions'));
        $clicks = array_sum(array_column($rows, 'clicks'));

        return [
            'totals' => ['impressions' => $impressions, 'clicks' => $clicks, 'ctr' => self::ctr($impressions, $clicks)],
            'unit' => $unit,
            'from' => $from,
            'to' => $to,
            'points' => array_values($points),
        ];
    }

    /**
     * 클릭률(%) — 노출 0 이면 null.
     *
     * @param  int  $impressions  노출 수
     * @param  int  $clicks  클릭 수
     * @return float|null 소수 1자리 %
     */
    public static function ctr(int $impressions, int $clicks): ?float
    {
        return $impressions > 0 ? round($clicks / $impressions * 100, 1) : null;
    }
}