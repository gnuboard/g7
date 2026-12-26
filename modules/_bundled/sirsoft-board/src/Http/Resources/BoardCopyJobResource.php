<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Models\BoardCopyJob;

/**
 * 게시판 글 포함 복사 작업 응답 (관리자 게시판 목록의 「복사 중 n/N」 배지·실패 띠, 1.3.3)
 *
 * @mixin BoardCopyJob
 */
class BoardCopyJobResource extends BaseApiResource
{
    /**
     * 응답 배열로 변환합니다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 응답
     */
    public function toArray(Request $request): array
    {
        $total = (int) $this->total_roots;
        // 복사 중에 되살린 글까지 세면 시작 때 센 수를 넘을 수 있다 — 진행 수는 전체를 넘지 않게 보인다
        $processed = min((int) $this->processed_roots, $total);

        return [
            'id' => (int) $this->id,
            'status' => (string) $this->status,
            'is_active' => $this->resource->isActive(),
            'source_board_id' => $this->source_board_id,
            'source_board_name' => $this->resource->localizedSourceName(),
            'target_board_id' => $this->target_board_id,
            'target_board_slug' => (string) $this->target_board_slug,
            'target_board_name' => $this->resource->localizedTargetName(),
            'total_roots' => $total,
            'processed_roots' => $processed,
            'percent' => $total > 0 ? (int) floor($processed * 100 / $total) : ($this->resource->isActive() ? 0 : 100),
            'counts' => $this->counts ?? [],
            'error_code' => $this->error_code,
            // 실패했는데 복사본을 지우지 못했다 — 띠가 「지웠습니다」 대신 직접 삭제하라고 안내한다
            'target_left_behind' => $this->resource->isTargetLeftBehind(),
            'started_at' => $this->formatDateTimeStringForUser($this->started_at),
            'finished_at' => $this->formatDateTimeStringForUser($this->finished_at),
        ];
    }
}
