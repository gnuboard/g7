<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Copy;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Contracts\Extension\StorageInterface;
use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Jobs\CopyBoardPostsJob;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\AttachmentService;
use Modules\Sirsoft\Board\Services\BoardCopyService;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 「설정과 글 데이터」 복사
 *
 * 복사는 큐 작업이 글 묶음을 50개씩 옮긴다. 이 시험은 sync 드라이버로 완주시켜 글·답변·댓글·첨부가 복사본에 생기고,
 * 숫자들이 복사본 기준으로 다시 세지며, 복사본 첨부를 지워도 원본 파일이 남는지 본다. 원본이 사라지면 실패로 정리한다.
 *
 * @scenario board-copy-with-posts
 */
class BoardCopyWithPostsTest extends ModuleTestCase
{
    private const PREFIX = 'cpw-';

    private User $admin;

    private StorageInterface $storage;

    /**
     * 지난 실행의 잔여를 지우고 관리자·sync 큐를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $old = DB::table('boards')->where('slug', 'like', self::PREFIX.'%')->pluck('id');
        DB::table('board_attachments')->whereIn('board_id', $old)->delete();
        DB::table('board_comments')->whereIn('board_id', $old)->delete();
        DB::table('board_posts')->whereIn('board_id', $old)->delete();
        DB::table('board_copy_jobs')->where('source_board_slug', 'like', self::PREFIX.'%')->delete();
        DB::table('permissions')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.groups.'.self::PREFIX.'%')->delete();
        DB::table('boards')->whereIn('id', $old)->delete();
        DB::table('board_groups')->where('slug', 'like', self::PREFIX.'%')->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        BoardType::firstOrCreate(
            ['slug' => 'default'],
            ['name' => ['ko' => '기본', 'en' => 'Default'], 'is_active' => true, 'is_default' => true]
        );

        config(['queue.default' => 'sync']);

        $this->admin = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.delete',
        ]);
        $this->actingAs($this->admin);

        $relocation = app(PostRelocationService::class);
        $this->storage = (fn () => $this->storage)->call($relocation);
    }

    /**
     * 원본 게시판(글 2묶음·답변 1·댓글 2·첨부 1·휴지통 글 1)을 만듭니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array{0: Board, 1: int, 2: string} 게시판, 원본 첨부 ID, 원본 파일 경로
     */
    private function makeSource(string $slug): array
    {
        $board = app(BoardService::class)->createBoard([
            'slug' => $slug,
            'name' => ['ko' => "복사원본 {$slug}", 'en' => "Source {$slug}"],
            'type' => 'default',
            'use_reply' => true,
            'secret_mode' => 'enabled',
            'board_manager_ids' => [$this->admin->uuid],
        ]);

        $post = fn (array $a) => DB::table('board_posts')->insertGetId($a + [
            'board_id' => $board->id, 'content' => '복사 본문입니다', 'content_mode' => 'text', 'author_name' => '작성자',
            'ip_address' => '127.0.0.1', 'is_notice' => false, 'is_secret' => false, 'status' => 'published',
            'trigger_type' => 'admin', 'view_count' => 7, 'depth' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $root = $post(['title' => '원글 하나']);
        $post(['title' => '답변', 'parent_id' => $root, 'depth' => 1]);
        $post(['title' => '비밀 원글', 'is_secret' => true]);
        $post(['title' => '휴지통 글', 'deleted_at' => now()]);

        foreach (['첫 댓글', '둘째 댓글'] as $c) {
            DB::table('board_comments')->insert([
                'board_id' => $board->id, 'post_id' => $root, 'author_name' => '댓글러', 'content' => $c, 'is_secret' => false,
                'status' => 'published', 'trigger_type' => 'admin', 'depth' => 0, 'ip_address' => '127.0.0.1',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $path = $slug.'/2026/12/21/'.Str::random(12).'.txt';
        $this->storage->put('attachments', $path, 'abc');
        $attachmentId = DB::table('board_attachments')->insertGetId([
            'board_id' => $board->id, 'post_id' => $root, 'hash' => Str::random(12), 'original_filename' => 'a.txt',
            'stored_filename' => basename($path), 'disk' => $this->storage->getDisk(), 'path' => $path,
            'mime_type' => 'text/plain', 'size' => 3, 'collection' => 'attachments', 'order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$board, $attachmentId, $path];
    }

    /**
     * 폼 데이터를 받아 새 슬러그로 복사 저장합니다.
     *
     * @param  Board  $source  원본
     * @param  string  $slug  복사본 슬러그
     * @param  string  $mode  복사 범위 (settings|with_posts)
     * @return TestResponse 응답
     */
    private function copy(Board $source, string $slug, string $mode)
    {
        $form = $this->getJson("/api/modules/sirsoft-board/admin/boards/form-data?copy_id={$source->id}&copy_mode={$mode}")
            ->assertOk()->json('data');
        $form['slug'] = $slug;
        $form['copy_mode'] = $mode;

        $res = $this->postJson('/api/modules/sirsoft-board/admin/boards', $form);

        return $res;
    }

    /**
     * 요약 API 는 복사할 양(글·묶음·댓글·첨부)과 큐 방식을 알린다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects copy_summary_reports_amounts
     *
     * @return void 반환값 없음
     */
    public function test_summary_reports_amounts(): void
    {
        [$source] = $this->makeSource(self::PREFIX.'sum');

        $res = $this->getJson("/api/modules/sirsoft-board/admin/boards/{$source->id}/copy-summary")->assertOk();
        $this->assertSame(3, $res->json('data.posts'));
        $this->assertSame(2, $res->json('data.roots'));
        $this->assertSame(2, $res->json('data.comments'));
        $this->assertSame(1, $res->json('data.attachments'));
        $this->assertTrue($res->json('data.queue_sync'));
        $this->assertTrue($res->json('data.can_copy_with_posts'));
    }

    /**
     * 글 포함 복사: 글·답변·댓글·첨부가 복사본에 생기고 휴지통 글은 빠지며 숫자는 복사본 기준으로 다시 센다.
     * 복사본 첨부 파일을 지워도 원본 파일은 남는다(수용 기준 3).
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects with_posts_copies_content_and_recounts, deleting_copy_keeps_source_files
     *
     * @return void 반환값 없음
     */
    public function test_with_posts_copies_content_and_keeps_source_files(): void
    {
        [$source, , $sourcePath] = $this->makeSource(self::PREFIX.'src');

        $this->copy($source, self::PREFIX.'dst', 'with_posts')->assertStatus(201);
        $target = Board::where('slug', self::PREFIX.'dst')->firstOrFail();

        $job = BoardCopyJob::where('target_board_id', $target->id)->firstOrFail();
        $this->assertSame('completed', $job->status);
        $this->assertEquals(['posts' => 3, 'comments' => 2, 'attachments' => 1, 'skipped' => 0], $job->counts);
        $this->assertTrue((bool) $target->fresh()->is_active);

        $titles = DB::table('board_posts')->where('board_id', $target->id)->whereNull('deleted_at')->pluck('title')->sort()->values()->all();
        $this->assertSame(['답변', '비밀 원글', '원글 하나'], $titles);
        // 휴지통 제외(8절) — 삭제 상태로 복사된 행도 없어야 한다(위 목록은 삭제 행을 거르므로 이것만으로는 가리지 못한다)
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $target->id)->where('title', '휴지통 글')->count(), '휴지통 글은 삭제 상태로도 복사되지 않는다');
        $this->assertSame(3, DB::table('board_posts')->where('board_id', $target->id)->count(), '복사본 글 행은 휴지통 글을 뺀 3건뿐');
        $reply = DB::table('board_posts')->where('board_id', $target->id)->where('title', '답변')->first();
        $root = DB::table('board_posts')->where('board_id', $target->id)->where('title', '원글 하나')->first();
        $this->assertSame((int) $root->id, (int) $reply->parent_id);
        $this->assertSame(0, (int) $root->view_count);
        $this->assertTrue((bool) DB::table('board_posts')->where('board_id', $target->id)->where('title', '비밀 원글')->value('is_secret'));
        $this->assertSame(2, DB::table('board_comments')->where('board_id', $target->id)->count());
        $this->assertSame(2, (int) $target->fresh()->posts_count); // 원글만 센다(답변 제외)
        $this->assertSame(2, (int) $target->fresh()->comments_count);

        $copyFile = DB::table('board_attachments')->where('board_id', $target->id)->first();
        $this->assertNotNull($copyFile);
        $this->assertNotSame($sourcePath, $copyFile->path);
        $this->assertStringStartsWith(self::PREFIX.'dst/', $copyFile->path);

        // 복사본 게시판을 지우면 복사본 파일만 지워지고 원본 파일은 남는다
        app(BoardService::class)->deleteBoard($target->id);
        $this->assertFalse($this->storage->exists('attachments', $copyFile->path));
        $this->assertTrue($this->storage->exists('attachments', $sourcePath));

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 글 포함 복사는 댓글 트리(대댓글의 부모)·본문 미디어·추가 항목 값·링크까지 새로 만든다(D7).
     * 복사본 첨부를 지우고 영구 정리(prune)까지 돌려도 원본 파일은 남는다(수용 기준 3 — 「prune 포함」).
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects with_posts_copies_content_and_recounts, deleting_copy_keeps_source_files
     *
     * @return void 반환값 없음
     */
    public function test_with_posts_copies_tree_media_fields_links_and_prune_keeps_source(): void
    {
        [$source, $sourceFileId, $sourcePath] = $this->makeSource(self::PREFIX.'tre');
        $root = (int) DB::table('board_posts')->where('board_id', $source->id)->where('title', '원글 하나')->value('id');
        $now = ['created_at' => now(), 'updated_at' => now()];

        // 대댓글 — 「첫 댓글」의 자식
        $parentComment = (int) DB::table('board_comments')->where('post_id', $root)->where('content', '첫 댓글')->value('id');
        DB::table('board_comments')->insert([
            'board_id' => $source->id, 'post_id' => $root, 'parent_id' => $parentComment, 'author_name' => '댓글러', 'content' => '대댓글',
            'is_secret' => false, 'status' => 'published', 'trigger_type' => 'admin', 'depth' => 1, 'ip_address' => '127.0.0.1',
        ] + $now);

        // 본문 미디어 — 본문이 원본 게시판 주소로 가리킨다
        $mediaPath = $source->slug.'/content-media/2026/12/21/'.Str::random(12).'.png';
        $this->storage->put('attachments', $mediaPath, 'png-bytes');
        $mediaHash = Str::random(12);
        DB::table('board_attachments')->insert([
            'board_id' => $source->id, 'post_id' => $root, 'hash' => $mediaHash, 'original_filename' => 'body.png',
            'stored_filename' => basename($mediaPath), 'disk' => $this->storage->getDisk(), 'path' => $mediaPath,
            'mime_type' => 'image/png', 'size' => 9, 'collection' => 'content_media', 'order' => 1,
        ] + $now);
        DB::table('board_posts')->where('id', $root)->update([
            'content_mode' => 'html',
            'content' => '<p>본문<img src="/api/modules/sirsoft-board/boards/'.$source->slug.'/content-media/'.$mediaHash.'"></p>',
        ]);

        // 추가 항목 값 — 원본 게시판의 항목(복사 때 정의도 함께 복사된다)
        $definition = DB::table('field_definitions')->insertGetId([
            'field_set' => 'sirsoft-board.post_fields.'.$source->id, 'key' => 'cpw_note', 'type' => 'text',
            'name' => json_encode(['ko' => '메모', 'en' => 'Note']), 'enabled' => true,
        ] + $now);
        DB::table('field_values')->insert([
            'field_definition_id' => $definition, 'owner_type' => 'board_post', 'owner_id' => $root,
            'value_text' => '항목 값', 'value_index' => '항목 값',
        ] + $now);

        // 링크
        DB::table('board_post_links')->insert([
            'board_id' => $source->id, 'post_id' => $root, 'sort_order' => 0, 'url' => 'https://example.com/cpw', 'title' => '복사 링크', 'click_count' => 5,
        ] + $now);
        $this->app->forgetScopedInstances();

        $this->copy($source, self::PREFIX.'trd', 'with_posts')->assertStatus(201);
        $target = Board::where('slug', self::PREFIX.'trd')->firstOrFail();
        $copyRoot = DB::table('board_posts')->where('board_id', $target->id)->where('title', '원글 하나')->first();
        $this->assertNotNull($copyRoot);

        // 댓글 트리: 대댓글의 부모가 복사본의 「첫 댓글」이다(원본 댓글이 아니다)
        $copyParent = DB::table('board_comments')->where('post_id', $copyRoot->id)->where('content', '첫 댓글')->first();
        $copyChild = DB::table('board_comments')->where('post_id', $copyRoot->id)->where('content', '대댓글')->first();
        $this->assertNotNull($copyChild);
        $this->assertSame((int) $copyParent->id, (int) $copyChild->parent_id);
        $this->assertSame((int) $target->id, (int) $copyChild->board_id);

        // 본문 미디어: 새 파일·새 해시, 본문 주소는 복사본 게시판을 가리킨다
        $copyMedia = DB::table('board_attachments')->where('post_id', $copyRoot->id)->where('collection', 'content_media')->first();
        $this->assertNotNull($copyMedia);
        $this->assertNotSame($mediaHash, $copyMedia->hash);
        $this->assertStringStartsWith(self::PREFIX.'trd/content-media/', $copyMedia->path);
        $this->assertTrue($this->storage->exists('attachments', $copyMedia->path));
        $this->assertStringContainsString('/boards/'.self::PREFIX.'trd/content-media/'.$copyMedia->hash, (string) $copyRoot->content);
        $this->assertStringNotContainsString('/boards/'.$source->slug.'/content-media/', (string) $copyRoot->content);

        // 추가 항목 값: 복사본 게시판의 같은 키 항목에 같은 값
        $copyValue = DB::table('field_values')
            ->join('field_definitions', 'field_definitions.id', '=', 'field_values.field_definition_id')
            ->where('field_values.owner_type', 'board_post')->where('field_values.owner_id', $copyRoot->id)
            ->where('field_definitions.key', 'cpw_note')
            ->first(['field_definitions.field_set', 'field_values.value_text']);
        $this->assertNotNull($copyValue);
        $this->assertSame('sirsoft-board.post_fields.'.$target->id, $copyValue->field_set);
        $this->assertSame('항목 값', $copyValue->value_text);

        // 링크: 주소·제목이 같고 클릭 수는 0 에서 시작한다
        $copyLink = DB::table('board_post_links')->where('post_id', $copyRoot->id)->first();
        $this->assertNotNull($copyLink);
        $this->assertSame(['https://example.com/cpw', '복사 링크', (int) $target->id, 0], [$copyLink->url, $copyLink->title, (int) $copyLink->board_id, (int) $copyLink->click_count]);

        // 복사본 첨부 삭제 → 영구 정리(prune) 뒤에도 원본 파일·원본 행은 남는다
        $copyFile = DB::table('board_attachments')->where('post_id', $copyRoot->id)->where('collection', '!=', 'content_media')->first();
        $this->assertNotNull($copyFile);
        DB::table('board_attachments')->where('id', $copyFile->id)->update(['deleted_at' => now()->subDays(30)]);
        app(AttachmentService::class)->purgeSoftDeleted(1, 500);
        $this->assertNull(DB::table('board_attachments')->where('id', $copyFile->id)->first(), '복사본 첨부가 정리되지 않았다');
        $this->assertFalse($this->storage->exists('attachments', $copyFile->path));
        $this->assertTrue($this->storage->exists('attachments', $sourcePath), '복사본 정리가 원본 파일을 지웠다');
        $this->assertNotNull(DB::table('board_attachments')->where('id', $sourceFileId)->whereNull('deleted_at')->first());

        foreach ([$sourcePath, $mediaPath, $copyMedia->path] as $path) {
            $this->storage->delete('attachments', $path);
        }
        DB::table('field_values')->where('field_definition_id', $definition)->delete();
        DB::table('field_definitions')->where('field_set', 'like', 'sirsoft-board.post_fields.%')->where('key', 'cpw_note')->delete();
    }

    /**
     * 설정만 복사: 글은 0건, 숫자도 0(원본 posts_count 가 실리던 결함).
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects settings_copy_has_no_posts_and_zero_counts
     *
     * @return void 반환값 없음
     */
    public function test_settings_only_copies_no_posts(): void
    {
        [$source, , $sourcePath] = $this->makeSource(self::PREFIX.'set');
        DB::table('boards')->where('id', $source->id)->update(['posts_count' => 3, 'comments_count' => 2]);

        $this->copy($source, self::PREFIX.'set-dst', 'settings')->assertStatus(201);
        $target = Board::where('slug', self::PREFIX.'set-dst')->firstOrFail();

        $this->assertSame(0, DB::table('board_posts')->where('board_id', $target->id)->count());
        $this->assertSame(0, (int) $target->posts_count);
        $this->assertNull(BoardCopyJob::where('target_board_id', $target->id)->first());

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 원본 글 관리 권한(admin.posts.read 전체 범위)이 없으면 목록 행 능력이 false 이고 글 포함 저장은 403(D23).
     *
     * @scenario mode=with_posts, ability=locked, outcome=failed
     *
     * @effects with_posts_requires_source_post_permission
     *
     * @return void 반환값 없음
     */
    public function test_with_posts_requires_source_post_permission(): void
    {
        [$source, , $sourcePath] = $this->makeSource(self::PREFIX.'scope');
        // admin 역할이 아닌 위임 역할 — 게시판 읽기·만들기만 있고 원본 글 관리 권한은 없다
        $role = Role::firstOrCreate(
            ['identifier' => 'sirsoft-board.'.self::PREFIX.'limited'],
            ['name' => ['ko' => '복사 위임', 'en' => 'Copy delegate'], 'is_active' => true]
        );
        foreach (['sirsoft-board.boards.read', 'sirsoft-board.boards.create'] as $identifier) {
            $role->permissions()->syncWithoutDetaching([Permission::where('identifier', $identifier)->value('id')]);
        }
        $limited = User::factory()->create();
        $limited->roles()->attach($role->id);
        $this->actingAs($limited);

        $this->assertFalse(app(BoardCopyService::class)->canCopyWithPosts($source));

        $form = $this->getJson("/api/modules/sirsoft-board/admin/boards/form-data?copy_id={$source->id}&copy_mode=with_posts")
            ->assertOk()->json('data');
        $this->assertSame('settings', $form['copy_mode']);
        $form['slug'] = self::PREFIX.'scope-dst';
        $form['copy_mode'] = 'with_posts';
        $this->postJson('/api/modules/sirsoft-board/admin/boards', $form)->assertStatus(403);
        $this->assertNull(Board::where('slug', self::PREFIX.'scope-dst')->first());

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 작업 중 원본이 사라지면 실패(source_deleted)로 남기고 복사본 게시판을 지운다(S17).
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects source_deleted_fails_and_removes_target
     *
     * @return void 반환값 없음
     */
    public function test_run_fails_and_removes_target_when_source_is_gone(): void
    {
        [$source, , $sourcePath] = $this->makeSource(self::PREFIX.'gone');
        $target = app(BoardService::class)->createBoard([
            'slug' => self::PREFIX.'gone-dst',
            'name' => ['ko' => '복사본', 'en' => 'Copy'],
            'type' => 'default',
            'is_active' => false,
        ]);

        Queue::fake();
        $job = app(BoardCopyService::class)->start($source, $target, true);
        Queue::assertPushed(CopyBoardPostsJob::class);

        // 원본 삭제(실제 삭제 경로 — 원본 파일도 커밋 뒤 지워진다)
        app(BoardService::class)->deleteBoard($source->id);
        app(BoardCopyService::class)->run($job->id);

        $job->refresh();
        $this->assertSame('failed', $job->status);
        $this->assertSame('source_deleted', $job->error_code);
        $this->assertNull($job->target_board_id);
        $this->assertNull(Board::find($target->id));

        // 실패 작업은 닫을 수 있다
        $this->postJson("/api/modules/sirsoft-board/admin/board-copy-jobs/{$job->id}/dismiss")->assertOk();
        $this->assertFalse($this->storage->exists('attachments', $sourcePath));
    }

    /**
     * 작업 목록은 본인이 시작했거나 원본을 게시판 조회 범위로 볼 수 있는 작업만 싣는다 — 「본인만」 범위의 위임 관리자에게
     * 남이 만든 게시판의 복사 작업(이름·진척)이 보이지 않는다.
     *
     * @scenario mode=with_posts, ability=locked, outcome=completed
     *
     * @effects copy_jobs_list_follows_board_read_scope
     *
     * @return void 반환값 없음
     */
    public function test_copy_jobs_list_follows_board_read_scope(): void
    {
        [$source, , $sourcePath] = $this->makeSource(self::PREFIX.'vis');
        $target = app(BoardService::class)->createBoard([
            'slug' => self::PREFIX.'vis-dst',
            'name' => ['ko' => '복사본', 'en' => 'Copy'],
            'type' => 'default',
            'is_active' => false,
            'board_manager_ids' => [$this->admin->uuid],
        ]);
        Queue::fake();
        $job = app(BoardCopyService::class)->start($source, $target, true);

        $this->getJson('/api/modules/sirsoft-board/admin/board-copy-jobs')->assertOk()
            ->assertJsonFragment(['id' => $job->id]);

        // 「본인만」 범위로 게시판을 보는 위임 관리자 — 원본은 관리자가 만들었으므로 범위 밖
        $role = Role::firstOrCreate(
            ['identifier' => 'sirsoft-board.'.self::PREFIX.'self-viewer'],
            ['name' => ['ko' => '본인 게시판만', 'en' => 'Own boards'], 'is_active' => true]
        );
        // 시험 DB 의 권한 행은 범위 메타가 비어 있다 — 실설치(모듈 정의 boards 카테고리)와 같게 맞춘다(PermissionScopeTest 와 같은 방식)
        $boardsRead = Permission::where('identifier', 'sirsoft-board.boards.read')->firstOrFail();
        $boardsRead->update(['resource_route_key' => 'board', 'owner_key' => 'created_by']);
        PermissionHelper::clearPermissionScopeCache();
        $role->permissions()->syncWithoutDetaching([
            $boardsRead->id => ['scope_type' => 'self', 'granted_at' => now()],
        ]);
        $viewer = User::factory()->create();
        $viewer->roles()->attach($role->id);
        // 앞 요청이 가드에 남긴 관리자를 비우고 위임 관리자로 바꾼다
        $this->app['auth']->forgetGuards();
        $this->actingAs($viewer);

        $ids = collect($this->getJson('/api/modules/sirsoft-board/admin/board-copy-jobs')->assertOk()->json('data.jobs'))->pluck('id');
        $this->assertNotContains($job->id, $ids->all());

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 원본에 블라인드 원글·공지 원글·반응·스크랩·조회수를 더하고 그룹에 넣습니다.
     *
     * @param  Board  $source  원본 게시판
     * @return int 그룹 ID
     */
    private function decorateSource(Board $source): int
    {
        $root = (int) DB::table('board_posts')->where('board_id', $source->id)->where('title', '원글 하나')->value('id');
        foreach ([['블라인드 원글', 'blinded', false], ['공지 원글', 'published', true]] as [$title, $status, $notice]) {
            DB::table('board_posts')->insert([
                'board_id' => $source->id, 'title' => $title, 'content' => '본문', 'content_mode' => 'text', 'author_name' => '작성자',
                'ip_address' => '127.0.0.1', 'is_notice' => $notice, 'is_secret' => false, 'status' => $status,
                'trigger_type' => 'admin', 'view_count' => 9, 'depth' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $typeId = DB::table('board_reaction_types')->where('code', self::PREFIX.'like')->value('id')
            ?? DB::table('board_reaction_types')->insertGetId([
                'code' => self::PREFIX.'like', 'name' => json_encode(['ko' => '좋아요', 'en' => 'Like']), 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('board_reactions')->insert([
            'user_id' => $this->admin->id, 'target_type' => 'post', 'target_id' => $root, 'reaction_type_id' => $typeId,
            'board_id' => $source->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('board_post_scraps')->insert([
            'user_id' => $this->admin->id, 'post_id' => $root, 'board_id' => $source->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('board_posts')->where('id', $root)->update([
            'reaction_counts' => json_encode([self::PREFIX.'like' => 1]), 'scrap_count' => 1,
        ]);
        // 다운로드 수·신고도 0 이 아니게 둔다 — 그래야 복사본의 「0 인 숫자들」(D7)이 그대로 옮겨지는 퇴행을 가린다
        DB::table('board_attachments')->where('board_id', $source->id)->update(['download_count' => 5]);
        DB::table('boards_reports')->insert([
            'board_id' => $source->id, 'target_type' => 'post', 'target_id' => $root, 'status' => 'pending',
            'last_reported_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // 그룹 지정은 실제 경로(그룹 서비스)로 — 그룹 관리자 역할이 원본 권한에 붙는다
        $groupId = (int) app(BoardGroupService::class)->create([
            'slug' => self::PREFIX.'grp', 'name' => ['ko' => '복사 그룹', 'en' => 'Copy group'],
        ])->id;
        app(BoardGroupService::class)->changeBoardGroup($source, null, $groupId);

        return $groupId;
    }

    /**
     * 게시판 권한 키(슬러그 뒤 꼬리)마다 붙은 역할 식별자를 읽습니다 — 게시판별 관리자·스텝 역할은 슬러그를 `{slug}` 로 바꿔 비교합니다.
     *
     * @param  Board  $board  게시판
     * @return array<string, array<int, string>> 권한 키 => 역할 식별자 목록
     */
    private function permissionRoles(Board $board): array
    {
        $prefix = "sirsoft-board.{$board->slug}.";
        $map = [];
        foreach (Permission::where('identifier', 'like', $prefix.'%')->get() as $permission) {
            $roles = $permission->roles()->pluck('identifier')
                ->map(fn (string $id) => str_replace($prefix, 'sirsoft-board.{slug}.', $id))->sort()->values()->all();
            $map[substr((string) $permission->identifier, strlen($prefix))] = $roles;
        }
        ksort($map);

        return $map;
    }

    /**
     * 글 포함 복사는 블라인드·공지·비밀을 유지하고, 반응·스크랩·조회수는 0 에서 시작하며, 새글 모음과 알림을 만들지 않는다.
     * 권한 21키의 역할·관리자 명단·그룹은 원본과 같고, 활동 로그 `board.copy` 는 「원본 → 복사본, 글 N건」 한 줄(N = 복사한 글 수)이다.
     * 원본 첨부를 지워도(원본 게시판 삭제) 복사본 첨부 파일은 남는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects with_posts_keeps_flags_and_zeroes_counters, with_posts_no_board_new_no_notification, with_posts_copies_permissions_managers_group, with_posts_activity_logged, deleting_source_keeps_copy_files
     *
     * @return void 반환값 없음
     */
    public function test_with_posts_keeps_flags_permissions_and_zeroes_side_effects(): void
    {
        [$source, , $sourcePath] = $this->makeSource(self::PREFIX.'keep');
        $groupId = $this->decorateSource($source);

        // 원본을 기본값과 다르게 둔다 — 새 3키에 기본값에 없는 역할, 복사를 시작하지 않는 관리자 한 명.
        // 그래야 복사가 원본 권한·명단 대신 기본값·생성자로 채우는 퇴행을 가린다(8절 「권한 21키·명단 동일」).
        // 기반 클래스의 1.3.3 호환 비추기(새 3키를 posts.read·posts.write 에 맞춤)는 이 원본 값을 요청마다 덮으므로 멈춘다
        $this->splitMirrorPaused = true;
        $custom = Role::firstOrCreate(
            ['identifier' => self::PREFIX.'custom'],
            ['name' => ['ko' => '복사 사용자 지정', 'en' => 'Copy custom'], 'is_active' => true]
        );
        foreach (['posts.list', 'posts.write-reply', 'posts.use-html'] as $key) {
            Permission::where('identifier', "sirsoft-board.{$source->slug}.{$key}")->firstOrFail()
                ->roles()->syncWithoutDetaching([$custom->id]);
        }
        $otherManager = User::factory()->create();
        $otherManager->roles()->attach(Role::where('identifier', "sirsoft-board.{$source->slug}.manager")->value('id'));
        // 스텝 명단도 함께 옮겨지는지 잰다(D11 「게시판 관리자·스텝 명단」)
        $stepMember = User::factory()->create();
        $stepMember->roles()->attach(Role::where('identifier', "sirsoft-board.{$source->slug}.step")->value('id'));
        $source->refresh();

        $created = 0;
        HookManager::addAction('sirsoft-board.post.after_create', function () use (&$created): void {
            $created++;
        });
        Notification::fake();

        $this->copy($source, self::PREFIX.'keep-dst', 'with_posts')->assertStatus(201);
        $target = Board::where('slug', self::PREFIX.'keep-dst')->firstOrFail();
        $job = BoardCopyJob::where('target_board_id', $target->id)->firstOrFail();
        $this->assertSame('completed', $job->status);

        // 블라인드·공지·비밀 유지
        $byTitle = DB::table('board_posts')->where('board_id', $target->id)->get()->keyBy('title');
        $this->assertSame('blinded', $byTitle['블라인드 원글']->status ?? null, '블라인드 유지');
        $this->assertTrue((bool) ($byTitle['공지 원글']->is_notice ?? false), '공지 유지');
        $this->assertTrue((bool) ($byTitle['비밀 원글']->is_secret ?? false), '비밀 유지');

        // 반응·스크랩·조회수 0
        $targetIds = $byTitle->pluck('id')->all();
        foreach ($byTitle as $title => $row) {
            $this->assertSame(0, (int) $row->view_count, "조회수 0 — {$title}");
            $this->assertSame(0, (int) $row->scrap_count, "스크랩 수 0 — {$title}");
            $this->assertSame(0, array_sum((array) json_decode((string) $row->reaction_counts, true)), "반응 수 0 — {$title}");
        }
        $this->assertSame(0, DB::table('board_reactions')->where('target_type', 'post')->whereIn('target_id', $targetIds)->count(), '반응 행 0');
        $this->assertSame(0, DB::table('board_post_scraps')->whereIn('post_id', $targetIds)->count(), '스크랩 행 0');

        // 신고·다운로드 수 0(D7) — 원본은 신고 1건·다운로드 5회
        $this->assertSame(1, DB::table('boards_reports')->where('board_id', $source->id)->count(), '원본 신고는 그대로');
        $this->assertSame(0, DB::table('boards_reports')->where('board_id', $target->id)->count(), '복사본 신고 0');
        $this->assertSame(0, DB::table('boards_reports')->where('target_type', 'post')->whereIn('target_id', $targetIds)->count(), '복사본 글을 가리키는 신고 0');
        $copyAttachments = DB::table('board_attachments')->where('board_id', $target->id)->pluck('download_count');
        $this->assertNotEmpty($copyAttachments);
        $this->assertSame([0], $copyAttachments->map(fn ($n) => (int) $n)->unique()->values()->all(), '복사본 첨부 다운로드 수 0');

        // 새글 모음 0·알림 0
        $this->assertSame(0, DB::table('board_new')->where('board_id', $target->id)->count(), '새글 모음 0');
        $this->assertSame(0, $created, '글 작성 훅(알림·새글 모음의 출발점)이 돌지 않았다');
        Notification::assertNothingSent();

        // 권한 21키·관리자·스텝 명단·그룹 동일
        $sourceRoles = $this->permissionRoles($source);
        $this->assertCount(21, $sourceRoles, '전제 — 원본 권한 21키');
        $this->assertSame($sourceRoles, $this->permissionRoles($target), '권한 키별 역할이 원본과 같다');
        $targetRoles = $this->permissionRoles($target);
        foreach (['posts.list', 'posts.write-reply', 'posts.use-html'] as $key) {
            $this->assertContains(self::PREFIX.'custom', $targetRoles[$key] ?? [], "복사본 {$key} 에 원본의 사용자 지정 역할이 따라왔다");
        }
        $roster = fn (Board $b, string $role) => DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('roles.identifier', "sirsoft-board.{$b->slug}.{$role}")
            ->pluck('user_roles.user_id')->sort()->values()->all();
        $this->assertContains((int) $otherManager->id, array_map('intval', $roster($source, 'manager')), '전제 — 원본 관리자에 복사하지 않는 회원');
        $this->assertSame($roster($source, 'manager'), $roster($target, 'manager'), '관리자 명단 동일');
        $this->assertSame([(int) $stepMember->id], array_map('intval', $roster($source, 'step')), '전제 — 원본 스텝 한 명');
        $this->assertSame($roster($source, 'step'), $roster($target, 'step'), '스텝 명단 동일');
        $this->assertSame($groupId, (int) $target->board_group_id, '그룹 동일');

        // 활동 로그 board.copy 1건 — 글 N건 = 복사한 글 수
        $logs = DB::table('activity_logs')->where('action', 'board.copy')
            ->where('loggable_type', $target->getMorphClass())->where('loggable_id', $target->id)->get();
        $this->assertCount(1, $logs, '활동 로그 board.copy 1건');
        $this->assertSame('sirsoft-board::activity_log.description.board_copy_with_posts', $logs[0]->description_key);
        $params = json_decode((string) $logs[0]->description_params, true);
        $this->assertSame(['source_name', 'board_name', 'posts'], array_keys($params));
        $this->assertSame(count($targetIds), $params['posts'], '글 N건 = 복사한 글 수');
        $this->assertSame($job->counts['posts'], $params['posts']);
        $this->assertSame((int) $this->admin->id, (int) $logs[0]->user_id);

        // 원본 첨부를 지워도(원본 게시판 삭제 — 원본 폴더 통째로) 복사본 첨부 파일은 남는다
        $copyPath = (string) DB::table('board_attachments')->where('board_id', $target->id)->value('path');
        app(BoardService::class)->deleteBoard($source->id);
        $this->assertFalse($this->storage->exists('attachments', $sourcePath), '전제 — 원본 파일이 지워졌다');
        $this->assertTrue($this->storage->exists('attachments', $copyPath), '원본 첨부 삭제 뒤 복사본 첨부 파일이 사라졌다');

        app(BoardService::class)->deleteBoard($target->id);
    }

    /**
     * 복사 대상은 시작 시점 원본의 최대 글 ID(스냅숏)까지다 — 시작 뒤 원본에 쓴 글은 복사본에 들어가지 않는다(D8).
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects snapshot_excludes_later_posts
     *
     * @return void 반환값 없음
     */
    public function test_posts_written_after_start_are_not_copied(): void
    {
        [$source, , $sourcePath] = $this->makeSource(self::PREFIX.'snap');
        $target = app(BoardService::class)->createBoard([
            'slug' => self::PREFIX.'snap-dst',
            'name' => ['ko' => '복사본', 'en' => 'Copy'],
            'type' => 'default',
            'secret_mode' => 'enabled',
            'is_active' => false,
            'board_manager_ids' => [$this->admin->uuid],
        ]);

        $queue = Queue::getFacadeRoot();
        Queue::fake();
        $job = app(BoardCopyService::class)->start($source, $target, true);
        Queue::swap($queue);

        DB::table('board_posts')->insert([
            'board_id' => $source->id, 'title' => '시작 뒤 새 글', 'content' => '본문', 'content_mode' => 'text', 'author_name' => '작성자',
            'ip_address' => '127.0.0.1', 'is_notice' => false, 'is_secret' => false, 'status' => 'published',
            'trigger_type' => 'admin', 'depth' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // 옛 원글에 시작 뒤 달린 답변글과 그 댓글도 「시작 시점까지의 글」이 아니다
        $oldRootId = (int) DB::table('board_posts')->where('board_id', $source->id)->whereNull('parent_id')->min('id');
        $lateReplyId = DB::table('board_posts')->insertGetId([
            'board_id' => $source->id, 'parent_id' => $oldRootId, 'title' => '시작 뒤 새 답변', 'content' => '본문', 'content_mode' => 'text',
            'author_name' => '작성자', 'ip_address' => '127.0.0.1', 'is_notice' => false, 'is_secret' => false, 'status' => 'published',
            'trigger_type' => 'admin', 'depth' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $commentsBefore = DB::table('board_comments')->where('board_id', $source->id)->whereNull('deleted_at')->count();
        DB::table('board_comments')->insert([
            'board_id' => $source->id, 'post_id' => $lateReplyId, 'content' => '새 답변의 댓글', 'author_name' => '작성자',
            'ip_address' => '127.0.0.1', 'is_secret' => false, 'status' => 'published', 'trigger_type' => 'admin', 'depth' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        app(BoardCopyService::class)->run($job->id);

        $job->refresh();
        $this->assertSame('completed', $job->status);
        $this->assertFalse(
            DB::table('board_posts')->where('board_id', $target->id)->where('title', '시작 뒤 새 답변')->exists(),
            '시작 뒤 옛 원글에 달린 답변글이 복사본에 들어갔다'
        );
        $this->assertFalse(DB::table('board_comments')->where('board_id', $target->id)->where('content', '새 답변의 댓글')->exists());
        $this->assertLessThanOrEqual($commentsBefore, $job->counts['comments']);
        $this->assertSame(2, $job->total_roots);
        $this->assertSame(3, $job->counts['posts']);
        $this->assertFalse(
            DB::table('board_posts')->where('board_id', $target->id)->where('title', '시작 뒤 새 글')->exists(),
            '스냅숏 뒤 원본 새 글이 복사본에 들어갔다'
        );

        app(BoardService::class)->deleteBoard($target->id);
        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 역할 권한의 범위(본인 글만)도 복사본에 따라오고, 범위 없는 연결은 그대로 전체다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects board_copy_keeps_role_scopes
     *
     * @return void 반환값 없음
     */
    public function test_copy_keeps_role_permission_scopes(): void
    {
        [$source] = $this->makeSource(self::PREFIX.'scp');
        $roleId = DB::table('roles')->where('identifier', 'user')->value('id');
        $scopeOf = fn (string $slug, string $key) => DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.identifier', "sirsoft-board.{$slug}.{$key}")->where('rp.role_id', $roleId)->first(['rp.scope_type']);
        foreach (['posts.read', 'posts.list'] as $key) {
            $this->assertNotNull($scopeOf($source->slug, $key), "원본에 회원 역할 연결이 있어야 한다: {$key}");
            DB::table('role_permissions')->where('role_id', $roleId)
                ->where('permission_id', DB::table('permissions')->where('identifier', "sirsoft-board.{$source->slug}.{$key}")->value('id'))
                ->update(['scope_type' => 'self']);
        }

        foreach (['with_posts', 'settings'] as $mode) {
            $slug = self::PREFIX.'scp-'.($mode === 'settings' ? 's' : 'w');
            $this->copy($source, $slug, $mode)->assertStatus(201);
            $this->assertSame('self', $scopeOf($slug, 'posts.read')?->scope_type, $mode);
            $this->assertSame('self', $scopeOf($slug, 'posts.list')?->scope_type, $mode);
            $write = $scopeOf($slug, 'posts.write');
            $this->assertNotNull($write, $mode);
            $this->assertNull($write->scope_type, $mode);
        }
    }

    /**
     * 게시판 관리자·스텝 역할의 범위도 복사본의 같은 자리 역할로 따라온다.
     *
     * 두 역할은 게시판마다 따로 만들어져 역할 번호가 다르다. 원본 역할은 복사본 권한에 붙지 않는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects board_copy_keeps_role_scopes
     *
     * @return void 반환값 없음
     */
    public function test_copy_keeps_board_manager_and_step_role_scopes(): void
    {
        [$source] = $this->makeSource(self::PREFIX.'brs');
        $links = fn (string $slug, string $key) => DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->where('p.identifier', "sirsoft-board.{$slug}.{$key}")
            ->pluck('rp.scope_type', 'r.identifier')->all();

        foreach (['manager' => 'role', 'step' => 'self'] as $suffix => $scope) {
            $identifier = "sirsoft-board.{$source->slug}.{$suffix}";
            $this->assertArrayHasKey($identifier, $links($source->slug, 'posts.read'), "원본 역할 연결이 있어야 한다: {$suffix}");
            DB::table('role_permissions')
                ->where('role_id', DB::table('roles')->where('identifier', $identifier)->value('id'))
                ->where('permission_id', DB::table('permissions')->where('identifier', "sirsoft-board.{$source->slug}.posts.read")->value('id'))
                ->update(['scope_type' => $scope]);
        }

        foreach (['with_posts' => 'w', 'settings' => 's'] as $mode => $suffix) {
            $slug = self::PREFIX.'brs-'.$suffix;
            $this->copy($source, $slug, $mode)->assertStatus(201);
            $read = $links($slug, 'posts.read');
            $this->assertSame('role', $read["sirsoft-board.{$slug}.manager"] ?? null, $mode);
            $this->assertSame('self', $read["sirsoft-board.{$slug}.step"] ?? null, $mode);
            $this->assertArrayNotHasKey("sirsoft-board.{$source->slug}.manager", $read, $mode);

            $write = $links($slug, 'posts.write');
            $this->assertArrayHasKey("sirsoft-board.{$slug}.manager", $write, $mode);
            $this->assertNull($write["sirsoft-board.{$slug}.manager"], $mode);
        }
    }
}
