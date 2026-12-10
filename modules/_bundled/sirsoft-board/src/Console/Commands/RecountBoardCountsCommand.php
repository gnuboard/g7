<?php

namespace Modules\Sirsoft\Board\Console\Commands;

use Illuminate\Console\Command;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;

/**
 * 게시판 집계 컬럼(posts_count·comments_count) 전수 재집계 커맨드
 *
 * 세는 기준이 「살아 있는 행」에서 「공개 원글·공개 댓글」로 바뀌었다(전수조사 ⑥) —
 * 기존 사이트의 컬럼 값은 옛 기준으로 구워져 있으므로 한 번 다시 세야 게시판 목록의 글 수와
 * 인기 게시판 순위가 화면에서 셀 수 있는 수와 맞는다. 업그레이드 스텝이 1회 실행하고,
 * 운영자가 값이 어긋났다고 판단할 때 손으로도 실행한다.
 *
 * 게시판 단위로 `chunkById` 순회한다 — 게시판 수는 운영자가 만든 수만큼이지만, 재계산 쿼리가
 * 게시판마다 2회 나가므로 메모리에 전량을 들고 있지 않는다.
 *
 * @example php artisan sirsoft-board:recount
 * @example php artisan sirsoft-board:recount --dry-run
 */
class RecountBoardCountsCommand extends Command
{
    /**
     * 커맨드 이름 및 시그니처
     *
     * @var string
     */
    protected $signature = 'sirsoft-board:recount
                            {--dry-run : 저장하지 않고 바뀔 값만 확인}
                            {--board= : 게시판 슬러그 하나만 재집계}';

    /**
     * 커맨드 설명
     *
     * @var string
     */
    protected $description = '게시판의 글 수·댓글 수를 공개 글 기준으로 다시 셉니다.';

    /**
     * @param  BoardRepositoryInterface  $boardRepository  게시판 Repository
     */
    public function __construct(
        private readonly BoardRepositoryInterface $boardRepository
    ) {
        parent::__construct();
    }

    /**
     * 커맨드 실행
     *
     * @return int 종료 코드 (0 성공)
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $slug = $this->option('board');

        $query = Board::query()->select(['id', 'slug', 'posts_count', 'comments_count']);

        if ($slug !== null && $slug !== '') {
            $query->where('slug', $slug);
        }

        $changed = 0;
        $total = 0;
        $rows = [];

        $query->chunkById(100, function ($boards) use (&$changed, &$total, &$rows, $dryRun) {
            foreach ($boards as $board) {
                $total++;

                $beforePosts = (int) $board->posts_count;
                $beforeComments = (int) $board->comments_count;

                if ($dryRun) {
                    $afterPosts = $this->countPublishedRootPosts((int) $board->id);
                    $afterComments = $this->countPublishedComments((int) $board->id);
                } else {
                    $afterPosts = $this->boardRepository->recalculatePostsCount((int) $board->id);
                    $afterComments = $this->boardRepository->recalculateCommentsCount((int) $board->id);
                }

                if ($beforePosts === $afterPosts && $beforeComments === $afterComments) {
                    continue;
                }

                $changed++;
                $rows[] = [$board->slug, "{$beforePosts} → {$afterPosts}", "{$beforeComments} → {$afterComments}"];
            }
        });

        if ($rows !== []) {
            $this->table([
                __('sirsoft-board::messages.console.recount.headers.board'),
                __('sirsoft-board::messages.console.recount.headers.posts'),
                __('sirsoft-board::messages.console.recount.headers.comments'),
            ], $rows);
        }

        $this->info(__(
            $dryRun
                ? 'sirsoft-board::messages.console.recount.dry_run_done'
                : 'sirsoft-board::messages.console.recount.done',
            ['total' => $total, 'changed' => $changed]
        ));

        return self::SUCCESS;
    }

    /**
     * 공개 원글 수를 셉니다 (dry-run 용 — 저장하지 않는 같은 기준).
     *
     * @param  int  $boardId  게시판 ID
     * @return int 공개 원글 수
     */
    private function countPublishedRootPosts(int $boardId): int
    {
        return \Modules\Sirsoft\Board\Models\Post::where('board_id', $boardId)
            ->whereNull('deleted_at')
            ->whereNull('parent_id')
            ->where('status', \Modules\Sirsoft\Board\Enums\PostStatus::Published->value)
            ->count();
    }

    /**
     * 공개 댓글 수를 셉니다 (dry-run 용 — 저장하지 않는 같은 기준).
     *
     * @param  int  $boardId  게시판 ID
     * @return int 공개 댓글 수
     */
    private function countPublishedComments(int $boardId): int
    {
        return \Modules\Sirsoft\Board\Models\Comment::where('board_id', $boardId)
            ->whereNull('deleted_at')
            ->where('status', \Modules\Sirsoft\Board\Enums\PostStatus::Published->value)
            ->count();
    }
}
