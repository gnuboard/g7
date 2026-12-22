<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionDiscountService;
use Modules\Sirsoft\Ecommerce\Services\TimeSaleService;

/**
 * 판매가 할인 시작·종료 전환 처리 커맨드
 *
 * 가격은 시각으로 바로 맞는다 — 이 명령은 부수효과만 맡는다: 시작·종료한 타임세일·기획전 할인의 대상 상품 SEO 캐시 무효화
 * 훅, 타임세일 시작 알림(신청자 500명씩).
 *
 * @example php artisan sirsoft-ecommerce:process-sale-transitions --dry-run
 */
class ProcessSaleTransitionsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:process-sale-transitions {--dry-run : 처리 없이 대상만 확인}';

    /**
     * @var string
     */
    protected $description = '시작·종료한 타임세일·기획전 할인의 캐시 무효화와 시작 알림을 처리합니다.';

    /**
     * @param  TimeSaleService  $timeSales  타임세일 서비스
     * @param  ExhibitionDiscountService  $exhibitionDiscounts  기획전 할인 서비스
     */
    public function __construct(
        private readonly TimeSaleService $timeSales,
        private readonly ExhibitionDiscountService $exhibitionDiscounts,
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
        $dryRun = (bool) $this->option('dry-run');
        $sales = $this->timeSales->processTransitions(null, $dryRun);
        $exhibitions = $this->exhibitionDiscounts->processTransitions(null, $dryRun);

        $this->info(__('sirsoft-ecommerce::messages.console.process_sale_transitions.summary', [
            'started' => $sales['started'] + $exhibitions['started'],
            'ended' => $sales['ended'] + $exhibitions['ended'],
            'notified' => $sales['notified'],
        ]));

        return Command::SUCCESS;
    }
}
