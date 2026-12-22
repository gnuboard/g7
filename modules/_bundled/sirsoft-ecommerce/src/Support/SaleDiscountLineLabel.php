<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Support\LocalizedValue;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;

/**
 * 판매가 할인 줄(`sale_discounts[]`)의 표시용 이름.
 *
 * 줄에는 규칙 이름과 등급 이름이 다국어 배열로 남는다. 상품 배지·장바구니·주문서·주문 상세가 같은 규칙으로 현재 언어의
 * 글자를 고르게 한 곳에 둔다. 등급 엠블럼(색·아이콘)은 글자와 달리 줄에 남기지 않고 지금 등급에서 읽는다 — 지워진 등급이면 없다.
 */
final class SaleDiscountLineLabel
{
    /**
     * 할인 줄의 표시용 이름을 만듭니다.
     *
     * @param  array<string, mixed>  $line  할인 줄
     * @return array{label: string, grade_label: string|null, grade_badge: array<string, mixed>|null} 규칙 이름·등급 이름·등급 엠블럼 값 (등급과 무관하거나 이름을 남기지 않은 옛 주문은 null)
     */
    public static function of(array $line): array
    {
        $grade = LocalizedValue::pick($line['grade_name'] ?? null);
        $hasGrade = $grade !== null && $grade !== '';

        return [
            'label' => (string) LocalizedValue::pick($line['rule_name'] ?? null),
            'grade_label' => $hasGrade ? $grade : null,
            'grade_badge' => $hasGrade ? app(MemberGradeService::class)->badgeOf($line['grade_id'] ?? null) : null,
        ];
    }
}
