<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Ecommerce;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Listeners\EcommerceInquiryHookListener;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 비밀 상품 문의의 답변과 제목이 남에게 보이지 않는지 확인합니다.
 *
 * 답변이 문의의 비밀 여부를 잇지 않아 비밀 문의의 답변이 게시판에 공개로 저장됐고, 제목 없는 비밀 문의는 내용 앞부분이 제목으로
 * 저장돼 목록에 보였다.
 *
 * 시나리오 축·효과는 매니페스트 tests/scenarios/inquiry-secret-reply.yaml 참조.
 */
class InquirySecretReplyTest extends BoardTestCase
{
    private User $asker;

    private int $questionId;

    private int $replyId;

    /**
     * 제목 없는 비밀 문의와 그 답변을 훅으로 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->grantUserRolePermissions(['posts.read']);
        $this->asker = $this->createUser();

        $listener = app(EcommerceInquiryHookListener::class);
        $this->questionId = $listener->createAndReturn(null, $this->board->slug, [
            'user_id' => $this->asker->id,
            'content' => '비밀로 물어본 내용',
            'is_secret' => true,
        ])['post_id'];
        $this->replyId = $listener->createAndReturn(null, $this->board->slug, [
            'content' => '비밀로 답한 내용',
            'parent_id' => $this->questionId,
        ])['post_id'];
        Auth::forgetGuards();
    }

    /**
     * 답변 글 상세를 부릅니다.
     *
     * @return array<string, mixed> 응답의 data
     */
    private function reply(): array
    {
        return $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$this->replyId}")->assertOk()->json('data');
    }

    /**
     * 비회원과 다른 회원은 비밀 문의의 답변 본문을 받지 않는다.
     *
     * @scenario case=reply_body_hidden
     *
     * @effects reply_body_hidden
     *
     * @return void 반환값 없음
     */
    public function test_reply_body_is_hidden_from_others(): void
    {
        $this->assertNull($this->reply()['content']);

        $this->actingAs($this->createUser(), 'sanctum');
        $this->assertNull($this->reply()['content']);
    }

    /**
     * 문의 작성자는 비밀 답변을 그대로 본다.
     *
     * @scenario case=reply_body_visible_to_asker
     *
     * @effects reply_body_visible_to_asker
     *
     * @return void 반환값 없음
     */
    public function test_reply_body_is_visible_to_asker(): void
    {
        $this->actingAs($this->asker, 'sanctum');

        $this->assertStringContainsString('비밀로 답한 내용', (string) $this->reply()['content']);
    }

    /**
     * 게시판 목록 응답 어디에도 비밀 문의와 답변의 내용이 없다.
     *
     * @scenario case=secret_content_absent_in_list
     *
     * @effects secret_content_absent_in_list
     *
     * @return void 반환값 없음
     */
    public function test_board_list_does_not_carry_secret_content(): void
    {
        $body = json_encode($this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts")->assertOk()->json(), JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('비밀로 물어본 내용', $body);
        $this->assertStringNotContainsString('비밀로 답한 내용', $body);
    }

    /**
     * 비밀글 조회 권한이 있는 관리자는 관리자 화면에서 비밀 문의와 답변의 본문을 그대로 본다.
     *
     * @scenario case=reply_body_visible_to_asker
     *
     * @effects reply_body_visible_to_admin
     *
     * @return void 반환값 없음
     */
    public function test_secret_bodies_are_visible_to_admin(): void
    {
        $this->actingAs($this->createAdminUser(["sirsoft-board.{$this->board->slug}.admin.posts.read", "sirsoft-board.{$this->board->slug}.admin.posts.read-secret"]), 'sanctum');

        foreach ([$this->questionId => '비밀로 물어본 내용', $this->replyId => '비밀로 답한 내용'] as $id => $body) {
            $content = $this->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$id}")->assertOk()->json('data.content');
            $this->assertStringContainsString($body, (string) $content);
        }
    }
}
