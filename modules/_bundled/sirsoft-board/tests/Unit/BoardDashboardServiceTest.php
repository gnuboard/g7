<?php

namespace Modules\Sirsoft\Board\Tests\Unit;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../ModuleTestCase.php';

use Carbon\CarbonImmutable;
use Modules\Sirsoft\Board\Enums\ReportStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardStat;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\Report;
use Modules\Sirsoft\Board\Services\BoardDashboardService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 대시보드 서비스 테스트
 */
class BoardDashboardServiceTest extends ModuleTestCase
{
    private BoardDashboardService $service;

    private Board $board;

    /**
     * 전역 집계 표와 원본 글·댓글·신고를 비우고 서비스와 시험용 게시판을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 집계의 「오늘」은 사이트 표준시의 하루다(siteToday). 사이트 날짜와 UTC 날짜가 같은 시각으로
        // 고정해 실행 시각(한국 새벽 등)과 무관하게 같은 결과를 낸다 — 날짜 경계 자체는
        // BoardSiteDayBoundaryTest 가 잰다.
        $this->travelTo(CarbonImmutable::parse('2030-01-15 03:00:00', 'UTC'));

        // DatabaseTransactions 는 테스트 시작 전부터 있던 데이터를 정리하지 못한다.
        // board_stats 는 전역 단일 집계 테이블이고, 같은 PHPUnit 스위트의 다른 테스트가
        // 트랜잭션 외부로 board_posts/comments/reports 잔여 행을 남겼을 수 있다.
        // 본 테스트는 "전체 게시판 across boards" 카운트를 단언하므로 모두 명시 초기화한다.
        Report::query()->forceDelete();
        Comment::query()->forceDelete();
        Post::query()->forceDelete();
        BoardStat::query()->delete();

        $this->service = $this->app->make(BoardDashboardService::class);
        $this->board = Board::create([
            'name' => ['ko' => '테스트 게시판', 'en' => 'Test Board'],
            'slug' => 'dashboard-test-'.uniqid(),
            'type' => 'basic',
        ]);

        // 최신글은 게시판별 관리 읽기 권한으로 게시판 집합을 만든다(전수조사 ①). 모델로 바로
        // 만든 게시판에는 그 권한 행이 없고 호출자도 비로그인이라, 권한을 심고 관리자로 호출한다 —
        // 그러지 않으면 이 시험이 측정하려는 축(삭제 글 제외·답글 제외)과 무관하게 빈 목록이 된다.
        $this->grantAdminRoleBoardScopePermissions($this->board);
        $this->actingAs($this->createAdminUser(['sirsoft-board.dashboard.view']));
    }

    /**
     * 게시글을 생성합니다 (생성일 지정 가능).
     *
     * @param  string  $title  제목
     * @param  string|null  $createdAt  생성 시각(UTC 저장값, null 이면 지금)
     * @param  bool  $trashed  만든 뒤 삭제 상태로 둘지 여부
     * @return Post 생성된 게시글
     */
    private function makePost(string $title, ?string $createdAt = null, bool $trashed = false): Post
    {
        $post = Post::create([
            'board_id' => $this->board->id,
            'title' => $title,
            'content' => '내용',
            'ip_address' => '127.0.0.1',
        ]);

        if ($createdAt !== null) {
            $post->forceFill(['created_at' => $createdAt])->saveQuietly();
        }
        if ($trashed) {
            $post->delete();
        }

        return $post;
    }

    /**
     * 댓글을 생성합니다 (생성일 지정 가능).
     *
     * @param  int  $postId  게시글 ID
     * @param  string|null  $createdAt  생성 시각(UTC 저장값, null 이면 지금)
     * @param  bool  $trashed  만든 뒤 삭제 상태로 둘지 여부
     * @return Comment 생성된 댓글
     */
    private function makeComment(int $postId, ?string $createdAt = null, bool $trashed = false): Comment
    {
        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $postId,
            'content' => '댓글',
            'ip_address' => '127.0.0.1',
        ]);

        if ($createdAt !== null) {
            $comment->forceFill(['created_at' => $createdAt])->saveQuietly();
        }
        if ($trashed) {
            $comment->delete();
        }

        return $comment;
    }

    /**
     * 「오늘」 카드가 board_stats 의 사이트 하루 행을 읽는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_posts, user_role=admin_with_dashboard_permission
     *
     * @effects today_posts_badge_reflects_overview_api, today_comments_badge_reflects_overview_api
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_get_overview_reads_today_row_from_board_stats(): void
    {
        $today = $this->service->siteToday()->toDateString();
        BoardStat::create(['date' => $today, 'post_count' => 3, 'comment_count' => 8]);

        $overview = $this->service->getOverview();

        $this->assertSame(3, $overview['today_posts']);
        $this->assertSame(8, $overview['today_comments']);
    }

    /**
     * 오늘 행이 없으면 「오늘」 카드가 0 을 돌려주는지 확인합니다.
     *
     * @scenario module_state=active, data_state=no_posts, user_role=admin_with_dashboard_permission
     *
     * @effects today_posts_badge_reflects_overview_api, overview_zero_when_today_row_missing
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_get_overview_returns_zero_when_today_row_missing(): void
    {
        $overview = $this->service->getOverview();

        $this->assertSame(0, $overview['today_posts']);
        $this->assertSame(0, $overview['today_comments']);
    }

    /**
     * 추이 그래프가 최근 7일 막대와 합계를 돌려주는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_posts, user_role=admin_with_dashboard_permission
     *
     * @effects post_graph_chart_renders_7_days_from_post_graph_api, total_posts_displays_sum_of_7_days, total_comments_displays_sum_of_7_days
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_get_post_graph_returns_current_7_day_bars_and_totals(): void
    {
        $today = $this->service->siteToday();
        for ($i = 0; $i < 7; $i++) {
            BoardStat::create([
                'date' => $today->subDays($i)->toDateString(),
                'post_count' => 2,
                'comment_count' => 3,
            ]);
        }

        $graph = $this->service->getPostGraph(7);

        $this->assertCount(7, $graph['days']);
        $this->assertSame(14, $graph['total_posts']);
        $this->assertSame(21, $graph['total_comments']);
        // 막대는 날짜 오름차순
        $this->assertSame($today->subDays(6)->toDateString(), $graph['days'][0]['date']);
        $this->assertSame($today->toDateString(), $graph['days'][6]['date']);
    }

    /**
     * 직전 7일 대비 증감율을 계산하는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_previous_week, user_role=admin_with_dashboard_permission
     *
     * @effects posts_change_rate_emerald_when_positive, post_graph_change_rate_vs_previous_week
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_post_graph_change_rate_is_calculated_vs_previous_7_days(): void
    {
        $today = $this->service->siteToday();
        // 이번 7일: 게시글 합 14
        for ($i = 0; $i < 7; $i++) {
            BoardStat::create(['date' => $today->subDays($i)->toDateString(), 'post_count' => 2, 'comment_count' => 0]);
        }
        // 직전 7일(8~14일 전): 게시글 합 7
        for ($i = 7; $i < 14; $i++) {
            BoardStat::create(['date' => $today->subDays($i)->toDateString(), 'post_count' => 1, 'comment_count' => 0]);
        }

        $graph = $this->service->getPostGraph(7);

        // (14 - 7) / 7 * 100 = 100.0
        $this->assertSame(100.0, $graph['posts_change']);
    }

    /**
     * 직전 7일 자료가 없으면 증감율이 null 인지 확인합니다.
     *
     * @scenario module_state=active, data_state=no_previous_week, user_role=admin_with_dashboard_permission
     *
     * @effects posts_change_rate_dash_when_previous_week_empty
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_post_graph_change_rate_is_null_when_no_previous_data(): void
    {
        $today = $this->service->siteToday();
        for ($i = 0; $i < 7; $i++) {
            BoardStat::create(['date' => $today->subDays($i)->toDateString(), 'post_count' => 2, 'comment_count' => 3]);
        }

        $graph = $this->service->getPostGraph(7);

        $this->assertNull($graph['posts_change']);
        $this->assertNull($graph['comments_change']);
    }

    /**
     * 집계 행이 없으면 마지막 집계 캡션이 비는지 확인합니다.
     *
     * @scenario module_state=active, data_state=no_posts, user_role=admin_with_dashboard_permission
     *
     * @effects post_graph_updated_at_caption_hidden_when_no_aggregated_rows
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_post_graph_updated_at_display_is_empty_when_no_rows(): void
    {
        // board_stats 가 비어 있으면 updated_at 은 null 이고 표시 문자열은 빈 문자열이어야 한다.
        // 캡션은 빈 문자열을 falsy 로 평가해 노출되지 않는다 (레이아웃 if 조건 회귀 가드).
        $graph = $this->service->getPostGraph(7);

        $this->assertNull($graph['updated_at']);
        $this->assertSame('', $graph['updated_at_display']);
    }

    /**
     * 마지막 집계 캡션이 게시판 날짜 표시 규칙을 따르는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_posts, user_role=admin_with_dashboard_permission
     *
     * @effects post_graph_updated_at_caption_uses_board_date_format
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_post_graph_updated_at_display_uses_board_date_format(): void
    {
        // FormatsBoardDate 표준형 규칙:
        //   - 24시간 이상 차이: 올해는 'MM-DD', 작년 이전은 'YY-MM-DD'
        // 캡션이 게시판 날짜 표시 규칙과 일관되어야 한다는 회귀 가드.
        // (게시글 created_at 표시와 동일 컨벤션 — 시각 검증 피드백)
        $today = $this->service->siteToday();
        // 어제 자정에 마지막 스케줄러가 돈 상황을 시뮬레이션
        $yesterdayBoundary = $today->subDay()->setTime(0, 0, 0);
        $row = BoardStat::create([
            'date' => $today->subDay()->toDateString(),
            'post_count' => 1,
            'comment_count' => 0,
        ]);
        // updated_at 은 UTC 저장 시각 — 사이트 하루의 자정을 UTC 로 바꿔 적어야 「24시간 전」이 된다.
        $row->forceFill(['updated_at' => $yesterdayBoundary->utc()->toDateTimeString()])->saveQuietly();

        $graph = $this->service->getPostGraph(7);

        // 캡션은 비어 있지 않아야 하고, 시각만 'HH:MM' 으로 잘라 쓰던 기존 동작과 달라야 한다.
        $this->assertNotSame('', $graph['updated_at_display']);
        // 표준형 표시 규칙: 24시간 이상 차이 → 'MM-DD' (또는 작년 이전이면 'YY-MM-DD')
        // 어제 자정은 정확히 24시간 경계라 항상 day-format 으로 떨어진다.
        $this->assertMatchesRegularExpression(
            '/^\d{2}-\d{2}(\s\d{2}:\d{2})?$|^\d{2}-\d{2}-\d{2}$/',
            $graph['updated_at_display'],
        );
    }

    /**
     * 최신글이 삭제 글을 빼고 최신순으로 나오는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_posts, user_role=admin_with_dashboard_permission
     *
     * @effects latest_posts_card_renders_recent_posts_api_items
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_get_recent_posts_returns_non_deleted_posts_ordered_by_latest(): void
    {
        $this->makePost('오래된 글', $this->service->siteToday()->subDays(2)->toDateTimeString());
        $this->makePost('삭제된 글', null, trashed: true);
        $latest = $this->makePost('최신 글');

        $posts = $this->service->getRecentPosts(5);

        $this->assertCount(2, $posts);
        $this->assertSame($latest->id, $posts->first()->id);
    }

    /**
     * 최신글에서 답글을 빼고 원글만 나오는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_posts, user_role=admin_with_dashboard_permission
     *
     * @effects latest_posts_card_excludes_replies_shows_only_root_posts
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_get_recent_posts_excludes_replies(): void
    {
        // 대시보드 "최신 게시글" 카드는 본문 글만 보여줘야 한다 (답글 Re: 제외).
        // 시각 검증 피드백: "최신 게시글이 최신순으로 안 나오는 것 같다" — 원인은 답글이 섞여 표시된 것.
        // PostRepository::getRecentAcrossBoards 가 whereNull('parent_id') 누락했던 회귀 가드.
        $parent = $this->makePost('원글');
        $reply = $this->makePost('Re: 원글');
        $reply->forceFill(['parent_id' => $parent->id])->saveQuietly();

        $posts = $this->service->getRecentPosts(5);

        $this->assertCount(1, $posts);
        $this->assertSame($parent->id, $posts->first()->id);
    }

    /**
     * 미처리 신고 목록과 총 건수를 돌려주는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_reports, user_role=admin_with_dashboard_permission
     *
     * @effects pending_reports_card_renders_pending_reports_api_items, pending_reports_count_badge_shows_total
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_get_pending_reports_returns_items_and_total(): void
    {
        Report::create(['board_id' => $this->board->id, 'target_type' => 'post', 'target_id' => 1, 'status' => ReportStatus::Pending, 'last_reported_at' => now()]);
        Report::create(['board_id' => $this->board->id, 'target_type' => 'comment', 'target_id' => 2, 'status' => ReportStatus::Review, 'last_reported_at' => now()]);
        Report::create(['board_id' => $this->board->id, 'target_type' => 'post', 'target_id' => 3, 'status' => ReportStatus::Rejected, 'last_reported_at' => now()]);

        $result = $this->service->getPendingReports(5);

        // Pending + Review 만 (Rejected 제외)
        $this->assertSame(2, $result['total']);
        $this->assertCount(2, $result['items']);
    }

    /**
     * 집계가 최근 7일만 갱신하고 그 이전 행은 보존하는지 확인합니다.
     *
     * @scenario module_state=active, data_state=has_posts, user_role=admin_with_dashboard_permission
     *
     * @effects post_graph_chart_renders_7_days_from_post_graph_api, board_stats_aggregate_upserts_recent_days_only
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_aggregate_recent_days_upserts_only_recent_7_days_preserving_older(): void
    {
        $today = $this->service->siteToday();

        // 8일 전 기존 행 (보존되어야 함)
        $eightDaysAgo = $today->subDays(8)->toDateString();
        BoardStat::create(['date' => $eightDaysAgo, 'post_count' => 99, 'comment_count' => 99]);

        // 오늘 게시글 2건(1건 삭제), 댓글 1건
        $p = $this->makePost('오늘1');
        $this->makePost('오늘2', null, trashed: true);
        $this->makeComment($p->id);

        $this->service->aggregateRecentDays(7);

        // 오늘 행: 삭제 제외 게시글 1, 댓글 1
        $todayRow = BoardStat::where('date', $today->toDateString())->first();
        $this->assertSame(1, $todayRow->post_count);
        $this->assertSame(1, $todayRow->comment_count);

        // 8일 전 행은 변경되지 않음
        $oldRow = BoardStat::where('date', $eightDaysAgo)->first();
        $this->assertSame(99, $oldRow->post_count);

        // 7일치 + 8일전 1행 = 8행
        $this->assertSame(8, BoardStat::count());
    }

    /**
     * 집계를 다시 돌려도 행이 늘지 않는지 확인합니다.
     *
     * @scenario module_state=active, data_state=no_posts, user_role=admin_with_dashboard_permission
     *
     * @effects post_graph_chart_renders_7_days_from_post_graph_api, board_stats_aggregate_idempotent
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_aggregate_recent_days_is_idempotent_on_rerun(): void
    {
        $this->service->aggregateRecentDays(7);
        $this->service->aggregateRecentDays(7);

        $this->assertSame(7, BoardStat::count());
    }
}
