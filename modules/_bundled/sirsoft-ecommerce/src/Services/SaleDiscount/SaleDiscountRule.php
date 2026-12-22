<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount;

/**
 * 한 상품에 걸린 판매가 할인 규칙 하나.
 *
 * 값 객체. 타임세일은 상품 줄마다 세일가·율이 달라 상품별로 인스턴스가 생긴다. 같은 규칙(종류 + ID)의 「주문 1건 최대」
 * 한도는 엔진이 규칙 키로 묶어 자른다.
 */
final class SaleDiscountRule
{
    public const BASIS_RATE = 'rate';

    public const BASIS_FIXED = 'fixed';

    public const BASIS_SALE_PRICE = 'sale_price';

    /**
     * @param  string  $kind  종류 (timesale·exhibition·grade)
     * @param  int  $ruleId  규칙 ID (타임세일 ID·기획전 할인 ID·등급 할인 규칙 ID)
     * @param  array<string, string>  $name  규칙 이름 (다국어)
     * @param  string  $basis  rate(율) · fixed(1개당 정액) · sale_price(세일가)
     * @param  float  $value  율(%)·정액·세일가
     * @param  int|null  $gradeId  적용된 등급 줄 (null = 기본 줄·비회원)
     * @param  float  $gradeExtraRate  타임세일 등급 추가율(세일가 뒤 금액에, 4-F-2)
     * @param  bool  $exclusive  중복 적용 불가
     * @param  bool  $couponBlocked  쿠폰 사용 불가
     * @param  array<string, array{unit?: string, method?: string}>|null  $rounding  통화별 끝자리 규칙
     * @param  array<string, mixed>|null  $conditions  공통 조건 (DiscountConditionSet)
     * @param  float|null  $maxDiscountPerOrder  주문 1건 최대 할인액 (규칙 단위)
     * @param  float|null  $maxDiscountPerMemberMonth  회원별 월 최대 할인액
     * @param  array<string, mixed>  $source  주문 스냅샷에 동결할 규칙 원본 (sale_discount_rules 항목)
     * @param  array<string, mixed>  $extra  종류별 부가 정보 (exhibition_id·section_id·quota 등)
     * @param  float|null  $maxDiscountPerProduct  상품마다 주문 1건 최대 할인액 (타임세일 상품 줄, null·0 = 무제한)
     * @param  string  $gradeExtraBasis  타임세일 등급 추가 할인 방식 rate(율 — `gradeExtraRate`) · fixed(1개당 정액 — `gradeExtraAmount`)
     * @param  float  $gradeExtraAmount  타임세일 등급 추가 정액 (1개당, 수량만큼 곱한다)
     * @param  float|null  $gradeExtraMax  타임세일 등급 추가 할인의 주문 1건 최대액 (규칙 단위, null·0 = 무제한)
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $ruleId,
        public readonly array $name,
        public readonly string $basis,
        public readonly float $value,
        public readonly ?int $gradeId = null,
        public readonly float $gradeExtraRate = 0.0,
        public readonly bool $exclusive = false,
        public readonly bool $couponBlocked = false,
        public readonly ?array $rounding = null,
        public readonly ?array $conditions = null,
        public readonly ?float $maxDiscountPerOrder = null,
        public readonly ?float $maxDiscountPerMemberMonth = null,
        public readonly array $source = [],
        public readonly array $extra = [],
        public readonly ?float $maxDiscountPerProduct = null,
        public readonly string $gradeExtraBasis = self::BASIS_RATE,
        public readonly float $gradeExtraAmount = 0.0,
        public readonly ?float $gradeExtraMax = null,
    ) {}

    /**
     * 타임세일 등급 추가 할인이 있는지 반환합니다.
     *
     * @return bool 추가 율·정액이 0 보다 크면 true
     */
    public function hasGradeExtra(): bool
    {
        return $this->gradeExtraBasis === self::BASIS_FIXED ? $this->gradeExtraAmount > 0 : $this->gradeExtraRate > 0;
    }

    /**
     * 할인액 한도가 하나라도 있는지 판정합니다.
     *
     * @return bool 주문 1건·회원 월·상품별·등급 추가 한도 중 하나라도 있으면 true
     */
    public function hasCap(): bool
    {
        return max(
            (float) $this->maxDiscountPerOrder,
            (float) $this->maxDiscountPerMemberMonth,
            (float) $this->maxDiscountPerProduct,
            $this->hasGradeExtra() ? (float) $this->gradeExtraMax : 0.0,
        ) > 0;
    }

    /**
     * 정액(금액)으로 보여야 하는 규칙인지 반환합니다 — 기본 할인이나 등급 추가 할인 중 하나라도 정액이면 true.
     *
     * @return bool 정액 포함 여부
     */
    public function usesFixedAmount(): bool
    {
        return $this->basis === self::BASIS_FIXED || ($this->gradeExtraBasis === self::BASIS_FIXED && $this->gradeExtraAmount > 0);
    }

    /**
     * 같은 규칙을 묶는 키를 반환합니다.
     *
     * @return string `종류:ID`
     */
    public function key(): string
    {
        return $this->kind.':'.$this->ruleId;
    }

    /**
     * 종류 우선순위 (같은 할인액이면 타임세일 > 기획전 > 등급, S6). 작을수록 앞.
     *
     * @return int 순위
     */
    public function priority(): int
    {
        return match ($this->kind) {
            'timesale' => 0,
            'exhibition' => 1,
            'grade' => 2,
            default => 3,
        };
    }

    /**
     * 줄 스냅샷(sale_discounts 항목)에서 규칙을 되살립니다 (부분취소 재계산, S12).
     *
     * @param  array<string, mixed>  $line  줄 스냅샷 항목
     * @param  array<string, mixed>|null  $ruleSource  주문 스냅샷의 같은 규칙 원본
     * @return self 규칙
     */
    public static function fromSnapshot(array $line, ?array $ruleSource = null): self
    {
        // 주문 1건 한도 = 규칙 원본의 주문 1건 최대와 주문 당시 회원 월 한도 잔여(member_month_cap) 중 작은 값.
        // 월 한도 잔여가 없는 옛 스냅샷은 주문 1건 최대만(종전 동작).
        $caps = array_values(array_filter(
            [$ruleSource['max_discount_per_order'] ?? null, $ruleSource['member_month_cap'] ?? null],
            fn ($v) => $v !== null && is_numeric($v)
        ));
        $orderCap = $caps !== [] ? (float) min(array_map('floatval', $caps)) : null;

        return new self(
            kind: (string) ($line['kind'] ?? ''),
            ruleId: (int) ($line['rule_id'] ?? 0),
            name: (array) ($line['rule_name'] ?? $ruleSource['name'] ?? []),
            basis: (string) ($line['basis'] ?? self::BASIS_RATE),
            value: (float) ($line['value'] ?? 0),
            gradeId: isset($line['grade_id']) ? (int) $line['grade_id'] : null,
            gradeExtraRate: (float) ($line['grade_extra_rate'] ?? 0),
            exclusive: (bool) ($line['exclusive'] ?? $ruleSource['exclusive'] ?? false),
            couponBlocked: (bool) ($line['coupon_blocked'] ?? $ruleSource['coupon_blocked'] ?? false),
            rounding: $ruleSource['rounding'] ?? null,
            conditions: $ruleSource['conditions'] ?? null,
            maxDiscountPerOrder: $orderCap,
            maxDiscountPerMemberMonth: null,
            source: $ruleSource ?? [],
            maxDiscountPerProduct: isset($line['max_product']) && is_numeric($line['max_product']) ? (float) $line['max_product'] : null,
            gradeExtraBasis: ($line['grade_extra_basis'] ?? self::BASIS_RATE) === self::BASIS_FIXED ? self::BASIS_FIXED : self::BASIS_RATE,
            gradeExtraAmount: (float) ($line['grade_extra_amount'] ?? 0),
            gradeExtraMax: isset($line['grade_extra_max']) && is_numeric($line['grade_extra_max']) ? (float) $line['grade_extra_max'] : null,
            // 줄 방식·등급 이름을 되살려 재계산 스냅샷에도 그대로 남긴다
            extra: array_filter([
                'line_discount_type' => isset($line['line_discount_type']) ? (string) $line['line_discount_type'] : null,
                'grade_name' => is_array($line['grade_name'] ?? null) ? $line['grade_name'] : null,
            ], fn ($v) => $v !== null),
        );
    }
}
