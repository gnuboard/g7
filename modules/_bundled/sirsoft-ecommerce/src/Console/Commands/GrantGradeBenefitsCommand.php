<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\GradeBenefitService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradePolicy;

/**
 * 등급 정기 혜택 지급 커맨드
 *
 * 매일 돌며 오늘이 주기일인 정기 쿠폰·정기 적립금을 대상 등급의 활성 회원에게 준다. 같은 주기 안 재실행은 발급 키·지급 기록이
 * 막는다.
 *
 * @example php artisan sirsoft-ecommerce:grant-grade-benefits --dry-run
 */
class GrantGradeBenefitsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:grant-grade-benefits
        {--dry-run : 지급 없이 대상만 확인}
        {--date= : 기준일 (Y-m-d, 기본 오늘)}';

    /**
     * @var string
     */
    protected $description = '오늘이 주기일인 회원등급 정기 쿠폰·적립금을 지급합니다.';

    /**
     * @param  GradeBenefitService  $benefits  혜택 지급
     * @param  MemberGradePolicy  $policy  정책 (사이트 시간대 오늘)
     */
    public function __construct(
        private readonly GradeBenefitService $benefits,
        private readonly MemberGradePolicy $policy,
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
        $date = $this->option('date');
        $today = $date ? CarbonImmutable::parse((string) $date, $this->policy->today()->getTimezone())->startOfDay() : $this->policy->today();

        $summary = $this->benefits->grantPeriodic($today, (bool) $this->option('dry-run'));

        $this->info(__('sirsoft-ecommerce::messages.console.grant_grade_benefits.summary', [
            // audit:allow datetime-display-user-timezone reason: $today 는 이미 사이트 시간대 CarbonImmutable(policy->today·사이트 시간대 parse) — 재변환 불필요
            'date' => $today->toDateString(),
            'coupons' => $summary['coupons'],
            'mileage' => $summary['mileage'],
        ]));

        return Command::SUCCESS;
    }
}
