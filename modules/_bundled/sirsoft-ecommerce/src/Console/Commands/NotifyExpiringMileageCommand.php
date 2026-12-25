<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageBalanceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;

/**
 * 소멸 예정 마일리지 알림 커맨드
 *
 * N일 내 소멸 예정 잔액 보유 회원에게 GenericNotification 을 발송합니다 (회원·통화 단위).
 * 발송 전 expiring_soon/expiring_date 캐시를 재계산합니다.
 * 알림은 적립 묶음마다 한 번입니다 — 보낸 묶음에 `expiry_notified_at` 을 적고, 금액·소멸일은 아직 알리지 않은 묶음만으로 셉니다.
 * 만료일을 연장·수정하면 표시가 비워져 새 만료일 앞에서 다시 한 번 알립니다.
 *
 * @example php artisan sirsoft-ecommerce:notify-expiring-mileage
 * @example php artisan sirsoft-ecommerce:notify-expiring-mileage --dry-run
 */
class NotifyExpiringMileageCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:notify-expiring-mileage
                            {--dry-run : 실제 발송 없이 대상만 확인}
                            {--limit=1000 : 한 번에 처리할 최대 회원 수}';

    /**
     * @var string
     */
    protected $description = '소멸 예정 마일리지 보유 회원에게 사전 안내를 발송합니다.';

    /**
     * @param  MileageBalanceRepositoryInterface  $cache  잔액 캐시 Repository
     * @param  MileageTransactionRepositoryInterface  $ledger  거래 원장 Repository
     */
    public function __construct(
        protected MileageBalanceRepositoryInterface $cache,
        protected MileageTransactionRepositoryInterface $ledger,
    ) {
        parent::__construct();
    }

    /**
     * 커맨드 실행
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        if (! module_setting('sirsoft-ecommerce', 'mileage.enabled', false)) {
            $this->info(__('sirsoft-ecommerce::messages.console.mileage.disabled'));

            return Command::SUCCESS;
        }

        if (! module_setting('sirsoft-ecommerce', 'mileage.expiry_notification_enabled', true)) {
            $this->info(__('sirsoft-ecommerce::messages.console.notify_expiring_mileage.notification_disabled'));

            return Command::SUCCESS;
        }

        $daysBefore = (int) module_setting('sirsoft-ecommerce', 'mileage.expiry_notification_days_before', 7);
        $isDryRun = (bool) $this->option('dry-run');
        $limit = (int) $this->option('limit');

        // 발송 대상 산정을 위한 expiring 윈도우 캐시 갱신
        $this->cache->recalculateExpiringWindow($daysBefore);

        $from = Carbon::now();
        $to = $from->copy()->addDays($daysBefore);
        $targets = $this->cache->getExpiringTargets($from, $to, $limit);

        if ($targets->isEmpty()) {
            $this->info(__('sirsoft-ecommerce::messages.console.notify_expiring_mileage.no_targets'));

            return Command::SUCCESS;
        }

        $this->info(__('sirsoft-ecommerce::messages.console.notify_expiring_mileage.targets', ['count' => $targets->count()]).($isDryRun ? ' [DRY-RUN]' : ''));

        if ($isDryRun) {
            return Command::SUCCESS;
        }

        $sent = 0;
        foreach ($targets as $balance) {
            $user = $balance->user;
            if ($user === null) {
                continue;
            }

            $lots = $this->ledger->getUnnotifiedExpiringLots((int) $balance->user_id, (string) $balance->currency, $from, $to);
            if ($lots->isEmpty()) {
                continue;
            }

            HookManager::doAction(
                'sirsoft-ecommerce.mileage.notify_expiring',
                $user,
                (float) $lots->sum('remaining_amount'),
                $balance->currency,
                // 알림 변수(expires_date) — 사이트 날짜. UTC 날짜면 저녁 소멸분이 하루 당겨져 안내된다.
                TimezoneHelper::toSiteDateString($lots->first()->expires_at) ?? '',
                (float) $balance->available,
            );

            $this->ledger->markExpiryNotified($lots->pluck('id')->all());
            $sent++;
        }

        $this->info(__('sirsoft-ecommerce::messages.console.notify_expiring_mileage.done', ['count' => $sent]));

        return Command::SUCCESS;
    }
}
