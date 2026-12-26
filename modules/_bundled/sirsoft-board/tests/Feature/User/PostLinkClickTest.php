<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\User;
use App\Seo\SeoRenderRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Services\SecretViewTokenService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 글 링크 클릭 집계 API 테스트
 *
 * POST /api/modules/sirsoft-board/boards/{slug}/posts/{id}/links/{linkId}/click
 *
 * 검증 목적:
 * - 중복 창(spam_security.link_download_dedupe_minutes): 같은 사람·같은 링크는 창 안에 한 번, 창이 지나면 다시 센다
 * - 사람 키(S7): 회원은 회원 ID, 비회원은 IP+브라우저 — 같은 IP 의 다른 회원·다른 브라우저는 따로 센다
 * - 제외(S8): 봇·SEO 렌더러 내부 호출·검수 런타임은 200 이지만 세지 않는다
 * - 게이트: 잠긴 비밀글·블라인드 403, 남의 글 링크 404, 링크 사용 꺼짐 404, 읽기 권한 없음 거부
 * - 비밀번호로 연 비회원 비밀글: verify-password 가 준 열람 토큰을 헤더에 실으면 200 으로 센다(토큰 없음·남의 글 토큰·위조 토큰은 403)
 * - 증가가 링크·글의 updated_at 을 바꾸지 않는다, 라우트에 클릭 전용 throttle 이 걸려 있다
 */
class PostLinkClickTest extends BoardTestCase
{
    /** 브라우저 UA (기본) */
    private const BROWSER_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-link-click';
    }

    /**
     * 링크를 켠 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '링크 클릭 게시판', 'en' => 'Link Click Board'],
            'is_active' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => [],
            'use_link' => true,
            'link_count' => 2,
        ];
    }

    /**
     * 회원 역할에 읽기 권한을 주고 중복 창을 1분으로 줄입니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->grantUserRolePermissions(['posts.read']);
        config(['g7_settings.modules.sirsoft-board.spam_security.link_download_dedupe_minutes' => 1]);
    }

    /**
     * 같은 회원이 창 안에 다시 누르면 세지 않고, 창(1분)이 지나면 다시 센다.
     *
     * @scenario case=member_click_is_counted_once_per_window
     *
     * @effects click_count_incremented, duplicate_click_in_window_not_counted, click_counted_again_after_window
     *
     * @return void 반환값 없음
     */
    public function test_member_click_is_counted_once_per_window(): void
    {
        [$postId, $linkId] = $this->postWithLink();
        $member = $this->member();

        $this->actingAs($member)->clickLink($postId, $linkId)
            ->assertOk()
            ->assertJsonPath('data.counted', true)
            ->assertJsonPath('data.click_count', 1);

        $this->actingAs($member)->clickLink($postId, $linkId, '10.0.0.99')
            ->assertOk()
            ->assertJsonPath('data.counted', false)
            ->assertJsonPath('data.click_count', 1);

        $this->travel(61)->seconds();

        $this->actingAs($member)->clickLink($postId, $linkId)
            ->assertOk()
            ->assertJsonPath('data.counted', true)
            ->assertJsonPath('data.click_count', 2);

        $this->assertSame(2, $this->clicks($linkId));
    }

    /**
     * 같은 IP 를 쓰는 서로 다른 회원은 따로 센다.
     *
     * @scenario case=members_sharing_ip_are_counted_separately
     *
     * @effects click_count_incremented, member_key_separates_shared_ip
     *
     * @return void 반환값 없음
     */
    public function test_members_sharing_ip_are_counted_separately(): void
    {
        [$postId, $linkId] = $this->postWithLink();

        $this->actingAs($this->member())->clickLink($postId, $linkId, '10.0.0.1')->assertJsonPath('data.counted', true);
        $this->actingAs($this->member())->clickLink($postId, $linkId, '10.0.0.1')->assertJsonPath('data.counted', true);

        $this->assertSame(2, $this->clicks($linkId));
    }

    /**
     * 비회원은 IP+브라우저로 판정한다 — 같은 IP·브라우저는 한 번, 브라우저나 IP 가 다르면 따로 센다.
     *
     * @scenario case=guest_key_uses_ip_and_user_agent
     *
     * @effects click_count_incremented, duplicate_click_in_window_not_counted, guest_key_uses_ip_and_user_agent
     *
     * @return void 반환값 없음
     */
    public function test_guest_key_uses_ip_and_user_agent(): void
    {
        [$postId, $linkId] = $this->postWithLink();

        $this->clickLink($postId, $linkId, '10.0.0.1')->assertJsonPath('data.counted', true);
        $this->clickLink($postId, $linkId, '10.0.0.1')->assertJsonPath('data.counted', false);
        $this->clickLink($postId, $linkId, '10.0.0.1', ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari/604.1'])
            ->assertJsonPath('data.counted', true);
        $this->clickLink($postId, $linkId, '10.0.0.2')->assertJsonPath('data.counted', true);

        $this->assertSame(3, $this->clicks($linkId));
    }

    /**
     * 검색 봇은 200 이지만 세지 않는다.
     *
     * @scenario case=bot_click_is_not_counted
     *
     * @effects excluded_click_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_bot_click_is_not_counted(): void
    {
        // 봇 판별은 사이트 설정이다 — 설치본이 꺼 두어도 이 시험은 켠 상태를 잰다
        config(['g7_settings.core.seo.bot_detection_enabled' => true]);

        [$postId, $linkId] = $this->postWithLink();

        $this->clickLink($postId, $linkId, '66.249.66.1', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])
            ->assertOk()
            ->assertJsonPath('data.counted', false)
            ->assertJsonPath('data.click_count', 0);

        $this->assertSame(0, $this->clicks($linkId));
    }

    /**
     * SEO 렌더러가 서버 자신에게 보내는 호출은 세지 않고, 같은 IP 의 비회원 첫 클릭을 막지 않는다.
     *
     * @scenario case=seo_render_click_is_not_counted
     *
     * @effects excluded_click_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_seo_render_click_is_not_counted(): void
    {
        [$postId, $linkId] = $this->postWithLink();

        $this->clickLink($postId, $linkId, '127.0.0.1', SeoRenderRequest::headers())->assertOk()->assertJsonPath('data.counted', false);
        $this->clickLink($postId, $linkId, '127.0.0.1')->assertOk()->assertJsonPath('data.counted', true);

        $this->assertSame(1, $this->clicks($linkId));
    }

    /**
     * 검수 런타임(stage)은 세지 않는다.
     *
     * @scenario case=stage_runtime_click_is_not_counted
     *
     * @effects excluded_click_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_stage_runtime_click_is_not_counted(): void
    {
        [$postId, $linkId] = $this->postWithLink();
        config(['core.runtime_role' => 'stage']);

        try {
            $this->clickLink($postId, $linkId)->assertOk()->assertJsonPath('data.counted', false);
        } finally {
            config(['core.runtime_role' => 'live']);
        }

        $this->assertSame(0, $this->clicks($linkId));
    }

    /**
     * 잠긴 비밀글의 링크는 403 이고 세지 않는다. 작성자 본인은 센다.
     *
     * @scenario case=locked_secret_post_click_is_forbidden
     *
     * @effects locked_post_click_forbidden
     *
     * @return void 반환값 없음
     */
    public function test_locked_secret_post_click_is_forbidden(): void
    {
        $author = $this->member();
        [$postId, $linkId] = $this->postWithLink(['user_id' => $author->id, 'author_name' => null, 'is_secret' => true]);

        $this->clickLink($postId, $linkId)->assertStatus(403);
        $this->assertSame(0, $this->clicks($linkId));

        $this->actingAs($author)->clickLink($postId, $linkId)->assertOk()->assertJsonPath('data.counted', true);
    }

    /**
     * 비밀번호로 연 비회원 비밀글의 링크: 비밀번호 확인(verify-password)이 준 열람 토큰을 헤더에 실으면 200 으로 세고,
     * 토큰이 없거나 남의 글 토큰·위조 토큰이면 403 이다.
     *
     * 화면은 비밀번호 확인 뒤 전역 헤더(X-Board-Secret-View-Token)를 모든 요청에 싣는다 — 클릭 집계도 같은 본문 게이트를 지나야 한다.
     *
     * @scenario case=password_verified_guest_secret_post_click_is_counted
     *
     * @effects verified_secret_post_click_counted_with_view_token, locked_post_click_forbidden
     *
     * @return void 반환값 없음
     */
    public function test_password_verified_guest_secret_post_click_is_counted(): void
    {
        RateLimiter::clear(md5('sirsoft-board.secret-password-verify'.'127.0.0.1'));

        [$postId, $linkId] = $this->postWithLink(['user_id' => null, 'author_name' => '비회원', 'password' => Hash::make('guest-pass'), 'is_secret' => true]);
        [$otherPostId] = $this->postWithLink(['user_id' => null, 'author_name' => '비회원', 'password' => Hash::make('other-pass'), 'is_secret' => true, 'title' => '다른 비밀글']);

        // 토큰 없음 — 잠긴 비밀글
        $this->clickLink($postId, $linkId)->assertStatus(403);

        // 다른 비밀글의 토큰은 이 글을 열지 못한다
        $otherToken = $this->verifyGuestPassword($otherPostId, 'other-pass');
        $this->clickLink($postId, $linkId, '127.0.0.1', [SecretViewTokenService::HEADER => $otherToken])->assertStatus(403);

        // 서버가 발급하지 않은 토큰(형식만 맞음)도 403
        $this->clickLink($postId, $linkId, '127.0.0.1', [SecretViewTokenService::HEADER => str_repeat('A', 40)])->assertStatus(403);
        $this->assertSame(0, $this->clicks($linkId));

        // 이 글의 비밀번호로 받은 토큰 — 200 counted
        $token = $this->verifyGuestPassword($postId, 'guest-pass');
        $this->clickLink($postId, $linkId, '127.0.0.1', [SecretViewTokenService::HEADER => $token])
            ->assertOk()
            ->assertJsonPath('data.counted', true)
            ->assertJsonPath('data.click_count', 1);

        $this->assertSame(1, $this->clicks($linkId));
    }

    /**
     * 블라인드 글의 링크는 작성자가 아니면 403 이다.
     *
     * @scenario case=blinded_post_click_is_forbidden
     *
     * @effects locked_post_click_forbidden
     *
     * @return void 반환값 없음
     */
    public function test_blinded_post_click_is_forbidden(): void
    {
        [$postId, $linkId] = $this->postWithLink(['status' => 'blinded']);

        $this->actingAs($this->member())->clickLink($postId, $linkId)->assertStatus(403);
        $this->assertSame(0, $this->clicks($linkId));
    }

    /**
     * 다른 글의 링크 ID 를 이 글 경로로 보내면 404 이고 그 링크도 세지 않는다.
     *
     * @scenario case=link_of_another_post_is_not_found
     *
     * @effects foreign_link_click_not_found
     *
     * @return void 반환값 없음
     */
    public function test_link_of_another_post_is_not_found(): void
    {
        [$postId] = $this->postWithLink();
        [, $otherLinkId] = $this->postWithLink(['title' => '다른 글']);

        $this->clickLink($postId, $otherLinkId)->assertStatus(404);
        $this->assertSame(0, $this->clicks($otherLinkId));
    }

    /**
     * 게시판 링크 사용이 꺼졌으면 404 다.
     *
     * @scenario case=use_link_off_is_not_found
     *
     * @effects use_link_off_click_not_found
     *
     * @return void 반환값 없음
     */
    public function test_use_link_off_is_not_found(): void
    {
        [$postId, $linkId] = $this->postWithLink();
        $this->updateBoardSettings(['use_link' => false]);

        $this->clickLink($postId, $linkId)->assertStatus(404);
        $this->assertSame(0, $this->clicks($linkId));
    }

    /**
     * 글 읽기 권한이 없으면 거부되고 세지 않는다.
     *
     * @scenario case=guest_without_read_permission_is_rejected
     *
     * @effects click_requires_read_permission
     *
     * @return void 반환값 없음
     */
    public function test_guest_without_read_permission_is_rejected(): void
    {
        [$postId, $linkId] = $this->postWithLink();
        $this->setGuestPermissions([]);

        $status = $this->clickLink($postId, $linkId)->getStatusCode();
        $this->assertContains($status, [401, 403]);
        $this->assertSame(0, $this->clicks($linkId));
    }

    /**
     * 클릭 집계는 링크 행과 글 행의 수정 시각을 바꾸지 않는다.
     *
     * @scenario case=click_increment_keeps_updated_at
     *
     * @effects click_increment_keeps_updated_at
     *
     * @return void 반환값 없음
     */
    public function test_click_increment_keeps_updated_at(): void
    {
        $stamp = now()->subDays(3)->startOfSecond();
        [$postId, $linkId] = $this->postWithLink(['updated_at' => $stamp], $stamp);

        $this->travel(5)->minutes();
        $this->actingAs($this->member())->clickLink($postId, $linkId)->assertJsonPath('data.counted', true);

        $this->assertSame($stamp->toDateTimeString(), (string) DB::table('board_post_links')->where('id', $linkId)->value('updated_at'));
        $this->assertSame($stamp->toDateTimeString(), (string) DB::table('board_posts')->where('id', $postId)->value('updated_at'));
    }

    /**
     * 클릭 라우트는 읽기 권한과 클릭 전용 분당 120회 제한을 건다.
     *
     * @scenario case=click_route_carries_read_permission_and_throttle
     *
     * @effects click_route_has_dedicated_throttle
     *
     * @return void 반환값 없음
     */
    public function test_click_route_carries_read_permission_and_throttle(): void
    {
        $route = Route::getRoutes()->getByName('api.modules.sirsoft-board.boards.posts.links.click');
        $this->assertNotNull($route);

        $middleware = $route->gatherMiddleware();
        $this->assertContains('permission:user,sirsoft-board.{slug}.posts.read', $middleware);
        $this->assertContains('throttle:120,1,sirsoft-board.link-click', $middleware);
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 링크 하나가 달린 글을 만듭니다.
     *
     * @param  array<string, mixed>  $postAttributes  글 속성
     * @param  \DateTimeInterface|null  $linkStamp  링크 행 생성·수정 시각
     * @return array{0: int, 1: int} [글 ID, 링크 ID]
     */
    private function postWithLink(array $postAttributes = [], ?\DateTimeInterface $linkStamp = null): array
    {
        $postId = $this->createTestPost($postAttributes);
        $linkId = (int) DB::table('board_post_links')->insertGetId([
            'board_id' => $this->board->id,
            'post_id' => $postId,
            'sort_order' => 0,
            'url' => 'https://target.example/'.$postId,
            'title' => null,
            'click_count' => 0,
            'created_at' => $linkStamp ?? now(),
            'updated_at' => $linkStamp ?? now(),
        ]);

        return [$postId, $linkId];
    }

    /**
     * 회원 역할 회원을 만듭니다.
     *
     * @return User 회원
     */
    private function member(): User
    {
        return $this->createUser();
    }

    /**
     * 링크 클릭 API 를 부릅니다.
     *
     * @param  int  $postId  글 ID
     * @param  int  $linkId  링크 ID
     * @param  string  $ip  요청 IP
     * @param  array<string, string>  $headers  추가 헤더 (User-Agent 를 넘기면 기본 브라우저 UA 를 대신한다)
     * @return TestResponse 응답
     */
    private function clickLink(int $postId, int $linkId, string $ip = '127.0.0.1', array $headers = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(
                "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/links/{$linkId}/click",
                [],
                $headers + ['User-Agent' => self::BROWSER_UA]
            );
    }

    /**
     * 비회원으로 글 비밀번호를 확인해 열람 토큰을 받습니다 (실제 verify-password 엔드포인트 경유).
     *
     * @param  int  $postId  글 ID
     * @param  string  $password  평문 비밀번호
     * @return string 열람 토큰
     */
    private function verifyGuestPassword(int $postId, string $password): string
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(
                "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/verify-password",
                ['password' => $password],
                ['User-Agent' => self::BROWSER_UA]
            );
        $response->assertOk();

        $token = (string) $response->json('secret_view_token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $token, '비밀번호 확인 응답은 열람 토큰을 준다');

        return $token;
    }

    /**
     * DB 의 클릭 수를 읽습니다.
     *
     * @param  int  $linkId  링크 ID
     * @return int 클릭 수
     */
    private function clicks(int $linkId): int
    {
        return (int) DB::table('board_post_links')->where('id', $linkId)->value('click_count');
    }
}
