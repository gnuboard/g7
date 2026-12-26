<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\DTO\ConfirmContext;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderOptionRepositoryInterface;

/**
 * 자동 구매확정·예고.
 *
 * 대상 = 배송완료 주문상품 중 기산 시각(S36) + N×24시간이 지난 행, 주문이 취소·환불 계열 밖, 열린 클레임(교환·반품·직접
 * 환불신청) 수량 0. 주문 단위 트랜잭션으로 확정하고, 커밋 뒤 주문마다 `order.after_auto_confirm` 을 한 번 낸다.
 */
class AutoPurchaseConfirmationService
{
    /** 예약 실행 한 번의 기본 확정 한도 (명령 기본값·미리보기 공용) */
    public const RUN_LIMIT = 500;

    /**
     * @param  OrderOptionRepositoryInterface  $optionRepository  주문상품 저장소
     * @param  ClaimQuantityGuard  $claimGuard  열린 클레임 수량 조회
     * @param  PurchaseConfirmationService  $confirmation  구매확정 단일 경로
     */
    public function __construct(
        private readonly OrderOptionRepositoryInterface $optionRepository,
        private readonly ClaimQuantityGuard $claimGuard,
        private readonly PurchaseConfirmationService $confirmation,
    ) {}

    /**
     * 자동 구매확정을 켰는지.
     *
     * @return bool 켬 여부
     */
    public function enabled(): bool
    {
        return (bool) module_setting('sirsoft-ecommerce', 'order_settings.auto_confirm_enabled', false);
    }

    /**
     * 확정까지 일수 (limits 범위로 자른다).
     *
     * @param  int|null  $override  미리보기용 일수
     * @return int 일수
     */
    public function days(?int $override = null): int
    {
        $days = $override ?? (int) module_setting('sirsoft-ecommerce', 'order_settings.auto_confirm_days', 7);

        return max(
            (int) config('sirsoft-ecommerce.limits.auto_confirm_days_min', 1),
            min((int) config('sirsoft-ecommerce.limits.auto_confirm_days_max', 90), $days)
        );
    }

    /**
     * 예고 일수 (0 = 예고 안 함, days−1 이하).
     *
     * @return int 예고 일수
     */
    public function noticeDays(): int
    {
        $notice = (int) module_setting('sirsoft-ecommerce', 'order_settings.auto_confirm_notice_days', 2);

        return max(0, min($this->days() - 1, $notice));
    }

    /**
     * 지금 확정할 대상 주문상품을 주문별로 묶어 돌려줍니다.
     *
     * @param  CarbonImmutable  $now  기준 시각
     * @param  int  $limit  최대 행 수
     * @param  int|null  $days  일수 (미리보기)
     * @return Collection<int, Collection<int, OrderOption>> 주문 ID => 주문상품
     */
    public function dueOptions(CarbonImmutable $now, int $limit, ?int $days = null): Collection
    {
        return $this->claimFreeCandidates($now->subHours($this->days($days) * 24), $limit)->groupBy('order_id');
    }

    /**
     * 예약 실행 한 번이 확정하는 최대 주문상품 수입니다.
     *
     * 명령(`auto-confirm-purchases`)의 기본 한도와 관리자 미리보기가 이 값 하나를 읽는다 — 미리보기가
     * 「다음 실행에 N건」을 약속하는데 실행은 다른 한도로 끊으면 안내와 처리가 갈린다(#1008 B1).
     *
     * @return int 한 번 실행 한도
     */
    public function runLimit(): int
    {
        return self::RUN_LIMIT;
    }

    /**
     * 미리보기 — 지금 켜면 다음 실행에 확정될 주문상품 수.
     *
     * @param  int|null  $days  일수
     * @return int 행 수
     */
    public function previewCount(?int $days = null): int
    {
        return $this->dueOptions(CarbonImmutable::now(), 100000, $days)->flatten(1)->count();
    }

    /**
     * 자동 구매확정을 실행합니다.
     *
     * @param  CarbonImmutable  $now  기준 시각
     * @param  int  $limit  최대 행 수
     * @param  bool  $dryRun  대상만 보고 확정하지 않음
     * @return array{orders: int, options: int, failed: int, targets: array<int, array{order_number: string, option_ids: array<int, int>}>} 결과
     */
    public function run(CarbonImmutable $now, int $limit, bool $dryRun = false): array
    {
        $grouped = $this->dueOptions($now, $limit);
        $result = ['orders' => 0, 'options' => 0, 'failed' => 0, 'targets' => []];

        foreach ($grouped as $options) {
            /** @var Order $order */
            $order = $options->first()->order;
            $result['targets'][] = ['order_number' => (string) $order->order_number, 'option_ids' => $options->pluck('id')->map(fn ($id) => (int) $id)->all()];

            if ($dryRun) {
                $result['orders']++;
                $result['options'] += $options->count();

                continue;
            }

            $context = ConfirmContext::auto();
            $purchaseConfirmed = false;

            try {
                $confirmed = DB::transaction(function () use ($order, $options, $context, &$purchaseConfirmed) {
                    $rows = [];
                    foreach ($options as $option) {
                        $fresh = $option->fresh();
                        $confirmedRow = $this->confirmation->confirm($order->fresh(), $fresh, $context, ownTransaction: false);
                        $purchaseConfirmed = $purchaseConfirmed || (bool) $confirmedRow->getAttribute('_purchase_confirmed');
                        $rows[] = $confirmedRow;
                    }

                    return collect($rows);
                });
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::warning('AutoPurchaseConfirmation: 주문 자동 구매확정 실패', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            $result['orders']++;
            $result['options'] += $confirmed->count();

            if ($purchaseConfirmed) {
                HookManager::doAction('sirsoft-ecommerce.order.after_purchase_confirmed', $order->fresh());
            }

            // 커밋 뒤 주문마다 한 번 — 완료 알림 order_auto_confirmed
            HookManager::doAction('sirsoft-ecommerce.order.after_auto_confirm', $order->fresh(), $confirmed, $context->toArray());
        }

        return $result;
    }

    /**
     * 예고 대상(기산 + (N − 예고일수)일 ≤ 오늘 끝, 아직 예고 안 함)을 주문별로 묶어 돌려줍니다.
     *
     * 확정 시각(기산 + N×24시간)이 이미 지난 행은 뺀다 — 넣으면 지난 날짜로 예고가 나가고, 밀린 행이 한도를 차지한다.
     *
     * @param  CarbonImmutable  $todayEnd  기준 날짜의 끝 (사이트 시간대)
     * @param  int  $limit  최대 행 수
     * @return Collection<int, Collection<int, OrderOption>> 주문 ID => 주문상품
     */
    public function noticeOptions(CarbonImmutable $todayEnd, int $limit): Collection
    {
        $hours = ($this->days() - $this->noticeDays()) * 24;

        return $this->claimFreeCandidates($todayEnd->subHours($hours), $limit, true, CarbonImmutable::now()->subHours($this->days() * 24))->groupBy('order_id');
    }

    /**
     * 예고를 보냅니다 — 주문마다 액션 한 번, 보낸 행에 시각 기록.
     *
     * @param  CarbonImmutable  $todayEnd  기준 날짜의 끝 (사이트 시간대)
     * @param  int  $limit  최대 행 수
     * @param  bool  $dryRun  대상만 확인
     * @return array{orders: int, options: int} 결과
     */
    public function notify(CarbonImmutable $todayEnd, int $limit, bool $dryRun = false): array
    {
        $result = ['orders' => 0, 'options' => 0];
        $days = $this->days();

        foreach ($this->noticeOptions($todayEnd, $limit) as $options) {
            $order = $options->first()->order;
            $result['orders']++;
            $result['options'] += $options->count();

            if ($dryRun) {
                continue;
            }

            // 확정 예정 시각 = 가장 이른 기산 + N×24시간
            $basis = $options->map(fn (OrderOption $o) => CarbonImmutable::parse($o->getAttribute('auto_confirm_basis_at'), config('app.timezone')))->min();
            $context = [
                'confirm_at' => $basis?->addHours($days * 24),
                'days_left' => $this->noticeDays(),
            ];

            HookManager::doAction('sirsoft-ecommerce.order.auto_confirm_notice', $order, $options, $context);
            $this->optionRepository->markAutoConfirmNotified($options->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return $result;
    }

    /**
     * 열린 클레임이 없는 후보를 최대 행 수까지 모읍니다.
     *
     * 건수 제한은 클레임 행을 뺀 뒤에 센다 — 먼저 자르면 열린 클레임이 앞쪽에 쌓인 만큼 뒤 주문이 계속 밀린다.
     *
     * @param  CarbonImmutable  $dueBefore  기산 시각 상한
     * @param  int  $limit  최대 행 수
     * @param  bool  $onlyUnnotified  예고 안 한 행만
     * @param  CarbonImmutable|null  $dueAfter  기산 시각 하한 (이 시각보다 뒤, null 이면 제한 없음)
     * @return Collection<int, OrderOption> 대상 행 (주문 ID·행 ID 순)
     */
    private function claimFreeCandidates(CarbonImmutable $dueBefore, int $limit, bool $onlyUnnotified = false, ?CarbonImmutable $dueAfter = null): Collection
    {
        $picked = collect();
        $after = null;

        while ($limit > 0 && $picked->count() < $limit) {
            $batch = $this->optionRepository->findAutoConfirmCandidates($dueBefore, $limit, $onlyUnnotified, $after, $dueAfter);
            $picked = $picked->concat($this->withoutOpenClaims($batch));
            if ($batch->count() < $limit) {
                break;
            }
            $after = $batch->last();
        }

        return $picked->take($limit)->values();
    }

    /**
     * 열린 클레임 수량이 있는 행을 뺍니다.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, OrderOption>  $candidates  후보
     * @return Collection<int, OrderOption> 남은 행
     */
    private function withoutOpenClaims($candidates): Collection
    {
        if ($candidates->isEmpty()) {
            return collect();
        }

        $locked = $this->claimGuard->lockedQuantities($candidates->pluck('id')->all());

        return collect($candidates->all())->filter(fn (OrderOption $o) => ($locked[(int) $o->id] ?? 0) === 0)->values();
    }
}
