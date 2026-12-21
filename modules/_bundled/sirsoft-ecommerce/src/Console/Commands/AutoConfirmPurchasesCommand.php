<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Services\AutoPurchaseConfirmationService;

/**
 * 자동 구매확정 커맨드
 *
 * 배송완료 후 설정 일수(N×24시간)가 지난 주문상품을 구매확정합니다. 열린 교환·반품·환불 신청이 있는 상품은 건너뜁니다.
 * 주문 단위 트랜잭션이라 한 주문이 실패해도 나머지는 계속합니다.
 *
 * @example php artisan sirsoft-ecommerce:auto-confirm-purchases
 * @example php artisan sirsoft-ecommerce:auto-confirm-purchases --dry-run --now="2026-12-20 10:00"
 */
class AutoConfirmPurchasesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:auto-confirm-purchases
                            {--dry-run : 실제 확정 없이 대상만 확인}
                            {--limit= : 한 번에 처리할 최대 주문상품 수 (없으면 서비스 기본 한도 500 — 관리자 미리보기와 같은 값)}
                            {--now= : 기준 시각 (사이트 시간대, 시험용 — 없으면 지금)}';

    /**
     * @var string
     */
    protected $description = '배송완료 후 설정 기간이 지난 주문상품을 자동으로 구매확정합니다.';

    /**
     * @param  AutoPurchaseConfirmationService  $service  자동 구매확정 서비스
     */
    public function __construct(private readonly AutoPurchaseConfirmationService $service)
    {
        parent::__construct();
    }

    /**
     * 커맨드 실행
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        if (! $this->service->enabled()) {
            $this->info(__('sirsoft-ecommerce::messages.console.auto_confirm_purchases.disabled'));

            return Command::SUCCESS;
        }

        $nowOption = $this->option('now');
        try {
            $now = is_string($nowOption) && $nowOption !== ''
                ? CarbonImmutable::parse($nowOption, TimezoneHelper::getSiteTimezone())
                : CarbonImmutable::now();
        } catch (\Throwable) {
            $this->error(__('sirsoft-ecommerce::messages.console.auto_confirm_purchases.invalid_now'));

            return Command::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $limit = $this->option('limit');
        $result = $this->service->run($now, $limit !== null && $limit !== '' ? max(1, (int) $limit) : $this->service->runLimit(), $dryRun);

        foreach ($result['targets'] as $target) {
            $this->line('- '.__('sirsoft-ecommerce::messages.console.auto_confirm_purchases.order_line', [
                'order_number' => $target['order_number'],
                'count' => count($target['option_ids']),
            ]));
        }

        $this->info(($dryRun ? '[DRY RUN] ' : '').__('sirsoft-ecommerce::messages.console.auto_confirm_purchases.summary', [
            'orders' => $result['orders'],
            'options' => $result['options'],
            'failed' => $result['failed'],
        ]));

        return Command::SUCCESS;
    }
}
