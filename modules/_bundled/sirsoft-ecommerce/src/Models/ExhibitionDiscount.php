<?php

namespace Modules\Sirsoft\Ecommerce\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 기획전 할인 모델 (판매가 할인)
 *
 * 구역 ID 가 null 이면 기획전 기본 표, 값이 있으면 그 상품 묶음 구역의 덮어쓰기다.
 * `rates` 의 `grade_id: null` 줄이 「기본」(비회원·표에 없는 등급)이다.
 */
class ExhibitionDiscount extends Model
{
    protected $table = 'ecommerce_exhibition_discounts';

    protected $fillable = [
        'exhibition_id',
        'exhibition_section_id',
        'is_active',
        'rates',
        'period_mode',
        'starts_at',
        'ends_at',
        'conditions',
        'exclusive',
        'coupon_blocked',
        'rounding',
        'started_processed_at',
        'ended_processed_at',
    ];

    protected $casts = [
        'exhibition_id' => 'integer',
        'exhibition_section_id' => 'integer',
        'is_active' => 'boolean',
        'rates' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'conditions' => 'array',
        'exclusive' => 'boolean',
        'coupon_blocked' => 'boolean',
        'rounding' => 'array',
        'started_processed_at' => 'datetime',
        'ended_processed_at' => 'datetime',
    ];

    /**
     * 기획전 관계
     *
     * @return BelongsTo 기획전
     */
    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class, 'exhibition_id');
    }

    /**
     * 할인 기간의 시작을 반환합니다(기간 따름이면 기획전 시작).
     *
     * @return CarbonInterface|null 시작
     */
    public function effectiveStartsAt(): ?CarbonInterface
    {
        return $this->period_mode === 'custom' ? $this->starts_at : $this->exhibition?->starts_at;
    }

    /**
     * 할인 기간의 끝을 반환합니다(기간 따름이면 기획전 끝).
     *
     * @return CarbonInterface|null 끝
     */
    public function effectiveEndsAt(): ?CarbonInterface
    {
        return $this->period_mode === 'custom' ? $this->ends_at : $this->exhibition?->ends_at;
    }

    /**
     * 주어진 시각에 할인 기간 안인지 판정합니다.
     *
     * @param  CarbonInterface  $at  기준 시각
     * @return bool 기간 안이면 true
     */
    public function isActiveAt(CarbonInterface $at): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $from = $this->effectiveStartsAt();
        $to = $this->effectiveEndsAt();

        return ($from === null || $from->lte($at)) && ($to === null || $to->gte($at));
    }

    /**
     * 등급에 맞는 할인율을 고릅니다 — 표에 그 등급 줄이 없으면 「기본」 줄.
     *
     * @param  int|null  $gradeId  등급 ID (비회원 null)
     * @return float 할인율(%) — 없으면 0
     */
    public function rateFor(?int $gradeId): float
    {
        $row = $this->ruleFor($gradeId);

        return $row !== null && $row['discount_type'] === 'rate' ? $row['value'] : 0.0;
    }

    /**
     * 등급에 맞는 할인 줄을 고릅니다 — 표에 그 등급 줄(값이 있는)이 없으면 「기본」 줄.
     *
     * 줄마다 율·정액을 섞어 쓸 수 있다. 옛 줄(`{grade_id, rate}`)은 율 줄이다.
     *
     * @param  int|null  $gradeId  등급 ID (비회원 null)
     * @return array{discount_type: string, value: float, max_discount_amount: float|null, grade_id: int|null}|null 줄 — 없거나 값이 0 이하면 null
     */
    public function ruleFor(?int $gradeId): ?array
    {
        $default = null;
        foreach ((array) $this->rates as $row) {
            $parsed = self::parseRow($row);
            if ($parsed === null) {
                continue;
            }
            if ($parsed['grade_id'] === null) {
                $default = $parsed;

                continue;
            }
            if ($gradeId !== null && $parsed['grade_id'] === $gradeId) {
                return $parsed['value'] > 0 ? $parsed : null;
            }
        }

        return $default !== null && $default['value'] > 0 ? $default : null;
    }

    /**
     * 할인 표 한 줄을 읽습니다 (율 `rate` · 정액 `amount`, 최대 할인액 `max_discount_amount`).
     *
     * @param  mixed  $row  저장된 줄
     * @return array{discount_type: string, value: float, max_discount_amount: float|null, grade_id: int|null}|null 값이 빈 줄은 null
     */
    public static function parseRow(mixed $row): ?array
    {
        if (! is_array($row)) {
            return null;
        }
        $fixed = ($row['discount_type'] ?? 'rate') === 'fixed';
        $raw = $fixed ? ($row['amount'] ?? null) : ($row['rate'] ?? null);
        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return null;
        }
        $grade = $row['grade_id'] ?? null;
        $max = $row['max_discount_amount'] ?? null;

        return [
            'discount_type' => $fixed ? 'fixed' : 'rate',
            'value' => (float) $raw,
            'max_discount_amount' => $max !== null && $max !== '' && is_numeric($max) && (float) $max > 0 ? (float) $max : null,
            'grade_id' => $grade === null || $grade === '' ? null : (int) $grade,
        ];
    }
}
