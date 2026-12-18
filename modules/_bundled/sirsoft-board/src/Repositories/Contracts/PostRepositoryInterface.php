<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;

/**
 * 게시글 Repository 인터페이스
 */
interface PostRepositoryInterface
{
    /**
     * 게시판의 게시글 목록을 페이지네이션하여 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 항목 수
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  Board|null  $board  게시판 모델 (이미 조회된 경우 전달하여 중복 쿼리 방지)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 list·notice·reply — 없으면 지금과 같다)
     * @return Paginator 게시글 페이지네이터
     */
    public function paginate(string $slug, array $filters = [], int $perPage = 15, bool $withTrashed = false, ?Board $board = null, ?PostQueryExtensions $extensions = null): Paginator;

    /**
     * 게시글을 생성합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $data  게시글 생성 데이터
     * @return Post 생성된 게시글 모델
     */
    public function create(string $slug, array $data): Post;

    /**
     * ID로 게시글을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return Post|null 게시글 모델 또는 null
     */
    public function find(string $slug, int $id): ?Post;

    /**
     * ID로 게시글을 조회하며, 없으면 예외를 발생시킵니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return Post 게시글 모델
     *
     * @throws ModelNotFoundException
     */
    public function findOrFail(string $slug, int $id): Post;

    /**
     * 게시글을 수정합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  array  $data  수정할 데이터
     * @return Post 수정된 게시글 모델
     *
     * @throws ModelNotFoundException
     */
    public function update(string $slug, int $id, array $data): Post;

    /**
     * 게시글을 삭제합니다 (소프트 삭제).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function delete(string $slug, int $id): bool;

    /**
     * 게시글을 영구 삭제합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function forceDelete(string $slug, int $id): bool;

    /**
     * 게시글 상태를 변경합니다 (블라인드/삭제).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string  $status  변경할 상태 (blinded/deleted)
     * @param  array  $actionLog  작업 이력 데이터
     * @param  string|null  $triggerType  트리거 유형 (admin, report 등)
     * @return Post 상태가 변경된 게시글 모델
     *
     * @throws ModelNotFoundException
     */
    public function updateStatus(string $slug, int $id, string $status, array $actionLog, ?string $triggerType = null): Post;

    /**
     * 조회수를 증가시킵니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  int|null  $boardId  게시판 ID (전달 시 슬러그 재조회 생략)
     * @return int 증가된 조회수
     */
    public function incrementViewCount(string $slug, int $id, ?int $boardId = null): int;

    /**
     * 해당 게시판의 게시글이 공지글인지 여부만 경량 조회합니다.
     *
     * 존재하지 않으면 null을 반환합니다. 스코프 체크를 수행하지 않으므로
     * 목록과 동일한 범위의 메타 판별(예: navigation)에서 사용합니다.
     *
     * @param  int  $id  게시글 ID
     * @param  int  $boardId  게시판 ID
     * @return bool|null 공지 여부 또는 미존재 시 null
     */
    public function isNotice(int $id, int $boardId): ?bool;

    /**
     * navigation(이전/다음) 판별에 필요한 게시글 메타를 경량 조회합니다.
     *
     * 카테고리 필터 적용(47-1)과 답글 제외(47-4)에 사용합니다.
     * 존재하지 않으면 null 을 반환합니다. 스코프/권한 체크를 수행하지 않습니다.
     *
     * @param  int  $id  게시글 ID
     * @param  int  $boardId  게시판 ID
     * @return array{category: string|null, parent_id: int|null}|null 메타 또는 미존재 시 null
     */
    public function getNavigationMeta(int $id, int $boardId): ?array;

    /**
     * 신고 처리를 위한 게시글 상태를 일괄 업데이트합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  array  $updates  업데이트할 데이터 (status, trigger_type, deleted_at, action_log)
     * @return Post 수정된 게시글
     *
     * @throws ModelNotFoundException
     */
    public function updateStatusBulk(string $slug, int $id, array $updates): Post;

    /**
     * ID로 게시글을 조회하며 댓글/첨부파일 카운트를 포함합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  int|null  $boardId  게시판 ID (전달 시 Board 재조회 생략)
     * @param  Board|null  $board  이미 조회한 게시판 모델 (전달 시 board 관계 적재까지 생략)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 thread — 상세의 답글 스레드)
     * @return Post|null 게시글 모델 (카운트 포함)
     */
    public function findWithCounts(string $slug, int $id, ?int $boardId = null, ?Board $board = null, ?PostQueryExtensions $extensions = null): ?Post;

    /**
     * 전체 일반 게시글(원글) 수를 조회합니다.
     * 필터가 적용된 경우 필터 조건을 만족하는 일반 게시글 수를 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $filters  필터 조건
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 count·reply — list 와 같은 조건이어야 건수가 맞는다)
     * @return BoundedCount 일반 게시글 수 + 정확도 (답글, 공지 제외)
     */
    public function countNormalPosts(string $slug, array $filters = [], bool $withTrashed = false, ?PostQueryExtensions $extensions = null): BoundedCount;

    /**
     * 이전/다음 게시글을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  현재 게시글 ID
     * @param  array  $filters  정렬 파라미터 (order_by, order_direction)
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  int|null  $boardId  게시판 ID (전달 시 Board 재조회 생략)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 adjacent)
     * @return array{prev: Post|null, next: Post|null} 이전/다음 게시글
     */
    public function getAdjacentPosts(string $slug, int $id, array $filters = [], bool $withTrashed = false, ?int $boardId = null, ?PostQueryExtensions $extensions = null): array;

    /**
     * 사용자의 게시글 활동 목록을 조회합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  array  $filters  필터 조건 (board_slug, search)
     * @param  int  $perPage  페이지당 항목 수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 user_activity)
     * @return LengthAwarePaginator 게시글 활동 목록
     */
    public function getUserActivities(int $userId, array $filters = [], int $perPage = 20, ?PostQueryExtensions $extensions = null): LengthAwarePaginator;

    /**
     * 게시판에서 키워드로 게시글을 검색합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $keyword  검색 키워드
     * @param  string  $orderBy  정렬 컬럼
     * @param  string  $direction  정렬 방향 (asc, desc)
     * @param  int  $perPage  페이지당 항목 수
     * @param  int  $page  페이지 번호
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 search)
     * @return BoundedPage 페이지 결과 (총 건수 정확도 포함)
     */
    public function searchByKeyword(
        string $slug,
        string $keyword,
        string $orderBy = 'created_at',
        string $direction = 'desc',
        int $perPage = 10,
        int $page = 1,
        ?PostQueryExtensions $extensions = null
    ): BoundedPage;

    /**
     * 게시판에서 키워드와 일치하는 게시글 수를 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $keyword  검색 키워드
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 search)
     * @return BoundedCount 일치하는 게시글 수 (정확도 포함)
     */
    public function countByKeyword(string $slug, string $keyword, ?PostQueryExtensions $extensions = null): BoundedCount;

    /**
     * 여러 게시판에서 키워드로 게시글을 검색합니다 (단일 쿼리, DB 페이지네이션).
     *
     * @param  array  $boardIds  검색 대상 게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  string  $orderBy  정렬 컬럼
     * @param  string  $direction  정렬 방향 (asc, desc)
     * @param  int  $perPage  페이지당 항목 수
     * @param  int  $page  페이지 번호
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 search_across)
     * @return array{total: int, items: Collection} 결과 객체
     */
    public function searchAcrossBoards(
        array $boardIds,
        string $keyword,
        string $orderBy = 'created_at',
        string $direction = 'desc',
        int $perPage = 10,
        int $page = 1,
        array $readScope = [],
        ?PostQueryExtensions $extensions = null
    ): BoundedPage;

    /**
     * 여러 게시판에서 키워드로 게시글을 커서(키셋)로 검색합니다.
     *
     * 커서 적용 가능 여부 판정은 코어가 담당하므로, 이 메서드는 이미 검증된 정렬 키를
     * 받아 조회만 수행합니다.
     *
     * @param  array  $boardIds  검색 대상 게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  array<int, array{0: string, 1: string}>  $sortKeys  [[컬럼, 방향], ...]
     * @param  int  $perPage  페이지당 항목 수
     * @param  string|null  $cursor  인코딩된 커서 (첫 페이지면 null)
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 search_across)
     * @return CursorPaginator 커서 페이지 결과
     */
    public function searchAcrossBoardsByCursor(
        array $boardIds,
        string $keyword,
        array $sortKeys,
        int $perPage = 10,
        ?string $cursor = null,
        array $readScope = [],
        ?PostQueryExtensions $extensions = null
    ): CursorPaginator;

    /**
     * 여러 게시판에서 키워드와 일치하는 게시글 수를 조회합니다 (단일 쿼리).
     *
     * @param  array  $boardIds  검색 대상 게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 search_across — 목록·커서와 같은 집합)
     * @return BoundedCount 키워드와 일치하는 게시글 수 (정확도 포함)
     */
    public function countAcrossBoards(array $boardIds, string $keyword, array $readScope = [], ?PostQueryExtensions $extensions = null): BoundedCount;

    /**
     * 사용자의 게시글 활동 통계를 조회합니다.
     *
     * 작성한 게시글 수, 작성한 댓글 수, 총 조회수를 반환합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 user_stats — 게시글 쪽 집계만)
     * @return array{total_posts: int, total_comments: int, total_views: int} 활동 통계
     */
    public function getUserActivityStats(int $userId, ?PostQueryExtensions $extensions = null): array;

    /**
     * 사용자의 공개 게시글/댓글 통계를 조회합니다 (공개 프로필용).
     *
     * 기존 getUserActivityStats()와 다른 점:
     * - status='published' 조건 적용
     * - comments_count = 실제 작성한 댓글 수 (댓글 단 게시글 수가 아님)
     * - 비활성 게시판과 $excludeBoardIds(보는 사람이 읽을 수 없는 게시판)의 글·댓글은 세지 않음
     *
     * @param  int  $userId  사용자 ID
     * @param  array<int>  $excludeBoardIds  세지 않을 게시판 ID 목록
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 user_stats — 게시글 수만, 댓글 수는 미적용)
     * @return array{posts_count: int, comments_count: int} 공개 게시글/댓글 통계
     */
    public function getUserPublicStats(int $userId, array $excludeBoardIds = [], ?PostQueryExtensions $extensions = null): array;

    /**
     * 게시판 ID와 게시글 ID로 게시글을 조회합니다 (삭제 포함).
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $id  게시글 ID
     * @return Post|null 게시글 또는 null
     */
    public function findByBoardId(int $boardId, int $id): ?Post;

    /**
     * Sitemap 용으로 게시판의 공개 게시글을 스트리밍 조회합니다.
     *
     * 공개 게시글 = 게시 상태 + 비밀글 아님. 전체 적재를 피하기 위해
     * id 기준으로 청크 단위 지연 조회합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $chunkSize  청크 크기
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 sitemap)
     * @return iterable<Post> 공개 게시글 순회자 (id, updated_at 만 조회)
     */
    public function streamPublishedForSitemap(int $boardId, int $chunkSize = 500, ?PostQueryExtensions $extensions = null): iterable;

    /**
     * RSS 피드용으로 **비회원이 볼 수 있는** 공개 게시글을 최신순으로 조회합니다.
     *
     * 피드는 인증 없이 열리는 주소이고 리더·프록시가 캐시해 공유하므로 열람자를 보지 않는다 —
     * 조건을 `status = published` AND `is_secret = false` AND `deleted_at IS NULL` 로 **고정**한다
     * (비밀글·블라인드·삭제는 어느 피드에도 들어가지 않는다). 게시판 집합은 호출부가 비회원 읽기
     * 권한으로 만들어 넘긴다.
     *
     * 항목 수가 상한(게시판별 최대 100, 통합 최대 200)으로 묶여 있어 전량 적재해도 메모리가 유계다.
     *
     * @param  array<int, int>  $boardIds  대상 게시판 ID 집합
     * @param  int  $limit  항목 수 상한
     * @return Collection<int, Post> 공개 게시글 (최신순, 피드가 읽는 컬럼만)
     */
    public function getPublishedForFeed(array $boardIds, int $limit): Collection;

    /**
     * 게시판 ID 기준으로 게시글을 일괄 소프트 삭제합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 게시글 수
     */
    public function softDeleteByBoardId(int $boardId): int;

    /**
     * 게시판 ID 기준으로 게시글을 일괄 영구 삭제합니다.
     *
     * 게시판 영구 삭제(deleteBoard) 시 사용합니다. 소프트 삭제와 달리
     * deleted_at 마킹이 아니라 레코드를 물리적으로 제거합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 게시글 수
     */
    public function forceDeleteByBoardId(int $boardId): int;

    /**
     * 지정한 게시글 행을 소프트 삭제분까지 영구 삭제합니다 (이 게시판 것만, 글 행만).
     *
     * 하위 데이터(댓글·첨부 행·반응·스크랩·링크)는 지우지 않는다 — 각 리포지토리가 지우고 순서는
     * PostService::purgePostsWithReplies 가 정한다(이커머스 샘플 재시드 정리 `sirsoft-ecommerce.inquiry.purge_sample_posts`).
     * 답변까지 지우려면 collectWithRepliesIds 로 모은 ID 를 넘긴다.
     *
     * @param  int  $boardId  게시판 ID (다른 게시판의 같은 ID 는 지우지 않는다)
     * @param  array<int, int>  $ids  삭제할 게시글 ID 목록
     * @return int 삭제된 게시글 수
     */
    public function forceDeleteRowsByIds(int $boardId, array $ids): int;

    /**
     * 지정한 게시글과 그 답변 글(자손 전체)을 하위 데이터와 함께 영구 삭제합니다 (소프트 삭제된 글 포함).
     *
     * @deprecated 1.3.2 — PostService::purgePostsWithReplies() 를 쓴다(하위 데이터는 각 리포지토리가 지운다). 1.4.0 에서 제거
     *
     * @param  int  $boardId  게시판 ID (다른 게시판의 같은 ID 는 지우지 않는다)
     * @param  array<int, int>  $ids  삭제할 원글 ID 목록
     * @return int 삭제된 게시글 수 (답변 포함)
     */
    public function forceDeleteWithRepliesByIds(int $boardId, array $ids): int;

    /**
     * 지정한 게시글(그 게시판 안의 것만)과 자손 답글 전체의 ID 를 모읍니다 (소프트 삭제된 글 포함).
     *
     * 영구 삭제 전에 첨부 파일을 먼저 정리할 대상을 고를 때 씁니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  array<int, int>  $ids  원글 ID 목록
     * @param  bool  $lock  글 행을 잠그며 읽을지 여부 (트랜잭션 안에서만)
     * @return array<int, int> 원글 + 자손 답글 ID
     */
    public function collectWithRepliesIds(int $boardId, array $ids, bool $lock = false): array;

    /**
     * 글 행을 잠그고 지금 있는 게시판을 반환합니다 (답변글·댓글을 다는 동안 글이 다른 게시판으로 옮겨지지 않게).
     *
     * @param  int  $postId  게시글 ID
     * @return int|null 게시판 ID (글이 없으면 null)
     *
     * @since 1.3.3
     */
    public function lockedBoardId(int $postId): ?int;

    /**
     * ID로 게시글을 조회합니다 (게시판 슬러그 불필요, board 관계 포함).
     *
     * 게시판 슬러그를 알 수 없는 상황(예: 이커머스 훅 리스너)에서
     * Post ID만으로 게시글과 소속 게시판을 함께 조회할 때 사용합니다.
     *
     * @param  int  $id  게시글 ID
     * @return Post|null 게시글 모델 (board 관계 포함) 또는 null
     */
    public function findWithBoard(int $id): ?Post;

    /**
     * ID 배열로 게시글 목록을 조회합니다 (board, user, attachments, replies 관계 포함).
     *
     * 이커머스 문의 목록 구성 시 게시글 데이터를 일괄 조회할 때 사용합니다.
     *
     * @param  array<int>  $ids  게시글 ID 배열
     * @return Collection<int, Post> 게시글 컬렉션
     */
    public function findByIdsWithRelations(array $ids): Collection;

    /**
     * 부모 게시글 ID로 첫 번째 자식(답변) 게시글을 조회합니다 (board 관계 포함).
     *
     * 이커머스 문의 답변 수정/삭제 시 답변 Post를 조회할 때 사용합니다.
     *
     * @param  int  $parentPostId  부모 게시글 ID
     * @return Post|null 첫 번째 자식 게시글 (board 관계 포함) 또는 null
     */
    public function findFirstReplyWithBoard(int $parentPostId): ?Post;

    /**
     * 부모 게시글 ID로 살아있는 답변(자식) 게시글 수를 조회합니다.
     *
     * @param  int  $parentPostId  부모 게시글 ID
     * @return int 살아있는 자식 게시글 수
     */
    public function countRepliesByParentId(int $parentPostId): int;

    /**
     * 게시글에 살아있는 직계 답글이 있는지 확인합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return bool 살아있는 직계 답글 존재 여부
     */
    public function hasAliveReplies(string $slug, int $postId): bool;

    /**
     * 게시글의 전체 자손(답글 트리) ID 를 수집합니다 (withTrashed 순회 + 방문 가드).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  루트 게시글 ID
     * @return array<int> 자손 게시글 ID 배열 (루트 미포함)
     */
    public function collectDescendantIds(string $slug, int $postId): array;

    /**
     * 게시글의 살아있는 자손 답글 전체를 cascade 로 일괄 소프트 삭제합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  부모 게시글 ID
     * @return array<int> 소프트 삭제된 자손 게시글 ID 배열
     */
    public function softDeleteCascadeByParentId(string $slug, int $postId): array;

    /**
     * 게시글 복원 시, cascade 로 지워진 자손 답글만 top-down 으로 선택 복원합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  복원된 부모 게시글 ID
     * @return array<int> 복원된 자손 게시글 ID 배열
     */
    public function restoreCascadedByParentId(string $slug, int $postId): array;

    /**
     * 게시판의 전체 게시글 ID(withTrashed) 를 청크 단위로 순회하며 콜백에 전달합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $size  청크 크기
     * @param  callable  $callback  청크마다 호출될 콜백 (int[] $postIds)
     * @return void 반환값 없음
     */
    public function eachIdChunkByBoardId(int $boardId, int $size, callable $callback): void;

    /**
     * 게시글의 comments_count 컬럼을 활성 댓글 수로 재계산해 갱신합니다.
     *
     * Listener (PostCountSyncListener) 가 호출하는 영속 단일 진입점.
     *
     * @param  int  $postId  게시글 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateCommentsCount(int $postId): int;

    /**
     * 게시글의 scrap_count 를 1 증가시키고 갱신된 값을 반환합니다.
     *
     * 스크랩 등록 시 PostScrapService 가 호출하는 영속 단일 진입점.
     * 반환값은 낙관적 UI 없이 화면 수치를 서버 응답으로 갱신하는 데 쓰인다.
     *
     * @param  int  $postId  게시글 ID
     * @return int 증가 후 scrap_count
     */
    public function incrementScrapCount(int $postId): int;

    /**
     * 게시글의 scrap_count 를 1 감소시키고 갱신된 값을 반환합니다 (0 미만으로 내려가지 않음).
     *
     * 스크랩 해제 시 PostScrapService 가 호출하는 영속 단일 진입점.
     *
     * @param  int  $postId  게시글 ID
     * @return int 감소 후 scrap_count
     */
    public function decrementScrapCount(int $postId): int;

    /**
     * 게시글의 scrap_count 를 남아 있는 스크랩 행 수로 다시 계산해 갱신합니다.
     *
     * 여러 스크랩을 한꺼번에 지운 뒤(회원 삭제 정리 등) 증감 대신 실제 행 수에 맞춘다.
     * 소프트 삭제된 게시글도 대상이다 — 복원했을 때 숫자가 어긋나지 않게 한다. 글이 없으면 0 을 돌린다.
     *
     * @param  int  $postId  게시글 ID
     * @return int 갱신 후 scrap_count
     */
    public function recalculateScrapCount(int $postId): int;

    /**
     * 여러 게시글의 scrap_count 를 남아 있는 스크랩 행 수로 한꺼번에 다시 계산해 갱신합니다.
     *
     * recalculateScrapCount() 와 같은 규약(소프트 삭제된 글 포함, 수정 시각 미갱신)을 따르되, 묶음마다
     * GROUP BY 한 번으로 세고 같은 건수끼리 묶어 갱신한다. 없는 글은 갱신 대상이 없어 지나간다.
     *
     * @param  array<int, int>  $postIds  게시글 ID 목록
     * @return void 반환값 없음
     */
    public function recalculateScrapCounts(array $postIds): void;

    /**
     * 게시글의 attachments_count 컬럼을 활성 첨부파일 수로 재계산해 갱신합니다.
     *
     * @param  int  $postId  게시글 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateAttachmentsCount(int $postId): int;

    /**
     * 부모 게시글의 replies_count 컬럼을 활성 답글 수로 재계산해 갱신합니다.
     *
     * @param  int  $parentPostId  부모 게시글 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateRepliesCount(int $parentPostId): int;

    /**
     * 특정 날짜에 작성된 전체 게시판의 게시글 수를 조회합니다 (대시보드 집계용).
     *
     * 삭제되지 않은(deleted_at IS NULL) 게시글만 카운트합니다.
     *
     * @param  string  $date  집계 기준 날짜 (Y-m-d, 사이트 표준시)
     * @return int 해당 날짜 작성 게시글 수
     */
    public function countCreatedOnDate(string $date): int;

    /**
     * 전체 게시판에서 최신 게시글을 조회합니다 (대시보드 최신글 카드용).
     *
     * 삭제되지 않은(deleted_at IS NULL) 게시글만 최신순으로 조회하며,
     * 게시판/작성자 관계를 eager load 합니다.
     *
     * 게시판 집합(`$boardIds`)은 호출부가 **열람 권한으로** 만들어 넘긴다 — 저장소는 권한을 모른다.
     * `null` 이면 제한하지 않는다(권한을 판정하지 않는 호출부용). 관리자 대시보드는 관리 축
     * (`sirsoft-board.{slug}.admin.posts.read`)으로 만든 집합을 넘긴다(전수조사 ①).
     *
     * @param  int  $limit  조회 건수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 admin_dashboard)
     * @param  array<int, int>|null  $boardIds  열람 가능한 게시판 ID 집합 (null 이면 제한 없음)
     * @return Collection<int, Post> 최신 게시글 컬렉션
     */
    public function getRecentAcrossBoards(int $limit, ?PostQueryExtensions $extensions = null, ?array $boardIds = null): Collection;

    /**
     * 비밀글 스레드 판정용 노드 요약을 ID 로 조회합니다 (삭제 글 포함, 게시판 한정).
     *
     * @param  int  $boardId  게시판 ID
     * @param  array<int, int>  $ids  게시글 ID 목록
     * @return array<int, array{id: int, parent_id: int|null, user_id: int|null, is_secret: bool, alive: bool, has_password: bool}> 노드 요약 목록
     */
    public function findThreadNodes(int $boardId, array $ids): array;

    /**
     * 비밀글 스레드 판정용 자식 노드 요약을 부모 ID 로 조회합니다 (삭제 글 포함, 게시판 한정).
     *
     * @param  int  $boardId  게시판 ID
     * @param  array<int, int>  $parentIds  부모 게시글 ID 목록
     * @return array<int, array{id: int, parent_id: int|null, user_id: int|null, is_secret: bool, alive: bool, has_password: bool}> 노드 요약 목록
     */
    public function findThreadChildNodes(int $boardId, array $parentIds): array;

    /**
     * 회원이 이 게시판에 답변(부모가 있는 글)을 하나라도 썼는지 확인합니다 (삭제 글 제외).
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $userId  회원 ID
     * @return bool 답변 존재 여부
     */
    public function userHasReplyInBoard(int $boardId, int $userId): bool;

    /**
     * 스레드 비밀번호 검증 전용으로 글 비밀번호 해시를 조회합니다.
     *
     * 해시를 읽는 경로를 이 메서드 하나로 모은다 — 다른 조회는 해시를 싣지 않는다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  array<int, int>  $ids  게시글 ID 목록
     * @return array<int, string> 게시글 ID ⇒ 비밀번호 해시 (비밀번호 없는 글은 빠진다)
     */
    public function findPasswordHashesByIds(int $boardId, array $ids): array;

    /**
     * 글들이 속한 게시판을 바꿉니다 (글 이동, 삭제된 글 포함, 수정 시각은 그대로).
     *
     * @param  array<int, int>  $ids  게시글 ID 목록
     * @param  int  $boardId  대상 게시판 ID
     * @return int 바뀐 행 수
     *
     * @since 1.3.3
     */
    public function moveToBoard(array $ids, int $boardId): int;

    /**
     * 게시판의 글들을 삭제 여부와 무관하게 번호순으로 조회합니다 (글 이동·복사).
     *
     * @param  int  $boardId  게시판 ID
     * @param  array<int, int>  $ids  게시글 ID 목록
     * @param  bool  $lock  행을 잠글지 여부 (트랜잭션 안에서만)
     * @return Collection<int, Post> 게시글 목록
     *
     * @since 1.3.3
     */
    public function getWithTrashedByIds(int $boardId, array $ids, bool $lock = false): Collection;

    /**
     * 글 하나를 복제합니다 (글 복사 — 작성·수정 시각은 원본 그대로, 조회·스크랩·반응은 0 에서 시작).
     *
     * @param  Post  $source  원본 글
     * @param  array<string, mixed>  $overrides  바꿀 속성
     * @return Post 복제한 글
     *
     * @since 1.3.3
     */
    public function duplicate(Post $source, array $overrides): Post;

    /**
     * 글의 속성을 수정 시각을 바꾸지 않고 저장합니다 (본문 속 주소 교체·분류·비밀글 조정·개수 맞추기).
     *
     * 모델 저장을 거치므로 본문 첫 이미지 주소와 검색 색인이 함께 맞춰진다.
     *
     * @param  Post  $post  게시글
     * @param  array<string, mixed>  $attributes  바꿀 속성
     * @return Post 저장한 글
     *
     * @since 1.3.3
     */
    public function saveWithoutTouching(Post $post, array $attributes): Post;
}
