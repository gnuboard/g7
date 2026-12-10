<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 글쓴이 IP 노출 테스트 — 응답 계층
 *
 * 검증 목적:
 * - 설정이 꺼진 기본 상태에서는 종전처럼 일반 사용자에게 `ip_address` 가 null 이다
 * - 설정을 켜면 글·답변글·댓글 세 응답에 **가려진** 값이 실린다(원본과 다르다)
 * - 대상에서 「댓글」만 끄면 댓글 IP 만 빠진다
 * - 관리 권한자는 종전처럼 원본을 본다
 * - 처리 이력(action_logs)에는 IP 가 실리지 않는다(마스킹도 넣지 않는다)
 *
 * 가리는 규칙 자체는 Unit/Support/BoardIpViewTest 가 잰다 — 여기서는 **응답에 실리는지**를 잰다.
 */
#[Group('board')]
class BoardIpExposureTest extends BoardTestCase
{
    private const POST_IP = '203.0.113.7';

    private const REPLY_IP = '198.51.100.22';

    private const COMMENT_IP = '192.0.2.44';

    private User $member;

    private User $adminWithManage;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'board-ip-view';
    }

    /**
     * 이 테스트에 맞춘 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 slug
     * @return array 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => 'IP 표시 테스트 게시판', 'en' => 'IP View Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'use_comment' => true,
            'use_reply' => true,
            'blocked_keywords' => [],
            // 기본은 꺼짐 — 업데이트한 사이트에서 IP 가 새로 노출되지 않는다
            'use_ip_view' => false,
            'ip_view_mask_octets' => 2,
            'ip_view_targets' => ['post', 'reply', 'comment'],
        ];
    }

    /**
     * 테스트 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $slug = $this->board->slug;

        $this->member = $this->createUser();
        $this->adminWithManage = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.manage",
            "sirsoft-board.{$slug}.admin.posts.read",
            "sirsoft-board.{$slug}.admin.comments.read",
        ]);

        $this->grantUserRolePermissions(['posts.read', 'posts.write', 'comments.read']);
    }

    /**
     * 원글·답변글·댓글을 한 벌 만듭니다.
     *
     * @return array{0: int, 1: int, 2: int} 원글·답변글·댓글 ID
     */
    private function thread(): array
    {
        $postId = $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => 'IP 시험 원글',
            'ip_address' => self::POST_IP,
        ]);

        $replyId = $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => 'IP 시험 답변글',
            'parent_id' => $postId,
            'depth' => 1,
            'ip_address' => self::REPLY_IP,
        ]);

        $commentId = $this->createTestComment($postId, [
            'user_id' => $this->member->id,
            'author_name' => null,
            'ip_address' => self::COMMENT_IP,
        ]);

        return [$postId, $replyId, $commentId];
    }

    /**
     * 글 상세 응답을 받습니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  User|null  $actor  요청자 (null 이면 비로그인)
     * @return TestResponse 응답
     */
    private function show(int $postId, ?User $actor = null): TestResponse
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}";

        return $actor ? $this->actingAs($actor)->getJson($url) : $this->getJson($url);
    }

    /**
     * 댓글 목록 응답을 받습니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  User|null  $actor  요청자
     * @return TestResponse 응답
     */
    private function comments(int $postId, ?User $actor = null): TestResponse
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}/comments";

        return $actor ? $this->actingAs($actor)->getJson($url) : $this->getJson($url);
    }

    /**
     * 댓글 목록 응답에서 첫 댓글의 IP 를 꺼냅니다.
     *
     * @param  TestResponse  $response  응답
     * @return string|null 첫 댓글의 IP 주소 (없으면 null)
     */
    private function firstCommentIp(TestResponse $response): ?string
    {
        $items = $response->json('data.data') ?? $response->json('data') ?? [];

        return $items[0]['ip_address'] ?? null;
    }

    /**
     * 설정이 꺼지면 일반 사용자에게 IP 가 실리지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_01
     *
     * @effects ip_response_01
     */
    #[Test]
    public function 설정이_꺼지면_일반_사용자에게_IP_가_실리지_않는다(): void
    {
        [$postId] = $this->thread();

        $response = $this->show($postId, $this->member);

        $response->assertOk();
        $this->assertNull($response->json('data.ip_address'));
        $this->assertNull($this->firstCommentIp($this->comments($postId, $this->member)));
    }

    /**
     * 설정을 켜면 글 답변글 댓글 모두 가려진 값이 실린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_02
     *
     * @effects ip_response_02
     */
    #[Test]
    public function 설정을_켜면_글_답변글_댓글_모두_가려진_값이_실린다(): void
    {
        $this->updateBoardSettings(['use_ip_view' => true, 'ip_view_mask_octets' => 2]);
        [$postId] = $this->thread();

        $response = $this->show($postId, $this->member);
        $response->assertOk();

        // 원글
        $this->assertSame('203.0.*.*', $response->json('data.ip_address'));
        $this->assertNotSame(self::POST_IP, $response->json('data.ip_address'));

        // 답변글 — 상세 응답의 답변글 모음
        $replies = $response->json('data.replies') ?? [];
        $this->assertNotEmpty($replies, '답변글 모음이 비어 있다');
        $this->assertSame('198.51.*.*', $replies[0]['ip_address']);

        // 댓글
        $this->assertSame('192.0.*.*', $this->firstCommentIp($this->comments($postId, $this->member)));
    }

    /**
     * 비로그인에게도 설정대로 가려진 값이 보인다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_03
     *
     * @effects ip_response_03
     */
    #[Test]
    public function 비로그인에게도_설정대로_가려진_값이_보인다(): void
    {
        $this->updateBoardSettings(['use_ip_view' => true]);
        [$postId] = $this->thread();

        $response = $this->show($postId);

        $response->assertOk();
        $this->assertSame('203.0.*.*', $response->json('data.ip_address'));
    }

    /**
     * 가릴 자리 수를 1 로 바꾸면 한 옥텟만 가려진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_04
     *
     * @effects ip_response_04
     */
    #[Test]
    public function 가릴_자리_수를_1_로_바꾸면_한_옥텟만_가려진다(): void
    {
        $this->updateBoardSettings(['use_ip_view' => true, 'ip_view_mask_octets' => 1]);
        [$postId] = $this->thread();

        $this->assertSame('203.0.113.*', $this->show($postId, $this->member)->json('data.ip_address'));
    }

    /**
     * 대상에서 댓글만 끄면 댓글 IP 만 빠진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_05
     *
     * @effects ip_response_05
     */
    #[Test]
    public function 대상에서_댓글만_끄면_댓글_IP_만_빠진다(): void
    {
        $this->updateBoardSettings([
            'use_ip_view' => true,
            'ip_view_targets' => ['post', 'reply'],
        ]);
        [$postId] = $this->thread();

        $response = $this->show($postId, $this->member);
        $response->assertOk();

        $this->assertSame('203.0.*.*', $response->json('data.ip_address'));
        $this->assertSame('198.51.*.*', ($response->json('data.replies') ?? [])[0]['ip_address']);
        $this->assertNull($this->firstCommentIp($this->comments($postId, $this->member)));
    }

    /**
     * 대상에서 글만 끄면 글 IP 만 빠진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_06
     *
     * @effects ip_response_06
     */
    #[Test]
    public function 대상에서_글만_끄면_글_IP_만_빠진다(): void
    {
        $this->updateBoardSettings([
            'use_ip_view' => true,
            'ip_view_targets' => ['reply', 'comment'],
        ]);
        [$postId] = $this->thread();

        $response = $this->show($postId, $this->member);
        $response->assertOk();

        $this->assertNull($response->json('data.ip_address'));
        $this->assertSame('198.51.*.*', ($response->json('data.replies') ?? [])[0]['ip_address']);
        $this->assertSame('192.0.*.*', $this->firstCommentIp($this->comments($postId, $this->member)));
    }

    /**
     * 관리 권한자는 관리자 상세에서 원본을 본다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_07
     *
     * @effects ip_response_07
     */
    #[Test]
    public function 관리_권한자는_관리자_상세에서_원본을_본다(): void
    {
        $this->updateBoardSettings(['use_ip_view' => true]);
        [$postId] = $this->thread();

        $response = $this->actingAs($this->adminWithManage)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$postId}");

        $response->assertOk();
        $this->assertSame(self::POST_IP, $response->json('data.ip_address'));
        $this->assertStringNotContainsString('*', (string) $response->json('data.ip_address'));
    }

    /**
     * 설정이 꺼져 있어도 관리 권한자는 원본을 본다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_08
     *
     * @effects ip_response_08
     */
    #[Test]
    public function 설정이_꺼져_있어도_관리_권한자는_원본을_본다(): void
    {
        $this->updateBoardSettings(['use_ip_view' => false]);
        [$postId] = $this->thread();

        $response = $this->actingAs($this->adminWithManage)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$postId}");

        $response->assertOk();
        $this->assertSame(self::POST_IP, $response->json('data.ip_address'));
    }

    /**
     * 처리 이력에는 IP 가 실리지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=ip_response_09
     *
     * @effects ip_response_09
     */
    #[Test]
    public function 처리_이력에는_IP_가_실리지_않는다(): void
    {
        $this->updateBoardSettings(['use_ip_view' => true]);
        [$postId] = $this->thread();

        $response = $this->actingAs($this->adminWithManage)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$postId}");

        $response->assertOk();

        foreach ((array) ($response->json('data.action_logs') ?? []) as $log) {
            $this->assertArrayNotHasKey('ip_address', $log, '처리 이력에 IP 가 실렸다');
        }
    }
}
