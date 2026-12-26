<?php

namespace Modules\Sirsoft\Board\Repositories;

use App\Enums\PermissionType;
use App\Helpers\PermissionHelper;
use App\Helpers\TimezoneHelper;
use App\Models\FieldDefinition;
use App\Models\FieldValue;
use App\Repositories\Concerns\FiltersByDateRange;
use App\Repositories\Concerns\PaginatesWithDeferredJoin;
use App\Search\KeywordSearch;
use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use App\Support\Query\BoundedPaginator;
use App\Support\Query\KeysetPaginator;
use App\Support\Query\PaginationLimits;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator as SimplePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\ReplyOrder;
use Modules\Sirsoft\Board\Enums\TriggerType;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\PostLink;
use Modules\Sirsoft\Board\Models\PostScrap;
use Modules\Sirsoft\Board\Models\Reaction;
use Modules\Sirsoft\Board\Repositories\Concerns\AppliesCrossBoardReadScope;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardReadScope;
use Modules\Sirsoft\Board\Support\PostBodySearchScope;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;

/**
 * 게시글 Repository
 *
 * 게시글 데이터 접근 계층을 담당합니다.
 */
class PostRepository implements PostRepositoryInterface
{
    use AppliesCrossBoardReadScope;
    use ChecksBoardPermission;
    use FiltersByDateRange;
    use FormatsBoardDate;
    use PaginatesWithDeferredJoin;

    /**
     * PostRepository 생성자
     */
    public function __construct() {}

    /**
     * 게시판의 게시글 목록을 페이지네이션하여 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 항목 수 (일반 게시글 기준)
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  Board|null  $board  게시판 모델 (이미 조회된 경우 전달하여 중복 쿼리 방지)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 list·notice·reply — 없으면 지금과 같다)
     * @return Paginator 페이지네이션된 게시글 목록 (simplePaginate — COUNT 쿼리 제거)
     */
    public function paginate(string $slug, array $filters = [], int $perPage = 15, bool $withTrashed = false, ?Board $board = null, ?PostQueryExtensions $extensions = null): Paginator
    {
        $currentPage = $filters['page'] ?? request()->input('page', 1);

        // 목록 전용 컬럼: content(본문 HTML) 제외 → content_preview로 대체
        $listColumns = [
            'id', 'board_id', 'user_id', 'parent_id', 'category',
            'title', 'author_name', 'content_mode', 'content_thumbnail_url',
            'is_notice', 'is_secret', 'status', 'depth',
            'view_count', 'comments_count', 'replies_count', 'attachments_count',
            // 목록의 반응 수는 이 캐시 컬럼의 합이다 — 빼면 목록에서만 항상 0 이 된다
            // (2026-09-16 실측: 상세는 {1:1} 인데 목록은 reaction_total 0).
            'reaction_counts',
            'trigger_type', 'ip_address', 'created_at', 'updated_at', 'deleted_at',
            DB::raw('SUBSTRING(content, 1, 200) as content_preview_raw'),
        ];

        // buildSortedPostList를 사용하여 페이지네이션된 목록 조회
        // attachments, board 제거 — 목록에서는 has_attachment(attachments_count) 사용, board는 Controller에서 전달
        return $this->buildSortedPostList(
            slug: $slug,
            columns: $listColumns,
            withTrashed: $withTrashed,
            relations: ['user', 'user.avatarAttachment', 'thumbnailAttachment'],
            withCount: [],
            filters: $filters,
            perPage: $perPage,
            currentPage: $currentPage,
            board: $board,
            extensions: $extensions,
        );
    }

    /**
     * 회원 필터가 걸린 목록인지 반환합니다.
     *
     * 걸려 있으면 목록과 총 건수는 원글 단위가 아니라 「그 회원이 쓴 글」(원글·답변글·공지) 단위다.
     *
     * @param  array<string, mixed>  $filters  필터 조건
     * @return bool 회원 필터 목록 여부
     */
    private function isMemberOnlyList(array $filters): bool
    {
        return ! empty($filters['user_id']);
    }

    /**
     * 쿼리에 필터를 적용합니다.
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  array  $filters  필터 조건
     * @return void 반환값 없음
     */
    private function applyFilters($query, array $filters): void
    {
        // 검색
        if (! empty($filters['search'])) {
            // FULLTEXT 와 LIKE 는 이스케이프 규칙이 다르다. LIKE 용으로 이스케이프한 문자열을
            // MATCH 에 그대로 넘기면 백슬래시가 검색어의 일부로 들어간다.
            $rawKeyword = (string) $filters['search'];
            $likeKeyword = $this->escapeLikeKeyword($rawKeyword);
            $searchField = $filters['search_field'] ?? 'all';
            // 회원 이메일로 작성자를 찾는 것은 관리자 목록만 — 공개 목록은 응답에서 이메일을 빼므로(작성자 이메일
            // 비노출) 검색으로 이메일을 맞혀 보는 길도 닫는다(2026-10-07 실측: `m2@exa` 로 그 회원의 글이 걸렸다).
            $searchAuthorEmail = ! empty($filters['search_author_email']);

            $replyRootIds = $filters['reply_match_root_ids'] ?? [];
            $authorBoard = $filters['author_board'] ?? null;
            $bodyScope = $this->bodySearchScope($filters);
            $postField = $filters['search_post_field'] ?? null;

            $query->where(function ($q) use ($rawKeyword, $likeKeyword, $searchField, $searchAuthorEmail, $replyRootIds, $authorBoard, $bodyScope, $postField) {
                $this->applyKeywordCondition($q, $rawKeyword, $likeKeyword, $searchField, $searchAuthorEmail, $bodyScope, $authorBoard, $postField);

                // 관리자 목록 — 답글이 걸린 원글도 결과로 센다(목록은 원글 아래 답글 줄을 이어 그린다)
                if ($replyRootIds !== []) {
                    $q->orWhereIn('id', $replyRootIds);
                }
            });
        }

        // 상태 필터
        if (! empty($filters['status'])) {
            if ($filters['status'] === 'secret') {
                // 비밀글 필터
                $query->where('is_secret', true);
            } else {
                // 일반 상태 필터 (published, blinded, deleted)
                $query->where('status', $filters['status']);
            }
        }

        // 분류 필터
        if (isset($filters['category']) && $filters['category'] !== '' && $filters['category'] !== null) {
            if ($filters['category'] === 'unclassified') {
                // 미분류: category가 NULL/빈 문자열이거나, 게시판 설정에 등록되지 않은 분류
                $boardCategories = $filters['board_categories'] ?? [];
                $query->where(function ($q) use ($boardCategories) {
                    $q->whereNull('category')->orWhere('category', '');
                    if (! empty($boardCategories)) {
                        $q->orWhereNotIn('category', $boardCategories);
                    }
                });
            } else {
                $query->where('category', $filters['category']);
            }
        }

        // 공지사항 필터
        if (isset($filters['is_notice'])) {
            $query->where('is_notice', $filters['is_notice']);
        }

        // 작성자 필터
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        // 작성일 필터 (시작일~종료일, 시작일~, ~종료일 모두 가능). 목록은 작성일을 보는 사람의
        // 시간대로 그리므로 그 시간대의 하루로 자른다(UTC 하루면 한국 시간 새벽 글이 전날로 빠진다).
        $this->applyViewerDateRangeFilter(
            $query,
            'created_at',
            $filters['created_at_from'] ?? null,
            $filters['created_at_to'] ?? null
        );
    }

    /**
     * 검색어가 본문으로 걸려도 되는 범위를 필터에서 꺼냅니다.
     *
     * 서비스가 화면(사용자·관리자)과 권한에 맞춰 싣는다. 싣지 않은 호출은 비회원과 같은 가장 좁은 범위로 본다.
     *
     * @param  array<string, mixed>  $filters  필터 (`body_search_scope`)
     * @return PostBodySearchScope 본문 검색 범위
     */
    private function bodySearchScope(array $filters): PostBodySearchScope
    {
        $scope = $filters['body_search_scope'] ?? null;

        return $scope instanceof PostBodySearchScope ? $scope : new PostBodySearchScope(null);
    }

    /**
     * 검색어 조건을 쿼리에 붙입니다 (원글 목록 검색과 답글 매칭이 함께 쓴다).
     *
     * 본문으로 걸리는 것은 그 본문을 볼 수 있는 사람만이다 — 남의 비밀글·블라인드 글은 제목으로만 걸리고 본문까지는 내 글과
     * 권한자만 걸린다(본문 검색으로 글의 존재와 본문 낱말을 맞혀 볼 수 있었다 — KVE-2026-3719).
     *
     * @param  Builder  $q  where 묶음 쿼리
     * @param  string  $rawKeyword  원 검색어 (FULLTEXT 용)
     * @param  string  $likeKeyword  LIKE 이스케이프한 검색어
     * @param  string  $searchField  검색 대상 (all|title_content|title|content|author|author_name|field:{글 추가 항목 키})
     * @param  bool  $searchAuthorEmail  작성자 검색이 회원 이메일까지 찾는지 (관리자 목록만)
     * @param  PostBodySearchScope  $scope  검색어가 본문으로 걸려도 되는 범위
     * @param  Board|int|null  $board  게시판 (사용자 화면의 작성자 검색이 이 게시판의 표시 이름 설정을 따른다)
     * @param  FieldDefinition|null  $postField  검색 대상이 글 추가 항목일 때 그 항목
     * @return void 반환값 없음
     */
    private function applyKeywordCondition($q, string $rawKeyword, string $likeKeyword, string $searchField, bool $searchAuthorEmail, PostBodySearchScope $scope, Board|int|null $board = null, ?FieldDefinition $postField = null): void
    {
        $viewerId = $scope->viewerId;

        // 글 추가 항목 검색 — 고른 항목 하나의 값으로만 찾는다
        if (PostFields::queryKey($searchField) !== null) {
            $this->applyPostFieldCondition($q, $rawKeyword, $postField, $scope);

            return;
        }

        // 제목+내용 검색: FULLTEXT 활용 (all, title_content)
        // 코어 헬퍼를 거쳐야 BOOLEAN MODE 연산자(+ - * " 등) 입력이 500 이 되지 않는다.
        if ($searchField === 'all' || $searchField === 'title_content') {
            if ($scope->bodyDenied) {
                // 글 읽기 권한이 없는 열람자(목록 보기만) — 본문으로는 찾지 못하고 제목으로만 찾는다(1.3.3 S9)
                $q->orWhere('title', 'like', "%{$likeKeyword}%");
            } elseif ($scope->isUnrestricted()) {
                KeywordSearch::apply($q, ['title', 'content'], $rawKeyword, 'or');
            } else {
                $q->orWhere(function ($w) use ($rawKeyword, $likeKeyword, $viewerId, $scope) {
                    // 읽을 수 있는 게시판(읽기 범위 포함)의 열린 글 — 제목·본문 FULLTEXT 그대로
                    $w->where(function ($open) use ($rawKeyword, $scope) {
                        $scope->whereOpenReadable($open);
                        KeywordSearch::apply($open, ['title', 'content'], $rawKeyword, 'and');
                    });
                    // 비밀글·블라인드 글·삭제된 글과 읽기 범위 밖 글 — 제목으로는 걸리고(제목 공개 정책), 본문까지는 내 글만
                    $w->orWhere(function ($closed) use ($rawKeyword, $likeKeyword, $viewerId, $scope) {
                        $closed->whereNot(fn ($open) => $scope->whereOpenReadable($open))->where(function ($s) use ($rawKeyword, $likeKeyword, $viewerId) {
                            $s->where('title', 'like', "%{$likeKeyword}%");
                            if ($viewerId !== null) {
                                $s->orWhere(function ($mine) use ($rawKeyword, $viewerId) {
                                    $mine->where('user_id', $viewerId);
                                    KeywordSearch::apply($mine, ['title', 'content'], $rawKeyword, 'and');
                                });
                            }
                        });
                    });
                });
            }
        }

        // 단일 컬럼 검색 (title / content)
        // board_posts 에는 (title, content) 복합 FULLTEXT 만 있어 단일 컬럼 MATCH 가
        // 불가능하다 — KeywordSearch 를 단일 컬럼으로 부르면 인덱스를 타지 못하므로 LIKE 를 쓴다.
        if ($searchField === 'title') {
            $q->orWhere('title', 'like', "%{$likeKeyword}%");
        }

        if ($searchField === 'content') {
            if ($scope->isUnrestricted()) {
                $q->orWhere('content', 'like', "%{$likeKeyword}%");
            } else {
                $q->orWhere(function ($w) use ($likeKeyword, $scope) {
                    $w->where('content', 'like', "%{$likeKeyword}%");
                    $scope->whereReadable($w);
                });
            }
        }

        // 작성자 검색 — 화면에 보이는 이름으로 찾는다
        if ($searchField === 'all' || $searchField === 'author' || $searchField === 'author_name') {
            $displayNames = app(BoardDisplayNames::class);

            if ($searchAuthorEmail) {
                // 관리자 목록: 회원은 이름과 닉네임을 모두, 비회원은 입력한 이름을 찾는다. 회원 이메일로도 찾는다.
                $displayNames->applyAdminSearch($q, $rawKeyword, ['guest_column' => 'author_name', 'boolean' => 'or']);
                $q->orWhereHas('user', fn ($uq) => $uq->where('email', 'like', "%{$likeKeyword}%"));
            } else {
                // 사용자 화면: 회원은 그 게시판에서 보이는 종류의 값만 찾는다(닉네임 게시판에서 실명으로 찾지 못한다).
                // 비회원 글(회원 번호가 없는 글)은 입력한 이름을 찾는다.
                $displayNames->applySearch($q, $rawKeyword, $board, [
                    'guest_column' => 'author_name',
                    'user_key' => 'user_id',
                    'boolean' => 'or',
                ]);
            }
        }
    }

    /**
     * 글 추가 항목 하나의 값으로 글을 찾는 조건을 붙입니다.
     *
     * 항목 값은 글 내용이라 본문과 같은 범위로만 걸린다 — 볼 수 없는 비밀글·블라인드 글·삭제된 글은 값으로도 걸리지 않는다
     * (걸리면 응답에서 값을 가려도 검색 결과만으로 값을 맞혀 볼 수 있다, KVE-2026-3719).
     *
     * @param  Builder  $q  where 묶음 쿼리
     * @param  string  $keyword  원 검색어
     * @param  FieldDefinition|null  $definition  항목 (없으면 결과 없음)
     * @param  PostBodySearchScope  $scope  본문으로 걸려도 되는 범위
     * @return void 반환값 없음
     */
    private function applyPostFieldCondition($q, string $keyword, ?FieldDefinition $definition, PostBodySearchScope $scope): void
    {
        if ($definition === null) {
            $q->whereRaw('1 = 0');

            return;
        }

        $values = (new FieldValue)->getTable();
        $posts = (new Post)->getTable();

        $q->orWhere(function ($w) use ($keyword, $definition, $scope, $values, $posts) {
            $w->whereExists(function ($sub) use ($keyword, $definition, $values, $posts) {
                $sub->selectRaw('1')
                    ->from($values)
                    ->whereColumn("{$values}.owner_id", "{$posts}.id")
                    ->where("{$values}.owner_type", PostFields::OWNER_POST)
                    ->where("{$values}.field_definition_id", $definition->id)
                    ->where(function ($match) use ($keyword, $definition, $values) {
                        if (in_array($definition->type, ['choice', 'boolean'], true)) {
                            // 값 칸에는 선택지의 영문 값이 있다 — 화면에 보이는 이름으로 찾은 값과 대조한다. 「기타」로 직접 적은 글자는
                            // 글 값 칸에 있다
                            $match->whereIn("{$values}.value_index", app(PostFields::class)->optionValuesMatching($definition, $keyword));
                            if ($definition->type === 'choice') {
                                $match->orWhere("{$values}.value_text", 'like', '%'.$this->escapeLikeKeyword($keyword).'%');
                            }

                            return;
                        }

                        // 숫자는 화면에 천 단위 쉼표가 붙어 보이므로 쉼표를 뺀 검색어로 찾는다
                        $needle = $definition->type === 'number' ? str_replace(',', '', $keyword) : $keyword;
                        $match->where("{$values}.value_index", 'like', '%'.$this->escapeLikeKeyword(mb_strtolower($needle)).'%')
                            ->orWhere("{$values}.value_text", 'like', '%'.$this->escapeLikeKeyword($needle).'%');
                    });
            });

            $scope->whereReadable($w);
        });
    }

    /**
     * 글 추가 항목 값으로 정렬하는 식을 반환합니다 (값이 없는 글은 NULL).
     *
     * 볼 수 없는 비밀글·블라인드 글·삭제된 글은 값 없는 글로 다룬다 — 값대로 놓으면 응답에서 값을 가려도 앞뒤 글의 값으로
     * 가린 값을 알 수 있다(선택 항목이면 어느 묶음에 놓였는지가 곧 값이다). 범위는 항목 값 검색과 같다(KVE-2026-3719).
     *
     * @param  FieldDefinition  $definition  정렬 기준 항목
     * @param  PostBodySearchScope  $scope  본문을 볼 수 있는 글의 범위
     * @return Expression 정렬 식
     */
    private function postFieldSortExpression(FieldDefinition $definition, PostBodySearchScope $scope): Expression
    {
        $posts = (new Post)->getTable();

        $value = (new FieldValue)->getConnection()->query()
            ->from((new FieldValue)->getTable(), 'pf_fv')
            ->select('pf_fv.'.PostFields::SORT_COLUMNS[$definition->type])
            ->where('pf_fv.field_definition_id', (int) $definition->id)
            ->where('pf_fv.owner_type', PostFields::OWNER_POST)
            ->whereColumn('pf_fv.owner_id', "{$posts}.id")
            ->limit(1);
        $scope->whereReadable($value, "{$posts}.");

        // 묶이는 값은 항목 번호, 조회자 번호, 코드의 상수뿐이라 값을 넣은 SQL 을 식으로 쓴다
        return DB::raw('('.$value->toRawSql().')');
    }

    /**
     * 필터에서 정렬 기준 항목을 꺼냅니다.
     *
     * @param  array<string, mixed>  $filters  필터 (`order_by`, 서비스가 찾아 둔 `order_field`)
     * @return FieldDefinition|null 정렬 기준 항목 (항목 정렬이 아니면 null)
     */
    private function orderFieldOf(array $filters): ?FieldDefinition
    {
        $definition = $filters['order_field'] ?? null;

        return $definition instanceof FieldDefinition
            && isset(PostFields::SORT_COLUMNS[$definition->type])
            && PostFields::queryKey($filters['order_by'] ?? null) === $definition->key
                ? $definition
                : null;
    }

    /**
     * 작성자순 정렬과 이전 글, 다음 글 조회가 쓰는 표시 이름 영역을 반환합니다.
     *
     * 서비스가 `author_area` 를 주면 그 값, 없으면 관리자 목록 표식(`search_author_email`)으로 가른다.
     *
     * @param  array<string, mixed>  $filters  필터
     * @return string 영역 키
     */
    private function authorArea(array $filters): string
    {
        $area = $filters['author_area'] ?? null;
        if (is_string($area) && $area !== '') {
            return $area;
        }

        return ! empty($filters['search_author_email']) ? BoardDisplayNames::AREA_ADMIN : BoardDisplayNames::AREA_POSTS;
    }

    /**
     * 작성자순 정렬 식을 반환합니다 (화면에 보이는 이름 순서).
     *
     * 회원 글은 그 영역에서 보이는 종류의 값(없으면 대체 종류의 값), 비회원 글은 입력한 이름으로 자리를 잡는다.
     * 인덱스를 타지 못하는 정렬이라 그 게시판의 원글 전체를 훑는다.
     *
     * @param  Builder  $query  글 쿼리
     * @param  array<string, mixed>  $filters  필터 (`author_area`, `search_author_email`)
     * @param  Board|int|null  $board  게시판
     * @return Expression 정렬 식
     */
    private function authorSortExpression(Builder $query, array $filters, Board|int|null $board): Expression
    {
        $table = (new Post)->getTable();

        return app(BoardDisplayNames::class)->sortExpression(
            $query,
            $this->authorArea($filters),
            $board,
            $table.'.user_id',
            $table.'.author_name',
        );
    }

    /**
     * 검색어에 걸린 답글이 달린 맨 위 원글 ID 를 구합니다 (관리자 목록 답글 검색).
     *
     * 관리자 목록은 원글 한 줄 아래 그 답글 줄을 이어 그리고 페이지·총 건수를 원글 단위로 센다. 그래서 답글이
     * 걸리면 답글 자체가 아니라 그 답글이 달린 맨 위 원글을 결과로 세고, 원글 아래 답글 줄은 종전처럼 함께 보인다
     * (7.1.0 실측). 목록 쿼리와 총 건수 쿼리가 같은 ID 를 써야 페이지와 건수가 맞는다.
     * 답글 매칭에는 글 읽기 권한 범위를 걸지 않는다 — 결과가 되는 원글이 범위 검사를 받고, 범위 안 원글의 답글 줄은
     * 검색과 무관하게 이미 모두 보인다. 다만 답글 **본문**은 목록 검색과 같은 본문 검색 범위로만 걸린다.
     *
     * @param  int|null  $boardId  게시판 ID
     * @param  array  $filters  필터 (search, search_field, search_author_email, body_search_scope)
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부 (목록과 같게)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 reply — 확장이 숨긴 답글은 원글을 끌어오지 않는다)
     * @return array<int, int> 맨 위 원글 ID
     */
    private function resolveReplyMatchRootIds(?int $boardId, array $filters, bool $withTrashed, ?PostQueryExtensions $extensions = null): array
    {
        $rawKeyword = (string) $filters['search'];
        $likeKeyword = $this->escapeLikeKeyword($rawKeyword);
        $searchField = $filters['search_field'] ?? 'all';
        $searchAuthorEmail = ! empty($filters['search_author_email']);
        $bodyScope = $this->bodySearchScope($filters);
        $postField = $filters['search_post_field'] ?? null;

        $replyQuery = Post::query()
            ->where('board_id', $boardId)
            ->whereNotNull('parent_id')
            ->where(function ($q) use ($rawKeyword, $likeKeyword, $searchField, $searchAuthorEmail, $bodyScope, $boardId, $postField) {
                $this->applyKeywordCondition($q, $rawKeyword, $likeKeyword, $searchField, $searchAuthorEmail, $bodyScope, $boardId, $postField);
            });

        if ($withTrashed) {
            $replyQuery->withTrashed();
        }

        $extensions?->apply('reply', $replyQuery);

        // 걸린 답글 수에 상한을 둔다 — 흔한 낱말이 답글 전량에 걸려도 한 번에 메모리로 올리지 않는다
        $cap = PaginationLimits::resultCap('board.posts');
        if ($cap !== null) {
            $replyQuery->limit($cap);
        }

        $current = $replyQuery->pluck('parent_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        // 부모를 따라 맨 위 원글까지 올라간다(깊이마다 한 번). 오염된 데이터(순환)에서도 끝나도록 본 ID 는 다시 보지 않는다.
        $roots = [];
        $seen = [];
        while ($current !== []) {
            $rows = Post::withTrashed()
                ->where('board_id', $boardId)
                ->whereIn('id', $current)
                ->get(['id', 'parent_id']);

            $next = [];
            foreach ($rows as $row) {
                $id = (int) $row->id;
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                if ($row->parent_id === null) {
                    $roots[$id] = $id;
                } else {
                    $next[] = (int) $row->parent_id;
                }
            }

            $current = array_values(array_filter(array_unique($next), fn ($id) => ! isset($seen[$id])));
        }

        return array_values($roots);
    }

    /**
     * 게시글을 생성합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $data  게시글 생성 데이터
     * @return Post 생성된 게시글 모델
     */
    public function create(string $slug, array $data): Post
    {
        return Post::create($data);
    }

    /**
     * ID로 게시글을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return Post|null 게시글 모델 (없으면 null)
     */
    public function find(string $slug, int $id): ?Post
    {
        $board = Board::where('slug', $slug)->first();

        return Post::withTrashed()->with(['user'])->where('board_id', $board?->id)->find($id);
    }

    /**
     * ID로 게시글을 조회하며, 없으면 예외를 발생시킵니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return Post 게시글 모델
     *
     * @throws ModelNotFoundException
     */
    public function findOrFail(string $slug, int $id): Post
    {
        $board = Board::where('slug', $slug)->firstOrFail();

        return Post::withTrashed()->with(['user'])->where('board_id', $board->id)->findOrFail($id);
    }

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
    public function update(string $slug, int $id, array $data): Post
    {
        $post = $this->findOrFail($slug, $id);
        $post->update($data);

        return $post->fresh();
    }

    /**
     * 게시글을 삭제합니다 (소프트 삭제).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return bool 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function delete(string $slug, int $id): bool
    {
        $post = $this->findOrFail($slug, $id);

        return $post->delete();
    }

    /**
     * 게시글을 영구 삭제합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @return bool 영구 삭제 성공 여부
     *
     * @throws ModelNotFoundException
     */
    public function forceDelete(string $slug, int $id): bool
    {
        $post = $this->findOrFail($slug, $id);

        return $post->forceDelete();
    }

    /**
     * 게시글 상태를 변경합니다 (블라인드/삭제/복원).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  string  $status  변경할 상태 (published/blinded/deleted)
     * @param  array  $actionLog  작업 이력 데이터
     * @param  string|null  $triggerType  트리거 유형 (admin, report 등)
     * @return Post 상태가 변경된 게시글 모델
     *
     * @throws ModelNotFoundException
     */
    public function updateStatus(string $slug, int $id, string $status, array $actionLog, ?string $triggerType = null): Post
    {
        $post = $this->findOrFail($slug, $id);

        // 기존 작업 이력 가져오기
        $actionLogs = $post->action_logs ?? [];
        $actionLogs[] = $actionLog;

        $updateData = [
            'status' => $status,
            'action_logs' => $actionLogs,
        ];

        // trigger_type이 지정된 경우 함께 업데이트
        if ($triggerType !== null) {
            $updateData['trigger_type'] = $triggerType;
        }

        $post->update($updateData);

        // deleted → published 또는 deleted → blinded 변경 시 deleted_at 복원
        if ($status !== 'deleted' && $post->trashed()) {
            $post->restore();
        }

        $post->refresh();

        return $post;
    }

    /**
     * 조회수를 증가시킵니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  게시글 ID
     * @param  int|null  $boardId  게시판 ID (전달 시 슬러그 재조회 생략)
     * @return int 증가된 조회수
     */
    public function incrementViewCount(string $slug, int $id, ?int $boardId = null): int
    {
        // 상세 화면은 이미 게시판을 조회한 뒤 여기로 온다. 슬러그로 다시 찾으면 같은 요청에서
        // 게시판을 두 번 읽는다 — 호출자가 알고 있으면 그대로 받는다.
        if ($boardId === null) {
            $boardId = Board::where('slug', $slug)->value('id');
        }

        // 조회수는 읽는 사람의 행동이지 글을 고친 것이 아니다 — Eloquent 빌더의 increment 는
        // updated_at 을 함께 올려, 글을 열기만 해도 수정 시각(사이트맵 lastmod 포함)이 바뀌었다.
        // 쿼리 빌더(toBase)로 올려 수정 시각을 건드리지 않는다.
        Post::where('board_id', $boardId)
            ->where('id', $id)
            ->toBase()
            ->increment('view_count');

        // 증가된 값만 필요하다. find() 는 게시판을 또 찾고 user 관계까지 적재하므로
        // 조회수 하나 읽자고 쓰기에는 과하다.
        return (int) (Post::withTrashed()
            ->where('board_id', $boardId)
            ->where('id', $id)
            ->value('view_count') ?? 0);
    }

    /**
     * 해당 게시판의 게시글이 공지글인지 경량 조회합니다.
     *
     * 존재하지 않으면 null을 반환합니다. trashed(`deleted_at`) 여부는 고려하지 않으며
     * 스코프/권한 체크를 수행하지 않습니다.
     *
     * @param  int  $id  게시글 ID
     * @param  int  $boardId  게시판 ID
     * @return bool|null 공지 여부 또는 미존재 시 null
     */
    public function isNotice(int $id, int $boardId): ?bool
    {
        $value = Post::withTrashed()
            ->where('id', $id)
            ->where('board_id', $boardId)
            ->value('is_notice');

        return $value === null ? null : (bool) $value;
    }

    /**
     * navigation 판별용 게시글 메타(카테고리·부모 ID)를 경량 조회합니다.
     *
     * isNotice 와 동일하게 trashed 포함, 스코프/권한 체크 없이 조회합니다.
     *
     * @param  int  $id  게시글 ID
     * @param  int  $boardId  게시판 ID
     * @return array{category: string|null, parent_id: int|null}|null 메타 또는 미존재 시 null
     */
    public function getNavigationMeta(int $id, int $boardId): ?array
    {
        $row = Post::withTrashed()
            ->where('id', $id)
            ->where('board_id', $boardId)
            ->first(['category', 'parent_id']);

        if ($row === null) {
            return null;
        }

        return [
            'category' => $row->category,
            'parent_id' => $row->parent_id !== null ? (int) $row->parent_id : null,
        ];
    }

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
    public function updateStatusBulk(string $slug, int $id, array $updates): Post
    {
        $board = Board::where('slug', $slug)->firstOrFail();

        $post = Post::withTrashed()->where('board_id', $board->id)->findOrFail($id);

        // action_log가 있으면 기존 이력에 추가
        if (isset($updates['action_log'])) {
            $actionLogs = $post->action_logs ?? [];
            $actionLogs[] = $updates['action_log'];
            $updates['action_logs'] = $actionLogs;
            unset($updates['action_log']);
        }

        // trigger_type 컬럼에 저장 (action_log 내 trigger 값 사용)
        if (isset($updates['trigger_type'])) {
            // trigger_type은 그대로 update에 포함됨
        }

        // deleted_at 처리 (SoftDeletes)
        $shouldDelete = isset($updates['deleted_at']) && $updates['deleted_at'] !== null;
        $shouldRestore = isset($updates['deleted_at']) && $updates['deleted_at'] === null;

        // deleted_at은 update에서 제외 (별도 처리)
        unset($updates['deleted_at']);

        // 상태 및 기타 필드 업데이트
        $post->update($updates);

        // SoftDelete 처리
        if ($shouldDelete && ! $post->trashed()) {
            $post->delete();
        } elseif ($shouldRestore && $post->trashed()) {
            $post->restore();
        }

        return $post->fresh();
    }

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
    public function findWithCounts(string $slug, int $id, ?int $boardId = null, ?Board $board = null, ?PostQueryExtensions $extensions = null): ?Post
    {
        // 호출자가 이미 손에 쥔 Board 를 넘기면 그 인스턴스를 그대로 쓴다.
        // $board 는 아래 답글 로딩에서 참조하므로 어느 경로로 오든 정의돼 있어야 한다
        // (초기화가 없으면 boardId 를 받은 경로에서 미정의 변수 경고가 난다).
        $boardId = $board?->id ?? $boardId;

        if (! $boardId) {
            $board = Board::where('slug', $slug)->first();
            $boardId = $board?->id;
        }

        // 관리 권한자는 삭제된 게시글의 하위 데이터(답글/첨부)까지 열람 가능.
        // 첨부 eager load 클로저에서도 동일 권한 기준으로 cascade 삭제분을 포함하기 위해
        // 조회 이전에 권한을 계산한다 (댓글의 권한 기반 withTrashed 와 비대칭 제거).
        $hasDeletePermission = $this->checkBoardPermission($slug, 'admin.control')
            || $this->checkBoardPermission($slug, 'admin.manage')
            || $this->checkBoardPermission($slug, 'manager', PermissionType::User);

        // Board 를 이미 받았으면 관계로 같은 행을 다시 읽지 않는다 (조회 후 setRelation 으로 부착).
        $relations = $board ? ['user', 'user.avatarAttachment'] : ['user', 'user.avatarAttachment', 'board'];

        $post = Post::withTrashed()
            ->where('board_id', $boardId)
            ->with([
                ...$relations,
                // 글 링크 — 응답에 실을지는 PostResource 가 게시판 링크 사용·본문 게이트로 판정한다
                'links',
                'parent' => function ($query) {
                    $query->withTrashed()
                        ->with('user');
                },
                'attachments' => function ($query) use ($boardId, $hasDeletePermission) {
                    $query->where('board_id', $boardId);
                    // 관리 권한자는 게시글 삭제로 cascade soft delete 된 첨부까지 조회한다.
                    // 단, 사용자가 글 삭제 전에 직접 지운 첨부(trigger_type='user' 등)는 제외하고
                    // cascade 분만 포함한다 (살아있는 것 + cascade 만). 댓글의 cascade-only 노출과 일관.
                    if ($hasDeletePermission) {
                        $query->withTrashed()
                            ->where(function ($q) {
                                $q->whereNull('deleted_at')
                                    ->orWhere('trigger_type', TriggerType::Cascade->value);
                            });
                    }
                },
            ])
            ->find($id);

        // 모든 하위 답글을 재귀적으로 로드하여 트리 구조로 설정
        if ($post) {
            // 호출자가 넘긴 Board 는 관계로 적재하지 않았으므로 여기서 부착한다.
            if ($board) {
                $post->setRelation('board', $board);
            }

            // loadAllDescendantReplies는 board_id만 필요하므로 Board 모델 대신 조회된 board 사용
            $board = $board ?? $post->board;
            $allReplies = $this->loadAllDescendantReplies($post->id, $board, $hasDeletePermission, $extensions);
            $post->setRelation('replies', $allReplies);
        }

        return $post;
    }

    /**
     * 특정 게시글의 모든 하위 답글을 재귀적으로 로드합니다.
     *
     * 직접 자식뿐 아니라 손자, 증손자 등 모든 후손 답글을 한 번의 쿼리로 가져온 후
     * 트리 구조(직접 자식만)로 필터링하여 반환합니다.
     *
     * @param  int  $postId  부모 게시글 ID
     * @param  Board|null  $board  게시판 모델
     * @param  bool  $withTrashed  삭제된 답글 포함 여부 (관리자 권한 시 true)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 thread — 확장이 숨긴 답글 아래 답글은 이어 읽지 않는다)
     * @return \Illuminate\Database\Eloquent\Collection 직접 자식 답글 (각 답글에 하위 replies 관계 설정됨)
     */
    private function loadAllDescendantReplies(int $postId, ?Board $board, bool $withTrashed = false, ?PostQueryExtensions $extensions = null): \Illuminate\Database\Eloquent\Collection
    {
        // 모든 하위 답글을 한 번에 가져오기 (재귀 쿼리 대신 반복 방식)
        $allReplies = collect();
        $parentIds = [$postId];
        // 방문 기록 — 저장된 parent_id 순환(A ↔ B, 이전·직접 수정으로만 생긴다)이 있으면 상세를 연 글이 그 순환 안일 때
        // 같은 글을 끝없이 다시 읽어 메모리를 고갈시킨다(형제 CommentRepository::addRepliesRecursively 와 같은 가드).
        $seen = [$postId => true];
        // 형제 답변 순서 — 목록과 같은 게시판 설정 「답변 순서」를 따른다. 정렬을 걸지 않으면 글 보기의
        // 답변글 모음만 늘 등록순이라, 최신순으로 둔 게시판에서 목록과 글 보기의 순서가 어긋난다.
        $replyDirection = $this->replyOrderDirection($board);

        while (! empty($parentIds)) {
            $query = Post::query()
                ->whereIn('parent_id', $parentIds)
                ->when($board, fn ($q) => $q->where('board_id', $board->id))
                ->orderBy('id', $replyDirection)
                // 답글 카드도 첨부 목록을 그린다 — 관계가 없으면 PostResource 가 attachments 를 null 로
                // 내려 「첨부파일 (n)」을 펼쳐도 빈 칸이 된다(ReplyAttachmentSerializationTest).
                // 부모 글의 첨부 적재와 같은 규칙: 같은 게시판, 관리 권한자는 cascade 삭제분까지.
                ->with([
                    'user',
                    'attachments' => function ($query) use ($board, $withTrashed) {
                        if ($board) {
                            $query->where('board_id', $board->id);
                        }
                        if ($withTrashed) {
                            $query->withTrashed()
                                ->where(function ($q) {
                                    $q->whereNull('deleted_at')
                                        ->orWhere('trigger_type', TriggerType::Cascade->value);
                                });
                        }
                    },
                ]);

            if ($withTrashed) {
                $query->withTrashed();
            }

            $extensions?->apply('thread', $query);

            $batch = $query->get()->reject(fn (Post $row): bool => isset($seen[$row->id]))->values();

            if ($batch->isEmpty()) {
                break;
            }

            foreach ($batch as $row) {
                $seen[$row->id] = true;
            }

            $allReplies = $allReplies->merge($batch);
            $parentIds = $batch->pluck('id')->toArray();
        }

        // 트리 구조로 조합: 각 답글에 하위 replies 관계 설정
        $grouped = $allReplies->groupBy('parent_id');

        foreach ($allReplies as $reply) {
            $children = $grouped->get($reply->id, collect());
            $reply->setRelation('replies', $children);

            // 답변 글에도 같은 게시판을 붙인다 — 관계가 없으면 Post::isNew() 가 게시판의 「신규 게시글 표시 기간」
            // 대신 기본 24시간으로 판정해, 표시 기간 0 게시판에서도 답변 글에만 New 가 붙었다(원글은 붙지 않음).
            // 이미 조회한 단일 Board 를 공유 주입하므로 쿼리는 늘지 않는다.
            if ($board) {
                $reply->setRelation('board', $board);
            }
        }

        // 직접 자식만 반환 (PostResource에서 재귀적으로 replies를 직렬화)
        return new \Illuminate\Database\Eloquent\Collection(
            $grouped->get($postId, collect())->all()
        );
    }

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
    public function countNormalPosts(string $slug, array $filters = [], bool $withTrashed = false, ?PostQueryExtensions $extensions = null): BoundedCount
    {
        $board = Board::where('slug', $slug)->first();

        // 권한 스코프 필터링용 permission identifier (Service에서 컨텍스트 기반으로 전달)
        $scopePermission = $filters['scope_permission'] ?? "sirsoft-board.{$slug}.admin.posts.read";
        unset($filters['scope_permission']);

        $query = Post::query()
            ->where('board_id', $board?->id);

        // 회원 필터가 걸리면 「그 회원이 쓴 글」 전부(원글·답변글·공지)를 센다 — 목록(buildSortedPostList)과 같은 집합
        if (! $this->isMemberOnlyList($filters)) {
            $query->where('is_notice', false)  // 공지글 제외
                ->whereNull('parent_id');    // 원글만 (답글 제외)
        }

        // 권한 스코프 필터링
        PermissionHelper::applyPermissionScope($query, $scopePermission);

        if ($withTrashed) {
            $query->withTrashed();
        }

        // 작성자 검색이 이 게시판의 표시 이름 설정을 따르게 한다 (목록과 같은 조건이어야 건수가 맞는다)
        $filters['author_board'] = $board;

        // 관리자 목록은 답글에 걸린 검색어도 그 원글로 센다 — 목록(buildSortedPostList)과 같은 ID 를 쓴다
        if (! empty($filters['search_replies']) && ! empty($filters['search'])) {
            $filters['reply_match_root_ids'] = $this->resolveReplyMatchRootIds($board?->id, $filters, $withTrashed, $extensions);
        }

        // 필터 적용
        $this->applyFilters($query, $filters);

        // 확장 조건은 코어 조건을 다 건 뒤에 붙인다 — 확장은 결과를 좁히기만 한다
        $extensions?->apply('count', $query);

        // 총 건수는 상한까지만 센다. 검색어가 걸린 목록은 매칭 수가 데이터 증가에 비례하고,
        // 이 값은 목록 화면이 열릴 때마다 계산된다. 상한 이하면 지금과 값이 같고, 초과할
        // 때만 "이상" 으로 보고한다 — 페이지 이동은 simplePaginate 의 per_page + 1 실측이
        // 담당하므로 상한과 무관하게 끝까지 열려 있다.
        return BoundedPaginator::count($query, PaginationLimits::resultCap('board.posts'));
    }

    /**
     * 이전/다음 게시글을 조회합니다.
     * buildSortedPostList 메서드를 사용하여 목록 정렬 방식과 동일하게 처리합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $id  현재 게시글 ID
     * @param  array  $filters  정렬 파라미터 (order_by, order_direction)
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부 (기본: false)
     * @param  int|null  $boardId  게시판 ID (전달 시 Board 재조회 생략)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 adjacent)
     * @return array{prev: Post|null, next: Post|null} 이전/다음 게시글
     */
    public function getAdjacentPosts(string $slug, int $id, array $filters = [], bool $withTrashed = false, ?int $boardId = null, ?PostQueryExtensions $extensions = null): array
    {
        // boardId가 전달되면 Board 모델 재조회 없이 직접 사용
        if (! $boardId) {
            $board = Board::where('slug', $slug)->first();
            if (! $board) {
                return ['prev' => null, 'next' => null];
            }
            $boardId = $board->id;
        }

        // 목록과 같은 읽기 스코프로 이전/다음 후보를 거른다 — 서비스가 컨텍스트별 식별자를 넘긴다
        $scopePermission = $filters['scope_permission'] ?? null;
        unset($filters['scope_permission']);

        $category = $filters['category'] ?? null;
        $orderBy = $filters['order_by'] ?? 'id';
        $orderDirection = $filters['order_direction'] ?? 'desc';

        // Enum 객체를 문자열로 변환 (buildSortedPostList와 동일 패턴)
        if ($orderBy instanceof \BackedEnum) {
            $orderBy = $orderBy->value;
        }
        if ($orderDirection instanceof \BackedEnum) {
            $orderDirection = $orderDirection->value;
        }

        $orderField = $this->orderFieldOf($filters);

        // Enum 값 → 실제 DB 컬럼 매핑 (author → author_name)
        $columnMapping = [
            'author' => 'author_name',
        ];
        if (isset($columnMapping[$orderBy])) {
            $orderBy = $columnMapping[$orderBy];
        }

        // 허용된 정렬 컬럼 화이트리스트 (SQL 인젝션 방지)
        $allowedColumns = ['id', 'view_count', 'created_at', 'title', 'author_name'];
        if (! in_array($orderBy, $allowedColumns)) {
            $orderBy = 'id';
        }
        $orderDirection = in_array(strtolower($orderDirection), ['asc', 'desc']) ? strtolower($orderDirection) : 'desc';

        if ($orderBy === 'author_name') {
            // 작성자순은 목록과 같은 표시 이름 식으로 비교한다 (식 자체를 비교해야 목록 순서와 맞는다)
            $probe = Post::query()->whereKey($id);
            $orderBy = $this->authorSortExpression($probe, $filters, $boardId);
            $currentPost = $probe->toBase()
                ->selectRaw($orderBy->getValue($probe->getQuery()->getGrammar()).' as author_sort_value')
                ->first();
            if ($currentPost === null) {
                return ['prev' => null, 'next' => null];
            }

            $currentValue = $currentPost->author_sort_value;
        } elseif ($orderField !== null) {
            // 글 추가 항목순은 목록과 같은 값 식으로 비교한다
            $orderBy = $this->postFieldSortExpression($orderField, $this->bodySearchScope($filters));
            $currentPost = Post::query()->whereKey($id)->toBase()
                ->selectRaw($orderBy->getValue(Post::query()->getQuery()->getGrammar()).' as field_sort_value')
                ->first();
            if ($currentPost === null) {
                return ['prev' => null, 'next' => null];
            }

            $currentValue = $currentPost->field_sort_value;
        } else {
            $currentPost = Post::find($id, [$orderBy, 'id']);
            if ($currentPost === null) {
                return ['prev' => null, 'next' => null];
            }

            $currentValue = $currentPost->{$orderBy};
        }

        // 기본 조건: 공지 제외, 원글만, 게시 상태. 확장 조건은 이 팩토리 **안**에서 건다 — 이전/다음을 찾는
        // 모든 쿼리(동률 비교·created_at 의 MAX/MIN 서브쿼리 포함)가 이 팩토리를 거치므로 한 곳으로 다 덮인다.
        $baseQuery = fn () => Post::query()
            ->where('board_id', $boardId)
            ->where('is_notice', false)
            ->whereNull('parent_id')
            ->where('status', PostStatus::Published->value)
            ->when(! $withTrashed, fn ($q) => $q->whereNull('deleted_at'))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($scopePermission, fn ($q) => PermissionHelper::applyPermissionScope($q, $scopePermission))
            ->tap(fn ($q) => $extensions?->apply('adjacent', $q))
            ->select(['id', 'title']);

        if ($orderField !== null) {
            $scope = $this->bodySearchScope($filters);

            return [
                'prev' => $this->findAdjacentByPostField($baseQuery, $orderField, $scope, $orderDirection, $currentValue, $id, 'prev'),
                'next' => $this->findAdjacentByPostField($baseQuery, $orderField, $scope, $orderDirection, $currentValue, $id, 'next'),
            ];
        }

        // 이전/다음 글 조회 (2단계: strict 비교 → tie-breaking)
        // OR 조건은 MySQL 옵티마이저가 인덱스를 사용하지 못하므로
        // strict 비교(< or >)를 먼저 시도하고, 결과가 없으면 동일 값 tie-breaking 쿼리 실행
        $prev = $this->findAdjacentPost(
            $baseQuery, $orderBy, $orderDirection, $currentValue, $id, 'prev'
        );

        $next = $this->findAdjacentPost(
            $baseQuery, $orderBy, $orderDirection, $currentValue, $id, 'next'
        );

        return ['prev' => $prev, 'next' => $next];
    }

    /**
     * 글 추가 항목순 목록에서 이전 또는 다음 게시글을 조회합니다.
     *
     * 목록은 값 있는 글을 정렬 방향대로, 값 없는 글을 그 뒤에 글 번호순(같은 방향)으로 둔다. 같은 묶음 안에서 먼저 찾고, 없으면
     * 값 있는 글의 끝과 값 없는 글의 처음을 잇는다.
     *
     * @param  \Closure  $baseQuery  기본 쿼리 팩토리
     * @param  FieldDefinition  $definition  정렬 기준 항목
     * @param  PostBodySearchScope  $scope  본문을 볼 수 있는 글의 범위
     * @param  string  $orderDirection  정렬 방향 (asc/desc)
     * @param  mixed  $currentValue  현재 게시글의 항목 값 (없으면 null)
     * @param  int  $id  현재 게시글 ID
     * @param  string  $direction  조회 방향 (prev/next)
     * @return Post|null 이전/다음 게시글
     */
    private function findAdjacentByPostField(\Closure $baseQuery, FieldDefinition $definition, PostBodySearchScope $scope, string $orderDirection, mixed $currentValue, int $id, string $direction): ?Post
    {
        $isNext = $direction === 'next';
        $forward = $isNext === ($orderDirection === 'asc');
        $sortDirection = $forward ? 'asc' : 'desc';
        $operator = $forward ? '>' : '<';

        if ($currentValue !== null) {
            $column = PostFields::SORT_COLUMNS[$definition->type];
            $foundId = $this->valuedPostIds($baseQuery(), $definition, $scope, $sortDirection)
                ->where(fn ($q) => $q->where("pf_fv.{$column}", $operator, $currentValue)
                    ->orWhere(fn ($same) => $same->where("pf_fv.{$column}", $currentValue)->where('pf_fv.owner_id', $operator, $id)))
                ->value('pf_fv.owner_id');
            if ($foundId !== null) {
                return $baseQuery()->whereKey((int) $foundId)->first();
            }

            // 값 있는 글의 마지막 다음은 값 없는 글의 첫 번째다
            return $isNext
                ? $this->whereNoPostFieldValue($baseQuery(), $definition, $scope)->orderBy('id', $orderDirection)->first()
                : null;
        }

        // 값 없는 글끼리는 글 번호순이다
        $found = $this->whereNoPostFieldValue($baseQuery(), $definition, $scope)
            ->where('id', $operator, $id)
            ->orderBy('id', $sortDirection)
            ->first();
        if ($found !== null || $isNext) {
            return $found;
        }

        // 값 없는 글의 첫 번째 이전은 값 있는 글의 마지막이다
        $lastId = $this->valuedPostIds($baseQuery(), $definition, $scope, $orderDirection === 'asc' ? 'desc' : 'asc')->value('pf_fv.owner_id');

        return $lastId === null ? null : $baseQuery()->whereKey((int) $lastId)->first();
    }

    /**
     * 값 있는 글의 ID 를 값 순서대로 꺼내는 쿼리를 만듭니다.
     *
     * 글마다 값을 찾아 전체를 정렬하지 않고 값 표에서 시작한다 — 글이 10만 건인 게시판에서도 첫 화면이 느려지지 않는다.
     * 볼 수 없는 비밀글·블라인드 글·삭제된 글은 여기에 들지 않고 값 없는 글로 놓인다(KVE-2026-3719).
     *
     * @param  Builder  $posts  목록 조건만 건 글 쿼리 (정렬 없음)
     * @param  FieldDefinition  $definition  정렬 기준 항목
     * @param  PostBodySearchScope  $scope  본문을 볼 수 있는 글의 범위
     * @param  string  $direction  정렬 방향 (asc/desc)
     * @return QueryBuilder 글 ID(`pf_fv.owner_id`) 쿼리
     */
    private function valuedPostIds(Builder $posts, FieldDefinition $definition, PostBodySearchScope $scope, string $direction): QueryBuilder
    {
        $column = 'pf_fv.'.PostFields::SORT_COLUMNS[$definition->type];
        $posts = $posts->setEagerLoads([])->select(DB::raw('1'))->whereColumn('board_posts.id', 'pf_fv.owner_id')->limit(1);
        $scope->whereReadable($posts, 'board_posts.');

        return (new FieldValue)->getConnection()->query()
            ->from((new FieldValue)->getTable(), 'pf_fv')
            ->where('pf_fv.field_definition_id', (int) $definition->id)
            ->where('pf_fv.owner_type', PostFields::OWNER_POST)
            ->whereNotNull($column)
            // IN·EXISTS 로 적으면 DB 가 조인으로 바꿔 글 표부터 모두 읽는다. 한 건만 묻는 하위 쿼리로 두어 값 순서대로 읽다가 멈추게 한다
            ->where($posts->toBase(), '=', 1)
            ->orderBy($column, $direction)
            ->orderBy('pf_fv.owner_id', $direction);
    }

    /**
     * 정렬 기준 항목의 값이 없는 글(볼 수 없는 글 포함)만 남깁니다.
     *
     * @param  Builder  $posts  글 쿼리
     * @param  FieldDefinition  $definition  정렬 기준 항목
     * @param  PostBodySearchScope  $scope  본문을 볼 수 있는 글의 범위
     * @return Builder 좁힌 글 쿼리
     */
    private function whereNoPostFieldValue(Builder $posts, FieldDefinition $definition, PostBodySearchScope $scope): Builder
    {
        return $posts->whereNotExists(function ($value) use ($definition, $scope) {
            $value->selectRaw('1')
                ->from((new FieldValue)->getTable(), 'pf_fv')
                ->where('pf_fv.field_definition_id', (int) $definition->id)
                ->where('pf_fv.owner_type', PostFields::OWNER_POST)
                ->whereNotNull('pf_fv.'.PostFields::SORT_COLUMNS[$definition->type])
                ->whereColumn('pf_fv.owner_id', 'board_posts.id');
            $scope->whereReadable($value, 'board_posts.');
        });
    }

    /**
     * 글 추가 항목순 목록의 한 쪽을 읽습니다 (값 있는 글을 값 순서대로, 모자라면 값 없는 글을 이어 붙인다).
     *
     * @param  Builder  $query  목록 조건만 건 글 쿼리
     * @param  FieldDefinition  $definition  정렬 기준 항목
     * @param  PostBodySearchScope  $scope  본문을 볼 수 있는 글의 범위
     * @param  string  $direction  정렬 방향 (asc/desc)
     * @param  array<int, mixed>  $columns  조회할 컬럼
     * @param  array<int|string, mixed>  $relations  함께 읽을 관계
     * @param  int  $perPage  쪽당 글 수
     * @param  int  $page  쪽 번호
     * @return Paginator 다음 쪽 유무를 아는 페이지네이터
     */
    private function paginateByPostField(Builder $query, FieldDefinition $definition, PostBodySearchScope $scope, string $direction, array $columns, array $relations, int $perPage, int $page): Paginator
    {
        $offset = (max(1, $page) - 1) * $perPage;
        $want = $perPage + 1;

        $valued = $this->valuedPostIds(clone $query, $definition, $scope, $direction);
        $ids = (clone $valued)->offset($offset)->limit($want)->pluck('pf_fv.owner_id')->map(fn ($id) => (int) $id);

        if ($ids->count() < $want) {
            // 값 있는 글이 이 쪽에서 끝난다 — 값 없는 글을 어디서부터 이어 붙일지는 값 있는 글의 수로 정한다
            $valuedCount = $ids->isNotEmpty() ? $offset + $ids->count() : $valued->reorder()->count();
            $ids = $ids->concat($this->whereNoPostFieldValue((clone $query)->setEagerLoads([]), $definition, $scope)
                ->orderBy('id', $direction)
                ->offset(max(0, $offset - $valuedCount))
                ->limit($want - $ids->count())
                ->pluck('id')
                ->map(fn ($id) => (int) $id));
        }

        $pageIds = $ids->take($perPage)->values()->all();
        $items = $pageIds === []
            ? collect()
            : $this->fetchDeferredJoinRows($query, $columns, [], $pageIds, $relations, [], 'id', true);

        // 한 건 더 읽은 것은 다음 쪽이 있는지 알리는 데만 쓴다
        return (new SimplePaginator($items, $perPage, max(1, $page), ['path' => SimplePaginator::resolveCurrentPath(), 'pageName' => 'page']))
            ->hasMorePagesWhen($ids->count() > $perPage);
    }

    /**
     * 게시판의 「답변 순서」 설정을 SQL 정렬 방향으로 바꿉니다.
     *
     * 목록 조립부(답글 레벨 조회)와 병합 단계, 글 보기의 답변글 모음이 같은 값을 쓰도록 한 자리에 둡니다.
     *
     * **이전·다음글은 이 값을 쓰지 않습니다.** `getAdjacentPosts()` 의 후보 집합은
     * `whereNull('parent_id')` 로 **원글만** 이라 형제 답변을 정렬하는 자리가 없습니다 —
     * 답변 순서를 바꿔도 원글 사이의 이동 순서는 달라지지 않습니다(답변은 이전·다음글
     * 이동 대상이 아니라는 종전 동작이 그대로입니다).
     *
     * @param  Board|int|null  $board  게시판 모델 (ID·null 이면 기본값 등록순)
     * @return string 'asc'(등록순) 또는 'desc'(최신순)
     */
    private function replyOrderDirection($board): string
    {
        if (! $board instanceof Board) {
            return ReplyOrder::Oldest->direction();
        }

        $order = $board->reply_order;

        if ($order instanceof ReplyOrder) {
            return $order->direction();
        }

        return (ReplyOrder::tryFrom((string) $order) ?? ReplyOrder::Oldest)->direction();
    }

    /**
     * 이전 또는 다음 게시글을 조회합니다. (인덱스 최적화)
     *
     * OR 조건은 MySQL 옵티마이저가 인덱스를 사용하지 못하므로,
     * strict 비교를 먼저 시도하고 결과가 없으면 동일 값 tie-breaking 쿼리를 실행합니다.
     *
     * @param  \Closure  $baseQuery  기본 쿼리 팩토리
     * @param  string|Expression  $orderBy  정렬 컬럼 (작성자순이면 표시 이름 식)
     * @param  string  $orderDirection  정렬 방향 (asc/desc)
     * @param  mixed  $currentValue  현재 게시글의 정렬 값
     * @param  int  $id  현재 게시글 ID
     * @param  string  $direction  조회 방향 (prev/next)
     * @return Post|null 이전/다음 게시글
     */
    private function findAdjacentPost(\Closure $baseQuery, string|Expression $orderBy, string $orderDirection, mixed $currentValue, int $id, string $direction): ?Post
    {
        $isPrev = $direction === 'prev';

        // prev: 정렬 기준으로 현재 글보다 앞 → desc면 >, asc면 <
        // next: 정렬 기준으로 현재 글보다 뒤 → desc면 <, asc면 >
        $strictOp = match (true) {
            $isPrev && $orderDirection === 'desc' => '>',
            $isPrev && $orderDirection === 'asc' => '<',
            ! $isPrev && $orderDirection === 'desc' => '<',
            default => '>',
        };
        $sortDir = $isPrev
            ? ($orderDirection === 'desc' ? 'asc' : 'desc')
            : $orderDirection;
        // DESC 정렬: 목록은 ORDER BY col DESC, id DESC
        //   prev(위쪽) = 같은 값 내에서 id > current → idOp='>', idSort='asc'(가장 가까운 것)
        //   next(아래쪽) = 같은 값 내에서 id < current → idOp='<', idSort='desc'(가장 가까운 것)
        // ASC 정렬: 목록은 ORDER BY col ASC, id ASC
        //   prev(위쪽) = 같은 값 내에서 id < current → idOp='<', idSort='desc'
        //   next(아래쪽) = 같은 값 내에서 id > current → idOp='>', idSort='asc'
        $idOp = ($isPrev xor $orderDirection === 'asc') ? '>' : '<';
        $idSort = $idOp === '>' ? 'asc' : 'desc';

        // 1단계: 동일 정렬 값 내 tie-breaking (id 비교)
        // 동일 값 내의 글이 정렬상 더 가까우므로 먼저 확인
        $tieQuery = $baseQuery()
            ->where($orderBy, $currentValue)
            ->where('id', $idOp, $id)
            ->orderBy('id', $idSort);

        $result = $tieQuery->first();

        if ($result) {
            return $result;
        }

        // 2단계: 동일 값 내에 없으면 다른 정렬 값으로 이동
        if ($orderBy === 'created_at') {
            // created_at: 서브쿼리 MAX/MIN으로 정확한 값을 먼저 찾고 등호 조회
            // → 콜드 스타트(버퍼 풀 미적재)에서도 ~2ms (range scan 대비 100배 이상 빠름)
            $aggregateFunc = $strictOp === '<' ? 'MAX' : 'MIN';
            $subQuery = $baseQuery()
                ->select(DB::raw("{$aggregateFunc}({$orderBy})"))
                ->where($orderBy, $strictOp, $currentValue);

            // 서브쿼리는 빌더 그대로 넘긴다 — toSql() 로 문자열을 붙이고 mergeBindings 로
            // 바인딩을 손수 옮기면 조건 추가 순서에 따라 바인딩이 어긋날 수 있다.
            return $baseQuery()
                ->where($orderBy, '=', $subQuery)
                ->orderBy('id', $idSort)
                ->first();
        }

        // 그 외 컬럼: strict 비교 (인덱스 range scan)
        return $baseQuery()
            ->where($orderBy, $strictOp, $currentValue)
            ->orderBy($orderBy, $sortDir)
            ->orderBy('id', $idSort)
            ->first();
    }

    /**
     * 목록 정렬 방식대로 게시글 리스트를 생성합니다.
     * (공지 + 원글 + 답글을 정렬된 순서로 반환)
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array  $columns  조회할 컬럼 목록
     * @param  bool  $withTrashed  삭제된 게시글 포함 여부
     * @param  array  $relations  Eager Load 관계
     * @param  array  $withCount  카운트 관계
     * @param  array  $filters  필터 조건 (검색, 상태, 분류 등)
     * @param  int|null  $perPage  페이지당 원글 수 (null이면 전체 조회)
     * @param  int  $currentPage  현재 페이지 번호
     * @param  Board|null  $board  게시판 모델 (재조회 회피용 공유 인스턴스)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 list·notice·reply)
     * @return Collection|LengthAwarePaginator 정렬된 게시글 컬렉션 또는 페이지네이터
     */
    private function buildSortedPostList(
        string $slug,
        array $columns = ['*'],
        bool $withTrashed = false,
        array $relations = [],
        array $withCount = [],
        array $filters = [],
        ?int $perPage = null,
        int $currentPage = 1,
        ?Board $board = null,
        ?PostQueryExtensions $extensions = null
    ) {
        // board가 전달되지 않은 경우에만 DB 조회 (하위 호환 유지)
        if (! $board) {
            $board = Board::where('slug', $slug)->first();
        }
        $boardId = $board?->id;

        // Eager loading(with)의 관계에 board_id 조건을 명시적으로 바인딩
        // (모델 관계 정의에서 $this->board_id를 사용하면 Eager loading 시 null이 되는 문제 해결)
        $relations = $this->bindBoardIdToRelations($relations, $boardId);

        // 권한 스코프 필터링용 permission identifier (Service에서 컨텍스트 기반으로 전달)
        $postPermission = $filters['scope_permission'] ?? "sirsoft-board.{$slug}.admin.posts.read";
        unset($filters['scope_permission']);

        // 1단계: 공지글 조회 (첫 페이지에만 표시, 필터 미적용)
        // 회원 필터가 걸린 목록은 「그 회원이 쓴 글」만 평평하게 싣는다(원글·답변글·공지 구분 없이, 남의 글은 한 줄도 없다).
        // 원글에만 회원 조건을 걸고 답변글을 조건 없이 붙이면, 답변글만 쓴 회원은 빈 목록이 되고 원글 쓴 회원의 결과에는
        // 남의 답변글이 섞인다 — 화면의 「특정 회원의 글만 표시 중」 과 어긋난다.
        $memberOnly = $this->isMemberOnlyList($filters);

        $notices = collect([]);
        if ($currentPage == 1 && ! $memberOnly) {
            $noticeQuery = Post::query()
                ->where('board_id', $boardId)
                ->where('is_notice', true)
                ->whereNull('parent_id')
                ->orderBy('created_at', 'desc');

            // 권한 스코프 필터링
            PermissionHelper::applyPermissionScope($noticeQuery, $postPermission);

            // withTrashed를 사용하지 않으면 삭제되지 않은 것만 조회
            if ($withTrashed) {
                $noticeQuery->withTrashed();
            } else {
                $noticeQuery->whereNull('deleted_at');
            }

            $extensions?->apply('notice', $noticeQuery);

            if (! empty($relations)) {
                $noticeQuery->with($relations);
            }

            // 공지는 운영자가 등록하는 데이터라 통상 소수지만, 개수를 막는 장치가 없으면
            // 잘못 늘어난 게시판에서 한 페이지를 여는 것만으로 전량이 메모리에 올라온다.
            // `created_at desc` 정렬이므로 상한에 걸릴 때 최신 공지가 우선 보존된다 —
            // 잘린 공지는 후속 페이지에 노출될 경로가 없어 이 순서가 유일한 안전판이다.
            // 조정은 코어 필터 훅 `core.pagination.filter_result_cap` (context: board.notices).
            $noticeCap = PaginationLimits::resultCap('board.notices');
            if ($noticeCap !== null) {
                $noticeQuery->limit($noticeCap);
            }

            $notices = $noticeQuery->get($columns);
        }

        // 2단계: 원글 조회 (공지 제외)
        $parentQuery = Post::query()
            ->where('board_id', $boardId);

        if (! $memberOnly) {
            $parentQuery->where('is_notice', false)
                ->whereNull('parent_id');
        }

        // 권한 스코프 필터링
        PermissionHelper::applyPermissionScope($parentQuery, $postPermission);

        // withTrashed를 사용하지 않으면 삭제되지 않은 것만 조회
        if ($withTrashed) {
            $parentQuery->withTrashed();
        } else {
            $parentQuery->whereNull('deleted_at');
        }

        // 작성자 검색이 이 게시판의 표시 이름 설정을 따르게 한다
        $filters['author_board'] = $board;

        // 관리자 목록은 답글에 걸린 검색어도 그 원글로 찾는다 — 총 건수(countNormalPosts)와 같은 ID 를 쓴다
        if (! empty($filters['search_replies']) && ! empty($filters['search'])) {
            $filters['reply_match_root_ids'] = $this->resolveReplyMatchRootIds($boardId, $filters, $withTrashed, $extensions);
        }

        // 필터 적용 (원글 단위 — 답글은 3단계에서 원글 아래에 붙인다)
        $this->applyFilters($parentQuery, $filters);

        // 확장 조건은 코어 조건을 다 건 뒤에 붙인다 — 지연 조인이 이 빌더를 복제하므로 안쪽·바깥 모두 덮인다
        $extensions?->apply('list', $parentQuery);

        // 정렬 (order_by 파라미터 사용, 기본값: id)
        $orderBy = $filters['order_by'] ?? 'id';
        $orderDirection = $filters['order_direction'] ?? 'desc';

        // Enum 객체를 문자열로 변환
        if ($orderBy instanceof \BackedEnum) {
            $orderBy = $orderBy->value;
        }
        if ($orderDirection instanceof \BackedEnum) {
            $orderDirection = $orderDirection->value;
        }

        // 허용된 정렬 컬럼 목록 (보안을 위한 화이트리스트)
        $allowedOrderColumns = ['id', 'view_count', 'created_at', 'title', 'author_name'];

        // Enum 값 → 실제 DB 컬럼 매핑 (author → author_name)
        $columnMapping = [
            'author' => 'author_name',
        ];
        if (isset($columnMapping[$orderBy])) {
            $orderBy = $columnMapping[$orderBy];
        }

        if (! in_array($orderBy, $allowedOrderColumns)) {
            $orderBy = 'id'; // 기본값으로 폴백
        }

        // 정렬 방향 검증 (asc 또는 desc만 허용)
        $orderDirection = strtolower($orderDirection);
        if (! in_array($orderDirection, ['asc', 'desc'])) {
            $orderDirection = 'desc'; // 기본값으로 폴백
        }

        // 작성자순은 저장된 작성자 이름 컬럼이 아니라 화면에 보이는 이름의 순서다. 회원 글은 그 컬럼이 비어 있어
        // 컬럼으로 정렬하면 회원 글이 이름과 무관하게 한쪽에 몰린다. 표시 이름 식으로 바꿔 정렬한다.
        if ($orderBy === 'author_name') {
            $orderBy = $this->authorSortExpression($parentQuery, $filters, $board);
        }

        // 정렬 스펙 (id를 2차 정렬로 추가 — 동일 값 내 순서를 결정론적으로 보장)
        // created_at은 초 단위라 실질적 중복이 드물지만, view_count/title/author_name은 중복이 많음
        $sort = [['column' => $orderBy, 'direction' => $orderDirection]];

        // 글 추가 항목순 — 값이 없는 글은 방향과 무관하게 뒤로 보낸다
        $orderField = $this->orderFieldOf($filters);
        if ($orderField !== null) {
            $fieldExpression = $this->postFieldSortExpression($orderField, $this->bodySearchScope($filters));
            $sort = [
                ['column' => DB::raw('('.$fieldExpression->getValue($parentQuery->getQuery()->getGrammar()).' IS NULL)'), 'direction' => 'asc'],
                ['column' => $fieldExpression, 'direction' => $orderDirection],
            ];
        }

        // 페이지네이션 여부에 따라 분기
        if ($perPage !== null) {
            // 지연 조인 — 이번 페이지의 원글 ID 를 먼저 구하고, 그 ID 에 대해서만 목록 컬럼과
            // 관계를 읽는다. OFFSET 이 건너뛰는 원글의 본문 앞부분(SUBSTRING)까지 읽던 비용이
            // 사라진다. COUNT 는 기존과 같이 수행하지 않는다(total 은 Service 캐시 카운트).
            $paginator = $orderField !== null
                ? $this->paginateByPostField($parentQuery, $orderField, $this->bodySearchScope($filters), $orderDirection, $columns, $relations, $perPage, (int) $currentPage)
                : $this->paginateWithDeferredJoin(
                    query: $parentQuery,
                    columns: $columns,
                    sort: $sort,
                    perPage: $perPage,
                    page: (int) $currentPage,
                    relations: $relations,
                    simple: true,
                );
            $parents = $paginator->getCollection();
        } else {
            // 전체 조회
            foreach ($sort as $spec) {
                $parentQuery->orderBy($spec['column'], $spec['direction']);
            }
            $parentQuery->orderBy('id', $orderDirection);

            if (! empty($relations)) {
                $parentQuery->with($relations);
            }

            $parents = $parentQuery->get($columns);
            $paginator = null;
        }

        // 3단계: 모든 하위 답글 조회 (모든 depth 처리 — depth-1만이 아닌 depth-2+ 포함)
        //
        // 깊이별로 한 번씩 조회하되 누적 건수에 상한을 둔다. 상한이 없으면 답글이 많은
        // 게시판에서 한 페이지를 여는 것만으로 그 게시판의 답글 전량을 메모리에 올린다.
        // 회원 필터 목록은 답글을 따로 붙이지 않는다 — 그 회원의 답변글은 위 조회에 이미 들어 있다
        $parentIds = $memberOnly ? [] : $parents->pluck('id')->toArray();
        $replyCap = PaginationLimits::resultCap('board.reply_tree');
        $allReplies = collect([]);

        // 형제 답변 정렬 방향 — 게시판 설정 「답변 순서」(oldest: 등록순, newest: 최신순).
        // 레벨 조회와 아래 병합 단계가 **같은 값**을 쓴다. 한쪽만 바꾸면 조회 순서와 트리 순서가
        // 어긋나고, 상한(replyCap)에 걸릴 때 어느 답변이 잘리는지도 달라진다.
        $replyDirection = $this->replyOrderDirection($board);

        if (! empty($parentIds)) {
            $currentLevelIds = $parentIds;
            $seenIds = array_flip($parentIds);

            while (! empty($currentLevelIds)) {
                $levelQuery = Post::query()
                    ->where('board_id', $boardId)
                    ->whereIn('parent_id', $currentLevelIds)
                    ->orderBy('id', $replyDirection);

                if ($withTrashed) {
                    $levelQuery->withTrashed();
                } else {
                    $levelQuery->whereNull('deleted_at');
                }

                $extensions?->apply('reply', $levelQuery);

                if (! empty($relations)) {
                    $levelQuery->with($relations);
                }

                if ($replyCap !== null) {
                    $levelQuery->limit(max(1, $replyCap - $allReplies->count()));
                }

                $levelReplies = $levelQuery->get($columns);

                if ($levelReplies->isEmpty()) {
                    break;
                }

                $allReplies = $allReplies->merge($levelReplies);
                $currentLevelIds = $levelReplies->pluck('id')->toArray();

                // 오염된 데이터(순환 참조)에서도 유한 종료를 보장한다.
                $currentLevelIds = array_values(array_filter(
                    $currentLevelIds,
                    function ($id) use (&$seenIds) {
                        if (isset($seenIds[$id])) {
                            return false;
                        }
                        $seenIds[$id] = true;

                        return true;
                    }
                ));

                if ($replyCap !== null && $allReplies->count() >= $replyCap) {
                    break;
                }
            }
        }

        $replies = $allReplies;

        // 4단계: 병합 (원글 + 모든 하위 답글을 깊이 우선 순으로)
        //
        // 부모별로 한 번만 그룹지어 둔다. 노드마다 전체 컬렉션을 where 로 훑으면
        // 답글 수의 제곱에 비례해 비교가 늘어난다.
        $repliesByParent = ($replyDirection === 'desc' ? $replies->sortByDesc('id') : $replies->sortBy('id'))
            ->groupBy('parent_id');
        $mergedItems = collect([]);

        $appendReplies = function (int $postId) use (&$appendReplies, &$mergedItems, $repliesByParent): void {
            foreach ($repliesByParent->get($postId) ?? [] as $reply) {
                $mergedItems->push($reply);
                $appendReplies($reply->id);
            }
        };

        foreach ($parents as $parent) {
            $mergedItems->push($parent);
            $appendReplies($parent->id);
        }

        // 5단계: 공지글을 맨 앞에 추가
        $finalItems = $notices->merge($mergedItems);

        // 페이지네이션 사용 시 paginator에 최종 컬렉션 설정
        if ($paginator !== null) {
            $paginator->setCollection($finalItems);

            return $paginator;
        }

        // 전체 조회 시 컬렉션 반환
        return $finalItems;
    }

    /**
     * 사용자의 게시판 활동 통계를 조회합니다.
     *
     * 작성한 게시글 수, 내 글들에 달린 댓글 합, 총 조회수를 반환합니다. 「작성한 댓글」 수는 이 값이 아니라
     * 댓글 저장소의 countUserComments() 로 서비스(PostService::getUserActivityStats)가 덮어쓴다 —
     * 이 합은 받은 댓글 수라 「내가 쓴 댓글」 목록 건수와 다르다.
     *
     * @param  int  $userId  사용자 ID
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 user_stats — 게시글 쪽 집계만)
     * @return array{total_posts: int, total_comments: int, total_views: int} 활동 통계
     */
    public function getUserActivityStats(int $userId, ?PostQueryExtensions $extensions = null): array
    {
        // 비활성 게시판 제외
        $inactiveBoardIds = $this->getInactiveBoardIds();

        // 쿼리 1: COUNT — idx_board_posts_user_activity 커버링 (Using index)
        $postsQuery = Post::where('user_id', $userId);
        if (! empty($inactiveBoardIds)) {
            $postsQuery->whereNotIn('board_id', $inactiveBoardIds);
        }
        $extensions?->apply('user_stats', $postsQuery);
        $totalPosts = $postsQuery->count();

        // 쿼리 2: SUM(comments_count) + SUM(view_count) — idx_board_posts_user_board_stats 커버링
        // comments_count 는 PostCountSyncListener 가 정확히 동기화하므로 SUM 으로 대체 (JOIN 제거)
        // 소프트 삭제된 게시글은 통계에서 제외 (이슈 공개 #104 요구사항) — withTrashed 미사용
        $statsQuery = Post::where('user_id', $userId);
        if (! empty($inactiveBoardIds)) {
            $statsQuery->whereNotIn('board_id', $inactiveBoardIds);
        }
        $extensions?->apply('user_stats', $statsQuery);
        $sums = $statsQuery->selectRaw('COALESCE(SUM(comments_count), 0) as total_comments, COALESCE(SUM(view_count), 0) as total_views')
            ->first();

        return [
            'total_posts' => $totalPosts,
            'total_comments' => (int) $sums->total_comments,
            'total_views' => (int) $sums->total_views,
        ];
    }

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
    public function getUserPublicStats(int $userId, array $excludeBoardIds = [], ?PostQueryExtensions $extensions = null): array
    {
        // 목록(getUserAuthoredActivities)과 같은 게시판 기준 — 비활성 게시판과 보는 사람이 읽을 수 없는
        // 게시판의 글·댓글은 세지 않는다(2026-10-07 실측: 비로그인 통계에 회원전용 게시판 글이 섞였다).
        $excludeIds = array_values(array_unique(array_merge(array_map('intval', $excludeBoardIds), $this->getInactiveBoardIds())));

        $postsCount = Post::where('user_id', $userId)
            ->where('status', PostStatus::Published->value)
            ->when($excludeIds !== [], fn ($q) => $q->whereNotIn('board_id', $excludeIds))
            ->tap(fn ($q) => $extensions?->apply('user_stats', $q))
            ->count();

        $commentsCount = Comment::where('user_id', $userId)
            ->where('status', PostStatus::Published->value)
            ->when($excludeIds !== [], fn ($q) => $q->whereNotIn('board_id', $excludeIds))
            ->count();

        return [
            'posts_count' => $postsCount,
            'comments_count' => $commentsCount,
        ];
    }

    /**
     * 사용자의 게시글 활동 목록을 조회합니다.
     *
     * 사용자가 작성한 게시글, 댓글을 단 게시글을 통합하여 반환합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  array  $filters  필터 조건 (board_slug, search, activity_type, sort, viewer_id, exclude_board_slugs, exclude_board_ids)
     * @param  int  $perPage  페이지당 항목 수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 user_activity)
     * @return LengthAwarePaginator 게시글 활동 목록
     */
    public function getUserActivities(int $userId, array $filters = [], int $perPage = 20, ?PostQueryExtensions $extensions = null): LengthAwarePaginator
    {
        $boardSlugFilter = $filters['board_slug'] ?? null;
        $search = $filters['search'] ?? null;
        // 검색 대상 (title_content 기본 / title / content). 모르는 값은 기본값으로 떨어뜨린다 —
        // 허용값 게이트는 컨트롤러가 담당하고, 저장소는 닫힌 분기만 유지한다.
        $searchField = $filters['search_field'] ?? 'title_content';
        $activityType = $filters['activity_type'] ?? 'authored';
        $sort = $filters['sort'] ?? 'latest'; // latest, oldest, views
        // 열람자 관점. 이 값이 대상 사용자와 다르면(비로그인 포함) **타인 관점**이므로
        // 비밀글·미발행글의 **본문(content_plain)만 비운다** — 행·제목·배지는 목록 화면과
        // 동일하게 유지한다(제목 공개 정책 2026-02-04, 행 제거가 아니라 본문 마스킹이 의도).
        //
        // 종전에는 `is_public` 옵트인 플래그로 이 판정을 했는데, 그 키를 설정하는 코드가
        // 저장소 어디에도 없어서 필터가 한 번도 적용되지 않았다(사문). 옵트인은 호출부가
        // 빠뜨리면 조용히 열리는 방향이라, 열람자 신원으로 판정하는 fail-closed 로 뒤집는다 —
        // viewer_id 가 없으면 자동으로 가장 좁은 가시성이 된다.
        $viewerId = $filters['viewer_id'] ?? null;
        $isOwnView = $viewerId !== null && $viewerId === $userId;
        $excludeBoardSlugs = $filters['exclude_board_slugs'] ?? [];

        // board_slug 필터용 board_id 조회
        $boardIdFilter = null;
        if ($boardSlugFilter) {
            $boardIdFilter = Board::where('slug', $boardSlugFilter)->value('id');
        }

        // exclude_board_slugs → board_id 목록으로 변환
        $excludeBoardIds = [];
        if (! empty($excludeBoardSlugs)) {
            $excludeBoardIds = Board::whereIn('slug', $excludeBoardSlugs)->pluck('id')->all();
        }

        // 열람자가 읽을 수 없는 게시판(서비스가 posts.read 로 판정해 넘김) — 행째 뺀다.
        // 결과 페이지를 거르면 total 과 행 수가 어긋나므로 쿼리 단계 whereNotIn 에 합류시킨다.
        $excludeBoardIds = array_merge($excludeBoardIds, array_map('intval', $filters['exclude_board_ids'] ?? []));

        // DB 레벨 정렬 컬럼 결정
        $orderColumn = match ($sort) {
            'views' => 'board_posts.view_count',
            'oldest' => 'board_posts.created_at',
            default => 'board_posts.created_at',
        };
        $orderDirection = $sort === 'oldest' ? 'asc' : 'desc';

        $cachedTotal = $filters['cached_total'] ?? null;

        // 분기 선택은 activity_type 만 본다. 가시성은 각 분기 안에서 처리한다 —
        // 여기서 열람자까지 보고 분기를 바꾸면 `commented` 요청이 조용히 `authored` 결과를
        // 돌려주게 되어 저장소 계약이 깨진다.
        if ($activityType === 'commented') {
            return $this->getUserCommentedActivities($userId, $boardIdFilter, $excludeBoardIds, $search, $orderColumn, $orderDirection, $perPage, $cachedTotal, $viewerId, $extensions);
        }

        // authored (기본값, 공개 프로필 포함)
        return $this->getUserAuthoredActivities($userId, $boardIdFilter, $excludeBoardIds, $search, $isOwnView, $orderColumn, $orderDirection, $perPage, $cachedTotal, $searchField, $extensions);
    }

    /**
     * 사용자가 작성한 게시글 활동을 DB 레벨 페이지네이션으로 조회합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  int|null  $boardIdFilter  게시판 ID 필터
     * @param  string|null  $search  검색 키워드
     * @param  bool  $isOwnView  열람자가 대상 본인인지 여부 (아니면 비밀글·미발행글 제외)
     * @param  string  $orderColumn  정렬 컬럼
     * @param  string  $orderDirection  정렬 방향
     * @param  int  $perPage  페이지당 항목 수
     * @param  int|null  $cachedTotal  캐시된 총 건수
     * @param  string  $searchField  검색 대상 (title_content|title|content)
     * @param  array<int, int>  $excludeBoardIds  제외할 게시판 ID 목록
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 user_activity)
     * @return LengthAwarePaginator 게시글 활동 목록
     */
    private function getUserAuthoredActivities(
        int $userId,
        ?int $boardIdFilter,
        array $excludeBoardIds,
        ?string $search,
        bool $isOwnView,
        string $orderColumn,
        string $orderDirection,
        int $perPage,
        ?int $cachedTotal = null,
        string $searchField = 'title_content',
        ?PostQueryExtensions $extensions = null
    ): LengthAwarePaginator {
        // JOIN 대신 whereNotIn으로 비활성 게시판 제외 — idx_board_posts_user_created 인덱스 활용
        $inactiveBoardIds = $this->getInactiveBoardIds();
        $allExcludeIds = array_unique(array_merge($excludeBoardIds, $inactiveBoardIds));

        // 관계/정렬은 지연 조인이 담당한다 (inner 는 키 컬럼만 조회)
        $query = Post::query()
            ->where('board_posts.user_id', $userId);

        if ($boardIdFilter) {
            $query->where('board_posts.board_id', $boardIdFilter);
        }

        if (! empty($allExcludeIds)) {
            $query->whereNotIn('board_posts.board_id', $allExcludeIds);
        }

        // 검색은 본인 화면(마이페이지)에만 있다. 남이 보는 목록(회원 프로필)은 검색을 받지 않는다 — 아래 가공에서 본문을 비우는
        // 글이 본문으로 걸리는 길을 두지 않는다(KVE-2026-3719)
        if ($search && $isOwnView) {
            $keyword = $this->escapeLikeKeyword($search);
            $columns = match ($searchField) {
                'title' => ['board_posts.title'],
                'content' => ['board_posts.content'],
                default => ['board_posts.title', 'board_posts.content'],
            };
            $query->where(function ($q) use ($columns, $keyword) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', "%{$keyword}%");
                }
            });
        }

        $extensions?->apply('user_activity', $query);

        // 본문(content)은 목록 가공에 앞부분만 쓰이지만 태그 제거 후 길이가 줄어드는 것을 감안해
        // 넉넉히 잘라 읽는다. 잘라 읽기는 이번 페이지 분량(outer)에서만 일어난다.
        $listColumns = [
            'board_posts.id', 'board_posts.board_id', 'board_posts.user_id',
            'board_posts.title', 'board_posts.status', 'board_posts.is_secret',
            'board_posts.content_mode', 'board_posts.view_count', 'board_posts.comments_count',
            'board_posts.created_at', 'board_posts.updated_at', 'board_posts.deleted_at',
            // DB::raw 는 테이블 프리픽스가 적용되지 않는다. 단일 테이블 조회라 컬럼만 적으면 충분하다.
            DB::raw('SUBSTRING(content, 1, 1000) as content'),
        ];

        // 캐시된 total 을 그대로 통과시켜 COUNT 를 다시 수행하지 않는다
        $paginator = $this->paginateWithDeferredJoin(
            query: $query,
            columns: $listColumns,
            sort: [['column' => $orderColumn, 'direction' => $orderDirection]],
            perPage: $perPage,
            relations: ['board'],
            total: $cachedTotal,
        );

        // paginate 후 10건에만 PHP 가공 적용 (N+1 아님)
        $paginator->through(function ($post) use ($isOwnView) {
            // 이 목록은 본문 일부(content_plain)를 함께 싣는다. 타인이 볼 때 비밀글·블라인드
            // 글의 본문이 그대로 나가던 것이 결함이었다 — 행과 제목은 게시판 목록에서 이미
            // 같은 수준으로 보이므로(PostResource 의 목록 규칙: 제목은 노출, 본문만 차단)
            // 여기서도 **행은 남기고 본문만** 비운다. 행을 지우면 프로필의 비밀글/블라인드
            // 배지가 사문이 되어 필요 이상으로 기능이 깎인다.
            $hideContent = ! $isOwnView
                && ((bool) $post->is_secret || $post->status === PostStatus::Blinded);

            return [
                'id' => $post->id,
                'board_slug' => $post->board?->slug,
                'board_name' => $post->board?->getLocalizedName() ?? '',
                'activity_type' => 'authored',
                'activity_count' => 0,
                'title' => $post->title,
                'is_secret' => (bool) $post->is_secret,
                'status' => $post->status?->value,
                'view_count' => $post->view_count,
                'comment_count' => (int) ($post->comments_count ?? 0),
                'created_at' => $this->formatCreatedAt($post->created_at),
                'created_at_formatted' => $this->formatCreatedAtFormat($post->created_at, g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')),
                'content_plain' => $hideContent
                    ? ''
                    : (($post->content_mode ?? 'text') === 'html'
                        ? $this->stripHtmlToPlainText($post->content ?? '')
                        : ($post->content ?? '')),
            ];
        });

        return $paginator;
    }

    /**
     * 사용자가 댓글을 단 게시글 활동을 DB 레벨 페이지네이션으로 조회합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  int|null  $boardIdFilter  게시판 ID 필터
     * @param  array  $excludeBoardIds  제외할 게시판 ID 목록
     * @param  string|null  $search  검색 키워드
     * @param  string  $orderColumn  정렬 컬럼
     * @param  string  $orderDirection  정렬 방향
     * @param  int  $perPage  페이지당 항목 수
     * @param  int|null  $cachedTotal  캐시된 총 건수 (null 이면 COUNT 수행)
     * @param  int|null  $viewerId  열람자 ID (대상 본인이 아니면 비밀글 본문 마스킹)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 user_activity — 바깥 쿼리에 조인이 붙으므로 조건은 컬럼을 한정해야 한다)
     * @return LengthAwarePaginator 댓글 단 게시글 목록
     */
    private function getUserCommentedActivities(
        int $userId,
        ?int $boardIdFilter,
        array $excludeBoardIds,
        ?string $search,
        string $orderColumn,
        string $orderDirection,
        int $perPage,
        ?int $cachedTotal = null,
        ?int $viewerId = null,
        ?PostQueryExtensions $extensions = null
    ): LengthAwarePaginator {
        // 테이블명은 모델에서 얻는다 — 문자열로 박으면 테이블명이 바뀔 때 조용히 깨진다
        $postsTable = (new Post)->getTable();
        $commentsTable = (new Comment)->getTable();

        // 비활성 게시판 + 댓글 기능을 끈 게시판 제외 — JOIN 없이 인덱스 활용.
        // use_comment 를 끈 게시판의 기존 댓글은 더 이상 열람·수정 경로가 없으므로
        // "내가 댓글 단 글" 집계에도 남기지 않는다 (마이페이지 내 댓글과 같은 기준).
        $inactiveBoardIds = $this->getInactiveBoardIds();
        $commentDisabledBoardIds = $this->getCommentDisabledBoardIds();
        $allExcludeIds = array_unique(array_merge($excludeBoardIds, $inactiveBoardIds, $commentDisabledBoardIds));

        /**
         * 내가 이 글에 단 댓글 조건 (검색어까지 반영 — 활동 판정 · 건수 집계 공통).
         *
         * @param  \Illuminate\Contracts\Database\Eloquent\Builder  $q  댓글 하위 쿼리
         */
        $myComment = function ($q) use ($userId, $search) {
            $q->where('user_id', $userId)->whereNull('deleted_at');

            if ($search) {
                $q->where('content', 'like', '%'.$this->escapeLikeKeyword($search).'%');
            }
        };

        // "내가 댓글을 단 글" 집합은 EXISTS 로 정한다. 조인으로 행을 불린 뒤 groupBy 로 접는
        // 방식은 inner 가 읽는 행 수를 댓글 수만큼 늘리고, 그룹 쿼리라 총 건수도 서브쿼리로
        // 감싸야 한다. EXISTS 는 글 1건당 1행이라 둘 다 필요 없다.
        $query = Post::query()->whereHas('comments', $myComment);

        if ($boardIdFilter) {
            $query->where("{$postsTable}.board_id", $boardIdFilter);
        }

        if (! empty($allExcludeIds)) {
            $query->whereNotIn("{$postsTable}.board_id", $allExcludeIds);
        }

        $extensions?->apply('user_activity', $query);

        // 목록 컬럼: 본문 전체 대신 앞부분만 (가공 후 표시 자수보다 넉넉히 잘라 읽는다).
        // SUBSTRING 은 빌더에 대응 표현이 없는 표준 SQL 함수라 이 한 곳만 raw 로 남긴다.
        // 테이블명·프리픽스는 문자열로 박지 않고 모델과 연결 설정에서 얻는다.
        $listColumns = [
            "{$postsTable}.id", "{$postsTable}.board_id", "{$postsTable}.user_id",
            "{$postsTable}.title", "{$postsTable}.status", "{$postsTable}.is_secret",
            "{$postsTable}.content_mode", "{$postsTable}.view_count", "{$postsTable}.comments_count",
            "{$postsTable}.created_at", "{$postsTable}.updated_at", "{$postsTable}.deleted_at",
            DB::raw('SUBSTRING('.DB::getTablePrefix().$postsTable.'.content, 1, 1000) as content'),
            'lc.content as comment_content',
            'lc.created_at as comment_created_at',
        ];

        // 정렬은 항상 board_posts 컬럼(작성일/조회수)이라 inner 에서 그대로 적용된다.
        // 캐시된 total 이 있으면 COUNT 를 건너뛴다. 검색/게시판 필터가 걸린 조회는 캐시를 쓰지
        // 않아 total 이 null 로 들어오며, 이때 trait 이 그룹 쿼리를 서브쿼리로 감싸 그룹 수를 센다.
        $paginator = $this->paginateWithDeferredJoin(
            query: $query,
            columns: $listColumns,
            sort: [['column' => $orderColumn, 'direction' => $orderDirection]],
            perPage: $perPage,
            relations: ['board'],
            keyName: 'id',
            total: $cachedTotal,
            // 최근 댓글 조회와 활동 건수 집계는 이번 페이지의 게시글에 대해서만 실행한다.
            // inner 에 두면 건너뛸 행 전체에 대해 상관 서브쿼리가 돌아간다.
            outerUsing: function ($outer) use ($userId, $myComment, $postsTable, $commentsTable) {
                // 글마다 "내가 단 댓글 중 가장 최근 1건" — 원래 raw SQL 로 쓰던 상관 서브쿼리를
                // 빌더로 옮겼다. created_at 동률에서 순서가 흔들리지 않도록 id 를 덧붙인다.
                $latest = DB::table("{$commentsTable} as bc_outer")
                    ->select('bc_outer.post_id', 'bc_outer.content', 'bc_outer.created_at')
                    ->where('bc_outer.user_id', $userId)
                    ->whereNull('bc_outer.deleted_at')
                    ->where('bc_outer.id', '=', function ($q) use ($userId, $commentsTable) {
                        $q->select('bc2.id')
                            ->from("{$commentsTable} as bc2")
                            ->whereColumn('bc2.post_id', 'bc_outer.post_id')
                            ->where('bc2.user_id', $userId)
                            ->whereNull('bc2.deleted_at')
                            ->orderByDesc('bc2.created_at')
                            ->orderByDesc('bc2.id')
                            ->limit(1);
                    });

                $outer->leftJoinSub($latest, 'lc', "{$postsTable}.id", '=', 'lc.post_id')
                    ->withCount(['comments as activity_count' => $myComment]);
            },
        );

        // paginate 후 10건에만 PHP 가공 적용
        $paginator->through(function ($post) use ($viewerId) {
            // 이 목록은 "내가 댓글 단 글" 이라 **타인이 쓴 비밀글**이 섞인다. 행은 내 활동
            // 기록이므로 남기되 본문은 내보내지 않는다 — 목록 미리보기를 빈 문자열로 만드는
            // PostResource::getMaskedContentPreviewForList 와 같은 규칙이다.
            // (블라인드 글도 동일: 상세·목록 어느 경로에서도 본문이 나가지 않는다.)
            // 열람자 미상($viewerId === null)이면 비밀글은 전부 가린다(fail-closed).
            // 글 읽기 범위(본인 글만·소유역할) 밖인 남의 글도 본문을 비운다 — 상세가 403 인 글의 본문이
            // 마이페이지로 나가지 않게 한다(1.3.3 B-4, 상세·첨부·댓글과 같은 범위 판정)
            $hideContent = ((bool) $post->is_secret && (int) $post->user_id !== $viewerId)
                || $post->status === PostStatus::Blinded
                || ($post->board !== null && ! BoardReadScope::allowsItem((string) $post->board->slug, $post->user_id !== null ? (int) $post->user_id : null));

            return [
                'id' => $post->id,
                'board_slug' => $post->board?->slug,
                'board_name' => $post->board?->getLocalizedName() ?? '',
                'activity_type' => 'commented',
                'activity_count' => (int) ($post->activity_count ?? 0),
                'title' => $post->title,
                'is_secret' => (bool) $post->is_secret,
                'status' => $post->status?->value,
                'view_count' => $post->view_count,
                'comment_count' => (int) ($post->comments_count ?? 0),
                'created_at' => $this->formatCreatedAt($post->created_at),
                'created_at_formatted' => $this->formatCreatedAtFormat($post->created_at, g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')),
                'content_plain' => $hideContent
                    ? ''
                    : (($post->content_mode ?? 'text') === 'html'
                        ? $this->stripHtmlToPlainText($post->content ?? '')
                        : ($post->content ?? '')),
            ];
        });

        return $paginator;
    }

    /**
     * {@inheritDoc}
     */
    public function getPublishedForFeed(array $boardIds, int $limit): \Illuminate\Database\Eloquent\Collection
    {
        if ($boardIds === []) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        // audit:allow query-unbounded-get reason: limit 이 상한(게시판별 100·통합 200)으로 묶여 있다
        return Post::query()
            // 컬럼 프루닝 — 피드가 실제로 읽는 것만(본문은 설정이 켜진 게시판에서만 쓰지만 쿼리는 하나다)
            ->select(['id', 'board_id', 'title', 'content', 'content_mode', 'created_at', 'updated_at'])
            ->whereIn('board_id', $boardIds)
            ->whereNull('deleted_at')
            ->where('status', PostStatus::Published->value)
            // 비회원 관점 고정 — 비밀글은 어느 피드에도 들어가지 않는다
            ->where('is_secret', false)
            // 정렬 마지막이 id 라 같은 시각의 글에서도 순서가 흔들리지 않는다(ETag 안정)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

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
     * @return BoundedPage 페이지 결과 (총 건수 정확도 포함)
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
    ): BoundedPage {
        // count() + get() 이중 실행을 페이지네이터 한 번으로 합친다.
        // 다른 탭 조회 시 배지용 COUNT 까지 더해 같은 술어가 3회 실행되던 경로다.
        $query = $this->buildPublicSearchQueryByIds($boardIds, $keyword, $readScope, $extensions)
            ->with('user', 'board')
            ->orderBy($orderBy, $direction)
            ->orderBy('id', $direction === 'asc' ? 'asc' : 'desc');

        return BoundedPaginator::paginate(
            $query,
            perPage: $perPage,
            page: $page,
            resultCap: PaginationLimits::resultCap('search'),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function searchAcrossBoardsByCursor(
        array $boardIds,
        string $keyword,
        array $sortKeys,
        int $perPage = 10,
        ?string $cursor = null,
        array $readScope = [],
        ?PostQueryExtensions $extensions = null
    ): CursorPaginator {
        // 커서 모드에는 OFFSET 이 없다. 깊은 페이지에서 건너뛸 행을 실제로 읽던 비용이
        // 사라지므로 상한 COUNT 도 이 경로에서는 하지 않는다 (총 건수는 배지 집계 담당).
        $query = $this->buildPublicSearchQueryByIds($boardIds, $keyword, $readScope, $extensions)
            ->with('user', 'board');

        return KeysetPaginator::paginate(
            query: $query,
            perPage: $perPage,
            sortKeys: $sortKeys,
            uniqueKey: 'id',
            cursor: $cursor,
        );
    }

    /**
     * 여러 게시판에서 키워드와 일치하는 게시글 수를 조회합니다 (단일 쿼리).
     *
     * @param  array  $boardIds  검색 대상 게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 search_across — 목록·커서와 같은 집합)
     * @return BoundedCount 키워드와 일치하는 게시글 수 (정확도 포함)
     */
    public function countAcrossBoards(array $boardIds, string $keyword, array $readScope = [], ?PostQueryExtensions $extensions = null): BoundedCount
    {
        return BoundedPaginator::count(
            $this->buildPublicSearchQueryByIds($boardIds, $keyword, $readScope, $extensions),
            PaginationLimits::resultCap('search')
        );
    }

    /**
     * 여러 게시판 ID를 대상으로 공개 게시글 검색용 기본 쿼리를 생성합니다.
     *
     * @param  array  $boardIds  게시판 ID 목록
     * @param  string  $keyword  검색 키워드
     * @param  array  $readScope  읽기 스코프 명세 (BoardReadScope::resolve() — 비면 스코프 없음)
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 search_across)
     * @return Builder
     */
    private function buildPublicSearchQueryByIds(array $boardIds, string $keyword, array $readScope = [], ?PostQueryExtensions $extensions = null)
    {
        $query = Post::query()
            ->whereIn('board_id', $boardIds)
            ->where('status', PostStatus::Published->value)
            ->where('is_secret', false);

        $this->applyCrossBoardReadScope($query, $readScope);

        // 글 읽기 권한이 없는 게시판(목록 보기만)의 글은 제목으로만 건다(1.3.3 S9).
        // 글 읽기 범위가 목록 범위보다 좁은 게시판(읽기=본인 글만·소유역할)은 그 범위 밖 글도 제목으로만 건다 —
        // 본문으로 걸리면 읽을 수 없는 글의 본문을 추측할 수 있다(S9·S3)
        $titleOnly = array_map('intval', $readScope['title_only'] ?? []);
        $bodyRead = $readScope['body_read'] ?? [];
        $narrowed = array_values(array_unique(array_map('intval', array_merge($bodyRead['self'] ?? [], $bodyRead['role'] ?? []))));
        if ($titleOnly === [] && $narrowed === []) {
            $this->applyKeywordSearch($query, $keyword);
        } else {
            $likeKeyword = $this->escapeLikeKeyword($keyword);
            $titleBoards = array_values(array_unique(array_merge($titleOnly, $narrowed)));
            $query->where(function ($w) use ($titleOnly, $bodyRead, $titleBoards, $keyword, $likeKeyword) {
                $w->where(function ($full) use ($titleOnly, $bodyRead, $keyword) {
                    if ($titleOnly !== []) {
                        $full->whereNotIn('board_id', $titleOnly);
                    }
                    $this->applyCrossBoardReadScope($full, $bodyRead);
                    $this->applyKeywordSearch($full, $keyword);
                })->orWhere(function ($title) use ($titleBoards, $likeKeyword) {
                    $title->whereIn('board_id', $titleBoards)->where('title', 'like', "%{$likeKeyword}%");
                });
            });
        }

        $extensions?->apply('search_across', $query);

        return $query;
    }

    /**
     * 키워드 검색 조건을 쿼리에 적용합니다.
     *
     * 어떤 조건이 붙는지는 활성 검색 엔진이 정합니다. 저장소는 "이 컬럼들로 이 키워드를
     * 걸어라" 만 말하고 엔진 종류를 알지 않습니다 — 구체 엔진을 여기서 지목하면 플러그인이
     * 등록한 검색 엔진이 호출될 기회 자체를 잃습니다. 정제·폴백(LIKE, 와일드카드 escape
     * 포함)은 모두 코어 해석기가 단독으로 수행합니다.
     *
     * @param  Builder  $query  쿼리 빌더
     * @param  string  $keyword  검색 키워드
     * @return void 반환값 없음
     */
    private function applyKeywordSearch(Builder $query, string $keyword): void
    {
        KeywordSearch::apply($query, ['title', 'content'], $keyword);
    }

    /**
     * LIKE 쿼리용 키워드를 이스케이프합니다.
     * MySQL LIKE 와일드카드 문자(%, _)를 이스케이프하여 특수문자 검색을 가능하게 합니다.
     *
     * @param  string  $keyword  검색 키워드
     * @return string 이스케이프된 키워드
     */
    private function escapeLikeKeyword(string $keyword): string
    {
        // MySQL LIKE 와일드카드 문자 이스케이프
        $keyword = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);

        return $keyword;
    }

    /**
     * HTML 콘텐츠를 일반 텍스트로 변환합니다.
     * 블록 요소(p, div, br, li 등)는 공백으로 치환하여 자연스러운 줄바꿈을 유지합니다.
     *
     * @param  string  $html  HTML 콘텐츠
     * @return string 일반 텍스트
     */
    private function stripHtmlToPlainText(string $html): string
    {
        // HTML 엔티티 디코딩
        $text = html_entity_decode($html, ENT_QUOTES, 'UTF-8');

        // 블록 요소 태그를 공백으로 치환 (줄바꿈 효과)
        $text = preg_replace('/<\/(p|div|li|tr|h[1-6])>/i', ' ', $text);
        $text = preg_replace('/<br\s*\/?>/i', ' ', $text);

        // 나머지 HTML 태그 제거
        $text = strip_tags($text);

        // 연속된 공백을 하나로 정리
        $text = preg_replace('/\s+/', ' ', $text);

        // 앞뒤 공백 제거
        return trim($text);
    }

    /**
     * 게시판 ID와 게시글 ID로 게시글을 조회합니다 (삭제 포함).
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $id  게시글 ID
     * @return Post|null 게시글 또는 null
     */
    public function findByBoardId(int $boardId, int $id): ?Post
    {
        return Post::query()
            ->where('board_id', $boardId)
            ->withTrashed()
            ->with(['user'])
            ->find($id);
    }

    /**
     * Sitemap 용으로 게시판의 공개 게시글을 스트리밍 조회합니다.
     *
     * lazyById 는 id 기준 키셋 페이징으로 청크를 순차 조회하므로,
     * 결과셋 전체가 메모리(및 DB 드라이버 버퍼)에 적재되지 않습니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $chunkSize  청크 크기
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 sitemap)
     * @return iterable<Post> 공개 게시글 순회자 (id, updated_at 만 조회)
     */
    public function streamPublishedForSitemap(int $boardId, int $chunkSize = 500, ?PostQueryExtensions $extensions = null): iterable
    {
        return Post::query()
            ->where('board_id', $boardId)
            ->where('status', PostStatus::Published)
            ->where('is_secret', false)
            ->tap(fn ($q) => $extensions?->apply('sitemap', $q))
            ->select(['id', 'updated_at'])
            ->orderBy('id')
            ->lazyById($chunkSize);
    }

    /**
     * 게시판 ID 기준으로 게시글을 일괄 소프트 삭제합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 게시글 수
     */
    public function softDeleteByBoardId(int $boardId): int
    {
        return Post::where('board_id', $boardId)->delete();
    }

    /**
     * 게시판 ID 기준으로 게시글을 일괄 영구 삭제합니다.
     *
     * 게시판 영구 삭제(deleteBoard) 시 사용합니다. 소프트 삭제와 달리
     * deleted_at 마킹이 아니라 레코드를 물리적으로 제거합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return int 삭제된 게시글 수
     */
    public function forceDeleteByBoardId(int $boardId): int
    {
        return Post::where('board_id', $boardId)->forceDelete();
    }

    /**
     * 지정한 게시글 행을 소프트 삭제분까지 영구 삭제합니다 (이 게시판 것만, 글 행만).
     *
     * 하위 데이터(댓글·첨부 행·반응·스크랩·링크)는 각 리포지토리가 지운다 — 순서는 PostService::purgePostsWithReplies 가
     * 정한다(글 리포지토리가 다른 모델에 쓰지 않는다, 계층 규정). 답변까지 지우려면 collectWithRepliesIds 로 모은 ID 를 넘긴다.
     *
     * @param  int  $boardId  게시판 ID (다른 게시판의 같은 ID 는 지우지 않는다)
     * @param  array<int, int>  $ids  삭제할 게시글 ID 목록
     * @return int 삭제된 게시글 수
     */
    public function forceDeleteRowsByIds(int $boardId, array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return (int) Post::withTrashed()->where('board_id', $boardId)->whereIn('id', $ids)->forceDelete();
    }

    /**
     * 지정한 게시글과 그 답변 글(자손 전체)을 하위 데이터와 함께 영구 삭제합니다 (소프트 삭제된 글 포함).
     *
     * 1.3.1 까지의 공개 계약을 외부 확장용으로 남긴 호환 경로다 — 번들 코드는 PostService::purgePostsWithReplies 를 쓴다.
     * 1.3.2 에서 생긴 링크 행(`board_post_links`)도 함께 지워 DB CASCADE 에 기대지 않는다.
     *
     * @deprecated 1.3.2 — PostService::purgePostsWithReplies() 를 쓴다. 1.4.0 에서 제거
     *
     * @param  int  $boardId  게시판 ID (다른 게시판의 같은 ID 는 지우지 않는다)
     * @param  array<int, int>  $ids  삭제할 원글 ID 목록
     * @return int 삭제된 게시글 수 (답변 포함)
     */
    public function forceDeleteWithRepliesByIds(int $boardId, array $ids): int
    {
        $allIds = $this->collectWithRepliesIds($boardId, $ids);

        if ($allIds === []) {
            return 0;
        }

        return (int) DB::transaction(function () use ($boardId, $allIds) {
            $commentIds = Comment::withTrashed()
                ->where('board_id', $boardId)
                ->whereIn('post_id', $allIds)
                ->pluck('id')
                ->all();

            // audit:allow repository-foreign-model-write reason: 1.3.2 deprecated 호환 경로(외부 확장용) — 1.4.0 제거, 번들 코드는 PostService::purgePostsWithReplies 를 쓴다
            Reaction::query()->where('target_type', 'post')->whereIn('target_id', $allIds)->delete();
            if ($commentIds !== []) {
                // audit:allow repository-foreign-model-write reason: 1.3.2 deprecated 호환 경로(외부 확장용) — 1.4.0 제거
                Reaction::query()->where('target_type', 'comment')->whereIn('target_id', $commentIds)->delete();
            }
            // audit:allow repository-foreign-model-write reason: 1.3.2 deprecated 호환 경로(외부 확장용) — 1.4.0 제거
            PostScrap::query()->whereIn('post_id', $allIds)->delete();
            // audit:allow repository-foreign-model-write reason: 1.3.2 deprecated 호환 경로(외부 확장용) — 1.4.0 제거
            PostLink::query()->where('board_id', $boardId)->whereIn('post_id', $allIds)->delete();
            // audit:allow repository-foreign-model-write reason: 1.3.2 deprecated 호환 경로(외부 확장용) — 1.4.0 제거
            Attachment::withTrashed()->where('board_id', $boardId)->whereIn('post_id', $allIds)->forceDelete();
            // 글과 댓글에 딸린 항목 값 — 값 테이블은 소유자 ID 로만 찾을 수 있어 행을 지우기 전에 파기한다
            app(PostFields::class)->purgeMany($allIds);
            app(GuestAuthorFields::class)->purgeMany(GuestAuthorFields::OWNER_COMMENT, $commentIds);
            // audit:allow repository-foreign-model-write reason: 1.3.2 deprecated 호환 경로(외부 확장용) — 1.4.0 제거
            Comment::withTrashed()->where('board_id', $boardId)->whereIn('post_id', $allIds)->forceDelete();

            return Post::withTrashed()->where('board_id', $boardId)->whereIn('id', $allIds)->forceDelete();
        });
    }

    /**
     * 지정한 게시글(그 게시판 안의 것만)과 자손 답글 전체의 ID 를 모읍니다 (소프트 삭제된 글 포함).
     *
     * @param  int  $boardId  게시판 ID
     * @param  array<int, int>  $ids  원글 ID 목록
     * @param  bool  $lock  글 행을 잠그며 읽을지 여부 (트랜잭션 안에서만)
     * @return array<int, int> 원글 + 자손 답글 ID
     */
    public function collectWithRepliesIds(int $boardId, array $ids, bool $lock = false): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $postIds = Post::withTrashed()
            ->where('board_id', $boardId)
            ->whereIn('id', $ids)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // 자손 답글 수집 (레벨 순회 + 방문 가드)
        $allIds = $postIds;
        $frontier = $postIds;
        while ($frontier !== []) {
            $children = Post::withTrashed()
                ->where('board_id', $boardId)
                ->whereIn('parent_id', $frontier)
                ->when($lock, fn ($query) => $query->lockForUpdate())
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $frontier = array_values(array_diff($children, $allIds));
            $allIds = array_merge($allIds, $frontier);
        }

        return $allIds;
    }

    /**
     * {@inheritDoc}
     */
    public function lockedBoardId(int $postId): ?int
    {
        $boardId = Post::withTrashed()->whereKey($postId)->lockForUpdate()->value('board_id');

        return $boardId === null ? null : (int) $boardId;
    }

    /**
     * Eager loading 관계에 board_id 조건을 명시적으로 바인딩합니다.
     *
     * 모델 관계 정의에서 $this->board_id를 사용하면 Eager loading 시
     * null이 되는 문제를 해결하기 위해, 문자열 관계명을 클로저로 변환합니다.
     *
     * @param  array  $relations  Eager loading 관계 배열
     * @param  int|null  $boardId  게시판 ID
     * @return array board_id 조건이 바인딩된 관계 배열
     */
    private function bindBoardIdToRelations(array $relations, ?int $boardId): array
    {
        $boardIdRelations = ['comments', 'attachments', 'replies'];

        $result = [];
        foreach ($relations as $key => $value) {
            // 클로저가 이미 있는 경우 (예: 'comments' => function() {})는 그대로 유지
            if (is_string($key) && is_callable($value)) {
                $result[$key] = $value;

                continue;
            }

            // 문자열 관계명인 경우 board_id 조건 클로저로 변환
            if (is_string($value) && in_array($value, $boardIdRelations)) {
                $result[$value] = function ($query) use ($boardId) {
                    $query->where('board_id', $boardId);
                };

                continue;
            }

            // 그 외 (예: 'user')는 그대로 유지
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * ID로 게시글을 조회합니다 (게시판 슬러그 불필요, board 관계 포함).
     *
     * @param  int  $id  게시글 ID
     * @return Post|null 게시글 모델 (board 관계 포함) 또는 null
     */
    public function findWithBoard(int $id): ?Post
    {
        return Post::with('board')->find($id);
    }

    /**
     * ID 배열로 게시글 목록을 조회합니다 (board, user, attachments, replies 관계 포함).
     *
     * @param  array<int>  $ids  게시글 ID 배열
     * @return \Illuminate\Database\Eloquent\Collection<int, Post> 게시글 컬렉션
     */
    public function findByIdsWithRelations(array $ids): \Illuminate\Database\Eloquent\Collection
    {
        return Post::whereIn('id', $ids)
            ->with(['board', 'user', 'attachments', 'replies'])
            ->get();
    }

    /**
     * 부모 게시글 ID로 첫 번째 자식(답변) 게시글을 조회합니다 (board 관계 포함).
     *
     * @param  int  $parentPostId  부모 게시글 ID
     * @return Post|null 첫 번째 자식 게시글 (board 관계 포함) 또는 null
     */
    public function findFirstReplyWithBoard(int $parentPostId): ?Post
    {
        return Post::with('board')
            ->where('parent_id', $parentPostId)
            ->oldest()
            ->first();
    }

    /**
     * 부모 게시글 ID로 살아있는 답변(자식) 게시글 수를 조회합니다.
     *
     * SoftDeletes 전역 스코프가 삭제된 답변을 자동 제외하므로,
     * "삭제된 답변 후 재등록 허용" 판정의 근거로 사용됩니다.
     *
     * @param  int  $parentPostId  부모 게시글 ID
     * @return int 살아있는 자식 게시글 수
     */
    public function countRepliesByParentId(int $parentPostId): int
    {
        return Post::where('parent_id', $parentPostId)->count();
    }

    /**
     * 게시글에 살아있는 직계 답글이 있는지 확인합니다.
     *
     * 답글 삭제 정책(block) 의 차단 판정 기준입니다. 살아있는 자손은 살아있는
     * 부모 체인이 필요하므로 직계 검사만으로 판정이 완결됩니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return bool 살아있는 직계 답글 존재 여부
     */
    public function hasAliveReplies(string $slug, int $postId): bool
    {
        $board = Board::where('slug', $slug)->first();

        return Post::where('board_id', $board?->id)
            ->where('parent_id', $postId)
            ->exists();
    }

    /**
     * 게시글의 전체 자손(답글 트리) ID 를 수집합니다.
     *
     * 반복 BFS + 방문 ID 집합 가드로 순환 데이터에서도 유한 종료를 보장합니다(규정).
     * 삭제된 중간 노드 밑의 자손도 도달해야 하므로 순회는 withTrashed 로 수행합니다
     * (끊긴 체인 밑 과거 고아 스윕의 전제).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  루트 게시글 ID
     * @return array<int> 자손 게시글 ID 배열 (루트 미포함)
     */
    public function collectDescendantIds(string $slug, int $postId): array
    {
        $board = Board::where('slug', $slug)->first();

        if ($board === null) {
            return [];
        }

        $visited = [$postId => true];
        $frontier = [$postId];
        $descendants = [];

        while ($frontier !== []) {
            // audit:allow query-unbounded-get reason: 대상은 한 원글의 답글 트리 한 레벨 — 삭제/복원은 트리 전체가 하나의 의사표시라 단일 트랜잭션에서 전량 확보해야 하며(부분 반영 시 원글과 답글 상태가 어긋남), visited 가드가 유한 종료를 보장한다
            $children = Post::withTrashed()
                ->where('board_id', $board->id)
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->all();

            $next = [];
            foreach ($children as $childId) {
                if (isset($visited[$childId])) {
                    continue;
                }
                $visited[$childId] = true;
                $next[] = $childId;
                $descendants[] = $childId;
            }

            $frontier = $next;
        }

        return $descendants;
    }

    /**
     * 게시글의 살아있는 자손 답글 전체를 cascade 로 일괄 소프트 삭제합니다.
     *
     * 자손 중 살아있는 것만 단일 UPDATE 로 `status='deleted', trigger_type='cascade',
     * deleted_at=now()` 마킹합니다 (status 포함: 관리자 삭제 탭 필터가 status 기준).
     * 이미 trashed 인 자손(trigger 'user' 등)은 기본 스코프 밖이라 변조되지 않습니다.
     * 작업 이력(action_log)은 부모에만 남깁니다 — 댓글 cascade 와 동일한 규약입니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  부모 게시글 ID
     * @return array<int> 소프트 삭제된 자손 게시글 ID 배열
     */
    public function softDeleteCascadeByParentId(string $slug, int $postId): array
    {
        $descendantIds = $this->collectDescendantIds($slug, $postId);

        if ($descendantIds === []) {
            return [];
        }

        // 살아있는 자손만 선별 (기본 스코프가 trashed 제외)
        $aliveIds = Post::whereIn('id', $descendantIds)->pluck('id')->all();

        if ($aliveIds === []) {
            return [];
        }

        Post::whereIn('id', $aliveIds)->update([
            'status' => PostStatus::Deleted->value,
            'trigger_type' => TriggerType::Cascade->value,
            'deleted_at' => now(),
        ]);

        return $aliveIds;
    }

    /**
     * 게시글 복원 시, cascade 로 지워진 자손 답글만 top-down 으로 선택 복원합니다.
     *
     * 레벨 순회 + 방문 가드: 각 레벨에서 `parent_id ∈ (복원됨 ∪ alive)` 인
     * cascade-trashed 자손만 복원합니다. 사용자 직접 삭제('user')로 trashed 인
     * 중간 노드는 복원되지 않고 그 서브트리도 그대로 유지됩니다(고아 재생성 금지).
     *
     * 트레이드오프(의도): 삭제 전 blinded 였던 자손도 복원 시 published 가 됩니다 —
     * 부모 restorePost 의 기존 의미론(updateStatus published)과 동일합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  복원된 부모 게시글 ID
     * @return array<int> 복원된 자손 게시글 ID 배열
     */
    public function restoreCascadedByParentId(string $slug, int $postId): array
    {
        $board = Board::where('slug', $slug)->first();

        if ($board === null) {
            return [];
        }

        $visited = [$postId => true];
        $frontier = [$postId];
        $restored = [];

        while ($frontier !== []) {
            // 이미 살아있는 자식 — 더 깊은 레벨의 cascade 복원 통로로만 사용
            $aliveChildren = Post::where('board_id', $board->id)
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->all();

            // cascade 로 지워진 자식만 복원 대상
            $toRestore = Post::onlyTrashed()
                ->where('board_id', $board->id)
                ->whereIn('parent_id', $frontier)
                ->where('trigger_type', TriggerType::Cascade->value)
                ->pluck('id')
                ->all();

            if ($toRestore !== []) {
                Post::onlyTrashed()->whereIn('id', $toRestore)->update([
                    'status' => PostStatus::Published->value,
                    'deleted_at' => null,
                ]);
                $restored = array_merge($restored, $toRestore);
            }

            $next = [];
            foreach (array_merge($aliveChildren, $toRestore) as $childId) {
                if (isset($visited[$childId])) {
                    continue;
                }
                $visited[$childId] = true;
                $next[] = $childId;
            }

            $frontier = $next;
        }

        return $restored;
    }

    /**
     * 게시판의 전체 게시글 ID 를 청크 단위로 순회하며 콜백에 전달합니다.
     *
     * 게시판 삭제 벌크 훅(board.posts.before_force_delete)의 페이로드 공급용입니다.
     * withTrashed 포함(삭제 대상은 trashed 도 물리 제거되므로), chunkById(키셋) 로
     * OFFSET 밀림 없이 순회합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $size  청크 크기
     * @param  callable  $callback  청크마다 호출될 콜백 (int[] $postIds)
     * @return void 반환값 없음
     */
    public function eachIdChunkByBoardId(int $boardId, int $size, callable $callback): void
    {
        Post::withTrashed()
            ->where('board_id', $boardId)
            ->select('id')
            ->chunkById($size, function ($posts) use ($callback) {
                $callback($posts->pluck('id')->all());
            });
    }

    /**
     * 비활성 게시판 ID 목록을 조회합니다.
     *
     * boards 테이블은 소규모(~수십 건)이므로 단순 쿼리로 충분합니다.
     * JOIN 대신 whereNotIn 패턴에 사용하여 board_posts 인덱스 활용을 유도합니다.
     *
     * @return array<int> 비활성 게시판 ID 배열
     */
    private function getInactiveBoardIds(): array
    {
        // audit:allow query-unbounded-get reason: 게시판은 운영자가 만든 수만큼만 존재한다 (글 수와 무관)
        return Board::where('is_active', false)->pluck('id')->all();
    }

    /**
     * 댓글 기능을 끈 게시판 ID 목록을 조회합니다.
     *
     * 비활성 게시판과 별개의 축이다 — 게시판은 살아 있지만 댓글만 꺼진 상태가 있고,
     * 그런 게시판의 기존 댓글은 열람·수정 경로가 닫혀 있어 집계 화면에만 남는다.
     *
     * @return array<int> 댓글 비활성 게시판 ID 배열
     */
    private function getCommentDisabledBoardIds(): array
    {
        // audit:allow query-unbounded-get reason: 게시판은 운영자가 만든 수만큼만 존재한다 (글 수와 무관)
        return Board::where('use_comment', false)->pluck('id')->all();
    }

    /**
     * 게시글의 comments_count 컬럼을 활성 댓글 수로 재계산해 갱신합니다.
     *
     * @param  int  $postId  게시글 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateCommentsCount(int $postId): int
    {
        $count = Comment::where('post_id', $postId)->whereNull('deleted_at')->count();
        Post::where('id', $postId)->update(['comments_count' => $count]);

        return $count;
    }

    /**
     * {@inheritDoc}
     */
    public function incrementScrapCount(int $postId): int
    {
        // 스크랩은 읽는 사람의 행동이라 글의 수정 시각을 올리지 않는다(toBase — incrementViewCount 와 같은 이유)
        Post::where('id', $postId)->toBase()->increment('scrap_count');

        return (int) (Post::where('id', $postId)->value('scrap_count') ?? 0);
    }

    /**
     * {@inheritDoc}
     */
    public function decrementScrapCount(int $postId): int
    {
        // 음수 방지 — 정합성이 깨진 상태(0)에서 해제해도 0 미만으로 내려가지 않게 한다.
        Post::where('id', $postId)->where('scrap_count', '>', 0)->toBase()->decrement('scrap_count');

        return (int) (Post::where('id', $postId)->value('scrap_count') ?? 0);
    }

    /**
     * {@inheritDoc}
     */
    public function recalculateScrapCount(int $postId): int
    {
        $count = PostScrap::query()->where('post_id', $postId)->count();

        // 스크랩은 읽는 사람의 행동이라 글의 수정 시각을 올리지 않는다(toBase — incrementScrapCount 와 같은 이유)
        Post::withTrashed()->whereKey($postId)->toBase()->update(['scrap_count' => $count]);

        return $count;
    }

    /**
     * {@inheritDoc}
     */
    public function recalculateScrapCounts(array $postIds): void
    {
        $postIds = array_values(array_unique(array_map('intval', $postIds)));

        // 한 회원이 스크랩한 글은 그 회원의 스크랩 행위 수에 묶이지만 수천 건이 될 수 있다 —
        // 집계·갱신 쿼리의 바인딩 수를 1000건 묶음으로 제한한다.
        foreach (array_chunk($postIds, 1000) as $chunkIds) {
            /** @var array<int, int> $counts 게시글 ID → 남은 스크랩 수 (0건인 글은 없음) */
            $counts = PostScrap::query()
                ->whereIn('post_id', $chunkIds)
                ->groupBy('post_id')
                ->selectRaw('post_id, COUNT(*) as total')
                ->toBase()
                ->pluck('total', 'post_id')
                ->mapWithKeys(fn ($total, $postId) => [(int) $postId => (int) $total])
                ->all();

            // 같은 건수인 글끼리 묶어 한 번에 갱신한다 — 스크랩이 하나도 남지 않은 글은 0 으로 맞춘다
            $postIdsByCount = [0 => array_values(array_diff($chunkIds, array_keys($counts)))];
            foreach ($counts as $postId => $total) {
                $postIdsByCount[$total][] = $postId;
            }

            foreach ($postIdsByCount as $total => $ids) {
                if ($ids === []) {
                    continue;
                }

                // 스크랩은 읽는 사람의 행동이라 글의 수정 시각을 올리지 않는다(recalculateScrapCount 와 같은 이유)
                Post::withTrashed()->whereKey($ids)->toBase()->update(['scrap_count' => $total]);
            }
        }
    }

    /**
     * 게시글의 attachments_count 컬럼을 활성 첨부파일 수로 재계산해 갱신합니다.
     *
     * @param  int  $postId  게시글 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateAttachmentsCount(int $postId): int
    {
        // 본문 미디어(예약 컬렉션)는 첨부 개수에 세지 않는다
        $count = Attachment::where('post_id', $postId)->whereNull('deleted_at')
            ->whereNotIn('collection', Attachment::RESERVED_COLLECTIONS)->count();
        Post::where('id', $postId)->update(['attachments_count' => $count]);

        return $count;
    }

    /**
     * 부모 게시글의 replies_count 컬럼을 활성 답글 수로 재계산해 갱신합니다.
     *
     * @param  int  $parentPostId  부모 게시글 ID
     * @return int 갱신된 카운트 값
     */
    public function recalculateRepliesCount(int $parentPostId): int
    {
        $count = Post::where('parent_id', $parentPostId)->whereNull('deleted_at')->count();
        // 개수 칸만 바꾸고 수정 시각(updated_at)은 그대로 둔다 — Eloquent 빌더의 update 는 updated_at 을
        // 함께 올려, 답변이 달린 원글이 「수정됨」으로 보였다(상품 문의).
        Post::where('id', $parentPostId)->toBase()->update(['replies_count' => $count]);

        return $count;
    }

    /**
     * 특정 날짜에 작성된 전체 게시판의 게시글 수를 조회합니다 (대시보드 집계용).
     *
     * 날짜는 사이트 표준시의 하루로 풀어 UTC 범위로 센다 — 집계 표(board_stats)는 모든 운영자가 함께 보는
     * 하루 1행이라 보는 사람마다 경계를 달리할 수 없고, UTC 자정으로 자르면 한국 시간 새벽 0~9시 글이 전날로
     * 묶인다(7.1.0).
     *
     * @param  string  $date  집계 기준 날짜 (Y-m-d, 사이트 표준시)
     * @return int 해당 날짜 작성 게시글 수
     */
    public function countCreatedOnDate(string $date): int
    {
        $siteDay = CarbonImmutable::parse($date, TimezoneHelper::getSiteTimezone() ?: 'UTC')->startOfDay();
        $start = $siteDay->utc();
        $end = $siteDay->addDay()->utc();

        return Post::query()
            ->whereNull('deleted_at')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->count();
    }

    /**
     * 전체 게시판에서 최신 게시글을 조회합니다 (대시보드 최신글 카드용).
     *
     * 답글(parent_id != null)은 본문 게시글이 아니므로 제외한다.
     * 다른 메서드(검색/인기/카테고리 목록 등)와 동일한 "원글만" 컨벤션 유지.
     *
     * @param  int  $limit  조회 건수
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 admin_dashboard)
     * @param  array<int, int>|null  $boardIds  열람 가능한 게시판 ID 집합 (호출부가 권한으로 만든다. null 이면 제한 없음)
     * @return \Illuminate\Database\Eloquent\Collection<int, Post> 최신 게시글 컬렉션
     */
    public function getRecentAcrossBoards(int $limit, ?PostQueryExtensions $extensions = null, ?array $boardIds = null): \Illuminate\Database\Eloquent\Collection
    {
        return Post::query()
            ->whereNull('deleted_at')
            ->whereNull('parent_id')
            // 노출 제한 필터 — 미발행(블라인드·삭제)·비활성 게시판 글은 대시보드 최신글에서 제외한다.
            // 비밀글은 제목 공개 정책(2026-02-04)에 따라 관리자에게 제목을 노출한다(제외하지 않음).
            ->where('status', PostStatus::Published->value)
            ->whereHas('board', fn ($q) => $q->where('is_active', true))
            // 열람 가능한 게시판 집합을 쿼리에 밀어넣는다 — 호출부가 관리 읽기 권한으로 집합을 만든다
            // (전수조사 ①). null 은 「호출부가 권한을 판정하지 않음」이라 제한하지 않는다.
            ->when($boardIds !== null, fn ($q) => $q->whereIn('board_id', $boardIds))
            ->tap(fn ($q) => $extensions?->apply('admin_dashboard', $q))
            ->with(['board', 'user'])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findThreadNodes(int $boardId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return [];
        }

        return $this->threadNodeQuery($boardId)->whereIn('id', $ids)->get()
            ->map(fn ($row) => $this->toThreadNode($row))
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function findThreadChildNodes(int $boardId, array $parentIds): array
    {
        $parentIds = array_values(array_unique(array_map('intval', $parentIds)));

        if ($parentIds === []) {
            return [];
        }

        // audit:allow query-unbounded-get reason: 대상은 한 스레드 답변 트리의 한 레벨 — 경로 판정은 레벨 전량을 봐야 앵커 누락이 없고(collectDescendantIds 와 같은 사유), 호출부의 방문 가드·순회 상한(SecretThreadAccess::MAX_WALK)이 유한 종료를 보장한다
        return $this->threadNodeQuery($boardId)->whereIn('parent_id', $parentIds)->get()
            ->map(fn ($row) => $this->toThreadNode($row))
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function userHasReplyInBoard(int $boardId, int $userId): bool
    {
        return Post::query()
            ->where('board_id', $boardId)
            ->where('user_id', $userId)
            ->whereNotNull('parent_id')
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function findPasswordHashesByIds(int $boardId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return [];
        }

        return Post::query()
            ->where('board_id', $boardId)
            ->whereIn('id', $ids)
            ->whereNotNull('password')
            ->toBase()
            ->pluck('password', 'id')
            ->mapWithKeys(fn ($hash, $id) => [(int) $id => (string) $hash])
            ->all();
    }

    /**
     * 스레드 노드 요약 조회의 공통 쿼리를 만듭니다.
     *
     * 삭제 글도 싣는다 — 구조(부모 사슬)는 삭제와 무관한 사실이고, 앵커 자격만 살아 있는 글로
     * 제한한다. 비밀번호는 해시 대신 존재 여부만 싣는다.
     *
     * @param  int  $boardId  게시판 ID
     * @return QueryBuilder 쿼리 빌더
     */
    private function threadNodeQuery(int $boardId): QueryBuilder
    {
        return Post::withTrashed()
            ->where('board_id', $boardId)
            ->select(['id', 'parent_id', 'user_id', 'is_secret', 'deleted_at'])
            ->selectRaw('(password IS NOT NULL) as has_password')
            ->toBase();
    }

    /**
     * 쿼리 행을 스레드 노드 요약 배열로 바꿉니다.
     *
     * @param  object  $row  쿼리 행
     * @return array{id: int, parent_id: int|null, user_id: int|null, is_secret: bool, alive: bool, has_password: bool} 노드 요약
     */
    private function toThreadNode(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'parent_id' => $row->parent_id !== null ? (int) $row->parent_id : null,
            'user_id' => $row->user_id !== null ? (int) $row->user_id : null,
            'is_secret' => (bool) $row->is_secret,
            'alive' => $row->deleted_at === null,
            'has_password' => (bool) $row->has_password,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function moveToBoard(array $ids, int $boardId): int
    {
        return $ids === [] ? 0 : Post::withTrashed()->whereKey($ids)->toBase()->update(['board_id' => $boardId]);
    }

    /**
     * {@inheritDoc}
     */
    public function getWithTrashedByIds(int $boardId, array $ids, bool $lock = false): \Illuminate\Database\Eloquent\Collection
    {
        return $ids === []
            ? new \Illuminate\Database\Eloquent\Collection
            : Post::withTrashed()->where('board_id', $boardId)->whereKey($ids)->orderBy('id')
                ->when($lock, fn ($query) => $query->lockForUpdate())->get();
    }

    /**
     * {@inheritDoc}
     */
    public function duplicate(Post $source, array $overrides): Post
    {
        $copy = $source->replicate();
        $copy->timestamps = false;
        $copy->forceFill([
            'created_at' => $source->created_at,
            'updated_at' => $source->updated_at,
            'view_count' => 0,
            'scrap_count' => 0,
            'reaction_counts' => null,
            ...$overrides,
        ])->save();

        return $copy;
    }

    /**
     * {@inheritDoc}
     */
    public function saveWithoutTouching(Post $post, array $attributes): Post
    {
        $timestamps = $post->timestamps;
        $post->timestamps = false;
        $post->forceFill($attributes)->save();
        $post->timestamps = $timestamps;

        return $post;
    }

    /**
     * {@inheritDoc}
     */
    public function copySummary(int $boardId): array
    {
        $base = Post::query()->where('board_id', $boardId)->whereNull('deleted_at');

        return [
            'posts' => (int) (clone $base)->count(),
            'roots' => (int) (clone $base)->whereNull('parent_id')->count(),
            'max_post_id' => (int) Post::withTrashed()->where('board_id', $boardId)->max('id'),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function usedCategories(int $boardId): array
    {
        // audit:allow query-unbounded-get reason: 글마다가 아니라 서로 다른 분류 이름만 가져온다 (운영자가 정한 분류 수만큼)
        return Post::query()
            ->where('board_id', $boardId)
            ->whereNull('deleted_at')
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->map(fn ($category): string => (string) $category)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function rootIdsForCopy(int $boardId, int $afterId, int $maxId, int $limit): array
    {
        return Post::query()
            ->where('board_id', $boardId)
            ->whereNull('parent_id')
            ->whereNull('deleted_at')
            ->where('id', '>', $afterId)
            ->where('id', '<=', $maxId)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
