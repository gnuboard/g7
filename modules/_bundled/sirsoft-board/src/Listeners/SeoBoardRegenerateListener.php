<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Enums\SitemapChangeFreq;
use App\Jobs\GenerateSitemapJob;
use App\Seo\SeoCacheRegenerator;
use App\Seo\SitemapIndexer;
use App\Support\GuestRoleResolver;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Support\BoardScreenUrl;
use Modules\Sirsoft\Board\Support\BoardSitemapVisibility;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;

/**
 * 게시판 SEO 의 무거운 후속 작업 리스너 (큐)
 *
 * 캐시 비우기와 게시판 행 하나의 색인 갱신은 {@see SeoBoardCacheListener} 가 저장한 요청 안에서 sync 로 하고,
 * 이 리스너는 시간이 걸리는 두 가지만 큐에서 맡는다.
 *
 * - 게시글 생성·수정·블라인드·복구 후 상세 페이지 SEO 캐시를 미리 다시 그린다.
 * - 게시판 활성 상태가 바뀌면 그 게시판 게시글 수천 건의 사이트맵 색인을 맞춘다.
 *
 * 큐 작업은 커밋 뒤에 돌기 때문에 같은 훅에서 비우기가 먼저 끝난 뒤에 실행된다. 재활성 재색인은 대기 중에
 * 게시판이 다시 비활성·삭제될 수 있으므로 매번 현재 게시판 상태로 판정한다.
 */
class SeoBoardRegenerateListener implements HookListenerInterface
{
    /**
     * 게시판 재활성화 시 게시글 사이트맵을 한 번에 색인하는 묶음 크기
     */
    private const REINDEX_BATCH_SIZE = 1000;

    /**
     * 구독할 훅 목록 반환 (sync 미선언 — 큐로 실행)
     *
     * @return array 훅 이름 → 메서드/우선순위 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-board.post.after_create' => [
                'method' => 'onPostChange',
                'priority' => 20,
            ],
            'sirsoft-board.post.after_update' => [
                'method' => 'onPostChange',
                'priority' => 20,
            ],
            // 관리자 블라인드·복구는 after_update 가 아니라 이 두 훅을 발화한다 — 상세 캐시를 바뀐 상태로 다시 그린다.
            'sirsoft-board.post.after_blind' => [
                'method' => 'onPostChange',
                'priority' => 20,
            ],
            'sirsoft-board.post.after_restore' => [
                'method' => 'onPostChange',
                'priority' => 20,
            ],
            // 글 이동·복사(after_move·after_copy)는 구독하지 않는다 — 한 요청이 100개까지 다루는데 화면 하나를 언어 수만큼
            // 그리는 데 십여 초가 걸려, 대기열 없이(sync) 도는 사이트에서 요청이 끊긴다. 옛·새 주소의 캐시는
            // SeoBoardCacheListener 가 지우고 새 화면은 다음 봇 방문이 그린다
            'sirsoft-board.board.after_update' => [
                'method' => 'onBoardUpdate',
                'priority' => 20,
            ],
            // 비회원 읽기 권한이 바뀌면 그 게시판 글 수천 건의 색인이 통째로 달라진다.
            // 게시판 행 하나는 SeoBoardCacheListener 가 요청 안에서 맞춘다.
            'core.role.after_sync_permissions' => [
                'method' => 'onRolePermissionsSynced',
                'priority' => 20,
            ],
            // 게시판 수정 화면·일괄 적용이 글 읽기 권한의 역할을 바꿨을 때 — 코어 역할 관리 경로와 같은 처리를 한다.
            'sirsoft-board.permissions.read_roles_changed' => [
                'method' => 'onBoardReadRolesChanged',
                'priority' => 20,
            ],
            // 글 포함 복사(1.3.3)가 끝나면 복사본 게시판의 글 색인을 한 번에 맞추고 사이트맵을 한 번 다시 만든다(S16)
            'sirsoft-board.board.after_copy' => [
                'method' => 'onBoardCopied',
                'priority' => 20,
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리
    }

    /**
     * 게시글이 바뀐 뒤 상세 페이지 SEO 캐시를 다시 그립니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Post 모델, 두 번째: 게시판 slug)
     * @return void 반환값 없음
     */
    public function onPostChange(...$args): void
    {
        $post = $args[0] ?? null;
        $slug = $args[1] ?? null;

        if (! $post || ! isset($post->id) || ! $slug) {
            return;
        }

        // 큐가 sync 면 이 메서드는 글을 저장한 요청 안에서 돈다. 화면 하나를 언어 수만큼 그리는 데 글마다
        // 20초 남짓 걸려(언어 3개 실측) 글쓰기·일괄 블라인드가 그만큼 멈췄다(2건 블라인드 65초). 낡은 캐시는
        // SeoBoardCacheListener 가 이미 지웠으므로 미리 그리지 않고 다음 봇 방문이 그리게 둔다(글 이동·복사와 같다)
        if (config('queue.default') === 'sync') {
            return;
        }

        try {
            $regenerator = app(SeoCacheRegenerator::class);
            $url = BoardScreenUrl::defaultPath(BoardScreenUrl::POST, ['slug' => $slug, 'id' => $post->id]);
            $regenerator->renderAndCache($url);

            Log::debug('[SEO] Board post detail cache regenerated', [
                'post_id' => $post->id,
                'url' => $url,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board post detail cache regeneration failed', [
                'error' => $e->getMessage(),
                'post_id' => $post->id ?? null,
            ]);
        }
    }

    /**
     * 게시판 활성 상태 변화에 맞춰 그 게시판 게시글들의 사이트맵 색인을 맞춥니다.
     *
     * - 비활성: 게시글 색인을 모두 제거 (삭제글 포함 전체 ID 를 청크로 순회)
     * - 비활성 → 활성 전환: 공개 게시글(게시 상태·비밀글 아님)만 다시 색인
     * 활성 상태가 그대로면 게시글 색인은 건드리지 않는다(게시판 정보 수정마다 전량 재색인 방지).
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Board 모델, 두 번째: 변경 데이터, 세 번째: 수정 전 스냅샷)
     * @return void 반환값 없음
     */
    public function onBoardUpdate(...$args): void
    {
        $board = $args[0] ?? null;
        $snapshot = $args[2] ?? null;

        if (! is_object($board) || ! isset($board->id) || ! isset($board->slug)) {
            return;
        }

        $isActive = (bool) ($board->is_active ?? false);
        $wasActive = is_array($snapshot) && array_key_exists('is_active', $snapshot)
            ? (bool) $snapshot['is_active']
            : null;

        try {
            if (! $isActive) {
                $this->deindexBoardPosts((int) $board->id);

                GenerateSitemapJob::dispatch();

                return;
            }

            // 활성 유지(또는 스냅샷 없음)는 게시글 색인 변화 없음
            if ($wasActive !== false) {
                return;
            }

            // 비회원이 읽을 수 없는 게시판은 다시 켜도 글 주소를 싣지 않는다 — 게시판 주소와 글 단위
            // 색인이 쓰는 것과 같은 판정이다({@see BoardSitemapVisibility}). 이 자리만 판정이 없으면
            // 회원 전용 게시판을 껐다 켠 순간 그 글 주소가 사이트맵에 실린다.
            if (BoardSitemapVisibility::readableByGuest((string) $board->slug)) {
                $this->reindexBoardPosts($board);
            }

            GenerateSitemapJob::dispatch();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board posts sitemap index sync failed', [
                'error' => $e->getMessage(),
                'board_id' => $board->id,
            ]);
        }
    }

    /**
     * 비회원 읽기 권한이 바뀐 게시판의 게시글 사이트맵 색인을 맞춥니다.
     *
     * 권한을 잃으면 그 게시판 글 색인을 모두 걷고, 얻으면 공개 게시글만 다시 색인한다.
     * 판정은 비회원 고정이다({@see BoardSitemapVisibility}).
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
            // 글 주소는 글 읽기, 게시판 주소는 목록 보기로 판정한다(1.3.3) — 둘 중 하나가 바뀌어도 다시 본다(결함 ⑫)
            if (preg_match('/^sirsoft-board\.([^.]+)\.posts\.(?:read|list)$/', (string) $identifier, $matches) === 1) {
                $slugs[$matches[1]] = true;
            }
        }

        if ($slugs === []) {
            return;
        }

        try {
            // 큐 작업은 요청 밖에서 돌아 적재된 비회원 권한 컬렉션이 없거나 낡아 있을 수 있다.
            GuestRoleResolver::flush();

            $boardRepository = app(BoardRepositoryInterface::class);

            foreach (array_keys($slugs) as $slug) {
                $board = $boardRepository->findBySlug((string) $slug);

                if ($board === null) {
                    continue;
                }

                $this->syncBoardPostIndex($board);
            }

            GenerateSitemapJob::dispatch();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board posts sitemap resync on role permission change failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 게시판 쪽에서 글 읽기 권한의 역할이 바뀌었을 때 그 게시판의 게시글 사이트맵 색인을 맞춥니다.
     *
     * 게시판 수정 화면과 일괄 적용은 역할-권한 행을 직접 맞추므로 코어 역할 관리의 훅이 나지 않는다.
     * 처리는 그 경로({@see onRolePermissionsSynced()})와 같다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 게시판)
     * @return void 반환값 없음
     */
    public function onBoardReadRolesChanged(...$args): void
    {
        $board = $args[0] ?? null;

        if (! is_object($board) || ! isset($board->id) || ! isset($board->slug)) {
            return;
        }

        try {
            // 큐 작업은 요청 밖에서 돌아 적재된 비회원 권한 컬렉션이 없거나 낡아 있을 수 있다.
            GuestRoleResolver::flush();

            // 넘겨받은 게시판은 권한을 바꾸기 전에 읽은 것일 수 있다 — 활성 여부는 지금 값으로 본다
            $current = app(BoardRepositoryInterface::class)->findBySlug((string) $board->slug);

            if ($current === null) {
                return;
            }

            $this->syncBoardPostIndex($current);

            GenerateSitemapJob::dispatch();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board posts sitemap resync on board permission change failed', [
                'error' => $e->getMessage(),
                'board_id' => $board->id,
            ]);
        }
    }

    /**
     * 글 포함 복사가 끝난 복사본 게시판의 글 색인을 맞춥니다 (1.3.3 S16 — 묶음마다가 아니라 끝에 한 번).
     *
     * @param  mixed  ...$args  훅 인자 (원본 게시판, 복사본 게시판, 복사 범위, 복사한 수)
     * @return void 반환값 없음
     */
    public function onBoardCopied(...$args): void
    {
        if (($args[2] ?? null) !== 'with_posts') {
            return;
        }

        $this->onBoardReadRolesChanged($args[1] ?? null);
    }

    /**
     * 게시판 하나의 게시글 사이트맵 색인을 지금의 비회원 읽기 판정에 맞춥니다.
     *
     * 꺼진 게시판이거나 비회원이 읽을 수 없으면 글 색인을 모두 걷고, 읽을 수 있으면 공개 게시글만 다시 색인한다.
     *
     * @param  mixed  $board  게시판
     * @return void 반환값 없음
     */
    private function syncBoardPostIndex(mixed $board): void
    {
        if (! (bool) ($board->is_active ?? false) || ! BoardSitemapVisibility::readableByGuest((string) $board->slug)) {
            $this->deindexBoardPosts((int) $board->id);

            return;
        }

        $this->reindexBoardPosts($board);
    }

    /**
     * 그 게시판 게시글의 사이트맵 색인을 모두 걷어냅니다.
     *
     * @param  int  $boardId  게시판 ID
     * @return void 반환값 없음
     */
    private function deindexBoardPosts(int $boardId): void
    {
        $indexer = app(SitemapIndexer::class);

        app(PostRepositoryInterface::class)->eachIdChunkByBoardId($boardId, 1000, function (array $postIds) use ($indexer) {
            $indexer->deindexResources('board_post', $postIds);
        });
    }

    /**
     * 그 게시판의 공개 게시글만 사이트맵에 다시 색인합니다.
     *
     * @param  mixed  $board  Board 모델
     * @return void 반환값 없음
     */
    private function reindexBoardPosts(mixed $board): void
    {
        if (! (bool) g7_module_settings('sirsoft-board', 'seo.seo_post_detail', true)) {
            return;
        }

        $indexer = app(SitemapIndexer::class);
        $postRepository = app(PostRepositoryInterface::class);

        // 1,000건씩 묶어 색인한다 — 글마다 색인하면 수만 건 게시판에서 큐 작업 시간 제한(60초)을
        // 넘겨 앞쪽 글만 색인된 채 실패한다(공개 글 27,000건 실측: 건별 255초 / 묶음 3초).
        $batch = [];
        // 사이트맵 생성과 같은 확장 조건(구분값 sitemap) — 사이트맵에 없는 글을 색인하지 않는다
        $extensions = PostQueryExtensions::collect(['sitemap'], ['audience' => 'user', 'board' => $board]);
        foreach ($postRepository->streamPublishedForSitemap((int) $board->id, 500, $extensions) as $post) {
            $batch[$post->id] = [[
                'url' => BoardScreenUrl::post((string) $board->slug, $post->id),
                'lastmod' => $post->updated_at?->toW3cString(),
                'changefreq' => SitemapChangeFreq::Monthly->value,
                'priority' => 0.5,
            ]];

            if (count($batch) >= self::REINDEX_BATCH_SIZE) {
                $indexer->indexResources('board_post', 'sirsoft-board', $batch);
                $batch = [];
            }
        }

        $indexer->indexResources('board_post', 'sirsoft-board', $batch);
    }
}
