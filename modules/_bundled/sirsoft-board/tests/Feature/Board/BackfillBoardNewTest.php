<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardNew;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use Tests\Support\UpgradeFiles;

/**
 * 1.3.2 새글 모음 백필 스텝 시험
 *
 * 신규 설치는 빈 집계 표로 시작해도 되지만(이후 작성이 적재 리스너를 탄다), 기존 설치본은 이미 쌓인
 * 글·댓글이 집계 표에 없어 새 화면이 **빈 목록**으로 보인다. 그래서 이 스텝이 필요하고, 이 시험의
 * 중심은 **두 번 돌려도 같은 결과인가**다 — 업그레이드는 실패 후 재실행되는 경로가 있다.
 *
 * 스텝은 V-1 안전 규율을 지킨다(코어 파사드만 쓰고 모듈 클래스에 의존하지 않으며, 대상 유형은
 * 그 시점 클래스 이름을 동결한 문자열이다). 그래서 이 시험도 동결 문자열을 그대로 확인한다 —
 * 모델 클래스가 나중에 옮겨지면 백필이 **과거 설치본에 대해서는** 여전히 옛 문자열을 써야 한다.
 */
class BackfillBoardNewTest extends ModuleTestCase
{
    /**
     * 1.3.2 시점 글 유형 동결 문자열
     */
    private const TYPE_POST = 'Modules\\Sirsoft\\Board\\Models\\Post';

    /**
     * 1.3.2 시점 댓글 유형 동결 문자열
     */
    private const TYPE_COMMENT = 'Modules\\Sirsoft\\Board\\Models\\Comment';

    /**
     * 대상 게시판
     */
    private Board $board;

    /**
     * 백필 스텝
     */
    private object $step;

    /**
     * 업그레이드 컨텍스트
     */
    private UpgradeContext $context;

    /**
     * 시험 환경 — 게시판 하나와 백필 스텝, 그리고 빈 집계 표.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        UpgradeFiles::requireOnce(dirname(__DIR__, 3).'/upgrades/data/1.3.2/migrations/03_BackfillBoardNew.php');

        $class = 'App\\Upgrades\\Data\\Ext\\Modules\\SirsoftBoard\\V1_3_2\\Migrations\\BackfillBoardNew';
        $this->step = new $class;
        $this->context = new UpgradeContext(
            fromVersion: '1.3.1',
            toVersion: '1.3.2',
            currentStep: '1.3.2',
        );

        $this->board = Board::factory()->create([
            'is_active' => true,
            'use_comment' => true,
            'slug' => 'bbf-'.uniqid(),
        ]);

        // 기존 설치본을 흉내낸다 — 글·댓글은 있는데 집계 행은 없는 상태
        BoardNew::query()->delete();
    }

    /**
     * 글을 만듭니다 (집계 행은 넣지 않는다).
     *
     * @param  string  $title  제목
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return Post 생성된 글
     */
    private function makePost(string $title, array $attributes = []): Post
    {
        return Post::create(array_merge([
            'board_id' => $this->board->id,
            'title' => $title,
            'content' => '본문',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));
    }

    /**
     * 백필을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runBackfill(): void
    {
        $this->step->run($this->context);
    }

    /**
     * 기존 글·댓글이 집계 표에 실리고, 유형 문자열은 동결본이다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_backfill_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_existing_posts_and_comments_are_backfilled(): void
    {
        $post = $this->makePost('[백필] 글');

        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => '[백필] 댓글',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        $this->runBackfill();

        $this->assertSame(1, BoardNew::query()
            ->where('newable_type', self::TYPE_POST)->where('newable_id', $post->id)->count());
        $this->assertSame(1, BoardNew::query()
            ->where('newable_type', self::TYPE_COMMENT)->where('newable_id', $comment->id)->count());
    }

    /**
     * 두 번 돌려도 행이 늘지 않는다 (`insertOrIgnore` + unique).
     *
     * @scenario event=create, target=comment
     *
     * @effects board_new_backfill_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_running_the_backfill_twice_does_not_duplicate_rows(): void
    {
        $post = $this->makePost('[백필] 두 번');

        Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'content' => '[백필] 두 번 댓글',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ]);

        $this->runBackfill();
        $first = BoardNew::query()->count();

        $this->runBackfill();
        $second = BoardNew::query()->count();

        $this->assertSame($first, $second, '재실행이 행을 늘리면 목록에 같은 글이 두 번 나온다.');
    }

    /**
     * 소프트 삭제·블라인드 글도 싣는다 — 상태는 집계 행에 없고 조회가 원본을 본다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_backfill_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_soft_deleted_and_blinded_posts_are_backfilled_too(): void
    {
        $deleted = $this->makePost('[백필] 삭제된 글');
        $deleted->delete();

        $blinded = $this->makePost('[백필] 블라인드 글', ['is_blinded' => true]);

        $this->runBackfill();

        $this->assertSame(1, BoardNew::query()->where('newable_id', $deleted->id)->count(), '복구되면 다시 보여야 하므로 싣는다.');
        $this->assertSame(1, BoardNew::query()->where('newable_id', $blinded->id)->count());
    }

    /**
     * 보존 기간 밖(기본 90일 이전) 글은 싣지 않는다 — 정리 스케줄이 지울 행이다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_backfill_respects_retention_boundary
     *
     * @return void 반환값 없음
     */
    public function test_rows_older_than_the_retention_boundary_are_skipped(): void
    {
        $recent = $this->makePost('[백필] 최근 글');
        $old = $this->makePost('[백필] 오래된 글');

        // 작성 시각을 보존 기간 밖으로 밀어 둔다 (모델 이벤트를 타지 않도록 직접 갱신)
        DB::table('board_posts')->where('id', $old->id)
            ->update(['created_at' => now()->subDays(200)->toDateTimeString()]);

        $this->runBackfill();

        $this->assertSame(1, BoardNew::query()->where('newable_id', $recent->id)->count(), '보존 기간 안의 글은 실려야 한다(대조군).');
        $this->assertSame(0, BoardNew::query()->where('newable_id', $old->id)->count(), '어차피 정리될 행을 넣느라 업그레이드를 끌 이유가 없다.');
    }

    /**
     * 빈 사이트에서도 오류 없이 끝난다 (신규 설치 경로).
     *
     * @scenario event=create, target=comment
     *
     * @effects board_new_backfill_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_backfill_on_an_empty_site_is_a_no_op(): void
    {
        Post::query()->forceDelete();
        Comment::query()->forceDelete();

        $this->runBackfill();

        $this->assertSame(0, BoardNew::query()->count());
    }
}
