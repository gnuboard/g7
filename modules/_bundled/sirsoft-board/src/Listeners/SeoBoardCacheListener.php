<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\HookListenerInterface;
use App\Enums\SitemapChangeFreq;
use App\Jobs\GenerateSitemapJob;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Seo\SitemapIndexer;
use App\Support\GuestRoleResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Support\BoardScreenUrl;
use Modules\Sirsoft\Board\Support\BoardSitemapVisibility;

/**
 * 게시글 변경 시 SEO 캐시 무효화 리스너
 *
 * 게시글의 생성, 수정, 삭제 시 관련 SEO 캐시를 자동으로 무효화합니다.
 * 게시글 상세, 게시판 목록, 검색, 홈 페이지 등의 캐시가 대상입니다.
 *
 * 무효화와 색인 한 건(게시글·게시판 행)은 저장한 요청 안에서 한다(sync) — 큐로 가면 워커가 돌 때까지(워커가 없으면
 * TTL 까지) 봇이 고치기 전 글·블라인드한 글을 받는다. 본문은 DB::afterCommit 으로 감싸 트랜잭션 안에서 발화하면
 * 커밋 뒤에 비운다. 상세 페이지 미리 다시 그리기와 게시판 재활성화 때의 게시글 대량 재색인은
 * {@see SeoBoardRegenerateListener}(큐)가 맡는다. 삭제 트랜잭션 안에서 색인을 걷어내는 두 훅
 * (`board.posts.before_force_delete`·`board.after_delete`)은 그 트랜잭션과 함께 롤백돼야 하므로 감싸지 않는다.
 *
 * 사이트맵 색인은 부모(게시판)와 자식(게시글)의 생명주기를 함께 따른다 (KVE-2026-2133).
 * 게시판이 비활성화·삭제되면 그 게시판의 게시글 URL 도 색인에서 빠지고, 재활성화되면
 * 공개 가능한 게시글만 다시 색인된다 — 전체 재생성 기여자(BoardSitemapContributor)와 같은 규칙.
 */
class SeoBoardCacheListener implements HookListenerInterface
{
    /**
     * 진행 중인 일괄 작업 수 — 0 보다 크면 사이트맵 파일 다시 쓰기를 끝날 때로 미룬다
     */
    private static int $bulkDepth = 0;

    /**
     * 일괄 작업 중에 미룬 사이트맵 다시 쓰기가 있는지
     */
    private static bool $sitemapPending = false;

    /**
     * 구독할 훅 목록 반환
     *
     * @return array 훅 이름 → 메서드/우선순위 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // 일괄 블라인드·복구·삭제의 시작과 끝 — 그사이 글마다 맞춘 색인을 사이트맵 파일에 한 번만 반영한다.
            // 시작은 본인 인증 가드(15)보다 뒤에 두어, 가드가 막은 요청에서는 켜지지 않게 한다
            'sirsoft-board.post.before_bulk_action' => [
                'method' => 'onBulkActionStart',
                'priority' => 100,
                'sync' => true,
            ],
            'sirsoft-board.post.after_bulk_action' => [
                'method' => 'onBulkActionEnd',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.post.after_create' => [
                'method' => 'onPostCreate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.post.after_update' => [
                'method' => 'onPostUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.post.after_delete' => [
                'method' => 'onPostDelete',
                'priority' => 20,
                'sync' => true,
            ],
            // 관리자 블라인드·복구는 after_update 가 아니라 이 두 훅을 발화한다 — 구독하지 않으면 블라인드한 글이
            // 사이트맵에 남고, 검색엔진·SNS 용으로 캐시해 둔 상세 화면이 원문을 계속 내보낸다(2026-10-07 실측).
            'sirsoft-board.post.after_blind' => [
                'method' => 'onPostUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.post.after_restore' => [
                'method' => 'onPostUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.post.after_move' => [
                'method' => 'onPostMove',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.post.after_copy' => [
                'method' => 'onPostCopy',
                'priority' => 20,
                'sync' => true,
            ],
            // 사이트맵 파일은 글마다가 아니라 요청당 한 번만 다시 쓴다
            'sirsoft-board.post.after_relocate' => [
                'method' => 'onPostsRelocated',
                'priority' => 20,
                'sync' => true,
            ],
            // 댓글은 게시글 상세의 검색엔진용 화면에 함께 실린다 — 댓글이 바뀌면 그 글의 상세 캐시를 지운다.
            'sirsoft-board.comment.after_create' => [
                'method' => 'onCommentChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.comment.after_update' => [
                'method' => 'onCommentChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.comment.after_delete' => [
                'method' => 'onCommentChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.comment.after_blind' => [
                'method' => 'onCommentChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.comment.after_restore' => [
                'method' => 'onCommentChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.board.after_update' => [
                'method' => 'onBoardUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            // 표시 순서가 바뀌면 게시판 목록·홈의 메뉴 순서가 바뀐다
            'sirsoft-board.board.after_reorder' => [
                'method' => 'onBoardReorder',
                'priority' => 20,
                'sync' => true,
            ],
            // 게시판 그룹(1.3.4) — 그룹 이름·설명·제한·명단·순서·삭제가 바뀌면 그룹 메인과 게시판 모음의 구획이 달라진다
            'sirsoft-board.group.after_create' => [
                'method' => 'onGroupChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.group.after_update' => [
                'method' => 'onGroupChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.group.after_delete' => [
                'method' => 'onGroupChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.group.after_access_change' => [
                'method' => 'onGroupChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.group.after_reorder' => [
                'method' => 'onGroupChange',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.board.after_group_change' => [
                'method' => 'onGroupChange',
                'priority' => 20,
                'sync' => true,
            ],
            // 게시판 삭제 트랜잭션 안에서 1,000건 청크마다 발화 — 같은 트랜잭션에서 색인을 걷어내야
            // 삭제가 롤백될 때 색인도 함께 남는다. 저비용 whereIn 삭제라 동기 실행한다.
            'sirsoft-board.board.posts.before_force_delete' => [
                'method' => 'onBoardPostsForceDelete',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-board.board.after_delete' => [
                'method' => 'onBoardDelete',
                'priority' => 20,
                'sync' => true,
            ],
            // 회원의 이름, 닉네임, 표시 이름 종류, 표시용 항목 값이 바뀌면 그 회원의 글과 댓글이 실린 화면의 작성자가 달라진다
            'core.user.display_name_changed' => [
                'method' => 'onUserDisplayNameChanged',
                'priority' => 20,
                'sync' => true,
            ],
            // 게시판 읽기 권한은 게시판 수정 화면이 아니라 코어 역할 화면에서 바뀐다 — 이 훅을
            // 구독하지 않으면 비공개로 바꾼 게시판의 URL 이 사이트맵에 그대로 굳는다.
            'core.role.after_sync_permissions' => [
                'method' => 'onRolePermissionsSynced',
                'priority' => 20,
                'sync' => true,
            ],
            // 게시판 쪽(게시판 수정 화면·일괄 적용)에서 글 읽기 권한의 역할이 바뀌었을 때. 일괄 적용은 게시판 행을
            // 저장하지 않아 `board.after_update` 가 나지 않는다 — 이 훅이 없으면 게시판 주소가 사이트맵에 남는다.
            'sirsoft-board.permissions.read_roles_changed' => [
                'method' => 'onBoardReadRolesChanged',
                'priority' => 20,
                'sync' => true,
            ],
            // 글 포함 복사(1.3.4)가 끝나 복사본이 폼에서 고른 활성 상태가 되면 게시판 주소 색인을 맞춘다
            'sirsoft-board.board.after_copy' => [
                'method' => 'onBoardCopied',
                'priority' => 20,
                'sync' => true,
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리
    }

    /**
     * 일괄 작업이 시작되면 사이트맵 파일 다시 쓰기를 작업이 끝날 때까지 모읍니다.
     *
     * 큐가 sync 면 사이트맵 재생성은 요청 안에서 돌고 한 번에 수 초가 걸린다 — 글마다 다시 쓰면 일괄 블라인드가
     * 글 수만큼 길어졌다. 글마다의 색인 갱신은 그대로 하고 파일만 끝에 한 번 쓴다.
     *
     * @param  mixed  ...$args  훅 인자 (게시판 slug, 처리 종류, 대상 ID, 사유)
     * @return void 반환값 없음
     */
    public function onBulkActionStart(...$args): void
    {
        self::$bulkDepth++;
    }

    /**
     * 일괄 작업이 끝나면 모아 둔 사이트맵 다시 쓰기를 한 번 보냅니다.
     *
     * 끝 훅에서는 진행 수를 0 으로 되돌린다 — 시작 뒤 예외로 끝 훅이 빠진 요청이 있어도 다음 일괄 작업이 끝날 때 풀린다.
     *
     * @param  mixed  ...$args  훅 인자 (게시판 slug, 처리 종류, 처리한 ID, 건너뛴 항목)
     * @return void 반환값 없음
     */
    public function onBulkActionEnd(...$args): void
    {
        self::$bulkDepth = 0;

        if (! self::$sitemapPending) {
            return;
        }

        self::$sitemapPending = false;

        DB::afterCommit(fn () => GenerateSitemapJob::dispatch());
    }

    /**
     * 게시글 생성 시 SEO 캐시를 무효화하고 사이트맵 색인을 갱신합니다 (상세 재생성은 큐 리스너).
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Post 모델, 두 번째: 게시판 slug)
     * @return void
     */
    public function onPostCreate(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $this->invalidateRelatedCaches($args);

            $this->syncPostSitemapIndex($args, false);
        });
    }

    /**
     * 게시글 수정 시 SEO 캐시를 무효화하고 사이트맵 색인을 갱신합니다 (상세 재생성은 큐 리스너).
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Post 모델, 두 번째: 게시판 slug)
     * @return void
     */
    public function onPostUpdate(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $this->invalidateRelatedCaches($args);

            $this->syncPostSitemapIndex($args, false);
        });
    }

    /**
     * 게시글 삭제 시 SEO 캐시를 무효화합니다.
     *
     * 삭제 시에는 재생성 없이 무효화만 수행합니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Post 모델, 두 번째: 게시판 slug)
     * @return void
     */
    public function onPostDelete(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $this->invalidateRelatedCaches($args);

            $this->syncPostSitemapIndex($args, true);
        });
    }

    /**
     * 글이 옮겨지면 옛·새 주소의 SEO 캐시를 지우고 사이트맵 색인을 새 주소로 다시 씁니다.
     *
     * 함께 간 답변글마다 처리한다 — 색인은 글 번호를 키로 쓰므로 새 주소로 덮어쓰면 옛 주소가 사라진다.
     *
     * @param  mixed  ...$args  훅 인자 (옮겨진 원글, 원 게시판 slug, 대상 게시판 slug, 이동 문맥)
     * @return void 반환값 없음
     */
    public function onPostMove(...$args): void
    {
        [$post, $sourceSlug, $targetSlug] = $args;
        $context = $args[3] ?? [];

        DB::afterCommit(function () use ($post, $sourceSlug, $targetSlug, $context) {
            foreach ($this->relocatedPosts($post, $context['post_ids'] ?? [$post->id]) as $moved) {
                $this->invalidateRelatedCaches([$moved, $sourceSlug]);
                $this->invalidateRelatedCaches([$moved, $targetSlug]);
                $this->syncPostSitemapIndex([$moved, $targetSlug], $moved->trashed(), false);
            }
        });
    }

    /**
     * 글이 복사되면 대상 게시판의 SEO 캐시를 지우고 복사본을 사이트맵 색인에 넣습니다.
     *
     * @param  mixed  ...$args  훅 인자 (복사본 원글, 원본 원글, 원 게시판 slug, 대상 게시판 slug, 복사 문맥)
     * @return void 반환값 없음
     */
    public function onPostCopy(...$args): void
    {
        [$newPost, , , $targetSlug] = $args;
        $context = $args[4] ?? [];

        DB::afterCommit(function () use ($newPost, $targetSlug, $context) {
            foreach ($this->relocatedPosts($newPost, array_values($context['post_id_map'] ?? [$newPost->id])) as $copied) {
                $this->invalidateRelatedCaches([$copied, $targetSlug]);
                $this->syncPostSitemapIndex([$copied, $targetSlug], false, false);
            }
        });
    }

    /**
     * 이동·복사 요청이 끝나면 사이트맵을 한 번 다시 씁니다.
     *
     * @param  mixed  ...$args  훅 인자 (원 게시판 slug, 처리 종류, 대상 게시판별 결과)
     * @return void 반환값 없음
     */
    public function onPostsRelocated(...$args): void
    {
        $affected = array_sum(array_map(fn ($result) => (int) ($result['affected_count'] ?? 0), (array) ($args[2] ?? [])));

        if ($affected > 0) {
            GenerateSitemapJob::dispatch();
        }
    }

    /**
     * 함께 옮기거나 복사한 글들을 읽습니다.
     *
     * @param  mixed  $post  원글
     * @param  array<int, int>  $postIds  묶음의 글 ID 목록
     * @return iterable<Post> 글 목록
     */
    private function relocatedPosts(mixed $post, array $postIds): iterable
    {
        return app(PostRepositoryInterface::class)->getWithTrashedByIds((int) $post->board_id, $postIds);
    }

    /**
     * 댓글이 바뀌면 그 글의 검색엔진용 상세 화면 캐시를 지웁니다.
     *
     * 상세 화면 캐시에는 댓글 목록이 함께 실린다 — 지우지 않으면 블라인드·삭제한 댓글이나 고친 댓글의
     * 옛 내용이 검색엔진·SNS 에 계속 나간다. 다시 그리는 것은 다음 봇 방문이 맡는다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Comment 모델, 두 번째: 게시판 slug)
     * @return void 반환값 없음
     */
    public function onCommentChange(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $comment = $args[0] ?? null;
            $slug = $args[1] ?? null;
            $postId = is_object($comment) ? ($comment->post_id ?? null) : null;

            if (! $postId || ! $slug) {
                return;
            }

            try {
                $this->invalidatePostScreen(app(SeoCacheManagerInterface::class), (string) $slug, (int) $postId);
            } catch (\Throwable $e) {
                Log::warning('[SEO] Board post cache invalidation on comment change failed', [
                    'error' => $e->getMessage(),
                    'post_id' => $postId,
                ]);
            }
        });
    }

    /**
     * 게시판 정보 수정 시 해당 게시판의 SEO 캐시를 무효화합니다.
     *
     * 게시판 이름/설명 변경은 게시판 목록(/board/{slug})과 인덱스(/boards)의
     * title/description 메타에 노출되므로, 수정 후 이전 메타가 봇에게 계속
     * 반환되지 않도록 관련 캐시를 무효화합니다. 게시글 상세(/board/{slug}/{id})도
     * 화면에 게시판 이름을 렌더하므로(상단 제목·이동 영역) 그 게시판의 글 상세까지 비웁니다.
     * 다른 게시판 화면은 이 게시판 정보를 렌더하지 않으므로 비우지 않습니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Board 모델, 두 번째: 변경 데이터, 세 번째: 스냅샷)
     * @return void
     */
    public function onBoardUpdate(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $board = $args[0] ?? null;
            $slug = is_object($board) ? ($board->slug ?? null) : null;

            if (! $slug) {
                return;
            }

            try {
                $this->invalidateBoardScreens((string) $slug);

                Log::debug('[SEO] Board cache invalidated on board update', [
                    'board_slug' => $slug,
                ]);
            } catch (\Throwable $e) {
                Log::warning('[SEO] Board cache invalidation on board update failed', [
                    'error' => $e->getMessage(),
                    'board_slug' => $slug,
                ]);
            }

            $this->syncBoardSitemapIndex($board);
        });
    }

    /**
     * 한 게시판이 보이는 봇용 화면(목록·글 상세·게시판 모음·홈·검색)과 사이트맵 캐시를 비웁니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return void 반환값 없음
     */
    private function invalidateBoardScreens(string $slug): void
    {
        $cache = app(SeoCacheManagerInterface::class);

        // 해당 게시판 목록 페이지 (title/description 직접 노출).
        // 봇 캐시 키는 쿼리스트링 변종(`?`, `?page=2`, `?_escaped_fragment_=` 등)을
        // 포함해 저장되므로(SeoMiddleware::buildCacheUrl), 와일드카드로 변종까지 무효화한다.
        // matchesPattern 이 ^...$ 정확 매칭이라 와일드카드 없이는 `/board/{slug}?` 가 누락된다.
        $listPath = BoardScreenUrl::defaultPath(BoardScreenUrl::LIST, ['slug' => $slug]);
        $cache->invalidateByUrl($listPath);
        $cache->invalidateByUrl($listPath.'?*');

        // 그 게시판의 글 상세 (게시판 이름을 렌더한다)
        $cache->invalidateByUrl($listPath.'/*');

        // 게시판 인덱스 페이지 (게시판명 목록 노출 가능)
        $cache->invalidateByUrl(BoardScreenUrl::INDEX);
        $cache->invalidateByUrl(BoardScreenUrl::INDEX.'?*');

        // 홈 / 검색 페이지 (게시판명이 함께 노출될 수 있음)
        $cache->invalidateByLayout('home');
        $cache->invalidateByLayout('search/index');

        // Sitemap 캐시 무효화 (게시판 lastmod 갱신 반영)
        app(CacheInterface::class)->forget('seo.sitemap');
    }

    /**
     * 게시판 표시 순서 변경 시 게시판 목록·홈 SEO 캐시를 무효화합니다.
     *
     * 봇용 HTML 의 게시판 목록(/boards)·홈 메뉴가 옛 순서로 남지 않게 한다. 게시판 수정과 같은 범위다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 새 순서의 게시판 id 목록, 두 번째: 변경 전 순서)
     * @return void 반환값 없음
     */
    public function onBoardReorder(...$args): void
    {
        DB::afterCommit(function () {
            try {
                $cache = app(SeoCacheManagerInterface::class);

                $cache->invalidateByUrl('/boards');
                $cache->invalidateByUrl('/boards?*');
                $cache->invalidateByLayout('home');

                Log::debug('[SEO] Board cache invalidated on board reorder');
            } catch (\Throwable $e) {
                Log::warning('[SEO] Board cache invalidation on board reorder failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * 게시판 그룹이 바뀌면 그룹 메인·게시판 모음(/boards)·홈·사이트맵의 SEO 캐시를 무효화합니다 (1.3.4).
     *
     * 그룹 이름·설명은 그룹 메인 머리와 게시판 모음의 구획 머리에, 제한·명단은 비회원(검색엔진)에게 보이는 게시판 범위에,
     * 순서는 구획 순서에 들어간다. 제한 그룹은 사이트맵에서 빠지므로 사이트맵도 다시 만든다.
     *
     * @param  mixed  ...$args  훅 인자 (그룹 또는 게시판과 변경 값 — 범위를 좁히지 않으므로 읽지 않는다)
     * @return void 반환값 없음
     */
    public function onGroupChange(...$args): void
    {
        $deletedGroupId = ($args[0] ?? null) instanceof BoardGroup ? (int) $args[0]->id : null;

        DB::afterCommit(function () use ($deletedGroupId) {
            $this->syncGroupSitemapIndex($deletedGroupId);

            try {
                $cache = app(SeoCacheManagerInterface::class);

                $cache->invalidateByUrl('/boards/group/*');
                $cache->invalidateByUrl(BoardScreenUrl::INDEX);
                $cache->invalidateByUrl(BoardScreenUrl::INDEX.'?*');
                $cache->invalidateByLayout('home');
                app(CacheInterface::class)->forget('seo.sitemap');

                Log::debug('[SEO] Board cache invalidated on board group change');
            } catch (\Throwable $e) {
                Log::warning('[SEO] Board cache invalidation on board group change failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * 그룹 메인 주소의 사이트맵 증분 색인을 지금 그룹 상태에 맞춥니다 (1.3.4).
     *
     * 전체 재생성(BoardSitemapContributor)만 그룹 메인을 실으면, 그룹을 만들거나 제한을 켜고 끈 뒤
     * 다음 전체 재생성까지 사이트맵이 옛 상태로 남는다 — 게시판·글처럼 증분 색인을 같이 맞춘다.
     * 실리는 그룹은 기여자와 같은 기준(사용 중 + 접근 제한 없음 + 「게시판 모음」 SEO 토글 켬)이다.
     *
     * @param  int|null  $touchedGroupId  훅이 넘긴 그룹 id (지워진 그룹도 색인에서 걷어내려고 받는다)
     * @return void 반환값 없음
     */
    private function syncGroupSitemapIndex(?int $touchedGroupId): void
    {
        try {
            $groupService = app(BoardGroupService::class);
            $indexer = app(SitemapIndexer::class);
            $seoBoards = (bool) g7_module_settings('sirsoft-board', 'seo.seo_boards', true);

            $visible = $seoBoards ? $groupService->sitemapGroups() : collect();
            $visibleIds = $visible->map(fn (BoardGroup $group) => (int) $group->id)->all();

            $allIds = $groupService->allOrdered()->map(fn (BoardGroup $group) => (int) $group->id)->all();
            if ($touchedGroupId !== null) {
                $allIds[] = $touchedGroupId;
            }

            $indexer->deindexResources('board_group', array_values(array_diff(array_unique($allIds), $visibleIds)));

            foreach ($visible as $group) {
                $indexer->indexResource('board_group', (int) $group->id, 'sirsoft-board', [[
                    'url' => '/boards/group/'.$group->slug,
                    'changefreq' => SitemapChangeFreq::Daily->value,
                    'priority' => 0.5,
                ]]);
            }

            GenerateSitemapJob::dispatch();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board group sitemap index sync failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 회원의 표시 이름이 바뀌면 게시판 화면의 SEO 캐시를 무효화합니다.
     *
     * 표시 이름은 저장하지 않고 볼 때마다 계산하지만, 검색 엔진용으로 미리 그려 둔 화면에는 그린 시점의 이름이 구워져 있다.
     * 그 회원의 글과 댓글이 어느 게시판의 어느 쪽에 실렸는지 찾으려면 글과 댓글 전체를 훑어야 하므로, 게시판 화면
     * (글 목록, 글 상세, 게시판 목록)과 홈, 검색 화면을 통째로 비운다. 회원 한 명의 이름 변경은 드문 일이다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 회원, 두 번째: 바뀐 값의 키 목록)
     * @return void 반환값 없음
     */
    public function onUserDisplayNameChanged(...$args): void
    {
        DB::afterCommit(function () {
            try {
                $cache = app(SeoCacheManagerInterface::class);

                // `*` 는 슬래시를 포함한 모든 글자에 걸린다. 글 목록과 글 상세, 쿼리 변종까지 한 번에 지운다.
                $cache->invalidateByUrl(BoardScreenUrl::defaultPath(BoardScreenUrl::LIST, ['slug' => '*']));
                $cache->invalidateByUrl(BoardScreenUrl::INDEX);
                $cache->invalidateByUrl(BoardScreenUrl::INDEX.'?*');
                $cache->invalidateByLayout('home');
                $cache->invalidateByLayout('search/index');

                Log::debug('[SEO] Board cache invalidated on member display name change');
            } catch (\Throwable $e) {
                Log::warning('[SEO] Board cache invalidation on member display name change failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * 게시판 삭제로 일괄 영구 삭제되는 게시글의 사이트맵 색인을 제거합니다.
     *
     * 게시판 삭제는 게시글별 after_delete 훅을 발화하지 않으므로(글마다 모델 로드 N회 회피),
     * 이 훅이 넘기는 ID 청크로 자식 색인을 정리합니다. 청크마다 여러 번 발화되므로 멱등입니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Board 모델, 두 번째: 삭제될 게시글 ID 배열)
     * @return void
     */
    public function onBoardPostsForceDelete(...$args): void
    {
        $postIds = $args[1] ?? [];

        if (! is_array($postIds) || $postIds === []) {
            return;
        }

        try {
            app(SitemapIndexer::class)->deindexResources('board_post', $postIds);
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board posts sitemap deindex on board delete failed', [
                'error' => $e->getMessage(),
                'board_id' => is_object($args[0] ?? null) ? ($args[0]->id ?? null) : null,
            ]);
        }
    }

    /**
     * 게시판 삭제 후 게시판 자신의 사이트맵 색인을 제거하고 사이트맵을 다시 씁니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 삭제된 Board 모델)
     * @return void
     */
    public function onBoardDelete(...$args): void
    {
        $board = $args[0] ?? null;

        if (! is_object($board) || ! isset($board->id)) {
            return;
        }

        try {
            app(SitemapIndexer::class)->deindexResource('board', $board->id);
            app(CacheInterface::class)->forget('seo.sitemap');

            GenerateSitemapJob::dispatch();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board sitemap deindex on board delete failed', [
                'error' => $e->getMessage(),
                'board_id' => $board->id,
            ]);
        }
    }

    /**
     * 게시글의 사이트맵 색인을 증분 갱신합니다.
     *
     * 게시 상태(Published)이고 비밀글이 아니며 'SEO 제공 페이지(게시글 상세)' 토글이 켜져 있으면
     * 색인(upsert), 아니면 색인 해제(remove)한 뒤 사이트맵 재생성 잡을 디바운스 디스패치합니다.
     * 색인 규칙은 BoardSitemapContributor 의 게시글 URL 규칙과 일치해야 합니다.
     *
     * @param  array  $args  훅 인자 배열 (첫 번째: Post 모델, 두 번째: 게시판 slug)
     * @param  bool  $deleted  삭제 이벤트 여부
     * @param  bool  $regenerate  사이트맵 파일을 바로 다시 쓸지 여부 (여러 글을 한꺼번에 다루면 부르는 쪽이 마지막에 한 번 쓴다)
     * @return void
     */
    private function syncPostSitemapIndex(array $args, bool $deleted, bool $regenerate = true): void
    {
        $post = $args[0] ?? null;
        $slug = $args[1] ?? null;

        if (! $post || ! isset($post->id) || ! $slug) {
            return;
        }

        try {
            $indexer = app(SitemapIndexer::class);

            // 게시판이 사라졌거나 비활성이면 게시글도 공개 대상이 아니다 — 게시판 삭제·비활성화 뒤에
            // 실행되는 대기 중 잡이 사라진 게시판의 글을 다시 색인하지 않도록 매번 부모를 확인한다.
            $visible = ! $deleted
                && ($post->status ?? null) === PostStatus::Published
                && ! (bool) ($post->is_secret ?? false)
                && (bool) g7_module_settings('sirsoft-board', 'seo.seo_post_detail', true)
                && $this->isBoardActive((string) $slug)
                // 비회원이 읽을 수 없는 게시판의 글은 사이트맵에 싣지 않는다.
                // 이 리스너는 관리자가 로그인한 요청 안에서 도므로 비회원 고정 판정을 써야 한다.
                && BoardSitemapVisibility::readableByGuest((string) $slug);

            if ($visible) {
                $indexer->indexResource('board_post', $post->id, 'sirsoft-board', [[
                    'url' => BoardScreenUrl::post((string) $slug, $post->id),
                    'lastmod' => $post->updated_at?->toW3cString(),
                    'changefreq' => SitemapChangeFreq::Monthly->value,
                    'priority' => 0.5,
                ]]);
            } else {
                $indexer->deindexResource('board_post', $post->id);
            }

            if ($regenerate && self::$bulkDepth > 0) {
                self::$sitemapPending = true;
            } elseif ($regenerate) {
                GenerateSitemapJob::dispatch();
            }
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board post sitemap index sync failed', [
                'error' => $e->getMessage(),
                'post_id' => is_object($post) ? ($post->id ?? null) : null,
            ]);
        }
    }

    /**
     * 역할 권한이 바뀌면 게시판 읽기 권한이 달라진 게시판의 봇용 화면 캐시를 비우고 사이트맵 색인을 다시 평가합니다.
     *
     * 사이트맵 판정은 비회원 기준이므로(S13) 비회원 역할의 `sirsoft-board.*.posts.read`·`posts.list`(1.3.4) 가
     * 붙거나 떨어진 게시판만 다시 본다 — 역할 이름 변경 같은 무관한 수정에 전수 재평가를 걸지 않는다.
     * 여기서는 게시판 행 하나만 맞추고(저비용·동기), 그 게시판 글의 대량 재색인은
     * {@see SeoBoardRegenerateListener::onRolePermissionsSynced()}(큐)가 맡는다 — 게시판
     * 활성·비활성 전환과 같은 분담이다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Role, 두 번째: 이전 권한 식별자, 세 번째: 이후 권한 식별자)
     * @return void 반환값 없음
     */
    public function onRolePermissionsSynced(...$args): void
    {
        $role = $args[0] ?? null;
        $previous = is_array($args[1] ?? null) ? $args[1] : [];
        $current = is_array($args[2] ?? null) ? $args[2] : [];

        if (! is_object($role) || ($role->identifier ?? null) !== 'guest') {
            return;
        }

        $changed = array_merge(array_diff($previous, $current), array_diff($current, $previous));
        $slugs = [];

        foreach ($changed as $identifier) {
            // 게시판 주소는 목록 보기(posts.list), 글 주소는 글 읽기(posts.read)로 판정한다(1.3.4) — 둘 다 다시 본다(결함 ⑫)
            if (preg_match('/^sirsoft-board\.([^.]+)\.posts\.(?:read|list)$/', (string) $identifier, $matches) === 1) {
                $slugs[$matches[1]] = true;
            }
        }

        if ($slugs === []) {
            return;
        }

        DB::afterCommit(function () use ($slugs) {
            try {
                // 비회원 역할 권한 컬렉션은 요청 단위로 적재돼 있어, 방금 바꾼 결과를 보려면 비운다.
                GuestRoleResolver::flush();

                $boardRepository = app(BoardRepositoryInterface::class);

                foreach (array_keys($slugs) as $slug) {
                    $board = $boardRepository->findBySlug((string) $slug);

                    if ($board === null) {
                        continue;
                    }

                    // 봇용 화면은 비회원 권한으로 그린다 — 권한이 바뀌면 이미 만들어 둔 화면도 비워야 옛 본문이 남지 않는다
                    $this->invalidateBoardScreens((string) $slug);
                    $this->syncBoardSitemapIndex($board);
                }
            } catch (\Throwable $e) {
                Log::warning('[SEO] Board sitemap resync on role permission change failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * 게시판 복사(1.3.4)가 끝나면 복사본 게시판의 봇용 화면 캐시를 비우고 사이트맵 색인을 맞춥니다.
     *
     * 훅은 복사가 끝난 뒤에 난다. 판정은 비회원 고정이다({@see BoardSitemapVisibility}).
     *
     * @param  mixed  ...$args  훅 인자 (원본 게시판, 복사본 게시판, 복사 범위, 복사한 수)
     * @return void 반환값 없음
     */
    public function onBoardCopied(...$args): void
    {
        // 인자: 원본 게시판, 복사본 게시판, 복사 범위, 복사한 수 — 복사본의 게시판 주소 색인을 맞춘다(설정만 복사도 같다)
        $this->onBoardReadRolesChanged($args[1] ?? null);
    }

    /**
     * 게시판 쪽에서 글 읽기·목록 권한의 역할이 바뀌었을 때 그 게시판의 봇용 화면 캐시를 비우고 사이트맵 색인을 맞춥니다.
     *
     * 훅은 저장이 확정된 뒤에 난다(권한 서비스가 커밋 뒤에 낸다). 판정은 비회원 고정이다({@see BoardSitemapVisibility}).
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 게시판)
     * @return void 반환값 없음
     */
    public function onBoardReadRolesChanged(...$args): void
    {
        $board = $args[0] ?? null;

        if (! is_object($board) || ! isset($board->slug)) {
            return;
        }

        try {
            // 비회원 역할 권한 컬렉션은 요청 단위로 적재돼 있어, 방금 바꾼 결과를 보려면 비운다.
            GuestRoleResolver::flush();

            $current = app(BoardRepositoryInterface::class)->findBySlug((string) $board->slug);

            if ($current !== null) {
                $this->invalidateBoardScreens((string) $current->slug);
                $this->syncBoardSitemapIndex($current);
            }
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board sitemap resync on board permission change failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 게시판의 사이트맵 색인을 증분 갱신합니다.
     *
     * 활성(is_active) 이며 'SEO 제공 페이지(게시판)' 토글이 켜져 있으면 색인(upsert),
     * 아니면 색인 해제(remove)한 뒤 사이트맵 재생성 잡을 디바운스 디스패치합니다.
     * 색인 규칙은 BoardSitemapContributor 의 게시판 URL 규칙과 일치해야 합니다.
     *
     * @param  mixed  $board  Board 모델
     * @return void
     */
    private function syncBoardSitemapIndex(mixed $board): void
    {
        if (! is_object($board) || ! isset($board->id) || ! isset($board->slug)) {
            return;
        }

        try {
            $indexer = app(SitemapIndexer::class);

            $visible = (bool) ($board->is_active ?? false)
                && (bool) g7_module_settings('sirsoft-board', 'seo.seo_board', true)
                // 비회원이 목록을 볼 수 없는 게시판은 사이트맵에 싣지 않는다(게시판 주소는 목록 판정 — 1.3.4).
                && BoardSitemapVisibility::listableByGuest((string) $board->slug);

            if ($visible) {
                $indexer->indexResource('board', $board->id, 'sirsoft-board', [[
                    'url' => BoardScreenUrl::list((string) $board->slug),
                    'lastmod' => $board->updated_at?->toW3cString(),
                    'changefreq' => SitemapChangeFreq::Daily->value,
                    'priority' => 0.6,
                ]]);
            } else {
                $indexer->deindexResource('board', $board->id);
            }

            GenerateSitemapJob::dispatch();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board sitemap index sync failed', [
                'error' => $e->getMessage(),
                'board_id' => is_object($board) ? ($board->id ?? null) : null,
            ]);
        }
    }

    /**
     * 게시판이 존재하고 활성 상태인지 확인합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return bool 활성 게시판이면 true
     */
    private function isBoardActive(string $slug): bool
    {
        if ($slug === '') {
            return false;
        }

        $board = app(BoardRepositoryInterface::class)->findBySlug($slug);

        return $board !== null && (bool) $board->is_active;
    }

    /**
     * 글 보기의 봇 화면을 지웁니다 — 목록의 쪽 번호가 붙은 주소(`?page=2`)까지.
     *
     * 목록의 글 링크는 지금 쿼리를 이어 붙이므로 같은 글이 여러 주소로 저장된다. 정확한 주소만 지우면 지우거나 옮긴 글의
     * 옛 본문이 그 주소로 계속 나간다.
     *
     * @param  SeoCacheManagerInterface  $cache  봇 화면 캐시
     * @param  string  $slug  게시판 슬러그
     * @param  int  $postId  게시글 ID
     * @return void 반환값 없음
     */
    private function invalidatePostScreen(SeoCacheManagerInterface $cache, string $slug, int $postId): void
    {
        $path = BoardScreenUrl::defaultPath(BoardScreenUrl::POST, ['slug' => $slug, 'id' => $postId]);
        $cache->invalidateByUrl($path);
        $cache->invalidateByUrl($path.'?*');
    }

    /**
     * 게시글 변경과 관련된 SEO 캐시를 무효화합니다.
     *
     * 해당 게시판의 캐시만 선별 무효화합니다 (다른 게시판 캐시는 유지).
     *
     * @param  array  $args  훅 인자 배열
     * @return void
     */
    private function invalidateRelatedCaches(array $args): void
    {
        $post = $args[0] ?? null;
        $slug = $args[1] ?? null;

        try {
            $cache = app(SeoCacheManagerInterface::class);

            // 해당 게시글 상세 페이지 캐시 무효화
            if ($post && isset($post->id) && $slug) {
                $this->invalidatePostScreen($cache, (string) $slug, (int) $post->id);
            }

            // 해당 게시판의 목록 페이지만 무효화 (다른 게시판은 유지) — 쪽 변종(`?page=2`)까지
            if ($slug) {
                $listPath = BoardScreenUrl::defaultPath(BoardScreenUrl::LIST, ['slug' => $slug]);
                $cache->invalidateByUrl($listPath);
                $cache->invalidateByUrl($listPath.'?*');
            }

            // 홈 페이지 캐시 무효화 (최근 게시글 등이 표시될 수 있음)
            $cache->invalidateByLayout('home');

            // 검색 결과 페이지 캐시 무효화
            $cache->invalidateByLayout('search/index');

            // Sitemap 캐시 무효화
            app(CacheInterface::class)->forget('seo.sitemap');

            Log::debug('[SEO] Board post cache invalidated', [
                'post_id' => $post->id ?? null,
                'board_slug' => $slug,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board post cache invalidation failed', [
                'error' => $e->getMessage(),
                'post_id' => is_object($post) ? ($post->id ?? null) : null,
            ]);
        }
    }
}
