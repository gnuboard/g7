<?php

namespace Modules\Sirsoft\Board\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardCopyJobRepositoryInterface;

/**
 * 게시판 글 포함 복사 작업 저장소
 *
 * @since 1.3.4
 */
class BoardCopyJobRepository implements BoardCopyJobRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function create(array $attributes): BoardCopyJob
    {
        return BoardCopyJob::query()->create($attributes);
    }

    /**
     * {@inheritDoc}
     */
    public function find(int $id): ?BoardCopyJob
    {
        return BoardCopyJob::query()->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function update(BoardCopyJob $job, array $attributes): BoardCopyJob
    {
        $job->fill($attributes)->save();

        return $job;
    }

    /**
     * {@inheritDoc}
     */
    public function transitionActive(BoardCopyJob $job, array $attributes): bool
    {
        return DB::transaction(function () use ($job, $attributes): bool {
            $current = BoardCopyJob::query()->lockForUpdate()->find($job->id);

            if ($current === null || ! $current->isActive()) {
                return false;
            }

            $current->fill($attributes)->save();
            $job->setRawAttributes($current->getAttributes(), true);

            return true;
        });
    }

    /**
     * {@inheritDoc}
     */
    public function activeAndRecentFailed(int $failedWithinHours = 72): Collection
    {
        return BoardCopyJob::query()
            ->where(function ($q) use ($failedWithinHours) {
                $q->whereIn('status', [BoardCopyJob::STATUS_QUEUED, BoardCopyJob::STATUS_RUNNING])
                    ->orWhere(fn ($failed) => $failed->where('status', BoardCopyJob::STATUS_FAILED)
                        ->whereNull('dismissed_at')
                        ->where('finished_at', '>=', now()->subHours($failedWithinHours)));
            })
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->toBase();
    }

    /**
     * {@inheritDoc}
     */
    public function findActiveByTarget(int $targetBoardId): ?BoardCopyJob
    {
        return BoardCopyJob::query()
            ->where('target_board_id', $targetBoardId)
            ->whereIn('status', [BoardCopyJob::STATUS_QUEUED, BoardCopyJob::STATUS_RUNNING])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function activeTargetIds(): array
    {
        return BoardCopyJob::query()
            ->whereNotNull('target_board_id')
            ->whereIn('status', [BoardCopyJob::STATUS_QUEUED, BoardCopyJob::STATUS_RUNNING])
            ->pluck('target_board_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function lastHeartbeatAt(): ?Carbon
    {
        return BoardCopyJob::query()
            ->whereNotNull('heartbeat_at')
            ->orderByDesc('heartbeat_at')
            ->first(['id', 'heartbeat_at'])
            ?->heartbeat_at;
    }
}
