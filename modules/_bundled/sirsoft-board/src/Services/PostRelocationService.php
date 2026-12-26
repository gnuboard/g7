<?php

namespace Modules\Sirsoft\Board\Services;

use App\Contracts\Extension\StorageInterface;
use App\Enums\PermissionType;
use App\Extension\Helpers\StorageTransaction;
use App\Extension\HookManager;
use App\Support\ContentMedia\ContentMediaCloner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Sirsoft\Board\DisplayName\BoardDisplayNames;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Enums\RelocationAction;
use Modules\Sirsoft\Board\Enums\SecretMode;
use Modules\Sirsoft\Board\Exceptions\BoardNotFoundException;
use Modules\Sirsoft\Board\Exceptions\PostRelocationFileException;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\PostRelocation;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\CommentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostLinkRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRelocationRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostScrapRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\ReactionRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\ReportRepositoryInterface;
use Modules\Sirsoft\Board\Services\Concerns\ResolvesRowStorage;
use Modules\Sirsoft\Board\Support\BoardPermissionCacheKeys;
use Modules\Sirsoft\Board\Support\BoardScreenUrl;
use Modules\Sirsoft\Board\Support\PostMediaAddressRewriter;
use Modules\Sirsoft\Board\Support\PostRelocationBundle;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 게시글 이동·복사 서비스
 *
 * 원글 하나와 그 답변글 전부를 한 묶음으로 다룬다. 묶음마다 트랜잭션 하나이고, 한 묶음이 실패하면 그 묶음만 되돌린 뒤
 * 건너뛴 글로 알린다(기존 일괄 처리와 같은 계약).
 *
 * 첨부와 본문 이미지의 저장 경로·내려받기 주소에는 게시판 슬러그가 들어 있고, 게시판을 지우면 그 폴더를 통째로 지운다.
 * 그래서 이동은 `board_id` 만 바꾸지 않고 파일을 대상 게시판 폴더로 옮기고 본문 속 주소도 고친다. 복사는 파일까지 새로
 * 만들어 복사본의 첨부를 지워도 원본이 남는다.
 *
 * 글에 딸린 테이블을 새로 만들면 {@see self::moveBundle()} 과 {@see self::copyBundle()} 에도 넣는다.
 *
 * @since 1.3.3
 */
class PostRelocationService
{
    use ChecksBoardPermission, ResolvesRowStorage;

    /** 관리자 화면에서 부른 처리 — 원·대상 게시판 모두 admin.manage 가 있어야 한다 */
    public const CONTEXT_ADMIN = 'admin';

    /** 사용자 화면에서 부른 처리 — 원·대상 게시판 모두 admin.manage 또는 manager 가 있어야 한다 */
    public const CONTEXT_USER = 'user';

    /** 첨부 저장 카테고리 */
    private const CATEGORY = 'attachments';

    /**
     * @param  PostRepositoryInterface  $posts  게시글 저장소
     * @param  CommentRepositoryInterface  $comments  댓글 저장소
     * @param  AttachmentRepositoryInterface  $attachments  첨부 저장소
     * @param  ReactionRepositoryInterface  $reactions  반응 저장소
     * @param  PostScrapRepositoryInterface  $scraps  스크랩 저장소
     * @param  ReportRepositoryInterface  $reports  신고 저장소
     * @param  PostLinkRepositoryInterface  $links  글 링크 저장소
     * @param  PostRelocationRepositoryInterface  $relocations  이동·복사 기록 저장소
     * @param  BoardRepositoryInterface  $boards  게시판 저장소
     * @param  PostService  $postService  게시글 서비스 (목록·통계 캐시 비우기)
     * @param  BoardDisplayNames  $displayNames  표시 이름
     * @param  StorageInterface  $storage  비공개 첨부 저장소
     */
    public function __construct(
        private PostRepositoryInterface $posts,
        private CommentRepositoryInterface $comments,
        private AttachmentRepositoryInterface $attachments,
        private ReactionRepositoryInterface $reactions,
        private PostScrapRepositoryInterface $scraps,
        private ReportRepositoryInterface $reports,
        private PostLinkRepositoryInterface $links,
        private PostRelocationRepositoryInterface $relocations,
        private BoardRepositoryInterface $boards,
        private PostService $postService,
        private BoardDisplayNames $displayNames,
        private StorageInterface $storage,
    ) {}

    // ==========================================
    // 대상 게시판과 권한
    // ==========================================

    /**
     * 옮기거나 복사할 대상으로 고를 수 있는 게시판을 반환합니다.
     *
     * 호출자가 관리 권한을 가진 활성 게시판만 싣는다 — 권한 없는 게시판은 이름도 내보내지 않는다. 원 게시판은 뺀다.
     *
     * @param  string  $slug  원 게시판 슬러그
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return array<int, array{id: int, slug: string, name: string, categories: array<int, string>, secret_mode: string|null}> 게시판 목록
     *
     * @throws BoardNotFoundException 원 게시판이 없을 때
     * @throws AccessDeniedHttpException 원 게시판의 관리 권한이 없을 때
     */
    public function targetsFor(string $slug, string $context): array
    {
        $source = $this->sourceBoard($slug, $context);
        $boards = $this->boards->getActiveBoards();

        // 게시판마다 범위 판정용 게시판을 다시 읽지 않도록 요청 단위 자리에 미리 담는다
        $cached = request()->attributes->get(BoardPermissionCacheKeys::BOARD_MODEL, []);
        request()->attributes->set(BoardPermissionCacheKeys::BOARD_MODEL, $cached + $boards->keyBy('slug')->all());

        return $boards
            ->filter(fn (Board $board) => (int) $board->id !== (int) $source->id && $this->canManage((string) $board->slug, $context))
            ->sortBy([['display_order', 'asc'], ['id', 'asc']])
            ->map(fn (Board $board) => [
                'id' => (int) $board->id,
                'slug' => (string) $board->slug,
                'name' => $board->getLocalizedName(),
                'categories' => $this->categoriesOf($board),
                'secret_mode' => $board->secret_mode?->value,
            ])
            ->values()
            ->all();
    }

    /**
     * 원 게시판을 찾고 관리 권한을 확인합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return Board 게시판
     *
     * @throws BoardNotFoundException 게시판이 없을 때
     * @throws AccessDeniedHttpException 관리 권한이 없을 때
     */
    private function sourceBoard(string $slug, string $context): Board
    {
        $board = $this->boards->findBySlug($slug);
        if ($board === null) {
            throw new BoardNotFoundException($slug);
        }
        if (! $this->canManage($slug, $context)) {
            throw new AccessDeniedHttpException(__('auth.scope_denied'));
        }

        return $board;
    }

    /**
     * 대상 게시판들을 찾고 관리 권한을 확인합니다.
     *
     * 하나라도 권한이 없으면 전부 거절한다. 없거나 꺼진 게시판도 같은 거절이다 — 다르게 답하면 게시판 번호의 유무를 알려 주게 된다.
     *
     * @param  array<int, int>  $boardIds  대상 게시판 ID 목록
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return array<int, Board> 게시판 목록 (요청 순서)
     *
     * @throws AccessDeniedHttpException 권한이 없는 게시판이 섞여 있을 때
     */
    private function targetBoards(array $boardIds, string $context): array
    {
        return array_map(function (int $id) use ($context): Board {
            $board = $this->boards->find($id);
            if ($board === null || ! $board->is_active || ! $this->canManage((string) $board->slug, $context)) {
                throw new AccessDeniedHttpException(__('auth.scope_denied'));
            }

            return $board;
        }, array_values($boardIds));
    }

    /**
     * 게시판 관리 권한이 있는지 확인합니다 (보유와 범위).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return bool 권한이 있으면 true
     */
    private function canManage(string $slug, string $context): bool
    {
        return $context === self::CONTEXT_ADMIN
            ? Auth::check() && $this->checkBoardPermission($slug, 'admin.manage')
            : $this->hasBoardManagePermission($slug);
    }

    // ==========================================
    // 사전 점검
    // ==========================================

    /**
     * 옮기거나 복사하면 어떻게 되는지 미리 계산합니다 (아무것도 바꾸지 않는다).
     *
     * @param  string  $slug  원 게시판 슬러그
     * @param  RelocationAction  $action  처리 종류
     * @param  array<int, int>  $ids  고른 글 ID 목록
     * @param  array<int, int>  $targetBoardIds  대상 게시판 ID 목록
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return array<int, array<string, mixed>> 대상 게시판별 결과
     *
     * @throws BoardNotFoundException 원 게시판이 없을 때
     * @throws AccessDeniedHttpException 원·대상 게시판의 관리 권한이 없을 때
     */
    public function preflight(string $slug, RelocationAction $action, array $ids, array $targetBoardIds, string $context): array
    {
        $source = $this->sourceBoard($slug, $context);
        $targets = $this->targetBoards($targetBoardIds, $context);
        $selection = $this->selection($source, $ids);
        $linkedIds = null;

        return array_map(function (Board $target) use ($source, $action, $selection, &$linkedIds): array {
            $skipped = $selection['skipped'];
            $bundles = [];
            foreach ($selection['roots'] as $rootId => $selectedIds) {
                $bundle = $selection['bundles'][$rootId]->forAction($action);
                $reason = $this->skipReason($selection['bundles'][$rootId], $action, $source, $target);
                if ($reason !== null) {
                    array_push($skipped, ...$this->skippedEntries($selectedIds, $reason, $selection['posts']));

                    continue;
                }
                $bundles[] = $bundle;
            }

            $linkedIds ??= $this->postIdsWithLinks($selection['bundles']);
            $posts = collect($bundles)->flatMap(fn (PostRelocationBundle $bundle) => $bundle->posts);
            $categories = $this->categoriesOf($target);
            $missing = $posts->pluck('category')->filter(fn ($category) => is_string($category) && $category !== '' && ! in_array($category, $categories, true));

            return [
                'board' => $this->boardSummary($target),
                'processable_count' => count($bundles),
                'bundle' => [
                    'replies' => $posts->count() - count($bundles),
                    'comments' => array_sum(array_map(fn (PostRelocationBundle $bundle) => $bundle->comments->count(), $bundles)),
                    'attachments' => array_sum(array_map(fn (PostRelocationBundle $bundle) => $bundle->attachments->count(), $bundles)),
                ],
                'skipped' => $this->inRequestOrder($skipped, $selection['order']),
                'warnings' => $this->warnings($bundles, $source, $target, $action, $linkedIds, $missing->count()),
                'missing_categories' => $missing->unique()->values()->all(),
                'target_categories' => $categories,
            ];
        }, $targets);
    }

    /**
     * 고른 글을 원글 묶음으로 정리합니다.
     *
     * 원글과 그 답변글을 함께 고르면 답변글은 원글 묶음에 들어간다. 원글 없이 고른 답변글과 이 게시판에 없는 글은 건너뛴다.
     *
     * @param  Board  $source  원 게시판
     * @param  array<int, int>  $ids  고른 글 ID 목록
     * @return array{roots: array<int, array<int, int>>, skipped: array<int, array<string, mixed>>, posts: Collection<int, Post>, bundles: array<int, PostRelocationBundle>, order: array<int, int>} 원글 ID => 함께 고른 글 ID 목록, 건너뛴 글, 고른 글, 원글별 묶음, 요청 순서
     */
    private function selection(Board $source, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $selected = $this->posts->getWithTrashedByIds((int) $source->id, $ids)->keyBy('id');
        $rootIds = $selected->filter(fn (Post $post) => $post->parent_id === null)->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();

        $bundles = $this->loadBundles($source, $rootIds);
        $roots = array_fill_keys($rootIds, []);
        $rootOf = [];
        foreach ($bundles as $rootId => $bundle) {
            foreach ($bundle->postIds() as $postId) {
                $rootOf[$postId] = $rootId;
            }
        }

        $skipped = [];
        foreach ($ids as $id) {
            if (! $selected->has($id)) {
                $skipped[] = $this->skippedEntry($id, 'not_found', null);
            } elseif (! isset($rootOf[$id])) {
                $skipped[] = $this->skippedEntry($id, 'reply_only', $selected->get($id));
            } else {
                $roots[$rootOf[$id]][] = $id;
            }
        }

        return ['roots' => $roots, 'skipped' => $skipped, 'posts' => $selected, 'bundles' => $bundles, 'order' => $ids];
    }

    /**
     * 원글들의 묶음을 읽습니다 (원글 수와 무관하게 쿼리 수가 같다).
     *
     * @param  Board  $source  원 게시판
     * @param  array<int, int>  $rootIds  원글 ID 목록
     * @param  bool  $lock  글 행을 잠글지 여부 (트랜잭션 안에서만)
     * @return array<int, PostRelocationBundle> 원글 ID => 묶음
     */
    private function loadBundles(Board $source, array $rootIds, bool $lock = false): array
    {
        // 잠글 때는 원글부터 잠그며 내려간다 — 그 사이 등록 중이던 답변글·댓글을 기다렸다가 함께 읽는다
        $postIds = $this->posts->collectWithRepliesIds((int) $source->id, $rootIds, $lock);
        $posts = $this->posts->getWithTrashedByIds((int) $source->id, $postIds, $lock)->keyBy('id');
        $comments = $this->comments->getWithTrashedByPostIds($postIds)->toBase()->groupBy('post_id');
        $attachments = $this->attachments->getFullWithTrashedByPostIds($postIds)->toBase()->groupBy('post_id');

        $groups = [];
        foreach ($posts as $id => $post) {
            $root = $post;
            $guard = [];
            while ($root->parent_id !== null && ! in_array((int) $root->id, $rootIds, true) && ! isset($guard[$root->id]) && $posts->has($root->parent_id)) {
                $guard[$root->id] = true;
                $root = $posts->get($root->parent_id);
            }
            $groups[(int) $root->id][] = $post;
        }

        $bundles = [];
        foreach ($rootIds as $rootId) {
            if (! $posts->has($rootId)) {
                continue;
            }
            $members = collect($groups[$rootId] ?? [])->sortBy('id')->values();
            $bundles[$rootId] = new PostRelocationBundle(
                $posts->get($rootId),
                $members,
                $members->flatMap(fn (Post $post) => $comments->get($post->id, collect()))->sortBy('id')->values(),
                $members->flatMap(fn (Post $post) => $attachments->get($post->id, collect()))->sortBy('id')->values(),
            );
        }

        return $bundles;
    }

    /**
     * 이 묶음을 건너뛸 사유를 판정합니다.
     *
     * @param  PostRelocationBundle  $bundle  묶음 (삭제된 것 포함)
     * @param  RelocationAction  $action  처리 종류
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @return array{code: string, label: string|null}|null 사유 (처리할 수 있으면 null)
     */
    private function skipReason(PostRelocationBundle $bundle, RelocationAction $action, Board $source, Board $target): ?array
    {
        if ($action === RelocationAction::Copy && PostRelocationBundle::isDeleted($bundle->root)) {
            return ['code' => 'deleted', 'label' => null];
        }

        if ($target->secret_mode === SecretMode::Disabled
            && $bundle->forAction($action)->posts->contains(fn (Post $post) => (bool) $post->is_secret)) {
            return ['code' => 'secret_not_allowed', 'label' => null];
        }

        $blocked = HookManager::applyFilters('sirsoft-board.post.filter_relocate_block_reason', null, $bundle->root, $action->value, $source, $target);
        if (is_array($blocked) && is_string($blocked['code'] ?? null)) {
            return ['code' => 'blocked', 'label' => is_string($blocked['label'] ?? null) ? $blocked['label'] : null];
        }

        return null;
    }

    /**
     * 대상 게시판 설정과 맞지 않는 점을 셉니다 (알리기만 하고 그대로 처리한다).
     *
     * @param  array<int, PostRelocationBundle>  $bundles  처리할 묶음
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @param  RelocationAction  $action  처리 종류
     * @param  array<int, true>  $linkedIds  링크가 달린 글 ID
     * @param  int  $missingCategories  대상 게시판에 없는 분류를 쓰는 글 수
     * @return array<int, array{code: string, label: string, count: int}> 경고 목록 (해당하는 글이 있는 것만)
     */
    private function warnings(array $bundles, Board $source, Board $target, RelocationAction $action, array $linkedIds, int $missingCategories): array
    {
        $counts = array_fill_keys([
            'attachment_count_exceeded', 'attachment_size_exceeded', 'attachment_extension_not_allowed', 'file_upload_disabled',
            'comments_disabled', 'replies_disabled', 'reply_depth_exceeded', 'links_disabled', 'title_length', 'content_length',
            'secret_forced', 'category_missing', 'fields_unavailable', 'reactions_disabled', 'scraps_disabled', 'reports_disabled',
        ], 0);
        $counts['category_missing'] = $missingCategories;

        $defaults = (array) g7_module_settings('sirsoft-board', 'basic_defaults', []);
        $limit = fn (string $key, int $fallback): int => (int) ($target->{$key} ?? $defaults[$key] ?? $fallback);
        $maxBytes = $limit('max_file_size', 10) * 1024 * 1024;
        $extensions = array_map(fn ($extension) => strtolower(ltrim((string) $extension, '.')), (array) ($target->allowed_extensions ?: ($defaults['allowed_extensions'] ?? [])));
        $shared = app(PostFields::class)->sharedDefinitions($source, $target);
        $allIds = array_merge([], ...array_map(fn (PostRelocationBundle $bundle) => $bundle->postIds(), $bundles));
        $unsharedIds = array_flip(app(PostFields::class)->postsWithUnsharedValues($allIds, $source, $target));

        foreach ($bundles as $bundle) {
            $commented = array_flip($bundle->comments->pluck('post_id')->all());
            $files = $bundle->attachments->groupBy('post_id');
            if (! $target->use_reply && $bundle->posts->count() > 1) {
                $counts['replies_disabled']++;
            }

            foreach ($bundle->posts as $post) {
                $id = (int) $post->id;
                /** @var Collection<int, Attachment> $own */
                $own = $files->get($id, collect());
                $general = $own->reject(fn (Attachment $file) => $file->trashed() || in_array($file->collection, Attachment::RESERVED_COLLECTIONS, true));
                if ($general->isNotEmpty()) {
                    if (! $target->use_file_upload) {
                        $counts['file_upload_disabled']++;
                    } else {
                        $counts['attachment_count_exceeded'] += (int) ($general->count() > $limit('max_file_count', 5));
                        $counts['attachment_size_exceeded'] += (int) $general->contains(fn (Attachment $file) => (int) $file->size > $maxBytes);
                        $counts['attachment_extension_not_allowed'] += (int) ($extensions !== [] && $general->contains(
                            fn (Attachment $file) => ! in_array(strtolower(pathinfo((string) $file->original_filename, PATHINFO_EXTENSION)), $extensions, true)
                        ));
                    }
                }

                $titleLength = mb_strlen((string) $post->title);
                $contentLength = mb_strlen((string) $post->content);
                $counts['comments_disabled'] += (int) (! $target->use_comment && isset($commented[$id]));
                $counts['reply_depth_exceeded'] += (int) ($target->use_reply && (int) $post->depth > $limit('max_reply_depth', 5));
                $counts['links_disabled'] += (int) (! $target->use_link && isset($linkedIds[$id]));
                $counts['title_length'] += (int) ($titleLength < $limit('min_title_length', 2) || $titleLength > $limit('max_title_length', 200));
                $counts['content_length'] += (int) ($contentLength < $limit('min_content_length', 10) || $contentLength > $limit('max_content_length', 10000));
                $counts['secret_forced'] += (int) ($target->secret_mode === SecretMode::Always && ! $post->is_secret);
                $counts['fields_unavailable'] += (int) (isset($unsharedIds[$id]) || $own->contains(
                    fn (Attachment $file) => $file->collection === Attachment::COLLECTION_POST_FIELD && ! isset($shared[$file->field_key])
                ));
                // 복사본은 반응·스크랩·신고가 0 에서 시작하므로 이동에서만 알린다
                if ($action === RelocationAction::Move) {
                    $counts['reactions_disabled'] += (int) (! $target->use_reaction && array_sum((array) $post->reaction_counts) > 0);
                    $counts['scraps_disabled'] += (int) (! $target->use_scrap && (int) $post->scrap_count > 0);
                }
            }

            if ($action === RelocationAction::Move && ! $target->use_report) {
                $counts['reports_disabled'] += $this->reports->countTargets('post', $bundle->postIds());
            }
        }

        $warnings = [];
        foreach (array_filter($counts) as $code => $count) {
            $warnings[] = [
                'code' => $code,
                'label' => __("sirsoft-board::messages.posts_relocate.warnings.{$code}", [
                    'max' => $code === 'attachment_count_exceeded' ? $limit('max_file_count', 5) : $limit('max_file_size', 10),
                ]),
                'count' => $count,
            ];
        }

        return $warnings;
    }

    /**
     * 링크가 달린 글을 찾습니다.
     *
     * @param  array<int, PostRelocationBundle>  $bundles  묶음 목록
     * @return array<int, true> 글 ID => true
     */
    private function postIdsWithLinks(array $bundles): array
    {
        $ids = array_merge([], ...array_map(fn (PostRelocationBundle $bundle) => $bundle->postIds(), array_values($bundles)));

        return array_fill_keys($this->links->postIdsHavingLinks($ids), true);
    }

    // ==========================================
    // 실행
    // ==========================================

    /**
     * 글을 다른 게시판으로 옮깁니다.
     *
     * @param  string  $slug  원 게시판 슬러그
     * @param  array<int, int>  $ids  고른 글 ID 목록
     * @param  array{board_id: int, missing_category?: string|null}  $target  대상 게시판과 없는 분류의 처리
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return array<int, array<string, mixed>> 대상 게시판별 결과 (한 건)
     *
     * @throws BoardNotFoundException 원 게시판이 없을 때
     * @throws AccessDeniedHttpException 원·대상 게시판의 관리 권한이 없을 때
     * @throws ValidationException 분류가 대상 게시판에 없을 때
     */
    public function move(string $slug, array $ids, array $target, string $context): array
    {
        return $this->run($slug, RelocationAction::Move, $ids, [$target], $context);
    }

    /**
     * 글을 다른 게시판들에 복사합니다.
     *
     * 같은 게시판으로의 복사를 막는 것은 요청 검증이 맡는다 — 게시판 복사처럼 서버 안에서 부르는 쪽은 이 메서드를 그대로 쓴다.
     *
     * @param  string  $slug  원 게시판 슬러그
     * @param  array<int, int>  $ids  고른 글 ID 목록
     * @param  array<int, array{board_id: int, missing_category?: string|null}>  $targets  대상 게시판들과 없는 분류의 처리
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return array<int, array<string, mixed>> 대상 게시판별 결과
     *
     * @throws BoardNotFoundException 원 게시판이 없을 때
     * @throws AccessDeniedHttpException 원·대상 게시판의 관리 권한이 없을 때
     * @throws ValidationException 분류가 대상 게시판에 없을 때
     */
    public function copy(string $slug, array $ids, array $targets, string $context): array
    {
        return $this->run($slug, RelocationAction::Copy, $ids, $targets, $context);
    }

    /**
     * 권한과 입력을 확인하고 대상 게시판마다 묶음을 처리합니다.
     *
     * @param  string  $slug  원 게시판 슬러그
     * @param  RelocationAction  $action  처리 종류
     * @param  array<int, int>  $ids  고른 글 ID 목록
     * @param  array<int, array{board_id: int, missing_category?: string|null}>  $targets  대상 게시판 목록
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return array<int, array<string, mixed>> 대상 게시판별 결과
     */
    private function run(string $slug, RelocationAction $action, array $ids, array $targets, string $context): array
    {
        $source = $this->sourceBoard($slug, $context);
        $targets = array_values($targets);
        $boards = $this->targetBoards(array_map(fn (array $target) => (int) $target['board_id'], $targets), $context);
        foreach ($boards as $index => $board) {
            $category = $targets[$index]['missing_category'] ?? null;
            if ($category !== null && ! in_array($category, $this->categoriesOf($board), true)) {
                throw ValidationException::withMessages([
                    "targets.{$index}.missing_category" => __('sirsoft-board::validation.post.relocate.missing_category.not_in_board'),
                ]);
            }
        }

        // 요청마다 한 번, 아무 글도 건드리기 전에 — 본인인증 정책이 여기서 428 로 끝낸다
        HookManager::doAction('sirsoft-board.post.before_relocate', $slug, $action->value, $ids, array_map(fn (Board $board) => (int) $board->id, $boards));

        $results = [];
        foreach ($boards as $index => $board) {
            $results[] = $this->relocateTo($source, $board, $action, $ids, $targets[$index]['missing_category'] ?? null);
        }

        HookManager::doActionIsolated('sirsoft-board.post.after_relocate', [$slug, $action->value, $results]);

        return $results;
    }

    /**
     * 대상 게시판 하나에 고른 묶음을 처리합니다.
     *
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @param  RelocationAction  $action  처리 종류
     * @param  array<int, int>  $ids  고른 글 ID 목록
     * @param  string|null  $missingCategory  대상 게시판에 없는 분류 대신 쓸 분류 (null 이면 분류 없음)
     * @return array{board: array<string, mixed>, affected_count: int, affected_ids: array<int, int>, bundled_ids: array<int, int>, skipped: array<int, array<string, mixed>>} 결과
     */
    private function relocateTo(Board $source, Board $target, RelocationAction $action, array $ids, ?string $missingCategory): array
    {
        $selection = $this->selection($source, $ids);
        $skipped = $selection['skipped'];
        $affected = [];
        $bundled = [];

        foreach ($selection['roots'] as $rootId => $selectedIds) {
            $reason = null;
            try {
                $reason = $this->skipReason($selection['bundles'][$rootId], $action, $source, $target)
                    ?? $this->relocateBundle($source, $target, $action, $rootId, $missingCategory);
            } catch (\Throwable $e) {
                // 한 묶음의 실패가 나머지를 막지 않는다 — 그 묶음만 되돌아가고 사유로 알린다
                Log::error('게시글 이동·복사 실패 — 이 묶음만 되돌림', [
                    'action' => $action->value,
                    'post_id' => $rootId,
                    'from_board' => $source->slug,
                    'to_board' => $target->slug,
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                ]);
                $reason = ['code' => 'error', 'label' => null];
            }

            if ($reason !== null) {
                array_push($skipped, ...$this->skippedEntries($selectedIds, $reason, $selection['posts']));

                continue;
            }
            $affected[] = $rootId;
            array_push($bundled, ...array_values(array_diff($selectedIds, [$rootId])));
        }

        return [
            'board' => $this->boardSummary($target),
            'affected_count' => count($affected),
            'affected_ids' => $affected,
            // 원글과 함께 골라 원글 묶음에 들어간 답변글 — 처리한 글 + 이 글 + 건너뛴 글 = 고른 글
            'bundled_ids' => $bundled,
            'skipped' => $this->inRequestOrder($skipped, $selection['order']),
        ];
    }

    /**
     * 원글 묶음 하나를 트랜잭션 하나로 처리하고 후속 훅을 발화합니다.
     *
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @param  RelocationAction  $action  처리 종류
     * @param  int  $rootId  원글 ID
     * @param  string|null  $missingCategory  없는 분류 대신 쓸 분류
     * @return array{code: string, label: string|null}|null 건너뛴 사유 (그 사이 사라진 글이면 not_found)
     */
    private function relocateBundle(Board $source, Board $target, RelocationAction $action, int $rootId, ?string $missingCategory): ?array
    {
        $after = DB::transaction(function () use ($source, $target, $action, $rootId, $missingCategory): ?\Closure {
            // 고른 뒤 다른 관리자가 먼저 옮겼을 수 있다 — 잠근 채 다시 읽는다
            $bundle = $this->loadBundles($source, [$rootId], lock: true)[$rootId] ?? null;
            if ($bundle === null) {
                return null;
            }

            return $action === RelocationAction::Move
                ? $this->moveBundle($bundle, $source, $target, $missingCategory)
                : $this->copyBundle($bundle->forAction($action), $source, $target, $missingCategory);
        });

        if ($after === null) {
            return ['code' => 'not_found', 'label' => null];
        }
        $after();

        return null;
    }

    /**
     * 묶음을 대상 게시판으로 옮깁니다 (트랜잭션 안).
     *
     * @param  PostRelocationBundle  $bundle  묶음 (삭제된 것 포함)
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @param  string|null  $missingCategory  없는 분류 대신 쓸 분류
     * @return \Closure 커밋 뒤 부를 후속 처리
     */
    private function moveBundle(PostRelocationBundle $bundle, Board $source, Board $target, ?string $missingCategory): \Closure
    {
        $postIds = $bundle->postIds();
        $commentIds = $bundle->commentIds();
        $targetId = (int) $target->id;

        $this->moveFiles($bundle, $source, $target);
        app(PostFields::class)->moveValues($postIds, $source, $target);

        $this->posts->moveToBoard($postIds, $targetId);
        $this->comments->moveToBoardByPostIds($postIds, $targetId);
        $this->reactions->moveTargetsToBoard('post', $postIds, $targetId);
        $this->reactions->moveTargetsToBoard('comment', $commentIds, $targetId);
        $this->scraps->moveToBoardByPostIds($postIds, $targetId);
        $this->reports->moveTargetsToBoard('post', $postIds, $targetId);
        $this->reports->moveTargetsToBoard('comment', $commentIds, $targetId);
        $this->links->moveToBoardByPostIds($postIds, $targetId);

        $hashes = $bundle->attachments->mapWithKeys(fn (Attachment $file) => [(string) $file->hash => (string) $file->hash])->all();
        foreach ($bundle->posts as $post) {
            $post->board_id = $targetId;
            $post->syncOriginalAttribute('board_id');
            $post->setRelation('board', $target);
            $this->posts->saveWithoutTouching($post, $this->adjustedAttributes($post, $target, $missingCategory) + [
                'content' => PostMediaAddressRewriter::rewrite($post->content, (string) $source->slug, (string) $target->slug, $hashes),
            ]);
        }
        $this->rewriteComments($bundle->comments, $source, $target, $hashes);

        $this->record(RelocationAction::Move, array_fill_keys($postIds, null), $source, $target);

        $context = [
            'post_ids' => $postIds,
            'comment_ids' => $commentIds,
            'source_board_id' => (int) $source->id,
            'target_board_id' => $targetId,
        ];
        HookManager::doAction('sirsoft-board.post.before_move_commit', $bundle->root, $source, $target, $context);

        return function () use ($bundle, $source, $target, $context): void {
            $this->postService->invalidatePostCaches((string) $source->slug);
            $this->postService->invalidatePostCaches((string) $target->slug);
            // 이미 커밋됐다 — 구독자 하나의 실패를 「건너뜀」으로 알리면 다시 시도하게 되므로 구독자마다 격리한다
            HookManager::doActionIsolated('sirsoft-board.post.after_move', [$bundle->root, (string) $source->slug, (string) $target->slug, $context]);
        };
    }

    /**
     * 묶음의 첨부·본문 미디어·항목 파일을 대상 게시판 폴더로 옮깁니다 (행의 디스크는 그대로).
     *
     * @param  PostRelocationBundle  $bundle  묶음
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @return void 반환값 없음
     *
     * @throws \RuntimeException 파일을 옮기지 못했을 때
     */
    private function moveFiles(PostRelocationBundle $bundle, Board $source, Board $target): void
    {
        $types = fn (Board $board): array => array_map(fn ($type) => $type instanceof \BackedEnum ? $type->value : (string) $type, app(PostFields::class)->definitionTypes($board));
        $sourceTypes = $types($source);
        $targetTypes = $types($target);

        foreach ($bundle->attachments as $file) {
            $path = (string) $file->path;
            $newPath = $this->pathIn((string) $target->slug, $path);
            $storage = $this->storageForRow($file->disk);

            if ($newPath !== $path) {
                if ($storage->exists(self::CATEGORY, $path)) {
                    if (! StorageTransaction::move($storage, self::CATEGORY, $path, $newPath)) {
                        throw new PostRelocationFileException((int) $file->id, 'move');
                    }
                } else {
                    $this->assertDiskAvailable($file, 'move');
                    // 파일이 이미 없는 옛 행 — 글까지 못 옮기게 막지 않는다. 경로만 새 게시판 쪽으로 맞춘다
                    Log::warning('게시글 이동: 첨부 파일이 저장소에 없음 — 행만 옮김', ['attachment_id' => $file->id, 'disk' => $file->disk]);
                }
            }

            $this->attachments->relocate((int) $file->id, (int) $target->id, $newPath, $this->fieldKeyColumns($file, $sourceTypes, $targetTypes));
        }
    }

    /**
     * 항목 파일이 대상 게시판에서 가질 항목 키를 정합니다.
     *
     * 대상 게시판에 같은 키·같은 유형의 항목이 없으면 키를 떼고 유형과 함께 `meta.detached_field` 에 적어 둔다 — 항목이 아예
     * 없는 게시판에서는 유형을 알 길이 없어, 적어 두지 않으면 되돌아왔을 때 같은 항목인지 판정하지 못한다.
     * 같은 키·같은 유형의 항목이 있는 게시판으로 다시 옮기면 도로 붙인다.
     *
     * @param  Attachment  $file  첨부
     * @param  array<string, string>  $sourceTypes  원 게시판의 항목 키 => 유형
     * @param  array<string, string>  $targetTypes  대상 게시판의 항목 키 => 유형
     * @return array<string, mixed> 함께 바꿀 컬럼 (바꿀 것이 없으면 빈 배열)
     */
    private function fieldKeyColumns(Attachment $file, array $sourceTypes, array $targetTypes): array
    {
        if ($file->collection !== Attachment::COLLECTION_POST_FIELD) {
            return [];
        }

        $meta = is_array($file->meta) ? $file->meta : [];
        $detached = $meta['detached_field'] ?? null;
        $key = $file->field_key ?? ($detached['key'] ?? null);
        $type = $file->field_key !== null ? ($sourceTypes[$file->field_key] ?? null) : ($detached['type'] ?? null);
        if ($key === null) {
            return [];
        }

        $matches = $type !== null && ($targetTypes[$key] ?? null) === $type;
        if ($matches === ($file->field_key !== null)) {
            return [];
        }
        if (! $matches) {
            return ['field_key' => null, 'meta' => json_encode([...$meta, 'detached_field' => ['key' => $key, 'type' => $type]])];
        }
        unset($meta['detached_field']);

        return ['field_key' => $key, 'meta' => $meta === [] ? null : json_encode($meta)];
    }

    /**
     * 파일이 없는 까닭이 「저장소를 지금 쓸 수 없어서」면 처리를 멈춥니다.
     *
     * 저장소를 주던 확장이 꺼지면 행의 디스크를 열 수 없어 기본 저장소에서 찾게 된다. 이때 「없는 파일」로 보고 경로만 바꾸면
     * 확장을 다시 켜도 파일을 찾지 못한다.
     *
     * @param  Attachment  $file  첨부
     * @param  string  $step  단계 (move | copy)
     * @return void 반환값 없음
     *
     * @throws PostRelocationFileException 행의 디스크를 지금 쓸 수 없을 때
     */
    private function assertDiskAvailable(Attachment $file, string $step): void
    {
        $disk = (string) $file->disk;
        if ($disk !== '' && $disk !== $this->storage->getDisk() && config("filesystems.disks.{$disk}") === null) {
            throw new PostRelocationFileException((int) $file->id, $step);
        }
    }

    /**
     * 묶음을 대상 게시판에 복사합니다 (트랜잭션 안).
     *
     * 글 등록 경로(`PostService::createPost`)를 거치지 않는다 — 그 훅에 새 글 알림·새글 모음이 걸려 있고, 복사본은 새 글이 아니다.
     *
     * @param  PostRelocationBundle  $bundle  묶음 (살아 있는 것만)
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @param  string|null  $missingCategory  없는 분류 대신 쓸 분류
     * @param  bool  $boardClone  게시판 글 포함 복사(게시판 복제 모드)인지 — true 면 글마다 복사 기록을 남기지 않고 묶음별 after_copy 대신 복사 건수를 돌려준다
     * @return \Closure 커밋 뒤 부를 후속 처리
     */
    private function copyBundle(PostRelocationBundle $bundle, Board $source, Board $target, ?string $missingCategory, bool $boardClone = false): \Closure
    {
        $guestFields = app(GuestAuthorFields::class);

        /** @var array<int, Post> $copies 원본 글 ID => 복사본 */
        $copies = [];
        foreach ($bundle->posts as $post) {
            $parent = $this->copiedAncestor($post, $bundle->root, $copies);
            $copies[(int) $post->id] = $this->posts->duplicate($post, [
                ...$this->adjustedAttributes($post, $target, $missingCategory),
                'board_id' => (int) $target->id,
                'parent_id' => $parent?->id,
                'depth' => $parent === null ? 0 : (int) $parent->depth + 1,
                'action_logs' => $this->blindLogOf($post),
            ]);
            $copies[(int) $post->id]->setRelation('board', $target);
            $guestFields->copyValues($post, $copies[(int) $post->id], $target, GuestAuthorFields::SURFACE_POST);
            $this->links->copyForPost((int) $post->id, $copies[(int) $post->id]);
        }
        $postMap = array_map(fn (Post $copy) => (int) $copy->id, $copies);
        app(PostFields::class)->copyValues($postMap, $source, $target);

        /** @var array<int, Comment> $commentCopies 원본 댓글 ID => 복사본 */
        $commentCopies = [];
        foreach ($bundle->comments as $comment) {
            $parent = $commentCopies[(int) $comment->parent_id] ?? null;
            $commentCopies[(int) $comment->id] = $this->comments->duplicate($comment, [
                'board_id' => (int) $target->id,
                'post_id' => $postMap[(int) $comment->post_id],
                'parent_id' => $parent?->id,
                'depth' => $parent === null ? 0 : (int) $parent->depth + 1,
                'reaction_counts' => null,
                'replies_count' => 0,
                'action_logs' => $this->blindLogOf($comment),
            ]);
            $guestFields->copyValues($comment, $commentCopies[(int) $comment->id], $target, GuestAuthorFields::SURFACE_COMMENT);
        }
        $commentMap = array_map(fn (Comment $copy) => (int) $copy->id, $commentCopies);

        [$attachmentMap, $hashes] = $this->copyFiles($bundle, $postMap, $source, $target);

        // 개수는 복사한 것만 센다 — 삭제된 답변·댓글·첨부는 따라오지 않았다
        $replyCounts = array_count_values(array_filter(array_map(fn (Post $copy) => $copy->parent_id, array_values($copies))));
        $commentReplyCounts = array_count_values(array_filter(array_map(fn (Comment $copy) => $copy->parent_id, array_values($commentCopies))));
        $commentCounts = $bundle->comments->countBy('post_id');
        $fileCounts = $bundle->attachments
            ->filter(fn (Attachment $file) => isset($attachmentMap[(int) $file->id]) && ! in_array($file->collection, Attachment::RESERVED_COLLECTIONS, true))
            ->countBy('post_id');
        foreach ($copies as $sourceId => $copy) {
            $this->posts->saveWithoutTouching($copy, [
                'content' => PostMediaAddressRewriter::rewrite($copy->content, (string) $source->slug, (string) $target->slug, $hashes),
                'replies_count' => $replyCounts[(int) $copy->id] ?? 0,
                'comments_count' => (int) $commentCounts->get($sourceId, 0),
                'attachments_count' => (int) $fileCounts->get($sourceId, 0),
            ]);
        }
        foreach ($commentCopies as $copy) {
            $count = $commentReplyCounts[(int) $copy->id] ?? 0;
            if ($count > 0) {
                $this->comments->updateColumnsQuietly((int) $copy->id, ['replies_count' => $count]);
            }
        }
        $this->rewriteComments(collect($commentCopies), $source, $target, $hashes);

        // 게시판 복제 모드는 글마다 「복사됨」 기록을 남기지 않는다(D7·S16 ①) — 게시판 단위 활동 로그 한 줄로 갈음한다
        if (! $boardClone) {
            $this->record(RelocationAction::Copy, array_flip($postMap), $source, $target);
        }

        $newPost = $copies[(int) $bundle->root->id];
        $context = [
            'post_id_map' => $postMap,
            'comment_id_map' => $commentMap,
            'attachment_id_map' => $attachmentMap,
            'source_board_id' => (int) $source->id,
            'target_board_id' => (int) $target->id,
        ];
        HookManager::doAction('sirsoft-board.post.before_copy_commit', $newPost, $bundle->root, $source, $target, $context);

        // 게시판 복제 모드는 묶음별 after_copy(개수 재계산·SEO·활동 로그)를 내지 않는다(S16 ②) — 작업이 끝에 한 번 한다
        if ($boardClone) {
            $counts = ['posts' => count($postMap), 'comments' => count($commentMap), 'attachments' => count($attachmentMap)];

            return fn (): array => $counts;
        }

        return function () use ($newPost, $bundle, $source, $target, $context): void {
            $this->postService->invalidatePostCaches((string) $target->slug);
            // 이동과 같은 이유로 격리한다 — 복사는 다시 시도하면 복사본이 하나 더 생긴다
            HookManager::doActionIsolated('sirsoft-board.post.after_copy', [$newPost, $bundle->root, (string) $source->slug, (string) $target->slug, $context]);
        };
    }

    /**
     * 게시판 복제(글 포함 복사)의 한 청크를 복사합니다 (1.3.3 「게시판 복제 모드」, S16).
     *
     * 글 복사({@see copy})와 같은 규칙(D7)으로 묶음마다 트랜잭션 하나에 복사한다. 차이: 이동·복사 기록을 만들지 않고, 묶음별
     * `after_copy` 훅을 내지 않으며(`before_copy_commit` 은 낸다), 활성·관리 권한 검사와 본인인증(`before_relocate`)을 건너뛴다
     * (요청이 S15 로 대신 봤다). 삭제된 원글·다른 모듈이 막은 묶음(상품 문의 연결 등)은 건너뛴다. 한 묶음이라도 실패하면 예외를
     * 그대로 던진다 — 작업이 복사본 게시판을 통째로 지운다(D8).
     *
     * @param  Board  $source  원본 게시판
     * @param  Board  $target  복사본 게시판
     * @param  array<int, int>  $rootIds  원글 ID 청크 (오름차순)
     * @param  int  $maxPostId  복사를 시작할 때 원본의 최대 글 ID — 그 뒤에 달린 답변글은 옮기지 않는다(D8)
     * @return array{posts: int, comments: int, attachments: int, skipped: int} 이 청크에서 만든 수
     *
     * @throws \Throwable 묶음 복사에 실패했을 때
     */
    public function copyForBoardClone(Board $source, Board $target, array $rootIds, int $maxPostId): array
    {
        $totals = ['posts' => 0, 'comments' => 0, 'attachments' => 0, 'skipped' => 0];

        foreach ($rootIds as $rootId) {
            $counts = DB::transaction(function () use ($source, $target, $rootId, $maxPostId): ?array {
                $bundle = ($this->loadBundles($source, [(int) $rootId])[(int) $rootId] ?? null)?->upTo($maxPostId);
                if ($bundle === null || $this->skipReason($bundle, RelocationAction::Copy, $source, $target) !== null) {
                    return null;
                }

                return ($this->copyBundle($bundle->forAction(RelocationAction::Copy), $source, $target, null, boardClone: true))();
            });

            if ($counts === null) {
                $totals['skipped']++;

                continue;
            }

            $totals['posts'] += $counts['posts'];
            $totals['comments'] += $counts['comments'];
            $totals['attachments'] += $counts['attachments'];
        }

        return $totals;
    }

    /**
     * 글쓰기 양식 본문이 가리키는 원 게시판의 본문 미디어를 대상 게시판 폴더로 복제하고 주소를 다시 씁니다 (1.3.3 결함 ⑦).
     *
     * 게시판 복사로 양식을 옮길 때 쓴다 — 종전에는 복사본 양식이 원 게시판 주소를 그대로 가리켜, 원 게시판을 지우면 양식의
     * 그림이 깨졌다. 복제한 행은 원본 양식 그림과 같은 「글에 매이지 않은 행」(board_id 0·글 없음)이되 임시 키가 없어 임시 정리
     * 대상이 아니다 — 글쓰기가 양식을 불러올 때 지금처럼 이 행을 글 소유로 복제한다. 원 게시판 폴더의 파일이 아니거나 저장소에
     * 없는 그림은 주소를 그대로 둔다.
     *
     * @param  string|null  $content  양식 본문
     * @param  Board  $from  원 게시판
     * @param  Board  $to  대상 게시판
     * @return string|null 주소를 바꾼 본문
     */
    public function copyTemplateMedia(?string $content, Board $from, Board $to): ?string
    {
        $fromSlug = (string) $from->slug;
        if ($content === null || ! preg_match_all('#/boards/'.preg_quote($fromSlug, '#').'/content-media/([A-Za-z0-9]{12})(?![A-Za-z0-9])#', $content, $m)) {
            return $content;
        }

        $hashes = [];
        foreach (array_unique($m[1]) as $hash) {
            $file = $this->attachments->findContentMediaByHashInAnyBoard($hash);
            if ($file === null || ! str_starts_with((string) $file->path, $fromSlug.'/content-media/')) {
                continue;
            }

            $source = $this->storageForRow($file->disk);
            $filename = ContentMediaCloner::clonedFilename((string) ($file->stored_filename ?: $file->path));
            // audit:allow datetime-display-user-timezone reason: 저장 경로(디렉터리 날짜) — 기계값
            $path = $to->slug.'/content-media/'.date('Y/m/d').'/'.$filename;
            if (! ContentMediaCloner::copyFile($source, self::CATEGORY, (string) $file->path, $this->storage, self::CATEGORY, $path)) {
                Log::warning('게시판 복사: 양식 그림 파일이 저장소에 없음 — 주소를 그대로 둔다', ['attachment_id' => $file->id]);

                continue;
            }

            $copy = $this->attachments->duplicate($file, [
                'board_id' => 0,
                'post_id' => null,
                'stored_filename' => $filename,
                'disk' => $this->storage->getDisk(),
                'path' => $path,
            ]);
            $hashes[$hash] = (string) $copy->hash;
        }

        return PostMediaAddressRewriter::rewrite($content, $fromSlug, (string) $to->slug, $hashes);
    }

    /**
     * 묶음의 파일을 대상 게시판 폴더에 새로 만들고 첨부 행을 복제합니다.
     *
     * @param  PostRelocationBundle  $bundle  묶음 (살아 있는 것만)
     * @param  array<int, int>  $postMap  원본 글 ID => 복사본 글 ID
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @return array{0: array<int, int>, 1: array<string, string>} [원본 첨부 ID => 복사본 첨부 ID, 원본 해시 => 새 해시]
     *
     * @throws \RuntimeException 파일을 복사하지 못했을 때
     */
    private function copyFiles(PostRelocationBundle $bundle, array $postMap, Board $source, Board $target): array
    {
        $shared = app(PostFields::class)->sharedDefinitions($source, $target);
        $ids = [];
        $hashes = [];

        foreach ($bundle->attachments as $file) {
            // 대상 게시판에 같은 항목이 없는 항목 파일은 글자 값처럼 복사하지 않는다
            if ($file->collection === Attachment::COLLECTION_POST_FIELD && ! isset($shared[$file->field_key])) {
                continue;
            }

            $from = $this->storageForRow($file->disk);
            if (! $from->exists(self::CATEGORY, (string) $file->path)) {
                $this->assertDiskAvailable($file, 'copy');
                Log::warning('게시글 복사: 첨부 파일이 저장소에 없음 — 이 첨부는 빼고 복사', ['attachment_id' => $file->id, 'disk' => $file->disk]);

                continue;
            }

            $filename = ContentMediaCloner::clonedFilename((string) ($file->stored_filename ?: $file->path));
            $folder = $file->collection === Attachment::COLLECTION_CONTENT_MEDIA ? '/content-media' : '';
            // audit:allow datetime-display-user-timezone reason: 저장 경로(디렉터리 날짜) — 기계값
            $path = $target->slug.$folder.'/'.date('Y/m/d').'/'.$filename;
            if (! ContentMediaCloner::copyFile($from, self::CATEGORY, (string) $file->path, $this->storage, self::CATEGORY, $path)) {
                throw new PostRelocationFileException((int) $file->id, 'copy');
            }

            $copy = $this->attachments->duplicate($file, [
                'board_id' => (int) $target->id,
                'post_id' => $postMap[(int) $file->post_id],
                'stored_filename' => $filename,
                'disk' => $this->storage->getDisk(),
                'path' => $path,
            ]);
            $ids[(int) $file->id] = (int) $copy->id;
            $hashes[(string) $file->hash] = (string) $copy->hash;
        }

        return [$ids, $hashes];
    }

    // ==========================================
    // 옛 주소와 기록
    // ==========================================

    /**
     * 옮겨진 글의 옛 주소로 들어온 요청에 새 위치를 알려 줍니다.
     *
     * 여러 번 옮긴 글은 지금 있는 게시판으로 바로 보낸다. 새 게시판의 글을 읽을 권한이 없으면 새 위치를 알리지 않는다
     * (비밀글 여부는 넘어간 화면이 판정한다).
     *
     * @param  string  $slug  옛 게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @param  string  $context  CONTEXT_ADMIN | CONTEXT_USER
     * @return array{slug: string, url: string}|null 새 위치 (옮겨진 글이 아니거나 볼 수 없으면 null)
     */
    public function resolveMovedLocation(string $slug, int $postId, string $context = self::CONTEXT_USER): ?array
    {
        $from = $this->boards->findBySlug($slug);
        if ($from === null || ! $this->relocations->wasMovedFrom((int) $from->id, $postId)) {
            return null;
        }

        $post = $this->posts->findWithBoard($postId);
        $board = $post?->board;
        if ($post === null || $board === null || ! $board->is_active || (int) $board->id === (int) $from->id || $post->status !== PostStatus::Published || $post->trashed()) {
            return null;
        }

        $newSlug = (string) $board->slug;
        $canRead = $context === self::CONTEXT_ADMIN
            ? $this->checkBoardPermission($newSlug, 'admin.posts.read')
            : $this->checkBoardPermission($newSlug, 'posts.read', PermissionType::User);
        if (! $canRead) {
            return null;
        }

        return [
            'slug' => $newSlug,
            'url' => $context === self::CONTEXT_ADMIN ? "/admin/board/{$newSlug}/post/{$postId}" : BoardScreenUrl::post($newSlug, $postId),
        ];
    }

    /**
     * 글의 이동·복사 기록을 최신순으로 반환합니다 (보일지 여부는 부르는 쪽이 판정한다).
     *
     * @param  int  $postId  게시글 ID
     * @return Collection<int, PostRelocation> 기록 목록
     */
    public function historyOf(int $postId): Collection
    {
        return $this->relocations->historyOf($postId);
    }

    /**
     * 묶음의 글마다 기록을 남깁니다 (답변글의 옛 주소도 넘겨야 하므로 원글만 남기지 않는다).
     *
     * @param  RelocationAction  $action  처리 종류
     * @param  array<int, int|null>  $postIds  기록이 붙는 글 ID => 복사 원본 글 ID (이동이면 null)
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @return void 반환값 없음
     */
    private function record(RelocationAction $action, array $postIds, Board $source, Board $target): void
    {
        $now = now();
        // 방문자에게도 보일 수 있는 이름이라 관리자 화면 이름이 아니라 대상 게시판의 작성자 표시 이름을 남긴다
        $actorName = $this->displayNames->name(Auth::user(), null, BoardDisplayNames::AREA_POSTS, $target) ?? '';

        $rows = [];
        foreach ($postIds as $postId => $sourcePostId) {
            $rows[] = [
                'action' => $action->value,
                'post_id' => $postId,
                'source_post_id' => $sourcePostId,
                'from_board_id' => (int) $source->id,
                'from_board_slug' => (string) $source->slug,
                'from_board_name' => is_array($source->name) ? $source->name : [(string) config('app.locale') => (string) $source->name],
                'to_board_id' => (int) $target->id,
                'actor_id' => Auth::id(),
                'actor_name' => $actorName,
                'created_at' => $now,
            ];
        }
        $this->relocations->record($rows);
    }

    // ==========================================
    // 내부 도우미
    // ==========================================

    /**
     * 대상 게시판 설정에 맞춰 바꿀 속성을 만듭니다 (없는 분류, 모든 글이 비밀글인 게시판).
     *
     * @param  Post  $post  글
     * @param  Board  $target  대상 게시판
     * @param  string|null  $missingCategory  없는 분류 대신 쓸 분류
     * @return array<string, mixed> 바꿀 속성
     */
    private function adjustedAttributes(Post $post, Board $target, ?string $missingCategory): array
    {
        $attributes = [];
        if (is_string($post->category) && $post->category !== '' && ! in_array($post->category, $this->categoriesOf($target), true)) {
            $attributes['category'] = $missingCategory;
        }
        if ($target->secret_mode === SecretMode::Always && ! $post->is_secret) {
            $attributes['is_secret'] = true;
        }

        return $attributes;
    }

    /**
     * 복사본 답변글이 붙을 부모를 찾습니다 (중간 답변이 삭제돼 빠졌으면 원글에 붙인다).
     *
     * @param  Post  $post  원본 글
     * @param  Post  $root  원본 원글
     * @param  array<int, Post>  $copies  지금까지 만든 복사본
     * @return Post|null 부모 복사본 (원글이면 null)
     */
    private function copiedAncestor(Post $post, Post $root, array $copies): ?Post
    {
        return (int) $post->id === (int) $root->id
            ? null
            : ($copies[(int) $post->parent_id] ?? $copies[(int) $root->id] ?? null);
    }

    /**
     * 복사본에 남길 처리 이력을 고릅니다 — 블라인드 상태인 글이면 블라인드 사유 한 줄, 그 밖에는 비운다.
     *
     * @param  Post|Comment  $model  원본 글 또는 댓글
     * @return array<int, array<string, mixed>>|null 처리 이력
     */
    private function blindLogOf(Post|Comment $model): ?array
    {
        if ($model->status !== PostStatus::Blinded) {
            return null;
        }

        $blind = collect((array) $model->action_logs)->last(fn ($log) => is_array($log) && in_array($log['action'] ?? null, ['blind', 'auto_hide'], true));

        return $blind === null ? null : [$blind];
    }

    /**
     * 댓글 본문 속 주소를 바꿉니다.
     *
     * @param  Collection<int, Comment>  $comments  댓글 목록
     * @param  Board  $source  원 게시판
     * @param  Board  $target  대상 게시판
     * @param  array<string, string>  $hashes  원본 해시 => 새 해시
     * @return void 반환값 없음
     */
    private function rewriteComments(Collection $comments, Board $source, Board $target, array $hashes): void
    {
        foreach ($comments as $comment) {
            $content = PostMediaAddressRewriter::rewrite($comment->content, (string) $source->slug, (string) $target->slug, $hashes);
            if ($content !== $comment->content) {
                $this->comments->updateColumnsQuietly((int) $comment->id, ['content' => $content]);
            }
        }
    }

    /**
     * 저장 경로의 게시판 폴더를 바꿉니다 (`{slug}/나머지`).
     *
     * @param  string  $slug  대상 게시판 슬러그
     * @param  string  $path  저장 경로
     * @return string 새 경로 (폴더가 없는 경로면 대상 폴더 아래)
     */
    private function pathIn(string $slug, string $path): string
    {
        $rest = strstr($path, '/');

        return $rest === false ? $slug.'/'.$path : $slug.$rest;
    }

    /**
     * 게시판의 분류 이름 목록을 반환합니다.
     *
     * @param  Board  $board  게시판
     * @return array<int, string> 분류 이름 목록
     */
    private function categoriesOf(Board $board): array
    {
        return array_values(array_filter((array) $board->categories, 'is_string'));
    }

    /**
     * 응답에 싣는 게시판 요약을 만듭니다.
     *
     * @param  Board  $board  게시판
     * @return array{id: int, slug: string, name: string} 게시판 요약
     */
    private function boardSummary(Board $board): array
    {
        return ['id' => (int) $board->id, 'slug' => (string) $board->slug, 'name' => $board->getLocalizedName()];
    }

    /**
     * 건너뛴 글 하나를 응답 모양으로 만듭니다 (일괄 삭제·블라인드·복원과 같은 모양).
     *
     * @param  int  $id  게시글 ID
     * @param  string  $code  사유 코드
     * @param  Post|null  $post  게시글 (없는 글이면 null)
     * @param  string|null  $label  사유 문구 (확장이 막은 글이면 그 문구)
     * @return array{id: int, reason: string, reason_label: string, title: string|null} 건너뛴 글
     */
    private function skippedEntry(int $id, string $code, ?Post $post, ?string $label = null): array
    {
        return [
            'id' => $id,
            'reason' => $code,
            'reason_label' => $label ?? __("sirsoft-board::messages.posts_relocate.skip_reasons.{$code}"),
            'title' => $post?->title,
        ];
    }

    /**
     * 같은 사유로 건너뛴 글 여럿을 응답 모양으로 만듭니다.
     *
     * @param  array<int, int>  $ids  글 ID 목록
     * @param  array{code: string, label: string|null}  $reason  사유
     * @param  Collection<int, Post>  $posts  글 ID => 글
     * @return array<int, array{id: int, reason: string, reason_label: string, title: string|null}> 건너뛴 글 목록
     */
    private function skippedEntries(array $ids, array $reason, Collection $posts): array
    {
        return array_map(fn (int $id) => $this->skippedEntry($id, $reason['code'], $posts->get($id), $reason['label']), $ids);
    }

    /**
     * 건너뛴 글을 요청한 순서로 늘어놓습니다.
     *
     * @param  array<int, array<string, mixed>>  $skipped  건너뛴 글 목록
     * @param  array<int, int>  $order  요청한 글 ID 순서
     * @return array<int, array<string, mixed>> 정렬한 목록
     */
    private function inRequestOrder(array $skipped, array $order): array
    {
        $position = array_flip($order);
        usort($skipped, fn (array $a, array $b) => ($position[$a['id']] ?? 0) <=> ($position[$b['id']] ?? 0));

        return $skipped;
    }
}
