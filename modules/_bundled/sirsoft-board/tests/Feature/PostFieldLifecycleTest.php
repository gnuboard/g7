<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use App\Services\FieldDefinitionService;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\BoardOrderBy;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Repositories\Contracts\PostRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 게시판 복사와 삭제, 글 영구 삭제, 항목 삭제 뒤에 남거나 사라지는 것
 *
 * @scenario-manifest tests/scenarios/board-post-fields.yaml
 */
#[Group('board')]
#[Group('fields')]
class PostFieldLifecycleTest extends BoardTestCase
{
    use BuildsPostFields;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-lifecycle';
    }

    /**
     * 항목을 비우고 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
        BoardType::firstOrCreate(['slug' => 'basic'], ['name' => ['ko' => '기본형', 'en' => 'Basic'], 'is_active' => true]);
        $this->updateBoardSettings(['type' => 'basic', 'order_by' => 'created_at', 'order_field_key' => null]);
    }

    /**
     * 게시판을 만들고 고치고 지울 수 있는 관리자를 만듭니다.
     *
     * @return User 관리자
     */
    private function boardAdmin(): User
    {
        $admin = $this->createAdminUser(['sirsoft-board.boards.read', 'sirsoft-board.boards.update', 'sirsoft-board.boards.create', 'sirsoft-board.boards.delete']);
        $this->resetPermissionMiddlewareCache();

        return $admin;
    }

    /**
     * 글 묶음에 남은 값 행 수를 셉니다.
     *
     * @param  array<int, int>  $ownerIds  소유자 ID
     * @param  string  $ownerType  소유자 종류
     * @return int 행 수
     */
    private function valueRows(array $ownerIds, string $ownerType = PostFields::OWNER_POST): int
    {
        return DB::table('field_values')->where('owner_type', $ownerType)->whereIn('owner_id', $ownerIds)->count();
    }

    /**
     * 게시판을 복사해 만들면 항목 정의와 기본 정렬이 따라가고 글과 값은 따라가지 않으며, 두 게시판의 항목은 서로 독립이다.
     *
     * @scenario case=board_copy
     *
     * @effects copied_board_has_same_definitions, copied_board_keeps_field_order, copied_board_has_no_values, copies_are_independent, copy_form_reports_field_count
     *
     * @return void 반환값 없음
     */
    public function test_board_copy_clones_definitions_only(): void
    {
        $fields = $this->defineEventFields();
        $this->postWithFields(['fee' => 10]);
        $this->updateBoardSettings(['order_by' => 'field', 'order_field_key' => 'fee']);
        $admin = $this->boardAdmin();

        $form = $this->actingAs($admin)->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$this->board->id)->assertOk()->json('data');
        $this->assertSame(3, $form['post_field_copy_count']);
        $this->assertNull($form['post_field_set']);
        $this->assertSame(['field', 'fee'], [$form['order_by'], $form['order_field_key']]);

        $slug = 'pf-copy-'.uniqid();
        $form['slug'] = $slug;
        $form['allowed_extensions'] = ['jpg'];
        // 이 시험은 항목 복사만 본다 — 역할 부여 상한(담당자, 권한)은 게시판 복제 시험이 맡는다
        $form['permissions'] = [];
        $form['board_manager_ids'] = [$admin->uuid];
        $form['board_step_ids'] = [];
        $created = $this->actingAs($admin)->postJson('/api/modules/sirsoft-board/admin/boards', $form);
        $this->assertSame(201, $created->status(), json_encode($created->json('errors'), JSON_UNESCAPED_UNICODE));

        $copy = Board::where('slug', $slug)->firstOrFail();
        $columns = ['key', 'type', 'name', 'options', 'constraints', 'enabled', 'required', 'admin_list_column', 'admin_searchable'];
        $read = fn (Board $board) => DB::table('field_definitions')->where('field_set', PostFields::setKey($board))->orderBy('sort_order')->get($columns)->map(fn ($row) => (array) $row)->all();
        $this->assertCount(3, $read($copy));
        $this->assertEquals($read($this->board), $read($copy));
        $this->assertSame([BoardOrderBy::Field, 'fee'], [$copy->order_by, $copy->order_field_key]);
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $copy->id)->count());

        // 원본 항목을 지워도 복사본은 그대로다
        app(FieldDefinitionService::class)->delete($fields['region']);
        $this->assertCount(3, $read($copy));
        $this->assertCount(2, $read($this->board));

        app(BoardService::class)->deleteBoard($copy->id);
        $this->assertSame([], $read($copy));
    }

    /**
     * 기본 정렬이던 항목을 꺼 둔 게시판을 복사하면 폼에 작성일 최신순이 실려 그대로 저장된다.
     *
     * @scenario case=board_copy
     *
     * @effects copy_of_disabled_sort_field_uses_created_at
     *
     * @return void 반환값 없음
     */
    public function test_board_copy_falls_back_when_sort_field_is_disabled(): void
    {
        $fields = $this->defineEventFields();
        $this->updateBoardSettings(['order_by' => 'field', 'order_field_key' => 'fee', 'order_direction' => 'ASC']);
        app(FieldDefinitionService::class)->update($fields['fee'], ['enabled' => false]);
        $this->forgetPostFieldMemo();
        $admin = $this->boardAdmin();

        $form = $this->actingAs($admin)->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$this->board->id)->assertOk()->json('data');
        $this->assertSame(['created_at', 'DESC', null], [$form['order_by'], $form['order_direction'], $form['order_field_key']]);

        $slug = 'pf-copy-off-'.uniqid();
        $form = array_merge($form, ['slug' => $slug, 'allowed_extensions' => ['jpg'], 'permissions' => [], 'board_manager_ids' => [$admin->uuid], 'board_step_ids' => []]);
        $created = $this->actingAs($admin)->postJson('/api/modules/sirsoft-board/admin/boards', $form);
        $this->assertSame(201, $created->status(), json_encode($created->json('errors'), JSON_UNESCAPED_UNICODE));
        $this->assertSame(BoardOrderBy::CreatedAt, Board::where('slug', $slug)->firstOrFail()->order_by);
    }

    /**
     * 게시판을 지우면 그 게시판의 정의와 값만 사라진다.
     *
     * @scenario case=board_delete
     *
     * @effects board_delete_removes_definitions, board_delete_removes_values, other_board_fields_kept
     *
     * @return void 반환값 없음
     */
    public function test_board_delete_removes_definitions_and_values(): void
    {
        $this->definePostField('keep', 'text');
        $this->actingAs($this->boardAdmin());
        $board = app(BoardService::class)->createBoard(['slug' => 'pf-delete-'.uniqid(), 'name' => ['ko' => '지울 게시판'], 'type' => 'basic']);
        $this->definePostField('memo', 'text', [], $board);
        $original = $this->board;
        $this->board = $board;
        $postId = $this->postWithFields(['memo' => '값']);
        $this->board = $original;
        $this->assertSame(1, $this->valueRows([$postId]));

        app(BoardService::class)->deleteBoard($board->id);

        $this->assertSame(0, $this->valueRows([$postId]));
        $this->assertSame(0, DB::table('field_definitions')->where('field_set', PostFields::setKey((int) $board->id))->count());
        $this->assertSame(1, DB::table('field_definitions')->where('field_set', PostFields::setKey($original))->count());
    }

    /**
     * 글을 영구히 지우는 경로는 글과 댓글에 딸린 값을 남기지 않는다.
     *
     * @scenario case=post_purge
     *
     * @effects purged_posts_leave_no_values, purged_comments_leave_no_values, other_posts_keep_values
     *
     * @return void 반환값 없음
     */
    public function test_permanent_post_deletion_removes_values(): void
    {
        $this->definePostField('memo', 'text');
        $guestField = DB::table('field_definitions')->insertGetId([
            'field_set' => GuestAuthorFields::SET, 'key' => 'pf_guest_note_'.random_int(1000, 9999), 'type' => 'text', 'name' => json_encode(['ko' => '메모']),
            'source_type' => 'custom', 'source_identifier' => 'custom', 'storage' => 'value', 'sort_order' => 900, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['service', 'deprecated_repository'] as $path) {
            $postId = $this->postWithFields(['memo' => '지울 값']);
            $keptId = $this->postWithFields(['memo' => '남을 값']);
            $commentId = $this->createTestComment($postId);
            DB::table('field_values')->insert(['field_definition_id' => $guestField, 'owner_type' => GuestAuthorFields::OWNER_COMMENT, 'owner_id' => $commentId, 'value_text' => 'x', 'created_at' => now(), 'updated_at' => now()]);

            $path === 'service'
                ? app(PostService::class)->purgePostsWithReplies((int) $this->board->id, [$postId])
                : app(PostRepositoryInterface::class)->forceDeleteWithRepliesByIds((int) $this->board->id, [$postId]);

            $this->assertSame(0, $this->valueRows([$postId]), $path);
            $this->assertSame(0, $this->valueRows([$commentId], GuestAuthorFields::OWNER_COMMENT), $path);
            $this->assertSame(1, $this->valueRows([$keptId]), $path);
        }
        DB::table('field_definitions')->where('id', $guestField)->delete();
    }

    /**
     * 항목을 지우면 값이 함께 지워지고 지운 수를 알려 주며, 선택지를 지우면 그 값을 고른 글의 값만 비워진다.
     *
     * @scenario case=field_and_option_delete
     *
     * @effects field_delete_reports_removed_values, values_count_matches_rows, removed_option_clears_values
     *
     * @return void 반환값 없음
     */
    public function test_field_and_option_deletion_clear_values(): void
    {
        $fields = $this->defineEventFields();
        $seoul = $this->postWithFields(['region' => 'seoul', 'fee' => 10]);
        $busan = $this->postWithFields(['region' => 'busan', 'fee' => 20]);
        $admin = $this->boardAdmin();
        $this->forgetPostFieldMemo();
        $url = '/api/admin/field-sets/'.PostFields::setKey($this->board).'/fields/';

        $detail = $this->actingAs($admin)->getJson($url.$fields['region']->id)->assertOk();
        $this->assertSame(2, $detail->json('data.field.values_count'));
        $this->assertSame([1, 1], array_column($detail->json('data.field.options'), 'usage_count'));

        $this->actingAs($admin)->putJson($url.$fields['region']->id, ['options' => [['value' => 'seoul', 'label' => ['ko' => '서울', 'en' => 'Seoul']]]])->assertOk();
        $this->assertSame(['region' => 'seoul', 'fee' => '10'], $this->storedPostFields($seoul));
        $this->assertSame(['fee' => '20'], $this->storedPostFields($busan));

        $this->actingAs($admin)->deleteJson($url.$fields['fee']->id)->assertOk()->assertJsonPath('data.removed_values', 2);
        $this->assertSame([], $this->storedPostFields($busan));
    }

    /**
     * 데이터까지 지우는 모듈 제거는 모든 게시판의 항목 정의와 값을 지우고 다른 집합은 건드리지 않는다.
     *
     * @scenario case=module_uninstall
     *
     * @effects uninstall_cleanup_removes_every_board_field, uninstall_cleanup_keeps_other_sets
     *
     * @return void 반환값 없음
     */
    public function test_uninstall_cleanup_removes_all_board_fields(): void
    {
        $this->defineEventFields();
        $postId = $this->postWithFields(['fee' => 10]);
        $others = DB::table('field_definitions')->where('field_set', 'not like', PostFields::SET_PREFIX.'%')->count();

        $this->assertSame(3, app(PostFields::class)->deleteAllDefinitions());

        $this->assertSame(0, DB::table('field_definitions')->where('field_set', 'like', PostFields::SET_PREFIX.'%')->count());
        $this->assertSame(0, $this->valueRows([$postId]));
        $this->assertSame($others, DB::table('field_definitions')->where('field_set', 'not like', PostFields::SET_PREFIX.'%')->count());
    }
}
