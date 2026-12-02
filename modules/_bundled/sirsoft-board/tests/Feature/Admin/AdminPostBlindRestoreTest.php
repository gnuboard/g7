<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * 관리자 게시글 블라인드/복원 API 테스트
 *
 * 검증 목적:
 * - blind: status=blinded, 미인증 401, 권한 없음 403, 이미 블라인드된 게시글 멱등성
 * - restore: status=published, 권한 없음 403
 * - 존재하지 않는 게시글 → 404
 * - 블라인드 시 posts_count 무변동 (카운트 불변 정책)
 */
#[Group('board')]
#[Group('admin')]
#[Group('post')]
class AdminPostBlindRestoreTest extends BoardTestCase
{
    private User $adminWithManage;

    private User $regularUser;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'admin-post-blind';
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
            'name' => ['ko' => '관리자 게시글 블라인드 테스트 게시판', 'en' => 'Admin Post Blind Test Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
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

        $this->adminWithManage = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.manage",
        ]);

        $this->regularUser = $this->createUser();
    }

    // ==========================================
    // 블라인드 (blind)
    // ==========================================

    /**
     * admin.manage 권한으로 게시글 블라인드 → 200 + status=blinded
     *
     * @scenario bulk_action=blind, permission=manage, row_state=published
     *
     * @effects admin_post_single_blind_changes_status
     *
     * @return void 반환값 없음
     */
    public function test_admin_can_blind_post(): void
    {
        $postId = $this->createTestPost(['status' => 'published']);

        $response = $this->actingAs($this->adminWithManage)->patchJson(
            $this->url("/{$postId}/blind"),
            ['reason' => '운영 정책 위반']
        );

        $response->assertStatus(200);
        $this->assertDatabaseHas('board_posts', [
            'id' => $postId,
            'status' => 'blinded',
        ]);
    }

    /**
     * 미인증 요청 → 401
     *
     * @scenario bulk_action=blind, permission=read, row_state=published
     *
     * @effects admin_post_blind_rejects_unauthenticated
     *
     * @return void 반환값 없음
     */
    public function test_unauthenticated_cannot_blind_post(): void
    {
        $postId = $this->createTestPost();

        $this->patchJson(
            $this->url("/{$postId}/blind"),
            []
        )->assertStatus(401);
    }

    /**
     * 권한 없는 사용자 → 403
     *
     * @scenario bulk_action=blind, permission=read, row_state=published
     *
     * @effects admin_post_blind_requires_manage_permission
     *
     * @return void 반환값 없음
     */
    public function test_user_without_permission_cannot_blind_post(): void
    {
        $postId = $this->createTestPost();

        $this->actingAs($this->regularUser)->patchJson(
            $this->url("/{$postId}/blind"),
            []
        )->assertStatus(403);
    }

    /**
     * 존재하지 않는 게시글 → 404
     *
     * @scenario bulk_action=blind, permission=manage, row_state=deleted
     *
     * @effects admin_post_blind_missing_returns_404
     *
     * @return void 반환값 없음
     */
    public function test_blind_nonexistent_post_returns_404(): void
    {
        $this->actingAs($this->adminWithManage)->patchJson(
            $this->url('/99999/blind'),
            []
        )->assertStatus(404);
    }

    /**
     * 이미 블라인드된 게시글 재블라인드 → 멱등성 보장 (200, status 유지)
     *
     * @scenario bulk_action=blind, permission=manage, row_state=blinded
     *
     * @effects admin_post_blind_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_blind_already_blinded_post_is_idempotent(): void
    {
        $postId = $this->createTestPost(['status' => 'blinded']);

        $response = $this->actingAs($this->adminWithManage)->patchJson(
            $this->url("/{$postId}/blind"),
            []
        );

        $response->assertStatus(200);
        $this->assertDatabaseHas('board_posts', [
            'id' => $postId,
            'status' => 'blinded',
        ]);
    }

    /**
     * 블라인드 처리 시 boards.posts_count 가 **공개 글 수**로 다시 세어집니다.
     *
     * 종전 계약은 「블라인드는 카운트를 바꾸지 않는다」였다. `posts_count` 가 「살아 있는 행」을 세던
     * 때는 블라인드 글도 살아 있어 그 계약이 맞았지만, 세는 기준이 **공개 원글 수**로 바뀌면서
     * (전수조사 ⑥) 블라인드를 건 글은 숫자에서 빠지는 것이 맞다 — 게시판 목록의 글 수가 그
     * 게시판 목록 화면에서 셀 수 있는 수와 같아야 한다. 보이는 숫자가 줄어드는 변경이라 루트
     * CHANGELOG `### Changed` 에 적는다.
     *
     * @scenario bulk_action=blind, permission=manage, row_state=published
     *
     * @effects admin_post_blind_recounts_published_posts
     *
     * @return void 반환값 없음
     */
    public function test_blind_post_recounts_published_posts(): void
    {
        // 실제 공개 원글 수와 무관한 값을 심어 둔다 — 재집계가 돌았는지를 값의 변화로 판정한다.
        DB::table('boards')->where('id', $this->board->id)->update(['posts_count' => 5]);
        $postId = $this->createTestPost(['status' => 'published']);

        $this->actingAs($this->adminWithManage)->patchJson(
            $this->url("/{$postId}/blind"),
            []
        )->assertStatus(200);

        $expected = DB::table('board_posts')
            ->where('board_id', $this->board->id)
            ->whereNull('deleted_at')
            ->whereNull('parent_id')
            ->where('status', 'published')
            ->count();

        $count = (int) DB::table('boards')->where('id', $this->board->id)->value('posts_count');

        $this->assertSame($expected, $count, '블라인드 뒤 posts_count 는 공개 원글 수와 같아야 한다.');
        $this->assertNotSame(5, $count, '재집계가 돌지 않으면 심어 둔 값 5 가 그대로 남는다.');
    }

    /**
     * 블라인드 사유 1000자 → 통과 (200) (71-2)
     *
     * @scenario bulk_action=blind, permission=manage, row_state=published
     *
     * @effects admin_post_blind_reason_length_boundary
     *
     * @return void 반환값 없음
     */
    public function test_blind_post_reason_at_max_length_passes(): void
    {
        $postId = $this->createTestPost(['status' => 'published']);

        $this->actingAs($this->adminWithManage)->patchJson(
            $this->url("/{$postId}/blind"),
            ['reason' => str_repeat('가', 1000)]
        )->assertStatus(200);
    }

    /**
     * 블라인드 사유 1001자 → 검증 실패 (422) (71-2)
     *
     * @scenario bulk_action=blind, permission=manage, row_state=published
     *
     * @effects admin_post_blind_reason_length_boundary
     *
     * @return void 반환값 없음
     */
    public function test_blind_post_reason_over_max_length_fails(): void
    {
        $postId = $this->createTestPost(['status' => 'published']);

        $this->actingAs($this->adminWithManage)->patchJson(
            $this->url("/{$postId}/blind"),
            ['reason' => str_repeat('가', 1001)]
        )->assertStatus(422)->assertJsonValidationErrors(['reason']);
    }

    // ==========================================
    // 복원 (restore)
    // ==========================================

    /**
     * admin.manage 권한으로 블라인드된 게시글 복원 → 200 + status=published
     *
     * @scenario bulk_action=restore, permission=manage, row_state=blinded
     *
     * @effects admin_post_single_restore_publishes
     *
     * @return void 반환값 없음
     */
    public function test_admin_can_restore_blinded_post(): void
    {
        $postId = $this->createTestPost(['status' => 'blinded']);

        $response = $this->actingAs($this->adminWithManage)->patchJson(
            $this->url("/{$postId}/restore"),
            []
        );

        $response->assertStatus(200);
        $this->assertDatabaseHas('board_posts', [
            'id' => $postId,
            'status' => 'published',
        ]);
    }

    /**
     * 권한 없는 사용자 복원 → 403
     *
     * @scenario bulk_action=restore, permission=read, row_state=blinded
     *
     * @effects admin_post_restore_requires_manage_permission
     *
     * @return void 반환값 없음
     */
    public function test_user_without_permission_cannot_restore_post(): void
    {
        $postId = $this->createTestPost(['status' => 'blinded']);

        $this->actingAs($this->regularUser)->patchJson(
            $this->url("/{$postId}/restore"),
            []
        )->assertStatus(403);
    }

    /**
     * 존재하지 않는 게시글 복원 → 404
     *
     * @scenario bulk_action=restore, permission=manage, row_state=deleted
     *
     * @effects admin_post_restore_missing_returns_404
     *
     * @return void 반환값 없음
     */
    public function test_restore_nonexistent_post_returns_404(): void
    {
        $this->actingAs($this->adminWithManage)->patchJson(
            $this->url('/99999/restore'),
            []
        )->assertStatus(404);
    }

    /**
     * 이미 published 상태 게시글 복원 → 멱등성 보장 (200, status 유지)
     *
     * @scenario bulk_action=restore, permission=manage, row_state=published
     *
     * @effects admin_post_restore_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_restore_already_published_post_is_idempotent(): void
    {
        $postId = $this->createTestPost(['status' => 'published']);

        $response = $this->actingAs($this->adminWithManage)->patchJson(
            $this->url("/{$postId}/restore"),
            []
        );

        $response->assertStatus(200);
        $this->assertDatabaseHas('board_posts', [
            'id' => $postId,
            'status' => 'published',
        ]);
    }

    // ==========================================
    // Helper
    // ==========================================

    /**
     * 관리자 게시글 API 주소를 만듭니다.
     *
     * @param  string  $suffix  게시글 경로 뒤에 붙일 부분
     * @return string API 주소
     */
    private function url(string $suffix): string
    {
        $slug = $this->board->slug;

        return "/api/modules/sirsoft-board/admin/board/{$slug}/posts{$suffix}";
    }
}
