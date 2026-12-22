<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use App\Extension\HookManager;
use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradePolicy;

/**
 * 등급 강등 예고 커맨드
 *
 * 다음 정기 산정일이 예고 일수 뒤인 날 한 번, 지금 실적으로 산정하면 내려갈 활성 회원에게 액션
 * `sirsoft-ecommerce.member_grade.demotion_notice` 를 낸다(알림 member_grade_demotion_notice).
 *
 * @example php artisan sirsoft-ecommerce:notify-grade-demotion --dry-run
 */
class NotifyGradeDemotionCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:notify-grade-demotion
                            {--dry-run : 보내지 않고 대상만 확인}
                            {--force : 예고일이 아니어도 실행}';

    /**
     * @var string
     */
    protected $description = '다음 등급 산정에서 강등될 회원에게 미리 알립니다.';

    /**
     * @param  MemberGradeEvaluator  $evaluator  산정 엔진
     * @param  MemberGradePolicy  $policy  정책
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     */
    public function __construct(
        private readonly MemberGradeEvaluator $evaluator,
        private readonly MemberGradePolicy $policy,
        private readonly MemberGradeRepositoryInterface $grades,
        private readonly UserGradeRepositoryInterface $userGrades,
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
        $days = $this->policy->demotionNoticeDays();
        if ($days === 0) {
            $this->info(__('sirsoft-ecommerce::messages.console.notify_grade_demotion.disabled'));

            return Command::SUCCESS;
        }

        $today = $this->policy->today();
        $evaluationDate = $this->policy->nextEvaluationDate($today->subDay());
        if (! $this->option('force') && ! $evaluationDate->isSameDay($today->addDays($days))) {
            $this->info(__('sirsoft-ecommerce::messages.console.notify_grade_demotion.not_notice_day'));

            return Command::SUCCESS;
        }

        $grades = $this->grades->all();
        $signup = $this->grades->signupDefault();
        $byId = $grades->keyBy('id');
        $at = $this->policy->evaluationCutoff($evaluationDate);
        $sent = 0;

        $this->userGrades->chunkActiveUserIds(MemberGradeEvaluator::CHUNK, function (array $ids) use ($grades, $byId, $signup, $at, $evaluationDate, &$sent) {
            $metrics = $this->evaluator->metricsFor($ids, $at);
            $rows = $this->userGrades->findManyByUsers($ids);
            foreach ($ids as $uid) {
                $row = $rows->get($uid);
                $current = $row !== null ? ($byId->get($row->grade_id) ?? $signup) : $signup;
                if ($current === null) {
                    continue;
                }
                $target = $this->evaluator->targetGradeFor($uid, $metrics[$uid], $grades);
                $decision = $this->evaluator->decide($current, $target, $row, $grades, MemberGradeEvaluator::MODE_PERIODIC, $at);
                if ($decision['direction'] !== 'down') {
                    continue;
                }
                $sent++;
                if (! $this->option('dry-run')) {
                    $keep = (array) (((array) $current->conditions)['purchase_amount'] ?? []);
                    HookManager::doAction('sirsoft-ecommerce.member_grade.demotion_notice', $uid, $current, $decision['to'], [
                        // audit:allow datetime-display-user-timezone reason: $evaluationDate 는 사이트 시간대 날짜(policy->nextEvaluationDate) — 재변환 불필요
                        'evaluation_date' => $evaluationDate->toDateString(),
                        'remaining_amount' => ! empty($keep['enabled']) ? max(0, (float) ($keep['min'] ?? 0) - (float) $metrics[$uid]['purchase_amount']) : null,
                    ]);
                }
            }
        });

        $this->info(__('sirsoft-ecommerce::messages.console.notify_grade_demotion.summary', ['count' => $sent]));

        return Command::SUCCESS;
    }
}
