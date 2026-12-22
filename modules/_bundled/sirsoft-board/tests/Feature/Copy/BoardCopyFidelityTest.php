<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Copy;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\HookManager;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Sirsoft\Board\Jobs\CopyBoardPostsJob;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 글 포함 복사가 글의 주인 정보를 그대로 옮기고, 훅·기록을 정해진 횟수만 남기는지 검증합니다.
 *
 * @scenario board-copy-with-posts
 */
class BoardCopyFidelityTest extends ModuleTestCase
{
    private const PREFIX = 'cpf-';

    private User $admin;

    /**
     * 지난 실행의 잔여를 지우고 관리자·sync 큐를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $old = DB::table('boards')->where('slug', 'like', self::PREFIX.'%')->pluck('id');
        DB::table('board_comments')->whereIn('board_id', $old)->delete();
        DB::table('board_posts')->whereIn('board_id', $old)->delete();
        DB::table('board_copy_jobs')->where('source_board_slug', 'like', self::PREFIX.'%')->delete();
        DB::table('permissions')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('boards')->whereIn('id', $old)->delete();

        BoardType::firstOrCreate(['slug' => 'default'], ['name' => ['ko' => '기본', 'en' => 'Default'], 'is_active' => true, 'is_default' => true]);
        config(['queue.default' => 'sync']);

        $this->admin = $this->createAdminUser(['sirsoft-board.boards.read', 'sirsoft-board.boards.create', 'sirsoft-board.boards.update', 'sirsoft-board.boards.delete']);
        $this->actingAs($this->admin);
    }

    /**
     * 원본 게시판을 만듭니다.
     *
     * @param  string  $slug  슬러그
     * @param  array<string, mixed>  $attributes  덮어쓸 설정
     * @return Board 게시판
     */
    private function source(string $slug, array $attributes = []): Board
    {
        return app(BoardService::class)->createBoard($attributes + [
            'slug' => $slug, 'name' => ['ko' => '원본', 'en' => 'Source'], 'type' => 'default', 'use_reply' => true,
            'use_comment' => true, 'board_manager_ids' => [$this->admin->uuid],
        ]);
    }

    /**
     * 원본에 글을 넣습니다.
     *
     * @param  Board  $board  게시판
     * @param  array<string, mixed>  $attributes  덮어쓸 값
     * @return int 글 ID
     */
    private function addPost(Board $board, array $attributes): int
    {
        return DB::table('board_posts')->insertGetId($attributes + [
            'board_id' => $board->id, 'title' => '글', 'content' => '본문', 'content_mode' => 'text', 'ip_address' => '192.0.2.1',
            'status' => 'published', 'trigger_type' => 'user', 'depth' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * 복사 모드로 저장하고 복사본을 돌려줍니다.
     *
     * @param  Board  $source  원본
     * @param  string  $slug  복사본 슬러그
     * @return Board 복사본
     */
    private function copyWithPosts(Board $source, string $slug): Board
    {
        $form = $this->getJson("/api/modules/sirsoft-board/admin/boards/form-data?copy_id={$source->id}&copy_mode=with_posts")->assertOk()->json('data');
        $this->postJson('/api/modules/sirsoft-board/admin/boards', ['slug' => $slug, 'copy_mode' => 'with_posts'] + $form)->assertStatus(201);

        return Board::where('slug', $slug)->firstOrFail();
    }

    /**
     * 회원·비회원 글과 댓글의 작성자, IP, 비회원 비밀번호, 작성 시각을 그대로 옮기고, 이동 기록은 남기지 않는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects with_posts_keeps_author_identity
     *
     * @return void 반환값 없음
     */
    public function test_author_ip_guest_identity_and_dates_are_kept(): void
    {
        $member = User::factory()->create();
        $source = $this->source(self::PREFIX.'who');
        $written = now()->subDays(3)->startOfSecond();
        $memberPost = $this->addPost($source, ['title' => '회원 글', 'user_id' => $member->id, 'ip_address' => '192.0.2.7', 'created_at' => $written]);
        $this->addPost($source, ['title' => '손님 글', 'author_name' => '지나가던손님', 'password' => Hash::make('guest-1234'), 'ip_address' => '192.0.2.8']);
        DB::table('board_comments')->insert([
            'board_id' => $source->id, 'post_id' => $memberPost, 'user_id' => $member->id, 'content' => '회원 댓글', 'status' => 'published',
            'trigger_type' => 'user', 'depth' => 0, 'ip_address' => '192.0.2.9', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $relocations = DB::table('board_post_relocations')->count();

        $target = $this->copyWithPosts($source, self::PREFIX.'who-dst');

        $rows = DB::table('board_posts')->where('board_id', $target->id)->get()->keyBy('title');
        $this->assertSame((int) $member->id, (int) $rows['회원 글']->user_id);
        $this->assertSame('192.0.2.7', $rows['회원 글']->ip_address);
        $this->assertSame($written->toDateTimeString(), (string) $rows['회원 글']->created_at);
        $this->assertNull($rows['손님 글']->user_id);
        $this->assertSame('지나가던손님', $rows['손님 글']->author_name);
        $this->assertSame('192.0.2.8', $rows['손님 글']->ip_address);
        $this->assertTrue(Hash::check('guest-1234', (string) $rows['손님 글']->password), '비회원이 복사본에서도 자기 글을 고칠 수 있다');
        $comment = DB::table('board_comments')->where('board_id', $target->id)->sole();
        $this->assertSame([(int) $member->id, '192.0.2.9'], [(int) $comment->user_id, $comment->ip_address]);
        $this->assertSame($relocations, DB::table('board_post_relocations')->count(), '게시판 복사는 글 이동·복사 기록을 남기지 않는다');
    }

    /**
     * 글 묶음마다 `post.before_copy_commit` 이 한 번, 게시판 복사 완료 훅은 끝에 한 번 난다. 묶음별 `post.after_copy` 는 내지 않는다(S16 ②).
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects with_posts_fires_hooks_once
     *
     * @return void 반환값 없음
     */
    public function test_copy_hooks_fire_once_per_bundle_and_once_per_board(): void
    {
        $source = $this->source(self::PREFIX.'hook');
        $root = $this->addPost($source, ['title' => '원글', 'user_id' => $this->admin->id]);
        $this->addPost($source, ['title' => '답변', 'user_id' => $this->admin->id, 'parent_id' => $root, 'depth' => 1]);
        $this->addPost($source, ['title' => '둘째 원글', 'user_id' => $this->admin->id]);

        $posts = [];
        $boards = [];
        $after = 0;
        HookManager::addAction('sirsoft-board.post.before_copy_commit', function ($copy, $original) use (&$posts): void {
            $posts[] = $original->title;
        });
        HookManager::addAction('sirsoft-board.post.after_copy', function () use (&$after): void {
            $after++;
        });
        HookManager::addAction('sirsoft-board.board.after_copy', function ($from, $to, $mode, $counts) use (&$boards): void {
            $boards[] = [(int) $from->id, (int) $to->id, $mode, $counts['posts'] ?? null];
        });

        $target = $this->copyWithPosts($source, self::PREFIX.'hook-dst');

        sort($posts);
        $this->assertSame(['둘째 원글', '원글'], $posts, '답변은 원글 묶음에 들어 따로 나지 않는다');
        $this->assertSame(0, $after, '글마다 도는 뒷일은 작업이 끝에 한 번 한다');
        $this->assertSame([[(int) $source->id, (int) $target->id, 'with_posts', 3]], $boards);
    }

    /**
     * 「사용 안 함」 게시판을 복사하면 완료된 뒤에도 폼 값대로 사용 안 함이다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects inactive_source_copy_stays_inactive
     *
     * @return void 반환값 없음
     */
    public function test_copy_of_inactive_board_completes_and_stays_inactive(): void
    {
        $source = $this->source(self::PREFIX.'off', ['is_active' => false]);
        $this->addPost($source, ['title' => '꺼진 게시판 글', 'user_id' => $this->admin->id]);

        $target = $this->copyWithPosts($source, self::PREFIX.'off-dst');

        $this->assertSame(BoardCopyJob::STATUS_COMPLETED, BoardCopyJob::where('target_board_id', $target->id)->sole()->status);
        $this->assertFalse((bool) $target->is_active);
        $this->assertSame(1, DB::table('board_posts')->where('board_id', $target->id)->count());
    }

    /**
     * 복사 작업은 복사본마다 하나만 돌고, 재시도하지 않으며, 한 시간에 끊긴다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects copy_job_is_unique_without_retry
     *
     * @return void 반환값 없음
     */
    public function test_copy_job_is_unique_per_target_and_never_retried(): void
    {
        $job = new CopyBoardPostsJob(11, 22);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame($job->uniqueId(), (new CopyBoardPostsJob(99, 22))->uniqueId(), '작업 번호가 달라도 복사본이 같으면 같은 키다');
        $this->assertNotSame($job->uniqueId(), (new CopyBoardPostsJob(11, 23))->uniqueId());
        $this->assertSame([1, 3600, true], [$job->tries, $job->timeout, $job->failOnTimeout]);
    }
}
