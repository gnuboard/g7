<?php

namespace Plugins\Sirsoft\Popup\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 팝업 일별 성과 — 노출·클릭 수
 *
 * @property int $id
 * @property int $popup_id
 * @property \Illuminate\Support\Carbon $date 집계 일자 (사이트 표준시)
 * @property int $impressions 노출 수
 * @property int $clicks 클릭 수
 */
class PopupMetricDaily extends Model
{
    /**
     * 테이블 이름
     *
     * @var string
     */
    protected $table = 'popup_metrics_daily';

    /**
     * 대량 할당 허용 필드
     *
     * @var array<int, string>
     */
    protected $fillable = ['popup_id', 'date', 'impressions', 'clicks'];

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
     * 성과가 속한 팝업
     *
     * @return BelongsTo<Popup, $this>
     */
    public function popup(): BelongsTo
    {
        return $this->belongsTo(Popup::class);
    }
}