<?php

namespace Modules\Sirsoft\Board\Services;

use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Modules\Sirsoft\Board\Jobs\CopyBoardPostsJob;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardCopyJobRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\CommentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시판 글 포함 복사 서비스 (1.3.3, 계획 C·D7·D8·S14~S18·S23)
 *
 * 「설정과 글 데이터」 복사의 시작·진행·마무리·실패 정리를 맡는다. 글 하나하나의 복사 규칙은 글 복사와 같은
 * {@see PostRelocationService::copyForBoardClone}(게시판 복제 모드)이고, 이 서비스는 원글을 청크로 나눠 넘기고 진행을
 * 작업 행에 남긴다. 「설정만」 복사도 끝에 같은 게시판 단위 훅(`sirsoft-board.board.after_copy`)을 낸다(S23).
 */
class BoardCopyService
{
    /** 한 번에 넘기는 원글 수 (S14) */
    public const CHUNK_SIZE = 50;

    /** 진행이 이만큼(분) 멈추면 실패로 정리한다 (S18) */
    public const STALL_MINUTES = 30;

    /** 복사 범위 — 설정만 */
    public const MODE_SETTINGS = 'settings';

    /** 복사 범위 — 설정과 글 데이터 */
    public const MODE_WITH_POSTS = 'with_posts';

    /**
     * @param  BoardCopyJobRepositoryInterface  $jobs  복사 작업 저장소
     * @param  BoardRepositoryInterface  $boards  게시판 저장소
     * @param  PostRepositoryInterface  $posts  글 저장소
     * @param  CommentRepositoryInterface  $comments  댓글 저장소
     * @param  AttachmentRepositoryInterface  $attachments  첨부 저장소
     */
    public function __construct(
        private readonly BoardCopyJobRepositoryInterface $jobs,
        private readonly BoardRepositoryInterface $boards,
        private readonly PostRepositoryInterface $posts,
        private readonly CommentRepositoryInterface $comments,
        private readonly AttachmentRepositoryInterface $attachments,
    ) {}

    /**
     * 현재 관리자가 이 게시판을 「설정과 글 데이터」로 복사할 수 있는지 판정합니다 (S15·D23).
     *
     * 게시판 만들기 권한 + 원본 게시판 조회 범위 + 원본의 관리자 글 조회 권한을 **전체 범위**로 가져야 한다.
     *
     * @param  Board  $source  원본 게시판
     * @return bool 복사할 수 있으면 true
     */
    public function canCopyWithPosts(Board $source): bool
    {
        if (! PermissionHelper::check('sirsoft-board.boards.create') || ! $this->canViewSource($source)) {
            return false;
        }

        $readKey = "sirsoft-board.{$source->slug}.admin.posts.read";

        return PermissionHelper::check($readKey) && PermissionHelper::getEffectiveScope($readKey) === null;
    }

    /**
     * 원본 게시판을 볼 수 있는지 판정합니다 — 게시판 조회 권한을 가지고, 그 범위 안이어야 한다 (S15).
     *
     * 범위 검사(`checkScopeAccess`)는 권한이 아예 없는 사람도 통과시키므로 보유를 먼저 본다.
     *
     * @param  Board  $source  원본 게시판
     * @return bool 볼 수 있으면 true
     */
    public function canViewSource(Board $source): bool
    {
        return PermissionHelper::check('sirsoft-board.boards.read')
            && PermissionHelper::checkScopeAccess($source, 'sirsoft-board.boards.read');
    }

    /**
     * 원본 글이 실제로 쓰는 분류를 반환합니다 — 폼의 분류 목록에 없는 것은 복사본에서 「분류 없음」이 되므로 저장 전에 알린다.
     *
     * @param  Board  $source  원본 게시판
     * @return array<int, string> 분류 이름
     */
    public function usedCategories(Board $source): array
    {
        return $this->posts->usedCategories((int) $source->id);
    }

    /**
     * 복사 확인 창에 보일 원본의 규모를 반환합니다 (휴지통 글 제외).
     *
     * @param  Board  $source  원본 게시판
     * @return array{posts: int, roots: int, comments: int, attachments: int, attachments_size: int, attachments_size_formatted: string, queue_sync: bool, can_copy_with_posts: bool} 규모
     */
    public function summary(Board $source): array
    {
        $posts = $this->posts->copySummary((int) $source->id);
        $files = $this->attachments->liveSummaryByBoardId((int) $source->id);

        return [
            'posts' => $posts['posts'],
            'roots' => $posts['roots'],
            'comments' => $this->comments->countLiveByBoardId((int) $source->id),
            'attachments' => $files['count'],
            'attachments_size' => $files['size'],
            'attachments_size_formatted' => Number::fileSize($files['size'], 1),
            'queue_sync' => self::queueIsSync(),
            'can_copy_with_posts' => $this->canCopyWithPosts($source),
        ];
    }

    /**
     * 게시판 번호로 복사 확인 창의 규모를 반환합니다 — 원본 조회 범위를 먼저 봅니다 (S15).
     *
     * @param  int  $boardId  원본 게시판 ID
     * @return array<string, mixed> 규모 ({@see summary})
     *
     * @throws ModelNotFoundException 게시판이 없을 때
     * @throws AccessDeniedHttpException 원본 조회 범위 밖일 때
     */
    public function summaryFor(int $boardId): array
    {
        $source = $this->boards->find($boardId);
        if ($source === null) {
            throw new ModelNotFoundException;
        }

        if (! $this->canViewSource($source)) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        return $this->summary($source);
    }

    /**
     * 큐 드라이버가 sync(작업자 없이 요청 안에서 실행)인지 반환합니다 (S18).
     *
     * @return bool sync 면 true
     */
    public static function queueIsSync(): bool
    {
        $connection = (string) config('queue.default');

        return (string) config("queue.connections.{$connection}.driver", $connection) === 'sync';
    }

    /**
     * 「설정만」 복사를 마무리합니다 — 게시판 단위 훅과 활동 로그 한 줄(S23).
     *
     * @param  Board  $source  원본 게시판
     * @param  Board  $target  복사본 게시판
     * @return void 반환값 없음
     */
    public function finishSettingsCopy(Board $source, Board $target): void
    {
        HookManager::doActionIsolated('sirsoft-board.board.after_copy', [$source, $target, self::MODE_SETTINGS, [], Auth::id()]);
    }

    /**
     * 글 포함 복사를 시작합니다 — 작업 행을 만들고 큐 작업을 넣습니다.
     *
     * 복사본은 이미 비활성으로 만들어져 있어야 한다(S17). 복사 대상은 지금 원본의 최대 글 ID 까지다(D8).
     * sync 드라이버면 이 호출 안에서 끝까지 돈다(S18).
     *
     * @param  Board  $source  원본 게시판
     * @param  Board  $target  복사본 게시판 (비활성)
     * @param  bool  $targetIsActive  끝나면 둘 활성 상태 (폼 값)
     * @return BoardCopyJob 작업
     */
    public function start(Board $source, Board $target, bool $targetIsActive): BoardCopyJob
    {
        $summary = $this->posts->copySummary((int) $source->id);

        $job = $this->jobs->create([
            'source_board_id' => (int) $source->id,
            'source_board_slug' => (string) $source->slug,
            'source_board_name' => $this->nameArray($source),
            'target_board_id' => (int) $target->id,
            'target_board_slug' => (string) $target->slug,
            'target_board_name' => $this->nameArray($target),
            'status' => BoardCopyJob::STATUS_QUEUED,
            'total_roots' => $summary['roots'],
            'processed_roots' => 0,
            'snapshot_max_post_id' => $summary['max_post_id'],
            'last_root_id' => 0,
            'target_is_active' => $targetIsActive,
            'counts' => ['posts' => 0, 'comments' => 0, 'attachments' => 0, 'skipped' => 0],
            'started_by' => Auth::id(),
        ]);

        try {
            CopyBoardPostsJob::dispatch((int) $job->id, (int) $target->id);
        } catch (\Throwable $e) {
            // 큐에 넣지 못하면 아무도 이 작업을 돌리지 않는다 — 꺼진 복사본을 30분 정리까지 두지 않고 바로 실패로 닫는다
            Log::error('게시판 글 포함 복사 작업을 큐에 넣지 못함 — 복사본을 지운다', [
                'copy_job_id' => $job->id,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            $this->fail($job, BoardCopyJob::ERROR_QUEUE, $e->getMessage());
        }

        return $this->jobs->find((int) $job->id) ?? $job;
    }

    /**
     * 작업을 끝까지 진행합니다 (큐 작업 본문).
     *
     * 원글을 오름차순 청크로 읽어 복사하고, 청크마다 진행·이어 하기 기준을 저장한다. 원본이 지워지면 실패(source_deleted),
     * 복사본이 지워지면 취소다. 예외는 실패(copy_error)로 정리하고 복사본을 지운다(D8).
     *
     * @param  int  $jobId  작업 ID
     * @return void 반환값 없음
     */
    public function run(int $jobId): void
    {
        $job = $this->jobs->find($jobId);

        if ($job === null || ! $job->isActive()) {
            return;
        }

        // 그 사이 다른 요청이 멈춤으로 정리했으면 되살리지 않는다
        if (! $this->jobs->transitionActive($job, [
            'status' => BoardCopyJob::STATUS_RUNNING,
            'started_at' => $job->started_at ?? now(),
            'heartbeat_at' => now(),
        ])) {
            return;
        }

        try {
            while (true) {
                $source = $this->boards->find((int) $job->source_board_id);
                if ($source === null) {
                    $this->fail($job, BoardCopyJob::ERROR_SOURCE_DELETED, 'source board deleted');

                    return;
                }

                $target = $job->target_board_id !== null ? $this->boards->find((int) $job->target_board_id) : null;
                if ($target === null) {
                    $this->cancel($job);

                    return;
                }

                $rootIds = $this->posts->rootIdsForCopy((int) $source->id, (int) $job->last_root_id, (int) $job->snapshot_max_post_id, self::CHUNK_SIZE);
                if ($rootIds === []) {
                    break;
                }

                $chunk = app(PostRelocationService::class)->copyForBoardClone($source, $target, $rootIds, (int) $job->snapshot_max_post_id);
                $counts = $job->counts ?? [];
                foreach (['posts', 'comments', 'attachments', 'skipped'] as $key) {
                    $counts[$key] = (int) ($counts[$key] ?? 0) + (int) ($chunk[$key] ?? 0);
                }

                $job = $this->jobs->update($job, [
                    'processed_roots' => (int) $job->processed_roots + count($rootIds),
                    'last_root_id' => max($rootIds),
                    'counts' => $counts,
                    'heartbeat_at' => now(),
                ]);

                // 다른 요청이 그 사이 정리(멈춤 판정·취소)했으면 그만둔다
                $fresh = $this->jobs->find((int) $job->id);
                if ($fresh === null || $fresh->status !== BoardCopyJob::STATUS_RUNNING) {
                    return;
                }
            }

            $this->complete($job, $source, $target);
        } catch (\Throwable $e) {
            // 묶음을 복사하는 도중 게시판이 지워지면 파일 복사 오류로 먼저 터진다 — 진짜 사유로 닫는다
            if ($job->target_board_id !== null && $this->boards->find((int) $job->target_board_id) === null) {
                $this->cancel($job);

                return;
            }
            if ($this->boards->find((int) $job->source_board_id) === null) {
                $this->fail($job, BoardCopyJob::ERROR_SOURCE_DELETED, $e->getMessage());

                return;
            }

            Log::error('게시판 글 포함 복사 실패 — 복사본을 지운다', [
                'copy_job_id' => $job->id,
                'source_board_id' => $job->source_board_id,
                'target_board_id' => $job->target_board_id,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            $this->fail($job, BoardCopyJob::ERROR_COPY, $e->getMessage());
        }
    }

    /**
     * 작업을 실패로 닫고 복사본 게시판을 지웁니다 (큐 작업 `failed()` 와 멈춤 정리도 쓴다).
     *
     * @param  int  $jobId  작업 ID
     * @param  string  $errorCode  사유 코드
     * @param  string|null  $message  상세
     * @return void 반환값 없음
     */
    public function markFailed(int $jobId, string $errorCode, ?string $message = null): void
    {
        $job = $this->jobs->find($jobId);

        if ($job !== null && $job->isActive()) {
            $this->fail($job, $errorCode, $message);
        }
    }

    /**
     * 진행 중 작업과 닫지 않은 최근 실패 작업을 반환합니다 — 30분 넘게 멈춘 작업은 먼저 실패로 정리합니다(S18).
     *
     * 차례를 기다리는 작업(queued)은 자기 진행 기록이 없으므로, 앞에서 도는 다른 복사가 진행하고 있으면 기다린 시간을 멈춤으로 세지 않는다.
     * 큐 작업자가 꺼져 아무 복사도 진행하지 않으면 그대로 30분 뒤 정리된다.
     *
     * @return Collection<int, BoardCopyJob> 작업 목록
     */
    public function activeJobs(): Collection
    {
        $lastProgress = $this->jobs->lastHeartbeatAt();

        foreach ($this->jobs->activeAndRecentFailed() as $job) {
            if ($job->status !== BoardCopyJob::STATUS_RUNNING && $job->status !== BoardCopyJob::STATUS_QUEUED) {
                continue;
            }

            $last = $job->heartbeat_at ?? $job->started_at ?? $job->created_at;
            if ($job->status === BoardCopyJob::STATUS_QUEUED && $last !== null && $lastProgress !== null && $lastProgress->gt($last)) {
                $last = $lastProgress;
            }
            if ($last !== null && $last->lt(now()->subMinutes(self::STALL_MINUTES))) {
                $this->fail($job, BoardCopyJob::ERROR_STALLED, 'no progress for '.self::STALL_MINUTES.' minutes');
            }
        }

        return $this->jobs->activeAndRecentFailed()
            ->filter(fn (BoardCopyJob $job): bool => $this->isVisibleToActor($job))
            ->values();
    }

    /**
     * 현재 관리자가 이 작업을 볼 수 있는지 판정합니다 — 본인이 시작했거나, 원본(없으면 복사본) 게시판을 게시판 조회 범위로 볼 수 있어야 한다.
     *
     * 「본인만」·「소유역할」 범위의 위임 관리자에게 범위 밖 게시판의 이름·진척이 실리지 않게 한다(게시판 목록과 같은 범위).
     *
     * @param  BoardCopyJob  $job  복사 작업
     * @return bool 볼 수 있으면 true
     */
    private function isVisibleToActor(BoardCopyJob $job): bool
    {
        if ($job->started_by !== null && (int) $job->started_by === (int) Auth::id()) {
            return true;
        }

        $board = $this->boards->find((int) $job->source_board_id)
            ?? ($job->target_board_id !== null ? $this->boards->find((int) $job->target_board_id) : null);

        return $board !== null && PermissionHelper::checkScopeAccess($board, 'sirsoft-board.boards.read');
    }

    /**
     * 실패 띠를 닫습니다.
     *
     * @param  int  $jobId  작업 ID
     * @return bool 닫았으면 true (없거나 실패 작업이 아니면 false)
     */
    public function dismiss(int $jobId): bool
    {
        $job = $this->jobs->find($jobId);

        if ($job === null || $job->status !== BoardCopyJob::STATUS_FAILED || ! $this->isVisibleToActor($job)) {
            return false;
        }

        $this->jobs->update($job, ['dismissed_at' => now()]);

        return true;
    }

    /**
     * 그 게시판이 지금 글 포함 복사의 복사본으로 채워지는 중인지 반환합니다 (카드 메뉴 잠금).
     *
     * @param  int  $boardId  게시판 ID
     * @return BoardCopyJob|null 진행 중 작업
     */
    public function activeJobForTarget(int $boardId): ?BoardCopyJob
    {
        return $this->jobs->findActiveByTarget($boardId);
    }

    /**
     * 주어진 게시판 중 지금 글 포함 복사로 채워지는 중인 것을 반환합니다 (일괄 동작이 건너뛸 대상).
     *
     * @param  array<int, int>  $boardIds  게시판 ID
     * @return array<int, int> 복사 중인 게시판 ID
     */
    public function copyingTargetIds(array $boardIds): array
    {
        return $boardIds === [] ? [] : array_values(array_intersect($boardIds, $this->jobs->activeTargetIds()));
    }

    /**
     * 작업을 마무리합니다 — 활성 상태를 폼 값으로, 캐시·사이트맵·훅·활동 로그(S16).
     *
     * @param  BoardCopyJob  $job  작업
     * @param  Board  $source  원본 게시판
     * @param  Board  $target  복사본 게시판
     * @return void 반환값 없음
     */
    private function complete(BoardCopyJob $job, Board $source, Board $target): void
    {
        // 복사본을 켜는 것과 작업을 「완료」로 닫는 것을 한 트랜잭션으로 묶는다 — 둘 사이에 작업자가 끊기면 이미 공개된
        // 복사본이 진행 중으로 남아 30분 뒤 멈춤 정리가 글과 함께 지운다. 이미 정리된 작업이면 복사본을 켜지 않는다
        $completed = DB::transaction(function () use ($job, $target): bool {
            if (! $this->jobs->transitionActive($job, [
                'status' => BoardCopyJob::STATUS_COMPLETED,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ])) {
                return false;
            }

            app(BoardService::class)->finishCopiedBoard($target, (bool) $job->target_is_active);

            return true;
        });

        if (! $completed) {
            return;
        }

        $target = $this->boards->find((int) $target->id) ?? $target;

        // 다섯째 인자는 복사를 시작한 관리자 — 큐 작업에는 로그인 회원이 없어 활동 로그가 이 값으로 행위자를 남긴다
        HookManager::doActionIsolated('sirsoft-board.board.after_copy', [$source, $target, self::MODE_WITH_POSTS, $job->counts ?? [], $job->started_by]);
    }

    /**
     * 복사본 게시판이 지워진 작업을 취소로 닫습니다 (실패 띠·실패 로그 없음).
     *
     * @param  BoardCopyJob  $job  작업
     * @return void 반환값 없음
     */
    private function cancel(BoardCopyJob $job): void
    {
        $this->jobs->transitionActive($job, ['status' => BoardCopyJob::STATUS_CANCELLED, 'finished_at' => now()]);
    }

    /**
     * 작업을 실패로 닫고 복사본 게시판과 파일을 지웁니다 (D8·S17).
     *
     * 이미 닫힌 작업이면 아무것도 하지 않는다 — 멈춤으로 정리된 뒤 살아 있던 작업자가 늦게 던진 오류가 먼저 적은 사유를 덮지 않는다.
     * 복사본을 지우지 못하면 `target_board_id` 를 되살려 화면이 「지웠습니다」 대신 직접 삭제하라고 안내하게 한다.
     *
     * @param  BoardCopyJob  $job  작업
     * @param  string  $errorCode  사유 코드
     * @param  string|null  $message  상세
     * @return void 반환값 없음
     */
    private function fail(BoardCopyJob $job, string $errorCode, ?string $message): void
    {
        $targetId = $job->target_board_id;

        if (! $this->jobs->transitionActive($job, [
            'status' => BoardCopyJob::STATUS_FAILED,
            'error_code' => $errorCode,
            'error_message' => $message !== null ? mb_substr($message, 0, 1000) : null,
            'finished_at' => now(),
            'target_board_id' => null,
        ])) {
            return;
        }

        if ($targetId !== null && $this->boards->find((int) $targetId) !== null) {
            try {
                app(BoardService::class)->deleteCopiedBoard((int) $targetId);
            } catch (\Throwable $e) {
                Log::error('게시판 글 포함 복사 실패 정리 — 복사본 삭제 실패', [
                    'copy_job_id' => $job->id,
                    'target_board_id' => $targetId,
                    'error' => $e->getMessage(),
                ]);
                $this->jobs->update($job, ['target_board_id' => $targetId]);
            }
        }

        HookManager::doActionIsolated('sirsoft-board.board.copy_failed', [$job]);
    }

    /**
     * 게시판 이름을 다국어 배열로 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return array<string, string> 다국어 이름
     */
    private function nameArray(Board $board): array
    {
        $name = $board->getAttributes()['name'] ?? $board->name;
        if (is_string($name)) {
            $decoded = json_decode($name, true);

            return is_array($decoded) ? $decoded : [app()->getLocale() => $name];
        }

        return is_array($name) ? $name : [];
    }
}
