<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;

/**
 * 회원등급 응답 — 관리자 등급 목록·폼(조회·저장 응답)이 함께 쓴다.
 *
 * 폼은 이 응답을 그대로 작업본(`form`)으로 받으므로, 저장 요청(Store/UpdateMemberGradeRequest)이 받는 칸은 모두 여기서 돌려준다
 * (값을 못 받으면 빈 칸으로 열리고 그대로 저장된다). 목록에서는 `member_count` 속성이 있으면 함께 싣는다.
 */
class MemberGradeResource extends BaseApiResource
{
    /**
     * 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 응답
     */
    public function toArray(Request $request): array
    {
        /** @var MemberGrade $grade */
        $grade = $this->resource;

        return [
            'id' => (int) $grade->id,
            'name' => $grade->name,
            'localized_name' => $grade->getLocalizedName(),
            'rank' => (int) $grade->rank,
            'badge_color' => $grade->badge_color,
            'badge_icon_spec' => $grade->badge_icon_spec,
            // 화면에 그리는 값 — 저장값(badge_icon_spec)은 수정 폼이 그대로 되돌려 보내는 왕복용이라 표시 주소가 없을 수 있다
            'badge_icon' => $grade->badgeIcon(),
            'benefit_text' => $grade->benefit_text,
            'is_signup_default' => (bool) $grade->is_signup_default,
            'is_invite_only' => (bool) $grade->is_invite_only,
            'transition_mode' => $grade->transition_mode,
            'condition_logic' => $grade->condition_logic,
            'conditions' => $grade->conditions,
            'earn_bonus_type' => $grade->earn_bonus_type,
            'earn_bonus_value' => $grade->earn_bonus_value,
            'shipping_benefit_type' => $grade->shipping_benefit_type,
            'shipping_benefit_threshold' => $grade->shipping_benefit_threshold,
            'shipping_benefit_overseas' => (bool) $grade->shipping_benefit_overseas,
            'periodic_mileage' => $grade->periodic_mileage,
            'promotion_mileage' => $grade->promotion_mileage,
            'member_count' => $this->when($grade->getAttribute('member_count') !== null, fn () => (int) $grade->getAttribute('member_count')),
            'restricted_product_count' => $this->when($grade->getAttribute('restricted_product_count') !== null, fn () => (int) $grade->getAttribute('restricted_product_count')),
            'sole_target_coupon_count' => $this->when($grade->getAttribute('sole_target_coupon_count') !== null, fn () => (int) $grade->getAttribute('sole_target_coupon_count')),
            'discount_rules' => $this->when($grade->relationLoaded('discountRules'), fn () => $grade->discountRules->map(fn (GradeDiscountRule $rule) => [
                'id' => (int) $rule->id,
                'grade_id' => (int) $rule->grade_id,
                'name' => $rule->name,
                'discount_type' => $rule->discount_type,
                'discount_value' => $rule->discount_value,
                'max_discount_amount' => $rule->max_discount_amount,
                'conditions' => $rule->conditions,
                'exclusive' => (bool) $rule->exclusive,
                'rounding' => $rule->rounding,
                'is_active' => (bool) $rule->is_active,
                'sort_order' => (int) $rule->sort_order,
            ])->values()->all()),
            ...$this->formatTimestamps(),
        ];
    }
}
