<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;

/**
 * 게시판 Repository 인터페이스
 */
interface BoardRepositoryInterface
{
    /**
     * 게시판을 생성합니다.
     *
     * @param  array  $data  게시판 생성 데이터
     * @return Board 생성된 게시판 모델
     */
    public function create(array $data): Board;

    /**
     * ID로 게시판을 조회합니다.
     *
     * @param  int  $id  게시판 ID
     * @return Board|null 게시판 모델 또는 null
     */
    public function find(int $id): ?Board;

    /**
     * ID로 게시판을 조회하며, 없으면 예외를 발생시킵니다.
     *
     * @param  int  $id  게시판 ID
     * @return Board 게시판 모델
     *
     * @throws ModelNotFoundException
     */
    public function findOrFail(int $id): Board;

    /**
     * 슬러그로 게시판을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return Board|null 게시판 모델 또는 null
     */
    public function findBySlug(string $slug): ?Board;

    /**
     * 슬러그의 게시판이 있는지 확인합니다(행을 읽지 않는 존재 확인).
     *
     * @param  string  $slug  게시판 슬러그
     * @return bool 게시판 존재 여부
     */
    public function existsBySlug(string $slug): bool;

    /**
     * 게시판을 수정합니다.
     *
     * @param  int  $id  게시판 ID
     * @param  array  $data  수정할 데이터
     * @return Board 수정된 게시판 모델
     *
     * @throws ModelNotFoundException
     */
    public function update(int $id, array $data): Board;

    /**
     * 게시판을 삭제합니다.
     *
     * @param  int  $id  게시판 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function delete(int $id): bool;

    /**
     * 게시판을 영구 삭제합니다.
     *
     * @param  int  $id  게시판 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function forceDelete(int $id): bool;

    /**
     * 모든 게시판을 조회합니다.
     *
     * @return Collection 게시판 컬렉션
     */
    public function all(): Collection;

    /**
     * 게시판 목록을 페이지네이션하여 조회합니다.
     *
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 게시판 목록
     */
    public function paginate(int $perPage = 15): LengthAwarePaginator;

    /**
     * 키워드로 게시판을 검색합니다.
     *
     * @param  string  $keyword  검색 키워드
     * @return Collection 검색 결과 컬렉션
     */
    public function search(string $keyword): Collection;

    /**
     * 타입으로 게시판을 필터링합니다.
     *
     * @param  string  $type  게시판 타입
     * @return Collection 필터링된 게시판 컬렉션
     */
    public function filterByType(string $type): Collection;

    /**
     * 쿼리 빌더를 반환합니다.
     *
     * @return Builder<Board>
     */
    public function query();

    /**
     * 최근 게시글을 조회합니다. (여러 게시판 통합 또는 게시판별 묶음)
     *
     * 게시판별 열람 권한 필터는 서비스가 응답 시점에 걸므로, 그 필터로 줄어들 몫을 메우려
     * 요청 개수보다 많이 뽑는다. 썸네일은 URL 대신 첨부 해시만 담는다(서명 URL 은 한시).
     *
     * @param  int  $limit  조회 개수 (묶음일 때는 게시판마다 이 수)
     * @param  array<int, int>|null  $boardIds  조회 대상 게시판 ID (null 이면 활성 게시판 전체)
     * @param  bool  $group  true 면 게시판별 묶음 구조로 돌려준다
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 recent — 게시판별 하위 쿼리마다)
     * @return array<int, array<string, mixed>> 통합은 글 목록, 묶음은 `[{board, posts}]`
     */
    public function getRecentPosts(
        int $limit,
        ?array $boardIds = null,
        bool $group = false,
        ?PostQueryExtensions $extensions = null
    ): array;

    /**
     * 특정 게시판의 최근 게시물을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $limit  조회 개수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 board_recent)
     * @return array<int, array<string, mixed>>
     */
    public function getBoardRecentPosts(string $slug, int $limit, ?PostQueryExtensions $extensions = null): array;

    /**
     * 게시판 ID로 최근 게시물을 조회합니다 (slug 재조회 없음).
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $limit  조회 개수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 board_recent)
     * @return array<int, array<string, mixed>>
     */
    public function getBoardRecentPostsById(int $boardId, int $limit, ?PostQueryExtensions $extensions = null): array;

    /**
     * 게시판의 게시글 개수를 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return int 게시글 개수
     */
    public function getBoardPostsCount(string $slug): int;

    /**
     * 전체 게시판의 게시글 개수를 집계합니다.
     *
     * @return int 전체 게시글 개수
     */
    public function getTotalPostsCount(): int;

    /**
     * 전체 게시판의 댓글 개수를 집계합니다.
     *
     * @return int 전체 댓글 개수
     */
    public function getTotalCommentsCount(): int;

    /**
     * 인기 게시글을 조회합니다. (조회수 기준, 기간별 필터링)
     *
     * @param  string  $period  기간 필터 (today, week, month, all)
     * @param  int  $limit  조회 개수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 popular — 작성자·첨부 조인이 있어 조건은 컬럼을 한정해야 한다)
     * @return array<int, array<string, mixed>>
     */
    public function getPopularPosts(string $period, int $limit, ?PostQueryExtensions $extensions = null): array;

    /**
     * 활성화된 게시판 목록을 조회합니다.
     *
     * @param  string|null  $slug  특정 게시판 슬러그 (null이면 전체)
     * @return Collection 활성 게시판 컬렉션
     */
    public function getActiveBoards(?string $slug = null): Collection;

    /**
     * Sitemap 생성용으로 활성 게시판을 순회자로 조회합니다.
     *
     * 전체 결과를 메모리에 적재하지 않도록 lazyById 로 청크 단위 조회하며,
     * sitemap 에 필요한 컬럼만 select 합니다.
     *
     * @param  int  $chunkSize  청크 크기
     * @return iterable<Board> 활성 게시판 순회자 (id, slug, updated_at 만 조회)
     */
    public function streamActiveForSitemap(int $chunkSize = 500): iterable;

    /**
     * 필터용 전체 활성 게시판 목록을 반환합니다 (표시 순서).
     *
     * @return Collection 활성 게시판 컬렉션
     */
    public function getActiveBoardsList(): Collection;

    /**
     * 게시판을 일괄 업데이트합니다.
     *
     * @param  array<string, mixed>  $data  업데이트할 데이터
     * @param  bool  $applyAll  전체 적용 여부
     * @param  array<int>  $boardIds  특정 게시판 ID 목록 (applyAll=false일 때 사용)
     * @return int 업데이트된 게시판 수
     */
    public function bulkUpdate(array $data, bool $applyAll = true, array $boardIds = []): int;

    /**
     * 게시판 ID 목록별 게시글 개수를 조회합니다.
     *
     * @param  array<int>  $boardIds  게시판 ID 목록
     * @return array<int, int> board_id => count 매핑
     */
    public function getPostsCountByBoardIds(array $boardIds): array;

    /**
     * 활성화된 게시판 목록을 정렬 옵션과 함께 조회합니다.
     *
     * @param  string  $orderBy  정렬 기준 컬럼
     * @param  string  $orderDirection  정렬 방향 (asc/desc)
     * @return Collection 활성 게시판 컬렉션
     */
    public function getActiveBoardsOrdered(string $orderBy = 'created_at', string $orderDirection = 'desc'): Collection;

    /**
     * 활성 게시판의 통계를 조회합니다 (게시판 수, 게시글 수, 댓글 수).
     *
     * @return object{boards_count: int, posts_total: int, comments_total: int}
     */
    public function getActiveBoardStats(): object;

    /**
     * 메뉴용 경량 게시판 목록을 조회합니다.
     *
     * 메뉴 렌더링·결과 훅 리스너에 필요한 최소 컬럼만 조회합니다. 순서는 표시 순서 → 만든 순서 → id 입니다.
     *
     * @return Collection 활성 게시판 컬렉션 (id, name, slug, display_order, created_at)
     */
    public function getActiveBoardsForMenu(): Collection;

    /**
     * 새 게시판에 매길 표시 순서를 반환합니다 (현재 최댓값 + 1 — 맨 끝).
     *
     * @return int 다음 표시 순서
     */
    public function nextDisplayOrder(): int;

    /**
     * 게시판 표시 순서를 일괄 갱신합니다.
     *
     * @param  array<int, int>  $idToOrder  게시판 id => 표시 순서
     * @return void 반환값 없음
     */
    public function updateDisplayOrders(array $idToOrder): void;

    /**
     * 게시판 id => 표시 순서 맵을 반환합니다 (모든 게시판, 활성·비활성 포함).
     *
     * @return array<int, int> 게시판 id => 표시 순서
     */
    public function getDisplayOrderMap(): array;

    /**
     * 모든 게시판의 id 목록을 반환합니다 (활성·비활성 포함, id 오름차순).
     *
     * @return array<int, int> 게시판 id 목록
     */
    public function getAllIds(): array;

    /**
     * 특정 유형의 게시판 개수를 반환합니다.
     *
     * @param  string  $type  게시판 유형 slug
     * @return int 해당 유형의 게시판 개수
     */
    public function countByType(string $type): int;

    /**
     * 게시판의 posts_count 컬럼을 활성 게시글 수로 재계산해 갱신합니다.
     *
     * Listener (BoardPostsCountSyncListener) 가 호출하는 영속 단일 진입점.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculatePostsCount(int $boardId): int;

    /**
     * 게시판의 comments_count 컬럼을 활성 댓글 수로 재계산해 갱신합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateCommentsCount(int $boardId): int;

    /**
     * 삭제된 반응 유형 code 를 게시판의 활성 반응 유형 목록에서 제거합니다.
     *
     * @param  array<int, string>  $codes  제거할 유형 code 목록
     * @return int 갱신된 게시판 수
     */
    public function stripReactionCodes(array $codes): int;

    /**
     * 작성자 표시 이름을 직접 정한 게시판을 조회합니다.
     *
     * 표시 이름 설정이 비어 있는(회원 설정을 따르는) 게시판은 싣지 않는다.
     *
     * @return Collection<int, Board> 게시판 목록 (id, slug, name, display_name_setting 만 조회)
     */
    public function getBoardsWithDisplayNameSetting(): Collection;
    /**
     * RSS 피드를 켠 게시판이 하나라도 있는지 봅니다.
     *
     * 통합 피드는 켠 게시판만 합치므로 하나도 없으면 피드가 404 다. 화면이 죽은 링크를 그리지 않게
     * 존재 여부만 묻는다 — 목록을 받아 세지 않는다.
     *
     * @return bool 하나라도 켜져 있으면 true
     */
    public function hasFeedEnabledBoard(): bool;
}
