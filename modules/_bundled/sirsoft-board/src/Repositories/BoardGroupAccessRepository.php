<?php

namespace Modules\Sirsoft\Board\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\BoardGroupAccess;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupAccessRepositoryInterface;

/**
 * 게시판 그룹 접근 명단 저장소
 */
class BoardGroupAccessRepository implements BoardGroupAccessRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function subjectsForGroups(array $groupIds): array
    {
        $groupIds = array_values(array_unique(array_map('intval', $groupIds)));
        $result = [];
        foreach ($groupIds as $id) {
            $result[$id] = ['user' => [], 'role' => []];
        }

        if ($groupIds === []) {
            return $result;
        }

        BoardGroupAccess::query()
            ->whereIn('board_group_id', $groupIds)
            ->get(['board_group_id', 'subject_type', 'subject_id'])
            ->each(function (BoardGroupAccess $row) use (&$result): void {
                $type = $row->subject_type === BoardGroupAccess::SUBJECT_ROLE ? 'role' : 'user';
                $result[(int) $row->board_group_id][$type][] = (int) $row->subject_id;
            });

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function replace(int $groupId, array $userIds, array $roleIds, ?int $actorId): void
    {
        BoardGroupAccess::where('board_group_id', $groupId)->delete();

        $now = now();
        $rows = [];
        foreach (array_values(array_unique(array_map('intval', $userIds))) as $id) {
            $rows[] = ['board_group_id' => $groupId, 'subject_type' => BoardGroupAccess::SUBJECT_USER, 'subject_id' => $id, 'created_by' => $actorId, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_values(array_unique(array_map('intval', $roleIds))) as $id) {
            $rows[] = ['board_group_id' => $groupId, 'subject_type' => BoardGroupAccess::SUBJECT_ROLE, 'subject_id' => $id, 'created_by' => $actorId, 'created_at' => $now, 'updated_at' => $now];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table((new BoardGroupAccess)->getTable())->insert($chunk);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByGroup(int $groupId): int
    {
        return BoardGroupAccess::where('board_group_id', $groupId)->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteBySubject(string $subjectType, int $subjectId): array
    {
        $query = BoardGroupAccess::where('subject_type', $subjectType)->where('subject_id', $subjectId);
        $groupIds = (clone $query)->pluck('board_group_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $query->delete();

        return $groupIds;
    }

    /**
     * {@inheritDoc}
     */
    public function countsForGroups(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        return BoardGroupAccess::query()
            ->whereIn('board_group_id', $groupIds)
            ->selectRaw('board_group_id, COUNT(*) as c')
            ->groupBy('board_group_id')
            ->pluck('c', 'board_group_id')
            ->map(fn ($c) => (int) $c)
            ->all();
    }
}
