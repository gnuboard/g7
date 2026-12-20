<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Database\Seeders\BoardReactionTypeSeeder;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Models\ReactionType;
use Modules\Sirsoft\Board\Models\Report;
use Modules\Sirsoft\Board\Models\ReportLog;
use Modules\Sirsoft\Board\Support\BoardGroupAccess;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 마이페이지 목록의 읽기 판정(D7, 게시판 그룹 작업에서 함께 고친 기존 결함).
 *
 * 내 댓글·내 반응·내 신고는 지금 읽을 수 없는 게시판(게시판 권한을 잃었거나 명단 밖 그룹)의 행을 싣지 않고,
 * 쪽나눔 건수도 뺀 뒤 기준이다. 「내가 쓴 글」은 본인 글이라 그대로 둔다.
 */
class MyListsReadGateTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private User $member;

    private Board $open;

    private Board $locked;

    private BoardGroup $group;

    private const LISTS = ['/api/modules/sirsoft-board/me/my-comments', '/api/modules/sirsoft-board/me/reactions', '/api/modules/sirsoft-board/me/reports'];

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();
        Cache::flush();

        DB::table('board_reactions')->delete();
        ReactionType::query()->delete();
        $this->seed(BoardReactionTypeSeeder::class);

        $this->member = $this->makeMember();
        $this->open = $this->makeBoard('gr941-my-open');
        $this->locked = $this->makeBoard('gr941-my-locked');
        $this->group = $this->makeGroup('gr941-my', ['use_access_restriction' => true]);
        $this->locked = $this->putBoardInGroup($this->locked, $this->group);

        foreach ([$this->open, $this->locked] as $board) {
            $this->seedMyRows($board);
        }
    }

    /**
     * 내 댓글·내 반응·내 신고 — 명단 밖 그룹 게시판 행이 빠지고 건수도 1이다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_lists_exclude_unreadable_group_board_rows_and_counts(): void
    {
        foreach (['/api/modules/sirsoft-board/me/my-comments', '/api/modules/sirsoft-board/me/reactions', '/api/modules/sirsoft-board/me/reports'] as $url) {
            $response = $this->actingAs($this->member)->getJson($url)->assertOk();

            $this->assertSame(1, $this->total($response), $url);
            $this->assertStringNotContainsString('"gr941-my-locked"', $response->getContent(), $url);
        }
    }

    /**
     * 명단에 들면 다시 보인다.
     *
     * @scenario subject=listed_user, access=allowed
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_listed_member_sees_rows_again(): void
    {
        $this->group->accessEntries()->create(['subject_type' => 'user', 'subject_id' => $this->member->id]);
        BoardGroupAccess::flush();

        foreach (['/api/modules/sirsoft-board/me/my-comments', '/api/modules/sirsoft-board/me/reactions', '/api/modules/sirsoft-board/me/reports'] as $url) {
            $this->assertSame(2, $this->total($this->actingAs($this->member)->getJson($url)->assertOk()), $url);
        }
    }

    /**
     * 「내가 쓴 글」은 그대로다(본인 글).
     *
     * @scenario subject=outsider, access=allowed
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_authored_posts_are_unfiltered(): void
    {
        $response = $this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/board-activities?activity_type=authored')->assertOk();

        $this->assertStringContainsString('gr941-my-locked 글', $response->getContent());
    }

    /**
     * 그룹과 무관하게 게시판 읽기 권한을 잃은 게시판의 행도 빠지고 건수도 맞다(D7 — 그룹을 안 쓰는 사이트에서도).
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_lists_exclude_board_whose_read_permission_was_lost(): void
    {
        $noRead = $this->makeBoard('gr941-my-noread', [], false);
        $this->seedMyRows($noRead);

        $this->assertSame(2, $this->total($this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/my-comments')->assertOk()), '권한을 잃기 전에는 보인다(대조군)');

        Permission::where('identifier', 'sirsoft-board.gr941-my-noread.posts.read')->firstOrFail()->roles()->detach();
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();

        foreach (self::LISTS as $url) {
            $response = $this->actingAs($this->member->fresh())->getJson($url)->assertOk();
            $this->assertSame(1, $this->total($response), $url);
            $this->assertStringNotContainsString('gr941-my-noread', $response->getContent(), $url);
            $this->assertCount(1, $this->rows($response), "{$url} 행 수와 건수가 어긋난다");
        }
    }

    /**
     * 회귀 — 게시판이 지워진(board_id NULL) 반응·신고는 제외 목록이 비어 있지 않아도(읽을 수 없는 게시판이 있어도) 그대로 보인다.
     * SQL 의 `NULL NOT IN (...)` 은 거짓이라 `whereNotIn` 만 쓰면 이 행이 사라진다.
     *
     * @scenario subject=outsider, access=allowed
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_rows_of_deleted_board_stay_visible_with_non_empty_exclusion(): void
    {
        $gone = $this->makeBoard('gr941-my-gone');
        $this->seedMyRows($gone);
        DB::table('board_reactions')->where('board_id', $gone->id)->update(['board_id' => null]);
        DB::table('boards_reports')->where('board_id', $gone->id)->update(['board_id' => null]);
        $this->assertSame(1, DB::table('board_reactions')->where('user_id', $this->member->id)->whereNull('board_id')->count(), '전제 — 게시판 없는 반응');

        // 전제: 제외 목록이 비어 있지 않다 — locked(명단 밖 제한 그룹) 게시판이 그 목록에 든다
        $this->assertStringNotContainsString('"gr941-my-locked"', $this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/reactions')->getContent());

        foreach (['/api/modules/sirsoft-board/me/reactions', '/api/modules/sirsoft-board/me/reports'] as $url) {
            $this->assertSame(2, $this->total($this->actingAs($this->member)->getJson($url)->assertOk()), "{$url} — 게시판이 지워진 행이 사라졌다");
        }
    }

    /**
     * 마이페이지 활동 카드(me/activity-stats)의 댓글·반응·신고 세 숫자가 목록 건수와 같은 읽기 기준을 따른다(D7).
     * 명단 밖이면 1·1·1(목록과 같다), 명단에 들면 2·2·2, 게시판 읽기 권한을 잃은 게시판도 빠진다.
     * 「작성한 글」 숫자는 본인 글이라 줄지 않는다.
     *
     * @scenario subject=outsider, access=denied
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_activity_card_counts_follow_read_gate(): void
    {
        $stats = fn () => $this->actingAs($this->member->fresh())->getJson('/api/modules/sirsoft-board/me/activity-stats')->assertOk()->json('data');

        // 명단 밖 — 카드 숫자가 목록 건수와 같다(이 셋은 고치기 전 2 였다)
        $data = $stats();
        foreach (['total_comments' => '/api/modules/sirsoft-board/me/my-comments', 'total_reactions' => '/api/modules/sirsoft-board/me/reactions', 'total_reports' => '/api/modules/sirsoft-board/me/reports'] as $key => $url) {
            $this->assertSame(1, $data[$key], "{$key} — 명단 밖 그룹 게시판 행을 센다");
            $this->assertSame($this->total($this->actingAs($this->member)->getJson($url)->assertOk()), $data[$key], "{$key} 가 {$url} 건수와 다르다");
        }
        $this->assertSame(2, $data['total_posts'], '「작성한 글」은 본인 글이라 줄지 않는다');

        // 명단에 들면 다시 센다(대조군 — 과차단 회귀)
        $this->group->accessEntries()->create(['subject_type' => 'user', 'subject_id' => $this->member->id]);
        BoardGroupAccess::flush();
        $data = $stats();
        foreach (['total_comments', 'total_reactions', 'total_reports'] as $key) {
            $this->assertSame(2, $data[$key], "{$key} — 명단 회원에게는 센다");
        }

        // 그룹과 무관하게 게시판 읽기 권한을 잃은 게시판도 뺀다
        $noRead = $this->makeBoard('gr941-my-noread', [], false);
        $this->seedMyRows($noRead);
        Cache::flush();
        $this->assertSame(3, $stats()['total_comments'], '권한을 잃기 전에는 센다(대조군)');
        Permission::where('identifier', 'sirsoft-board.gr941-my-noread.posts.read')->firstOrFail()->roles()->detach();
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();
        $data = $stats();
        foreach (['total_comments', 'total_reactions', 'total_reports'] as $key) {
            $this->assertSame(2, $data[$key], "{$key} — 읽기 권한을 잃은 게시판 행을 센다");
        }
    }

    /**
     * 회귀 — 카드 숫자도 게시판이 지워진(board_id NULL) 반응·신고는 제외 목록이 비어 있지 않아도 센다(목록과 같다).
     *
     * @scenario subject=outsider, access=allowed
     *
     * @effects my_lists_follow_read_gate
     *
     * @return void 반환값 없음
     */
    public function test_activity_card_keeps_rows_of_deleted_board(): void
    {
        $gone = $this->makeBoard('gr941-my-gone');
        $this->seedMyRows($gone);
        DB::table('board_reactions')->where('board_id', $gone->id)->update(['board_id' => null]);
        DB::table('boards_reports')->where('board_id', $gone->id)->update(['board_id' => null]);
        Cache::flush();

        $data = $this->actingAs($this->member)->getJson('/api/modules/sirsoft-board/me/activity-stats')->assertOk()->json('data');
        $this->assertSame(2, $data['total_reactions'], '게시판이 지워진 반응이 사라졌다');
        $this->assertSame(2, $data['total_reports'], '게시판이 지워진 신고가 사라졌다');
    }

    /**
     * 한 게시판에 회원의 글·댓글·반응·신고를 하나씩 넣습니다.
     *
     * @param  Board  $board  게시판
     * @return void 반환값 없음
     */
    private function seedMyRows(Board $board): void
    {
        $postId = $this->insertPost($board, $this->member->id, "{$board->slug} 글");
        DB::table('board_comments')->insert([
            'board_id' => $board->id, 'post_id' => $postId, 'user_id' => $this->member->id, 'author_name' => '회원',
            'content' => "{$board->slug} 댓글", 'ip_address' => '127.0.0.1', 'status' => 'published', 'depth' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('board_reactions')->insert([
            'user_id' => $this->member->id, 'target_type' => 'post', 'target_id' => $postId, 'board_id' => $board->id,
            'reaction_type_id' => ReactionType::query()->where('code', 'like')->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $report = Report::factory()->create(['board_id' => $board->id, 'target_type' => 'post', 'target_id' => $postId]);
        ReportLog::factory()->create(['report_id' => $report->id, 'reporter_id' => $this->member->id]);
    }

    /**
     * 목록 응답의 행 배열 — 목록마다 모양이 달라(`data.data`·`data.items`·`data`) 차례로 본다.
     *
     * @param  TestResponse  $response  응답
     * @return array<int, mixed> 행
     */
    private function rows($response): array
    {
        foreach (['data.data', 'data.items', 'data.comments', 'data'] as $path) {
            $value = $response->json($path);
            if (is_array($value) && array_is_list($value)) {
                return $value;
            }
        }

        $this->fail('응답에서 행 배열을 찾지 못했다: '.substr($response->getContent(), 0, 300));
    }

    /**
     * 목록 응답의 전체 건수 — 목록마다 쪽나눔 모양이 달라(`data.total`·`data.pagination.total`·`data.meta.total`) 셋을 차례로 본다.
     *
     * @param  TestResponse  $response  응답
     * @return int 전체 건수
     */
    private function total($response): int
    {
        $total = $response->json('data.total') ?? $response->json('data.pagination.total') ?? $response->json('data.meta.total') ?? $response->json('meta.total');
        $this->assertNotNull($total, '응답에서 전체 건수를 찾지 못했다: '.substr($response->getContent(), 0, 300));

        return (int) $total;
    }

    /**
     * 게시글을 바로 넣습니다.
     *
     * @param  Board  $board  게시판
     * @param  int  $userId  작성자
     * @param  string  $title  제목
     * @return int 게시글 ID
     */
    private function insertPost(Board $board, int $userId, string $title): int
    {
        return DB::table('board_posts')->insertGetId([
            'board_id' => $board->id, 'title' => $title, 'content' => '본문', 'user_id' => $userId, 'author_name' => '회원',
            'ip_address' => '127.0.0.1', 'status' => 'published', 'trigger_type' => 'user',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
