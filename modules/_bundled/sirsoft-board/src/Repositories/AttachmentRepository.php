<?php

namespace Modules\Sirsoft\Board\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\TriggerType;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;

/**
 * 게시판 첨부파일 Repository 구현체
 */
class AttachmentRepository implements AttachmentRepositoryInterface
{
    /**
     * ID로 첨부파일 조회
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  첨부파일 ID
     * @return Attachment|null 첨부파일 또는 null
     */
    public function findById(string $slug, int $id): ?Attachment
    {
        $board = Board::where('slug', $slug)->first();

        return Attachment::query()
            ->where('board_id', $board?->id)
            ->where('id', $id)
            ->first();
    }

    /**
     * 이 게시판에 올렸지만 아직 글에 이어지지 않은 임시 첨부를 ID 로 조회
     *
     * 임시 첨부는 board_id=0 으로 저장되고 경로가 `{slug}/temp/{temp_key}/…` 이다. 경로 앞부분으로
     * 게시판을 가려 다른 게시판 주소로는 찾지 못하게 한다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  첨부파일 ID
     * @return Attachment|null 임시 첨부 또는 null
     */
    public function findTempById(string $slug, int $id): ?Attachment
    {
        return Attachment::query()
            ->where('id', $id)
            ->where(fn ($query) => $this->whereBoardTemp($query, $slug))
            ->first();
    }

    /**
     * 조회를 이 게시판의 임시 첨부(board_id=0, 글 미연결, `{slug}/temp/` 경로)로 좁힙니다.
     *
     * @param  Builder<Attachment>  $query  첨부 쿼리
     * @param  string  $slug  게시판 슬러그
     * @return void 반환값 없음
     */
    private function whereBoardTemp($query, string $slug): void
    {
        $query->where('board_id', 0)
            ->whereNull('post_id')
            ->where('path', 'like', addcslashes($slug, '\%_').'/temp/%');
    }

    /**
     * 조회를 이 게시판 첨부 또는 이 게시판의 임시 첨부로 좁힙니다(삭제·순서 변경 대상).
     *
     * @param  Builder<Attachment>  $query  첨부 쿼리
     * @param  string  $slug  게시판 슬러그
     * @param  int|null  $boardId  게시판 ID
     * @return void 반환값 없음
     */
    private function whereBoardOrBoardTemp($query, string $slug, ?int $boardId): void
    {
        $query->where(function ($scope) use ($slug, $boardId) {
            $scope->where('board_id', $boardId)
                ->orWhere(fn ($temp) => $this->whereBoardTemp($temp, $slug));
        });
    }

    /**
     * 해시로 첨부파일 조회
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $hash  첨부파일 해시
     * @return Attachment|null 첨부파일 또는 null
     */
    public function findByHash(string $slug, string $hash): ?Attachment
    {
        $board = Board::where('slug', $slug)->first();

        return Attachment::query()
            ->where('board_id', $board?->id)
            ->where('hash', $hash)
            ->first();
    }

    /**
     * 첨부파일이 속한 게시글을 게시판 스코프로 조회합니다(비밀 게이팅용).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return Post|null 게시글 모델 또는 null
     */
    public function findPostForGate(string $slug, int $postId): ?Post
    {
        $board = Board::where('slug', $slug)->first();

        if (! $board) {
            return null;
        }

        return Post::withTrashed()
            ->where('board_id', $board->id)
            ->where('id', $postId)
            ->first(['id', 'board_id', 'parent_id', 'user_id', 'is_secret', 'status', 'deleted_at']);
    }

    /**
     * 여러 ID로 첨부파일 조회 (order 정렬)
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int>  $ids  첨부파일 ID 배열
     * @return Collection<int, Attachment>
     */
    public function findByIds(string $slug, array $ids): Collection
    {
        if (empty($ids)) {
            // `collect()` 는 Support 라 선언과 어긋난다 — 빈 결과도 모델 컬렉션이어야 한다.
            return new Collection;
        }

        $board = Board::where('slug', $slug)->first();

        return Attachment::query()
            ->where('board_id', $board?->id)
            ->whereIn('id', $ids)
            ->orderBy('order')
            ->get();
    }

    /**
     * 게시글별 첨부파일 조회
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string|null  $collection  컬렉션 필터 (null이면 전체)
     * @return Collection<int, Attachment>
     */
    public function getByPost(string $slug, int $postId, ?string $collection = null): Collection
    {
        $board = Board::where('slug', $slug)->first();

        $query = Attachment::query()
            ->where('board_id', $board?->id)
            ->where('post_id', $postId)
            ->orderBy('order');

        if ($collection !== null) {
            $query->where('collection', $collection);
        } else {
            // 전체 조회는 첨부 목록이다 — 본문 미디어(예약 컬렉션)는 본문의 일부라 넣지 않는다
            $query->whereNotIn('collection', Attachment::RESERVED_COLLECTIONS);
        }

        return $query->get();
    }

    /**
     * 첨부파일 생성
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<string, mixed>  $data  생성 데이터
     * @return Attachment 생성된 첨부파일
     */
    public function create(string $slug, array $data): Attachment
    {
        return Attachment::create($data);
    }

    /**
     * 첨부파일 업데이트
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  첨부파일 ID
     * @param  array<string, mixed>  $data  업데이트 데이터
     * @return Attachment 업데이트된 첨부파일
     */
    public function update(string $slug, int $id, array $data): Attachment
    {
        $board = Board::where('slug', $slug)->first();

        $attachment = Attachment::query()
            ->where('board_id', $board?->id)
            ->where('id', $id)
            ->firstOrFail();

        $attachment->update($data);

        return $attachment->fresh();
    }

    /**
     * {@inheritDoc}
     */
    public function incrementDownload(int $id): int
    {
        // 다운로드 집계가 첨부 행의 수정 시각을 바꾸지 않게 toBase() 로 올린다
        Attachment::query()->where('id', $id)->toBase()->increment('download_count');

        return (int) Attachment::query()->where('id', $id)->value('download_count');
    }

    /**
     * {@inheritDoc}
     */
    public function updateDescriptionsForPost(int $postId, array $descriptions): int
    {
        if ($descriptions === []) {
            return 0;
        }

        $ids = array_values(array_filter(array_map('intval', array_keys($descriptions)), fn (int $id) => $id > 0));
        if ($ids === []) {
            return 0;
        }

        $rows = Attachment::query()
            ->where('post_id', $postId)
            ->whereIn('id', $ids)
            ->whereNotIn('collection', Attachment::RESERVED_COLLECTIONS)
            ->get();

        $changed = 0;
        foreach ($rows as $row) {
            $value = $descriptions[$row->id] ?? $descriptions[(string) $row->id] ?? null;
            $value = is_string($value) ? trim($value) : null;
            $value = ($value === '' || $value === null) ? null : $value;

            if ($row->description !== $value) {
                $row->description = $value;
                $row->save();
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * 첨부파일 삭제
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  첨부파일 ID
     * @return bool 삭제 성공 여부
     */
    public function delete(string $slug, int $id): bool
    {
        $board = Board::where('slug', $slug)->first();

        // 글에 이어지지 않은 임시 첨부(board_id=0)도 대상이다 — 저장이 실패한 글쓰기 화면에서 지울 수 있어야 한다
        $attachment = Attachment::query()
            ->where(fn ($query) => $this->whereBoardOrBoardTemp($query, $slug, $board?->id))
            ->where('id', $id)
            ->firstOrFail();

        return $attachment->delete();
    }

    /**
     * 첨부파일 순서 재정렬
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int, int>  $orders  첨부파일 ID => order 매핑
     * @return bool 성공 여부
     */
    public function reorder(string $slug, array $orders): bool
    {
        $board = Board::where('slug', $slug)->first();

        DB::beginTransaction();
        try {
            foreach ($orders as $id => $order) {
                // 임시 첨부(board_id=0)의 순서도 바꾼다 — 글에 이을 때 이 순서를 따른다
                Attachment::query()
                    ->where(fn ($query) => $this->whereBoardOrBoardTemp($query, $slug, $board?->id))
                    ->where('id', $id)
                    ->update(['order' => $order]);
            }
            DB::commit();

            return true;
        } catch (\Exception $e) {
            DB::rollBack();

            return false;
        }
    }

    /**
     * 현재 컬렉션의 최대 order 조회
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string  $collection  컬렉션명
     * @return int 최대 order 값
     */
    public function getMaxOrder(string $slug, int $postId, string $collection): int
    {
        $board = Board::where('slug', $slug)->first();

        $maxOrder = Attachment::query()
            ->where('board_id', $board?->id)
            ->where('post_id', $postId)
            ->where('collection', $collection)
            ->max('order');

        return $maxOrder ?? 0;
    }

    /**
     * 임시 업로드의 최대 order 조회
     *
     * 임시 업로드 레코드는 board_id=0으로 저장됩니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string|null  $tempKey  임시 업로드 키
     * @param  string  $collection  컬렉션명
     * @return int 최대 order 값
     */
    public function getMaxOrderByTempKey(string $slug, ?string $tempKey, string $collection): int
    {
        if (! $tempKey) {
            return 0;
        }

        // 임시 업로드 레코드: board_id=0
        $maxOrder = Attachment::query()
            ->where('board_id', 0)
            ->whereNull('post_id')
            ->where('temp_key', $tempKey)
            ->where('collection', $collection)
            ->max('order');

        return $maxOrder ?? 0;
    }

    /**
     * 임시 업로드 키로 첨부파일 조회
     *
     * 임시 업로드 레코드는 board_id=0으로 저장됩니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $tempKey  임시 업로드 키
     * @param  string|null  $collection  컬렉션 필터 (null이면 전체)
     * @return Collection<int, Attachment>
     */
    public function getByTempKey(string $slug, string $tempKey, ?string $collection = null): Collection
    {
        // 임시 업로드 레코드: board_id=0, 이 게시판의 임시 경로(`{slug}/temp/…`)만 — 다른 게시판에서 같은 임시 키로 올린
        // 첨부가 이 게시판 글에 이어지고 파일까지 옮겨지던 빈틈을 막는다
        $query = Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTemp($scope, $slug))
            ->where('temp_key', $tempKey)
            ->orderBy('order');

        if ($collection !== null) {
            $query->where('collection', $collection);
        } else {
            // 글 추가 항목의 파일은 항목별로 따로 잇는다 (getPostFieldTemps)
            $query->where('collection', '!=', Attachment::COLLECTION_POST_FIELD);
        }

        return $query->get();
    }

    /**
     * 임시 첨부파일을 게시글에 연결
     *
     * 임시 레코드(board_id=0)를 실제 board_id로 이동합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $tempKey  임시 업로드 키
     * @param  int  $postId  게시글 ID
     * @return int 연결된 첨부파일 수
     */
    public function linkTempAttachments(string $slug, string $tempKey, int $postId): int
    {
        $board = Board::where('slug', $slug)->first();

        // 이 게시판의 임시 파일(board_id=0, `{slug}/temp/…`)을 실제 board_id + post_id로 업데이트
        return Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTemp($scope, $slug))
            ->where('temp_key', $tempKey)
            ->where('collection', '!=', Attachment::COLLECTION_POST_FIELD)
            ->update([
                'board_id' => $board?->id ?? 0,
                'post_id' => $postId,
                'temp_key' => null,
                'guest_owner_hash' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * 첨부파일 ID 배열로 게시글에 연결
     *
     * 임시 업로드(board_id=0)된 첨부파일을 실제 board_id로 이동하고 게시글에 연결합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int>  $ids  첨부파일 ID 배열
     * @param  int  $postId  게시글 ID
     * @return int 연결된 첨부파일 수
     */
    public function linkAttachmentsByIds(string $slug, array $ids, int $postId): int
    {
        if (empty($ids)) {
            return 0;
        }

        $board = Board::where('slug', $slug)->first();

        // 이 게시판의 임시 업로드(board_id=0, `{slug}/temp/…`)만 실제 board_id로 이동하며 게시글에 연결 —
        // 다른 게시판 임시 첨부 번호를 보내 잇던 빈틈을 막는다
        return Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTemp($scope, $slug))
            ->whereIn('id', $ids)
            ->where('collection', '!=', Attachment::COLLECTION_POST_FIELD)
            ->update([
                'board_id' => $board?->id ?? 0,
                'post_id' => $postId,
                'temp_key' => null,
                // 비회원 소유 증명은 연결 전에만 의미가 있다
                'guest_owner_hash' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * 주어진 ID 중 이 요청이 이 게시판 글에 이을 수 있는 임시 첨부의 ID 를 돌려줍니다.
     *
     * 공통: 이 게시판의 임시 첨부(board_id=0, 글 미연결, `{slug}/temp/…`).
     * - 회원: 본인이 올린 것(`created_by` = 본인)
     * - 비회원: 비회원이 올린 것(`created_by` 없음) **그리고** 임시 키가 요청의 임시 키와 같은 것 — 첨부 번호는 순번이라
     *   추측할 수 있으므로, 비회원끼리는 번호만으로 남의 임시 첨부를 가져가지 못하게 임시 키 소지를 함께 본다.
     *   임시 키가 비면 아무것도 잇지 않는다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int>  $ids  첨부파일 ID 배열
     * @param  int|null  $userId  현재 사용자 ID (null 이면 비회원)
     * @param  string|null  $tempKey  요청의 임시 업로드 키
     * @param  string|null  $guestOwnerHash  요청의 비회원 소유 쿠키 해시 — 회원이 로그인 전에 비회원으로 올린 것을 함께 잇는다
     * @return array<int, int> 이을 수 있는 임시 첨부 ID 목록
     */
    public function findLinkableTempAttachmentIds(string $slug, array $ids, ?int $userId, ?string $tempKey, ?string $guestOwnerHash = null): array
    {
        if (empty($ids)) {
            return [];
        }

        if ($userId === null && ($tempKey === null || $tempKey === '')) {
            return [];
        }

        return Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTemp($scope, $slug))
            ->whereIn('id', $ids)
            ->where(function ($query) use ($userId, $tempKey, $guestOwnerHash) {
                if ($userId === null) {
                    $query->whereNull('created_by')->where('temp_key', $tempKey);

                    return;
                }

                $query->where('created_by', $userId);

                if ($guestOwnerHash !== null && $guestOwnerHash !== '') {
                    $query->orWhere(fn ($own) => $own->whereNull('created_by')->where('guest_owner_hash', $guestOwnerHash));
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * 게시글의 첨부 중 첨부 개수 상한에 세는 것의 수 — 예약 컬렉션(본문 미디어)을 뺀 전부.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return int 첨부 수
     */
    public function countForLimitByPost(string $slug, int $postId): int
    {
        $board = Board::where('slug', $slug)->first();

        return Attachment::query()
            ->where('board_id', $board?->id)
            ->where('post_id', $postId)
            ->whereNotIn('collection', Attachment::RESERVED_COLLECTIONS)
            ->count();
    }

    /**
     * 임시 키의 임시 첨부 중 첨부 개수 상한에 세는 것의 수 — 이 게시판 임시 경로, 예약 컬렉션 제외.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $tempKey  임시 업로드 키
     * @return int 첨부 수
     */
    public function countForLimitByTempKey(string $slug, string $tempKey): int
    {
        return Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTemp($scope, $slug))
            ->where('temp_key', $tempKey)
            ->whereNotIn('collection', Attachment::RESERVED_COLLECTIONS)
            ->count();
    }

    /**
     * 주어진 ID 중 다른 사람이 올린 임시 첨부(아직 글에 이어지지 않은 것)의 ID 를 돌려줍니다.
     *
     * @deprecated 7.1.5 게시판·임시 키를 함께 보는 findLinkableTempAttachmentIds() 를 쓴다. 이 판정은 비회원끼리
     *             번호만으로 남의 임시 첨부를 잇는 것과 다른 게시판 임시 첨부를 잇는 것을 막지 못한다.
     *
     * 첨부 번호는 순번이라 추측할 수 있다 — 임시 키처럼 비밀이 아니므로, 번호로 잇는 경로는
     * 올린 사람이 같은지로만 판단한다. 이미 글에 이어진 첨부는 대상이 아니다(수정 화면이 기존
     * 첨부 번호를 함께 보내며, 그 연결은 linkAttachmentsByIds 가 손대지 않는다).
     *
     * @param  array<int>  $ids  첨부파일 ID 배열
     * @param  int|null  $userId  현재 사용자 ID (null 이면 비회원)
     * @return array<int, int> 남이 올린 임시 첨부 ID 목록
     */
    public function findForeignTempAttachmentIds(array $ids, ?int $userId): array
    {
        if (empty($ids)) {
            return [];
        }

        return Attachment::query()
            ->whereIn('id', $ids)
            ->whereNull('post_id')
            ->where(function ($query) use ($userId) {
                if ($userId === null) {
                    $query->whereNotNull('created_by');

                    return;
                }

                $query->whereNull('created_by')->orWhere('created_by', '!=', $userId);
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * 게시판 ID 기준으로 첨부파일을 일괄 소프트 삭제합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 첨부파일 수
     */
    public function softDeleteByBoardId(int $boardId): int
    {
        return Attachment::where('board_id', $boardId)->delete();
    }

    /**
     * 게시글 ID 기준으로 살아있는 첨부를 cascade 로 일괄 소프트 삭제합니다.
     *
     * 게시글 삭제 연쇄로 지워졌음을 trigger_type='cascade' 로 마킹합니다.
     * 이미 삭제된(trashed) 첨부는 Eloquent 기본 스코프가 제외하므로,
     * 사용자가 먼저 지운 첨부(trigger_type='user')는 영향을 받지 않습니다.
     * 물리 파일은 보존하며 deleted_at 마킹만 수행합니다. (복원 가능성 유지)
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return int 삭제된 첨부 수
     */
    public function softDeleteByPostId(string $slug, int $postId): int
    {
        $board = Board::where('slug', $slug)->first();

        return Attachment::where('board_id', $board?->id)
            ->where('post_id', $postId)
            ->update([
                'trigger_type' => TriggerType::Cascade->value,
                'deleted_at' => now(),
            ]);
    }

    /**
     * 게시글 ID 기준으로 cascade 로 지워진 첨부만 복원합니다.
     *
     * 게시글 복원 시, 게시글 삭제 연쇄로 지워진(trigger_type='cascade') 첨부만
     * 되살립니다. 사용자가 직접 지운(trigger_type='user') 첨부는 trashed 로 유지됩니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return int 복원된 첨부 수
     */
    public function restoreCascadedByPostId(string $slug, int $postId): int
    {
        $board = Board::where('slug', $slug)->first();

        return Attachment::onlyTrashed()
            ->where('board_id', $board?->id)
            ->where('post_id', $postId)
            ->where('trigger_type', TriggerType::Cascade->value)
            ->update([
                'deleted_at' => null,
            ]);
    }

    /**
     * 여러 게시글의 살아있는 첨부를 cascade 로 일괄 소프트 삭제합니다.
     *
     * 답글 트리 연쇄 삭제(softDeleteCascadeByParentId)로 지워지는 자손 게시글들의
     * 첨부 정리용입니다. 단건 softDeleteByPostId 와 동일한 쿼리를 whereIn 으로 확장했습니다.
     * 물리 파일은 보존하며 deleted_at 마킹만 수행합니다. (복원 가능성 유지)
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int>  $postIds  게시글 ID 배열
     * @return int 삭제된 첨부 수
     */
    public function softDeleteByPostIds(string $slug, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        $board = Board::where('slug', $slug)->first();

        return Attachment::where('board_id', $board?->id)
            ->whereIn('post_id', $postIds)
            ->update([
                'trigger_type' => TriggerType::Cascade->value,
                'deleted_at' => now(),
            ]);
    }

    /**
     * 여러 게시글의 cascade 로 지워진 첨부만 일괄 복원합니다.
     *
     * 답글 트리 연쇄 복원(restoreCascadedByParentId)으로 되살아난 자손 게시글들의
     * 첨부 복원용입니다. 사용자가 직접 지운 첨부(trigger_type='user')는 유지됩니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<int>  $postIds  게시글 ID 배열
     * @return int 복원된 첨부 수
     */
    public function restoreCascadedByPostIds(string $slug, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        $board = Board::where('slug', $slug)->first();

        return Attachment::onlyTrashed()
            ->where('board_id', $board?->id)
            ->whereIn('post_id', $postIds)
            ->where('trigger_type', TriggerType::Cascade->value)
            ->update([
                'deleted_at' => null,
            ]);
    }

    /**
     * 게시판 ID 기준으로 첨부파일을 일괄 영구 삭제합니다.
     *
     * 게시판 영구 삭제(deleteBoard) 시 사용합니다. 소프트 삭제와 달리
     * deleted_at 마킹이 아니라 레코드를 물리적으로 제거합니다.
     * (물리 파일은 BoardService::deleteAttachmentFiles 가 별도로 삭제)
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 첨부파일 수
     */
    public function forceDeleteByBoardId(int $boardId): int
    {
        return Attachment::where('board_id', $boardId)->forceDelete();
    }

    /**
     * {@inheritDoc}
     */
    public function forceDeleteRowsByPostIds(int $boardId, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        return (int) Attachment::withTrashed()->where('board_id', $boardId)->whereIn('post_id', $postIds)->forceDelete();
    }

    /**
     * 게시판 첨부 파일이 놓인 디스크 목록을 조회합니다 (게시판 영구 삭제의 물리 파일 정리용).
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $slug  게시판 슬러그 (임시 첨부 경로 접두)
     * @return list<string> 디스크 이름 (빈 값 제외, 중복 없음)
     */
    public function getDistinctDisksByBoard(int $boardId, string $slug): array
    {
        $tempPrefix = addcslashes($slug, '\\%_').'/temp/%';

        return Attachment::withTrashed()
            ->where(fn (Builder $query) => $query
                ->where('board_id', $boardId)
                ->orWhere('path', 'like', $tempPrefix))
            ->whereNotNull('disk')
            ->where('disk', '!=', '')
            ->distinct()
            ->pluck('disk')
            ->map(fn ($disk) => (string) $disk)
            ->values()
            ->all();
    }

    /**
     * 래스터 이미지 첨부 수를 셉니다 (썸네일 원본 제공자용 — 글에 이어진 첨부만).
     *
     * @param  list<string>  $mimeTypes  MIME 목록
     * @return int 개수
     */
    public function countByMimeTypes(array $mimeTypes): int
    {
        return $this->imageRowsQuery($mimeTypes)->count();
    }

    /**
     * 래스터 이미지 첨부를 ID 순으로 나눠 조회합니다 (썸네일 원본 제공자용 — 글에 이어진 첨부만).
     *
     * @param  list<string>  $mimeTypes  MIME 목록
     * @param  int  $afterId  이 ID 다음부터 (처음이면 0)
     * @param  int  $limit  최대 개수
     * @return Collection<int, Attachment> 첨부 목록
     */
    public function chunkByMimeTypes(array $mimeTypes, int $afterId, int $limit): Collection
    {
        return $this->imageRowsQuery($mimeTypes)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get(['id', 'board_id', 'post_id', 'disk', 'path', 'mime_type', 'meta']);
    }

    /**
     * 썸네일 원본이 되는 첨부 행 쿼리 — 래스터 MIME, 글에 이어진 행(임시 첨부 제외), 소프트 삭제 제외.
     *
     * 컬렉션으로 거르지 않는다 — 본문 미디어(`collection = content_media`) 이미지도 같은 제공자의 원본이다. 동영상과 오디오는
     * MIME 조건에서 빠진다.
     *
     * @param  list<string>  $mimeTypes  MIME 목록
     * @return Builder<Attachment> 쿼리
     */
    private function imageRowsQuery(array $mimeTypes): Builder
    {
        return Attachment::query()
            ->whereIn('mime_type', $mimeTypes)
            ->whereNotNull('post_id')
            ->whereNull('temp_key');
    }

    /**
     * 게시글에 연결되지 않은 채 방치된 임시 첨부를 오래된 순으로 조회합니다.
     *
     * @param  Carbon  $threshold  기준 시각
     * @param  int  $limit  최대 조회 건수
     * @return Collection 임시 첨부 목록
     */
    public function findStaleTempAttachments(Carbon $threshold, int $limit): Collection
    {
        return Attachment::query()
            ->whereNotNull('temp_key')
            ->whereNull('post_id')
            ->where('created_at', '<', $threshold)
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'board_id', 'temp_key', 'collection', 'disk', 'path', 'created_at']);
    }

    /**
     * 소프트 삭제된 지 오래된 첨부를 오래된 순으로 조회합니다.
     *
     * @param  Carbon  $threshold  기준 시각
     * @param  int  $limit  최대 조회 건수
     * @return Collection 소프트 삭제 첨부 목록
     */
    public function findSoftDeletedOlderThan(Carbon $threshold, int $limit): Collection
    {
        return Attachment::onlyTrashed()
            ->where('deleted_at', '<', $threshold)
            ->orderBy('deleted_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'board_id', 'post_id', 'collection', 'disk', 'path', 'deleted_at']);
    }

    /**
     * 게시글들에 딸린 첨부를 삭제 여부와 무관하게 조회합니다 (개인정보 보유기간 파기용).
     *
     * @param  array<int, int>  $postIds  게시글 ID 목록
     * @return Collection 첨부 목록 (소프트 삭제분 포함)
     */
    public function findWithTrashedByPostIds(array $postIds): Collection
    {
        if ($postIds === []) {
            return new Collection;
        }

        return Attachment::withTrashed()
            ->whereIn('post_id', $postIds)
            ->orderBy('id')
            ->get(['id', 'board_id', 'post_id', 'collection', 'disk', 'path', 'deleted_at']);
    }

    /**
     * 첨부 레코드를 영구 삭제합니다.
     *
     * @param  Attachment  $attachment  첨부파일 모델
     * @return bool 삭제 성공 여부
     */
    public function forceDelete(Attachment $attachment): bool
    {
        return (bool) $attachment->forceDelete();
    }

    /**
     * 조회를 이 게시판의 임시 본문 미디어(board_id=0, 글 미연결, `{slug}/content-media/` 경로)로 좁힙니다.
     *
     * 본문 미디어는 처음부터 최종 경로에 저장하므로 임시 첨부의 `{slug}/temp/` 범위(whereBoardTemp)에 들지 않는다 —
     * 임시 키 연결(linkTempAttachmentsWithMove)·번호 연결이 본문 미디어를 집어 가지 않는 근거다.
     *
     * @param  Builder<Attachment>  $query  첨부 쿼리
     * @param  string  $slug  게시판 슬러그
     * @return void 반환값 없음
     */
    private function whereBoardTempContentMedia($query, string $slug): void
    {
        $query->where('board_id', 0)
            ->whereNull('post_id')
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->where('path', 'like', addcslashes($slug, '\%_').'/content-media/%');
    }

    /**
     * {@inheritDoc}
     */
    public function countTempContentMedia(string $slug, string $tempKey): int
    {
        return Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTempContentMedia($scope, $slug))
            ->where('temp_key', $tempKey)
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function getTempContentMediaByHashes(string $slug, string $tempKey, array $hashes): Collection
    {
        if ($hashes === []) {
            return new Collection;
        }

        return Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTempContentMedia($scope, $slug))
            ->where('temp_key', $tempKey)
            ->whereIn('hash', $hashes)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getContentMediaByPost(int $boardId, int $postId): Collection
    {
        return Attachment::query()
            ->where('board_id', $boardId)
            ->where('post_id', $postId)
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->orderBy('order')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findContentMediaByHash(string $slug, string $hash): ?Attachment
    {
        $board = Board::where('slug', $slug)->first();

        return Attachment::query()
            ->where('hash', $hash)
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->where(function ($scope) use ($board, $slug) {
                $scope->where(fn ($linked) => $linked->where('board_id', $board?->id ?? -1)->whereNotNull('post_id'))
                    ->orWhere(fn ($temp) => $this->whereBoardTempContentMedia($temp, $slug));
            })
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function linkContentMedia(Attachment $attachment, int $boardId, int $postId, int $order): void
    {
        $attachment->update([
            'board_id' => $boardId,
            'post_id' => $postId,
            'temp_key' => null,
            'guest_owner_hash' => null,
            'order' => $order,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function softDeleteContentMedia(Attachment $attachment, string $triggerType): void
    {
        $attachment->trigger_type = $triggerType;
        $attachment->save();
        $attachment->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function findContentMediaByHashInAnyBoard(string $hash): ?Attachment
    {
        return Attachment::query()
            ->where('hash', $hash)
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->where(function ($scope) {
                $scope->where(fn ($linked) => $linked->where('board_id', '>', 0)->whereNotNull('post_id'))
                    ->orWhere(fn ($temp) => $temp->where('board_id', 0)->whereNull('post_id'));
            })
            ->first();
    }

    /**
     * {@inheritDoc}
     */
    public function findStaleContentMedia(Carbon $threshold, int $limit): Collection
    {
        $temp = Attachment::query()
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->whereNotNull('temp_key')
            ->whereNull('post_id')
            ->where('created_at', '<', $threshold)
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $removed = Attachment::onlyTrashed()
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->where('deleted_at', '<', $threshold)
            ->orderBy('deleted_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return $temp->concat($removed)->values();
    }

    /**
     * {@inheritDoc}
     */
    public function findContentMediaWithTrashedByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return Attachment::withTrashed()
            ->whereIn('id', $ids)
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function chunkContentMediaWithTrashedByBoardId(int $boardId, int $size, callable $callback): void
    {
        Attachment::withTrashed()
            ->where('board_id', $boardId)
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->chunkById(max(1, $size), $callback);
    }

    /**
     * {@inheritDoc}
     */
    public function findContentMediaWithTrashedByPostIds(array $postIds): Collection
    {
        if ($postIds === []) {
            return new Collection;
        }

        return Attachment::withTrashed()
            ->whereIn('post_id', $postIds)
            ->where('collection', Attachment::COLLECTION_CONTENT_MEDIA)
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getPostFieldFiles(array $postIds, array $fieldKeys, bool $withPostDeleted = false): Collection
    {
        if ($postIds === [] || $fieldKeys === []) {
            return new Collection;
        }

        return Attachment::query()
            ->when($withPostDeleted, fn ($query) => $this->includePostDeleted($query))
            ->whereIn('post_id', $postIds)
            ->where('collection', Attachment::COLLECTION_POST_FIELD)
            ->whereIn('field_key', $fieldKeys)
            ->orderBy('order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getPostFieldTemps(string $slug, string $tempKey, string $fieldKey): Collection
    {
        return Attachment::query()
            ->where(fn ($scope) => $this->whereBoardTemp($scope, $slug))
            ->where('temp_key', $tempKey)
            ->where('collection', Attachment::COLLECTION_POST_FIELD)
            ->where('field_key', $fieldKey)
            ->orderBy('order')
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function countPostsWithFieldFiles(int $boardId, string $fieldKey): int
    {
        return Attachment::query()
            ->tap(fn ($query) => $this->includePostDeleted($query))
            ->where('board_id', $boardId)
            ->where('collection', Attachment::COLLECTION_POST_FIELD)
            ->where('field_key', $fieldKey)
            ->distinct()
            ->count('post_id');
    }

    /**
     * 글 삭제와 함께 지워진 첨부까지 조회 범위를 넓힙니다 (사용자가 먼저 지운 첨부는 그대로 뺀다).
     *
     * @param  Builder  $query  첨부 쿼리
     * @return void 반환값 없음
     */
    private function includePostDeleted(Builder $query): void
    {
        $query->withTrashed()->where(fn ($scope) => $scope
            ->whereNull('deleted_at')
            ->orWhere('trigger_type', TriggerType::Cascade->value));
    }

    /**
     * {@inheritDoc}
     */
    public function chunkFieldFiles(int $boardId, string $fieldKey, \Closure $handle): void
    {
        Attachment::withTrashed()
            ->where('board_id', $boardId)
            ->where('collection', Attachment::COLLECTION_POST_FIELD)
            ->where('field_key', $fieldKey)
            ->chunkById(200, $handle);
    }

    /**
     * {@inheritDoc}
     */
    public function getFullWithTrashedByPostIds(array $postIds): Collection
    {
        return $postIds === []
            ? new Collection
            : Attachment::withTrashed()->whereIn('post_id', $postIds)->orderBy('id')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function relocate(int $id, int $boardId, string $path, array $columns = []): int
    {
        return Attachment::withTrashed()->whereKey($id)->toBase()->update(['board_id' => $boardId, 'path' => $path, ...$columns]);
    }

    /**
     * {@inheritDoc}
     */
    public function duplicate(Attachment $source, array $overrides): Attachment
    {
        // 해시를 비우면 모델이 새 해시를 만든다
        $copy = $source->replicate(['hash', 'download_count', 'temp_key', 'guest_owner_hash']);
        $copy->timestamps = false;
        $copy->forceFill(['created_at' => $source->created_at, 'updated_at' => $source->updated_at, ...$overrides])->save();

        return $copy;
    }

    /**
     * {@inheritDoc}
     */
    public function liveSummaryByBoardId(int $boardId): array
    {
        $attachments = (new Attachment)->getTable();
        $posts = (new Post)->getTable();

        $row = Attachment::query()
            ->where("{$attachments}.board_id", $boardId)
            ->whereNull("{$attachments}.deleted_at")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from($posts)
                ->whereColumn("{$posts}.id", "{$attachments}.post_id")
                ->whereNull("{$posts}.deleted_at"))
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(size), 0) as s')
            ->first();

        return ['count' => (int) ($row->c ?? 0), 'size' => (int) ($row->s ?? 0)];
    }
}
