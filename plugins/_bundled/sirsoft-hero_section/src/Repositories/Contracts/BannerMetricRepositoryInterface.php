<?php

namespace Plugins\Sirsoft\HeroSection\Repositories\Contracts;

/**
 * 배너 일별 성과 저장소
 */
interface BannerMetricRepositoryInterface
{
    /**
     * 배너 하루치 노출·클릭 수를 원자적으로 늘립니다(행이 없으면 만든다).
     *
     * @param  int  $bannerId  배너 ID
     * @param  string  $date  집계 일자 (Y-m-d, 사이트 표준시)
     * @param  int  $impressions  더할 노출 수
     * @param  int  $clicks  더할 클릭 수
     * @return void 반환값 없음
     */
    public function increment(int $bannerId, string $date, int $impressions, int $clicks): void;

    /**
     * 배너들의 기간 합계를 돌려줍니다.
     *
     * @param  list<int>  $bannerIds  배너 ID 목록
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @return array<int, array{impressions: int, clicks: int}> 배너 ID → 합계 (기록이 없는 배너는 빠진다)
     */
    public function totalsFor(array $bannerIds, string $from, string $to): array;

    /**
     * 배너 하나의 일별 행을 돌려줍니다(기간 안, 날짜 순).
     *
     * @param  int  $bannerId  배너 ID
     * @param  string  $from  시작일 (Y-m-d)
     * @param  string  $to  종료일 (Y-m-d)
     * @return list<array{date: string, impressions: int, clicks: int}> 일별 행
     */
    public function daily(int $bannerId, string $from, string $to): array;

    /**
     * 배너들의 성과 행을 지웁니다(배너 삭제 시).
     *
     * @param  list<int>  $bannerIds  배너 ID
     * @return int 지운 행 수
     */
    public function deleteForBanners(array $bannerIds): int;
}