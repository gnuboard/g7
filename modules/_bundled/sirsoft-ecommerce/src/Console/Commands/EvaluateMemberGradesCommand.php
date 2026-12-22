<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradePolicy;

/**
 * 회원등급 정기 산정 커맨드
 *
 * 매일 돌고, 오늘이 산정일이 아니면 끝낸다(`--force` 는 산정일 판정을 건너뛴다). 「직전 달력 기간」이면 기간 끝 다음 날 한 번.
 *
 * @example php artisan sirsoft-ecommerce:evaluate-member-grades
 * @example php artisan sirsoft-ecommerce:evaluate-member-grades --dry-run --force
 */
class EvaluateMemberGradesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:evaluate-member-grades
                            {--dry-run : 바꾸지 않고 결과만 확인}
                            {--force : 산정일이 아니어도 실행}
                            {--date= : 기준 날짜 (사이트 시간대, YYYY-MM-DD — 없으면 오늘)}
                            {--wait=300 : 다른 산정이 실행 중일 때 기다릴 최대 초}';

    /**
     * @var string
     */
    protected $description = '회원등급을 정기 산정합니다 (산정일에만).';

    /**
     * @param  MemberGradeEvaluator  $evaluator  산정 엔진
     * @param  MemberGradePolicy  $policy  정책
     * @param  MemberGradeAdminService  $adminService  「지금 산정」과 함께 쓰는 동시 실행 잠금
     */
    public function __construct(
        private readonly MemberGradeEvaluator $evaluator,
        private readonly MemberGradePolicy $policy,
        private readonly MemberGradeAdminService $adminService,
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
        $timezone = TimezoneHelper::getSiteTimezone();
        $dateOption = $this->option('date');
        try {
            $day = is_string($dateOption) && $dateOption !== ''
                ? CarbonImmutable::createFromFormat('!Y-m-d', $dateOption, $timezone)
                : $this->policy->today();
            // audit:allow datetime-display-user-timezone reason: 입력 검증용 기계값 비교 — 화면·알림에 표시하지 않는다
            if (is_string($dateOption) && $dateOption !== '' && $day->format('Y-m-d') !== $dateOption) {
                throw new \InvalidArgumentException('invalid date');
            }
        } catch (\Throwable) {
            $this->error(__('sirsoft-ecommerce::messages.console.evaluate_member_grades.invalid_date'));

            return Command::FAILURE;
        }

        if (! $this->option('force') && ! $this->policy->isEvaluationDay($day)) {
            $this->info(__('sirsoft-ecommerce::messages.console.evaluate_member_grades.not_evaluation_day'));
            $this->refreshForecast();

            return Command::SUCCESS;
        }

        // 기준 시각 = 그 날 0시 직전(전날 끝까지의 실적) — 「직전 달력 기간」과 같은 경계
        $at = $day->subSecond();
        $dryRun = (bool) $this->option('dry-run');
        $evaluate = fn (): array => $this->evaluator->evaluate(null, MemberGradeEvaluator::MODE_PERIODIC, $dryRun, $at);
        try {
            // 관리자 [지금 산정]이 도는 중이면 끝날 때까지 기다린다 — 바로 건너뛰면 그 산정일의 정기 산정이 빠진다
            $summary = $dryRun ? $evaluate() : $this->adminService->runLock()->block(max(0, (int) $this->option('wait')), $evaluate);
        } catch (LockTimeoutException) {
            $this->error(__('sirsoft-ecommerce::messages.console.evaluate_member_grades.already_running'));

            return Command::FAILURE;
        }

        $this->info(($dryRun ? '[DRY RUN] ' : '').__('sirsoft-ecommerce::messages.console.evaluate_member_grades.summary', [
            'evaluated' => $summary['evaluated'],
            'promoted' => $summary['promoted'],
            'demoted' => $summary['demoted'],
            'pending' => $summary['pending'],
        ]));
        $this->refreshForecast();

        return Command::SUCCESS;
    }

    /**
     * 회원이 많은 사이트의 대시보드 카드가 읽을 산정 예정 인원을 하루 한 번 세어 둡니다.
     *
     * 날짜를 지정했거나 시험 실행이면 건너뛴다. 실패해도 산정 결과에는 영향을 주지 않는다.
     *
     * @return void 반환값 없음
     */
    private function refreshForecast(): void
    {
        if ($this->option('dry-run') || $this->option('date')) {
            return;
        }
        try {
            $this->adminService->refreshDailyForecast();
        } catch (\Throwable $e) {
            Log::warning('EvaluateMemberGradesCommand: 산정 예정 인원 집계 실패', ['error' => $e->getMessage()]);
        }
    }
}
