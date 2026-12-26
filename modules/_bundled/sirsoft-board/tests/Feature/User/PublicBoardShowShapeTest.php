<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 공개 게시판 정보 응답 모양 테스트
 *
 * 비로그인으로 열리는 공개 게시판 상세(GET boards/{slug})와 사용자 글쓰기 메타(posts/form-meta 의 board)는 전체 모양
 * (BoardResource::toArray)을 그대로 내보내 권한 역할 표·게시판 관리자 명단·금지어·알림 설정이 수집됐다. 이제 공개 모양
 * (toPublicArray)만 싣는다(S20). 번들 사용자 화면이 읽는 키는 그대로 남고, 관리자 경로(form-data)는 지금 모양 그대로다.
 */
class PublicBoardShowShapeTest extends BoardTestCase
{
    /** 공개 응답에서 빠져야 하는 키 */
    private const REMOVED_KEYS = [
        'permissions', 'board_managers', 'board_steps', 'board_manager_ids', 'board_step_ids',
        'blocked_keywords', 'notify_author', 'notify_admin_on_post', 'active_reaction_types',
        'is_active', 'display_order', 'add_to_menu', 'content_media_policy', 'content_media_policy_fallback',
        'created_at', 'updated_at',
    ];

    /** 공개 응답에 남아야 하는 키 (번들 사용자 화면이 읽는 키 + 새 링크·첨부 설정) */
    private const KEPT_KEYS = [
        'id', 'name', 'slug', 'description', 'type', 'categories', 'secret_mode', 'use_comment', 'use_reply',
        'use_file_upload', 'max_file_size', 'max_file_count', 'allowed_extensions', 'show_view_count',
        'use_link', 'link_count', 'show_download_count', 'use_file_description', 'new_display_hours',
        'order_field_key', 'post_fields', 'post_field_list', 'post_field_search',
    ];

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'public-board-show-shape';
    }

    /**
     * 관리자 설정 값이 채워진 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '공개 모양 게시판', 'en' => 'Public Shape Board'],
            'is_active' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => ['금지어하나'],
            'notify_admin_on_post' => true,
            'use_link' => true,
            'link_count' => 3,
        ];
    }

    /**
     * 공개 게시판 상세 응답에 관리자 설정 키가 없고 사용자 화면 키는 남는다.
     *
     * @scenario case=public_show_omits_admin_keys
     *
     * @effects public_board_removed_keys_absent, public_board_kept_keys_present
     *
     * @return void 반환값 없음
     */
    public function test_public_show_omits_admin_keys(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}")->assertOk();

        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertSame([], array_values(array_intersect(self::REMOVED_KEYS, array_keys($data))), '공개 응답에 관리자 설정 키가 남았다');
        $this->assertSame([], array_values(array_diff(self::KEPT_KEYS, array_keys($data))), '공개 응답에서 사용자 화면 키가 빠졌다');
        $this->assertTrue($data['use_link']);
        $this->assertSame(3, $data['link_count']);
        $this->assertStringNotContainsString('금지어하나', $response->getContent());
    }

    /**
     * 사용자 글쓰기 메타의 board 도 같은 공개 모양이고, 글쓰기 화면 능력값(user_abilities)은 남는다.
     *
     * @scenario case=form_meta_board_omits_admin_keys
     *
     * @effects public_board_removed_keys_absent, public_board_kept_keys_present, form_meta_keeps_user_abilities
     *
     * @return void 반환값 없음
     */
    public function test_form_meta_board_omits_admin_keys(): void
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/form-meta")->assertOk();

        $board = $response->json('data.board');
        $this->assertIsArray($board);
        $this->assertSame([], array_values(array_intersect(self::REMOVED_KEYS, array_keys($board))), '글쓰기 메타에 관리자 설정 키가 남았다');
        $this->assertSame([], array_values(array_diff(self::KEPT_KEYS, array_keys($board))), '글쓰기 메타에서 사용자 화면 키가 빠졌다');
        $this->assertIsArray($board['user_abilities']);
        $this->assertArrayHasKey('can_write_link', $board['user_abilities']);
        $this->assertFalse($board['user_abilities']['can_write_link'], '비회원은 기본으로 링크 입력 권한이 없다');
    }

    /**
     * 관리자 게시판 폼 데이터는 지금 모양 그대로다 (관리자 설정 키가 실린다).
     *
     * @scenario case=admin_form_data_keeps_full_shape
     *
     * @effects admin_board_form_data_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_admin_form_data_keeps_full_shape(): void
    {
        $role = Role::create(['identifier' => 'shape-admin-'.uniqid(), 'name' => ['ko' => '게시판 관리', 'en' => 'Board Admin'], 'is_active' => true]);
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-board.boards.read'],
            ['name' => ['ko' => '게시판 조회', 'en' => 'Read Boards'], 'type' => 'admin']
        );
        $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();

        $response = $this->actingAs($admin)
            ->getJson("/api/modules/sirsoft-board/admin/boards/form-data?board_slug={$this->board->slug}")
            ->assertOk();

        $data = $response->json('data');
        foreach (['blocked_keywords', 'notify_admin_on_post', 'board_manager_ids', 'board_step_ids', 'is_active', 'use_link', 'link_count'] as $key) {
            $this->assertArrayHasKey($key, $data, "관리자 폼 데이터에서 {$key} 가 빠졌다");
        }
        $this->assertContains('금지어하나', (array) $data['blocked_keywords']);
    }
}
