<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Fields\FieldSetRegistry;
use App\Helpers\PermissionHelper;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 게시판별 글 추가 항목 집합의 등록과 관리 API
 *
 * 게시판마다 집합이 하나씩 생기고, 코어 항목 API 가 그 집합을 그대로 다룬다. 게시판당 개수, 목록 표시 개수, 유형, 권한, 게시판
 * 범위를 벗어난 관리자의 접근까지 본다.
 *
 * @scenario-manifest tests/scenarios/board-post-fields.yaml
 */
#[Group('board')]
#[Group('fields')]
class PostFieldSetTest extends BoardTestCase
{
    use BuildsPostFields;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-set';
    }

    /**
     * 항목을 비우고 게시판 설정 권한이 있는 관리자로 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
    }

    /**
     * 게시판 설정을 읽고 고칠 수 있는 관리자를 만듭니다.
     *
     * @return User 관리자
     */
    private function boardAdmin(): User
    {
        $admin = $this->createAdminUser(['sirsoft-board.boards.read', 'sirsoft-board.boards.update']);
        $this->resetPermissionMiddlewareCache();

        return $admin;
    }

    /**
     * 항목 관리 API 주소를 만듭니다.
     *
     * @param  int|null  $boardId  게시판 ID (없으면 시험 게시판)
     * @param  string  $suffix  뒤에 붙일 경로
     * @return string 주소
     */
    private function fieldsUrl(?int $boardId = null, string $suffix = ''): string
    {
        return '/api/admin/field-sets/'.PostFields::setKey($boardId ?? (int) $this->board->id).'/fields'.$suffix;
    }

    /**
     * 항목 추가 요청을 보냅니다.
     *
     * @param  User  $admin  요청자
     * @param  array<string, mixed>  $payload  덮어쓸 본문
     * @return TestResponse 응답
     */
    private function createField(User $admin, array $payload = []): TestResponse
    {
        $this->forgetPostFieldMemo();

        return $this->actingAs($admin)->postJson($this->fieldsUrl(), array_merge([
            'key' => 'event_date',
            'type' => 'date',
            'name' => ['ko' => '행사일', 'en' => 'Event Date'],
        ], $payload));
    }

    /**
     * 게시판마다 집합이 등록되고, 코어 API 로 만든 항목은 그 게시판에만 있다.
     *
     * @scenario case=set_per_board
     *
     * @effects board_set_registered_dynamically, core_api_creates_definition, other_board_set_untouched
     *
     * @return void 반환값 없음
     */
    public function test_board_set_is_registered_and_core_api_creates_definition(): void
    {
        $other = Board::updateOrCreate(['slug' => 'post-field-set-b'], $this->getDefaultBoardAttributes('post-field-set-b'));
        $admin = $this->boardAdmin();

        $this->createField($admin)->assertStatus(201)->assertJsonPath('data.field.key', 'event_date');

        $set = app(FieldSetRegistry::class)->get(PostFields::setKey($this->board));
        $this->assertSame(PostFields::BUNDLE, $set->bundleKey);
        $this->assertFalse($set->acceptsContributions);
        $this->assertDatabaseHas('field_definitions', [
            'field_set' => PostFields::setKey($this->board), 'key' => 'event_date', 'source_type' => 'custom',
        ]);

        $list = $this->actingAs($admin)->getJson($this->fieldsUrl())->assertOk();
        $this->assertSame(['event_date'], array_column($list->json('data.fields'), 'key'));
        $this->assertSame(PostFields::ALLOWED_TYPES, array_values(array_intersect(PostFields::ALLOWED_TYPES, array_column($list->json('data.types'), 'key'))));
        $this->assertCount(count(PostFields::ALLOWED_TYPES), $list->json('data.types'));
        $this->assertTrue($list->json('data.abilities.can_update'));

        $this->assertSame([], $this->actingAs($admin)->getJson($this->fieldsUrl((int) $other->id))->assertOk()->json('data.fields'));
    }

    /**
     * 없는 게시판의 집합은 404, 게시판 설정 권한이 없는 사람은 403 이다.
     *
     * @scenario case=access
     *
     * @effects missing_board_set_is_404, set_requires_board_permission, read_only_admin_cannot_manage
     *
     * @return void 반환값 없음
     */
    public function test_access_follows_board_permissions(): void
    {
        $this->actingAs($this->boardAdmin())->getJson($this->fieldsUrl(999999))->assertNotFound();

        $member = $this->createUser();
        $this->forgetPostFieldMemo();
        $this->assertContains($this->actingAs($member)->postJson($this->fieldsUrl(), ['key' => 'x1', 'type' => 'text', 'name' => ['ko' => '항목']])->status(), [401, 403]);

        DB::table('role_permissions')->whereIn('permission_id', DB::table('permissions')->where('identifier', 'sirsoft-board.boards.update')->pluck('id'))->delete();
        $reader = $this->createAdminUser(['sirsoft-board.boards.read']);
        $this->resetPermissionMiddlewareCache();
        $this->forgetPostFieldMemo();
        $this->actingAs($reader)->getJson($this->fieldsUrl())->assertOk()->assertJsonPath('data.abilities.can_update', false);
        $this->actingAs($reader)->postJson($this->fieldsUrl(), ['key' => 'x1', 'type' => 'text', 'name' => ['ko' => '항목']])->assertForbidden();
    }

    /**
     * 「본인이 만든 게시판만」 범위의 관리자는 남의 게시판 항목을 보거나 고칠 수 없다.
     *
     * @scenario case=board_scope
     *
     * @effects scoped_admin_cannot_reach_other_board_fields, scoped_admin_manages_own_board_fields
     *
     * @return void 반환값 없음
     */
    public function test_scoped_admin_cannot_manage_fields_of_other_boards(): void
    {
        $admin = $this->boardAdmin();
        DB::table('permissions')->whereIn('identifier', ['sirsoft-board.boards.read', 'sirsoft-board.boards.update'])
            ->update(['resource_route_key' => 'board', 'owner_key' => 'created_by']);
        $permissionIds = DB::table('permissions')->whereIn('identifier', ['sirsoft-board.boards.read', 'sirsoft-board.boards.update'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->update(['scope_type' => 'self']);
        (new \ReflectionProperty(PermissionHelper::class, 'permissionCache'))->setValue(null, []);
        DB::table('boards')->where('id', $this->board->id)->update(['created_by' => null]);
        $admin = User::find($admin->id);

        $this->forgetPostFieldMemo();
        $this->actingAs($admin)->getJson($this->fieldsUrl())->assertNotFound();
        $this->createField($admin)->assertNotFound();

        DB::table('boards')->where('id', $this->board->id)->update(['created_by' => $admin->id]);
        $this->createField($admin)->assertStatus(201);
    }

    /**
     * 주소 유형, 중복 금지, 개수 상한을 넘는 항목은 받지 않는다.
     *
     * @scenario case=limits
     *
     * @effects unsupported_type_rejected, unique_constraint_prohibited, field_count_limit_enforced, list_column_limit_enforced
     *
     * @return void 반환값 없음
     */
    public function test_limits_are_enforced_by_the_api(): void
    {
        $admin = $this->boardAdmin();

        $this->createField($admin, ['type' => 'address'])->assertStatus(422)->assertJsonValidationErrors(['type']);
        $this->createField($admin, ['type' => 'text', 'constraints' => ['unique' => true]])->assertStatus(422)->assertJsonValidationErrors(['constraints.unique']);

        // 목록 표시는 세 개까지 — 추가와 수정 모두 막고, 이미 켠 항목의 다른 수정은 막지 않는다
        foreach (['a1', 'a2', 'a3'] as $key) {
            $this->createField($admin, ['key' => $key, 'type' => 'text', 'admin_list_column' => true])->assertStatus(201);
        }
        $this->createField($admin, ['key' => 'a4', 'type' => 'text', 'admin_list_column' => true])
            ->assertStatus(422)
            ->assertJsonPath('errors.admin_list_column.0', '글 목록에는 항목을 3개까지 보일 수 있습니다.');
        $fourth = $this->createField($admin, ['key' => 'a4', 'type' => 'text'])->assertStatus(201)->json('data.field.id');
        $this->forgetPostFieldMemo();
        $this->actingAs($admin)->putJson($this->fieldsUrl(suffix: "/{$fourth}"), ['admin_list_column' => true])
            ->assertStatus(422)->assertJsonValidationErrors(['admin_list_column']);
        $first = DB::table('field_definitions')->where('field_set', PostFields::setKey($this->board))->where('key', 'a1')->value('id');
        $this->actingAs($admin)->putJson($this->fieldsUrl(suffix: "/{$first}"), ['admin_list_column' => true, 'required' => true])->assertOk();

        // 게시판당 스무 개까지
        for ($i = 5; $i <= 20; $i++) {
            $this->definePostField("a{$i}", 'text');
        }
        $this->createField($admin, ['key' => 'a21', 'type' => 'text'])
            ->assertStatus(422)
            ->assertJsonPath('errors.key.0', '글 추가 항목은 게시판마다 20개까지 만들 수 있습니다.');
    }

    /**
     * 유형은 만든 뒤 바꿀 수 없다 (보내도 무시한다).
     *
     * @scenario case=type_is_fixed
     *
     * @effects type_change_is_ignored
     *
     * @return void 반환값 없음
     */
    public function test_type_cannot_be_changed_after_creation(): void
    {
        $admin = $this->boardAdmin();
        $id = $this->createField($admin)->json('data.field.id');
        $this->forgetPostFieldMemo();

        $this->actingAs($admin)->putJson($this->fieldsUrl(suffix: "/{$id}"), ['type' => 'text', 'name' => ['ko' => '행사 날짜']])
            ->assertOk()->assertJsonPath('data.field.type', 'date');
        $this->assertSame('date', DB::table('field_definitions')->where('id', $id)->value('type'));
    }
}
