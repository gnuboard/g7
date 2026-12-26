<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\ReportStatus;
use Modules\Sirsoft\Board\Models\Report;
use Modules\Sirsoft\Board\Models\ReportLog;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 마이페이지 「내 신고」 발췌와 목록·읽기 분리
 *
 * 내 신고 목록(`GET /me/reports` → `ReportService::paginateMyReports` → `UserReportResource`)은 목록 보기가 있는 게시판의
 * 행을 싣는다(`getUnlistableActiveBoardIds` 로 목록도 없는 게시판만 뺀다). 본문 발췌(`excerpt`)는 글 읽기가 있을 때만 싣는다 —
 * 목록만 있는 게시판의 글을 신고했던 회원에게 그 글 본문을 발췌로 보여 주면 상세 403 을 우회하게 된다.
 *
 * @scenario board-list-read-split
 */
class MyReportExcerptGateTest extends BoardTestCase
{
    /** 분리 자체를 시험한다 — 도우미가 posts.list 를 덧붙이지 않게 한다 */
    protected static bool $mirrorListWithRead = false;

    private const ENDPOINT = '/api/modules/sirsoft-board/me/reports';

    /** 신고 시점 스냅샷 본문 */
    private const SNAPSHOT_BODY = '신고발췌본문문장';

    private User $reporter;

    private int $logId;

    /**
     * 신고자와, 다른 회원 글에 대한 신고 한 건을 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->reporter = $this->createUser();
        // 신고한 글은 다른 회원의 글이다(읽기 범위 「본인 글만」 판정의 대상)
        $postId = $this->createTestPost(['title' => '신고한 글 제목', 'content' => self::SNAPSHOT_BODY, 'user_id' => $this->createUser()->id]);

        $report = Report::factory()->create([
            'board_id' => $this->board->id,
            'target_type' => 'post',
            'target_id' => $postId,
            'status' => ReportStatus::Pending,
        ]);
        $this->logId = (int) ReportLog::factory()->create([
            'report_id' => $report->id,
            'reporter_id' => $this->reporter->id,
            'snapshot' => [
                'board_name' => '테스트 게시판',
                'title' => '신고한 글 제목',
                'content' => self::SNAPSHOT_BODY,
                'content_mode' => 'text',
                'author_name' => '작성자',
            ],
        ])->id;
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키로 바꿉니다.
     *
     * @param  array<int, string>  $keys  권한 키
     * @return void 반환값 없음
     */
    private function setUserPermissions(array $keys): void
    {
        $role = Role::where('identifier', 'user')->first();
        $ids = $role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id');
        $role->permissions()->detach($ids);
        foreach ($keys as $key) {
            $perm = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 내 신고 목록에서 이 신고 행을 찾습니다.
     *
     * @return array<string, mixed>|null 행 (없으면 null)
     */
    private function row(): ?array
    {
        $response = $this->actingAs($this->reporter, 'sanctum')->getJson(self::ENDPOINT);
        $response->assertOk();

        return collect($response->json('data.data') ?? [])->firstWhere('id', $this->logId);
    }

    /**
     * 목록만(읽기 없음): 행과 제목은 보이되 `excerpt` 가 null 이고 응답 어디에도 본문이 없다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects my_report_excerpt_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_list_only_board_report_row_has_null_excerpt(): void
    {
        $this->setUserPermissions(['posts.list']);

        $row = $this->row();

        $this->assertNotNull($row, '목록 보기가 있는 게시판의 신고 행은 보인다');
        $this->assertSame('신고한 글 제목', $row['title']);
        $this->assertNull($row['excerpt'], '글 읽기가 없으면 발췌는 null 이다');
        $this->assertStringNotContainsString(
            self::SNAPSHOT_BODY,
            json_encode($this->actingAs($this->reporter, 'sanctum')->getJson(self::ENDPOINT)->json(), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * 목록+읽기: 발췌가 실린다(대조군).
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects my_report_excerpt_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_readable_board_report_row_has_excerpt(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);

        $row = $this->row();

        $this->assertNotNull($row);
        $this->assertSame(self::SNAPSHOT_BODY, $row['excerpt']);
    }

    /**
     * 목록+읽기(본인 글만 범위): 남의 글을 신고했던 행은 발췌가 null 이다 — 글 읽기 「범위」까지 판정한다.
     *
     * 신고한 뒤 읽기 범위가 「본인 글만」으로 좁아진 회원이 내 신고 목록에서 그 글 본문을 발췌로 보면 상세 403 을 우회한다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects my_report_excerpt_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_reader_gets_null_excerpt_for_others_post(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);
        $this->setUserScope('posts.read', 'self');

        $row = $this->row();

        $this->assertNotNull($row, '행은 목록 보기로 보인다');
        $this->assertNull($row['excerpt'], '읽기 범위 밖(남의 글)이면 발췌는 null 이다');
    }

    /**
     * 댓글 신고: 글 읽기는 있지만 댓글 조회가 없으면 발췌가 null 이고, 둘 다 있으면 실린다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects my_report_excerpt_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_comment_report_excerpt_needs_comments_read(): void
    {
        $postId = $this->createTestPost(['title' => '댓글 달린 글']);
        $commentId = $this->createTestComment($postId, ['content' => '신고한댓글본문']);
        $report = Report::factory()->create([
            'board_id' => $this->board->id,
            'target_type' => 'comment',
            'target_id' => $commentId,
            'status' => ReportStatus::Pending,
        ]);
        $logId = (int) ReportLog::factory()->create([
            'report_id' => $report->id,
            'reporter_id' => $this->reporter->id,
            'snapshot' => ['title' => '댓글 달린 글', 'content' => '신고한댓글본문', 'content_mode' => 'text', 'author_name' => '작성자'],
        ])->id;

        $this->setUserPermissions(['posts.list', 'posts.read']);
        $rows = collect($this->actingAs($this->reporter, 'sanctum')->getJson(self::ENDPOINT)->assertOk()->json('data.data') ?? []);
        $row = $rows->firstWhere('id', $logId);
        $this->assertNotNull($row, '댓글 신고 행은 보인다');
        $this->assertNull($row['excerpt'], '댓글 조회가 없으면 댓글 발췌는 null 이다');

        $this->setUserPermissions(['posts.list', 'posts.read', 'comments.read']);
        // 같은 회원 객체는 앞 요청의 권한 캐시를 들고 있다 — 실제 요청처럼 새로 읽는다
        $rows = collect($this->actingAs($this->reporter->fresh(), 'sanctum')->getJson(self::ENDPOINT)->assertOk()->json('data.data') ?? []);
        $this->assertSame('신고한댓글본문', $rows->firstWhere('id', $logId)['excerpt'] ?? null, '댓글 조회까지 있으면 실린다');
    }

    /**
     * 내 신고 목록을 검색어로 조회해 이 신고 행이 걸리는지 봅니다.
     *
     * @param  string  $search  검색어
     * @param  string  $field  검색 대상(title·content·title_content)
     * @param  int|null  $logId  찾을 신고 로그 ID (null 이면 setUp 의 글 신고)
     * @return bool 걸리면 true
     */
    private function reportMatches(string $search, string $field, ?int $logId = null): bool
    {
        $response = $this->actingAs($this->reporter->fresh(), 'sanctum')
            ->getJson(self::ENDPOINT.'?'.http_build_query(['search' => $search, 'search_field' => $field]));
        $response->assertOk();

        return collect($response->json('data.data') ?? [])->contains('id', $logId ?? $this->logId);
    }

    /**
     * 본문 검색(B-3 「본문 검색=읽기」): 목록만이면 사본 본문으로는 걸리지 않고 제목으로만 걸린다. 읽기가 있으면 본문으로도 걸린다.
     *
     * 발췌를 가려도 「본문 낱말로 걸리는가」만으로 본문을 한 글자씩 맞혀 볼 수 있다(KVE-2026-3719 와 같은 종류).
     *
     * @scenario actor=member, list=granted, read=denied, read=granted, access=denied
     *
     * @effects my_report_body_search_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_body_search_needs_read_permission(): void
    {
        $this->setUserPermissions(['posts.list']);
        $this->assertFalse($this->reportMatches(self::SNAPSHOT_BODY, 'content'), '목록만이면 사본 본문으로 걸리지 않는다');
        $this->assertFalse($this->reportMatches(self::SNAPSHOT_BODY, 'title_content'), '제목+본문 검색에서도 본문으로는 걸리지 않는다');
        $this->assertTrue($this->reportMatches('신고한 글', 'title_content'), '제목으로는 걸린다(행은 목록 판정)');

        $this->setUserPermissions(['posts.list', 'posts.read']);
        $this->assertTrue($this->reportMatches(self::SNAPSHOT_BODY, 'content'), '읽기가 있으면 본문으로 걸린다(대조군)');
    }

    /**
     * 본문 검색 — 읽기 범위 「본인 글만」이면 남의 글 신고 사본은 본문으로 걸리지 않는다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects my_report_body_search_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_reader_body_search_skips_others_post(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);
        $this->setUserScope('posts.read', 'self');

        $this->assertFalse($this->reportMatches(self::SNAPSHOT_BODY, 'content'), '읽기 범위 밖(남의 글)은 본문으로 걸리지 않는다');
        $this->assertTrue($this->reportMatches('신고한 글', 'title'), '제목으로는 걸린다');
    }

    /**
     * 본문 검색 — 댓글 신고는 글 읽기와 댓글 조회가 모두 있어야 사본 본문으로 걸린다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects my_report_body_search_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_comment_report_body_search_needs_comments_read(): void
    {
        $postId = $this->createTestPost(['title' => '댓글 달린 글']);
        $commentId = $this->createTestComment($postId, ['content' => '검색댓글본문']);
        $report = Report::factory()->create([
            'board_id' => $this->board->id,
            'target_type' => 'comment',
            'target_id' => $commentId,
            'status' => ReportStatus::Pending,
        ]);
        $logId = (int) ReportLog::factory()->create([
            'report_id' => $report->id,
            'reporter_id' => $this->reporter->id,
            'snapshot' => ['title' => '댓글 달린 글', 'content' => '검색댓글본문', 'content_mode' => 'text', 'author_name' => '작성자'],
        ])->id;

        $this->setUserPermissions(['posts.list', 'comments.read']);
        $this->assertFalse($this->reportMatches('검색댓글본문', 'content', $logId), '글 읽기가 없으면 댓글 사본도 본문으로 걸리지 않는다');

        $this->setUserPermissions(['posts.list', 'posts.read']);
        $this->assertFalse($this->reportMatches('검색댓글본문', 'content', $logId), '댓글 조회가 없으면 걸리지 않는다');

        $this->setUserPermissions(['posts.list', 'posts.read', 'comments.read']);
        $this->assertTrue($this->reportMatches('검색댓글본문', 'content', $logId), '둘 다 있으면 걸린다(대조군)');

        // 댓글이 신고한 사람 자신의 글에 달렸어도 같다 — 「내 글」 예외는 내가 쓴 본문만 연다
        DB::table('board_posts')->where('id', $postId)->update(['user_id' => $this->reporter->id]);
        $this->assertTrue($this->reportMatches('검색댓글본문', 'content', $logId), '내 글의 댓글 — 읽기가 있으면 걸린다(대조군)');
        $this->setUserPermissions(['posts.list', 'posts.read', 'comments.read']);
        $this->setUserScope('posts.read', 'self');
        $this->assertTrue($this->reportMatches('검색댓글본문', 'content', $logId), '읽기 범위가 「본인 글만」이면 내 글의 댓글은 걸린다');
        $this->setUserPermissions(['posts.list', 'comments.read']);
        $this->assertFalse($this->reportMatches('검색댓글본문', 'content', $logId), '내 글이어도 글 읽기가 없으면 남의 댓글은 본문으로 걸리지 않는다');
    }

    /**
     * user 역할의 이 게시판 권한 하나에 범위를 줍니다.
     *
     * @param  string  $key  권한 키
     * @param  string  $scope  범위(self·role)
     * @return void 반환값 없음
     */
    private function setUserScope(string $key, string $scope): void
    {
        $role = Role::where('identifier', 'user')->first();
        $permission = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.{$key}")->first();
        // 실제 설치본의 posts.* 정의처럼 범위 메타를 둔다(config board_permission_definitions — S3)
        $permission->forceFill(['resource_route_key' => 'post', 'owner_key' => 'user_id'])->save();
        $role->permissions()->updateExistingPivot($permission->id, ['scope_type' => $scope]);
        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 목록도 읽기도 없음: 행 자체가 빠진다(목록 판정 — 행의 경계를 함께 고정한다).
     *
     * @scenario actor=member, list=denied, read=denied, access=denied
     *
     * @effects my_report_excerpt_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_unlistable_board_report_row_is_excluded(): void
    {
        $this->setUserPermissions([]);

        $this->assertNull($this->row(), '목록 보기도 없는 게시판의 신고 행은 빠진다');
    }
}
