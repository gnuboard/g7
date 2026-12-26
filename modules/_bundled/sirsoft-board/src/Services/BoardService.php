<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\StorageInterface;
use App\Contracts\Repositories\MenuRepositoryInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\ExtensionOwnerType;
use App\Enums\UserStatus;
use App\Exceptions\PermissionEscalationException;
use App\Extension\HookManager;
use App\Extension\Traits\ClearsTemplateCaches;
use App\Fields\FieldSetRegistry;
use App\Helpers\PermissionHelper;
use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use App\Repositories\Concerns\ResolvesSortSpec;
use App\Services\MenuService;
use App\Services\RoleService;
use App\Support\PermissionEscalationGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Exceptions\BoardCopyFailedException;
use Modules\Sirsoft\Board\Exceptions\BoardCopyInProgressException;
use Modules\Sirsoft\Board\Exceptions\BulkApplyAbortedException;
use Modules\Sirsoft\Board\Exceptions\MenuAlreadyExistsException;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Http\Requests\Admin\BulkApplySettingsRequest;
use Modules\Sirsoft\Board\Http\Resources\BoardResource;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardGroupRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\CommentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostLinkRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRelocationRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\ReactionRepositoryInterface;
use Modules\Sirsoft\Board\Services\Concerns\ResolvesRowStorage;
use Modules\Sirsoft\Board\Services\ContentMedia\BoardContentMediaService;
use Modules\Sirsoft\Board\Support\BoardAdminNotificationPermissions;
use Modules\Sirsoft\Board\Support\BoardPermissionCacheKeys;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\BoardReadScope;
use Modules\Sirsoft\Board\Support\PostBodySearchScope;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;
use Modules\Sirsoft\Board\Support\PostThumbnailUrl;
use Modules\Sirsoft\Board\Support\ReadHookContext;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시판 관리 서비스 클래스
 *
 * 게시판의 생성, 수정, 삭제 등 비즈니스 로직을 담당하며,
 * 훅 시스템과 캐시 관리 기능을 제공합니다.
 */
class BoardService
{
    use ClearsTemplateCaches;
    use FormatsBoardDate;
    use ResolvesRowStorage;
    use ResolvesSortSpec;

    /**
     * 관리자 게시판 목록 정렬 허용 컬럼 화이트리스트
     *
     * IndexBoardRequest 의 sort_by in: 목록과 동일해야 한다 (화면 ⊆ 게이트 ⊆ 저장소).
     * `name` 은 JSON 다국어 컬럼이라 제외한다.
     *
     * @var array<int, string>
     */
    private const BOARD_SORT_COLUMNS = [
        'id',
        'display_order',
        'slug',
        'type',
        'is_active',
        'posts_count',
        'comments_count',
        'created_at',
        'updated_at',
    ];

    /**
     * BoardService 생성자
     *
     * @param  BoardRepositoryInterface  $boardRepository  게시판 리포지토리
     * @param  PostRepositoryInterface  $postRepository  게시글 리포지토리
     * @param  CommentRepositoryInterface  $commentRepository  댓글 리포지토리
     * @param  AttachmentRepositoryInterface  $attachmentRepository  첨부파일 리포지토리
     * @param  BoardPermissionService  $permissionService  게시판 권한 서비스
     * @param  MenuService  $menuService  메뉴 서비스
     * @param  RoleService  $roleService  역할 서비스
     * @param  CacheInterface  $cache  캐시 드라이버
     * @param  MenuRepositoryInterface  $menuRepository  코어 메뉴 리포지토리 (메뉴 조회용)
     * @param  StorageInterface  $storage  스토리지 드라이버
     * @param  RoleRepositoryInterface  $roleRepository  코어 역할 리포지토리 (게시판별 역할 동기화용)
     * @param  UserRepositoryInterface  $userRepository  코어 사용자 리포지토리 (통계·UUID 변환용)
     * @param  PostLinkRepositoryInterface  $postLinkRepository  글 링크 리포지토리 (게시판 영구 삭제 때 링크를 글보다 먼저 지움)
     */
    public function __construct(
        private BoardRepositoryInterface $boardRepository,
        private PostRepositoryInterface $postRepository,
        private CommentRepositoryInterface $commentRepository,
        private AttachmentRepositoryInterface $attachmentRepository,
        private BoardPermissionService $permissionService,
        private MenuService $menuService,
        private RoleService $roleService,
        private CacheInterface $cache,
        private MenuRepositoryInterface $menuRepository,
        private StorageInterface $storage,
        private RoleRepositoryInterface $roleRepository,
        private UserRepositoryInterface $userRepository,
        private PostLinkRepositoryInterface $postLinkRepository
    ) {}

    /**
     * 직전 일괄 적용에서 범위 밖이라 건너뛴 게시판 (요청 단위 — 서비스는 요청마다 새로 만든다)
     *
     * @var array<int, array{id: int, slug: string, name: string, reason: string}>
     */
    private array $bulkApplySkipped = [];

    /**
     * 게시판 목록을 조회합니다.
     *
     * @param  array  $filters  필터 조건
     * @return LengthAwarePaginator 결과 값
     */
    public function getBoards(array $filters = [])
    {
        $query = $this->boardRepository->query();

        // 권한 스코프 필터링 (본인만/역할/전체)
        PermissionHelper::applyPermissionScope($query, 'sirsoft-board.boards.read');

        // 타입 필터
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        // 그룹 필터 (1.3.3) — 그룹 id 또는 `none`(그룹 없음)
        if (isset($filters['group']) && $filters['group'] !== '' && $filters['group'] !== null) {
            if ($filters['group'] === 'none') {
                $query->whereNull('board_group_id');
            } else {
                $query->where('board_group_id', (int) $filters['group']);
            }
        }

        // 검색어 필터 (name, slug)
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $locales = config('app.translatable_locales', ['ko', 'en']);

            $query->where(function ($q) use ($search, $locales) {
                $q->where('slug', 'like', "%{$search}%");

                foreach ($locales as $locale) {
                    $q->orWhere("name->{$locale}", 'like', "%{$search}%");
                }
            });
        }

        // 정렬 — 요청 유래 값은 닫힌 집합으로만 해석 (미허용 컬럼은 기본값 fallback: 이중 방어).
        // 기본은 관리자가 정한 표시 순서(오름차순)이고, 다른 컬럼을 고르면 방향 기본값은 종전처럼 desc 다.
        $defaultDirection = in_array($filters['sort_by'] ?? 'display_order', ['display_order', 'group'], true) ? 'asc' : 'desc';

        // 그룹별 묶기(1.3.3): 그룹 순서 → 게시판 순서. 그룹 없는 게시판은 맨 뒤(「그룹 없음」 구획)
        if (($filters['sort_by'] ?? null) === 'group') {
            $direction = ($filters['sort_order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            // 조인하지 않고 하위 질의로 정렬한다 — 조인하면 범위 조건(created_by)·검색(slug·name)이 두 표에서 모호해진다
            $query->orderByRaw('board_group_id IS NULL')
                ->orderBy(
                    app(BoardGroupRepositoryInterface::class)->query()->select('display_order')->whereColumn('board_groups.id', 'boards.board_group_id'),
                    $direction
                )
                ->orderBy('board_group_id', $direction)
                ->orderBy('display_order')
                ->orderBy('created_at')
                ->orderBy('id');

            $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 999);

            return $query->with('group')->paginate($perPage);
        }

        [$sortSpec] = $this->resolveSortSpec(
            $filters,
            self::BOARD_SORT_COLUMNS,
            'display_order',
            $defaultDirection,
        );
        $query->orderBy($sortSpec['column'], $sortSpec['direction']);

        // 비고유 컬럼 동률 구간에서도 전순서 보장 (페이지 경계 중복/누락 방지 규정).
        // 표시 순서의 동점은 「만든 순서」라 created_at·id 오름차순, 그 밖의 컬럼은 같은 방향의 id 로 정한다.
        if ($sortSpec['column'] === 'display_order') {
            $query->orderBy('created_at')->orderBy('id');
        } else {
            $query->orderBy('id', $sortSpec['direction']);
        }

        // 페이지네이션 (1~999 클램프 — 게이트 우회 내부 호출 대비 이중 방어)
        // 상한 999 는 IndexBoardRequest 와 동일해야 한다: 게시판은 운영자 등록
        // 설정성 테이블이라 전체 목록 셀렉트 소비처(999/200)가 이 값을 쓴다.
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 999);

        return $query->with('group')->paginate($perPage);
    }

    /**
     * ID로 게시판을 조회합니다.
     *
     * @param  int  $id  게시판 ID
     * @return Board 게시판 모델
     *
     * @throws ModelNotFoundException
     */
    public function getBoard(int $id): Board
    {
        $board = $this->boardRepository->findOrFail($id);

        // 권한 스코프 접근 체크 (본인만/역할/전체)
        if (! PermissionHelper::checkScopeAccess($board, 'sirsoft-board.boards.read')) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        return $board;
    }

    /**
     * 슬러그로 게시판을 조회합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $checkScope  admin scope 체크 여부 (User 컨텍스트에서는 false)
     * @return Board|null 게시판 모델 (없으면 null)
     */
    public function getBoardBySlug(string $slug, bool $checkScope = true): ?Board
    {
        $board = $this->boardRepository->findBySlug($slug);

        // 권한 스코프 접근 체크 (본인만/역할/전체)
        if ($checkScope && $board && ! PermissionHelper::checkScopeAccess($board, 'sirsoft-board.boards.read')) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        return $board;
    }

    /**
     * 슬러그로 게시판을 찾되 수정 범위(`sirsoft-board.boards.update` 스코프)까지 확인합니다.
     *
     * 게시판 하나에 쓰기 동작(썸네일 비우기 등)을 할 때 쓴다 — `getBoardBySlug()` 는 읽기 범위만 본다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return Board|null 게시판 모델 (없으면 null)
     *
     * @throws AccessDeniedHttpException 읽기 또는 수정 범위 밖의 게시판인 경우
     * @throws BoardCopyInProgressException 글 포함 복사로 채워지는 중인 게시판인 경우
     */
    public function getBoardForUpdateBySlug(string $slug): ?Board
    {
        $board = $this->getBoardBySlug($slug);

        if ($board && ! PermissionHelper::checkScopeAccess($board, 'sirsoft-board.boards.update')) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        if ($board) {
            $this->assertNotCopying((int) $board->id);
        }

        return $board;
    }

    /**
     * 활성화된 게시판 목록을 조회합니다.
     *
     * @param  string  $orderBy  정렬 기준 (기본: created_at)
     * @param  string  $orderDirection  정렬 방향 (기본: desc)
     * @return Collection 활성 게시판 컬렉션
     */
    public function getActiveBoards(
        string $orderBy = 'created_at',
        string $orderDirection = 'desc'
    ): Collection {
        return $this->boardRepository->getActiveBoardsOrdered($orderBy, $orderDirection);
    }

    /**
     * 활성 게시판 중 호출자가 글을 읽을 수 있는 게시판만 조회합니다 (posts.read).
     *
     * 본문 계열 값을 싣거나 글 읽기 범위로 거르는 경로가 쓴다. 게시판 이름·글 제목만 보이는 곳(게시판 모음·메뉴·최근글)은
     * {@see getListableActiveBoards}(목록 보기)를 쓴다.
     *
     * 기본 순서는 관리자가 정한 표시 순서다(같은 순서는 만든 순서·id).
     *
     * @param  string  $orderBy  정렬 기준 컬럼
     * @param  string  $orderDirection  정렬 방향
     * @return Collection 호출자가 열람 가능한 활성 게시판 컬렉션
     */
    public function getReadableActiveBoards(
        string $orderBy = 'display_order',
        string $orderDirection = 'asc'
    ): Collection {
        $user = Auth::user();

        return $this->getActiveBoards($orderBy, $orderDirection)
            ->filter(fn (Board $board) => $this->isBoardReadable($board, $user))
            ->values();
    }

    /**
     * 활성 게시판 중 호출자가 글 목록을 볼 수 있는 게시판만 조회합니다 (1.3.3, posts.list).
     *
     * 게시판 모음(/boards)·헤더 게시판 메뉴처럼 게시판 이름과 글 제목을 싣는 곳이 쓴다. 본문을 싣는 경로는
     * {@see getReadableActiveBoards}(글 읽기)를 그대로 쓴다.
     *
     * @param  string  $orderBy  정렬 기준 컬럼
     * @param  string  $orderDirection  정렬 방향
     * @return Collection 호출자가 목록을 볼 수 있는 활성 게시판 컬렉션
     */
    public function getListableActiveBoards(
        string $orderBy = 'display_order',
        string $orderDirection = 'asc'
    ): Collection {
        $user = Auth::user();

        return $this->getActiveBoards($orderBy, $orderDirection)
            ->filter(fn (Board $board) => $this->isBoardListable($board, $user))
            ->values();
    }

    /**
     * 호출자가 게시판의 글 목록을 볼 수 있는지 판정합니다 (1.3.3, posts.list).
     *
     * @param  Board  $board  대상 게시판
     * @param  User|null  $user  호출자 (null 이면 비회원)
     * @return bool 목록을 볼 수 있으면 true
     */
    private function isBoardListable(Board $board, ?User $user): bool
    {
        return BoardReadGate::canList($board, $user);
    }

    /**
     * 호출자가 게시판을 열람할 수 있는지 판정합니다.
     *
     * 게시판 목록 화면(/boards)·사용자 메뉴(board-menu)가 같은 기준을 쓰도록 한 곳에 둔다.
     *
     * @param  Board  $board  대상 게시판
     * @param  User|null  $user  호출자 (null 이면 비회원)
     * @return bool 열람 가능 여부
     */
    private function isBoardReadable(Board $board, ?User $user): bool
    {
        // 그룹 접근 제한까지 곱한 한 지점 판정(계획 B). null 이면 종전처럼 현재 로그인 회원(없으면 비회원)으로 판정한다
        return BoardReadGate::canRead($board, $user);
    }

    /**
     * 사용자 메뉴(board-menu)용 게시판 목록을 조회합니다.
     *
     * 공용 캐시(활성 게시판 전체)에서 꺼낸 뒤 호출자가 열람할 수 있는 게시판만 남긴다 — 캐시에 사용자별
     * 결과를 담지 않으므로 역할 권한이 바뀌어도 다음 요청에 바로 반영된다. 결과 훅 리스너에는 복제본을
     * 넘긴다: array 캐시 저장소는 직렬화 없이 같은 인스턴스를 돌려주므로 리스너가 모델 속성을 바꾸면
     * 같은 요청 안의 다음 호출이 오염된다.
     *
     * @return Collection 호출자가 열람할 수 있는 활성 게시판 컬렉션 (id, name, slug, display_order, created_at)
     */
    public function getMenuBoards(): Collection
    {
        $context = ReadHookContext::make();

        HookManager::doAction('sirsoft-board.board.before_menu_list', $context);

        $user = $context['user'];
        // 메뉴는 게시판으로 들어가는 길이다 — 목록 보기 권한으로 판정한다(1.3.3)
        $boards = $this->getCachedActiveBoardsForMenu()
            ->filter(fn (Board $board) => $this->isBoardListable($board, $user))
            ->map(fn (Board $board) => clone $board)
            ->values();

        $boards = HookManager::applyFilters('sirsoft-board.board.filter_menu_list_result', $boards, $context);

        HookManager::doAction('sirsoft-board.board.after_menu_list', $boards, $context);

        return $boards;
    }

    /**
     * 사용자 게시판 목록 화면(/boards)용 게시판 목록을 조회합니다.
     *
     * 호출자가 열람할 수 있는 활성 게시판을 표시 순서로 돌려준다. 게시판별 최근글은 컨트롤러가
     * 이 결과(리스너가 고친 목록)에 붙인다.
     *
     * @param  int  $recentPostsLimit  게시판별 최근글 개수(요청 값 — 리스너 판단용)
     * @return Collection 호출자가 열람할 수 있는 활성 게시판 컬렉션
     */
    public function getPublicBoardList(int $recentPostsLimit = 0): Collection
    {
        $context = ReadHookContext::make(['recent_posts_limit' => $recentPostsLimit]);

        HookManager::doAction('sirsoft-board.board.before_public_list', $context);

        // 게시판 모음은 게시판 이름·글 제목을 싣는다 — 목록 보기 권한으로 판정한다(1.3.3)
        $boards = $this->getListableActiveBoards();

        // 소속 그룹을 한 번에 적재한다(응답의 group 필드) — 그룹에 든 게시판이 없으면 조회하지 않는다
        if ($boards->contains(fn (Board $board) => $board->board_group_id !== null)) {
            Collection::make($boards->all())->loadMissing('group');
        }

        $boards = HookManager::applyFilters('sirsoft-board.board.filter_public_list_result', $boards, $context);

        HookManager::doAction('sirsoft-board.board.after_public_list', $boards, $context);

        return $boards;
    }

    /**
     * 사용자 게시판 상세 정보를 조회합니다.
     *
     * 없거나 비활성인 게시판은 null 이다(존재 여부를 숨기려고 컨트롤러가 404 로 응답). 그때는 조회 전
     * 훅만 발행하고 결과·조회 후 훅은 발행하지 않는다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return Board|null 활성 게시판 (없거나 비활성이면 null)
     */
    public function getPublicBoardBySlug(string $slug): ?Board
    {
        $context = ReadHookContext::make(['slug' => $slug]);

        HookManager::doAction('sirsoft-board.board.before_public_show', $context);

        $board = $this->getBoardBySlug($slug, checkScope: false);

        if (! $board || ! $board->is_active) {
            return null;
        }

        $board = HookManager::applyFilters('sirsoft-board.board.filter_public_show_result', $board, $context);

        HookManager::doAction('sirsoft-board.board.after_public_show', $board, $context);

        return $board;
    }

    /**
     * 활성 게시판 중 호출자가 글 목록을 볼 수 없는 게시판의 ID 목록을 반환합니다 (1.3.3, posts.list).
     *
     * 여러 게시판을 가로지르는 사용자 활동 목록(공개 프로필 작성글·내가 댓글 단 글·스크랩·반응·신고·내 댓글)의 **행**은
     * 목록 판정이다(B-3). 저장소는 이 ID 를 쿼리 단계에서 빼 페이지 건수와 행 수를 맞춘다. 행의 본문 계열 값은
     * {@see getBodyHiddenActiveBoardSlugs}(글 읽기)로 따로 비운다.
     *
     * @return array<int, int> 호출자가 목록을 볼 수 없는 활성 게시판 ID 배열 (비로그인은 guest 기준)
     */
    public function getUnlistableActiveBoardIds(): array
    {
        $user = Auth::user();

        return $this->boardRepository->getActiveBoardsList()
            ->reject(fn ($board) => BoardReadGate::canList($board, $user))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * 목록은 볼 수 있지만 글은 읽을 수 없는 활성 게시판의 slug 목록을 반환합니다 (1.3.3).
     *
     * 사용자 활동 목록이 이 게시판 행의 본문 계열 값(본문 일부 `content_plain` 등)을 비우는 데 쓴다.
     *
     * @return array<int, string> 게시판 slug 배열
     */
    public function getBodyHiddenActiveBoardSlugs(): array
    {
        $user = Auth::user();

        return $this->boardRepository->getActiveBoardsList()
            ->filter(fn ($board) => BoardReadGate::canList($board, $user) && ! BoardReadGate::canRead($board, $user))
            ->pluck('slug')
            ->map(fn ($slug) => (string) $slug)
            ->values()
            ->all();
    }

    /**
     * 여러 게시판을 가로지르는 내 목록(스크랩·반응)에서 검색어가 본문으로 걸려도 되는 범위를 반환합니다.
     *
     * 게시판 목록 검색과 같은 판정을 게시판마다 묻는다. 글 읽기 권한이 없는 게시판은 내 글만 걸리고, 비활성 게시판은
     * 권한과 무관하게 내 글과 열린 글만 걸린다.
     *
     * @return PostBodySearchScope 본문 검색 범위 (호출자 기준)
     */
    public function myListBodySearchScope(): PostBodySearchScope
    {
        return $this->crossBoardBodySearchScope($this->boardRepository->all(), false);
    }

    /**
     * 여러 게시판을 가로지르는 관리자 목록(스크랩·반응)에서 검색어가 본문으로 걸려도 되는 범위를 반환합니다.
     *
     * 목록 조회 권한만으로는 읽을 수 없는 게시판의 글과 남의 비밀글·블라인드 글·삭제된 글이 본문으로 걸리지 않는다. 관리자 목록은 비활성 게시판도
     * 보이므로 모든 게시판을 관리자 글 상세와 같은 권한으로 묻는다.
     *
     * @return PostBodySearchScope 본문 검색 범위 (호출자 기준)
     */
    public function adminListBodySearchScope(): PostBodySearchScope
    {
        return $this->crossBoardBodySearchScope($this->boardRepository->all(), true);
    }

    /**
     * 게시판마다 열람 권한을 물어 본문 검색 범위를 만듭니다.
     *
     * @param  Collection  $boards  판정할 게시판
     * @param  bool  $admin  관리자 화면 검색 여부
     * @return PostBodySearchScope 본문 검색 범위 (호출자 기준)
     */
    private function crossBoardBodySearchScope(Collection $boards, bool $admin): PostBodySearchScope
    {
        // 권한 판정이 게시판마다 같은 게시판을 다시 조회하지 않도록, 방금 읽은 게시판을 요청 캐시에 실어 둔다
        $request = request();
        $request->attributes->set(
            BoardPermissionCacheKeys::BOARD_MODEL,
            $request->attributes->get(BoardPermissionCacheKeys::BOARD_MODEL, []) + $boards->keyBy('slug')->all()
        );

        $gate = app(PostContentGate::class);
        $readAction = $admin ? 'admin.posts.read' : 'posts.read';
        // 사용자 화면은 그룹 접근 제한까지 곱한다(관리자 유형 키는 그룹 제한을 받지 않는다 — S1)
        $readable = $boards->filter(fn ($board) => $admin
            ? PermissionHelper::check("sirsoft-board.{$board->slug}.admin.posts.read")
            : BoardReadGate::canRead($board));
        // 사용자 화면의 비활성 게시판은 열람 권한으로 넓히지 않는다
        $privileged = $admin ? $boards : $boards->where('is_active', true);
        $idsWhere = fn (callable $allowed): array => $privileged->filter($allowed)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        return new PostBodySearchScope(
            Auth::id(),
            $idsWhere(fn ($board) => $gate->canSearchAllSecretBodies($board->slug, $admin)),
            $idsWhere(fn ($board) => $gate->canSearchAllBlindedBodies($board->slug, $admin)),
            BoardReadScope::resolve($readable, null, $readAction),
            // 사용자 화면만 — 댓글 본문은 댓글 조회 권한과 그 범위도 본다
            commentScope: $admin ? null : BoardReadScope::resolve(BoardReadGate::filterReadable($boards, null, 'comments.read'), null, 'comments.read'),
        );
    }

    /**
     * 비회원이 읽을 수 있는 활성 게시판만 반환합니다 (열람자와 무관하게 **비회원 관점 고정**).
     *
     * 인증 없이 열리고 외부가 캐시·공유하는 산출물의 단일 기준이다 — 게시판 RSS 피드(게시판별·통합),
     * 공개 사이트맵, 새글 모음의 비회원 축이 모두 이 집합을 본다. 「로그인한 사람이 열어도 같은
     * 결과」가 계약이므로 `Auth::user()` 를 보지 않고 guest 역할의 권한만 판정한다 —
     * `PermissionHelper::check()` 는 인자를 비우면 **현재 로그인 사용자**로 떨어지므로 쓰지 않는다.
     *
     * @return Collection<int, Board> 비회원이 `posts.read` 를 가진 활성 게시판 (표시 순서)
     */
    public function guestReadableActiveBoards(): Collection
    {
        // 비회원은 접근 제한 그룹을 절대 통과하지 못한다(S2) — 판정은 BoardReadGate 한 곳
        return $this->getActiveBoards('display_order', 'asc')
            ->filter(fn (Board $board) => BoardReadGate::guestCanRead($board))
            ->values();
    }

    /**
     * 비회원이 글 목록을 볼 수 있는 활성 게시판만 반환합니다 (비회원 관점 고정, 1.3.3 posts.list).
     *
     * RSS 채널(게시판별·통합)·RSS head 링크·사이트맵의 게시판 주소가 쓴다. 항목 본문(rss_include_content)·사이트맵의 글
     * 주소는 {@see guestReadableActiveBoards}(비회원 글 읽기)로 따로 판정한다.
     *
     * @return Collection<int, Board> 비회원이 `posts.list` 를 가진 활성 게시판 (표시 순서)
     */
    public function guestListableActiveBoards(): Collection
    {
        return $this->getActiveBoards('display_order', 'asc')
            ->filter(fn (Board $board) => BoardReadGate::guestCanList($board))
            ->values();
    }

    /**
     * 비회원이 읽을 수 있는 활성 게시판의 ID 목록을 반환합니다 (비회원 관점 고정).
     *
     * 공개 사이트맵처럼 게시판을 스트림으로 순회하면서 「이 게시판을 실어도 되는가」만 묻는 쪽이 쓴다 —
     * 모델 컬렉션(`guestReadableActiveBoards()`)과 **같은 판정**을 쓰고 모양만 다르다.
     *
     * @return array<int, int> 비회원이 읽을 수 있는 활성 게시판 ID 배열
     */
    public function guestReadableActiveBoardIds(): array
    {
        return $this->guestReadableActiveBoards()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * 호출자가 **관리자 화면 기준**으로 글을 읽을 수 있는 활성 게시판 ID 목록을 반환합니다.
     *
     * 관리자 대시보드 최신글이 쓴다 — 종전에는 게시판별 권한을 전혀 보지 않아
     * `dashboard.view` 만 가진 위임 관리자가 `admin.posts.read` 없는 게시판의 글 제목과 작성자를
     * 비밀글까지 보았다(전수조사 ①). 사용자 축(`posts.read`)이 아니라 관리 축
     * (`admin.posts.read`)을 보는 이유는 대시보드가 관리자 화면이라는 것이다 — 사용자 축으로
     * 재면 관리 권한이 없는 게시판 글이 관리 화면에 그대로 남는다.
     *
     * @return array<int, int> 관리자 축으로 읽을 수 있는 활성 게시판 ID 배열 (없으면 빈 배열)
     */
    public function adminReadableActiveBoardIds(): array
    {
        $user = Auth::user();

        return $this->boardRepository->getActiveBoardsList()
            ->filter(fn ($board) => PermissionHelper::check("sirsoft-board.{$board->slug}.admin.posts.read", $user))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * 메뉴용 경량 게시판 목록을 조회합니다.
     *
     * id, name, slug만 조회하며 posts COUNT 쿼리를 실행하지 않습니다.
     *
     * @return Collection 활성 게시판 컬렉션
     */
    public function getActiveBoardsForMenu(): Collection
    {
        return $this->boardRepository->getActiveBoardsForMenu();
    }

    /**
     * 인기 게시판 목록을 조회합니다 (게시글 수 기준).
     *
     * @param  int  $limit  조회 개수
     * @return array<int, array<string, mixed>> 결과 배열
     */
    public function getPopularBoards(int $limit): array
    {
        // getActiveBoards()가 이미 posts_count를 단일 쿼리로 설정하므로 재사용
        $boards = $this->getActiveBoards();

        // 게시글 수 기준 정렬 후 제한
        return $boards->map(fn ($board) => [
            'id' => $board->id,
            'name' => $board->getLocalizedName(),
            'slug' => $board->slug,
            'description' => $board->getLocalizedDescription(),
            'posts_count' => $board->posts_count ?? 0,
        ])
            ->sortByDesc('posts_count')
            ->take($limit)
            ->values()
            ->toArray();
    }

    /**
     * 게시판 통계를 캐시와 함께 조회합니다.
     *
     * @return array{users: int, boards: int, posts: int, comments: int} 결과 배열
     */
    public function getCachedStats(): array
    {
        $ttl = (int) g7_core_settings('cache.default_ttl', 86400);
        $context = ReadHookContext::make();

        HookManager::doAction('sirsoft-board.board.before_stats', $context);

        $stats = $this->cache->remember('stats', function () {
            $boardStats = $this->getActiveBoardStats();

            return [
                // 사용자와 무관한 공용 캐시라 조회 스코프를 끄고 센다 — 스코프를 건 숫자가 캐시에
                // 앉으면 다른 방문자에게 처음 채운 사람 기준 회원 수가 나간다.
                'users' => $this->userRepository->getStatistics(applyPermissionScope: false)['total_users'],
                'boards' => $boardStats['boards'],
                'posts' => $boardStats['posts'],
                'comments' => $boardStats['comments'],
            ];
        }, $ttl, tags: ['board-stats']);

        // 결과 훅은 캐시를 읽은 뒤에 발행한다 — 콜백 안에서 거르면 첫 호출자의 결과가 공용 캐시에 남는다
        $stats = HookManager::applyFilters('sirsoft-board.board.filter_stats_result', $stats, $context);

        HookManager::doAction('sirsoft-board.board.after_stats', $stats, $context);

        return $stats;
    }

    /**
     * 최근 게시글을 캐시와 함께 조회합니다.
     *
     * `$boardSlugs` 로 게시판을 좁히고, `$group` 으로 게시판별 묶음 응답을 고른다.
     * 없는 slug 는 거부하지 않고 무시한다 — 게시판이 지워진 뒤에도 위젯이 오류 화면이 되지 않게.
     * 전부 무시돼 대상이 0개면 빈 목록이다.
     *
     * @param  int  $limit  조회 개수 (묶음일 때는 게시판마다 이 수)
     * @param  array<int, string>|null  $boardSlugs  조회 대상 게시판 slug (null 이면 활성 게시판 전체)
     * @param  bool  $group  true 면 게시판별 묶음 구조로 돌려준다
     * @return array<int, array<string, mixed>> 통합은 글 목록, 묶음은 `[{board, posts}]`
     */
    public function getCachedRecentPosts(int $limit, ?array $boardSlugs = null, bool $group = false): array
    {
        $ttl = (int) g7_core_settings('cache.default_ttl', 86400);

        // 캐시는 사용자와 무관한 안전집합(발행 + 활성 게시판)으로만 채운다.
        // 비밀글은 제목 공개 정책(2026-02-04)에 따라 제목을 포함한다(본문 미포함 — 사용자 무관 데이터).
        // 게시판별 열람 권한은 캐시에 담지 않고 응답 시점에 호출자 기준으로 적용해,
        // 고권한 사용자의 결과가 캐시를 오염시켜 저권한 사용자에게 새는 것을 막는다.
        // 게시판 이름은 언어별 값이라 캐시를 언어마다 나눈다 — 키에 언어가 없으면 먼저 채운 언어의 이름이
        // 다른 언어 화면에 그대로 나갔다(2026-10-07 실측: 한국어 화면에 영어 게시판 이름·「10 minutes ago」).
        $locale = app()->getLocale();

        // 지정한 slug 중 지금 존재하는 활성 게시판만 남긴다 — 없는 slug 는 무시한다.
        $boardIds = null;
        if ($boardSlugs !== null) {
            $boardIds = $this->boardRepository->query()
                ->where('is_active', true)
                ->whereIn('slug', $boardSlugs)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($boardIds === []) {
                return [];
            }
        }

        $context = ReadHookContext::make([
            'limit' => $limit,
            'boards' => $boardSlugs,
            'group' => $group,
        ]);

        HookManager::doAction('sirsoft-board.post.before_recent_list', $context);

        // 캐시 키 축: 게시판 묶음 해시 · 묶음 여부 · 개수 · 언어.
        // v4 는 응답에 썸네일 재료가 붙어 모양이 바뀐 캐시다 — 모듈 업데이트는 이 캐시를 비우지 않으므로
        // 키를 그대로 두면 TTL 동안 썸네일 없는 옛 값이 응답된다(v3 는 작성자 표식 도입 때의 축).
        // 확장이 최근 게시글을 사람·언어마다 좁히면 그 축(filter_list_cache_variant)이 키 끝에 붙는다.
        $boardsHash = $boardIds === null ? 'all' : substr(md5(implode(',', $this->sortedInts($boardIds))), 0, 12);
        $groupKey = $group ? 'g1' : 'g0';

        $cached = $this->cache->remember(
            "recent_posts_v4_{$boardsHash}_{$groupKey}_{$limit}_{$locale}".PostQueryExtensions::cacheSuffix('recent'),
            fn () => $this->rawRecentPosts($limit, $boardIds, $group),
            $ttl,
            tags: ['board-posts']
        );

        // 묶음은 글을 거른 **뒤** 빈 묶음을 걷는다 — 캐시는 사람과 무관한 안전집합이라 열람 권한
        // 없는 게시판의 묶음까지 들고 있다. 글만 거르고 묶음을 남기면 `posts: []` 와 함께 게시판
        // 이름·slug 가 나가, 비회원에게 「이 사이트에 어떤 비회원 전용 게시판이 있는가」가 샌다
        // (수정 후 실측 A-T4: 비회원 묶음 39개 중 읽을 수 없는 게시판 6개가 이름만 노출됐다).
        // 글이 0건인 공개 게시판도 같은 규칙으로 걷는다 — 보일 것이 없는 묶음은 빈 상자다.
        $posts = $group
            ? array_values(array_filter(array_map(fn (array $bundle) => [
                'board' => $bundle['board'],
                'posts' => $this->presentRecentPosts($bundle['posts'] ?? [], $limit),
            ], $cached), static fn (array $bundle): bool => $bundle['posts'] !== []))
            : $this->presentRecentPosts($cached, $limit);

        // 결과 훅은 캐시 뒤·호출자 권한 필터 뒤에 발행한다 — 리스너는 이미 걸러진 목록을 받는다
        $posts = HookManager::applyFilters('sirsoft-board.post.filter_recent_list_result', $posts, $context);

        HookManager::doAction('sirsoft-board.post.after_recent_list', $posts, $context);

        return $posts;
    }

    /**
     * 캐시에서 꺼낸 최근글 항목을 응답용으로 다듬습니다.
     *
     * 순서가 규칙이다 — 권한·스코프 필터 → 날짜·New 다시 계산 → 작성자 이름 채우기 →
     * 썸네일 URL 조립 → 요청 개수로 자르기. 저장소가 권한 필터 몫까지 더 뽑아 두므로
     * 자르기는 반드시 필터 **뒤**에 와야 요청 개수가 채워진다.
     *
     * @param  array<int, array<string, mixed>>  $items  캐시에서 꺼낸 항목 목록
     * @param  int  $limit  요청 개수
     * @return array<int, array<string, mixed>> 응답용 항목 목록
     */
    private function presentRecentPosts(array $items, int $limit): array
    {
        $items = $this->fillAuthorNames($this->refreshCachedPostTimes(
            $this->filterItemsByBoardListPermission($items, 'board_slug', fn (array $item) => $item['_owner_id'] ?? null)
        ));

        $items = array_map(function (array $item) {
            $marker = $item['_thumbnail'] ?? [];
            $bodyReadable = (bool) ($item['_body_readable'] ?? true);
            unset($item['_thumbnail'], $item['_body_readable']);

            // 글 읽기 권한이 없는 열람자에게는 썸네일을 싣지 않는다(목록 보기만 — 1.3.3 B-3)
            if (! $bodyReadable) {
                $item['thumbnail_url'] = null;

                return $item;
            }

            // 보호 글(비밀글·블라인드 글)은 이 목록에서 썸네일을 내보내지 않는다 — 열람 권한 판정은
            // 글 하나하나의 비밀번호·스레드 경로까지 보는 요청 단위 판정이라 공용 목록에서는 재지 않는다.
            // 제목은 공개 정책대로 그대로 보이고(2026-02-04), 값만 null 이다.
            $item['thumbnail_url'] = PostThumbnailUrl::resolve(
                $item['board_slug'] ?? null,
                (bool) ($marker['protected'] ?? false),
                viewerMayView: false,
                attachmentHash: $marker['hash'] ?? null,
                contentThumbnailUrl: $marker['content_url'] ?? null
            );

            return $item;
        }, $items);

        return array_slice($items, 0, $limit);
    }

    /**
     * 정수 배열을 오름차순으로 정렬해 돌려줍니다.
     *
     * 캐시 키의 게시판 묶음 해시는 순서에 흔들리지 않아야 한다 — 같은 게시판 집합을 다른 순서로
     * 보낸 요청이 키를 쪼개면 캐시 적중률이 떨어진다.
     *
     * @param  array<int, int>  $values  정수 배열
     * @return array<int, int> 정렬된 배열
     */
    private function sortedInts(array $values): array
    {
        sort($values);

        return array_values($values);
    }

    /**
     * 인기 게시글을 캐시와 함께 조회합니다.
     *
     * 캐시 키에 locale 을 포함합니다 — 게시판 이름·작성자 상태 문구가 언어별 값이다.
     *
     * @param  string  $period  기간 (today, week, month, year)
     * @param  int  $limit  조회 개수
     * @return array 캐시된 인기글 목록
     */
    public function getCachedPopularPosts(string $period = 'week', int $limit = 20): array
    {
        $ttl = (int) g7_core_settings('cache.default_ttl', 86400);

        // 캐시는 안전집합(비밀글 제외 + 발행 + 활성 게시판)으로만 채우고, 게시판별
        // 열람 권한은 응답 시점에 호출자 기준으로 적용한다(캐시 오염 회피).
        // 키의 v2 는 작성자 이메일을 담던 이전 캐시를 업데이트 직후부터 다시 읽지 않기 위한 것이다 —
        // 모듈 업데이트는 이 캐시를 비우지 않으므로 키를 그대로 두면 TTL 동안 옛 값이 응답된다.
        // 게시판 이름·작성자 상태 문구가 언어별 값이라 언어마다 나눈다(최근 게시글과 같은 이유).
        $locale = app()->getLocale();
        $context = ReadHookContext::make(['period' => $period, 'limit' => $limit]);

        HookManager::doAction('sirsoft-board.post.before_popular_list', $context);

        // 키의 v3 는 회원 이름을 담던 이전 캐시를 다시 읽지 않기 위한 것이다(이름은 꺼낸 뒤 계산한다).
        $posts = $this->cache->remember(
            "popular_posts_v3_{$period}_{$limit}_{$locale}".PostQueryExtensions::cacheSuffix('popular'),
            fn () => $this->rawPopularPosts($period, $limit),
            $ttl,
            tags: ['board-posts']
        );

        // 작성자 이름은 캐시에 담지 않는다. 꺼낸 뒤 지금의 표시 이름 설정과 회원 값으로 계산한다.
        $posts = $this->fillAuthorNames($this->refreshCachedPostTimes(
            $this->filterItemsByBoardListPermission($posts, 'board_slug', fn (array $item) => $item['author']['id'] ?? null)
        ));

        // 발췌는 본문이다 — 글 읽기 권한이 없는 열람자에게는 비운다(목록 보기만 — 1.3.3 B-3)
        $posts = array_map(function (array $item) {
            if (! ($item['_body_readable'] ?? true)) {
                $item['excerpt'] = '';
            }
            unset($item['_body_readable']);

            return $item;
        }, $posts);

        $posts = HookManager::applyFilters('sirsoft-board.post.filter_popular_list_result', $posts, $context);

        HookManager::doAction('sirsoft-board.post.after_popular_list', $posts, $context);

        return $posts;
    }

    /**
     * 인기 게시판을 캐시와 함께 조회합니다.
     *
     * @param  int  $limit  조회 개수
     * @return array<int, array<string, mixed>> 결과 배열
     */
    public function getCachedPopularBoards(int $limit): array
    {
        $ttl = (int) g7_core_settings('cache.default_ttl', 86400);

        // 캐시는 활성 게시판 전체로 채우고, 게시판별 열람 권한은 응답 시점에
        // 호출자 기준으로 적용한다(캐시 오염 회피 — 저권한 사용자에게 고권한 결과가 새지 않도록).
        // 게시판 이름·설명이 언어별 값이라 언어마다 나눈다.
        $locale = app()->getLocale();
        $context = ReadHookContext::make(['limit' => $limit]);

        HookManager::doAction('sirsoft-board.board.before_popular_list', $context);

        $boards = $this->cache->remember(
            "popular_boards_{$limit}_{$locale}",
            fn () => $this->getPopularBoards($limit),
            $ttl,
            tags: ['board-list']
        );

        $boards = $this->filterItemsByBoardListPermission($boards, 'slug');

        $boards = HookManager::applyFilters('sirsoft-board.board.filter_popular_list_result', $boards, $context);

        HookManager::doAction('sirsoft-board.board.after_popular_list', $boards, $context);

        return $boards;
    }

    /**
     * 캐시에서 꺼낸 게시글 목록의 날짜 표기와 New 배지를 지금 기준으로 다시 계산합니다.
     *
     * 목록은 모든 방문자가 공유하는 캐시라, 채운 시점의 「n분 전」·New·시간대가 그대로 굳어
     * 몇 시간 뒤에도 「방금」으로 보이거나 표시 기간이 지난 글에 New 가 남았다(2026-10-07 실측).
     * 저장소가 함께 담아 둔 원본 작성 시각(`_created_at`)으로 다시 계산하고 그 원본은 응답에서 뺀다.
     *
     * @param  array<int, array<string, mixed>>  $items  캐시에서 꺼낸 게시글 배열
     * @return array<int, array<string, mixed>> 날짜 표기·New 를 다시 계산한 배열
     */
    private function refreshCachedPostTimes(array $items): array
    {
        $format = g7_module_settings('sirsoft-board', 'display.date_display_format', 'standard');
        $newHours = g7_module_settings('sirsoft-board', 'basic_defaults.new_display_hours', 24);

        return array_map(function (array $item) use ($format, $newHours) {
            $raw = $item['_created_at'] ?? null;
            unset($item['_created_at']);

            if ($raw) {
                $createdAt = Carbon::parse($raw);
                $item['created_at'] = $this->formatCreatedAt($createdAt);
                $item['created_at_formatted'] = $this->formatCreatedAtFormat($createdAt, $format);
                $item['is_new'] = $createdAt->diffInHours(now()) < $newHours;
            }

            return $item;
        }, $items);
    }

    /**
     * 메뉴용 게시판 목록을 캐시와 함께 조회합니다.
     *
     * @return Collection 활성 게시판 컬렉션
     */
    public function getCachedActiveBoardsForMenu(): Collection
    {
        $ttl = (int) g7_core_settings('cache.default_ttl', 86400);

        return $this->cache->remember(
            'board_menu',
            fn () => $this->getActiveBoardsForMenu(),
            $ttl,
            tags: ['board-menu']
        );
    }

    /**
     * 게시판을 생성합니다.
     *
     * @param  array  $data  게시판 생성 데이터
     * @return Board 생성된 게시판
     *
     * @throws \Exception 역할/권한 생성 실패 시 롤백
     * @throws BoardCopyFailedException sync 큐 드라이버에서 요청 안의 글 포함 복사가 실패한 경우(복사본은 이미 지워짐)
     */
    public function createBoard(array $data): Board
    {
        // 글 포함 복사로 채워지는 중인 게시판은 원본으로 고를 수 없다(S17) — 반쯤 복사된 글이 또 복사된다
        if (isset($data['copy_from_board_id'])) {
            $this->assertNotCopying((int) $data['copy_from_board_id'], BoardCopyInProgressException::ACTION_COPY);
        }

        // Before 훅 - 데이터 검증, 전처리
        HookManager::doAction('sirsoft-board.board.before_create', $data);

        // 필터 훅 - 데이터 변형
        $data = HookManager::applyFilters('sirsoft-board.board.filter_create_data', $data);

        // 작성자 표시 이름과 비회원 작성자 항목 설정을 저장할 모양으로 정리
        $data = $this->normalizeMemberFieldSettings($data);

        // 비회원 작성자 항목 설정을 보내지 않은 생성 요청은 모듈 기본값(「게시판 기본 설정」의 표)을 그대로 물려받는다.
        // 비워 두면 기본값을 그때그때 읽게 되어, 나중에 기본값을 바꾸면 이미 만든 게시판까지 따라 바뀐다.
        if (($data['guest_author_fields'] ?? null) === null) {
            $defaults = app(GuestAuthorFields::class)->defaultSettings();
            $data['guest_author_fields'] = $defaults === [] ? null : $defaults;
        }

        // name이 문자열이면 다국어 형식으로 변환
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = [
                config('app.locale', 'ko') => $data['name'],
            ];
        }

        // 생성자/수정자 정보 추가
        $data['created_by'] = Auth::id();
        $data['updated_by'] = Auth::id();

        // DB에 저장되지 않는 필드 분리 (별도 처리)
        $permissions = $data['permissions'] ?? [];
        $boardManagerIds = $data['board_manager_ids'] ?? null;
        $boardStepIds = $data['board_step_ids'] ?? null;
        $addToMenu = (bool) ($data['add_to_menu'] ?? false);
        // 복사로 만드는 게시판이면 원본 번호 — 설정 컬럼은 폼이 그대로 실어 오지만 양식은 별도 표라
        // 행을 새로 만들어 복제해야 한다
        $copyFromBoardId = isset($data['copy_from_board_id']) ? (int) $data['copy_from_board_id'] : null;
        // 소속 그룹(1.3.3)은 게시판·권한을 만든 뒤 그룹 서비스가 붙인다 — 상한(S17)·차단(S14) 검사와 그룹 관리자 역할 주입
        $boardGroupId = isset($data['board_group_id']) ? (int) $data['board_group_id'] : null;
        // 복사 범위(1.3.3) — 「설정과 글 데이터」면 복사본을 비활성으로 만들고, 폼의 활성 상태는 작업이 끝날 때 적용한다(D8·S17)
        $copyMode = $copyFromBoardId !== null ? (string) ($data['copy_mode'] ?? BoardCopyService::MODE_SETTINGS) : null;
        $targetIsActive = (bool) ($data['is_active'] ?? true);
        if ($copyMode === BoardCopyService::MODE_WITH_POSTS) {
            $data['is_active'] = false;
        }
        unset($data['permissions'], $data['board_manager_ids'], $data['board_step_ids'], $data['add_to_menu'], $data['copy_from_board_id'], $data['board_group_id'], $data['copy_mode']);

        // 게시판·역할·권한·담당자 지정을 한 트랜잭션으로 묶는다 — 권한 설정이나 담당자 지정이 권한
        // 상한에 걸려 거부되면 그 앞에서 만든 게시판·역할·권한까지 함께 되돌려야 반쪽 게시판이
        // 남지 않는다.
        $board = DB::transaction(function () use ($data, $permissions, $boardManagerIds, $boardStepIds, $copyFromBoardId, $boardGroupId) {
            // 새 게시판(복사본 포함)은 표시 순서의 맨 끝에 붙는다
            $data['display_order'] = $this->boardRepository->nextDisplayOrder();

            $created = $this->createBoardWithRolesAndPermissions($data, $permissions, $boardManagerIds, $boardStepIds);

            // 그룹 지정(복사본은 원본과 같은 그룹 — 복사 폼이 원본의 board_group_id 를 싣는다)
            if ($boardGroupId !== null) {
                app(BoardGroupService::class)->changeBoardGroup($created, null, $boardGroupId);
            }

            // 복사본이면 원본의 글쓰기 양식을 새 행으로 복제한다(원본과 독립). 같은 트랜잭션 안에
            // 둬 양식 복제가 실패하면 게시판 생성도 함께 되돌아간다.
            if ($copyFromBoardId !== null) {
                $source = $this->boardRepository->find($copyFromBoardId);

                if ($source) {
                    // 원본 역할 권한의 범위(본인 글만·소유역할)도 따라온다 — 빠지면 복사된 글이 그 역할 전원에게 열린다(D11)
                    $this->permissionService->copyRoleScopes($source, $created);
                    app(PostTemplateService::class)->copyTo($source, $created);
                    // 글 추가 항목도 정의만 복제한다 (글과 값은 복사하지 않는다)
                    app(PostFields::class)->copyDefinitions($source, $created);
                }
            }

            return $created;
        });

        // 새 게시판의 글 추가 항목 집합이 이 요청의 남은 처리에서도 보이게 모아 둔 집합 목록을 버린다
        app(FieldSetRegistry::class)->flush();

        // After 훅 - 후처리, 알림, 캐시 등
        HookManager::doAction('sirsoft-board.board.after_create', $board, $data);

        // 관리자 메뉴 추가 토글 (선택). 메뉴는 부수 기능이므로 실패해도 게시판 생성은 롤백하지 않음.
        if ($addToMenu) {
            $this->tryAddToAdminMenu($board);
        }

        // 캐시 클리어
        $this->clearBoardCaches($board->slug, $board->id);

        // 복사본이면 복사를 마무리하거나(설정만) 글 복사 작업을 시작한다(글 포함) — 커밋 뒤라 큐 작업이 게시판을 읽을 수 있다
        if ($copyFromBoardId !== null && ($source = $this->boardRepository->find($copyFromBoardId)) !== null) {
            $copyService = app(BoardCopyService::class);
            if ($copyMode === BoardCopyService::MODE_WITH_POSTS) {
                $copyJob = $copyService->start($source, $board, $targetIsActive);

                // sync 큐 드라이버는 이 요청 안에서 복사가 끝난다 — 실패했으면 복사본은 이미 지워졌으니 「생성됨」으로 응답하지 않는다(D8·S18)
                if ($copyJob->status === BoardCopyJob::STATUS_FAILED) {
                    throw new BoardCopyFailedException($source->getLocalizedName(), (string) ($copyJob->error_code ?? BoardCopyJob::ERROR_COPY), $copyJob->isTargetLeftBehind());
                }
            } else {
                $copyService->finishSettingsCopy($source, $board);
            }
        }

        // 게시판 생성 성공 로그 (info 레벨)
        Log::info('Board created successfully', [
            'board_id' => $board->id,
            'slug' => $board->slug,
            'type' => $board->type,
            'user_id' => Auth::id(),
        ]);

        return $board;
    }

    /**
     * 게시판 행과 게시판별 역할·권한을 만들고 담당자를 지정합니다 (createBoard 트랜잭션 본문).
     *
     * @param  array  $data  게시판 행 데이터 (permissions·담당자 필드 분리 후)
     * @param  array  $permissions  요청 권한 설정
     * @param  array|null  $boardManagerIds  게시판 관리자 UUID 목록 (null 이면 미지정)
     * @param  array|null  $boardStepIds  게시판 스텝 UUID 목록 (null 이면 미지정)
     * @return Board 생성된 게시판
     *
     * @throws PermissionEscalationException 권한 설정·담당자 지정이 액터의 권한 부여 상한을 넘을 때
     */
    private function createBoardWithRolesAndPermissions(array $data, array $permissions, ?array $boardManagerIds, ?array $boardStepIds): Board
    {
        // 게시판 생성
        $board = $this->boardRepository->create($data);

        // 게시판별 관리자/스텝 역할 생성
        try {
            $this->createBoardRoles($board);
            HookManager::doAction('sirsoft-board.roles.after_create', $board);
        } catch (\Exception $e) {
            Log::error('Board role creation failed', [
                'board_id' => $board->id,
                'slug' => $board->slug,
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            // 역할 생성 실패 시 게시판 삭제 (롤백)
            $this->boardRepository->delete($board->id);
            throw $e;
        }

        // 게시판 권한 생성 (9개 권한 동적 생성)
        try {
            // 역할 생성 후, Manager/Step 역할을 permissions에 자동 추가
            $permissions = $this->injectBoardRolesToPermissions($permissions, $board->slug);

            $this->permissionService->ensureBoardPermissions($board, $permissions);
            HookManager::doAction('sirsoft-board.permissions.after_create', $board);
        } catch (\Exception $e) {
            Log::error('Board permission creation failed', [
                'board_id' => $board->id,
                'slug' => $board->slug,
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            // 권한 생성 실패 시 역할 및 게시판 삭제 (롤백)
            $this->deleteBoardRoles($board);
            $this->boardRepository->delete($board->id);
            throw $e;
        }

        // 게시판 관리자/스텝 사용자 역할 동기화
        $syncData = [];
        if ($boardManagerIds !== null) {
            $syncData['board_manager_ids'] = $boardManagerIds;
        }
        if ($boardStepIds !== null) {
            $syncData['board_step_ids'] = $boardStepIds;
        }
        // 새 게시판 — 생성자 본인 한 명만 관리자로 두는 것은 상한 밖 위임 관리자에게도 허용된다
        $this->syncBoardRoleUsers($board, $syncData, isNewBoard: true);

        return $board;
    }

    /**
     * 게시판을 수정합니다.
     *
     * @param  int  $id  게시판 ID
     * @param  array  $data  수정할 데이터
     * @return Board 수정된 게시판
     */
    public function updateBoard(int $id, array $data): Board
    {
        $board = $this->boardRepository->findOrFail($id);

        // 권한 스코프 접근 체크 (본인만/역할/전체)
        if (! PermissionHelper::checkScopeAccess($board, 'sirsoft-board.boards.update')) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        // 글 포함 복사로 채워지는 중인 복사본은 끝날 때까지 수정하지 않는다(S17) — 카드 메뉴 잠금만으로는 편집 화면·직접
        // 요청에서 「사용」을 켜 반쯤 복사된 게시판을 공개할 수 있다. 끝나면 폼에서 고른 활성 상태로 바뀐다(D8)
        $this->assertNotCopying((int) $board->id);

        // Before 훅 - 데이터 검증, 전처리
        HookManager::doAction('sirsoft-board.board.before_update', $board, $data);

        $snapshot = $board->toArray();

        // 필터 훅 - 데이터 변형
        $data = HookManager::applyFilters('sirsoft-board.board.filter_update_data', $data, $board);

        // 작성자 표시 이름과 비회원 작성자 항목 설정을 저장할 모양으로 정리 (보내지 않은 칸은 바꾸지 않는다)
        $data = $this->normalizeMemberFieldSettings($data);

        // 관리자 메뉴 토글 분리 (DB 컬럼 아님). null = 미전송(변경 없음)
        $addToMenu = array_key_exists('add_to_menu', $data) ? (bool) $data['add_to_menu'] : null;
        unset($data['add_to_menu']);

        // 소속 그룹 변경(1.3.3)은 그룹 서비스가 한다 — 옛 그룹 역할 떼기·새 그룹 역할 붙이기·S14·S17·재색인.
        // 미전송이면 바꾸지 않는다. 변경 권한(board_groups.update 전체 범위, D3)은 액터 능력 미들웨어 EnsureBoardGroupActorAbility 가 본다
        $groupChange = array_key_exists('board_group_id', $data);
        $fromGroupId = $board->board_group_id !== null ? (int) $board->board_group_id : null;
        $toGroupId = $groupChange && $data['board_group_id'] !== null ? (int) $data['board_group_id'] : null;
        unset($data['board_group_id']);

        // 수정자 정보 추가
        $data['updated_by'] = Auth::id();

        // name이 문자열이면 다국어 형식으로 변환
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = [
                config('app.locale', 'ko') => $data['name'],
            ];
        }

        // 게시판 행·권한 매핑·역할명·담당자를 한 트랜잭션으로 묶는다 — 권한 설정이나 담당자 지정이
        // 권한 상한에 걸리면 같은 요청의 다른 변경(이름·설정)까지 되돌려 부분 저장을 남기지 않는다.
        $updatedBoard = DB::transaction(function () use ($id, $data, $groupChange, $fromGroupId, $toGroupId) {
            // 게시판 수정
            $updatedBoard = $this->boardRepository->update($id, $data);

            if ($groupChange && $fromGroupId !== $toGroupId) {
                app(BoardGroupService::class)->changeBoardGroup($updatedBoard, $fromGroupId, $toGroupId);
            }

            // 권한 업데이트 (permissions 테이블은 유지, role_permissions만 동기화)
            if (isset($data['permissions']) && is_array($data['permissions'])) {
                try {
                    $this->permissionService->updateBoardPermissions($updatedBoard, $data['permissions']);
                    HookManager::doAction('sirsoft-board.permissions.after_update', $updatedBoard);
                } catch (PermissionEscalationException $e) {
                    // 상한 위반은 삼키지 않는다 — 삼키면 거부된 요청이 200 으로 끝나고 이름 등 다른
                    // 변경은 저장된다.
                    throw $e;
                } catch (\Exception $e) {
                    Log::error('게시판 권한 업데이트 실패', [
                        'board_id' => $updatedBoard->id,
                        'slug' => $updatedBoard->slug,
                        'error' => $e->getMessage(),
                    ]);
                    // 권한 업데이트 실패 시에도 게시판 수정은 완료된 상태
                }
            }

            // 게시판 이름 변경 시 연관 역할명 동기화
            if (isset($data['name'])) {
                $this->syncBoardRoleNames($updatedBoard);
            }

            // 게시판 관리자/스텝 사용자 역할 동기화
            $this->syncBoardRoleUsers($updatedBoard, $data);

            return $updatedBoard;
        });

        // After 훅 - 후처리, 알림, 캐시 등
        HookManager::doAction('sirsoft-board.board.after_update', $updatedBoard, $data, $snapshot);

        // 관리자 메뉴 토글 적용 (변화분만 반영). 미전송이면 무동작.
        if ($addToMenu !== null) {
            $this->syncAdminMenu($updatedBoard, $addToMenu);
        }

        // 캐시 클리어
        $this->clearBoardCaches($updatedBoard->slug, $updatedBoard->id);

        return $updatedBoard;
    }

    /**
     * 게시판을 삭제합니다.
     *
     * 게시판 레코드 및 관련된 모든 데이터를 영구 삭제합니다.
     *
     * @param  int  $id  게시판 ID
     * @param  bool  $forceDelete  사용되지 않음 (하드 딜리트만 지원)
     * @return void 반환값 없음
     */
    public function deleteBoard(int $id, bool $forceDelete = false): void
    {
        $board = $this->boardRepository->findOrFail($id);

        // 권한 스코프 접근 체크 (본인만/역할/전체)
        if (! PermissionHelper::checkScopeAccess($board, 'sirsoft-board.boards.delete')) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        // 복사로 채워지는 중에 지우면 작업자가 그 사이 만든 글·파일이 주인 없이 남는다(S17)
        $this->assertNotCopying((int) $board->id, BoardCopyInProgressException::ACTION_DELETE);

        $this->performDeleteBoard($board);
    }

    /**
     * 글 포함 복사로 채워지는 중인 복사본이면 예외를 던집니다 (S17).
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $action  막는 동작 (안내 문구가 갈린다)
     * @return void 반환값 없음
     *
     * @throws BoardCopyInProgressException 복사가 진행 중일 때
     */
    private function assertNotCopying(int $boardId, string $action = BoardCopyInProgressException::ACTION_UPDATE): void
    {
        if (app(BoardCopyService::class)->activeJobForTarget($boardId) !== null) {
            throw new BoardCopyInProgressException($action);
        }
    }

    /**
     * 글 포함 복사가 실패한 복사본 게시판을 지웁니다 (1.3.3 D8·S17).
     *
     * 큐 작업(로그인 회원 없음)에서 불리므로 삭제 권한 범위를 보지 않는다 — 복사를 시작한 요청이 만들기 권한을 이미 봤다.
     * 삭제 절차(행·파일·역할·권한·메뉴)는 {@see deleteBoard} 와 같다.
     *
     * @param  int  $id  복사본 게시판 ID
     * @return void 반환값 없음
     */
    public function deleteCopiedBoard(int $id): void
    {
        $this->performDeleteBoard($this->boardRepository->findOrFail($id));
    }

    /**
     * 글 포함 복사를 마친 복사본 게시판을 폼에서 고른 활성 상태로 바꾸고 캐시를 비웁니다 (1.3.3 D8).
     *
     * @param  Board  $board  복사본 게시판
     * @param  bool  $isActive  활성 상태
     * @return void 반환값 없음
     */
    public function finishCopiedBoard(Board $board, bool $isActive): void
    {
        // 게시판 글·댓글 개수는 복사 중 묶음마다 세지 않았다 — 끝에 한 번 다시 센다(S16)
        $this->boardRepository->recalculatePostsCount((int) $board->id);
        $this->boardRepository->recalculateCommentsCount((int) $board->id);

        if ((bool) $board->is_active !== $isActive) {
            $this->boardRepository->update($board->id, ['is_active' => $isActive]);
        }

        // 완료 저장과 한 트랜잭션으로 불린다 — 커밋 전에 비우면 그 사이 들어온 조회가 옛 값을 다시 캐시한다
        DB::afterCommit(function () use ($board): void {
            $this->clearBoardCaches((string) $board->slug, (int) $board->id);
            app(PostService::class)->invalidatePostCaches((string) $board->slug);
        });
    }

    /**
     * 게시판을 영구 삭제합니다 (권한 판정 뒤 본문).
     *
     * @param  Board  $board  게시판
     * @return void 반환값 없음
     */
    private function performDeleteBoard(Board $board): void
    {
        // Before 훅 - 삭제 전 검증/차단
        HookManager::doAction('sirsoft-board.board.before_delete', $board);

        // 그누보드7 규정: DB CASCADE 금지 → 어플리케이션에서 명시적 삭제
        DB::transaction(function () use ($board) {
            // 0. 본문 미디어 행은 코어 본문 미디어 골격으로 먼저 영구 삭제한다 — 행마다 core.content_media.before_delete 를
            //    아래 파일 일괄 삭제보다 앞서 발화하고, 파일은 커밋 뒤 지운다(일괄 삭제가 먼저 지워도 무해). 일반 첨부는
            //    아래 일괄 삭제 그대로다
            app(BoardContentMediaService::class)->purgeForBoard($board);

            // 1. 첨부파일 스토리지 일괄 삭제 (물리 파일) — 행 disk 별 목록은 행 삭제(2) 전에 읽고, 파일은 커밋 뒤에 지운다(결함 ⑥).
            // 트랜잭션이 되돌아가면 파일이 남는다 — 지운 뒤 롤백되면 행은 살아 있는데 파일이 없는 첨부가 생겼다
            // 첨부파일 저장 경로: attachments/{slug}/...
            $fileStorages = $this->attachmentStoragesOf($board);
            DB::afterCommit(fn () => $this->deleteAttachmentFiles($board, $fileStorages));

            // 2. 연관 데이터 영구 삭제 (board_id 기준)
            // 게시판을 영구 삭제하므로 하위 게시글·댓글·첨부 DB 레코드도 함께 영구 삭제한다
            // (소프트 삭제 시 게시판이 사라진 뒤 접근 불가한 고아 데이터로 잔존)
            $this->attachmentRepository->forceDeleteByBoardId($board->id);

            // 비회원 댓글에 딸린 작성자 항목 값(이메일 등)을 댓글보다 먼저 파기한다 — 값 테이블에는 게시판 ID 가 없어
            // 댓글을 지운 뒤에는 어느 값이 이 게시판 것인지 찾을 수 없다
            $guestFields = app(GuestAuthorFields::class);
            $this->commentRepository->eachGuestIdChunkByBoardId($board->id, 1000, function (array $commentIds) use ($guestFields) {
                $guestFields->purgeMany(GuestAuthorFields::OWNER_COMMENT, $commentIds);
            });

            $this->commentRepository->forceDeleteByBoardId($board->id);

            // 2-1. 훅: 삭제될 글 ID 목록을 연동 확장에 통지 (이커머스 문의 피벗 정리 등)
            // withTrashed 전체를 1,000건 chunk 당 1회씩 다회 발화한다 — 리스너는 멱등 의무.
            // 트랜잭션 내부 발화라 게시판 삭제와 원자적이다. per-post after_delete 훅을
            // 재사용하지 않는 이유: 글마다 모델 로드 N회 + 소프트/하드 삭제 의미 불일치.
            // 셋째 인자는 글 모델 타입(다형 참조 type) — 구독 확장이 게시판 클래스 이름을
            // 스스로 적지 않고 이 값으로 자기 다형 참조를 가려 지운다.
            $this->postRepository->eachIdChunkByBoardId($board->id, 1000, function (array $postIds) use ($board, $guestFields) {
                HookManager::doAction('sirsoft-board.board.posts.before_force_delete', $board, $postIds, Post::class);

                // 비회원 글에 딸린 작성자 항목 값도 글과 함께 파기한다
                $guestFields->purgeMany(GuestAuthorFields::OWNER_POST, $postIds);

                // 이 글들의 이동·복사 기록도 지운다. 이 게시판에서 다른 게시판으로 옮겨 간 글의 기록은 남는다(그 글은 살아 있다)
                app(PostRelocationRepositoryInterface::class)->deleteByPostIds($postIds);
            });

            // 글 추가 항목의 정의 — 게시판 ID 로 이름이 붙은 집합이라 게시판과 함께 지운다 (값은 위에서 글과 함께 파기했다)
            app(PostFields::class)->deleteDefinitions($board);

            // 글과 댓글에 달린 반응 — 남겨 두면 지워진 글을 가리키는 주인 없는 행이 된다 (스크랩·신고는 회원의 기록이라 보존한다)
            app(ReactionRepositoryInterface::class)->deleteByBoardId($board->id);

            // 글 링크는 DB CASCADE 에 기대지 않고 글보다 먼저 링크 저장소로 지운다
            $this->postLinkRepository->deleteByBoardId($board->id);

            // 글쓰기 양식도 마이그레이션의 FK CASCADE 에 기대지 않고 명시로 지운다 —
            // CASCADE 는 안전망이고, 어느 지점이 자식 행을 지우는지는 코드에서 읽혀야 한다
            app(PostTemplateService::class)->deleteByBoardId($board->id);

            $this->postRepository->forceDeleteByBoardId($board->id);

            // 3. 게시판 권한 삭제 (그누보드7 규정: detach 후 삭제)
            $this->permissionService->removeBoardPermissions($board);
            HookManager::doAction('sirsoft-board.permissions.after_delete', $board->slug);

            // 4. 게시판별 관리자/스텝 역할 삭제
            $this->deleteBoardRoles($board);
            HookManager::doAction('sirsoft-board.roles.after_delete', $board->slug);

            // 5. 등록된 메뉴 제거 (addToAdminMenu()로 등록된 경우에만)
            $menu = $this->menuRepository->findByUrl('/admin/board/'.$board->slug);
            if ($menu) {
                $this->menuService->deleteMenu($menu);
            }

            // 6. 게시판 영구 삭제
            $this->boardRepository->forceDelete($board->id);
        });

        // 없어진 게시판의 항목 집합이 남지 않게 모아 둔 집합 목록을 버린다
        app(FieldSetRegistry::class)->flush();

        Log::info('Board deleted', [
            'board_id' => $board->id,
            'slug' => $board->slug,
            'user_id' => Auth::id(),
        ]);

        // After 훅 - 삭제 후 처리 (로그 등)
        HookManager::doAction('sirsoft-board.board.after_delete', $board);

        // 캐시 클리어
        $this->clearBoardCaches($board->slug, $board->id);
    }

    /**
     * 게시판 복사를 위한 데이터를 반환합니다.
     * 실제 게시판을 생성하지 않고, 복사할 데이터만 반환합니다.
     *
     * @param  int  $id  복사할 게시판 ID
     * @return array 복사할 게시판 데이터
     */
    public function copyBoard(int $id): array
    {
        $originalBoard = $this->boardRepository->findOrFail($id);

        // 권한 스코프 접근 체크 (본인만/역할/전체)
        if (! app(BoardCopyService::class)->canViewSource($originalBoard)) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        // Before 훅 - 복사 전 검증
        HookManager::doAction('sirsoft-board.board.before_copy', $originalBoard);

        // 원본 게시판 설정 복사 (게시글은 복사하지 않음)
        $copyData = $originalBoard->toArray();

        // 기본 정렬이던 글 추가 항목이 꺼졌거나 없어졌으면 수정 폼과 같이 작성일 최신순을 싣는다 — 원래 값을 그대로 실으면
        // 고를 수 없는 정렬이라 복사한 게시판이 저장되지 않는다
        $copyData = array_merge($copyData, (new BoardResource($originalBoard))->orderForResponse());

        // 자동 생성 필드 제거 — 표시 순서도 생성 경로가 맨 끝 값을 새로 매긴다
        unset($copyData['id'], $copyData['created_at'], $copyData['updated_at'], $copyData['display_order']);
        // 글·댓글 수는 원본 게시판의 집계라 복사본에 싣지 않는다 — 실으면 「설정만」 복사본이 글 0건인데 원본 글 수를 보였다
        // (글 포함 복사는 끝날 때 다시 센다, 1.3.3)
        unset($copyData['posts_count'], $copyData['comments_count']);

        // slug는 copy 붙여서 (사용자가 변경 필요함)
        $copyData['slug'] = $copyData['slug'].'-copy';

        // 원본 번호 — 저장할 때 글쓰기 양식을 복제하는 데 쓴다. 설정 컬럼은 이 배열에 그대로 실려
        // 폼이 돌려보내지만, 양식은 별도 표라 번호 없이는 어느 게시판의 양식인지 알 수 없다
        $copyData['copy_from_board_id'] = $originalBoard->id;

        // 이름에 (copy) 표시 (배열일 때만 처리)
        $nameValue = $originalBoard->name;
        if (is_string($nameValue)) {
            $decoded = json_decode($nameValue, true);
            if (is_array($decoded) && ! empty($decoded)) {
                // 다국어 필드 (JSON 배열)
                $copyData['name'] = array_map(function ($name) {
                    return $name.' (copy)';
                }, $decoded);
            }
        } elseif (is_array($nameValue) && ! empty($nameValue)) {
            // 이미 배열인 경우 (다국어 필드)
            $copyData['name'] = array_map(function ($name) {
                return $name.' (copy)';
            }, $nameValue);
        }

        // 역할/관계 파생 필드 보강
        // toArray() 는 DB 컬럼만 반환하므로, 폼이 필요로 하는 다음 필드가 누락된다:
        //  - board_manager_ids / board_managers / board_step_ids / board_steps (역할 기반)
        //  - permissions (권한 accessor 기반)
        // 이를 채우지 않으면 복제 폼 저장 시 board_manager_ids 누락으로 422,
        // permissions 부재로 권한 미복사가 발생한다.
        $originalSlug = $originalBoard->slug;

        // 1) 관리자/스텝 역할 데이터 — BoardResource 와 동일 산출 구조 재사용 (SSoT)
        $roleData = BoardResource::getBoardRoleData("sirsoft-board.{$originalSlug}");
        $copyData['board_manager_ids'] = $roleData['board_manager_ids'];
        $copyData['board_managers'] = $roleData['board_managers'];
        $copyData['board_step_ids'] = $roleData['board_step_ids'];
        $copyData['board_steps'] = $roleData['board_steps'];

        // 2) 권한 정보 — 옛 slug 스코프(manager/step) identifier 는 제거하여 교차 게시판 누수 차단.
        //    새 게시판의 manager/step 역할은 생성 시 injectBoardRolesToPermissions 가 자동 주입한다.
        //    비-스코프 역할(member 등)은 그대로 보존된다.
        $copyData['permissions'] = $this->stripBoardScopeRoles(
            $originalBoard->permissions ?? [],
            $originalSlug
        );

        // 3) 관리자 메뉴 등록 토글 — 폼 Toggle(add_to_menu) 초기값.
        //    toArray() 에는 없는 파생 필드이므로, 누락 시 Toggle 이 undefined 로 초기화되어
        //    저장 시 boolean 검증에 걸린다(422). 원본 게시판의 메뉴 등록 상태를 승계한다.
        $copyData['add_to_menu'] = $this->isInAdminMenu($originalBoard);

        // After 훅 - 복사 데이터 필터 (보강된 5필드를 리스너가 참조/변형할 수 있도록 보강 이후 호출)
        $copyData = HookManager::applyFilters('sirsoft-board.board.filter_copy_data', $copyData, $originalBoard);

        return $copyData;
    }

    /**
     * 권한 배열에서 특정 게시판 스코프(manager/step) 역할 identifier 를 제거합니다.
     *
     * 복제 시 원본 게시판의 `sirsoft-board.{slug}.manager` / `.step` 역할이
     * 새 게시판 권한에 attach 되어 발생하는 교차 게시판 권한 누수를 차단합니다.
     * (attachRoles 가 전역 whereIn 조회라 board 스코프가 적용되지 않음)
     *
     * 새 게시판의 manager/step 역할은 생성 시 injectBoardRolesToPermissions 가
     * 자동 주입하므로 복원되며, 비-스코프 역할(member 등)은 그대로 보존됩니다.
     *
     * @param  array  $permissions  권한 배열 (키: permission_key, 값: [role_identifiers] or null)
     * @param  string  $slug  제거 대상 게시판 slug
     * @return array 스코프 역할이 제거된 권한 배열
     */
    private function stripBoardScopeRoles(array $permissions, string $slug): array
    {
        $scopedRoles = [
            "sirsoft-board.{$slug}.manager",
            "sirsoft-board.{$slug}.step",
        ];

        foreach ($permissions as $key => $roles) {
            if (! is_array($roles)) {
                // null(전체 허용) 또는 단일 값은 그대로 둔다
                continue;
            }

            $filtered = array_values(array_diff($roles, $scopedRoles));
            $permissions[$key] = $filtered;
        }

        return $permissions;
    }

    /**
     * 게시판별 관리자/스텝 역할을 생성합니다.
     *
     * @param  Board  $board  대상 게시판
     * @return array{manager: Role, step: Role} 생성된 역할 배열
     */
    private function createBoardRoles(Board $board): array
    {
        $boardNameKo = $board->name['ko'] ?? $board->name['en'] ?? $board->slug;
        $boardNameEn = $board->name['en'] ?? $board->name['ko'] ?? $board->slug;

        // 중복 방어: 이전 삭제 실패 등으로 role이 남아있을 수 있음 (기존 role 은 갱신 없이 재사용 — firstOrCreate 동형)
        $managerRole = $this->roleRepository->findByIdentifier("sirsoft-board.{$board->slug}.manager")
            ?? $this->roleRepository->create([
                'identifier' => "sirsoft-board.{$board->slug}.manager",
                'name' => [
                    'ko' => "{$boardNameKo} 게시판 관리자",
                    'en' => "{$boardNameEn} Board Manager",
                ],
                'description' => [
                    'ko' => "{$boardNameKo} 게시판의 관리자 역할",
                    'en' => "Manager role for {$boardNameEn} board",
                ],
                'extension_type' => ExtensionOwnerType::Module,
                'extension_identifier' => 'sirsoft-board',
            ]);

        $stepRole = $this->roleRepository->findByIdentifier("sirsoft-board.{$board->slug}.step")
            ?? $this->roleRepository->create([
                'identifier' => "sirsoft-board.{$board->slug}.step",
                'name' => [
                    'ko' => "{$boardNameKo} 게시판 스텝",
                    'en' => "{$boardNameEn} Board Step",
                ],
                'description' => [
                    'ko' => "{$boardNameKo} 게시판의 스텝 역할",
                    'en' => "Step role for {$boardNameEn} board",
                ],
                'extension_type' => ExtensionOwnerType::Module,
                'extension_identifier' => 'sirsoft-board',
            ]);

        // 게시판 관리자는 새 글·신고 관리자 알림의 기본 수신자다 — 관리자 화면 종 아이콘으로 보도록 알림 조회·읽음 권한을 붙인다
        BoardAdminNotificationPermissions::grant($managerRole);

        return ['manager' => $managerRole, 'step' => $stepRole];
    }

    /**
     * 게시판별 관리자/스텝 역할을 삭제합니다.
     *
     * @param  Board  $board  대상 게시판
     * @return void 반환값 없음
     */
    private function deleteBoardRoles(Board $board): void
    {
        $roleIdentifiers = [
            "sirsoft-board.{$board->slug}.manager",
            "sirsoft-board.{$board->slug}.step",
        ];

        foreach ($roleIdentifiers as $identifier) {
            $role = $this->roleRepository->findByIdentifier($identifier);
            if (! $role) {
                continue;
            }

            // 권한·메뉴·회원 연결과 메뉴 권한을 먼저 떼고 지운다 — DB 외래키 연쇄에 맡기지 않는다
            $this->roleRepository->deleteWithRelations($role);
        }
    }

    /**
     * 게시판명 변경 시 연관 역할(관리자/스텝)의 이름을 동기화합니다.
     *
     * @param  Board  $board  수정된 게시판
     * @return void 반환값 없음
     */
    private function syncBoardRoleNames(Board $board): void
    {
        $boardNameKo = $board->name['ko'] ?? $board->name['en'] ?? $board->slug;
        $boardNameEn = $board->name['en'] ?? $board->name['ko'] ?? $board->slug;

        $roleUpdates = [
            "sirsoft-board.{$board->slug}.manager" => [
                'name' => [
                    'ko' => "{$boardNameKo} 게시판 관리자",
                    'en' => "{$boardNameEn} Board Manager",
                ],
                'description' => [
                    'ko' => "{$boardNameKo} 게시판의 관리자 역할",
                    'en' => "Manager role for {$boardNameEn} board",
                ],
            ],
            "sirsoft-board.{$board->slug}.step" => [
                'name' => [
                    'ko' => "{$boardNameKo} 게시판 스텝",
                    'en' => "{$boardNameEn} Board Step",
                ],
                'description' => [
                    'ko' => "{$boardNameKo} 게시판의 스텝 역할",
                    'en' => "Step role for {$boardNameEn} board",
                ],
            ],
        ];

        foreach ($roleUpdates as $identifier => $attributes) {
            $role = $this->roleRepository->findByIdentifier($identifier);
            if ($role) {
                $this->roleRepository->update($role, $attributes);
            }
        }
    }

    /**
     * 현재 액터가 새로 만들 게시판에 관리자·스텝을 지정할 수 있는지 미리 판정합니다 (생성·복사 폼용).
     *
     * 새 게시판의 관리자 역할은 그 게시판 권한 전부를 담는다. 담당자 지정은 그 권한을 액터가 모두
     * 가져야 통과하므로(syncBoardRoleUsers → PermissionEscalationGuard), 생성 직후 액터가 권한을 갖는
     * 길은 「권한마다 붙는 역할(기본 ACL·복사 원본 ACL)에 액터의 역할이 있다」뿐이다. 이를 만족하지
     * 않는 위임 관리자도 새 게시판에는 본인 한 명을 관리자로 둘 수 있으므로(syncBoardRoleUsers 의
     * 생성자 본인 예외), 폼은 이 판정이 거짓이어도 본인을 관리자로 채우고(복사는 원본 명단 대신, 스텝은
     * 비움) `_meta.can_assign_board_members=false` 로 다른 담당자를 지정할 수 없음만 알린다 — 화면은 이
     * 값으로 담당자 칸을 잠그고 이유를 보인다(7.1.0 전수 실측).
     *
     * @param  array<string, mixed>  $permissionRoles  권한 키 => 역할 식별자 목록 (설정 기본값 또는 복사 원본 ACL, 프론트 형식 `{roles:[…]}` 도 받음)
     * @return bool 지정할 수 있으면 true
     */
    public function canAssignBoardMembersOnNewBoard(array $permissionRoles): bool
    {
        $actor = Auth::user();
        if (! $actor instanceof User) {
            return false;
        }
        if ($actor->isSuperAdmin()) {
            return true;
        }

        $actorRoles = $actor->roles()->pluck('identifier')->all();
        if ($actorRoles === []) {
            return false;
        }

        foreach (array_keys(config('sirsoft-board.board_permission_definitions', [])) as $key) {
            $roles = $permissionRoles[$key] ?? $permissionRoles[str_replace('.', '_', $key)] ?? [];
            if (is_array($roles) && array_key_exists('roles', $roles)) {
                $roles = $roles['roles'] ?? [];
            }
            $roles = is_array($roles) ? $roles : [$roles];

            if (array_intersect($actorRoles, $roles) === []) {
                return false;
            }
        }

        return true;
    }

    /**
     * 게시판 관리자/스텝 역할에 사용자를 동기화합니다.
     *
     * 게시판 관리자·스텝 역할에 회원을 넣고 빼는 것은 그 역할이 가진 게시판 권한(admin.manage·
     * 비밀글 열람 등)을 통째로 주고 빼는 것이라, 회원 역할 배정과 같은 상한을 받는다 — 그 권한을
     * 가진 액터(슈퍼관리자·그 게시판의 기존 관리자)만 담당자를 바꿀 수 있다. 이 검사가 없어 게시판
     * 수정 권한만 가진 위임 관리자가 자기를 담당자로 넣어 그 게시판의 관리 권한을 얻던 경로가
     * 게시판 권한 저장(KVE-2026-2367)의 두 번째 우회로였다. 명단이 바뀌지 않으면 검사하지 않는다
     * — 게시판 수정 화면은 저장할 때마다 현재 명단을 그대로 다시 보낸다.
     *
     * 예외 하나: 같은 요청에서 **새로 만든 게시판**의 관리자 명단이 생성자 본인 한 명뿐이면 상한을 보지 않는다.
     * 새로 만드는 게시판의 관리자가 되는 것은 기존 게시판에 대한 권한 상승이 아니고, 이것이 없으면 기본 ACL
     * 밖의 위임 관리자는 게시판 생성 권한이 있어도 게시판을 만들 수 없었다(7.1.0 실측, 결정
     * 2026-10-08). 다른 회원을 함께 넣거나 스텝을 지정하면 종전대로 상한을 받는다.
     *
     * @param  Board  $board  대상 게시판
     * @param  array  $data  요청 데이터 (board_manager_ids, board_step_ids 포함)
     * @param  bool  $isNewBoard  같은 요청에서 방금 만든 게시판인지 (createBoard 경로만 true)
     * @return void 반환값 없음
     *
     * @throws PermissionEscalationException 명단 변경이 액터의 권한 부여 상한을 넘을 때
     */
    private function syncBoardRoleUsers(Board $board, array $data, bool $isNewBoard = false): void
    {
        $roleMap = [
            'board_manager_ids' => "sirsoft-board.{$board->slug}.manager",
            'board_step_ids' => "sirsoft-board.{$board->slug}.step",
        ];
        // 새 게시판은 스텝을 먼저 판정한다 — 관리자(본인)를 먼저 넣으면 그 관리자 역할 덕에 같은 요청의 스텝 지정이
        // 상한을 통과해, 「본인 한 명만 관리자」 예외가 다른 회원 지정으로 번진다
        if ($isNewBoard) {
            $roleMap = array_reverse($roleMap, true);
        }

        foreach ($roleMap as $dataKey => $roleIdentifier) {
            if (! array_key_exists($dataKey, $data)) {
                continue;
            }

            $role = $this->roleRepository->findByIdentifier($roleIdentifier);
            if (! $role) {
                Log::warning('게시판 역할을 찾을 수 없습니다.', [
                    'board_slug' => $board->slug,
                    'role_identifier' => $roleIdentifier,
                ]);

                continue;
            }

            $userUuids = $data[$dataKey] ?? [];
            $userIds = $this->userRepository->getIdsByUuids($userUuids);

            $currentIds = $role->users()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
            $targetIds = array_map('intval', $userIds);
            if (array_diff($targetIds, $currentIds) === [] && array_diff($currentIds, $targetIds) === []) {
                continue;
            }

            // 같은 요청에서 방금 만든 게시판 권한이 액터에게 붙었을 수 있다(게시판 생성 시 기본 ACL) —
            // 요청 시작 때 읽어 둔 권한이 아니라 지금 저장된 권한으로 판정한다.
            $actor = Auth::user();
            if ($actor instanceof User) {
                $actor->flushPermissionCaches();
                $actor->unsetRelation('roles');
            }

            // 새 게시판의 관리자를 생성자 본인 한 명으로만 두는 경우는 상승이 아니다 — 상한을 보지 않는다
            $isCreatorSelfManager = $isNewBoard
                && $dataKey === 'board_manager_ids'
                && $actor instanceof User
                && $currentIds === []
                && $targetIds === [(int) $actor->id];

            if (! $isCreatorSelfManager) {
                app(PermissionEscalationGuard::class)->assertRoleAssignmentWithinActorCeiling([$role->id]);
            }

            $role->users()->sync($userIds);
        }
    }

    /**
     * 게시판 관련 캐시를 클리어합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int|null  $id  게시판 ID
     * @return void 반환값 없음
     */
    private function clearBoardCaches(string $slug, ?int $id = null): void
    {
        // 모듈 캐시 (ModuleCacheDriver — `g7:module.sirsoft-board:` 접두사 자동 적용)
        $this->cache->forget('boards:list');

        if ($id) {
            $this->cache->forget("boards:id:{$id}");
        }

        $this->cache->forget("boards:slug:{$slug}");

        // 파생 캐시 태그 무효화 (통계, 게시글, 메뉴, 게시판 목록)
        $this->cache->flushTags(['board-stats']);
        $this->cache->flushTags(['board-posts']);
        $this->cache->flushTags(['board-menu']);
        $this->cache->flushTags(['board-list']);

        // 템플릿 라우트 캐시 클리어
        $this->clearAllTemplateRoutesCaches();
    }

    /**
     * 전체 게시판 캐시를 무효화합니다 (외부 호출용).
     *
     * @return void 반환값 없음
     */
    public function clearAllBoardCaches(): void
    {
        $this->cache->forget('boards:list');
        $this->cache->flushTags(['board-stats']);
        $this->cache->flushTags(['board-posts']);
        $this->cache->flushTags(['board-menu']);
        $this->cache->flushTags(['board-list']);
    }

    /**
     * 게시판 표시 순서를 저장합니다.
     *
     * 전체 게시판 id 목록(활성·비활성 전부)을 새 순서로 받아 1..N 으로 다시 매긴다. 목록이 현재 게시판
     * 집합과 같은지는 요청 검증(ReorderBoardsRequest)이 먼저 본다 — 모달을 연 사이 다른 관리자가 게시판을
     * 만들거나 지웠다면 옛 목록으로 덮어쓰지 않게 한다. 표시 순서는 게시판 전체에 걸친 값이라 게시판 조회·수정
     * 권한을 모두 범위 제한(본인만·소유역할) 없이 가진 사람만 바꿀 수 있다.
     *
     * @param  array<int, int>  $boardIds  새 순서의 게시판 id 목록
     * @return array<int, array{id: int, display_order: int}> 저장된 순서 (id 오름차순)
     *
     * @throws AccessDeniedHttpException 게시판 조회·수정 권한 중 하나라도 범위가 제한된 경우
     */
    public function reorderBoards(array $boardIds): array
    {
        // 「전체 범위만 허용」 — 범위(본인만·소유역할)가 붙은 수정 권한으로는 전체 게시판 순서를 바꿀 수 없다.
        // 조회 권한도 같다: 범위가 좁으면 볼 수 없는 게시판까지 자리를 정하게 되고, 모달 목록도 전체가 아니다
        $actor = Auth::user();
        if ($actor !== null && (
            $actor->getEffectiveScopeForPermission('sirsoft-board.boards.update') !== null
            || $actor->getEffectiveScopeForPermission('sirsoft-board.boards.read') !== null
        )) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        $boardIds = array_values(array_map('intval', $boardIds));

        HookManager::doAction('sirsoft-board.board.before_reorder', $boardIds);

        $before = $this->boardRepository->getDisplayOrderMap();

        $idToOrder = [];
        foreach ($boardIds as $index => $id) {
            $idToOrder[$id] = $index + 1;
        }

        DB::transaction(function () use ($idToOrder) {
            $this->boardRepository->updateDisplayOrders($idToOrder);
        });

        // 메뉴·게시판 목록·인기 게시판 캐시가 옛 순서를 들고 있다
        $this->clearAllBoardCaches();

        // 조회 후 훅은 커밋 뒤에 발행한다 — 큐 리스너가 커밋 전 값을 읽지 않게(큐 드라이버 규칙)
        DB::afterCommit(function () use ($boardIds, $before) {
            HookManager::doAction('sirsoft-board.board.after_reorder', $boardIds, $before);
        });

        $after = $this->boardRepository->getDisplayOrderMap();

        return array_map(
            fn (int $id) => ['id' => $id, 'display_order' => $after[$id]],
            array_keys($after)
        );
    }

    /**
     * 전체 게시글 수를 집계합니다.
     *
     * @return int 전체 게시글 개수
     */
    public function getTotalPostsCount(): int
    {
        return $this->boardRepository->getTotalPostsCount();
    }

    /**
     * 전체 댓글 수를 집계합니다.
     *
     * @return int 전체 댓글 개수
     */
    public function getTotalCommentsCount(): int
    {
        return $this->boardRepository->getTotalCommentsCount();
    }

    /**
     * 활성 게시판의 통계를 조회합니다 (게시판 수, 게시글 수, 댓글 수).
     *
     * @return array{boards: int, posts: int, comments: int} 결과 배열
     */
    public function getActiveBoardStats(): array
    {
        $stats = $this->boardRepository->getActiveBoardStats();

        return [
            'boards' => (int) $stats->boards_count,
            'posts' => (int) $stats->posts_total,
            'comments' => (int) $stats->comments_total,
        ];
    }

    /**
     * 게시판 저장 데이터의 작성자 표시 이름 설정과 비회원 작성자 항목 설정을 저장할 모양으로 정리합니다.
     *
     * - 표시 이름: 「따름」은 null, 고정은 `{mode: fixed, kind}`, 회원이 고른 값은 `{mode: member}`
     * - 비회원 작성자 항목: 이 집합에 있는 항목만 남기고, 필수는 사용이 켜져 있을 때만 켠다. 기여한 확장이 잠근 속성은 선언 값으로 되돌린다
     *
     * 데이터에 키가 없으면 건드리지 않는다(수정 요청이 보내지 않은 칸은 바뀌지 않는다).
     *
     * @param  array<string, mixed>  $data  저장 데이터
     * @return array<string, mixed> 정리한 저장 데이터
     */
    private function normalizeMemberFieldSettings(array $data): array
    {
        if (array_key_exists('display_name_setting', $data)) {
            $data['display_name_setting'] = BoardDisplayNames::normalize($data['display_name_setting']);
        }
        if (array_key_exists('guest_author_fields', $data)) {
            $data['guest_author_fields'] = app(GuestAuthorFields::class)->normalizeSettings($data['guest_author_fields']);
        }

        return $data;
    }

    /**
     * 게시판 설정 폼 데이터에 작성자 표시 이름 칸과 비회원 작성자 항목 표의 값을 채웁니다.
     *
     * | 키 | 값 |
     * | --- | --- |
     * | `display_name_setting` | `{mode: inherit 또는 fixed 또는 member, kind}` |
     * | `display_name_options` | `{kinds: [{value, label, requires_nickname}], inherited: {mode, kind, kind_label}}` |
     * | `guest_author_fields` | `{항목 키: {post: {enabled, required}, comment: {enabled, required}}}` (폼이 그대로 다시 보낸다) |
     * | `guest_author_field_rows` | 표의 행. 고정 항목(이름, 비밀번호)과 잠금, 출처를 포함한다 |
     * | `post_field_set` | 글 추가 항목 집합의 식별자 (새 게시판과 복사 모드는 null — 저장해야 집합이 생긴다) |
     * | `post_field_sort_options` | 기본 정렬로 고를 수 있는 글 추가 항목 `[{key, label}]` (복사 모드는 원본 게시판의 항목) |
     * | `post_field_copy_count` | 복사로 만들 때 함께 복사할 글 추가 항목 수 (복사 모드가 아니면 0) |
     *
     * @param  array<string, mixed>  $data  폼 데이터 (수정 모드는 게시판 응답, 복사 모드는 원본 게시판의 컬럼, 생성 모드는 기본값)
     * @param  Board|null  $board  수정 중인 게시판 (생성, 복사 모드는 null)
     * @return array<string, mixed> 값을 채운 폼 데이터
     */
    public function appendMemberFieldFormData(array $data, ?Board $board = null): array
    {
        $displayNames = app(BoardDisplayNames::class);
        $guestFields = app(GuestAuthorFields::class);

        // 복사 모드는 원본 게시판의 컬럼 값이 데이터에 실려 있다. 그 값으로 임시 게시판을 만들어 같은 계산을 쓴다.
        $source = $board ?? new Board([
            'display_name_setting' => is_array($data['display_name_setting'] ?? null) ? $data['display_name_setting'] : null,
            'guest_author_fields' => is_array($data['guest_author_fields'] ?? null) ? $data['guest_author_fields'] : null,
        ]);

        $rows = $guestFields->settingsRows($source);
        $values = [];
        foreach ($rows as $row) {
            if ($row['fixed']) {
                continue;
            }
            $values[$row['key']] = [
                'post' => ['enabled' => $row['post']['enabled'], 'required' => $row['post']['required']],
                'comment' => ['enabled' => $row['comment']['enabled'], 'required' => $row['comment']['required']],
            ];
        }

        $data['display_name_setting'] = $displayNames->formValue($source);
        $data['display_name_options'] = $displayNames->formOptions();
        // 항목이 하나도 없으면 빈 객체로 내보낸다(빈 배열이면 폼이 목록으로 읽는다)
        $data['guest_author_fields'] = $values === [] ? new \stdClass : $values;
        $data['guest_author_field_rows'] = $rows;

        $postFields = app(PostFields::class);
        $copySource = $board === null && is_numeric($data['copy_from_board_id'] ?? null)
            ? $this->boardRepository->find((int) $data['copy_from_board_id'])
            : null;
        $sortSource = $board ?? $copySource;
        $data['post_field_set'] = $board === null ? null : PostFields::setKey($board);
        $data['post_field_sort_options'] = $sortSource === null ? [] : $postFields->sortOptions($sortSource);
        $data['post_field_copy_count'] = $copySource === null ? 0 : $postFields->countDefinitions($copySource);

        return $data;
    }

    /**
     * 사용자 화면이 비회원 칸을 그릴 때 쓰는 값을 반환합니다 (게시판 응답의 `guest_fields`).
     *
     * @param  Board  $board  게시판
     * @return array{fixed: array<string, array{required: bool}>, post: array<int, array<string, mixed>>, comment: array<int, array<string, mixed>>} 고정 항목의 필수 여부와 글, 댓글별 항목 계약
     */
    public function guestFieldsFor(Board $board): array
    {
        return app(GuestAuthorFields::class)->formPayload($board);
    }

    /**
     * 회원이 게시판 관리자 화면에서 보이는 이름을 반환합니다.
     *
     * @param  User|null  $user  회원
     * @return string|null 관리자 화면의 표시 이름
     */
    public function adminDisplayNameOf(?User $user): ?string
    {
        return app(BoardDisplayNames::class)->name($user, null, BoardDisplayNames::AREA_ADMIN);
    }

    /**
     * 회원이 이 게시판에 글을 쓰면 어떤 이름으로 보이는지 반환합니다 (글쓰기 화면의 안내 줄).
     *
     * @param  Board  $board  게시판
     * @param  User|null  $user  글을 쓰는 회원 (비회원이면 null)
     * @return array{author_display_name: string|null, author_display_kind: string|null, author_display_kind_label: string|null} 보이는 이름, 종류 키, 종류 이름 (비회원이면 모두 null)
     */
    public function authorDisplayFor(Board $board, ?User $user): array
    {
        if ($user === null) {
            return ['author_display_name' => null, 'author_display_kind' => null, 'author_display_kind_label' => null];
        }

        $displayNames = app(BoardDisplayNames::class);
        $kind = $displayNames->effectiveKind($user, $board);

        return [
            'author_display_name' => $displayNames->name($user, null, BoardDisplayNames::AREA_POSTS, $board),
            'author_display_kind' => $kind,
            'author_display_kind_label' => $displayNames->kindLabel($kind),
        ];
    }

    /**
     * 최근 게시글을 조회합니다. (UNION)
     *
     * 캐시를 쓰지 않는 단건 조회 경로입니다. 저장소가 돌려주는 캐시 모양에는 응답에 실어선 안 되는
     * 표식(첨부 해시·보호 여부·작성자 번호·원시 시각)이 들어 있으므로, 공개 경로와 **같은 마무리**
     * (열람 권한 필터 → 날짜·New → 작성자 이름 → 썸네일 주소 조립 → 자르기)를 거쳐 돌려줍니다.
     * 종전에는 작성자 이름만 채워 그 표식을 그대로 내보냈고, 저장소가 권한 필터 몫으로 요청의 3배
     * (최대 150건)를 뽑기 때문에 `$limit` 보다 많은 건수가 나갔습니다(앞선 검증에서 고침).
     *
     * @deprecated 캐시와 게시판 지정·묶음을 함께 쓰는 {@see self::getCachedRecentPosts()} 를 쓰세요.
     *             이 메서드는 이미 출시된 판의 공개 표면이라 마이너에서 지우지 않습니다.
     *
     * @param  int  $limit  조회 개수
     * @return array<int, array<string, mixed>> 결과 배열
     */
    public function getRecentPosts(int $limit): array
    {
        return $this->presentRecentPosts($this->rawRecentPosts($limit), $limit);
    }

    /**
     * 최근 게시글을 작성자 이름을 채우지 않은 채 조회합니다 (캐시에 담는 모양).
     *
     * @param  int  $limit  조회 개수 (묶음일 때는 게시판마다 이 수)
     * @param  array<int, int>|null  $boardIds  조회 대상 게시판 ID (null 이면 활성 게시판 전체)
     * @param  bool  $group  true 면 게시판별 묶음 구조
     * @return array<int, array<string, mixed>> 결과 배열 (항목마다 작성자 표식 `_author`)
     */
    private function rawRecentPosts(int $limit, ?array $boardIds = null, bool $group = false): array
    {
        return $this->boardRepository->getRecentPosts(
            $limit,
            $boardIds,
            $group,
            PostQueryExtensions::collect(['recent'], ['audience' => 'user'])
        );
    }

    /**
     * 최근글, 인기글 항목에 작성자 표시 이름을 채우고 계산용 표식(`_author`)을 뺍니다.
     *
     * 회원 글은 그 글이 속한 게시판의 표시 이름 설정으로, 비회원 글은 입력한 이름으로 채운다.
     * 회원은 목록 전체에서 한 번만 읽는다.
     *
     * @param  array<int, array<string, mixed>>  $items  항목 목록 (작성자 표식 포함)
     * @param  Board|null  $board  한 게시판의 목록이면 그 게시판 (여러 게시판이 섞였으면 null)
     * @return array<int, array<string, mixed>> 작성자 이름을 채운 항목 목록
     */
    private function fillAuthorNames(array $items, ?Board $board = null): array
    {
        $userIds = [];
        foreach ($items as $item) {
            $userId = $item['_author']['user_id'] ?? null;
            if ($userId !== null) {
                $userIds[(int) $userId] = true;
            }
        }

        $users = $userIds === []
            ? collect()
            // 공개 여부(코어 7.2.2)도 함께 읽는다 — 이름 메뉴가 [프로필 보기]·[작성 글]을 숨길지 정한다.
            : $this->userRepository->queryByIds(array_keys($userIds))->get([...User::DISPLAY_COLUMNS, 'profile_public'])->keyBy('id');

        $displayNames = app(BoardDisplayNames::class);
        $displayNames->preload($users, BoardDisplayNames::AREA_POSTS, $board);

        return array_map(function (array $item) use ($users, $displayNames, $board) {
            if (! array_key_exists('_author', $item)) {
                return $item;
            }

            $marker = (array) $item['_author'];
            unset($item['_author']);

            $userId = $marker['user_id'] ?? null;
            $name = $displayNames->name(
                $userId !== null ? $users->get((int) $userId) : null,
                $marker['guest_name'] ?? null,
                BoardDisplayNames::AREA_POSTS,
                $board ?? ($marker['board_id'] ?? null),
            );

            if (is_array($item['author'] ?? null)) {
                $item['author']['name'] = $name;
                // 회원 작성자의 uuid·공개 여부를 응답 시점에 채운다(캐시 배열에는 없다). uuid 가 없으면 화면이
                // 「계정이 지워진 회원」으로 보고 모든 작성자를 「탈퇴한 사용자」로 그렸다.
                $member = $userId !== null ? $users->get((int) $userId) : null;
                $item['author']['uuid'] = $member?->uuid;
                $item['author']['profile_public'] = $member !== null
                    && ($item['author']['status'] ?? null) !== UserStatus::Withdrawn->value
                    && $member->profile_public !== false;
            } else {
                $item['author_name'] = $name;
            }

            return $item;
        }, $items);
    }

    /**
     * 인기 게시글 목록 조회
     *
     * @param  string  $period  기간 (today, week, month, all)
     * @param  int  $limit  조회 개수
     * @return array 인기글 목록
     */
    public function getPopularPosts(string $period = 'week', int $limit = 20): array
    {
        return $this->fillAuthorNames($this->rawPopularPosts($period, $limit));
    }

    /**
     * 인기 게시글을 작성자 이름을 채우지 않은 채 조회합니다 (캐시에 담는 모양).
     *
     * @param  string  $period  기간 (today, week, month, all)
     * @param  int  $limit  조회 개수
     * @return array<int, array<string, mixed>> 인기글 목록 (항목마다 작성자 표식 `_author`)
     */
    private function rawPopularPosts(string $period, int $limit): array
    {
        return $this->boardRepository->getPopularPosts(
            $period,
            $limit,
            PostQueryExtensions::collect(['popular'], ['audience' => 'user'])
        );
    }

    /**
     * 게시판 ID로 최근 게시물을 조회합니다 (slug 재조회 없음).
     *
     * @param  int  $boardId  게시판 ID
     * @param  int  $limit  조회 개수
     * @param  Board|null  $board  이미 조회한 게시판 (확장 맥락에 싣는다 — 없으면 확장 리스너가 있을 때만 조회)
     * @return array<int, array<string, mixed>> 결과 배열
     */
    public function getBoardRecentPostsById(int $boardId, int $limit, ?Board $board = null): array
    {
        // 게시판 모델을 받았으면 그 게시판의 표시 이름 설정을 바로 쓰고, 아니면 표식의 게시판 ID 로 찾는다
        return $this->fillAuthorNames($this->boardRepository->getBoardRecentPostsById(
            $boardId,
            $limit,
            PostQueryExtensions::collect(['board_recent'], [
                'audience' => 'user',
                'board' => $board ?? fn () => $this->boardRepository->find($boardId),
            ])
        ), $board);
    }

    /**
     * 게시판을 관리자 메뉴에 추가합니다.
     *
     * @param  int  $id  게시판 ID
     * @return Menu 생성된 메뉴
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없을 때
     * @throws MenuAlreadyExistsException 동일한 URL의 메뉴가 이미 존재할 때
     */
    public function addToAdminMenu(int $id): Menu
    {
        // Before Hook: 메뉴 추가 전
        HookManager::doAction('sirsoft-board.board.before_add_to_menu', $id);

        // 게시판 조회
        $board = $this->getBoard($id);

        $menuUrl = '/admin/board/'.$board->slug;

        // 중복 체크: 동일한 URL의 메뉴가 이미 존재하는지 확인
        $existingMenu = $this->menuRepository->findByUrl($menuUrl);

        if ($existingMenu) {
            throw new MenuAlreadyExistsException(__('sirsoft-board::messages.boards.menu_already_exists'));
        }

        // 부모 메뉴("게시판 관리", slug=sirsoft-board) 하위로 등록. 부모 미존재 시 최상위(null)로 폴백.
        $parentMenu = $this->menuRepository->findBySlug('sirsoft-board');

        // 메뉴 데이터 준비
        $menuData = [
            'name' => $this->buildMenuName($board),  // 다국어 필드 (게시판명 + "게시판" 접미사)
            'slug' => 'board-'.$board->slug,
            'url' => $menuUrl,
            'icon' => 'fas fa-clipboard-list',
            'parent_id' => $parentMenu?->id,
            'is_active' => true,
            'extension_type' => ExtensionOwnerType::Module,
            'extension_identifier' => 'sirsoft-board',
        ];

        // Filter Hook: 메뉴 데이터 필터링
        $menuData = HookManager::applyFilters('sirsoft-board.board.filter_menu_data', $menuData, $board);

        // 메뉴 생성 (코어 MenuService 사용 - 코어 수정 없음)
        $menu = $this->menuService->createMenu($menuData);

        // After Hook: 메뉴 추가 후
        HookManager::doAction('sirsoft-board.board.after_add_to_menu', $menu, $board);

        return $menu;
    }

    /**
     * 게시판이 관리자 메뉴에 등록되어 있는지 확인합니다.
     *
     * 메뉴 식별은 URL(/admin/board/{slug}) 기준입니다.
     *
     * @param  Board  $board  대상 게시판
     * @return bool 등록 여부
     */
    public function isInAdminMenu(Board $board): bool
    {
        return $this->menuRepository->findBySlug('board-'.$board->slug) !== null;
    }

    /**
     * 게시판을 관리자 메뉴에서 제거합니다.
     *
     * 등록된 메뉴가 없으면 무동작입니다. 메뉴 식별은 URL(/admin/board/{slug}) 기준입니다.
     *
     * @param  int  $id  게시판 ID
     * @return bool 제거 성공 여부 (제거할 메뉴가 없으면 false)
     *
     * @throws ModelNotFoundException 게시판을 찾을 수 없을 때
     */
    public function removeFromAdminMenu(int $id): bool
    {
        // Before Hook: 메뉴 제거 전
        HookManager::doAction('sirsoft-board.board.before_remove_from_menu', $id);

        $board = $this->getBoard($id);

        $menu = $this->menuRepository->findBySlug('board-'.$board->slug);

        if (! $menu) {
            return false;
        }

        // 메뉴 삭제 (코어 MenuService 사용 - 코어 수정 없음)
        $this->menuService->deleteMenu($menu);

        // After Hook: 메뉴 제거 후 (활동 로그용)
        HookManager::doAction('sirsoft-board.board.after_remove_from_menu', $menu, $board);

        return true;
    }

    /**
     * 관리자 메뉴에 표시할 다국어 메뉴명을 생성합니다 (게시판명 + "게시판" 접미사).
     *
     * 예: {"ko":"공지사항","en":"Notice"} → {"ko":"공지사항 게시판","en":"Notice Board"}
     *
     * @param  Board  $board  대상 게시판
     * @return array<string, string> 로케일별 메뉴명
     */
    private function buildMenuName(Board $board): array
    {
        $names = is_array($board->name) ? $board->name : [config('app.locale', 'ko') => (string) $board->name];

        $result = [];
        foreach ($names as $locale => $value) {
            if ($value === null || $value === '') {
                $result[$locale] = $value;

                continue;
            }
            $suffix = __('sirsoft-board::messages.boards.menu_name_suffix', [], $locale);
            $result[$locale] = trim($value.' '.$suffix);
        }

        return $result;
    }

    /**
     * 관리자 메뉴 등록 상태를 토글 값에 맞춰 동기화합니다 (변화분만 반영).
     *
     * @param  Board  $board  대상 게시판
     * @param  bool  $shouldBeInMenu  메뉴에 표시해야 하는지 여부
     * @return void 반환값 없음
     */
    private function syncAdminMenu(Board $board, bool $shouldBeInMenu): void
    {
        $isInMenu = $this->menuRepository->findBySlug('board-'.$board->slug) !== null;

        if ($shouldBeInMenu && ! $isInMenu) {
            $this->tryAddToAdminMenu($board);
        } elseif (! $shouldBeInMenu && $isInMenu) {
            $this->removeFromAdminMenu($board->id);
        }
    }

    /**
     * 관리자 메뉴 추가를 시도합니다 (실패해도 게시판 생성/수정 본체는 롤백하지 않음).
     *
     * 동일 URL 메뉴가 이미 존재하면 조용히 스킵합니다. 메뉴는 부수 편의 기능이므로
     * 메뉴 단계의 실패가 게시판 작업 전체를 실패시키지 않도록 방어적으로 처리합니다.
     *
     * @param  Board  $board  대상 게시판
     * @return void 반환값 없음
     */
    private function tryAddToAdminMenu(Board $board): void
    {
        try {
            $this->addToAdminMenu($board->id);
        } catch (MenuAlreadyExistsException $e) {
            // 이미 등록된 동일 게시판 메뉴 - 스킵
            Log::info('Admin menu already exists, skipped', [
                'board_id' => $board->id,
                'slug' => $board->slug,
            ]);
        } catch (\Exception $e) {
            Log::warning('Admin menu registration failed, skipped', [
                'board_id' => $board->id,
                'slug' => $board->slug,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // =========================================================================
    // 통합 검색 메서드
    // =========================================================================

    /**
     * 활성화된 게시판 목록을 조회합니다 (통합 검색용).
     *
     * 게시판 설정 「사이트 통합검색에 포함」(`use_search`)이 꺼진 게시판은 뺀다 — 거르는 자리는
     * **저장소가 아니라 이 서비스**다. 저장소 메서드는 공개 프로필의 작성글 목록 같은
     * 통합검색과 무관한 화면과 공유되므로, 거기에 넣으면 범위 밖 화면이 조용히 바뀐다.
     * `board_slug` 로 그 게시판을 직접 지목한 요청도 여기서 함께 빠진다.
     *
     * @param  string|null  $slug  특정 게시판 슬러그 (null이면 전체)
     * @return Collection 활성 게시판 컬렉션 (통합검색 제외 게시판 제외)
     */
    public function getActiveBoardsForSearch(?string $slug = null): Collection
    {
        return $this->boardRepository->getActiveBoards($slug)
            ->filter(fn ($board) => (bool) ($board->use_search ?? true))
            ->values();
    }

    /**
     * 필터용 전체 활성 게시판 목록을 배열로 반환합니다.
     *
     * $user 가 전달되면 그 사용자가 목록 보기 권한(posts.list, 1.3.3)을 가진 게시판만 남긴다.
     * 통합 검색 필터 드롭다운(available_boards)이 열람 불가 게시판까지 노출하지 않도록,
     * 검색 결과 필터와 동일한 게이트를 목록 구성에도 적용한다.
     *
     * 「사이트 통합검색에 포함」(`use_search`)이 꺼진 게시판도 함께 뺀다 — 결과에서만 빼고
     * 드롭다운에 남기면 운영자가 고를 수는 있는데 결과가 늘 0건인 항목이 된다.
     * 저장소 메서드(`getActiveBoardsList`)는 공개 프로필과 공유되므로 건드리지 않는다.
     *
     * @param  User|null  $user  기준 사용자 (null 이면 현재 인증 사용자 또는 guest)
     * @return array<int, array{slug: string, name: string}> 활성 게시판 목록
     */
    public function getActiveBoardsListForFilter(?User $user = null): array
    {
        return $this->boardRepository->getActiveBoardsList()
            ->filter(fn ($board) => (bool) ($board->use_search ?? true))
            // 검색 결과 행은 목록 판정이다(1.3.3 S9) — 필터 드롭다운도 같은 기준
            ->filter(fn ($board) => BoardReadGate::canList($board, $user))
            ->map(fn ($board) => [
                'slug' => $board->slug,
                'name' => $board->getLocalizedName(),
            ])
            ->values()
            ->toArray();
    }

    /**
     * 공개 목록의 각 항목을 호출자 목록 보기 권한(posts.list, 1.3.3) 기준으로 필터링합니다.
     *
     * 글 항목은 본문 계열 값을 실어도 되는지(글 읽기 권한 + 그 범위)를 `_body_readable` 로 표시해 돌려준다 — 호출부가
     * 썸네일·발췌를 비운 뒤 이 키를 뺀다.
     *
     * 공개 엔드포인트(최근/인기 게시글·인기 게시판)의 전역 캐시는 사용자와 무관하게
     * 안전집합으로만 채워지므로, 게시판별 열람 권한은 캐시가 아니라 응답 시점에
     * 현재 호출자 기준으로 적용한다. 고권한 사용자의 결과가 캐시에 남아 저권한/비회원
     * 사용자에게 새는 것을 막는다.
     *
     * 글 항목이면 목록 보기의 스코프(본인만·소유역할)도 본다 — 보유만 보면 「본인 글만」 회원에게
     * 남의 글 제목이 최근글·인기글로 나간다. 판정용 작성자 키(`_owner_id`)는 응답에서 뺀다.
     *
     * @param  array<int, array<string, mixed>>  $items  캐시된 목록
     * @param  string  $slugKey  각 항목에서 게시판 슬러그를 담은 키
     * @param  callable|null  $ownerOf  항목의 작성자 회원 ID 를 꺼내는 함수 (게시판 항목이면 null — 스코프 미적용)
     * @return array<int, array<string, mixed>> 목록 보기 권한을 통과한 항목만 남긴 목록
     */
    private function filterItemsByBoardListPermission(array $items, string $slugKey, ?callable $ownerOf = null): array
    {
        $user = Auth::user();

        $allowed = array_filter($items, function ($item) use ($slugKey, $user, $ownerOf) {
            $slug = $item[$slugKey] ?? null;

            if ($slug === null || ! BoardReadGate::canSlug($slug, 'posts.list', $user)) {
                return false;
            }

            if ($ownerOf === null) {
                return true;
            }

            $ownerId = $ownerOf($item);

            return BoardReadScope::allowsItem($slug, $ownerId !== null ? (int) $ownerId : null, 'posts.list');
        });

        return array_values(array_map(function (array $item) use ($slugKey, $user, $ownerOf) {
            // 글 항목이면 본문 계열 값(썸네일·발췌)을 실어도 되는지 — 글 읽기 권한과 그 범위(1.3.3, B-3)
            if ($ownerOf !== null) {
                $slug = (string) $item[$slugKey];
                $ownerId = $ownerOf($item);
                $item['_body_readable'] = BoardReadGate::canSlug($slug, 'posts.read', $user)
                    && BoardReadScope::allowsItem($slug, $ownerId !== null ? (int) $ownerId : null);
            }

            unset($item['_owner_id']);

            return $item;
        }, $allowed));
    }

    /**
     * 환경설정 기본값을 기존 게시판에 일괄 적용합니다.
     *
     * 선택된 필드의 환경설정 기본값을 boards 테이블에 반영합니다.
     * 권한 관련 필드(default_board_permissions)는 권한 서비스를 통해 별도 처리합니다.
     * overrideValues가 제공된 경우 DB에 저장된 기본값 대신 해당 값을 사용합니다.
     *
     * 컬럼 업데이트와 권한 적용을 단일 트랜잭션으로 처리하여, 한 지점이라도
     * 실패하면 전체 변경을 롤백합니다(원자적 처리, 부분 적용 방지). 첫 실패에서
     * 즉시 중단하고 BulkApplyAbortedException 을 던지며, 캐시 무효화·성공 훅은
     * 트랜잭션이 성공한 뒤에만 실행합니다.
     *
     * @param  array<string>  $fields  적용할 필드 목록
     * @param  bool  $applyAll  전체 게시판 적용 여부
     * @param  array<int>  $boardIds  특정 게시판 ID 목록 (applyAll=false일 때 사용)
     * @param  array<string, mixed>  $overrideValues  저장 없이 직접 적용할 값 (비어있으면 DB 기본값 사용)
     * @param  array<int>  $groupIds  「그룹」 대상일 때 고른 그룹 ID 목록 — 그 그룹 소속 게시판에 적용 (1.3.3)
     * @return int 업데이트된 게시판 수
     *
     * @throws BulkApplyAbortedException 일괄 적용 중 한 지점이라도 실패한 경우 (전체 롤백됨)
     */
    public function bulkApplySettings(array $fields, bool $applyAll, array $boardIds = [], array $overrideValues = [], array $groupIds = []): int
    {
        // Before 훅
        HookManager::doAction('sirsoft-board.settings.before_bulk_apply', $fields, $applyAll, $boardIds);

        // 대상 게시판을 「수정 범위」로 거른다(③, 1.3.3) — 「본인만」 범위 관리자가 「전체」로 모든 게시판의 설정을
        // 덮어쓰던 범위 우회를 막는다. 직접 고른 게시판이 범위 밖이면 403(아무것도 바꾸지 않는다), 「전체」·「그룹」
        // 대상은 범위 밖 게시판을 건너뛰고 그 목록을 lastBulkApplySkipped() 로 알린다.
        [$applyAll, $boardIds] = $this->resolveBulkApplyTargets($applyAll, $boardIds, $groupIds);

        // 환경설정 기본값 조회 (overrideValues가 있으면 병합하여 우선 적용)
        $basicDefaults = g7_module_settings('sirsoft-board', 'basic_defaults', []);
        if (! empty($overrideValues)) {
            $basicDefaults = array_merge($basicDefaults, $overrideValues);
        }

        // boards 테이블 컬럼 필드와 권한 필드 분리
        $boardColumnFields = BulkApplySettingsRequest::getBoardColumnFields();
        $permissionFields = BulkApplySettingsRequest::getPermissionFields();

        // 컬럼 업데이트 데이터 구성
        $updateData = [];
        foreach ($fields as $field) {
            if (in_array($field, $boardColumnFields) && array_key_exists($field, $basicDefaults)) {
                $updateData[$field] = $basicDefaults[$field];
            }
        }

        // 권한 필드 처리 (개별 권한 키: manager, posts.read, admin.manage 등)
        $selectedPermissionKeys = array_values(array_filter(
            $fields,
            fn (string $f) => str_contains($f, '.') || in_array($f, $permissionFields, true)
        ));

        // 권한 적용 대상 게시판 조회 (순번 식별 및 총 대상 수 계산)
        $boards = collect();
        $selectedPermissions = [];
        if (! empty($selectedPermissionKeys) && isset($basicDefaults['default_board_permissions'])) {
            $allDefaultPermissions = $basicDefaults['default_board_permissions'];

            // 선택된 키만 필터링 (전체 선택이어도 동일하게 처리)
            $selectedPermissions = array_intersect_key(
                $allDefaultPermissions,
                array_flip($selectedPermissionKeys)
            );

            $query = $this->boardRepository->query();
            if (! $applyAll) {
                $query->whereIn('id', $boardIds);
            }
            $boards = $query->get();
        }

        $total = $boards->count();

        try {
            $updatedCount = DB::transaction(function () use ($updateData, $applyAll, $boardIds, $boards, $selectedPermissions, $total) {
                $count = 0;

                // boards 테이블 컬럼 일괄 업데이트 (단일 DML — 실패 시 게시판 특정 불가).
                // 범위로 거른 뒤 대상이 0개면 건너뛴다 — 저장소는 빈 id 목록을 「전체」로 읽는다
                if (! empty($updateData) && ($applyAll || $boardIds !== [])) {
                    try {
                        $count = $this->boardRepository->bulkUpdate($updateData, $applyAll, $boardIds);
                    } catch (\Throwable $e) {
                        throw BulkApplyAbortedException::forColumns($total, $e);
                    }
                }

                // 권한 적용 루프 (첫 실패에서 즉시 중단 → 전체 롤백)
                if (! empty($selectedPermissions)) {
                    foreach ($boards as $index => $board) {
                        try {
                            $this->permissionService->updateBoardPermissions(
                                $board,
                                $this->convertPermissionsFormat($selectedPermissions, $board->slug),
                                array_keys($selectedPermissions)
                            );
                        } catch (BulkApplyAbortedException|PermissionEscalationException $e) {
                            // 상한 위반은 「일괄 적용 중단」 으로 감싸지 않는다 — 감싸면 거부가 200 응답의
                            // 롤백 안내로 바뀌어 권한 거부로 보이지 않는다. 트랜잭션은 그대로 되돌린다.
                            throw $e;
                        } catch (\Throwable $e) {
                            throw BulkApplyAbortedException::forBoard($board, $index, $total, $e);
                        }
                    }

                    // 권한만 적용한 경우에도 카운트 반영
                    if (empty($updateData)) {
                        $count = $total;
                    }
                }

                return $count;
            });
        } catch (BulkApplyAbortedException $e) {
            // 전체 롤백 완료 — 추적용 로그 + aborted 훅 발화 후 재throw
            Log::warning('게시판 환경설정 일괄 적용 중단 (전체 롤백)', [
                'failed_board' => $e->boardInfo(),
                'failed_at' => $e->failedAt,
                'total' => $e->total,
                'fields' => $fields,
                'error' => $e->getPrevious()?->getMessage(),
            ]);

            // 훅 인자는 큐 직렬화(HookArgumentSerializer)를 거치므로 Exception 객체는 전달 불가
            // (Model/Enum/Collection/스칼라/배열만 보존). 따라서 중단 정보를 배열로 전달한다.
            HookManager::doAction('sirsoft-board.settings.after_bulk_apply_aborted', $fields, $e->toLogContext());

            throw $e;
        }

        // 캐시 초기화 (boards:list 및 파생 태그 일괄 무효화) — 성공 후에만
        $this->clearAllBoardCaches();

        // After 훅 — 성공 후에만
        HookManager::doAction('sirsoft-board.settings.after_bulk_apply', $fields, $updatedCount);

        return $updatedCount;
    }

    /**
     * 직전 일괄 적용에서 범위 밖이라 건너뛴 게시판 (「전체」·「그룹」 대상, ③).
     *
     * @return array<int, array{id: int, slug: string, name: string, reason: string}> 건너뛴 게시판
     */
    public function lastBulkApplySkipped(): array
    {
        return $this->bulkApplySkipped;
    }

    /**
     * 일괄 적용 대상을 「수정 범위」로 거르고 그룹 대상을 게시판으로 풉니다 (③, 1.3.3).
     *
     * @param  bool  $applyAll  전체 대상 여부
     * @param  array<int, int>  $boardIds  직접 고른 게시판 ID
     * @param  array<int, int>  $groupIds  고른 그룹 ID (그룹 대상)
     * @return array{0: bool, 1: array<int, int>} [전체 그대로 적용 여부, 적용할 게시판 ID]
     *
     * @throws AccessDeniedHttpException 직접 고른 게시판 중 범위 밖이 있을 때
     * @throws BoardCopyInProgressException 직접 고른 게시판 중 글 포함 복사로 채워지는 중인 게시판이 있을 때
     */
    private function resolveBulkApplyTargets(bool $applyAll, array $boardIds, array $groupIds): array
    {
        $this->bulkApplySkipped = [];
        $byGroup = $groupIds !== [];

        $query = $this->boardRepository->query();
        if ($byGroup) {
            $query->whereIn('board_group_id', array_map('intval', $groupIds));
        } elseif (! $applyAll) {
            $query->whereIn('id', array_map('intval', $boardIds));
        }
        $candidates = $query->get(['id', 'slug', 'name', 'created_by', 'board_group_id']);

        $allowed = collect(PermissionHelper::filterByScope($candidates, 'sirsoft-board.boards.update'));
        $allowedIds = $allowed->pluck('id')->map(fn ($id) => (int) $id)->all();
        $denied = $candidates->reject(fn (Board $board) => in_array((int) $board->id, $allowedIds, true));

        if ($denied->isNotEmpty() && ! $applyAll && ! $byGroup) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        // 글 포함 복사로 채워지는 중인 복사본(S17) — 직접 골랐으면 409, 「전체」·「그룹」이면 그 게시판만 건너뛴다
        $copyingIds = app(BoardCopyService::class)->copyingTargetIds($allowedIds);
        if ($copyingIds !== [] && ! $applyAll && ! $byGroup) {
            throw new BoardCopyInProgressException;
        }
        $allowedIds = array_values(array_diff($allowedIds, $copyingIds));
        $denied = $candidates->reject(fn (Board $board) => in_array((int) $board->id, $allowedIds, true));

        $this->bulkApplySkipped = $denied->map(fn (Board $board) => [
            'id' => (int) $board->id,
            'slug' => (string) $board->slug,
            'name' => $board->getLocalizedName(),
            'reason' => in_array((int) $board->id, $copyingIds, true) ? 'copying' : 'scope',
        ])->values()->all();

        // 「전체」이고 건너뛴 게시판이 없으면 종전처럼 전체로 적용한다(새로 생긴 게시판까지 같은 결과)
        if ($applyAll && ! $byGroup && $denied->isEmpty()) {
            return [true, []];
        }

        return [false, $allowedIds];
    }

    /**
     * 여러 게시판의 관리자·스텝에 회원을 한꺼번에 더하거나 뺍니다 (환경설정 「관리자·스텝 일괄 지정」).
     *
     * 게시판마다 지금 명단(역할 `sirsoft-board.{slug}.{manager|step}` 의 회원)에 합집합·차집합을
     * 적용한 **새 전체 명단**을 게시판 폼 저장과 같은 `syncBoardRoleUsers()` 로 넘긴다 — 역할 멤버십과
     * 권한 상한 판정이 단건 저장과 같아진다. 정적 경로라 미들웨어의 범위 검사가 빠지므로 범위 밖
     * 게시판은 건너뛰고(skipped: scope), 관리자가 0명이 되는 게시판도 건너뛴다(skipped: last_manager —
     * 게시판 폼의 「관리자 최소 1명」 규칙과 같다). 「모든 게시판」(applyAll) 이면 액터가 그 게시판 역할을 줄 수
     * 없는 게시판(권한 부여 상한 위반)도 그 게시판만 건너뛴다(skipped: not_grantable) — 하나 때문에 요청 전체를
     * 403 으로 거절하지 않는다(7.1.0 실측 O-K3T-7, 결정 2026-10-08). 게시판 역할 행이 없는(데이터 손상) 게시판은
     * skipped: role_missing 으로 건너뛴다(결정 2026-10-09). 건너뛴 게시판의 명단은 그대로이므로 권한
     * 상승은 여전히 막힌다. 운영자가 직접 고른 게시판은 고른 대로 처리하거나 거절해야 하므로 종전처럼 403 이다.
     * 전체를 한 트랜잭션으로 묶어 그 밖의 실패는 모두 되돌린다. 바꿀 것이 없는 게시판(「제거」 인데 그 회원이 없거나
     * 「추가」 인데 이미 있는 게시판)은 unchanged_count 로 따로 센다 — 변경·제외·변화 없음의 합이 대상 게시판 수다
     * (7.1.0 실측 G1a 관측, 결정 2026-10-08).
     *
     * @param  bool  $applyAll  전체 게시판 대상 여부
     * @param  array<int, int>  $boardIds  대상 게시판 ID (applyAll=false 일 때)
     * @param  array<int, string>  $userUuids  더하거나 뺄 회원 UUID
     * @param  string  $memberType  'manager' | 'step'
     * @param  string  $mode  'add' | 'remove'
     * @return array{updated_count: int, skipped_count: int, unchanged_count: int, skipped: array<int, array{board_id: int, reason: string, board_name: string}>} 처리 결과
     *
     * @throws PermissionEscalationException 고른 게시판 중 액터가 부여할 수 없는 게시판 역할을 바꾸려 할 때 (전체 롤백)
     * @throws BoardCopyInProgressException 고른 게시판 중 글 포함 복사로 채워지는 중인 게시판이 있을 때
     */
    public function bulkUpdateBoardMembers(bool $applyAll, array $boardIds, array $userUuids, string $memberType, string $mode): array
    {
        HookManager::doAction('sirsoft-board.board.before_bulk_members', $applyAll, $boardIds, $userUuids, $memberType, $mode);

        $query = $this->boardRepository->query();
        if (! $applyAll) {
            $query->whereIn('id', array_map('intval', $boardIds));
        }
        $boards = $query->get();

        $skipped = [];
        $permitted = PermissionHelper::filterByScope($boards, 'sirsoft-board.boards.update');
        $permittedIds = array_map(static fn (Board $b): int => (int) $b->id, $permitted);
        foreach ($boards as $board) {
            if (! in_array((int) $board->id, $permittedIds, true)) {
                // 이름을 함께 싣는다 — 범위 밖 게시판은 화면의 게시판 선택지에 없어 번호만 보이게 된다
                $skipped[] = ['board_id' => (int) $board->id, 'reason' => 'scope', 'board_name' => $board->getLocalizedName()];
            }
        }

        // 글 포함 복사로 채워지는 중인 복사본(S17) — 직접 골랐으면 409, 「모든 게시판」이면 그 게시판만 건너뛴다
        $copyingIds = app(BoardCopyService::class)->copyingTargetIds($permittedIds);
        if ($copyingIds !== [] && ! $applyAll) {
            throw new BoardCopyInProgressException;
        }
        foreach ($permitted as $index => $board) {
            if (in_array((int) $board->id, $copyingIds, true)) {
                $skipped[] = ['board_id' => (int) $board->id, 'reason' => 'copying', 'board_name' => $board->getLocalizedName()];
                unset($permitted[$index]);
            }
        }

        $dataKey = $memberType === 'manager' ? 'board_manager_ids' : 'board_step_ids';
        $userUuids = array_values(array_unique($userUuids));

        $unchangedCount = 0;
        $updatedBoards = DB::transaction(function () use ($applyAll, $permitted, $memberType, $mode, $dataKey, $userUuids, &$skipped, &$unchangedCount) {
            $updated = [];
            foreach ($permitted as $board) {
                $role = $this->roleRepository->findByIdentifier("sirsoft-board.{$board->slug}.{$memberType}");

                // 역할 행이 없으면(데이터 손상) 명단을 바꿀 수 없다 — 「변경」 으로 세지 않고, 운영자가 서버 로그를 보지 않아도
                // 알 수 있게 제외 사유 role_missing 으로 결과에 싣는다(7.1.0 실측, 결정 2026-10-09)
                if (! $role) {
                    Log::warning('게시판 역할을 찾을 수 없어 일괄 지정에서 건너뜁니다.', [
                        'board_slug' => $board->slug,
                        'member_type' => $memberType,
                    ]);
                    $skipped[] = ['board_id' => (int) $board->id, 'reason' => 'role_missing', 'board_name' => $board->getLocalizedName()];

                    continue;
                }

                $current = $role->users()->pluck('users.uuid')->all();

                $next = $mode === 'add'
                    ? array_values(array_unique(array_merge($current, $userUuids)))
                    : array_values(array_diff($current, $userUuids));

                if ($memberType === 'manager' && $next === []) {
                    $skipped[] = ['board_id' => (int) $board->id, 'reason' => 'last_manager', 'board_name' => $board->getLocalizedName()];

                    continue;
                }

                if (array_diff($next, $current) === [] && array_diff($current, $next) === []) {
                    // 바꿀 것이 없다 — 「변화 없음」 으로 센다
                    $unchangedCount++;

                    continue;
                }

                if (! $applyAll) {
                    $this->syncBoardRoleUsers($board, [$dataKey => $next]);
                    $updated[] = $board;

                    continue;
                }

                // 「모든 게시판」 — 상한 판정은 명단을 바꾸기 전에 끝나지만, 저장점으로 감싸 그 게시판의 변경만 확실히 되돌린다
                try {
                    DB::transaction(fn () => $this->syncBoardRoleUsers($board, [$dataKey => $next]));
                    $updated[] = $board;
                } catch (PermissionEscalationException $e) {
                    $skipped[] = ['board_id' => (int) $board->id, 'reason' => 'not_grantable', 'board_name' => $board->getLocalizedName()];
                }
            }

            return $updated;
        });

        // 캐시 초기화 — 성공 후에만
        foreach ($updatedBoards as $board) {
            $this->clearBoardCaches($board->slug, $board->id);
        }

        $result = [
            'updated_count' => count($updatedBoards),
            'skipped_count' => count($skipped),
            'unchanged_count' => $unchangedCount,
            'skipped' => $skipped,
        ];

        HookManager::doAction('sirsoft-board.board.after_bulk_members', array_map(static fn (Board $b): int => (int) $b->id, $updatedBoards), $userUuids, $memberType, $mode, $result);

        return $result;
    }

    /**
     * 환경설정 권한 형식을 게시판 권한 업데이트 형식으로 변환합니다.
     *
     * 환경설정의 default_board_permissions 구조를 updateBoardPermissions()에 맞게 변환합니다.
     * 'key.name' → 'key_name' 형식의 프론트엔드 키로 변환합니다.
     * (Manager/Step 자동주입 없음 — 일괄적용 시 해당 게시판의 manager/step 역할을 건드리지 않음)
     *
     * @param  array<string, array<string>>  $defaultPermissions  환경설정 권한 기본값
     * @param  string  $slug  게시판 슬러그
     * @return array<string, array{roles: array<string>}> 변환된 권한 배열
     */
    private function convertPermissionsFormat(array $defaultPermissions, string $slug): array
    {
        $permissions = [];
        foreach ($defaultPermissions as $key => $roles) {
            $frontendKey = str_replace('.', '_', $key);
            $permissions[$frontendKey] = ['roles' => is_array($roles) ? $roles : []];
        }

        return $permissions;
    }

    /**
     * 게시판 첨부파일 디렉토리를 스토리지에서 일괄 삭제합니다.
     *
     * 첨부파일 저장 경로는 슬러그 기준입니다 (AttachmentService::upload):
     *  - 최종: {slug}/{Y/m/d}/{filename}
     *  - 임시: {slug}/temp/{tempKey}/{filename}
     * 따라서 StorageInterface::deleteDirectory('attachments', '{slug}') 로
     * 해당 게시판의 최종·임시 첨부 파일을 한 번에 삭제합니다.
     *
     * 디렉토리는 **행 disk 별로** 지운다. 디스크를 전환한 사이트에서는 한 게시판의 첨부가 여러
     * 디스크에 흩어져 있는데, 종전에는 주입 디스크 하나만 지워 옛 디스크의 파일이 게시판 삭제 뒤에도
     * 영구 잔류했다(형제 이커머스 `ProductImageService::deleteByProductId()` 는 이미 행 disk 별이다).
     * 주입 디스크는 행이 없어도 항상 지운다(행 disk 가 비어 있는 구 데이터 · 행 없이 남은 파일).
     * 스토리지 드라이버로 지우므로 그 아래 썸네일 파생본도 함께 지워진다.
     *
     * 행을 지우기 전에 불러야 한다 — 디스크 목록을 행에서 읽는다. 이 메서드는 지울 저장소 목록만 모으고, 실제 삭제는
     * 커밋 뒤 {@see deleteAttachmentFiles} 가 한다.
     *
     * @param  Board  $board  게시판
     * @return array<string, mixed> 디스크 이름 => 저장소
     */
    private function attachmentStoragesOf(Board $board): array
    {
        $slug = $board->slug;
        $storages = [$this->storage->getDisk() => $this->storage];

        try {
            foreach ($this->attachmentRepository->getDistinctDisksByBoard($board->id, $slug) as $disk) {
                $storage = $this->storageForRow($disk);
                $storages[$storage->getDisk()] ??= $storage;
            }
        } catch (\Exception $e) {
            Log::warning('게시판 첨부 디스크 목록 조회 실패 — 주입 디스크만 정리 (계속 진행)', [
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);
        }

        return $storages;
    }

    /**
     * 게시판 첨부 폴더를 저장소마다 지웁니다 (커밋 뒤 — 결함 ⑥).
     *
     * @param  Board  $board  게시판
     * @param  array<string, mixed>  $storages  디스크 이름 => 저장소 ({@see attachmentStoragesOf})
     * @return void 반환값 없음
     */
    private function deleteAttachmentFiles(Board $board, array $storages): void
    {
        $slug = $board->slug;

        foreach ($storages as $disk => $storage) {
            try {
                $storage->deleteDirectory('attachments', $slug);
            } catch (\Exception $e) {
                Log::warning('게시판 첨부파일 스토리지 삭제 실패 (계속 진행)', [
                    'slug' => $slug,
                    'disk' => $disk,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * permissions 배열에 게시판별 Manager/Step 역할을 추가합니다.
     *
     * @param  array  $permissions  권한 설정 배열
     * @param  string  $slug  게시판 slug
     * @return array Manager/Step이 추가된 권한 설정 배열
     */
    private function injectBoardRolesToPermissions(array $permissions, string $slug): array
    {
        $managerIdentifier = "sirsoft-board.{$slug}.manager";
        $stepIdentifier = "sirsoft-board.{$slug}.step";
        $stepExcludedKeys = ['admin.manage', 'manager'];

        // permissions가 비어있으면 모듈 환경설정 기본값을 기반으로 생성
        if (empty($permissions)) {
            $basicDefaults = g7_module_settings('sirsoft-board', 'basic_defaults', []);
            $configDefaults = $basicDefaults['default_board_permissions'] ?? [];

            // 모듈 설정이 없으면 config 파일의 권한 정의 키를 기반으로 fallback
            if (empty($configDefaults)) {
                $permissionDefinitions = config('sirsoft-board.board_permission_definitions', []);
                $configDefaults = array_fill_keys(array_keys($permissionDefinitions), []);
            }

            foreach ($configDefaults as $key => $roles) {
                $defaultRoles = is_array($roles) ? $roles : [];

                // Manager 역할 추가 (모든 권한)
                $defaultRoles[] = $managerIdentifier;

                // Step 역할 추가 (admin.manage, manager 제외)
                if (! in_array($key, $stepExcludedKeys)) {
                    $defaultRoles[] = $stepIdentifier;
                }

                $frontendKey = str_replace('.', '_', $key);
                $permissions[$frontendKey] = ['roles' => $defaultRoles];
            }

            return $permissions;
        }

        // 프론트엔드에서 보낸 permissions에 Manager/Step 주입
        foreach ($permissions as $key => $permData) {
            if (! isset($permData['roles']) || ! is_array($permData['roles'])) {
                continue;
            }

            $roles = $permData['roles'];

            // 이미 포함되어 있으면 중복 추가하지 않음
            if (in_array($managerIdentifier, $roles)) {
                continue;
            }

            // Manager 역할 추가 (모든 권한)
            $roles[] = $managerIdentifier;

            // Step 역할 추가 (admin.manage, manager 제외)
            $permKeyDot = str_replace('_', '.', $key);
            if (! in_array($permKeyDot, $stepExcludedKeys)) {
                $roles[] = $stepIdentifier;
            }

            $permissions[$key]['roles'] = $roles;
        }

        return $permissions;
    }
}
