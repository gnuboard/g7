<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\HookManager;
use App\Jobs\GenerateSitemapJob;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Seo\SeoCacheRegenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Sirsoft\Board\Enums\ReportStatus;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Module;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Services\ReportService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 이동·복사의 공개 훅과 후속 처리 (활동 로그·새글 모음·사이트맵·SEO 캐시·신고 처리·영구 삭제)
 */
#[Group('board')]
class PostRelocationSideEffectsTest extends BoardTestCase
{
    use BuildsPostRelocation;

    /**
     * 두 게시판을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation();
    }

    /**
     * 이동 훅은 요청당·원글마다 한 번씩 정해진 인자로 불린다.
     *
     * @scenario case=move_hooks
     *
     * @effects relocate_fires_public_hooks
     *
     * @return void 반환값 없음
     */
    public function test_move_hooks_fire_with_documented_arguments(): void
    {
        $seed = $this->seedBundle();
        $other = $this->createTestPost();
        $before = $this->spyHook('sirsoft-board.post.before_relocate');
        $commit = $this->spyHook('sirsoft-board.post.before_move_commit');
        $after = $this->spyHook('sirsoft-board.post.after_move');
        $done = $this->spyHook('sirsoft-board.post.after_relocate');

        $this->relocate('move', [$seed['root'], $other])->assertOk();

        $this->assertSame([[$this->board->slug, 'move', [$seed['root'], $other], [$this->target->id]]], $before->getArrayCopy());
        $this->assertCount(2, $commit);
        $this->assertSame([$this->board->id, $this->target->id], [$commit[0][1]->id, $commit[0][2]->id]);
        $this->assertCount(2, $after);
        [$post, $from, $to, $context] = $after[0];
        $this->assertSame([$seed['root'], $this->board->slug, $this->target->slug], [$post->id, $from, $to]);
        $this->assertEqualsCanonicalizing([$seed['root'], $seed['reply'], $seed['deletedReply']], $context['post_ids']);
        $this->assertEqualsCanonicalizing([$seed['comment'], $seed['child'], $seed['deletedComment']], $context['comment_ids']);
        $this->assertCount(1, $done);
        $this->assertSame(2, $done[0][2][0]['affected_count']);
    }

    /**
     * 복사 훅은 글·댓글·첨부의 원본 번호 → 복사본 번호 대응표를 준다.
     *
     * @scenario case=copy_hooks
     *
     * @effects relocate_fires_public_hooks
     *
     * @return void 반환값 없음
     */
    public function test_copy_hook_carries_id_maps(): void
    {
        $seed = $this->seedBundle();
        $commit = $this->spyHook('sirsoft-board.post.before_copy_commit');
        $after = $this->spyHook('sirsoft-board.post.after_copy');

        $this->relocate('copy', [$seed['root']])->assertOk();

        $this->assertCount(1, $commit);
        $this->assertCount(1, $after);
        [$copy, $source, $from, $to, $context] = $after[0];
        $this->assertSame([$seed['root'], $this->board->slug, $this->target->slug], [$source->id, $from, $to]);
        $this->assertSame($copy->id, $context['post_id_map'][$seed['root']]);
        $this->assertSame([$seed['root'], $seed['reply']], array_keys($context['post_id_map']));
        $this->assertSame([$seed['comment'], $seed['child']], array_keys($context['comment_id_map']));
        $this->assertSame([$seed['media']->id, $seed['file']->id], array_keys($context['attachment_id_map']));
    }

    /**
     * 커밋 전 훅에서 던진 예외는 그 묶음만 되돌린다.
     *
     * @scenario case=commit_hook_throws
     *
     * @effects relocate_commit_hook_can_roll_back
     *
     * @return void 반환값 없음
     */
    public function test_exception_in_commit_hook_rolls_back_the_bundle(): void
    {
        $bad = $this->createTestPost();
        $good = $this->createTestPost();
        foreach (['before_move_commit', 'before_copy_commit'] as $hook) {
            HookManager::addAction("sirsoft-board.post.{$hook}", function ($post, ...$rest) use ($bad): void {
                if (in_array($bad, [$post->id, $rest[0]->id ?? null], true)) {
                    throw new \RuntimeException('확장이 거절');
                }
            }, 10);
        }

        $this->relocate('copy', [$bad, $good])->assertOk()->assertJsonPath('data.targets.0.affected_ids', [$good])->assertJsonPath('data.targets.0.skipped.0.reason', 'error');
        $this->assertSame(1, DB::table('board_posts')->where('board_id', $this->target->id)->count());
        $this->relocate('move', [$bad, $good])->assertOk()->assertJsonPath('data.targets.0.affected_ids', [$good]);
        $this->assertSame($this->board->id, (int) DB::table('board_posts')->where('id', $bad)->value('board_id'));
    }

    /**
     * 활동 로그가 원글마다 한 건씩 남고, 복사는 복사본에 원본 번호와 함께 남는다.
     *
     * @scenario case=activity_log
     *
     * @effects relocate_writes_activity_log
     *
     * @return void 반환값 없음
     */
    public function test_activity_log_is_written(): void
    {
        $seed = $this->seedBundle();
        $max = (int) DB::table('activity_logs')->max('id');
        $this->relocate('copy', [$seed['root']])->assertOk();
        $this->relocate('move', [$seed['root']])->assertOk();

        $logs = DB::table('activity_logs')->where('id', '>', $max)->whereIn('action', ['post.move', 'post.copy'])->orderBy('id')->get();
        $this->assertSame(['post.copy', 'post.move'], $logs->pluck('action')->all());
        $copy = json_decode($logs[0]->properties, true);
        $this->assertSame([$seed['root'], $this->board->slug, $this->target->slug, 2], [$copy['source_post_id'], $copy['source_slug'], $copy['slug'], $copy['bundle_posts']]);
        $this->assertSame($seed['root'], (int) $logs[1]->loggable_id);
    }

    /**
     * 이동·복사는 글쓴이에게도 관리자에게도 알림을 보내지 않는다.
     *
     * @scenario case=no_notification
     *
     * @effects relocate_sends_no_notification
     *
     * @return void 반환값 없음
     */
    public function test_relocation_sends_no_notification(): void
    {
        $hooks = collect((new Module)->getNotificationDefinitions())->pluck('hooks')->flatten()->filter()->values();
        $this->assertContains('sirsoft-board.post.after_create', $hooks->all(), '알림 정의의 훅 목록을 실제로 읽었다');
        $this->assertSame([], $hooks->filter(fn (string $hook) => preg_match('/_(move|copy|relocate)(_|$)/', $hook) === 1)->values()->all());

        Notification::fake();
        $seed = $this->seedBundle();
        $this->relocate('copy', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->relocate('move', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        Notification::assertNothingSent();
    }

    /**
     * 사이트맵 색인이 새 주소를 가리키고 두 게시판의 봇 화면 캐시가 지워진다.
     *
     * @scenario case=search_surfaces
     *
     * @effects relocate_updates_sitemap_and_caches
     *
     * @return void 반환값 없음
     */
    public function test_sitemap_and_bot_cache_follow_the_move(): void
    {
        $this->grantGuestReadOn($this->target->slug);
        $id = $this->createTestPost();
        $cache = app(SeoCacheManagerInterface::class);
        $urls = ["/board/{$this->board->slug}/{$id}", "/board/{$this->board->slug}/{$id}?page=2", "/board/{$this->board->slug}", "/board/{$this->target->slug}", "/board/{$this->target->slug}?page=2"];
        foreach ($urls as $url) {
            $cache->putWithLayout($url, 'ko', '<html>옛 화면</html>', 'board/show');
        }
        $neighbor = "/board/{$this->board->slug}/{$id}0?page=2";
        $cache->putWithLayout($neighbor, 'ko', '<html>다른 글</html>', 'board/show');

        $this->relocate('move', [$id])->assertOk();

        foreach ($urls as $url) {
            $this->assertNull($cache->get($url, 'ko'), $url);
        }
        $this->assertNotNull($cache->get($neighbor, 'ko'), '번호가 앞부분만 같은 다른 글은 그대로 둔다');
        $indexed = DB::table('sitemap_urls')->where('resource_type', 'board_post')->where('resource_id', $id)->pluck('loc')->all();
        $this->assertCount(1, $indexed);
        $this->assertStringEndsWith("/board/{$this->target->slug}/{$id}", $indexed[0]);
    }

    /**
     * 글을 지우거나 블라인드하거나 댓글이 바뀌면 쪽 번호가 붙은 글 주소의 봇 화면도 지워진다.
     *
     * @scenario case=post_address_variants
     *
     * @effects post_change_clears_bot_cache_variants
     *
     * @return void 반환값 없음
     */
    public function test_post_address_variants_are_cleared_on_every_change(): void
    {
        $cache = app(SeoCacheManagerInterface::class);
        $id = $this->createTestPost();
        $comment = Comment::findOrFail($this->createTestComment($id, ['content' => '댓글']));
        $post = Post::findOrFail($id);
        $url = "/board/{$this->board->slug}/{$id}?page=2";

        foreach (['post.after_delete' => $post, 'post.after_blind' => $post, 'comment.after_blind' => $comment] as $hook => $model) {
            $cache->putWithLayout($url, 'ko', '<html>옛 화면</html>', 'board/show');
            HookManager::doAction('sirsoft-board.'.$hook, $model, $this->board->slug);
            $this->assertNull($cache->get($url, 'ko'), $hook);
        }
    }

    /**
     * 글을 여럿 옮겨도 사이트맵은 한 번만 다시 쓰고 봇 화면을 미리 그리지 않는다 (대기열 없이 도는 사이트에서 요청이 끊기지 않게).
     *
     * @scenario case=many_posts
     *
     * @effects relocate_regenerates_sitemap_once
     *
     * @return void 반환값 없음
     */
    public function test_many_posts_regenerate_the_sitemap_once(): void
    {
        $this->mock(SeoCacheRegenerator::class)->shouldNotReceive('renderAndCache');
        Queue::fake([GenerateSitemapJob::class]);
        $ids = [$this->createTestPost(), $this->createTestPost(), $this->createTestPost()];

        $this->relocate('move', $ids)->assertOk()->assertJsonPath('data.targets.0.affected_count', 3);
        Queue::assertPushed(GenerateSitemapJob::class, 1);
    }

    /**
     * 옮긴 글의 신고를 처리할 수 있다 (신고 처리는 신고 행의 게시판으로 대상을 찾는다).
     *
     * @scenario case=reported_post
     *
     * @effects relocate_keeps_report_processing
     *
     * @return void 반환값 없음
     */
    public function test_reports_of_a_moved_post_can_be_processed(): void
    {
        $seed = $this->seedBundle();
        $this->relocate('move', [$seed['root']])->assertOk();
        $reportId = (int) DB::table('boards_reports')->where('target_type', 'post')->where('target_id', $seed['root'])->value('id');

        $this->actingAs($this->mover);
        app(ReportService::class)->updateReportStatus($reportId, ['status' => ReportStatus::Suspended->value]);

        $this->assertSame('blinded', DB::table('board_posts')->where('id', $seed['root'])->value('status'));
    }

    /**
     * 글을 영구 삭제하면 이동 기록도 지워진다.
     *
     * @scenario case=purged_post
     *
     * @effects relocate_history_removed_with_post
     *
     * @return void 반환값 없음
     */
    public function test_purging_a_post_removes_its_history(): void
    {
        $seed = $this->seedBundle();
        $this->relocate('move', [$seed['root']])->assertOk();
        $this->assertSame(3, DB::table('board_post_relocations')->count());

        app(PostService::class)->purgePostsWithReplies($this->target->id, [$seed['root'], $seed['reply'], $seed['deletedReply']]);

        $this->assertSame(0, DB::table('board_post_relocations')->count());
    }
}
