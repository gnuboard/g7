<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\HookManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\AttachmentRepository;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Repositories\PostRepository;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\CommentService;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 이동 — 원글 묶음에 딸린 모든 데이터와 파일이 대상 게시판으로 간다
 */
#[Group('board')]
class AdminPostMoveTest extends BoardTestCase
{
    use BuildsPostRelocation;

    /**
     * 두 게시판과 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation();
    }

    /**
     * 글·답변글·댓글·첨부·반응·스크랩·신고·링크·새글 모음이 모두 옮겨지고 삭제된 것도 함께 간다.
     *
     * @scenario case=move_bundle
     *
     * @effects relocate_move_carries_every_row
     *
     * @return void 반환값 없음
     */
    public function test_move_carries_every_row_of_the_bundle(): void
    {
        $seed = $this->seedBundle(['is_notice' => true]);
        $before = DB::table('board_posts')->where('id', $seed['root'])->first();

        $this->relocate('move', [$seed['root']])->assertOk()
            ->assertJsonPath('data.targets.0.affected_ids', [$seed['root']])
            ->assertJsonPath('data.targets.0.skipped', []);

        foreach (['board_posts' => 3, 'board_comments' => 3, 'board_attachments' => 2, 'board_reactions' => 2, 'board_post_scraps' => 1, 'boards_reports' => 2, 'board_post_links' => 1, 'board_new' => 2] as $table => $count) {
            $this->assertSame(0, DB::table($table)->where('board_id', $this->board->id)->count(), "{$table}: 원 게시판에 남음");
            $this->assertSame($count, DB::table($table)->where('board_id', $this->target->id)->count(), "{$table}: 대상 게시판 건수");
        }

        $after = DB::table('board_posts')->where('id', $seed['root'])->first();
        $this->assertSame($before->updated_at, $after->updated_at, '이동은 수정 시각을 바꾸지 않는다');
        $this->assertSame(77, (int) $after->view_count);
        $this->assertSame(1, (int) $after->is_notice, '공지는 공지로 간다');
        $this->assertNotNull(DB::table('board_posts')->where('id', $seed['deletedReply'])->value('deleted_at'), '삭제 상태 그대로 간다');
        $this->assertSame(4, (int) DB::table('board_post_links')->where('post_id', $seed['root'])->value('click_count'));
        $this->assertSame(3, DB::table('board_post_relocations')->where('action', 'move')->where('from_board_id', $this->board->id)->count(), '답변글마다 기록이 남는다');
    }

    /**
     * 원·대상 게시판의 글 수와 댓글 수가 실제 수와 같다.
     *
     * @scenario case=move_counters
     *
     * @effects relocate_move_recounts_both_boards
     *
     * @return void 반환값 없음
     */
    public function test_move_recounts_both_boards(): void
    {
        $seed = $this->seedBundle();
        $this->relocate('move', [$seed['root']])->assertOk();

        $this->assertSame([0, 0], array_values((array) DB::table('boards')->where('id', $this->board->id)->first(['posts_count', 'comments_count'])));
        $this->assertSame([1, 2], array_values((array) DB::table('boards')->where('id', $this->target->id)->first(['posts_count', 'comments_count'])));
    }

    /**
     * 파일이 대상 게시판 폴더로 옮겨지고 본문 주소가 새 게시판을 가리켜 그대로 내려받아진다.
     *
     * @scenario case=move_files
     *
     * @effects relocate_move_relocates_files
     *
     * @return void 반환값 없음
     */
    public function test_move_relocates_files_and_rewrites_body_addresses(): void
    {
        $seed = $this->seedBundle();
        $foreign = "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachment/ForeignHash1";
        $content = DB::table('board_posts')->where('id', $seed['root'])->value('content');
        DB::table('board_posts')->where('id', $seed['root'])->update(['content' => $content.'<a href="'.$foreign.'">다른 글 파일</a>']);

        $this->relocate('move', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);

        foreach ([$seed['media'], $seed['file']] as $file) {
            $path = DB::table('board_attachments')->where('id', $file->id)->value('path');
            $this->assertStringStartsWith($this->target->slug.'/', $path);
            $this->assertTrue(Storage::disk('modules')->exists($this->diskPath($path)));
            $this->assertFalse(Storage::disk('modules')->exists($this->diskPath($file->path)), '옛 경로에 파일이 남으면 안 된다');
        }

        $post = Post::findOrFail($seed['root']);
        $newUrl = "/api/modules/sirsoft-board/boards/{$this->target->slug}/content-media/{$seed['media']->hash}";
        $this->assertStringContainsString($newUrl, $post->content);
        $this->assertSame($newUrl, $post->content_thumbnail_url);
        $this->assertStringContainsString($foreign, $post->content, '이 글이 갖지 않은 파일의 주소는 바꾸지 않는다');

        $this->actingAs($this->mover)->getJson("/api/modules/sirsoft-board/admin/board/{$this->target->slug}/posts/{$seed['root']}")->assertOk()
            ->assertJsonPath('data.attachments.0.hash', $seed['file']->hash);
        $this->grantGuestReadOn($this->target->slug);
        $this->get($newUrl)->assertOk();
    }

    /**
     * 옮긴 뒤 원 게시판을 지워도 옮긴 글의 파일이 남는다.
     *
     * @scenario case=move_then_delete_source_board
     *
     * @effects relocate_files_survive_source_board_deletion
     *
     * @return void 반환값 없음
     */
    public function test_files_survive_deleting_the_source_board(): void
    {
        $source = $this->relocationBoard($this->board->slug.'-gone');
        $postId = $this->createTestPost(['board_id' => $source->id]);
        $file = $this->relocationFile($postId, [], $source);
        $admin = $this->createAdminUser(['sirsoft-board.boards.delete', "sirsoft-board.{$source->slug}.admin.manage", "sirsoft-board.{$this->target->slug}.admin.manage"]);

        $this->actingAs($admin)->postJson("/api/modules/sirsoft-board/admin/board/{$source->slug}/posts/relocate", [
            'action' => 'move', 'ids' => [$postId], 'targets' => [['board_id' => $this->target->id]],
        ])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        app(BoardService::class)->deleteBoard($source->id);

        $path = DB::table('board_attachments')->where('id', $file->id)->value('path');
        $this->assertTrue(Storage::disk('modules')->exists($this->diskPath($path)));
        $this->assertSame(1, DB::table('board_post_relocations')->where('post_id', $postId)->whereNull('from_board_id')->count(), '원 게시판이 지워져도 기록은 남는다');
    }

    /**
     * 처리 도중 실패하면 그 묶음의 DB 와 파일이 함께 되돌아가고 나머지 묶음은 처리된다.
     *
     * @scenario case=bundle_failure
     *
     * @effects relocate_failure_rolls_back_only_that_bundle
     *
     * @return void 반환값 없음
     */
    public function test_failure_rolls_back_rows_and_files_of_that_bundle_only(): void
    {
        $bad = $this->seedBundle();
        $good = $this->createTestPost(['title' => '정상 글']);
        $failing = new class extends AttachmentRepository
        {
            public int $failOn = 0;

            /**
             * 정해 둔 첨부에서만 저장 실패를 흉내 냅니다.
             *
             * @param  int  $id  첨부 번호
             * @param  int  $boardId  대상 게시판 번호
             * @param  string  $path  새 저장 경로
             * @param  array<string, mixed>  $columns  함께 바꿀 컬럼
             * @return int 바뀐 행 수
             */
            public function relocate(int $id, int $boardId, string $path, array $columns = []): int
            {
                if ($id === $this->failOn) {
                    throw new \RuntimeException('저장 실패');
                }

                return parent::relocate($id, $boardId, $path, $columns);
            }
        };
        $failing->failOn = $bad['file']->id;
        $this->app->instance(AttachmentRepositoryInterface::class, $failing);

        $this->relocate('move', [$bad['root'], $good])->assertOk()
            ->assertJsonPath('data.targets.0.affected_ids', [$good])
            ->assertJsonPath('data.targets.0.skipped.0.id', $bad['root'])
            ->assertJsonPath('data.targets.0.skipped.0.reason', 'error');

        $this->assertSame($this->board->id, (int) DB::table('board_posts')->where('id', $bad['root'])->value('board_id'));
        foreach ([$bad['media'], $bad['file']] as $file) {
            $this->assertSame($file->path, DB::table('board_attachments')->where('id', $file->id)->value('path'));
            $this->assertTrue(Storage::disk('modules')->exists($this->diskPath($file->path)), '원래 파일이 남아 있어야 한다');
        }
        $this->assertSame([], Storage::disk('modules')->allFiles($this->diskPath($this->target->slug)), '대상 폴더에 사본이 남으면 안 된다');
    }

    /**
     * 파일이 이미 없는 옛 첨부가 있어도 글은 옮겨진다.
     *
     * @scenario case=move_missing_file
     *
     * @effects relocate_move_tolerates_missing_file
     *
     * @return void 반환값 없음
     */
    public function test_missing_file_does_not_block_the_move(): void
    {
        $seed = $this->seedBundle();
        Storage::disk('modules')->delete($this->diskPath($seed['file']->path));

        $this->relocate('move', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->assertSame($this->target->id, (int) DB::table('board_attachments')->where('id', $seed['file']->id)->value('board_id'));
    }

    /**
     * 저장소를 주던 확장이 꺼져 있으면 「없는 파일」로 보지 않고 그 묶음을 건너뛴다.
     *
     * @scenario case=disk_unavailable
     *
     * @effects relocate_stops_when_disk_unavailable
     *
     * @return void 반환값 없음
     */
    public function test_unavailable_disk_stops_the_bundle(): void
    {
        $seed = $this->seedBundle();
        DB::table('board_attachments')->where('id', $seed['file']->id)->update(['disk' => 'turned_off_disk', 'path' => $this->board->slug.'/2026/01/01/remote.txt']);

        foreach (['move', 'copy'] as $action) {
            $this->relocate($action, [$seed['root']])->assertOk()
                ->assertJsonPath('data.targets.0.affected_count', 0)
                ->assertJsonPath('data.targets.0.skipped.0.reason', 'error');
        }

        $this->assertSame($this->board->slug.'/2026/01/01/remote.txt', DB::table('board_attachments')->where('id', $seed['file']->id)->value('path'));
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $this->target->id)->count());
    }

    /**
     * 커밋 뒤 구독자 하나가 실패해도 처리한 글로 알리고 나머지 구독자는 돈다.
     *
     * @scenario case=after_hook_throws
     *
     * @effects relocate_after_hook_failure_is_isolated
     *
     * @return void 반환값 없음
     */
    public function test_failing_after_hook_does_not_report_a_skip(): void
    {
        $id = $this->createTestPost(['title' => '옮길 글']);
        $fail = function (): void {
            throw new \RuntimeException('구독자 실패');
        };
        HookManager::addAction('sirsoft-board.post.after_move', $fail, 1);
        HookManager::addAction('sirsoft-board.post.after_copy', $fail, 1);

        $this->relocate('copy', [$id])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->relocate('move', [$id])->assertOk()->assertJsonPath('data.targets.0.affected_ids', [$id])->assertJsonPath('data.targets.0.skipped', []);
        $this->assertSame(2, (int) DB::table('boards')->where('id', $this->target->id)->value('posts_count'), '뒤 순서의 글 수 갱신이 돈다');
    }

    /**
     * 답변글·댓글을 등록하는 사이 원글이 옮겨졌으면 옛 게시판에 남기지 않고 없는 글로 답한다.
     *
     * @scenario case=moved_while_replying
     *
     * @effects no_orphan_when_moved_while_replying
     *
     * @return void 반환값 없음
     */
    public function test_reply_and_comment_are_rejected_when_the_post_moved_meanwhile(): void
    {
        $id = $this->createTestPost(['title' => '원글']);
        $moved = new class extends PostRepository
        {
            /**
             * 확인과 저장 사이에 다른 게시판으로 옮겨진 상태를 흉내 냅니다.
             *
             * @param  int  $postId  게시글 ID
             * @return int|null 옮겨진 게시판 ID
             */
            public function lockedBoardId(int $postId): ?int
            {
                return parent::lockedBoardId($postId) + 1;
            }
        };
        $this->app->instance(PostRepositoryInterface::class, $moved);
        $before = [DB::table('board_posts')->count(), DB::table('board_comments')->count()];

        $caught = 0;
        foreach ([
            fn () => app(PostService::class)->createPost($this->board->slug, ['title' => '답변', 'content' => '본문', 'parent_id' => $id, 'user_id' => $this->mover->id]),
            fn () => app(CommentService::class)->createComment($this->board->slug, ['post_id' => $id, 'content' => '댓글', 'user_id' => $this->mover->id]),
        ] as $write) {
            try {
                $write();
            } catch (ModelNotFoundException) {
                $caught++;
            }
        }

        $this->assertSame(2, $caught);
        $this->assertSame($before, [DB::table('board_posts')->count(), DB::table('board_comments')->count()]);
    }
}
