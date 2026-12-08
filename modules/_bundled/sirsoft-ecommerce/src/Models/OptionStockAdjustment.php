<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * 옵션 재고 외부 조정 멱등 기록 (내부)
 *
 * 공개 계약 `OptionStock::adjust()` 의 첫 결과다. 같은 멱등 키로 다시 부르면 이 행을 돌려준다.
 *
 * @property int $id
 * @property string $idempotency_key
 * @property int $product_option_id
 * @property int $delta
 * @property string $reason
 * @property int $stock_after
 * @property Carbon|null $created_at
 */
class OptionStockAdjustment extends Model
{
    /** 갱신 시각 컬럼이 없다 — 기록은 쓰고 나면 바뀌지 않는다 */
    public const UPDATED_AT = null;

    protected $table = 'ecommerce_option_stock_adjustments';

    protected $fillable = [
        'idempotency_key',
        'product_option_id',
        'delta',
        'reason',
        'stock_after',
    ];

    /**
     * 캐스트 정의
     *
     * @return array<string, string> 컬럼 => 캐스트
     */
    protected function casts(): array
    {
        return [
            'product_option_id' => 'integer',
            'delta' => 'integer',
            'stock_after' => 'integer',
        ];
    }
}
