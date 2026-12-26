<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\TotalRelation;
use App\Enums\UserStatus;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Enums\NewSecretVisibility;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardNew;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardFeedUrl;
use Modules\Sirsoft\Board\Support\BoardManageScope;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\BoardReadScope;
use Modules\Sirsoft\Board\Support\BoardScreenUrl;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;
use Modules\Sirsoft\Board\Support\SecretContentGate;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;

/**
 * 새글 모음 — 전체 게시판의 새 글과 댓글을 한 목록으로 내주고, 권한자에게 골라 지우기를 제공합니다.
 *
 * **캐시하지 않는다.** 열람자의 권한 집합이 결과를 가르므로 공용 캐시가 성립하지 않고, 사용자별
 * 캐시는 키가 폭발한다. 총 건수는 상한 집계(`BoundedPaginator`)로 낸다 — 보존 기간(기본 90일)이
 * 행 수를 유계로 묶어 준다.
 *
 * 권한은 **쿼리에 밀어넣는다**(「캐시 뒤 필터」가 아니다) — 캐시 뒤에 필터를 걸면 `per_page` 20을
 * 달라는 요청에 0~20건이 돌아와 쪽 나눔을 만들 수 없다.
 */
class BoardNewService
{
    use FormatsBoardDate;

    /**
     * 한 번에 지울 수 있는 최대 건수 (요청 검증과 같은 상한)
     */
    public const DELETE_MAX = 100;

    /**
     * @param  BoardNewRepositoryInterface  $boardNewRepository  집계 테이블 Repository
     * @param  BoardService  $boardService  게시판 집합·권한 판정
     * @param  PostService  $postService  글 삭제(연쇄 정리·훅 포함) 재사용
     * @param  CommentService  $commentService  댓글 삭제 재사용
     * @param  UserRepositoryInterface  $userRepository  회원 필터(uuid → id) 해석
     * @param  BoardRepositoryInterface  $boards  게시판 저장소 (피드 켠 게시판 존재 여부)
     * @param  BoardDisplayNames  $displayNames  작성자 표시 이름 (게시판별 설정)
     */
    public function __construct(
        private readonly BoardNewRepositoryInterface $boardNewRepository,
        private readonly BoardService $boardService,
        private readonly PostService $postService,
        private readonly CommentService $commentService,
        private readonly UserRepositoryInterface $userRepository,
        private readonly BoardRepositoryInterface $boards,
        private readonly BoardDisplayNames $displayNames,
    ) {}

    /**
     * 새글 모음 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $input  검증된 질의 (`view`·`board`·`user`·`page`·`per_page`·`from`·`to`)
     * @param  User|null  $viewer  열람자 (null 이면 비회원)
     * @return array{data: array<int, array<string, mixed>>, pagination: array<string, mixed>, query: array<string, mixed>, available_boards: array<int, array<string, mixed>>, abilities: array<string, bool>} 목록 응답
     */
    public function list(array $input, ?User $viewer = null): array
    {
        $viewer ??= Auth::user();
        $perPage = $this->normalizePerPage($input['per_page'] ?? null);
        $page = max(1, (int) ($input['page'] ?? 1));
        // 모르는 값은 'all' 로 떨어뜨린다 — 공개 화면의 주소를 손으로 고친 방문자에게 오류를 보이지 않는다
        $requestedView = (string) ($input['view'] ?? 'all');
        $view = in_array($requestedView, ['all', 'posts', 'comments'], true) ? $requestedView : 'all';

        // 목록을 볼 수 있는 활성 게시판 — 권한 판정의 출발점이다(비회원은 guest 역할 기준). 행은 목록 판정이고,
        // 미리보기는 행마다 글 읽기로 다시 판정한다(1.3.3 B-3)
        $boards = $this->boardService->getListableActiveBoards();
        $boardIds = $boards->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $requestedBoard = trim((string) ($input['board'] ?? ''));
        $requestedUser = trim((string) ($input['user'] ?? ''));

        $selectedBoard = $this->resolveBoardFilter($boards, $requestedBoard);
        $filterUser = $this->resolveUserFilter($requestedUser);
        $userId = $filterUser !== null ? (int) $filterUser->id : null;

        // 필터를 **요청했는데 해석되지 않았다**면 결과는 빈 목록이다 — 전체 목록으로 되돌리면
        // 「그 게시판만」을 요청한 사람이 전체를 받고, 주소를 공유받은 사람은 자기가 무엇을 보고
        // 있는지 알 수 없다. 열람 집합 밖 게시판과 없는 게시판이 같은 모양이라는 설계는 그대로다
        // (둘 다 빈 목록 — 존재 여부를 알려 주지 않는다). 2026-12-01 라이브 실측으로 발견.
        $unresolvedFilter = ($requestedBoard !== '' && $selectedBoard === null)
            || ($requestedUser !== '' && $userId === null);

        $filters = [
            'view' => $view,
            'board_id' => $selectedBoard?->id,
            'user_id' => $userId,
            'from' => $input['from'] ?? null,
            'to' => $input['to'] ?? null,
        ];

        $context = [
            'filters' => $filters,
            'board_ids' => $boardIds,
            'viewer_id' => $viewer?->id,
        ];
        HookManager::doAction('sirsoft-board.post.before_new_list', $context);

        // 요청한 게시판이 열람 집합 밖이면 결과가 비어야 한다 — 「없는 게시판」과 같은 모양으로
        // 응답한다(존재 여부를 알려 주지 않는다).
        $boardScopeIds = match (true) {
            $unresolvedFilter => [],
            $filters['board_id'] !== null => [(int) $filters['board_id']],
            default => $boardIds,
        };

        $readScope = BoardReadScope::resolve($boards, $viewer, 'posts.list');
        $secretHiddenBoardIds = $this->secretHiddenBoardIds($boards);
        $extensions = PostQueryExtensions::collect(['board_new'], ['audience' => 'user']);

        if ($boardScopeIds === []) {
            $items = [];
            $pagination = $this->emptyPagination($perPage, $page);
        } else {
            $pageResult = $this->boardNewRepository->getNewList(
                $boardScopeIds,
                $filters,
                $perPage,
                $page,
                $readScope,
                $secretHiddenBoardIds,
                $extensions,
            );

            // 표시 이름에 쓰이는 회원 값을 한 번에 읽어 둔다. 여러 게시판이 섞인 목록이라 게시판은
            // 넘기지 않는다(등록된 추가 항목 종류 전부에 대비한다).
            $this->displayNames->preload(
                $pageResult->getCollection()->map(fn (BoardNew $row) => $row->newable)->filter()->all(),
                $this->displayNames->areaFor(),
            );

            $items = $pageResult->getCollection()
                ->map(fn (BoardNew $row) => $this->present($row))
                ->filter()
                ->values()
                ->all();

            $pagination = [
                'current_page' => $pageResult->currentPage(),
                'per_page' => $pageResult->perPage(),
                'total' => $pageResult->total(),
                'total_relation' => $pageResult->totalRelation()->value,
                // 상한에서 잘렸으면 마지막 페이지를 모른다 — null 이면 화면이 「마지막으로」를 감춘다
                'last_page' => $pageResult->lastPage(),
                'has_more_pages' => $pageResult->hasMorePages(),
                // 지금 쪽의 행 범위 — 관리자 목록의 「총 N건 중 a–b」 가 쓴다. 행이 없으면 둘 다 null 이다
                'from' => $pageResult->firstItem(),
                'to' => $pageResult->lastItem(),
            ];
        }

        $result = [
            'data' => $items,
            'pagination' => $pagination,
            // 적용된 값을 되돌려준다 — 모르는 값이 무엇으로 떨어졌는지 화면이 알 수 있게
            'query' => [
                'view' => $view,
                'board' => $selectedBoard?->slug ?? '',
                'user' => $userId !== null ? (string) ($input['user'] ?? '') : '',
                // 필터 대상 회원의 표시 이름 — 화면의 필터 칩이 쓴다. 이 쪽에 그 회원의 행이 없어도(새글이 없는
                // 회원, 끝을 넘긴 쪽) 이름이 나오게 목록 행과 별개로 싣는다. 목록 행과 같은 표시 이름 규칙을
                // 거친 값이고(게시판을 골랐으면 그 게시판 설정, 아니면 기본 설정), 필터가 없으면 null 이다.
                'user_name' => $this->filterUserName($filterUser, $selectedBoard),
                'per_page' => $perPage,
                'page' => $page,
            ],
            'available_boards' => $boards->map(fn (Board $board) => [
                'slug' => $board->slug,
                'name' => $board->getLocalizedName(),
            ])->values()->all(),
            // 통합 피드 주소 — RSS 를 켠 게시판이 하나도 없으면 피드 자체가 404 이므로 `null` 이고,
            // 화면은 이 값이 있을 때만 아이콘을 그린다. 열람 권한과 무관한 값이다(피드는 비회원 공개 글만 싣는다).
            // audit:allow service-direct-data-access reason: BoardFeedUrl 은 모델이 아니라 라우트 주소 조립 헬퍼다(DB 접근 없음) — 피드 존재 여부는 바로 위 저장소가 판정한다
            'feed_url' => $this->boards->hasFeedEnabledBoard() ? BoardFeedUrl::all() : null,
            'abilities' => [
                'can_manage' => $this->canManage($viewer),
            ],
        ];

        // 권한 필터 **뒤에** 발행한다 — 기존 목록 결과 훅과 같은 자리다
        $result = HookManager::applyFilters('sirsoft-board.post.filter_new_list_result', $result, $context);
        HookManager::doAction('sirsoft-board.post.after_new_list', $result, $context);

        return $result;
    }

    /**
     * 고른 글·댓글을 지웁니다.
     *
     * 기존 단건·일괄 삭제 경로를 그대로 재사용한다 — 글 삭제는 댓글·첨부·자손 답글까지 한
     * 트랜잭션으로 연쇄 소프트 삭제하고 훅·캐시 무효화를 발화한다. 새 경로가 그것을 다시 쓰지
     * 않으면 연쇄 정리가 빠진다.
     *
     * 없는 ID 에 `exists` 규칙을 걸지 않는다 — 목록이 살짝 낡았다는 이유로 정상 항목까지 422 로
     * 막지 않고, 건너뜀 사유로 알린다(일괄 처리 선례와 같은 모양).
     *
     * @param  array<int, array<string, mixed>>  $items  `{type, board, id}` 목록
     * @param  User|null  $actor  실행자
     * @return array{affected_count: int, affected_ids: array<int, int>, skipped: array<int, array<string, mixed>>} 결과
     */
    public function deleteMany(array $items, ?User $actor = null): array
    {
        $actor ??= Auth::user();

        $affectedIds = [];
        $skipped = [];

        // 글은 게시판별로 묶어 기존 일괄 삭제를 그대로 쓴다 — 건너뜀 사유 모양과 게시판 스코프
        // 전량 거부(403)까지 선례와 같아진다.
        $postIdsByBoard = [];
        $commentItems = [];

        foreach ($items as $item) {
            $type = (string) ($item['type'] ?? '');
            $slug = (string) ($item['board'] ?? '');
            $id = (int) ($item['id'] ?? 0);

            if ($slug === '' || $id <= 0) {
                $skipped[] = $this->skippedEntry($id, 'not_found');

                continue;
            }

            if ($type === 'post') {
                $postIdsByBoard[$slug][] = $id;
            } elseif ($type === 'comment') {
                $commentItems[] = ['slug' => $slug, 'id' => $id];
            } else {
                $skipped[] = $this->skippedEntry($id, 'not_found');
            }
        }

        foreach ($postIdsByBoard as $slug => $ids) {
            $result = $this->postService->bulkAction($slug, 'delete', $ids);
            $affectedIds = array_merge($affectedIds, $result['affected_ids'] ?? []);
            $skipped = array_merge($skipped, $result['skipped'] ?? []);
        }

        // 댓글도 글과 **같은 게시판 단위 스코프**를 받는다. 글은 `PostService::bulkAction()` 안에서
        // `BoardManageScope::assert()` 가 돌지만 댓글 삭제 경로에는 그 가드가 없다 — 여기서 걸지
        // 않으면 「본인이 만든 게시판만」으로 위임받은 관리자가 남의 게시판 댓글을 지울 수 있고,
        // 같은 요청의 글은 막히는데 댓글만 통과하는 비대칭이 생긴다(스코프 강제 원장이 이 비대칭을
        // 잡았다). 스코프 밖이 섞이면 아무것도 지우지 않고 전량 거부한다(일괄 처리 선례와 같다).
        foreach (array_unique(array_map(fn (array $item) => $item['slug'], $commentItems)) as $commentSlug) {
            BoardManageScope::assert($commentSlug);
        }

        foreach ($commentItems as $item) {
            try {
                $comment = $this->commentService->getComment($item['slug'], $item['id']);
            } catch (ModelNotFoundException) {
                $skipped[] = $this->skippedEntry($item['id'], 'not_found');

                continue;
            }

            if ($comment->deleted_at !== null) {
                $skipped[] = $this->skippedEntry($item['id'], 'already_deleted', $comment->content);

                continue;
            }

            try {
                $this->commentService->deleteComment($item['slug'], $item['id'], 'admin');
                $affectedIds[] = $item['id'];
            } catch (\Exception) {
                // 한 건의 실패가 나머지를 막지 않는다 — 사유만 남기고 계속한다
                $skipped[] = $this->skippedEntry($item['id'], 'error', $comment->content);
            }
        }

        return [
            'affected_count' => count($affectedIds),
            'affected_ids' => array_values(array_map('intval', $affectedIds)),
            'skipped' => $skipped,
        ];
    }

    /**
     * 집계 행 하나를 화면이 그릴 모양으로 바꿉니다.
     *
     * 비밀글·블라인드 본문 미리보기는 **게이트를 거쳐** 빈 문자열로 만든다(사본 금지).
     *
     * @param  BoardNew  $row  집계 행
     * @return array<string, mixed>|null 항목 (대상을 해석하지 못하면 null — 조회 뒤 사라진 경우)
     */
    private function present(BoardNew $row): ?array
    {
        $target = $row->newable;

        if ($target === null) {
            return null;
        }

        $isComment = $target instanceof Comment;
        $board = $target->board;
        $slug = $board?->slug;

        $parentPost = $isComment ? $target->post : null;
        $titleSource = $isComment ? $parentPost : $target;

        if ($titleSource === null) {
            return null;
        }

        $isSecret = (bool) ($isComment ? $parentPost->is_secret : $target->is_secret);
        $canSeeBody = $this->canSeeBody($target, $parentPost, $slug);

        return [
            'id' => (int) $row->id,
            'type' => $isComment ? 'comment' : 'post',
            'target_id' => (int) $target->id,
            'board_slug' => $slug ?? '',
            'board_name' => $board?->getLocalizedName() ?? '',
            'post_id' => (int) ($isComment ? $parentPost->id : $target->id),
            'title' => (string) $titleSource->title,
            // 댓글 행은 본문 미리보기 대신 부모 글 제목을 보이고 링크도 그 글로 간다
            'url' => $slug !== null ? BoardScreenUrl::post($slug, $isComment ? $parentPost->id : $target->id) : '',
            'is_secret' => $isSecret,
            'is_reply' => ! $isComment && $target->parent_id !== null,
            'comment_count' => $isComment ? null : (int) ($target->comments_count ?? 0),
            'author' => $this->author($target, $board),
            'content_preview' => $canSeeBody ? $this->preview($isComment ? $target->content : $target->content) : '',
            'created_at' => $this->formatCreatedAt($row->created_at),
            'created_at_formatted' => $this->formatCreatedAtFormat(
                $row->created_at,
                g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard')
            ),
            'is_new' => $this->isNew($row, $board),
        ];
    }

    /**
     * 이 열람자가 이 항목의 본문 미리보기를 받을 수 있는지 판정합니다.
     *
     * 비밀글은 `SecretContentGate`, 블라인드·삭제는 `PostContentGate` — 둘 다 단일 출처다.
     *
     * @param  Post|Comment  $target  집계 대상
     * @param  Post|null  $parentPost  댓글이면 부모 글
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 미리보기 노출 가능 여부
     */
    private function canSeeBody(Post|Comment $target, ?Post $parentPost, ?string $slug): bool
    {
        $request = request();
        $post = $target instanceof Comment ? $parentPost : $target;
        $board = $post?->board;

        // 글 읽기 권한과 그 범위(1.3.3) — 목록 보기만 있는 열람자에게는 제목만 보인다
        if ($post === null || $board === null || ! BoardReadGate::canOpen($board, $post)) {
            return false;
        }

        if ($target instanceof Comment) {
            // 댓글 행의 본문은 댓글 조회 권한과 그 범위(본인 댓글만 등)도 통과해야 한다(결함 ③)
            if (! BoardReadGate::canOpenComment($board, $post, $target)) {
                return false;
            }

            if ($parentPost->is_secret && ! app(SecretContentGate::class)->canView($parentPost, $request)) {
                return false;
            }

            if ($target->is_secret
                && ! app(SecretContentGate::class)->canViewSecretComment($target, $parentPost, $request)) {
                return false;
            }

            return true;
        }

        if ($target->is_secret && ! app(SecretContentGate::class)->canView($target, $request)) {
            return false;
        }

        // 블라인드 열람 판정(작성자 본인·게시판 관리자)은 **블라인드 글에만** 건다. 공개 글에도 걸면
        // 작성자와 관리자 말고는 미리보기가 항상 비게 된다. 목록 쿼리가 블라인드 글을 이미 빼지만,
        // 조회와 직렬화 사이에 상태가 바뀐 글의 본문이 새지 않게 여기서도 본다.
        if ($target->status === PostStatus::Blinded) {
            return app(PostContentGate::class)->canViewBlinded(
                $target->user_id !== null ? (int) $target->user_id : null,
                $request,
                $slug,
            );
        }

        return true;
    }

    /**
     * 본문 미리보기 문자열을 만듭니다 (태그 제거 + 길이 제한).
     *
     * @param  string|null  $content  원본 본문
     * @return string 미리보기
     */
    private function preview(?string $content): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $content)) ?? '');

        return mb_substr($plain, 0, 120);
    }

    /**
     * 목록 행의 작성자 블록을 만듭니다.
     *
     * 글 목록(`PostResource`)과 **같은 키**를 싣는다 — 아바타와 이름 메뉴를 그리는 화면 컴포넌트가
     * `avatar`·`status`·`profile_public` 을 읽는다. 셋 중 하나라도 빠지면 그 화면에서만 아바타가
     * 사라지거나 프로필을 닫은 회원의 메뉴가 열린다.
     *
     * 이름은 반드시 게시판별 표시 이름 설정을 거친다. 회원 관계에서 닉네임을 바로 읽으면 게시판이
     * 가려 놓은 이름이 이 목록에서만 풀린다(여러 게시판을 가로지르는 목록이라 더 넓게 샌다).
     *
     * @param  Post|Comment  $target  집계 대상
     * @param  Board|null  $board  그 항목의 게시판 (표시 이름 설정의 기준)
     * @return array<string, mixed> 작성자 블록
     */
    private function author(Post|Comment $target, ?Board $board): array
    {
        $isGuest = $target->user_id === null;
        // 이름이 없으면 글 목록과 같이 null — 빈 문자열로 바꾸면 화면의 「알 수 없음」 대체 문구가 걸리지 않는다
        $name = $this->displayNames->authorOf($target, $this->displayNames->areaFor(), $board);
        $user = $target->relationLoaded('user') ? $target->getRelation('user') : null;

        // 비회원이거나 계정이 지워진 회원 — 비회원 여부는 글쓴이 자리가 아니라 `user_id` 로 가른다
        if (! $user instanceof User) {
            return [
                'uuid' => null,
                'name' => $name,
                'avatar' => null,
                'status' => null,
                'profile_public' => false,
                'is_guest' => $isGuest,
            ];
        }

        $isWithdrawn = UserStatus::tryFrom($user->status) === UserStatus::Withdrawn;

        $block = [
            'uuid' => $user->uuid,
            'name' => $name,
            'avatar' => $isWithdrawn ? null : $user->getAvatarUrl(),
            'status' => $user->status,
            'profile_public' => ! $isWithdrawn && $user->profile_public !== false,
            'is_guest' => $isGuest,
        ];

        // 관리자 화면 응답에만 이메일과 실명을 더한다(게시글 관리 목록과 같은 키) — 이름에 마우스를 올리면 보이는 값이다.
        // 판정은 「요청이 관리자 컨트롤러에 도달했는가」 하나라 사용자용 주소로는 관리 권한자가 불러도 실리지 않는다
        // (본인 예외도 두지 않는다 — 공개 목록에 이메일 키가 생기지 않게 한다). 실명은 회원 조회 권한이 있고 표시
        // 이름과 다를 때만 실린다(판정은 코어 회원 이름 표현기).
        if ($this->displayNames->isAdminRequest()) {
            $block['email'] = $isWithdrawn ? null : $user->email;
            $block = $this->displayNames->withRealName($block, $user, $name);
        }

        return $block;
    }

    /**
     * 「새 글」 배지를 붙일지 판정합니다 (게시판 설정 시간 기준, 0 이면 붙이지 않음).
     *
     * @param  BoardNew  $row  집계 행
     * @param  Board|null  $board  게시판
     * @return bool 새 글 여부
     */
    private function isNew(BoardNew $row, ?Board $board): bool
    {
        $hours = (int) ($board?->new_display_hours ?? g7_module_settings('sirsoft-board', 'basic_defaults.new_display_hours', 24));

        return $hours > 0 && $row->created_at !== null && $row->created_at->diffInHours(now()) < $hours;
    }

    /**
     * 비밀글을 목록에서 빼는 게시판 ID 집합을 구합니다.
     *
     * @param  Collection<int, Board>|\Illuminate\Database\Eloquent\Collection<int, Board>  $boards  열람 가능한 게시판
     * @return array<int, int> 게시판 ID 배열
     */
    private function secretHiddenBoardIds($boards): array
    {
        return $boards
            ->filter(fn (Board $board) => ($board->new_secret_visibility ?? NewSecretVisibility::Title) === NewSecretVisibility::Hidden)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * 게시판 필터 값을 열람 가능한 게시판으로 해석합니다.
     *
     * @param  Collection<int, Board>|\Illuminate\Database\Eloquent\Collection<int, Board>  $boards  열람 가능한 게시판
     * @param  string|null  $slug  요청한 게시판 슬러그
     * @return Board|null 해석된 게시판 (없거나 열람 불가면 null)
     */
    private function resolveBoardFilter($boards, ?string $slug): ?Board
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        return $boards->firstWhere('slug', $slug);
    }

    /**
     * 회원 필터 값(uuid)을 회원으로 해석합니다.
     *
     * 숫자 id 가 아니라 uuid 를 받는다 — 숫자 id 는 남의 활동을 순서대로 뒤지는 단서가 된다.
     *
     * @param  string|null  $uuid  회원 uuid
     * @return User|null 회원 (없으면 null)
     */
    private function resolveUserFilter(?string $uuid): ?User
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }

        return $this->userRepository->findByUuid($uuid);
    }

    /**
     * 필터 대상 회원의 표시 이름을 구합니다 (목록 행의 작성자 이름과 같은 규칙).
     *
     * 회원 관계에서 닉네임을 바로 읽지 않는다 — 게시판이 가려 놓은 이름이 이 값으로 풀린다.
     *
     * @param  User|null  $user  필터 대상 회원 (필터가 없거나 해석되지 않으면 null)
     * @param  Board|null  $board  함께 고른 게시판 (없으면 기본 표시 이름 설정)
     * @return string|null 표시 이름 (구하지 못하면 null — 화면은 이름 없는 문구를 쓴다)
     */
    private function filterUserName(?User $user, ?Board $board): ?string
    {
        if ($user === null) {
            return null;
        }

        $name = trim((string) ($this->displayNames->name($user, null, $this->displayNames->areaFor(), $board) ?? ''));

        return $name !== '' ? $name : null;
    }

    /**
     * 「골라 지우기」 권한을 판정합니다.
     *
     * 교차 게시판 자원이라 게시판별 권한이 아니라 모듈 레벨 권한을 본다 — 사용자 화면의 삭제
     * 버튼과 관리자 화면이 **같은 키**를 본다(같은 동작을 하므로 키를 둘로 쪼개지 않는다).
     *
     * @param  User|null  $viewer  열람자
     * @return bool 삭제 가능 여부
     */
    private function canManage(?User $viewer): bool
    {
        return $viewer !== null && PermissionHelper::check('sirsoft-board.new.manage', $viewer);
    }

    /**
     * `per_page` 를 허용 범위로 자릅니다.
     *
     * 0·음수는 페이지네이터에서 나눗셈 오류가 되므로 접근자에서 자른다(내 활동 API 선례).
     *
     * @param  mixed  $value  요청값
     * @return int 1~100 으로 자른 값 (미지정은 20)
     */
    private function normalizePerPage(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 20;
        }

        return min(max((int) $value, 1), 100);
    }

    /**
     * 빈 결과의 쪽나눔 모양을 만듭니다.
     *
     * @param  int  $perPage  페이지당 건수
     * @param  int  $page  페이지 번호
     * @return array<string, mixed> 쪽나눔
     */
    private function emptyPagination(int $perPage, int $page): array
    {
        return [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => 0,
            'total_relation' => TotalRelation::Exact->value,
            'last_page' => 1,
            'has_more_pages' => false,
            'from' => null,
            'to' => null,
        ];
    }

    /**
     * 건너뜀 항목을 일괄 처리 선례와 같은 모양으로 만듭니다.
     *
     * @param  int  $id  대상 ID
     * @param  string  $reason  사유 코드
     * @param  string|null  $title  표시할 제목·본문 요약
     * @return array<string, mixed> 건너뜀 항목
     */
    private function skippedEntry(int $id, string $reason, ?string $title = null): array
    {
        return [
            'id' => $id,
            'reason' => $reason,
            'reason_label' => __("sirsoft-board::messages.posts_bulk.skip_reasons.{$reason}"),
            'title' => $title,
        ];
    }
}
