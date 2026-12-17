<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use App\Services\FieldDefinitionService;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\BoardOrderBy;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 추가 항목 값으로 정렬하기
 *
 * 게시판 기본 정렬과 관리자 목록의 정렬 기준, 이전/다음 글 순서, 기본 정렬 설정의 검증, 정렬 기준 항목이 사라졌을 때의 되돌림.
 *
 * @scenario-manifest tests/scenarios/board-post-fields.yaml
 */
#[Group('board')]
#[Group('fields')]
class PostFieldSortTest extends BoardTestCase
{
    use BuildsPostFields;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-sort';
    }

    /**
     * 작성일 최신순 게시판으로 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
        $this->updateBoardSettings(['order_by' => 'created_at', 'order_direction' => 'DESC', 'order_field_key' => null]);
        $this->setGuestPermissions(['posts.read']);
    }

    /**
     * 사용자 목록의 글 ID 순서를 읽습니다.
     *
     * @param  string  $query  질의 문자열
     * @return array<int, int> 글 ID 순서
     */
    private function listIds(string $query = ''): array
    {
        return array_column($this->getJson($this->postsUrl($query))->assertOk()->json('data.data'), 'id');
    }

    /**
     * 게시판 설정을 고칠 수 있는 관리자를 만듭니다.
     *
     * @return User 관리자
     */
    private function boardAdmin(): User
    {
        BoardType::firstOrCreate(['slug' => 'basic'], ['name' => ['ko' => '기본형', 'en' => 'Basic'], 'is_active' => true]);
        $admin = $this->createAdminUser(['sirsoft-board.boards.read', 'sirsoft-board.boards.update', 'sirsoft-board.boards.create', 'sirsoft-board.boards.delete']);
        $this->resetPermissionMiddlewareCache();

        return $admin;
    }

    /**
     * 숫자, 날짜, 글 값이 유형에 맞는 순서로 정렬되고, 값 없는 글은 방향과 무관하게 뒤, 공지는 늘 앞이다.
     *
     * @scenario case=order_by_type
     *
     * @effects number_sorted_numerically, date_sorted_chronologically, text_sorted, posts_without_value_last, notice_stays_first
     *
     * @return void 반환값 없음
     */
    public function test_values_sort_by_type_with_empty_posts_last(): void
    {
        $this->defineEventFields();
        $this->definePostField('speaker', 'text');
        $notice = $this->createTestPost(['is_notice' => true]);
        $small = $this->postWithFields(['fee' => 900, 'event_date' => '2027-03-01', 'speaker' => '나연자']);
        $large = $this->postWithFields(['fee' => 10000, 'event_date' => '2026-01-01', 'speaker' => '가연자']);
        $none1 = $this->createTestPost();
        $none2 = $this->createTestPost();

        $this->assertSame([$notice, $small, $large, $none1, $none2], $this->listIds('?sort_by=field:fee&sort_order=asc'));
        $this->assertSame([$notice, $large, $small, $none2, $none1], $this->listIds('?sort_by=field:fee&sort_order=desc'));
        $this->assertSame([$notice, $large, $small, $none1, $none2], $this->listIds('?sort_by=field:event_date&sort_order=asc'));
        $this->assertSame([$notice, $small, $large, $none2, $none1], $this->listIds('?sort_by=field:event_date&sort_order=desc'));
        $this->assertSame([$notice, $large, $small, $none1, $none2], $this->listIds('?sort_by=field:speaker&sort_order=asc'));
        $this->assertSame([$notice, $small, $large, $none2, $none1], $this->listIds('?sort_by=field:speaker&sort_order=desc'));

        // 정렬할 수 없는 항목과 없는 항목은 종전의 기본 순서(번호순)로 돌아간다
        $this->definePostField('memo', 'textarea');
        $byId = [$notice, $none2, $none1, $large, $small];
        $this->assertSame($byId, $this->listIds('?sort_by=field:memo&sort_order=desc'));
        $this->assertSame($byId, $this->listIds('?sort_by=field:nope&sort_order=desc'));
    }

    /**
     * 쪽을 나눠도 순서가 이어지고 겹치거나 빠지는 글이 없다.
     *
     * @scenario case=pagination
     *
     * @effects pages_do_not_overlap
     *
     * @return void 반환값 없음
     */
    public function test_pages_continue_the_same_order(): void
    {
        $this->defineEventFields();
        $ids = [];
        foreach ([5, 3, 5, 1, null, null, 3] as $fee) {
            $ids[] = $fee === null ? $this->createTestPost() : $this->postWithFields(['fee' => $fee]);
        }

        $expected = [$ids[3], $ids[1], $ids[6], $ids[0], $ids[2], $ids[4], $ids[5]];
        $paged = [];
        foreach ([1, 2, 3] as $page) {
            $paged = [...$paged, ...$this->listIds("?sort_by=field:fee&sort_order=asc&per_page=3&page={$page}")];
        }
        $this->assertSame($expected, $paged);
    }

    /**
     * 게시판 기본 정렬이 항목이면 목록과 이전/다음 글이 같은 순서를 쓴다.
     *
     * @scenario case=board_default
     *
     * @effects board_default_order_uses_field, adjacent_posts_match_list_order, value_to_empty_boundary_linked
     *
     * @return void 반환값 없음
     */
    public function test_board_default_order_and_adjacent_posts_match(): void
    {
        $this->defineEventFields();
        foreach ([300, 100, null, 200, 200, null] as $fee) {
            $fee === null ? $this->createTestPost() : $this->postWithFields(['fee' => $fee]);
        }

        foreach (['ASC', 'DESC'] as $direction) {
            $this->updateBoardSettings(['order_by' => 'field', 'order_field_key' => 'fee', 'order_direction' => $direction]);
            $ids = $this->listIds();
            $this->assertCount(6, $ids);
            $settings = $this->getJson($this->postsUrl())->json('data.board.settings');
            $this->assertSame(['field', 'fee'], [$settings['order_by'], $settings['order_field_key']]);

            foreach ($ids as $index => $id) {
                $navigation = $this->getJson($this->postsUrl("/{$id}/navigation"))->assertOk()->json('data');
                $this->assertSame($ids[$index - 1] ?? null, $navigation['prev']['id'] ?? null, "{$direction} 이전 글 {$index}");
                $this->assertSame($ids[$index + 1] ?? null, $navigation['next']['id'] ?? null, "{$direction} 다음 글 {$index}");
            }
        }
    }

    /**
     * 볼 수 없는 비밀글과 블라인드 글은 값 없는 글과 같은 자리에 놓인다 — 자리로 가린 값을 알아낼 수 없다.
     * 작성자와 비밀글 열람 권한자에게는 값대로 놓이고, 이전/다음 글도 각자의 목록과 같은 순서다.
     *
     * @scenario case=hidden_posts_order
     *
     * @effects hidden_post_position_does_not_reveal_value, author_sees_value_order, adjacent_matches_viewer_order
     *
     * @return void 반환값 없음
     */
    public function test_hidden_post_position_does_not_reveal_its_value(): void
    {
        $this->defineEventFields();
        $author = $this->createUser();
        $low = $this->postWithFields(['fee' => 100]);
        $high = $this->postWithFields(['fee' => 300]);
        $secret = $this->postWithFields(['fee' => 200], ['is_secret' => true, 'user_id' => $author->id]);
        $blinded = $this->postWithFields(['fee' => 50], ['status' => 'blinded', 'user_id' => $author->id]);
        $empty = $this->createTestPost();
        $this->updateBoardSettings(['order_by' => 'field', 'order_field_key' => 'fee', 'order_direction' => 'ASC', 'secret_mode' => 'enabled']);
        $this->grantUserRolePermissions(['posts.read']);

        $assertNavigation = function (array $ids): void {
            foreach ($ids as $index => $id) {
                $navigation = $this->getJson($this->postsUrl("/{$id}/navigation"))->assertOk()->json('data');
                $this->assertSame($ids[$index + 1] ?? null, $navigation['next']['id'] ?? null, "다음 글 {$index}");
            }
        };

        $this->assertSame([$low, $high, $secret, $blinded, $empty], $this->listIds());
        // 이전/다음은 종전부터 블라인드 글을 건너뛴다
        $assertNavigation([$low, $high, $secret, $empty]);

        $this->actingAs($author);
        $this->assertSame([$blinded, $low, $secret, $high, $empty], $this->listIds());
        $assertNavigation([$low, $secret, $high, $empty]);
    }

    /**
     * 정렬 기준 항목을 끄면 작성일 최신순으로 보이고, 지우면 게시판 설정도 되돌아간다.
     *
     * @scenario case=sort_field_removed
     *
     * @effects disabled_sort_field_falls_back, deleted_sort_field_resets_board, other_field_deletion_keeps_order
     *
     * @return void 반환값 없음
     */
    public function test_removed_sort_field_falls_back_to_latest(): void
    {
        $fields = $this->defineEventFields();
        $old = $this->postWithFields(['fee' => 1], ['created_at' => now()->subDay()]);
        $new = $this->postWithFields(['fee' => 2], ['created_at' => now()]);
        $this->updateBoardSettings(['order_by' => 'field', 'order_field_key' => 'fee', 'order_direction' => 'ASC']);
        $this->assertSame([$old, $new], $this->listIds());

        $service = app(FieldDefinitionService::class);
        $service->update($fields['fee'], ['enabled' => false]);
        $this->assertSame([$new, $old], $this->listIds());
        $this->assertSame(BoardOrderBy::Field, $this->board->refresh()->order_by, '끈 항목은 다시 켜면 돌아온다');
        $form = $this->actingAs($this->boardAdmin())->getJson('/api/modules/sirsoft-board/admin/boards/form-data?board_slug='.$this->board->slug)->assertOk();
        $this->assertSame(['created_at', null], [$form->json('data.order_by'), $form->json('data.order_field_key')]);

        $service->update($fields['fee'], ['enabled' => true]);
        $service->delete($fields['region']);
        $this->assertSame('fee', $this->board->refresh()->order_field_key);

        $service->delete($fields['fee']);
        $this->board->refresh();
        $this->assertSame(BoardOrderBy::CreatedAt, $this->board->order_by);
        $this->assertSame('DESC', $this->board->order_direction->value);
        $this->assertNull($this->board->order_field_key);
    }

    /**
     * 게시판 수정은 그 게시판의 정렬 가능한 항목만 받고, 다른 기준으로 바꾸면 항목 키를 비운다.
     *
     * @scenario case=board_setting_validation
     *
     * @effects order_field_key_required, unknown_order_field_rejected, unsortable_order_field_rejected, order_field_saved, order_field_cleared_on_other_order, new_board_rejects_field_order, form_data_lists_sort_options
     *
     * @return void 반환값 없음
     */
    public function test_board_setting_accepts_only_sortable_fields(): void
    {
        $this->defineEventFields();
        $this->definePostField('memo', 'textarea');
        $admin = $this->boardAdmin();
        $url = '/api/modules/sirsoft-board/admin/boards/'.$this->board->slug;

        $this->actingAs($admin)->putJson($url, ['order_by' => 'field'])->assertStatus(422)->assertJsonValidationErrors(['order_field_key']);
        $this->actingAs($admin)->putJson($url, ['order_by' => 'field', 'order_field_key' => 'nope'])->assertStatus(422)
            ->assertJsonPath('errors.order_field_key.0', '정렬 기준으로 쓸 수 없는 항목입니다. 사용 중인 항목에서 골라 주세요.');
        $this->actingAs($admin)->putJson($url, ['order_by' => 'field', 'order_field_key' => 'memo'])->assertStatus(422)->assertJsonValidationErrors(['order_field_key']);
        $this->actingAs($admin)->putJson($url, ['order_by' => 'field', 'order_field_key' => 'fee', 'order_direction' => 'ASC'])->assertSuccessful();
        $this->assertSame([BoardOrderBy::Field, 'fee'], [$this->board->refresh()->order_by, $this->board->order_field_key]);

        $form = $this->actingAs($admin)->getJson('/api/modules/sirsoft-board/admin/boards/form-data?board_slug='.$this->board->slug)->assertOk();
        $this->assertSame(['event_date', 'region', 'fee'], array_column($form->json('data.post_field_sort_options'), 'key'));
        $this->assertSame('sirsoft-board.post_fields.'.$this->board->id, $form->json('data.post_field_set'));

        $this->actingAs($admin)->putJson($url, ['order_by' => 'title', 'order_field_key' => 'fee'])->assertSuccessful();
        $this->assertNull($this->board->refresh()->order_field_key);

        // 새 게시판에는 아직 항목이 없다
        $this->actingAs($admin)->postJson('/api/modules/sirsoft-board/admin/boards', [
            'name' => ['ko' => '새 게시판'], 'slug' => 'pf-sort-'.uniqid(), 'order_by' => 'field', 'order_field_key' => 'fee',
        ])->assertStatus(422)->assertJsonValidationErrors(['order_by']);
        $this->assertNull($this->getJson('/api/modules/sirsoft-board/admin/boards/form-data')->assertOk()->json('data.post_field_set'));
    }

    /**
     * 모듈 기본값은 항목 정렬을 받지 않는다 (게시판마다 항목이 다르다).
     *
     * @scenario case=module_defaults
     *
     * @effects module_default_rejects_field_order
     *
     * @return void 반환값 없음
     */
    public function test_module_defaults_reject_field_order(): void
    {
        $admin = $this->createAdminUser(['sirsoft-board.settings.read', 'sirsoft-board.settings.update']);
        $this->resetPermissionMiddlewareCache();

        $this->actingAs($admin)->putJson('/api/modules/sirsoft-board/admin/settings', ['basic_defaults' => ['order_by' => 'field']])
            ->assertStatus(422)->assertJsonValidationErrors(['basic_defaults.order_by']);
    }

    /**
     * 일괄 적용도 항목 정렬을 받지 않는다 — 요청에 실어 보내도 게시판에는 모듈 기본값이 적용된다.
     *
     * @scenario case=module_defaults
     *
     * @effects bulk_apply_ignores_field_order
     *
     * @return void 반환값 없음
     */
    public function test_bulk_apply_does_not_accept_field_order(): void
    {
        $this->defineEventFields();
        $this->updateBoardSettings(['order_by' => 'title']);
        $admin = $this->createAdminUser([
            'sirsoft-board.boards.read', 'sirsoft-board.boards.update', 'sirsoft-board.settings.read', 'sirsoft-board.settings.update', 'core.settings.read', 'core.settings.update',
        ]);
        $this->resetPermissionMiddlewareCache();
        $default = g7_module_settings('sirsoft-board', 'basic_defaults.order_by', 'created_at');

        $this->actingAs($admin)->postJson('/api/modules/sirsoft-board/admin/settings/bulk-apply', [
            'fields' => ['order_by'],
            'apply_all' => false,
            'board_ids' => [$this->board->id],
            'override_values' => ['order_by' => 'field', 'order_field_key' => 'fee'],
        ])->assertSuccessful();

        $row = DB::table('boards')->where('id', $this->board->id)->first(['order_by', 'order_field_key']);
        $this->assertSame([$default, null], [$row->order_by, $row->order_field_key]);
    }

    /**
     * 관리자 목록도 항목으로 정렬하고, 관리자 상세의 이전/다음 글은 게시판 기본 정렬을 따른다.
     *
     * @scenario case=admin_list
     *
     * @effects admin_list_sorts_by_field, admin_detail_adjacent_follows_board_order
     *
     * @return void 반환값 없음
     */
    public function test_admin_list_sorts_by_field(): void
    {
        $this->defineEventFields();
        $high = $this->postWithFields(['fee' => 30]);
        $low = $this->postWithFields(['fee' => 10]);
        $mid = $this->postWithFields(['fee' => 20]);
        $slug = $this->board->slug;
        $admin = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.manage"]);
        $this->resetPermissionMiddlewareCache();

        $rows = $this->actingAs($admin)->getJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts?sort_by=field:fee&sort_order=desc")->assertOk()->json('data.data');
        $this->assertSame([$high, $mid, $low], array_column($rows, 'id'));

        $this->updateBoardSettings(['order_by' => 'field', 'order_field_key' => 'fee', 'order_direction' => 'ASC']);
        $adjacent = app(PostService::class)->loadPostDetail($slug, $mid)->navigation;
        $this->assertSame([$low, $high], [$adjacent['prev']->id, $adjacent['next']->id]);
        $this->assertSame(3, DB::table('field_values')->where('owner_type', 'board_post')->whereIn('owner_id', [$high, $low, $mid])->count());
    }
}
