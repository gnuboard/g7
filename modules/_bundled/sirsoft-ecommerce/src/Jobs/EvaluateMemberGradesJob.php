<?php

namespace Modules\Sirsoft\Ecommerce\Jobs;

use App\Services\Queue\QueueWorkerRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\TimeoutExceededException;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;
use Throwable;

/**
 * 「지금 산정」 큐 작업 (활성 회원 5,000명 초과).
 *
 * 진행률은 실행 ID 캐시에 남고 `GET admin/member-grades/evaluate/runs/{id}` 가 읽는다. 재시도하지 않는다 — 산정은
 * 멱등하지만 두 번 돌면 진행률이 어긋난다. 끝나면(실패 포함) 동시 실행 잠금을 푼다.
 */
class EvaluateMemberGradesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var int 시간 제한(초)
     */
    public int $timeout = 3600;

    /**
     * @var int 시도 횟수
     */
    public int $tries = 1;

    /**
     * @var bool 시간 초과를 재시도 없이 실패로
     */
    public bool $failOnTimeout = true;

    /**
     * @param  string  $runId  실행 ID
     * @param  string  $lockOwner  동시 실행 잠금 소유자
     */
    public function __construct(public string $runId, public string $lockOwner)
    {
        if (($placement = app(QueueWorkerRegistry::class)->longPlacement()) !== null) {
            $this->onConnection($placement['connection']);
            $this->onQueue($placement['queue']);
        }
    }

    /**
     * 산정을 실행합니다.
     *
     * @param  MemberGradeAdminService  $service  회원등급 관리 서비스
     * @return void 반환값 없음
     */
    public function handle(MemberGradeAdminService $service): void
    {
        try {
            $service->executeRun($this->runId);
        } finally {
            $service->releaseRunLock($this->lockOwner);
        }
    }

    /**
     * 실패를 진행 상태에 남기고 잠금을 풉니다.
     *
     * 재예약으로 생긴 시도 횟수 초과는 첫 실행이 아직 도는 중일 수 있다 — 진행 기록이 최근에 움직였으면 손대지 않는다.
     * 기록이 멈춰 있으면 첫 실행이 죽은 것으로 보고 닫는다(시간 초과는 늘 닫는다).
     *
     * @param  Throwable|null  $exception  실패 원인
     * @return void 반환값 없음
     */
    public function failed(?Throwable $exception): void
    {
        $service = app(MemberGradeAdminService::class);
        if ($exception instanceof MaxAttemptsExceededException && ! $exception instanceof TimeoutExceededException) {
            $updatedAt = $service->runState($this->runId)['updated_at'] ?? null;
            if ($updatedAt !== null && CarbonImmutable::parse($updatedAt)->gt(CarbonImmutable::now()->subMinutes(MemberGradeAdminService::RUN_STALLED_MINUTES))) {
                return;
            }
        }

        $service->markRunFailed($this->runId);
        $service->releaseRunLock($this->lockOwner);
    }
}
