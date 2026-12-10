<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardNew;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 새글 모음 집계 정리 명령 시험
 *
 * 보존 기간은 모듈 설정 **한 값**이다 — 게시판별로 나누지 않는다. 한 화면에 여러 게시판이 섞여
 * 보이는 목록이라, 게시판마다 기간이 다르면 운영자가 「어제 글이 왜 없나」를 설명할 수 없다.
 *
 * `0` 은 영구 보존이고 **오류가 아니다** — 손으로 실행하면 안내만 내고 종료 코드 0 으로 끝난다.
 * 이 구분을 잠그지 않으면 「설정이 0 이라 정리가 실패했다」는 알림이 매일 날아간다.
 *
 * 고아 행도 함께 지운다 — 이 모듈에는 영구 삭제 훅이 없어 적재 리스너가 그 시점을 잡을 수 없다.
 * 소프트 삭제는 고아가 **아니다**(복구되면 다시 보여야 한다).
 */
class BoardNewPruneTest extends ModuleTestCase
{
    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 시험 환경 — 게시판 하나와 빈 집계 표.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create([
            'is_active' => true,
            'use_comment' => true,
            'slug' => 'bnp-'.uniqid(),
        ]);

        BoardNew::query()->delete();
    }

    /**
     * 보존 기간 설정값을 바꿉니다.
     *
     * @param  int  $days  보존 일수 (0 이면 영구 보존)
     * @return void 반환값 없음
     */
    private function setRetentionDays(int $days): void
    {
        // g7_module_settings() 는 Config 의 `g7_settings.modules.{id}.{key}` 를 읽는다
        Config::set('g7_settings.modules.sirsoft-board.basic_defaults.new_retention_days', $days);
    }

    /**
     * 글과 그 집계 행을 만듭니다.
     *
     * @param  string  $title  제목
     * @param  int  $daysAgo  며칠 전에 쓰인 것으로 둘지
     * @return Post 생성된 글
     */
    private function makePost(string $title, int $daysAgo = 0): Post
    {
        $post = Post::create([
            'board_id' => $this->board->id,
            'title' => $title,
            'content' => '본문',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        DB::table('board_new')->insert([
            'board_id' => $this->board->id,
            'newable_type' => Post::class,
            'newable_id' => $post->id,
            'user_id' => null,
            'created_at' => now()->subDays($daysAgo)->toDateTimeString(),
        ]);

        return $post;
    }

    /**
     * 보존 기간이 지난 행을 지우고, 기간 안의 행은 남긴다.
     *
     * @scenario event=prune, target=post
     *
     * @effects board_new_prune_deletes_rows_past_retention
     *
     * @return void 반환값 없음
     */
    public function test_rows_past_the_retention_window_are_deleted(): void
    {
        $this->setRetentionDays(90);

        $recent = $this->makePost('[정리] 최근 글', 1);
        $old = $this->makePost('[정리] 오래된 글', 200);

        $this->artisan('sirsoft-board:new-prune')->assertExitCode(0);

        $this->assertSame(1, BoardNew::query()->where('newable_id', $recent->id)->count(), '기간 안의 행은 남아야 한다(대조군).');
        $this->assertSame(0, BoardNew::query()->where('newable_id', $old->id)->count());
    }

    /**
     * `--dry-run` 은 아무것도 지우지 않는다.
     *
     * @scenario event=prune, target=post
     *
     * @effects board_new_prune_deletes_rows_past_retention
     *
     * @return void 반환값 없음
     */
    public function test_dry_run_deletes_nothing(): void
    {
        $this->setRetentionDays(90);

        $old = $this->makePost('[정리] 건드리지 않을 글', 200);

        $this->artisan('sirsoft-board:new-prune --dry-run')->assertExitCode(0);

        $this->assertSame(1, BoardNew::query()->where('newable_id', $old->id)->count());
    }

    /**
     * 보존 기간이 0 이면 아무것도 지우지 않고 **성공**으로 끝난다 (오류가 아니다).
     *
     * @scenario event=prune, target=comment
     *
     * @effects board_new_prune_keeps_everything_when_retention_is_zero
     *
     * @return void 반환값 없음
     */
    public function test_zero_retention_keeps_everything_and_succeeds(): void
    {
        $this->setRetentionDays(0);

        $ancient = $this->makePost('[정리] 영구 보존 글', 3650);

        $this->artisan('sirsoft-board:new-prune')->assertExitCode(0);
        $this->artisan('sirsoft-board:new-prune --scheduled')->assertExitCode(0);

        $this->assertSame(1, BoardNew::query()->where('newable_id', $ancient->id)->count(), '영구 보존 설정에서 행이 지워지면 설정이 거짓말이 된다.');
    }

    /**
     * 원본이 영구 삭제된 고아 행은 지우고, 소프트 삭제된 원본의 행은 남긴다.
     *
     * @scenario event=prune, target=comment
     *
     * @effects board_new_prune_deletes_orphan_rows
     *
     * @return void 반환값 없음
     */
    public function test_orphan_rows_are_deleted_but_soft_deleted_sources_are_kept(): void
    {
        $this->setRetentionDays(90);

        $orphan = $this->makePost('[정리] 고아가 될 글', 1);
        $softDeleted = $this->makePost('[정리] 휴지통 글', 1);

        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $orphan->id,
            'content' => '[정리] 고아가 될 댓글',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);
        DB::table('board_new')->insert([
            'board_id' => $this->board->id,
            'newable_type' => Comment::class,
            'newable_id' => $comment->id,
            'user_id' => null,
            'created_at' => now()->toDateTimeString(),
        ]);

        $orphanId = (int) $orphan->id;
        $commentId = (int) $comment->id;

        $softDeleted->delete();
        $orphan->forceDelete();
        $comment->forceDelete();

        $this->artisan('sirsoft-board:new-prune')->assertExitCode(0);

        $this->assertSame(0, BoardNew::query()->where('newable_type', Post::class)->where('newable_id', $orphanId)->count(), '원본이 사라진 행은 지워야 한다.');
        $this->assertSame(0, BoardNew::query()->where('newable_type', Comment::class)->where('newable_id', $commentId)->count());
        $this->assertSame(1, BoardNew::query()->where('newable_id', $softDeleted->id)->count(), '소프트 삭제는 고아가 아니다 — 복구되면 다시 보여야 한다.');
    }
}
