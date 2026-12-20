<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\GradeBenefitService;

/**
 * 승급 축하 혜택 리스너.
 *
 * `member_grade.after_change` 의 승급에서 그 등급에 처음 오른 회원에게 승급 축하 쿠폰·적립금을 준다. 기본 Action 훅
 * 동작(큐 + 커밋 뒤)으로 둔다 — 산정 묶음을 늘리지 않는다.
 */
class MemberGradePromotionRewardListener implements HookListenerInterface
{
    /**
     * @param  GradeBenefitService  $benefits  혜택 지급
     */
    public function __construct(
        private readonly GradeBenefitService $benefits,
    ) {}

    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array{method: string, priority: int}> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.member_grade.after_change' => ['method' => 'handleChange', 'priority' => 20],
        ];
    }

    /**
     * 기본 핸들러 (getSubscribedHooks 의 method 매핑 사용)
     *
     * @param  mixed  ...$args  훅 인수
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * 승급이면 축하 혜택을 준다.
     *
     * @param  int  $userId  회원 ID
     * @param  MemberGrade|null  $from  이전 등급
     * @param  MemberGrade|null  $to  새 등급
     * @param  string|null  $reason  사유 유형
     * @param  array<string, mixed>  $context  direction·actor_id·reason
     * @return void 반환값 없음
     */
    public function handleChange(int $userId, ?MemberGrade $from = null, ?MemberGrade $to = null, ?string $reason = null, array $context = []): void
    {
        if ($to === null || ($context['direction'] ?? null) !== 'up') {
            return;
        }

        try {
            $this->benefits->grantPromotion($userId, $to);
        } catch (\Throwable $e) {
            Log::warning('MemberGradePromotionRewardListener: 승급 축하 혜택 실패', ['user_id' => $userId, 'grade_id' => $to->id, 'error' => $e->getMessage()]);
        }
    }
}
