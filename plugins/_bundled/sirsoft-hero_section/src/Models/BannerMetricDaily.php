<?php

namespace Plugins\Sirsoft\HeroSection\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 배너 일별 성과 — 노출·클릭 수
 *
 * @property int $id
 * @property int $banner_id
 * @property \Illuminate\Support\Carbon $date 집계 일자 (사이트 표준시)
 * @property int $impressions 노출 수
 * @property int $clicks 클릭 수
 */
class BannerMetricDaily extends Model
{
    /**
     * 테이블 이름
     *
     * @var string
     */
    protected $table = 'hero_section_banner_metrics_daily';

    /**
     * 대량 할당 허용 필드
     *
     * @var array<int, string>
     */
    protected $fillable = ['banner_id', 'date', 'impressions', 'clicks'];

    /**
     * 속성 캐스팅
     *
     * @return array<string, string> 캐스팅 정의
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'impressions' => 'integer',
            'clicks' => 'integer',
        ];
    }

    /**
     * 성과가 속한 배너
     *
     * @return BelongsTo<Banner, $this>
     */
    public function banner(): BelongsTo
    {
        return $this->belongsTo(Banner::class);
    }
}