<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradePolicy;

/**
 * 즉시 승급 리스너.
 *
 * 산정 시점이 「승급 즉시」이면 구매확정·리뷰 작성 직후 그 회원 1명을 승급만 평가한다. 강등은 정기 산정에서만.
 * 기본 Action 훅 동작(큐 + 커밋 뒤)으로 둔다 — 확정 트랜잭션을 늘리지 않는다.
 */
class MemberGradeImmediatePromotionListener implements HookListenerInterface
{
    /**
     * @param  MemberGradeEvaluator  $evaluator  산정 엔진
     * @param  MemberGradePolicy  $policy  정책
     */
    public function __construct(
        private readonly MemberGradeEvaluator $evaluator,
        private readonly MemberGradePolicy $policy,
    ) {}

    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array{method: string, priority: int}> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.order-option.after_confirm' => ['method' => 'handleConfirm', 'priority' => 30],
            'sirsoft-ecommerce.product-review.after_create' => ['method' => 'handleReview', 'priority' => 30],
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
     * 구매확정 뒤 주문자 승급 평가.
     *
     * @param  Order|null  $order  주문
     * @param  mixed  ...$rest  나머지 인수
     * @return void 반환값 없음
     */
    public function handleConfirm(?Order $order = null, ...$rest): void
    {
        $this->evaluate($order?->user_id !== null ? (int) $order->user_id : null);
    }

    /**
     * 리뷰 작성 뒤 작성자 승급 평가.
     *
     * @param  ProductReview|null  $review  리뷰
     * @return void 반환값 없음
     */
    public function handleReview(?ProductReview $review = null): void
    {
        $this->evaluate($review?->user_id !== null ? (int) $review->user_id : null);
    }

    /**
     * 회원 1명을 즉시 모드로 평가합니다.
     *
     * @param  int|null  $userId  회원 ID
     * @return void 반환값 없음
     */
    private function evaluate(?int $userId): void
    {
        if ($userId === null || ! $this->policy->promotesImmediately()) {
            return;
        }

        try {
            $this->evaluator->evaluate([$userId], MemberGradeEvaluator::MODE_IMMEDIATE);
        } catch (\Throwable $e) {
            Log::warning('MemberGradeImmediatePromotionListener: 즉시 승급 평가 실패', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }
}
