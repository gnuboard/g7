<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Services\AutoPurchaseConfirmationService;

/**
 * 자동 구매확정 예고 커맨드
 *
 * 예고 일수 안에 자동 확정될 주문상품을 주문별로 묶어 한 통 보내고, 보낸 행에 `auto_confirm_notified_at` 을 기록합니다.
 *
 * @example php artisan sirsoft-ecommerce:notify-auto-confirm
 * @example php artisan sirsoft-ecommerce:notify-auto-confirm --date=2026-12-20 --dry-run
 */
class NotifyAutoConfirmCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:notify-auto-confirm
                            {--dry-run : 실제 발송 없이 대상만 확인}
                            {--date= : 기준 날짜 (사이트 시간대, YYYY-MM-DD — 없으면 오늘)}
                            {--limit=5000 : 한 번에 처리할 최대 주문상품 수}';

    /**
     * @var string
     */
    protected $description = '곧 자동 구매확정될 주문을 고객에게 미리 알립니다.';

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
        if (! $this->service->enabled() || $this->service->noticeDays() === 0) {
            $this->info(__('sirsoft-ecommerce::messages.console.notify_auto_confirm.disabled'));

            return Command::SUCCESS;
        }

        $timezone = TimezoneHelper::getSiteTimezone();
        $dateOption = $this->option('date');
        try {
            $today = is_string($dateOption) && $dateOption !== ''
                ? CarbonImmutable::createFromFormat('!Y-m-d', $dateOption, $timezone)
                : CarbonImmutable::now($timezone)->startOfDay();
            // audit:allow datetime-display-user-timezone reason: 입력 검증용 기계값 비교 — 화면·알림에 표시하지 않는다
            if (is_string($dateOption) && $dateOption !== '' && $today->format('Y-m-d') !== $dateOption) {
                throw new \InvalidArgumentException('invalid date');
            }
        } catch (\Throwable) {
            $this->error(__('sirsoft-ecommerce::messages.console.notify_auto_confirm.invalid_date'));

            return Command::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $this->service->notify($today->endOfDay(), max(1, (int) $this->option('limit')), $dryRun);

        $this->info(($dryRun ? '[DRY RUN] ' : '').__('sirsoft-ecommerce::messages.console.notify_auto_confirm.summary', [
            'orders' => $result['orders'],
            'options' => $result['options'],
        ]));

        return Command::SUCCESS;
    }
}
