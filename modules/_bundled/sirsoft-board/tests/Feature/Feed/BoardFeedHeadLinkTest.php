<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Feed;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use Modules\Sirsoft\Board\Listeners\BoardFeedHeadLinkListener;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 화면 머리말의 RSS 피드 안내(`link rel="alternate"`) 검증
 *
 * 피드 자동 발견은 **문서의 머리**에 있어야 리더가 찾는다. 그런데 안내를 아무 게시판에나 넣으면
 * 리더가 404 를 받는 주소를 구독하게 된다 — 피드 라우트가 「RSS 꺼짐·비회원이 읽을 수 없음」을
 * 404 로 끝내기 때문이다. 그래서 이 시험의 중심은 **안내와 응답이 같은 집합을 보는가**다.
 *
 * 코어 SEO 머리말의 확장 슬롯(`extraHeadTags`)에 넣으므로, 코어 블레이드를 건드리지 않았는지도
 * 같은 자리에서 확인된다(슬롯 밖에 쓰면 이 시험이 값을 찾지 못한다).
 */
class BoardFeedHeadLinkTest extends ModuleTestCase
{
    /**
     * 피드 안내 리스너
     */
    private BoardFeedHeadLinkListener $listener;

    /**
     * 시험 환경 — 리스너 하나.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->listener = app(BoardFeedHeadLinkListener::class);
    }

    /**
     * 게시판을 만들고 비회원 읽기 권한을 붙입니다.
     *
     * @param  bool  $useRss  RSS 사용 여부
     * @param  bool  $guestReadable  비회원 읽기 허용 여부
     * @return Board 생성된 게시판
     */
    private function makeBoard(bool $useRss, bool $guestReadable): Board
    {
        $board = Board::factory()->create([
            'is_active' => true,
            'slug' => 'bfh-'.uniqid(),
            'use_rss' => $useRss,
        ]);

        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$board->slug}.posts.read"],
            ['name' => ['ko' => '글 조회', 'en' => 'Read posts'], 'type' => 'user']
        );

        if ($guestReadable) {
            Role::where('identifier', 'guest')->firstOrFail()
                ->permissions()->syncWithoutDetaching([$permission->id]);
        }

        PermissionMiddleware::clearGuestRoleCache();
        // 리스너를 바로 부르는 시험이라 HTTP 요청 전 비추기가 돌지 않는다 — 1.3.3 목록 보기(posts.list)를 업그레이드 규칙으로 맞춘다
        $this->mirrorSplitBoardPermissions();

        return $board;
    }

    /**
     * 리스너를 호출합니다.
     *
     * @param  string  $canonicalUrl  정식 주소
     * @param  string  $layoutName  레이아웃 이름
     * @return string 머리말 확장 슬롯의 값
     */
    private function headTags(string $canonicalUrl, string $layoutName = 'board/index'): string
    {
        $result = $this->listener->addFeedLink(
            ['canonicalUrl' => $canonicalUrl, 'extraHeadTags' => ''],
            ['layoutName' => $layoutName],
        );

        return (string) ($result['extraHeadTags'] ?? '');
    }

    /**
     * RSS 를 켠 공개 게시판의 목록·상세 화면에 안내가 들어간다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_head_link_announced_for_enabled_public_board
     *
     * @return void 반환값 없음
     */
    public function test_enabled_public_board_gets_a_feed_link(): void
    {
        $board = $this->makeBoard(useRss: true, guestReadable: true);

        foreach (["/board/{$board->slug}", "/board/{$board->slug}/12"] as $url) {
            $tags = $this->headTags($url, 'board/show');

            $this->assertStringContainsString('rel="alternate"', $tags, "목록·상세 모두 안내가 있어야 한다: {$url}");
            $this->assertStringContainsString('type="application/rss+xml"', $tags);
            $this->assertStringContainsString("rss/{$board->slug}.xml", $tags, '그 게시판의 피드 주소여야 한다.');
        }
    }

    /**
     * 정식 주소에 질의·조각이 붙은 다국어 목록에서도 안내가 들어간다.
     *
     * 기본 언어가 아닌 목록의 정식 주소는 슬러그 바로 뒤가 `?locale=en` 이다 — 슬러그 뒤를 `/` 나 끝으로만
     * 받으면 목록만 안내가 빠지고 상세(슬러그 뒤가 `/글번호`)는 남는다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_head_link_announced_for_enabled_public_board
     *
     * @return void 반환값 없음
     */
    public function test_localized_list_canonical_with_query_gets_a_feed_link(): void
    {
        $board = $this->makeBoard(useRss: true, guestReadable: true);

        $urls = [
            "https://example.test/board/{$board->slug}?locale=en",
            "https://example.test/board/{$board->slug}?locale=ja&page=2",
            "https://example.test/board/{$board->slug}#top",
            "https://example.test/board/{$board->slug}/12?locale=en",
        ];

        foreach ($urls as $url) {
            $tags = $this->headTags($url, 'board/index');

            $this->assertStringContainsString("rss/{$board->slug}.xml", $tags, "질의·조각이 붙은 주소에도 안내가 있어야 한다: {$url}");
        }

        // 대조군 — 질의 안의 글자를 슬러그로 읽지 않는다
        $this->assertSame('', $this->headTags("https://example.test/search?next=/board/{$board->slug}", 'board/index'));
    }

    /**
     * RSS 를 끈 게시판에는 안내가 없다 — 켜져 있지 않은 주소는 404 다.
     *
     * @scenario feed=board, use_rss=off
     *
     * @effects rss_head_link_absent_when_feed_is_unavailable
     *
     * @return void 반환값 없음
     */
    public function test_disabled_board_gets_no_feed_link(): void
    {
        $board = $this->makeBoard(useRss: false, guestReadable: true);

        $this->assertSame('', $this->headTags("/board/{$board->slug}"));
    }

    /**
     * 비회원이 읽을 수 없는 게시판에는 설정을 켜도 안내가 없다 (피드도 404 다).
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_head_link_absent_when_feed_is_unavailable
     *
     * @return void 반환값 없음
     */
    public function test_member_only_board_gets_no_feed_link_even_when_enabled(): void
    {
        $board = $this->makeBoard(useRss: true, guestReadable: false);

        $this->assertSame('', $this->headTags("/board/{$board->slug}"));
    }

    /**
     * 게시판 화면이 아니면 손대지 않는다 (새글 모음·홈 등).
     *
     * @scenario feed=all, use_rss=on
     *
     * @effects rss_head_link_absent_when_feed_is_unavailable
     *
     * @return void 반환값 없음
     */
    public function test_non_board_layouts_are_left_alone(): void
    {
        $board = $this->makeBoard(useRss: true, guestReadable: true);

        $this->assertSame('', $this->headTags("/board/{$board->slug}", 'home'));
        $this->assertSame('', $this->headTags('/boards/new', 'board/new'));
    }

    /**
     * 구독 선언이 코어 머리말 슬롯 두 개(봇 SEO·사람 셸)이고 둘 다 필터다 — 코어 블레이드를 건드리지 않는다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_head_link_announced_for_enabled_public_board
     *
     * @return void 반환값 없음
     */
    public function test_listener_subscribes_only_to_the_core_head_slots(): void
    {
        $hooks = BoardFeedHeadLinkListener::getSubscribedHooks();

        $this->assertSame(['core.seo.filter_view_data', 'core.shell.filter_head_tags'], array_keys($hooks));
        $this->assertSame('addFeedLink', $hooks['core.seo.filter_view_data']['method']);
        $this->assertSame('addShellFeedLink', $hooks['core.shell.filter_head_tags']['method']);
        // `type` 을 빠뜨리면 기본값이 action 이라 **필터 체인에 등록되지 않는다** — 리스너가 멀쩡한데
        // 머리말에 아무것도 붙지 않는다(2026-12-01 라이브 실측으로 발견, 단위 시험은 초록이었다).
        $this->assertSame('filter', $hooks['core.seo.filter_view_data']['type'] ?? 'action');
        $this->assertSame('filter', $hooks['core.shell.filter_head_tags']['type'] ?? 'action');
    }

    /**
     * 사람 셸 리스너를 호출합니다.
     *
     * @param  string  $path  요청 경로
     * @param  string  $shell  셸 종류
     * @return array<int, array<string, mixed>> 셸 head 태그 목록
     */
    private function shellTags(string $path, string $shell = 'user'): array
    {
        return $this->listener->addShellFeedLink([], ['shell' => $shell, 'path' => $path, 'locale' => 'ko', 'templateIdentifier' => 'sirsoft-basic']);
    }

    /**
     * 사람 셸: RSS 를 켠 공개 게시판의 목록·상세 경로에 피드 안내 link 가 구조화 태그로 더해진다(봇 화면과 같은 주소·제목).
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_head_link_announced_for_enabled_public_board
     *
     * @return void 반환값 없음
     */
    public function test_user_shell_gets_feed_link_for_enabled_public_board(): void
    {
        $board = $this->makeBoard(useRss: true, guestReadable: true);

        foreach (['/board/'.$board->slug, '/board/'.$board->slug.'/12'] as $path) {
            $tags = $this->shellTags($path);

            $this->assertCount(1, $tags, $path);
            $this->assertSame('link', $tags[0]['tag']);
            $this->assertSame('alternate', $tags[0]['attrs']['rel']);
            $this->assertSame('application/rss+xml', $tags[0]['attrs']['type']);
            $this->assertStringEndsWith('/rss/'.$board->slug.'.xml', parse_url($tags[0]['attrs']['href'], PHP_URL_PATH) ?: '');
            $this->assertSame($board->getLocalizedName(), $tags[0]['attrs']['title']);
            $this->assertStringContainsString(e($tags[0]['attrs']['href']), $this->headTags('https://example.test/board/'.$board->slug), '봇 화면과 같은 주소');
        }
    }

    /**
     * 사람 셸: RSS 꺼짐·비회원 읽기 불가 게시판·게시판 밖 경로·관리자 셸에는 안내가 없다.
     *
     * @scenario feed=board, use_rss=off
     *
     * @effects rss_head_link_absent_when_feed_is_unavailable
     *
     * @return void 반환값 없음
     */
    public function test_user_shell_gets_no_feed_link_when_unavailable(): void
    {
        $off = $this->makeBoard(useRss: false, guestReadable: true);
        $private = $this->makeBoard(useRss: true, guestReadable: false);
        $public = $this->makeBoard(useRss: true, guestReadable: true);

        $this->assertSame([], $this->shellTags('/board/'.$off->slug));
        $this->assertSame([], $this->shellTags('/board/'.$private->slug));
        $this->assertSame([], $this->shellTags('/shop/products'));
        $this->assertSame([], $this->shellTags('/'));
        $this->assertSame([], $this->shellTags('/board/'.$public->slug, 'admin'));
    }
}
