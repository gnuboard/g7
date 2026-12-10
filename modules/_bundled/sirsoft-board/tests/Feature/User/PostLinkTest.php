<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsSecretThread.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Rules\SafeBoardLinkUrl;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsSecretThread;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 게시글 링크 저장·수정·응답 테스트
 *
 * 검증 목적:
 * - 저장: 순서대로 행이 생기고, 빈 칸은 버리고, 스킴 없는 주소에 https:// 가 붙는다(S4)
 * - 수정 동기화(S16): 같은 id 는 갱신(주소가 바뀌면 클릭 수 0), 본문에 없는 기존 행은 삭제, id 없는 항목은 새 행,
 *   남의 글 링크 id 는 새 행으로(가로채기 없음)
 * - 개수 상한(S15): 게시판 개수, 수정은 max(게시판 개수, 저장 개수)
 * - 주소 규칙: javascript:·/\·공백·2049자·ftp 거부, 2048자 통과
 * - 권한 없음 무시(S3): posts.write-link 없는 회원이 보내면 2xx 이고 저장 링크는 그대로
 * - use_link 꺼짐: 보낸 링크는 무시, 응답 links: [], 다시 켜면 저장 링크가 보인다(S14)
 * - 게이트(S18): 잠긴 비밀글·블라인드·삭제 글은 응답 links: [], 스레드 경로의 비밀 답글은 경로로 열리는 사람만 링크를 받는다
 * - 수정 폼 데이터(form-data)·관리자 경로(저장·폼·상세)
 */
class PostLinkTest extends BoardTestCase
{
    use BuildsSecretThread;

    /** 링크 입력 권한이 있는 일반 회원 */
    private User $member;

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-link';
    }

    /**
     * 링크를 켠(2개) 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '링크 게시판', 'en' => 'Link Board'],
            'is_active' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => [],
            'use_link' => true,
            'link_count' => 2,
        ];
    }

    /**
     * 회원 역할에 글·링크 권한을 주고 기본 회원을 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->grantUserRolePermissions(['posts.read', 'posts.write', 'posts.write-link', 'attachments.upload']);
        $this->member = $this->createUser();
    }

    // =========================================================================
    // 저장·수정 동기화
    // =========================================================================

    /**
     * 글 저장 본문의 링크가 순서대로 저장되고, 빈 칸은 버리고, 스킴 없는 주소에 https:// 가 붙는다.
     *
     * @scenario case=store_saves_links_in_order_with_https_prefix
     *
     * @effects link_rows_saved_in_order, missing_scheme_prefixed_https, blank_link_row_dropped
     *
     * @return void 반환값 없음
     */
    public function test_store_saves_links_in_order_with_https_prefix(): void
    {
        $response = $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload([
                'links' => [
                    ['url' => '  example.com/a  ', 'title' => '  첫 링크  '],
                    ['url' => '   ', 'title' => '빈 칸'],
                    ['url' => 'http://b.example/x', 'title' => ''],
                ],
            ]))
            ->assertStatus(201);

        $rows = $this->linkRows((int) $response->json('data.id'));
        $this->assertCount(2, $rows, '빈 주소 칸은 저장하지 않는다');
        $this->assertSame(['https://example.com/a', 'http://b.example/x'], array_column($rows, 'url'));
        $this->assertSame(['첫 링크', null], array_column($rows, 'title'));
        $this->assertSame([0, 1], array_map('intval', array_column($rows, 'sort_order')));
        $this->assertSame([0, 0], array_map('intval', array_column($rows, 'click_count')));
    }

    /**
     * 수정 동기화 — 같은 id 는 갱신(순서만 바뀌면 클릭 수 유지), 빠진 행은 삭제, id 없는 항목은 새 행.
     *
     * @scenario case=update_syncs_links_by_id
     *
     * @effects same_id_updated_keeps_click_count, missing_link_row_deleted, new_link_row_created
     *
     * @return void 반환값 없음
     */
    public function test_update_syncs_links_by_id(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $first = $this->insertLink($postId, 'https://a.example', '가', 5, 0);
        $second = $this->insertLink($postId, 'https://b.example', '나', 7, 1);

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload([
                'links' => [
                    ['id' => $second, 'url' => 'https://b.example', 'title' => '나 고침'],
                    ['url' => 'c.example'],
                ],
            ]))
            ->assertOk();

        $rows = $this->linkRows($postId);
        $this->assertCount(2, $rows);
        $this->assertSame($second, (int) $rows[0]['id'], '같은 id 는 같은 행으로 갱신한다');
        $this->assertSame('나 고침', $rows[0]['title']);
        $this->assertSame(7, (int) $rows[0]['click_count'], '주소가 그대로면 클릭 수를 지킨다');
        $this->assertSame(0, (int) $rows[0]['sort_order']);
        $this->assertSame('https://c.example', $rows[1]['url']);
        $this->assertSame(0, (int) $rows[1]['click_count']);
        $this->assertDatabaseMissing('board_post_links', ['id' => $first]);
    }

    /**
     * 같은 id 라도 주소가 바뀌면 다른 링크다 — 클릭 수를 0 으로 되돌린다.
     *
     * @scenario case=update_with_changed_url_resets_click_count
     *
     * @effects changed_url_resets_click_count
     *
     * @return void 반환값 없음
     */
    public function test_update_with_changed_url_resets_click_count(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $linkId = $this->insertLink($postId, 'https://a.example', null, 9, 0);

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload(['links' => [['id' => $linkId, 'url' => 'https://changed.example']]]))
            ->assertOk();

        $row = DB::table('board_post_links')->where('id', $linkId)->first();
        $this->assertSame('https://changed.example', $row->url);
        $this->assertSame(0, (int) $row->click_count);
    }

    /**
     * 남의 글 링크 id 를 실어 보내도 그 행을 가로채지 않고 내 글에 새 행을 만든다.
     *
     * @scenario case=update_with_foreign_link_id_creates_new_row
     *
     * @effects foreign_link_id_creates_new_row
     *
     * @return void 반환값 없음
     */
    public function test_update_with_foreign_link_id_creates_new_row(): void
    {
        $otherPostId = $this->createTestPost(['title' => '남의 글']);
        $foreignId = $this->insertLink($otherPostId, 'https://foreign.example', '남의 링크', 3, 0);
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload(['links' => [['id' => $foreignId, 'url' => 'https://mine.example']]]))
            ->assertOk();

        $foreign = DB::table('board_post_links')->where('id', $foreignId)->first();
        $this->assertSame($otherPostId, (int) $foreign->post_id, '남의 글 링크가 옮겨지면 안 된다');
        $this->assertSame('https://foreign.example', $foreign->url);
        $this->assertSame(3, (int) $foreign->click_count);

        $mine = $this->linkRows($postId);
        $this->assertCount(1, $mine);
        $this->assertNotSame($foreignId, (int) $mine[0]['id']);
        $this->assertSame('https://mine.example', $mine[0]['url']);
    }

    // =========================================================================
    // 개수 상한 (S15)
    // =========================================================================

    /**
     * 게시판 링크 개수(2)를 넘으면 422 다.
     *
     * @scenario case=store_rejects_links_over_board_count
     *
     * @effects link_count_over_board_limit_rejected
     *
     * @return void 반환값 없음
     */
    public function test_store_rejects_links_over_board_count(): void
    {
        $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload([
                'title' => '링크 초과 글',
                'links' => [['url' => 'https://a.example'], ['url' => 'https://b.example'], ['url' => 'https://c.example']],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['links']);

        $this->assertDatabaseMissing('board_posts', ['board_id' => $this->board->id, 'title' => '링크 초과 글']);
    }

    /**
     * 게시판 개수를 줄인 뒤에도 기존 글은 저장된 개수까지 고칠 수 있고, 그보다 많으면 422 다.
     *
     * @scenario case=update_allows_saved_count_after_board_count_reduced
     *
     * @effects update_allows_saved_link_count_after_board_limit_reduced, link_count_over_board_limit_rejected
     *
     * @return void 반환값 없음
     */
    public function test_update_allows_saved_count_after_board_count_reduced(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $ids = [];
        foreach (['a', 'b', 'c'] as $i => $host) {
            $ids[] = $this->insertLink($postId, "https://{$host}.example", null, 0, $i);
        }

        $three = array_map(fn ($id, $i) => ['id' => $id, 'url' => 'https://'.['a', 'b', 'c'][$i].'.example'], $ids, array_keys($ids));

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload(['links' => $three]))
            ->assertOk();

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload(['links' => [...$three, ['url' => 'https://d.example']]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['links']);

        $this->assertCount(3, $this->linkRows($postId));
    }

    // =========================================================================
    // 주소 규칙 (S4)
    // =========================================================================

    /**
     * 위험·잘못된 주소를 거부합니다.
     *
     * @return array<string, array{0: string}> 거부할 주소
     */
    public static function rejectedUrlProvider(): array
    {
        return [
            'javascript 스킴' => ['javascript:alert(1)'],
            '역슬래시 경로' => ['/\\evil.com'],
            '가운데 공백' => ['https://exa mple.com'],
            '2049자' => ['https://example.com/'.str_repeat('a', 2049 - 20)],
            'ftp 스킴' => ['ftp://files.example.com/a'],
            'data 스킴' => ['data:text/html,<script>alert(1)</script>'],
        ];
    }

    /**
     * 위험·잘못된 주소는 422 이고 행이 생기지 않는다.
     *
     * @scenario case=store_rejects_unsafe_url
     *
     * @effects unsafe_link_url_rejected
     *
     * @param  string  $url  보낼 주소
     * @return void 반환값 없음
     */
    #[DataProvider('rejectedUrlProvider')]
    public function test_store_rejects_unsafe_url(string $url): void
    {
        $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload(['title' => '나쁜 링크 글', 'links' => [['url' => $url]]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['links.0.url']);

        $this->assertDatabaseMissing('board_posts', ['board_id' => $this->board->id, 'title' => '나쁜 링크 글']);
    }

    /**
     * 빈 칸 뒤의 잘못된 주소는 그 칸 번호로 오류가 난다 — 빈 칸을 걸러 낸 뒤 번호를 다시 매기면 오류가 화면의 빈 칸 아래에 뜬다.
     *
     * @scenario case=store_rejects_unsafe_url
     *
     * @effects unsafe_link_error_keeps_slot_index
     *
     * @return void 반환값 없음
     */
    public function test_invalid_url_after_blank_slot_reports_original_slot(): void
    {
        $response = $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload(['title' => '빈 칸 뒤 나쁜 링크', 'links' => [
                ['url' => ''],
                ['url' => 'javascript:alert(1)'],
            ]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['links.1.url']);

        $this->assertArrayNotHasKey('links.0.url', $response->json('errors'));
    }

    /**
     * 한글 주소(국제화 도메인·경로·쿼리)와 `host:port` 모양은 받는다 — 거부하면 「http 나 https 로 시작하는」 엉뚱한 안내가 뜬다.
     *
     * @scenario case=store_saves_links_in_order_with_https_prefix
     *
     * @effects non_ascii_and_host_port_links_accepted
     *
     * @return void 반환값 없음
     */
    public function test_non_ascii_and_host_port_links_are_accepted(): void
    {
        $response = $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload(['links' => [
                ['url' => 'https://ko.wikipedia.org/wiki/서울?q=한글'],
                ['url' => 'example.com:8080/x'],
            ]]))
            ->assertStatus(201);

        $this->assertSame(
            ['https://ko.wikipedia.org/wiki/서울?q=한글', 'https://example.com:8080/x'],
            array_column($this->linkRows((int) $response->json('data.id')), 'url')
        );

        $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload(['links' => [['url' => 'https://한국.kr/']]]))
            ->assertStatus(201);
    }

    /**
     * 정확히 2048자인 주소는 받는다(상한 경계).
     *
     * @scenario case=store_accepts_2048_char_url
     *
     * @effects link_rows_saved_in_order
     *
     * @return void 반환값 없음
     */
    public function test_store_accepts_2048_char_url(): void
    {
        $url = 'https://example.com/'.str_repeat('a', 2048 - 20);
        $this->assertSame(2048, strlen($url));

        $response = $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload(['links' => [['url' => $url]]]))
            ->assertStatus(201);

        $this->assertSame([$url], array_column($this->linkRows((int) $response->json('data.id')), 'url'));
    }

    // =========================================================================
    // 권한 없음·꺼짐 무시 (S3·S14)
    // =========================================================================

    /**
     * 링크 입력 권한이 없는 작성자가 링크를 보내면 무시한다 — 2xx 이고 저장 링크(운영자가 넣은 것)는 그대로.
     *
     * @scenario case=member_without_write_link_permission_is_ignored
     *
     * @effects links_ignored_without_write_link_permission, saved_links_preserved
     *
     * @return void 반환값 없음
     */
    public function test_member_without_write_link_permission_is_ignored(): void
    {
        $this->revokeUserRolePermission('posts.write-link');

        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $savedId = $this->insertLink($postId, 'https://operator.example', '운영자 링크', 4, 0);

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload(['title' => '작성자가 고친 제목', 'links' => [['url' => 'https://spam.example']]]))
            ->assertOk();

        $rows = $this->linkRows($postId);
        $this->assertCount(1, $rows);
        $this->assertSame($savedId, (int) $rows[0]['id']);
        $this->assertSame('https://operator.example', $rows[0]['url']);
        $this->assertSame(4, (int) $rows[0]['click_count']);
        $this->assertSame('작성자가 고친 제목', DB::table('board_posts')->where('id', $postId)->value('title'));

        $created = $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload(['links' => [['url' => 'https://spam.example']]]))
            ->assertStatus(201);
        $this->assertSame([], $this->linkRows((int) $created->json('data.id')));
    }

    /**
     * 링크 입력 권한이 없으면 링크 내용을 검증하지 않고 버린다 — 잘못된 주소·개수 초과를 실어도 422 가 아니다(S3).
     *
     * @scenario case=member_without_write_link_permission_is_ignored
     *
     * @effects invalid_links_ignored_without_write_link_permission, saved_links_preserved
     *
     * @return void 반환값 없음
     */
    public function test_member_without_write_link_permission_invalid_links_are_ignored(): void
    {
        $this->revokeUserRolePermission('posts.write-link');

        $invalid = array_fill(0, 6, ['url' => 'javascript:alert(1)']);

        $created = $this->actingAs($this->member)
            ->postJson($this->postsUrl(), $this->payload(['title' => '권한 없는 잘못된 링크', 'links' => $invalid]))
            ->assertStatus(201);
        $this->assertSame([], $this->linkRows((int) $created->json('data.id')));

        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $savedId = $this->insertLink($postId, 'https://operator.example', '운영자 링크', 2, 0);

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload(['title' => '고친 제목', 'links' => $invalid]))
            ->assertOk();

        $rows = $this->linkRows($postId);
        $this->assertCount(1, $rows);
        $this->assertSame($savedId, (int) $rows[0]['id']);
        $this->assertSame('https://operator.example', $rows[0]['url']);
    }

    /**
     * 잘못된 UTF-8 바이트가 섞여 판정이 실패한 주소도 거부한다 — 깨진 바이트 하나로 역슬래시 검사가 꺼지지 않게.
     * JSON 요청은 디코딩에서 떨어지므로 폼 요청으로만 실리는 값이라 규칙을 직접 잰다.
     *
     * @scenario case=store_rejects_unsafe_url
     *
     * @effects unsafe_link_url_rejected
     *
     * @return void 반환값 없음
     */
    public function test_invalid_utf8_backslash_url_is_rejected(): void
    {
        $this->assertFalse(SafeBoardLinkUrl::isSafe('https://example.com/x'.chr(92).'y'.chr(255)));
        $this->assertFalse(SafeBoardLinkUrl::isSafe('https://example.com/a'.chr(255)));
        $this->assertTrue(SafeBoardLinkUrl::isSafe('https://ko.wikipedia.org/wiki/서울'));
    }

    /**
     * 비회원은 기본으로 링크 입력 권한이 없다 — 보낸 링크는 버려진다.
     *
     * @scenario case=guest_links_are_ignored_by_default
     *
     * @effects links_ignored_without_write_link_permission
     *
     * @return void 반환값 없음
     */
    public function test_guest_links_are_ignored_by_default(): void
    {
        $response = $this->postJson($this->postsUrl(), $this->payload([
            'author_name' => '손님',
            'password' => 'guest1234',
            'links' => [['url' => 'https://guest-spam.example']],
        ]))->assertStatus(201);

        $this->assertSame([], $this->linkRows((int) $response->json('data.id')));
    }

    /**
     * 링크 사용이 꺼진 게시판은 보낸 링크를 무시하고 응답에 links: [] 를 싣는다. 다시 켜면 저장 링크가 그대로 보인다.
     *
     * @scenario case=use_link_off_ignores_input_and_hides_response
     *
     * @effects links_ignored_when_use_link_off, response_links_empty_when_use_link_off, saved_links_preserved
     *
     * @return void 반환값 없음
     */
    public function test_use_link_off_ignores_input_and_hides_response(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $savedId = $this->insertLink($postId, 'https://kept.example', '남는 링크', 2, 0);
        $this->updateBoardSettings(['use_link' => false]);

        $this->actingAs($this->member)
            ->putJson($this->postsUrl($postId), $this->payload(['links' => [['url' => 'https://new.example']]]))
            ->assertOk();

        $this->assertSame([$savedId], array_map('intval', array_column($this->linkRows($postId), 'id')));

        $this->actingAs($this->member)->getJson($this->postsUrl($postId))
            ->assertOk()
            ->assertJsonPath('data.links', []);

        $this->updateBoardSettings(['use_link' => true]);

        $this->actingAs($this->member)->getJson($this->postsUrl($postId))
            ->assertOk()
            ->assertJsonPath('data.links.0.id', $savedId)
            ->assertJsonPath('data.links.0.display_text', '남는 링크')
            ->assertJsonPath('data.links.0.click_count', 2);
    }

    // =========================================================================
    // 응답·게이트 (S18)
    // =========================================================================

    /**
     * 글 보기 응답은 표시 이름이 비면 주소를 display_text 로 싣는다.
     *
     * @scenario case=show_response_carries_links_with_display_text
     *
     * @effects response_links_carry_display_text
     *
     * @return void 반환값 없음
     */
    public function test_show_response_carries_links_with_display_text(): void
    {
        $postId = $this->createTestPost();
        $named = $this->insertLink($postId, 'https://named.example', '이름 있음', 1, 0);
        $bare = $this->insertLink($postId, 'https://bare.example', null, 0, 1);

        $this->getJson($this->postsUrl($postId))
            ->assertOk()
            ->assertJsonCount(2, 'data.links')
            ->assertJsonPath('data.links.0.id', $named)
            ->assertJsonPath('data.links.0.display_text', '이름 있음')
            ->assertJsonPath('data.links.1.id', $bare)
            ->assertJsonPath('data.links.1.title', null)
            ->assertJsonPath('data.links.1.display_text', 'https://bare.example');
    }

    /**
     * 잠긴 비밀글은 본문처럼 링크도 비운다. 작성자 본인은 받는다.
     *
     * @scenario case=locked_secret_post_returns_empty_links
     *
     * @effects response_links_empty_behind_content_gate
     *
     * @return void 반환값 없음
     */
    public function test_locked_secret_post_returns_empty_links(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'is_secret' => true]);
        $this->insertLink($postId, 'https://secret.example', '비밀 링크', 0, 0);

        $locked = $this->getJson($this->postsUrl($postId))->assertOk();
        $locked->assertJsonPath('data.content', null)->assertJsonPath('data.links', []);
        $this->assertStringNotContainsString('secret.example', $locked->getContent());

        $this->actingAs($this->member)->getJson($this->postsUrl($postId))
            ->assertOk()
            ->assertJsonPath('data.links.0.url', 'https://secret.example');
    }

    /**
     * 스레드 경로의 비밀 답글: 경로 규칙으로 본문이 열리는 사람(원글 작성자)만 링크를 받고,
     * 형제 가지 작성자·다른 회원·비회원은 본문과 함께 링크도 빈 배열이다.
     *
     * 스레드 A(회원 a) ─┬─ B(회원 b, 비밀 답글, 링크 1개) / └─ C(회원 c). 원글 상세의 답글 묶음(replies)에도 B 의 주소가 실리지 않는다.
     *
     * @scenario case=secret_thread_reply_links_follow_thread_path
     *
     * @effects response_links_empty_behind_content_gate, thread_path_reader_receives_secret_reply_links
     *
     * @return void 반환값 없음
     */
    public function test_secret_thread_reply_links_follow_thread_path(): void
    {
        $this->buildSecretThread();
        $this->insertLink($this->thread['B'], 'https://thread-secret.example', '답글 링크', 0, 0);

        // 경로 밖 열람자 — 본문·링크 모두 가려진다
        foreach (['c' => $this->threadUsers['c'], 'outsider' => $this->threadUsers['outsider'], 'guest' => null] as $who => $viewer) {
            if ($viewer !== null) {
                $this->actingAs($viewer);
            } else {
                $this->app['auth']->forgetGuards();
            }

            $response = $this->getJson($this->threadPostUrl('B'))->assertOk();
            $response->assertJsonPath('data.content', null)->assertJsonPath('data.links', []);
            $this->assertStringNotContainsString('thread-secret.example', $response->getContent(), "{$who} 에게 답글 링크 주소가 새면 안 된다");

            $root = $this->getJson($this->threadPostUrl('A'))->assertOk();
            $this->assertStringNotContainsString('thread-secret.example', $root->getContent(), "{$who} 의 원글 응답(답글 묶음)에 답글 링크가 새면 안 된다");
        }

        // 경로 규칙으로 열리는 원글 작성자 a 와 답글 작성자 b 는 링크를 받는다
        foreach (['a', 'b'] as $who) {
            $this->actingAs($this->threadUsers[$who])
                ->getJson($this->threadPostUrl('B'))
                ->assertOk()
                ->assertJsonPath('data.content', '답변 B 본문')
                ->assertJsonPath('data.links.0.url', 'https://thread-secret.example');
        }
    }

    /**
     * 블라인드 글은 작성자가 아닌 사람에게 링크를 비운다.
     *
     * @scenario case=blinded_post_returns_empty_links
     *
     * @effects response_links_empty_behind_content_gate
     *
     * @return void 반환값 없음
     */
    public function test_blinded_post_returns_empty_links(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'status' => 'blinded']);
        $this->insertLink($postId, 'https://blinded.example', null, 0, 0);

        $response = $this->getJson($this->postsUrl($postId))->assertOk();
        $response->assertJsonPath('data.links', []);
        $this->assertStringNotContainsString('blinded.example', $response->getContent());
    }

    /**
     * 삭제된 글은 게시판 관리자가 아니면 링크를 비운다 (리소스 직렬화 — 목록·답글에 실리는 경로와 같은 판정).
     *
     * @scenario case=deleted_post_resource_returns_empty_links
     *
     * @effects response_links_empty_behind_content_gate
     *
     * @return void 반환값 없음
     */
    public function test_deleted_post_resource_returns_empty_links(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'deleted_at' => now()]);
        $this->insertLink($postId, 'https://deleted.example', null, 0, 0);

        $post = Post::withTrashed()->with(['board', 'links'])->findOrFail($postId);
        $this->actingAs($this->member);

        $array = (new PostResource($post))->toArray(Request::create('/'));

        $this->assertSame([], $array['links'], '삭제 글은 작성자 본인에게도 링크를 싣지 않는다');
    }

    // =========================================================================
    // 폼 데이터·관리자 경로
    // =========================================================================

    /**
     * 수정 폼 데이터는 id 를 실은 링크를 준다 (수정 본문이 id 를 되돌려 보내 클릭 수를 지킨다).
     *
     * @scenario case=form_data_carries_links_with_ids
     *
     * @effects form_data_carries_link_ids
     *
     * @return void 반환값 없음
     */
    public function test_form_data_carries_links_with_ids(): void
    {
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null]);
        $linkId = $this->insertLink($postId, 'https://form.example', '폼 링크', 6, 0);

        $this->actingAs($this->member)
            ->getJson("{$this->postsUrl()}/form-data?post_id={$postId}")
            ->assertOk()
            ->assertJsonPath('data.links', [['id' => $linkId, 'url' => 'https://form.example', 'title' => '폼 링크']]);
    }

    /**
     * 관리자 글쓰기는 링크 입력 권한(사용자 권한)을 따로 보지 않는다 — 게시판 링크가 켜져 있으면 저장되고,
     * 관리자 폼 데이터·상세에 실린다.
     *
     * @scenario case=admin_store_form_data_and_show_carry_links
     *
     * @effects admin_links_saved_without_write_link_permission, form_data_carries_link_ids
     *
     * @return void 반환값 없음
     */
    public function test_admin_store_form_data_and_show_carry_links(): void
    {
        $admin = $this->boardAdminWith(['admin.posts.read', 'admin.posts.write']);

        $response = $this->actingAs($admin)
            ->postJson($this->adminPostsUrl(), $this->payload(['links' => [['url' => 'admin.example/notice', 'title' => '안내']]]))
            ->assertStatus(201);
        $postId = (int) $response->json('data.id');

        $rows = $this->linkRows($postId);
        $this->assertSame(['https://admin.example/notice'], array_column($rows, 'url'));
        $linkId = (int) $rows[0]['id'];

        $this->actingAs($admin)
            ->getJson("{$this->adminPostsUrl()}/form-data?post_id={$postId}")
            ->assertOk()
            ->assertJsonPath('data.links', [['id' => $linkId, 'url' => 'https://admin.example/notice', 'title' => '안내']]);

        $this->actingAs($admin)
            ->getJson("{$this->adminPostsUrl()}/{$postId}")
            ->assertOk()
            ->assertJsonPath('data.links.0.id', $linkId)
            ->assertJsonPath('data.links.0.click_count', 0);
    }

    /**
     * 관리자 경로도 게시판 링크 사용이 꺼졌으면 링크를 무시한다.
     *
     * @scenario case=admin_store_ignores_links_when_use_link_off
     *
     * @effects links_ignored_when_use_link_off
     *
     * @return void 반환값 없음
     */
    public function test_admin_store_ignores_links_when_use_link_off(): void
    {
        $this->updateBoardSettings(['use_link' => false]);
        $admin = $this->boardAdminWith(['admin.posts.read', 'admin.posts.write']);

        $response = $this->actingAs($admin)
            ->postJson($this->adminPostsUrl(), $this->payload(['links' => [['url' => 'https://off.example']]]))
            ->assertStatus(201);

        $this->assertSame([], $this->linkRows((int) $response->json('data.id')));
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 글 저장 본문을 만듭니다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 필드
     * @return array<string, mixed> 요청 본문
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => '링크 시험 글',
            'content' => '링크 시험 본문은 열 글자 이상이어야 합니다.',
        ], $overrides);
    }

    /**
     * 사용자 게시글 API URL 을 만듭니다.
     *
     * @param  int|null  $postId  게시글 ID
     * @return string API 주소
     */
    private function postsUrl(?int $postId = null): string
    {
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";

        return $postId === null ? $base : "{$base}/{$postId}";
    }

    /**
     * 관리자 게시글 API URL 을 만듭니다.
     *
     * @return string API 주소
     */
    private function adminPostsUrl(): string
    {
        return "/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts";
    }

    /**
     * 링크 행을 직접 넣습니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  string  $url  주소
     * @param  string|null  $title  표시 이름
     * @param  int  $clicks  클릭 수
     * @param  int  $order  순서
     * @return int 링크 ID
     */
    private function insertLink(int $postId, string $url, ?string $title, int $clicks, int $order): int
    {
        return (int) DB::table('board_post_links')->insertGetId([
            'board_id' => $this->board->id,
            'post_id' => $postId,
            'sort_order' => $order,
            'url' => $url,
            'title' => $title,
            'click_count' => $clicks,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 글의 링크 행을 순서대로 읽습니다.
     *
     * @param  int  $postId  게시글 ID
     * @return array<int, array<string, mixed>> 링크 행
     */
    private function linkRows(int $postId): array
    {
        return DB::table('board_post_links')
            ->where('post_id', $postId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * 회원 역할에서 이 게시판 권한 하나를 뺍니다.
     *
     * @param  string  $key  권한 키 (예: posts.write-link)
     * @return void 반환값 없음
     */
    private function revokeUserRolePermission(string $key): void
    {
        $permissionId = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.{$key}")->value('id');
        if ($permissionId !== null) {
            Role::where('identifier', 'user')->first()?->permissions()->detach($permissionId);
        }
    }

    /**
     * 이 게시판의 관리자 권한을 가진 관리자를 만듭니다.
     *
     * @param  array<int, string>  $actions  게시판 권한 키 목록 (예: admin.posts.write)
     * @return User 관리자
     */
    private function boardAdminWith(array $actions): User
    {
        $role = Role::create([
            'identifier' => 'post_link_admin_'.uniqid(),
            'name' => ['ko' => '링크 관리자', 'en' => 'Link Admin'],
            'is_active' => true,
        ]);

        foreach ($actions as $action) {
            $identifier = "sirsoft-board.{$this->board->slug}.{$action}";
            $permission = Permission::firstOrCreate(
                ['identifier' => $identifier],
                ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin']
            );
            $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        }

        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();

        return $user->fresh();
    }
}
