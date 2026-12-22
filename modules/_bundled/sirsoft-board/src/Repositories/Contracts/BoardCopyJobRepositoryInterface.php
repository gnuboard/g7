<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Board\Models\BoardCopyJob;

/**
 * 게시판 글 포함 복사 작업 저장소 인터페이스
 *
 * @since 1.3.4
 */
interface BoardCopyJobRepositoryInterface
{
    /**
     * 작업 행을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  속성
     * @return BoardCopyJob 만든 작업
     */
    public function create(array $attributes): BoardCopyJob;

    /**
     * ID 로 작업을 찾습니다.
     *
     * @param  int  $id  작업 ID
     * @return BoardCopyJob|null 작업
     */
    public function find(int $id): ?BoardCopyJob;

    /**
     * 작업 행을 고칩니다.
     *
     * @param  BoardCopyJob  $job  작업
     * @param  array<string, mixed>  $attributes  고칠 속성
     * @return BoardCopyJob 고친 작업
     */
    public function update(BoardCopyJob $job, array $attributes): BoardCopyJob;

    /**
     * 아직 진행 중(대기·진행)인 작업만 고칩니다 — 행을 잠그고 지금 상태를 다시 읽어, 먼저 닫은 쪽의 결과를 덮지 않습니다.
     *
     * @param  BoardCopyJob  $job  작업 (고치면 최신 값으로 맞춘다)
     * @param  array<string, mixed>  $attributes  고칠 속성
     * @return bool 고쳤으면 true, 이미 닫혔거나 없으면 false
     */
    public function transitionActive(BoardCopyJob $job, array $attributes): bool;

    /**
     * 진행 중(대기·진행) 작업과, 닫지 않은 최근 실패 작업을 반환합니다 (관리자 게시판 목록 배지·실패 띠용).
     *
     * @param  int  $failedWithinHours  실패 작업을 몇 시간 안의 것까지 실을지
     * @return Collection<int, BoardCopyJob> 작업 목록 (최신순)
     */
    public function activeAndRecentFailed(int $failedWithinHours = 72): Collection;

    /**
     * 그 복사본 게시판의 진행 중 작업을 찾습니다.
     *
     * @param  int  $targetBoardId  복사본 게시판 ID
     * @return BoardCopyJob|null 작업
     */
    public function findActiveByTarget(int $targetBoardId): ?BoardCopyJob;

    /**
     * 진행 중 작업의 복사본 게시판 ID 를 모두 반환합니다.
     *
     * @return array<int, int> 복사본 게시판 ID
     */
    public function activeTargetIds(): array;

    /**
     * 모든 복사 작업을 통틀어 마지막 진행 기록 시각을 반환합니다.
     *
     * @return Carbon|null 시각 (기록이 없으면 null)
     */
    public function lastHeartbeatAt(): ?Carbon;
}
