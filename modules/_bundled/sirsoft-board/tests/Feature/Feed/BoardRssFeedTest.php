<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Feed;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Support\SiteUrl;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 RSS 피드 검증 (게시판별 · 전체 통합)
 *
 * 수용 기준 둘을 직접 잰다 — ① 권한 없는 게시판·비밀글이 피드에 없다 ② 표준 리더에서 읽힌다
 * (XML well-formed + 규격 필수 요소).
 *
 * 피드는 **비회원 관점 고정**이 계약이다. 로그인한 사람이 열어도 같은 본문이 나가야 한다 —
 * 리더·프록시·CDN 이 캐시해 공유하므로, 열람자에 따라 본문이 달라지면 한 사람의 비밀글이 다른
 * 방문자에게 배달된다. 그래서 「로그인해도 같은 응답」을 명시적으로 잰다.
 *
 * 404 의 사유는 네 가지(없음·비활성·설정 꺼짐·비회원 읽기 권한 없음)인데 **모두 404 로 합친다** —
 * 사유를 가르면 「설정은 꺼졌지만 존재하는 게시판」이 응답으로 드러난다.
 */
class BoardRssFeedTest extends ModuleTestCase
{
    /**
     * RSS 를 켠 공개 게시판
     */
    private Board $publicBoard;

    /**
     * RSS 를 켰지만 비회원이 읽을 수 없는 게시판 (권한 축 대조군)
     */
    private Board $memberOnlyBoard;

    /**
     * RSS 를 끈 공개 게시판
     */
    private Board $feedOffBoard;

    /**
     * 시험 환경 — 게시판 3개와 권한.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->publicBoard = $this->makeBoard('rss-pub-', ['guest', 'user'], ['use_rss' => true, 'rss_item_count' => 30]);
        $this->memberOnlyBoard = $this->makeBoard('rss-mem-', ['user'], ['use_rss' => true]);
        $this->feedOffBoard = $this->makeBoard('rss-off-', ['guest', 'user'], ['use_rss' => false]);

        \App\Http\Middleware\PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 게시판을 만들고 읽기 권한을 역할에 붙입니다.
     *
     * @param  string  $prefix  슬러그 앞글자
     * @param  array<int, string>  $readRoles  `posts.read` 를 줄 역할
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return Board 생성된 게시판
     */
    private function makeBoard(string $prefix, array $readRoles, array $attributes = []): Board
    {
        $board = Board::factory()->create(array_merge([
            'is_active' => true,
            'secret_mode' => 'enabled',
            'slug' => $prefix.uniqid(),
        ], $attributes));

        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$board->slug}.posts.read"],
            ['name' => ['ko' => '글 조회', 'en' => 'Read posts'], 'type' => 'user']
        );

        foreach (array_unique([...$readRoles, 'admin']) as $identifier) {
            Role::where('identifier', $identifier)->firstOrFail()
                ->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $board;
    }

    /**
     * 글을 만듭니다.
     *
     * @param  Board  $board  게시판
     * @param  string  $title  제목
     * @param  array<string, mixed>  $attributes  추가 속성
     * @param  bool  $deleted  만든 뒤 소프트 삭제할지
     * @return Post 생성된 글
     */
    private function makePost(Board $board, string $title, array $attributes = [], bool $deleted = false): Post
    {
        $post = Post::create(array_merge([
            'board_id' => $board->id,
            'title' => $title,
            'content' => '<p>본문 '.$title.'</p>',
            'content_mode' => 'html',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));

        if ($deleted) {
            $post->delete();
        }

        return $post;
    }

    /**
     * 게시판별 피드 주소를 만듭니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return string 주소
     */
    private function boardFeedUrl(string $slug): string
    {
        return "/modules/sirsoft-board/rss/{$slug}.xml";
    }

    /**
     * 통합 피드 주소
     */
    private const COMBINED_URL = '/modules/sirsoft-board/rss.xml';

    /**
     * 켠 공개 게시판의 피드가 규격대로 열린다 (표준 리더 수용 기준).
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_content_type_rss_xml
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function board_feed_is_served_as_well_formed_rss(): void
    {
        $post = $this->makePost($this->publicBoard, '[피드] 공개 글');

        $response = $this->get($this->boardFeedUrl($this->publicBoard->slug));
        $response->assertStatus(200);

        $this->assertSame(
            'application/rss+xml; charset=utf-8',
            $response->headers->get('Content-Type'),
            '표준 리더가 기대하는 유형이어야 한다.',
        );
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertNull($response->headers->get('Content-Encoding'), '피드는 압축 대상에서 명시 제외된다.');
        $this->assertEmpty($response->headers->getCookies(), '공유 캐시가 저장을 거부하지 않도록 Set-Cookie 가 없어야 한다.');
        // Symfony 가 Cache-Control 지시자를 알파벳 순으로 다시 쓴다(`max-age=600, public`) —
        // 문자열 순서가 아니라 지시자의 존재로 잰다.
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=', $cacheControl);

        $body = $response->getContent();
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $body);

        $xml = simplexml_load_string($body);
        $this->assertNotFalse($xml, 'XML 이 well-formed 여야 한다 — 파싱 실패는 리더가 피드를 버린다는 뜻이다.');
        $this->assertSame('2.0', (string) $xml['version'], 'RSS 2.0 이어야 한다.');
        $this->assertNotEmpty((string) $xml->channel->title, 'channel/title 은 규격 필수 요소다.');
        $this->assertNotEmpty((string) $xml->channel->link);
        $this->assertNotEmpty((string) $xml->channel->description);
        $this->assertSame('[피드] 공개 글', (string) $xml->channel->item[0]->title);
        $this->assertSame("board-{$this->publicBoard->slug}-post-{$post->id}", (string) $xml->channel->item[0]->guid);
        $this->assertMatchesRegularExpression(
            '/^[A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} GMT$/',
            (string) $xml->channel->item[0]->pubDate,
            'pubDate 는 RSS 규격(RFC 822)이어야 한다 — ISO 8601 이면 리더가 순서를 잡지 못한다.',
        );
    }

    /**
     * 설정이 꺼진 게시판·없는 슬러그·비회원이 읽을 수 없는 게시판은 모두 404 다.
     *
     * @scenario feed=board, use_rss=off
     *
     * @effects rss_404_when_disabled, rss_404_when_not_guest_readable
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function board_feed_is_not_found_for_disabled_missing_or_private_boards(): void
    {
        $this->makePost($this->feedOffBoard, '[피드꺼짐] 글');
        $this->makePost($this->memberOnlyBoard, '[회원전용] 글');

        $this->get($this->boardFeedUrl($this->feedOffBoard->slug))
            ->assertStatus(404);
        $this->get($this->boardFeedUrl('no-such-board'))
            ->assertStatus(404);
        $this->get($this->boardFeedUrl($this->memberOnlyBoard->slug))
            ->assertStatus(404);
    }

    /**
     * 비밀글·블라인드·삭제 글은 피드에 0건이고 공개 글은 실린다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_excludes_secret_and_blinded
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function board_feed_excludes_secret_blinded_and_deleted_posts(): void
    {
        $this->makePost($this->publicBoard, '[피드] 공개 글');
        $this->makePost($this->publicBoard, '[피드] 비밀 글', ['is_secret' => true]);
        $this->makePost($this->publicBoard, '[피드] 블라인드 글', ['status' => PostStatus::Blinded->value]);
        $this->makePost($this->publicBoard, '[피드] 삭제 글', [], deleted: true);

        $body = $this->get($this->boardFeedUrl($this->publicBoard->slug))->assertStatus(200)->getContent();

        $this->assertStringContainsString('[피드] 공개 글', $body, '공개 글은 실려야 한다(대조군).');
        $this->assertStringNotContainsString('[피드] 비밀 글', $body, '비밀글이 피드에 실리면 안 된다.');
        $this->assertStringNotContainsString('[피드] 블라인드 글', $body, '블라인드 글이 피드에 실리면 안 된다.');
        $this->assertStringNotContainsString('[피드] 삭제 글', $body, '삭제 글이 피드에 실리면 안 된다.');
    }

    /**
     * 로그인해도 비회원과 **같은 본문**이다 (비회원 관점 고정).
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_body_is_guest_fixed
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function feed_body_is_identical_for_logged_in_viewers(): void
    {
        $this->makePost($this->publicBoard, '[피드] 공개 글');
        $this->makePost($this->publicBoard, '[피드] 비밀 글', ['is_secret' => true]);

        $guest = $this->get($this->boardFeedUrl($this->publicBoard->slug))->assertStatus(200);
        $admin = $this->actingAs($this->createAdminUser())
            ->get($this->boardFeedUrl($this->publicBoard->slug))->assertStatus(200);

        $this->assertSame($guest->getContent(), $admin->getContent(), '로그인 여부가 피드 본문을 바꾸면 안 된다.');
        $this->assertSame($guest->headers->get('ETag'), $admin->headers->get('ETag'), 'ETag 도 같아야 한다.');
        $this->assertStringNotContainsString('[피드] 비밀 글', (string) $admin->getContent(), '관리자가 열어도 비밀글은 실리지 않는다.');
    }

    /**
     * `rss_item_count` 가 항목 수를 제한한다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_item_count_limits_entries
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function item_count_setting_limits_the_entries(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->makePost($this->publicBoard, "[피드] 글 {$i}");
        }

        $this->publicBoard->forceFill(['rss_item_count' => 3])->save();

        $xml = simplexml_load_string(
            $this->get($this->boardFeedUrl($this->publicBoard->slug))->assertStatus(200)->getContent()
        );

        $this->assertCount(3, $xml->channel->item, '항목 수 설정이 그대로 반영되어야 한다.');
    }

    /**
     * `rss_include_content` 가 꺼지면 `<description>` 이 **생략**되고, 켜지면 정화된 본문이 실린다.
     *
     * 빈 요소를 두지 않는 이유 — 리더가 「본문이 빈 글」로 보여 제목만 있는 피드와 구별되지 않는다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_include_content_toggles_description
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function include_content_setting_toggles_the_description(): void
    {
        $this->makePost($this->publicBoard, '[피드] 본문 있는 글');

        $this->publicBoard->forceFill(['rss_include_content' => false])->save();
        $off = simplexml_load_string($this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent());
        $this->assertCount(0, $off->channel->item[0]->description, '꺼지면 description 요소가 없어야 한다.');

        $this->publicBoard->forceFill(['rss_include_content' => true])->save();
        $on = simplexml_load_string($this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent());
        $this->assertStringContainsString('본문', (string) $on->channel->item[0]->description, '켜지면 본문이 실려야 한다.');
    }

    /**
     * 특수문자·이모지가 이스케이프되고 파서가 원문 그대로 복원한다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_escapes_special_characters
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function special_characters_are_escaped_and_round_trip(): void
    {
        $title = '[피드] 특수문자 <b>&"\' 🎉 한글';
        $this->makePost($this->publicBoard, $title);

        $body = $this->get($this->boardFeedUrl($this->publicBoard->slug))->assertStatus(200)->getContent();

        $this->assertStringContainsString('&lt;b&gt;', $body, '`<` 가 이스케이프되어야 한다.');
        $this->assertStringContainsString('&amp;', $body, '`&` 가 이스케이프되어야 한다.');

        $xml = simplexml_load_string($body);
        $this->assertNotFalse($xml, '특수문자가 섞여도 파싱되어야 한다.');
        $this->assertSame($title, (string) $xml->channel->item[0]->title, '파서가 원문 그대로 복원해야 한다.');
    }

    /**
     * `If-None-Match` 왕복이 304 로 끝나고 캐시 헤더가 함께 실린다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_etag_304
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function conditional_request_with_etag_returns_304(): void
    {
        $this->makePost($this->publicBoard, '[피드] 공개 글');

        $first = $this->get($this->boardFeedUrl($this->publicBoard->slug))->assertStatus(200);
        $etag = $first->headers->get('ETag');

        $this->assertNotNull($etag, 'ETag 가 실려야 한다 — 파일이 없으므로 컨트롤러가 만든다.');

        $second = $this->withHeaders(['If-None-Match' => $etag])
            ->get($this->boardFeedUrl($this->publicBoard->slug));

        $second->assertStatus(304);
        $this->assertSame('', $second->getContent(), '304 본문은 0바이트여야 한다.');
        $this->assertSame($etag, $second->headers->get('ETag'), '304 에도 같은 ETag 가 실려야 한다.');
        $notModifiedCacheControl = (string) $second->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $notModifiedCacheControl, '304 에도 캐시 헤더가 실려야 리더가 다음 주기를 잡는다.');
        $this->assertStringContainsString('max-age=', $notModifiedCacheControl, '304 에도 캐시 수명이 실려야 한다.');
    }

    /**
     * `If-Modified-Since` 왕복도 304 로 끝난다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_etag_304
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function conditional_request_with_modified_since_returns_304(): void
    {
        $this->makePost($this->publicBoard, '[피드] 공개 글');

        $first = $this->get($this->boardFeedUrl($this->publicBoard->slug))->assertStatus(200);
        $lastModified = $first->headers->get('Last-Modified');

        $this->assertNotNull($lastModified, 'Last-Modified 가 실려야 한다.');

        $this->withHeaders(['If-Modified-Since' => $lastModified])
            ->get($this->boardFeedUrl($this->publicBoard->slug))
            ->assertStatus(304);
    }

    /**
     * 통합 피드는 RSS 를 켠·비회원이 읽을 수 있는 게시판만 합친다.
     *
     * @scenario feed=all, use_rss=on
     *
     * @effects rss_combined_merges_enabled_public_boards
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function combined_feed_merges_only_enabled_and_public_boards(): void
    {
        $this->makePost($this->publicBoard, '[통합] 켜진 공개 게시판 글');
        $this->makePost($this->feedOffBoard, '[통합] 꺼진 게시판 글');
        $this->makePost($this->memberOnlyBoard, '[통합] 회원전용 게시판 글');

        $body = $this->get(self::COMBINED_URL)->assertStatus(200)->getContent();

        $this->assertStringContainsString('[통합] 켜진 공개 게시판 글', $body, '켠 공개 게시판 글은 실려야 한다(대조군).');
        $this->assertStringNotContainsString('[통합] 꺼진 게시판 글', $body, 'RSS 를 끈 게시판 글은 실리면 안 된다.');
        $this->assertStringNotContainsString('[통합] 회원전용 게시판 글', $body, '비회원이 읽을 수 없는 게시판 글은 실리면 안 된다.');
    }

    /**
     * 통합 피드의 항목 상한(모듈 설정)이 적용된다.
     *
     * @scenario feed=all, use_rss=on
     *
     * @effects rss_combined_item_limit
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function combined_feed_applies_its_own_item_limit(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->makePost($this->publicBoard, "[통합] 글 {$i}");
        }

        $this->updateBoardModuleSetting('rss_feed_limit_total', 2);

        $xml = simplexml_load_string($this->get(self::COMBINED_URL)->assertStatus(200)->getContent());

        $this->assertCount(2, $xml->channel->item, '통합 피드는 게시판 수에 비례해 커지므로 별도 상한을 둔다.');
    }

    /**
     * RSS 를 켠 게시판이 하나도 없으면 통합 피드는 404 다.
     *
     * @scenario feed=all, use_rss=off
     *
     * @effects rss_404_when_disabled
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function combined_feed_is_not_found_when_no_board_enabled_it(): void
    {
        Board::query()->update(['use_rss' => false]);

        $this->get(self::COMBINED_URL)->assertStatus(404);
    }

    /**
     * 모듈 환경설정 한 값을 바꿉니다.
     *
     * @param  string  $key  `basic_defaults` 하위 키
     * @param  mixed  $value  값
     * @return void 반환값 없음
     */
    private function updateBoardModuleSetting(string $key, mixed $value): void
    {
        // `g7_module_settings()` 가 읽는 설정 미러를 직접 덮는다 — 저장소 파일을 건드리지 않으므로
        // 시험 간 격리가 깨지지 않는다(같은 모듈의 다른 설정 시험과 같은 방식).
        config(["g7_settings.modules.sirsoft-board.basic_defaults.{$key}" => $value]);
    }
    /**
     * 본문 길이 상한이 본문을 자르고 말줄임표를 붙인다. 0 이면 전문을 싣는다.
     *
     * 상한이 없으면 긴 글 30건이 그대로 실려 응답이 수 MB 가 되고, 리더가 쓰지 않을 본문까지
     * 매번 내려받는다. 자를 때는 태그를 걷어내고 평문으로 센다 — 글자 수로 HTML 을 자르면
     * 열린 태그가 끊겨 리더가 뒤 문단을 그 태그 안으로 삼킨다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_content_length_truncates_with_ellipsis
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function content_length_truncates_the_body_and_appends_an_ellipsis(): void
    {
        $body = str_repeat('가나다라마', 40); // 200자
        $this->makePost($this->publicBoard, '[피드] 긴 본문 글', ['content' => $body]);

        $this->publicBoard->forceFill(['rss_include_content' => true, 'rss_content_length' => 30])->save();
        $cut = (string) simplexml_load_string($this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent())
            ->channel->item[0]->description;

        $this->assertSame(31, mb_strlen($cut, 'UTF-8'), '상한 30자 + 말줄임표 1자여야 한다.');
        $this->assertStringEndsWith('…', $cut, '자른 뒤에는 말줄임표가 붙어야 한다.');
        $this->assertSame(mb_substr($body, 0, 30, 'UTF-8'), mb_substr($cut, 0, 30, 'UTF-8'));

        // 0 = 제한 없음 — 전문이 그대로 실린다
        $this->publicBoard->forceFill(['rss_content_length' => 0])->save();
        $full = (string) simplexml_load_string($this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent())
            ->channel->item[0]->description;

        $this->assertStringNotContainsString('…', $full, '제한 없음이면 말줄임표가 없어야 한다.');
        $this->assertSame(200, mb_strlen($full, 'UTF-8'));
    }

    /**
     * HTML 본문은 태그를 걷어낸 평문으로 세고, 상한 안쪽에 태그가 남지 않는다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_content_length_truncates_with_ellipsis
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function html_body_is_counted_as_plain_text_when_truncated(): void
    {
        $this->makePost($this->publicBoard, '[피드] HTML 본문 글', [
            'content' => '<p>'.str_repeat('가', 50).'</p><p>'.str_repeat('나', 50).'</p>',
            'content_mode' => 'html',
        ]);

        $this->publicBoard->forceFill(['rss_include_content' => true, 'rss_content_length' => 20])->save();
        $cut = (string) simplexml_load_string($this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent())
            ->channel->item[0]->description;

        $this->assertStringNotContainsString('<p>', $cut, '자른 본문에 열린 태그가 남으면 리더가 뒤 문단을 삼킨다.');
        $this->assertSame(str_repeat('가', 20).'…', $cut);
    }

    /**
     * 본문 안 뿌리 상대 주소는 절대 주소로 바뀐다.
     *
     * 리더는 피드를 자기 화면에서 열기 때문에 `/storage/...` 같은 뿌리 상대 주소로는 이미지가
     * 깨진다. 이 축은 지금까지 한 번도 검증된 적이 없었고, 실제로 정규식의 `\\b` 가 일괄 치환에서
     * 한 겹 풀려 **0x08 제어문자**가 되는 바람에 치환이 전혀 일어나지 않고 있었다
     * (2026-12-01 audit `raw-control-byte-in-source` 로 발견).
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_body_assets_are_absolutized
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function body_assets_are_absolutized(): void
    {
        $this->makePost($this->publicBoard, '[피드] 이미지 본문', [
            'content' => '<p>보기 <img src="/storage/boards/sample.png" alt=""> 와 <a href="/boards/qna/1">링크</a></p>',
            'content_mode' => 'html',
        ]);
        $this->publicBoard->forceFill(['rss_include_content' => true, 'rss_content_length' => 0])->save();

        $body = (string) simplexml_load_string($this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent())
            ->channel->item[0]->description;

        $this->assertStringNotContainsString('src="/storage', $body, '뿌리 상대 주소가 남으면 리더에서 이미지가 깨진다.');
        $this->assertStringContainsString(SiteUrl::absolute('/storage/boards/sample.png'), $body);
        $this->assertStringContainsString(SiteUrl::absolute('/boards/qna/1'), $body);
    }

    /**
     * CDATA 안 본문은 HTML 이스케이프하지 않는다 — 따옴표가 글자로 보이면 안 된다.
     *
     * CDATA 구역 안에서는 파서가 엔티티를 풀지 않는다. 그래서 `e()` 로 한 번 더 escape 하면
     * 리더 화면에 `&quot;`·`&amp;` 가 **그대로 글자로** 나온다. 라이브 피드에서 발견했다
     * (2026-12-01 실측: `오류 메시지: &quot;결제 처리…`).
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_body_is_not_double_escaped_inside_cdata
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function body_is_not_double_escaped_inside_cdata(): void
    {
        // 평문 본문만 본다 — HTML 본문은 CDATA 안에서 리더가 HTML 로 읽으므로 엔티티가 정상이다.
        $body = '오류 메시지: "결제 처리" 중 & 기호도 있다';
        $this->makePost($this->publicBoard, '[피드] 따옴표 본문', ['content' => $body, 'content_mode' => 'text']);
        $this->publicBoard->forceFill(['rss_include_content' => true, 'rss_content_length' => 0])->save();

        $xml = $this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent();

        $this->assertStringNotContainsString('&quot;', $xml, 'CDATA 안에서 따옴표를 또 escape 하면 리더에 &quot; 가 글자로 보인다.');
        $this->assertStringNotContainsString('&amp;', $xml, 'CDATA 안에서 & 를 또 escape 하면 리더에 &amp; 가 글자로 보인다.');

        $read = (string) simplexml_load_string($xml)->channel->item[0]->description;
        $this->assertStringContainsString('"결제 처리"', $read, '리더가 읽는 본문에 따옴표가 원문대로 있어야 한다.');
        $this->assertStringContainsString('& 기호', $read);

        // 다른 글(HTML 본문)이 섞여도 평문 글의 본문만 보도록 제목으로 찾는다.

        // 잘린 본문도 같은 계약이다.
        $this->publicBoard->forceFill(['rss_content_length' => 12])->save();
        $cutXml = $this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent();
        $this->assertStringNotContainsString('&quot;', $cutXml, '자른 본문도 CDATA 안에서는 escape 하지 않는다.');
    }

    /**
     * 채널에 생성기 표기가 있다 — 리더·검증기가 피드를 만든 소프트웨어를 식별한다.
     *
     * @scenario feed=board, use_rss=on
     *
     * @effects rss_channel_declares_generator
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function channel_declares_the_generator(): void
    {
        $this->makePost($this->publicBoard, '[피드] 생성기 확인 글');

        $xml = simplexml_load_string($this->get($this->boardFeedUrl($this->publicBoard->slug))->getContent());

        $this->assertStringContainsString('Gnuboard7', (string) $xml->channel->generator);
    }
}
