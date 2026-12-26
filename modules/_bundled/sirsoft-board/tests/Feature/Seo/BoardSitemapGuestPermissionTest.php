<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Seo;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Seo\BoardSitemapContributor;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 공개 사이트맵이 비회원 읽기 권한을 지키는지 검증합니다 (전수조사 ②).
 *
 * 수정 전 결함: `BoardSitemapContributor` 가 게시판 권한을 보지 않아, 비회원이 열 수 없는
 * 게시판의 목록·글 URL 이 공개 사이트맵에 실렸다 — 글의 존재와 ID 가 인증 없이 드러난다.
 * 사이트맵은 요청 없이 굽는 산출물이라 열람자가 없으므로 판정은 **비회원 관점 고정**이다
 * (`BoardService::guestReadableActiveBoardIds()` — RSS 피드와 같은 집합).
 *
 * 권한 축은 대조군과 함께 잰다 — 비회원이 읽을 수 있는 게시판 URL 은 그대로 실려야 한다.
 */
class BoardSitemapGuestPermissionTest extends ModuleTestCase
{
    /**
     * 비회원이 읽을 수 있는 게시판 (대조군 — URL 이 실려야 한다)
     */
    private Board $publicBoard;

    /**
     * 비회원이 읽을 수 없는 게시판 (URL 이 0건이어야 한다)
     */
    private Board $memberOnlyBoard;

    /**
     * 공개 글 ID
     */
    private int $publicPostId;

    /**
     * 회원 전용 게시판의 글 ID
     */
    private int $memberOnlyPostId;

    /**
     * 시험 환경 — 게시판 2개와 글 1건씩, 비회원 권한은 공개 게시판에만.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->publicBoard = Board::factory()->create(['is_active' => true, 'slug' => 'sm-pub-'.uniqid()]);
        $this->memberOnlyBoard = Board::factory()->create(['is_active' => true, 'slug' => 'sm-mem-'.uniqid()]);

        // 두 게시판 모두 권한 행을 만들고, guest 역할은 공개 게시판에만 붙인다 —
        // 회원 전용 게시판에도 `user` 역할을 붙여 「정의되지 않은 권한」이 아니게 한다.
        $this->definePermission($this->publicBoard, ['guest', 'user']);
        $this->definePermission($this->memberOnlyBoard, ['user']);

        $this->publicPostId = $this->insertPost($this->publicBoard->id, '[사이트맵] 공개 글');
        $this->memberOnlyPostId = $this->insertPost($this->memberOnlyBoard->id, '[사이트맵] 회원 전용 글');

        PermissionMiddleware::clearGuestRoleCache();
        $this->mirrorSplitBoardPermissions(); // 1.3.3 — 목록 보기(posts.list)를 업그레이드 규칙으로 맞춘다(서비스를 바로 부르는 시험)
    }

    /**
     * 게시판의 `posts.read` 권한을 만들고 주어진 역할에 붙입니다.
     *
     * @param  Board  $board  대상 게시판
     * @param  array<int, string>  $roleIdentifiers  붙일 역할 식별자
     * @return void 반환값 없음
     */
    private function definePermission(Board $board, array $roleIdentifiers): void
    {
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$board->slug}.posts.read"],
            ['name' => ['ko' => '글 조회', 'en' => 'Read posts'], 'type' => 'user']
        );

        foreach ($roleIdentifiers as $identifier) {
            $role = Role::where('identifier', $identifier)->firstOrFail();
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $this->mirrorSplitBoardPermissions(); // 1.3.3 — 목록 보기를 업그레이드 규칙으로 맞춘다
    }

    /**
     * 사이트맵 기여자가 내보내는 URL 전량을 모읍니다.
     *
     * @return array<int, string> URL 목록
     */
    private function sitemapUrls(): array
    {
        $urls = [];

        foreach (app(BoardSitemapContributor::class)->getUrlsLazy() as $entry) {
            $urls[] = $entry['url'];
        }

        return $urls;
    }

    /**
     * 비회원이 읽을 수 없는 게시판의 목록·글 URL 이 사이트맵에 0건이다.
     *
     * @scenario surface=sitemap, access=denied
     *
     * @effects sitemap_excludes_boards_not_guest_readable
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sitemap_excludes_boards_the_guest_cannot_read(): void
    {
        $urls = $this->sitemapUrls();

        $memberOnlyHits = array_values(array_filter(
            $urls,
            fn (string $url) => str_contains($url, $this->memberOnlyBoard->slug)
        ));

        $this->assertSame([], $memberOnlyHits, '비회원이 읽을 수 없는 게시판의 URL 은 사이트맵에 0건이어야 한다.');
    }

    /**
     * 비회원이 읽을 수 있는 게시판의 목록·글 URL 은 그대로 실린다 (대조군).
     *
     * @scenario surface=sitemap, access=allowed
     *
     * @effects sitemap_excludes_boards_not_guest_readable
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function sitemap_keeps_guest_readable_board_urls(): void
    {
        $urls = $this->sitemapUrls();

        $listHit = array_values(array_filter(
            $urls,
            fn (string $url) => str_contains($url, $this->publicBoard->slug) && ! str_contains($url, (string) $this->publicPostId)
        ));
        $postHit = array_values(array_filter(
            $urls,
            fn (string $url) => str_contains($url, $this->publicBoard->slug) && str_contains($url, (string) $this->publicPostId)
        ));

        $this->assertNotSame([], $listHit, '비회원이 읽을 수 있는 게시판의 목록 URL 은 남아야 한다(대조군).');
        $this->assertNotSame([], $postHit, '비회원이 읽을 수 있는 게시판의 글 URL 은 남아야 한다(대조군).');
    }

    /**
     * 게시글을 직접 삽입합니다.
     *
     * @param  int  $boardId  게시판 ID
     * @param  string  $title  제목
     * @return int 생성된 글 ID
     */
    private function insertPost(int $boardId, string $title): int
    {
        return (int) DB::table('board_posts')->insertGetId([
            'board_id' => $boardId,
            'title' => $title,
            'content' => '내용',
            'content_mode' => 'text',
            'author_name' => '작성자',
            'is_secret' => false,
            'status' => PostStatus::Published->value,
            'depth' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
