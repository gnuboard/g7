<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 기획전 상품 묶음의 상품 연결 모델
 *
 * 순수 피벗이 아니라 id 를 가진 독립 행이다 — 나중에 기획전 할인 정책을 이 연결(또는 이 행을 가리키는 별도 표)에
 * 붙일 수 있게 둔다.
 */
class ExhibitionProduct extends Model
{
    protected $table = 'ecommerce_exhibition_products';

    protected $fillable = [
        'exhibition_id',
        'exhibition_section_id',
        'product_id',
        'sort_order',
    ];

    protected $casts = [
        'exhibition_id' => 'integer',
        'exhibition_section_id' => 'integer',
        'product_id' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * 연결된 상품 관계
     *
     * @return BelongsTo 상품
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * 소속 기획전 관계
     *
     * @return BelongsTo 기획전
     */
    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class, 'exhibition_id');
    }

    /**
     * 소속 구역 관계
     *
     * @return BelongsTo 구역
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(ExhibitionSection::class, 'exhibition_section_id');
    }
}
