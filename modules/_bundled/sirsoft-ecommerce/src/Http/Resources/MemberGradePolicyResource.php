<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

/**
 * 회원등급 정책 응답 — 설정 묶음 `member_grade` 를 정책 탭 작업본으로 돌려준다.
 *
 * 정책 저장 요청(UpdateMemberGradePolicyRequest)이 받는 칸을 모두 이름으로 돌려준다(되읽기 계약). 그 밖의 설정 키
 * (예: 다른 확장이 필터로 더한 값)는 그대로 덧붙인다.
 */
class MemberGradePolicyResource extends BaseApiResource
{
    /**
     * 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 응답
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $policy */
        $policy = (array) $this->resource;

        // 저장된 키만 싣는다 — 없는 키를 null 로 만들면 화면 기본값 대신 빈 값이 들어간다
        $known = array_filter([
            'amount_basis' => $policy['amount_basis'] ?? null,
            'min_order_amount_for_count' => $policy['min_order_amount_for_count'] ?? null,
            'period' => $policy['period'] ?? null,
            'timing' => $policy['timing'] ?? null,
            'schedule' => $policy['schedule'] ?? null,
            'demotion_mode' => $policy['demotion_mode'] ?? null,
            'min_hold_months' => $policy['min_hold_months'] ?? null,
            'demotion_requires_approval' => $policy['demotion_requires_approval'] ?? null,
            'demotion_notice_days' => $policy['demotion_notice_days'] ?? null,
            'earn_bonus_on_option_value' => $policy['earn_bonus_on_option_value'] ?? null,
            'show_grade_price' => $policy['show_grade_price'] ?? null,
        ], fn (string $key) => array_key_exists($key, $policy), ARRAY_FILTER_USE_KEY);

        return $known + $policy;
    }
}
