<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueSource;
use Modules\Sirsoft\Ecommerce\Exceptions\OrderCancellationException;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;

/**
 * 주문 취소 시 쿠폰 복원 리스너
 *
 * 주문 취소 시 사용된 쿠폰의 상태를 복원하여 재사용 가능하게 합니다.
 * promotions_applied_snapshot에서 coupon_issue_id를 추출하고
 * 해당 쿠폰 발급 레코드의 상태를 used → available로 변경합니다.
 *
 * 복원 실패는 삼키지 않는다 — 취소·환불 전체를 롤백한다(D2). 삼키면 환불은 끝났는데 쿠폰은
 * 사용됨으로 남는다. 대상 없음·이미 복원됨·경합 패배는 실패가 아니라 멱등 skip 이다(restoreIssues).
 */
class CouponRestoreListener implements HookListenerInterface
{
    /**
     * @param  CouponIssueRepositoryInterface  $couponIssueRepository  쿠폰 발급 Repository
     */
    public function __construct(
        protected CouponIssueRepositoryInterface $couponIssueRepository,
    ) {}

    /**
     * 구독할 훅 목록 반환
     *
     * @return array
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.order.after_cancel' => [
                'method' => 'restoreCoupons',
                'priority' => 10,
                // 취소 트랜잭션 안에서 실행되어야 한다 — 큐 기본값(afterCommit)이면 취소가
                // 커밋된 뒤에 복원이 돌아, 취소가 되돌려져도 쿠폰만 복원된 상태가 남는다.
                'sync' => true,
            ],
            // 부분취소(및 전체취소 트랜잭션 내부)에서 OrderCancellationService 가 발화하는
            // 명시적 복원 ID 훅. 스냅샷 파싱 없이 전달받은 ID 만 used→available 복원한다.
            'sirsoft-ecommerce.coupon.restore' => [
                'method' => 'restoreCouponsByIds',
                'priority' => 10,
                'sync' => true,
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리하므로 빈 구현
    }

    /**
     * 주문 취소 시 사용된 쿠폰을 복원합니다.
     *
     * @param  Order  $order  취소된 주문
     * @return void
     */
    public function restoreCoupons(Order $order): void
    {
        try {
            $couponIssueIds = $this->extractCouponIssueIds($order);

            if (empty($couponIssueIds)) {
                return;
            }

            $restoredCount = $this->restoreIssues($couponIssueIds, $order);

            Log::info('CouponRestoreListener: 주문 취소 쿠폰 복원 완료', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'total_coupons' => count($couponIssueIds),
                'restored_count' => $restoredCount,
            ]);
        } catch (\Throwable $e) {
            Log::error('CouponRestoreListener: 쿠폰 복원 실패', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            throw $this->restoreFailure($e);
        }
    }

    /**
     * 명시적으로 전달된 쿠폰 발급 ID 목록을 복원합니다. (부분취소)
     *
     * OrderCancellationService::restoreCoupons() 가 발화하는 coupon.restore 훅 핸들러.
     * 전체취소(after_cancel) 의 스냅샷 추출과 달리, 탈락 쿠폰 ID 를 직접 전달받는다.
     *
     * @param  Order  $order  취소/조정된 주문
     * @param  int[]  $couponIssueIds  복원 대상 쿠폰 발급 ID 배열
     * @return void
     */
    public function restoreCouponsByIds(Order $order, array $couponIssueIds): void
    {
        try {
            $couponIssueIds = array_values(array_unique(array_map('intval', $couponIssueIds)));

            if (empty($couponIssueIds)) {
                return;
            }

            $restoredCount = $this->restoreIssues($couponIssueIds, $order);

            Log::info('CouponRestoreListener: 부분취소 쿠폰 복원 완료', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'total_coupons' => count($couponIssueIds),
                'restored_count' => $restoredCount,
            ]);
        } catch (\Throwable $e) {
            Log::error('CouponRestoreListener: 부분취소 쿠폰 복원 실패', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            throw $this->restoreFailure($e);
        }
    }

    /**
     * 복원 실패를 취소·환불을 중단시키는 예외로 바꿉니다. (D2)
     *
     * 이미 취소 예외면 그대로 둔다 — 키가 두 겹으로 감싸이면 화면 안내가 원인을 잃는다.
     *
     * @param  \Throwable  $e  원인 예외
     * @return OrderCancellationException 호출부 트랜잭션을 롤백시킬 예외
     */
    protected function restoreFailure(\Throwable $e): OrderCancellationException
    {
        if ($e instanceof OrderCancellationException) {
            return $e;
        }

        $key = 'sirsoft-ecommerce::exceptions.coupon_restore_failed';

        return new OrderCancellationException(__($key), $key);
    }

    /**
     * 쿠폰 발급 ID 목록을 used→available(만료 시 expired) 로 복원합니다.
     *
     * @param  int[]  $couponIssueIds  복원 대상 쿠폰 발급 ID 배열
     * @param  Order  $order  취소·환불하는 주문 (이 주문이 쥔 쿠폰만 복원한다)
     * @return int 실제 available 복원 건수
     */
    protected function restoreIssues(array $couponIssueIds, Order $order): int
    {
        $restoredCount = 0;

        foreach ($couponIssueIds as $issueId) {
            $couponIssue = $this->couponIssueRepository->findById($issueId);

            if ($couponIssue === null) {
                continue;
            }

            // 이미 사용됨 상태인 경우만 복원 (멱등성)
            if ($couponIssue->status !== CouponIssueRecordStatus::USED) {
                continue;
            }

            // 다른 주문이 다시 쓴 쿠폰은 그 주문의 것이다 — 이 주문의 취소·환불이 풀면 한 장을 여러 주문에 쓸 수 있다.
            // 복원할 때 주문 번호를 비우지 않으므로(다음 사용 때 덮인다) 번호가 다르면 이미 다른 주문이 쓴 것이다.
            if (! $couponIssue->isHeldByOrder((int) $order->id)) {
                continue;
            }

            // 자동 적용 발급은 쿠폰함에 돌려주지 않고 닫는다 — 다음 주문에 또 붙는 쿠폰이라 돌려줄 대상이 없다.
            if ($couponIssue->issue_source === CouponIssueSource::AUTO_APPLY->value) {
                $this->couponIssueRepository->updateIfUsedByOrder(
                    $issueId,
                    (int) $order->id,
                    ['status' => CouponIssueRecordStatus::CANCELLED]
                );

                continue;
            }

            // 만료 확인: 만료된 쿠폰은 expired 상태로 변경.
            // 조회 시점의 상태와 주문 번호를 조건으로 실어 원자적으로 쓴다 — 그 사이 다른 요청이 상태를
            // 바꿨다면 갱신을 포기해야 낡은 스냅샷이 최신 상태를 덮어쓰지 않는다.
            if ($couponIssue->expired_at !== null && $couponIssue->expired_at->isPast()) {
                $expiredAffected = $this->couponIssueRepository->updateIfUsedByOrder(
                    $issueId,
                    (int) $order->id,
                    [
                        'status' => CouponIssueRecordStatus::EXPIRED,
                        'used_at' => null,
                    ]
                );

                if ($expiredAffected > 0) {
                    Log::info('CouponRestoreListener: 만료된 쿠폰 상태 변경', [
                        'coupon_issue_id' => $issueId,
                        'order_id' => $order->id,
                        'new_status' => CouponIssueRecordStatus::EXPIRED->value,
                    ]);
                }

                continue;
            }

            // 사용 가능 상태로 복원 (복원은 멱등이 정상이므로 경쟁에서 밀리면 조용히 skip)
            $affected = $this->couponIssueRepository->updateIfUsedByOrder(
                $issueId,
                (int) $order->id,
                [
                    'status' => CouponIssueRecordStatus::AVAILABLE,
                    'used_at' => null,
                ]
            );

            if ($affected === 0) {
                continue;
            }

            $restoredCount++;
        }

        return $restoredCount;
    }

    /**
     * 주문의 적용 프로모션 스냅샷에서 쿠폰 발급 ID 목록을 추출합니다.
     *
     * @param  Order  $order  주문 모델
     * @return int[] 쿠폰 발급 ID 배열
     */
    protected function extractCouponIssueIds(Order $order): array
    {
        $snapshot = $order->promotions_applied_snapshot;

        if (empty($snapshot) || ! is_array($snapshot)) {
            return [];
        }

        // 주문 스냅샷의 표준 평탄 키 coupon_issue_ids 만 신뢰한다 (PromotionsSummary::toArray SSoT).
        $issueIds = [];
        foreach ($snapshot['coupon_issue_ids'] ?? [] as $issueId) {
            if ((int) $issueId > 0) {
                $issueIds[] = (int) $issueId;
            }
        }

        return array_values(array_unique($issueIds));
    }
}
