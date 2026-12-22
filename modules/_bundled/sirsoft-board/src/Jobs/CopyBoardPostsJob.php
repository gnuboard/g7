<?php

namespace Modules\Sirsoft\Board\Jobs;

use App\Services\Queue\QueueWorkerRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\TimeoutExceededException;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Services\BoardCopyService;
use Throwable;

/**
 * 게시판 글 포함 복사 큐 작업 (1.3.4, 계획 S14)
 *
 * 작업 ID 만 들고 다니고, 무엇을 어디까지 복사했는지는 작업 행에서 다시 읽는다(서비스가 담당). 복사본 게시판마다 하나만 돈다
 * (ShouldBeUnique 키 = 복사본 게시판 ID). 재시도하지 않는다 — 실패는 복사본을 통째로 지우고 다시 시작하는 것이 규칙이다(D8).
 * 프로세스가 죽은 경우는 관리자 목록의 진행 API 가 30분 멈춤으로 정리한다(S18).
 */
class CopyBoardPostsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int 시간 제한(초) */
    public int $timeout = 3600;

    /** @var int 시도 횟수 — 재시도하지 않는다 */
    public int $tries = 1;

    /** @var bool 시간 초과를 재시도 없이 실패로 */
    public bool $failOnTimeout = true;

    /**
     * @param  int  $copyJobId  복사 작업 ID
     * @param  int  $targetBoardId  복사본 게시판 ID (중복 실행 방지 키)
     */
    public function __construct(public int $copyJobId, public int $targetBoardId)
    {
        if (($placement = app(QueueWorkerRegistry::class)->longPlacement()) !== null) {
            $this->onConnection($placement['connection']);
            $this->onQueue($placement['queue']);
        }
    }

    /**
     * 중복 실행 방지 키를 반환합니다.
     *
     * @return string 키
     */
    public function uniqueId(): string
    {
        return 'board-copy-'.$this->targetBoardId;
    }

    /**
     * 복사를 진행합니다.
     *
     * @param  BoardCopyService  $service  복사 서비스
     * @return void 반환값 없음
     */
    public function handle(BoardCopyService $service): void
    {
        $service->run($this->copyJobId);
    }

    /**
     * 작업이 끝내 실패했을 때(시간 초과 등) 작업 행을 실패로 닫고 복사본을 지웁니다.
     *
     * @param  Throwable|null  $exception  실패 원인
     * @return void 반환값 없음
     */
    public function failed(?Throwable $exception): void
    {
        // 재예약으로 생긴 시도 횟수 초과는 첫 실행이 아직 도는 중이다 — 끝나면 스스로 닫는다
        if ($exception instanceof MaxAttemptsExceededException && ! $exception instanceof TimeoutExceededException) {
            return;
        }

        app(BoardCopyService::class)->markFailed($this->copyJobId, BoardCopyJob::ERROR_COPY, $exception?->getMessage());
    }
}
