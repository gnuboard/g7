<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Support\LocalizedValue;

/**
 * 판매가 할인 줄(`sale_discounts[]`)의 표시용 이름.
 *
 * 줄에는 규칙 이름과 등급 이름이 다국어 배열로 남는다. 상품 배지·장바구니·주문서·주문 상세가 같은 규칙으로 현재 언어의
 * 글자를 고르게 한 곳에 둔다.
 */
final class SaleDiscountLineLabel
{
    /**
     * 할인 줄의 표시용 이름을 만듭니다.
     *
     * @param  array<string, mixed>  $line  할인 줄
     * @return array{label: string, grade_label: string|null} 규칙 이름과 등급 이름 (등급과 무관하거나 이름을 남기지 않은 옛 주문은 null)
     */
    public static function of(array $line): array
    {
        $grade = LocalizedValue::pick($line['grade_name'] ?? null);

        return [
            'label' => (string) LocalizedValue::pick($line['rule_name'] ?? null),
            'grade_label' => $grade !== null && $grade !== '' ? $grade : null,
        ];
    }
}
