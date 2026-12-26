<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Contracts\Extension\StorageInterface;
use App\Extension\HookManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 삭제의 첨부 파일은 트랜잭션 커밋 뒤에 지운다
 *
 * 종전에는 삭제 트랜잭션 안에서 첨부 폴더를 바로 지워, 뒤 단계가 실패해 트랜잭션이 되돌아가면 게시판·첨부 행은 살아 있는데
 * 파일만 사라졌다. 지금은 `DB::afterCommit` 으로 미뤄, 롤백되면 파일이 남고 커밋되면 지워진다.
 *
 * @scenario board-copy-with-posts
 */
class BoardDeleteFileAfterCommitTest extends ModuleTestCase
{
    private const PREFIX = 'bdfac-';

    private StorageInterface $storage;

    /**
     * 지난 실행의 잔여를 지우고 삭제 권한을 가진 관리자로 로그인합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $old = DB::table('boards')->where('slug', 'like', self::PREFIX.'%')->pluck('id');
        DB::table('board_attachments')->whereIn('board_id', $old)->delete();
        DB::table('board_posts')->whereIn('board_id', $old)->delete();
        DB::table('permissions')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('boards')->whereIn('id', $old)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        BoardType::firstOrCreate(
            ['slug' => 'default'],
            ['name' => ['ko' => '기본', 'en' => 'Default'], 'is_active' => true, 'is_default' => true]
        );

        $admin = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.delete',
        ]);
        $this->actingAs($admin);

        $this->storage = (fn () => $this->storage)->call(app(PostRelocationService::class));
    }

    /**
     * 글 하나와 첨부 파일 하나가 있는 게시판을 만듭니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array{0: Board, 1: string, 2: int} 게시판, 첨부 파일 경로, 첨부 ID
     */
    private function boardWithFile(string $slug): array
    {
        $board = app(BoardService::class)->createBoard([
            'slug' => $slug,
            'name' => ['ko' => "삭제 {$slug}", 'en' => "Delete {$slug}"],
            'type' => 'default',
        ]);

        $postId = DB::table('board_posts')->insertGetId([
            'board_id' => $board->id, 'title' => '첨부 글', 'content' => '본문', 'content_mode' => 'text', 'author_name' => '작성자',
            'ip_address' => '127.0.0.1', 'is_notice' => false, 'is_secret' => false, 'status' => 'published',
            'trigger_type' => 'admin', 'depth' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $path = $slug.'/2026/12/21/'.Str::random(12).'.txt';
        $this->storage->put('attachments', $path, 'abc');
        $attachmentId = DB::table('board_attachments')->insertGetId([
            'board_id' => $board->id, 'post_id' => $postId, 'hash' => Str::random(12), 'original_filename' => 'a.txt',
            'stored_filename' => basename($path), 'disk' => $this->storage->getDisk(), 'path' => $path,
            'mime_type' => 'text/plain', 'size' => 3, 'collection' => 'attachments', 'order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$board, $path, $attachmentId];
    }

    /**
     * 삭제 트랜잭션의 뒤 단계(역할 삭제 뒤 훅)가 실패하면 트랜잭션이 되돌아가고 첨부 파일·행·게시판이 모두 남는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects board_delete_rollback_keeps_files
     *
     * @return void 반환값 없음
     */
    public function test_rolled_back_delete_keeps_attachment_files(): void
    {
        [$board, $path, $attachmentId] = $this->boardWithFile(self::PREFIX.'rb');
        $this->assertTrue($this->storage->exists('attachments', $path), '전제 — 파일이 있다');

        // 첨부 폴더 삭제 예약(1단계) 뒤, 게시판 행 삭제(6단계) 전에 트랜잭션 안에서 던진다
        HookManager::addAction('sirsoft-board.roles.after_delete', function (): void {
            throw new \RuntimeException('삭제 도중 실패 (시험)');
        });

        try {
            app(BoardService::class)->deleteBoard($board->id);
            $this->fail('삭제가 예외로 끝나야 한다');
        } catch (\RuntimeException $e) {
            $this->assertSame('삭제 도중 실패 (시험)', $e->getMessage());
        }

        $this->assertNotNull(Board::find($board->id), '게시판 행이 되돌아왔다');
        $this->assertTrue(DB::table('board_attachments')->where('id', $attachmentId)->exists(), '첨부 행이 되돌아왔다');
        $this->assertTrue($this->storage->exists('attachments', $path), '롤백된 삭제가 커밋 전에 첨부 파일을 지웠다(결함 ⑥)');

        $this->storage->delete('attachments', $path);
    }

    /**
     * 삭제가 커밋되면 첨부 파일도 지워진다 (커밋 뒤 실행이 실제로 돈다).
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects board_delete_commit_removes_files
     *
     * @return void 반환값 없음
     */
    public function test_committed_delete_removes_attachment_files(): void
    {
        [$board, $path, $attachmentId] = $this->boardWithFile(self::PREFIX.'ok');

        app(BoardService::class)->deleteBoard($board->id);

        $this->assertNull(Board::find($board->id));
        $this->assertFalse(DB::table('board_attachments')->where('id', $attachmentId)->exists());
        $this->assertFalse($this->storage->exists('attachments', $path), '커밋된 삭제가 첨부 파일을 지우지 않았다');
    }
}
