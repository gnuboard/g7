<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;

/**
 * 기한이 지난 개인결제를 만료 처리합니다. (스케줄 `expire-personal-payments`, 10분마다)
 *
 * 결제 대기 → 만료, 입금 대기(가상계좌는 PG 계좌를 닫은 뒤, 무통장은 바로) → 만료. 결제 진행 중(결제 시작 10분 이내)은
 * 다음 회차로 미룬다. 결제창을 연 채 떠난 시도도 이 명령이 닫는다(별도 고아 정리 명령을 두지 않는다).
 * 만료 판정은 언제나 `expires_at` 비교라 이 명령이 늦어도 기한 지난 링크로는 결제할 수 없다 — 이 명령은 상태·알림을 맞춘다.
 */
class ExpirePersonalPaymentsCommand extends Command
{
    /**
     * 명령 시그니처
     *
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:expire-personal-payments
                            {--dry-run : 실제 처리 없이 대상 건수만 확인}
                            {--limit=500 : 한 번에 처리할 최대 건수}';

    /**
     * 명령 설명
     *
     * @var string
     */
    protected $description = '기한이 지난 개인결제를 만료 처리합니다.';

    /**
     * @param  PersonalPaymentService  $service  개인결제 서비스
     */
    public function __construct(protected PersonalPaymentService $service)
    {
        parent::__construct();
    }

    /**
     * 실행
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $this->service->expireDue(max(1, (int) $this->option('limit')), $dryRun);

        $this->info(($dryRun ? '[dry-run] ' : '').__('sirsoft-ecommerce::messages.console.expire_personal_payments.done', $result));

        return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
