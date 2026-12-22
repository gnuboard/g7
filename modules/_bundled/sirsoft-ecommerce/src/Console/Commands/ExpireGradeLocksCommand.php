<?php

namespace Modules\Sirsoft\Ecommerce\Console\Commands;

use Illuminate\Console\Command;
use Modules\Sirsoft\Ecommerce\Enums\GradeChangeReason;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradePolicy;

/**
 * 등급 고정 만료 커맨드
 *
 * 고정 기한(locked_until)이 지난 회원의 고정을 풀고 이력 `lock_expired` 를 남긴다. 등급 자체는 다음 산정이 정한다.
 *
 * @example php artisan sirsoft-ecommerce:expire-grade-locks
 */
class ExpireGradeLocksCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sirsoft-ecommerce:expire-grade-locks {--dry-run : 바꾸지 않고 대상만 확인}';

    /**
     * @var string
     */
    protected $description = '기한이 지난 회원등급 고정을 풉니다.';

    /**
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     * @param  MemberGradePolicy  $policy  정책
     */
    public function __construct(
        private readonly UserGradeRepositoryInterface $userGrades,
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
        $rows = $this->userGrades->findExpiredLocks($this->policy->today());

        if (! $this->option('dry-run')) {
            foreach ($rows as $row) {
                $this->userGrades->upsert((int) $row->user_id, ['locked' => false, 'locked_until' => null]);
                $this->userGrades->createHistory([
                    'user_id' => $row->user_id,
                    'from_grade_id' => $row->grade_id,
                    'to_grade_id' => $row->grade_id,
                    'from_grade_name' => $row->grade?->name,
                    'to_grade_name' => $row->grade?->name,
                    'reason_type' => GradeChangeReason::LOCK_EXPIRED->value,
                ]);
            }
        }

        $this->info(__('sirsoft-ecommerce::messages.console.expire_grade_locks.summary', ['count' => $rows->count()]));

        return Command::SUCCESS;
    }
}
