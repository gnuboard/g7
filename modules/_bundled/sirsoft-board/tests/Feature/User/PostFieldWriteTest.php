<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 작성과 수정에서 글 추가 항목의 검증과 저장
 *
 * 회원, 비회원, 관리자, 답변글이 같은 규칙을 쓰고, 수정 때 보내지 않은 항목은 그대로 남는다.
 *
 * @scenario-manifest tests/scenarios/board-post-fields.yaml
 */
#[Group('board')]
#[Group('fields')]
class PostFieldWriteTest extends BoardTestCase
{
    use BuildsPostFields;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-write';
    }

    /**
     * 항목을 비우고 회원과 비회원이 글을 쓸 수 있는 게시판으로 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
        $this->updateBoardSettings(['min_title_length' => 2, 'min_content_length' => 2, 'use_reply' => true, 'guest_author_fields' => null]);
        $this->setGuestPermissions(['posts.read', 'posts.write']);
        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
    }

    /**
     * 글쓰기 본문을 만듭니다.
     *
     * @param  array<string, mixed>  $extra  더할 값
     * @return array<string, mixed> 본문
     */
    private function body(array $extra = []): array
    {
        return array_merge(['title' => '행사 안내 글', 'content' => '본문입니다.'], $extra);
    }

    /**
     * 글 하나의 값 행을 비교용 글자로 읽습니다.
     *
     * @param  int  $postId  글 ID
     * @return string 값 행 전체 (JSON)
     */
    private function rawValues(int $postId): string
    {
        return DB::table('field_values')
            ->where('owner_type', 'board_post')
            ->where('owner_id', $postId)
            ->orderBy('field_definition_id')
            ->get(['field_definition_id', 'value_text', 'value_index', 'value_number', 'value_date', 'value_date_end', 'value_json'])
            ->toJson();
    }

    /**
     * 회원 글, 비회원 글, 답변글이 모두 항목 값을 저장한다.
     *
     * @scenario case=author_kinds
     *
     * @effects member_post_stores_values, guest_post_stores_values, reply_stores_values, unknown_keys_are_ignored
     *
     * @return void 반환값 없음
     */
    public function test_member_guest_and_reply_posts_store_values(): void
    {
        $this->defineEventFields();
        $fields = ['event_date' => '2026-12-25', 'region' => 'seoul', 'fee' => '10000', 'no_such' => 'x'];

        $member = $this->createUser();
        $response = $this->actingAs($member)->postJson($this->postsUrl(), $this->body(['post_fields' => $fields]))->assertStatus(201);
        $postId = (int) $response->json('data.id');
        $this->assertSame(['event_date' => '2026-12-25', 'region' => 'seoul', 'fee' => '10000'], $this->storedPostFields($postId));
        $this->assertSame(['2026-12-25', '서울', '10,000 원'], array_column($response->json('data.extra_fields'), 'display_value'));
        $this->assertArrayNotHasKey('post_fields', Post::find($postId)->getAttributes());

        $reply = $this->actingAs($member)->postJson($this->postsUrl(), $this->body(['parent_id' => $postId, 'post_fields' => ['region' => 'busan']]))->assertStatus(201);
        $this->assertSame(['region' => 'busan'], $this->storedPostFields((int) $reply->json('data.id')));

        $this->app['auth']->forgetGuards();
        $guest = $this->postJson($this->postsUrl(), $this->body(['author_name' => '손님', 'password' => 'guest-1234', 'post_fields' => ['fee' => 500]]))->assertStatus(201);
        $this->assertSame(['fee' => '500'], $this->storedPostFields((int) $guest->json('data.id')));
    }

    /**
     * 관리자 글쓰기와 수정에도 같은 규칙과 저장이 걸린다.
     *
     * @scenario case=admin_write
     *
     * @effects admin_post_requires_fields, admin_post_stores_values, admin_update_changes_value, admin_form_data_carries_values
     *
     * @return void 반환값 없음
     */
    public function test_admin_write_uses_the_same_rules(): void
    {
        $this->definePostField('event_date', 'date', ['required' => true]);
        $slug = $this->board->slug;
        $admin = $this->createAdminUser(array_map(fn ($key) => "sirsoft-board.{$slug}.{$key}", ['admin.posts.read', 'admin.posts.write', 'admin.manage']));
        $this->resetPermissionMiddlewareCache();
        $url = "/api/modules/sirsoft-board/admin/board/{$slug}/posts";

        $this->actingAs($admin)->postJson($url, $this->body())->assertStatus(422)->assertJsonValidationErrors(['post_fields.event_date']);
        $id = (int) $this->actingAs($admin)->postJson($url, $this->body(['post_fields' => ['event_date' => '2026-12-25']]))->assertStatus(201)->json('data.id');
        $this->actingAs($admin)->putJson("{$url}/{$id}", $this->body(['post_fields' => ['event_date' => '2027-01-01']]))->assertOk();
        $this->assertSame(['event_date' => '2027-01-01'], $this->storedPostFields($id));

        $form = $this->actingAs($admin)->getJson("{$url}/form-data?post_id={$id}")->assertOk();
        $this->assertSame(['event_date' => '2027-01-01'], $form->json('data.post_field_values'));
    }

    /**
     * 필수와 형식 오류는 항목별 422 이고, 문구에 필드 키가 보이지 않는다.
     *
     * @scenario case=validation
     *
     * @effects required_missing_is_422, message_uses_field_name, number_format_error, date_format_error, option_error, url_scheme_error, operator_regex_message
     *
     * @return void 반환값 없음
     */
    public function test_validation_errors_name_the_field(): void
    {
        $this->defineEventFields();
        $this->definePostField('site', 'url');
        $this->definePostField('code', 'text', ['constraints' => ['regex' => '/^[A-Z]{2}$/', 'regex_message' => ['ko' => '대문자 두 글자로 적어 주세요.'], 'max_length' => 5]]);
        DB::table('field_definitions')->where('key', 'event_date')->update(['required' => true]);
        DB::table('field_definitions')->where('key', 'region')->update(['constraints' => json_encode(new \stdClass)]);
        $this->forgetPostFieldMemo();
        $this->actingAs($this->createUser());

        $missing = $this->postJson($this->postsUrl(), $this->body())->assertStatus(422)->assertJsonValidationErrors(['post_fields.event_date']);
        $message = $missing->json('errors')['post_fields.event_date'][0];
        $this->assertStringContainsString('행사일', $message);
        $this->assertStringNotContainsString('post_fields', $message);
        $this->assertStringNotContainsString('event_date', $message);

        $bad = $this->postJson($this->postsUrl(), $this->body(['post_fields' => [
            'event_date' => '내일', 'region' => 'jeju', 'fee' => '만원', 'site' => 'javascript:alert(1)', 'code' => 'a',
        ]]))->assertStatus(422);
        $errors = $bad->json('errors');
        foreach (['event_date', 'region', 'fee', 'site', 'code'] as $key) {
            $this->assertArrayHasKey("post_fields.{$key}", $errors);
            $this->assertStringNotContainsString('post_fields', $errors["post_fields.{$key}"][0]);
        }
        $this->assertSame('대문자 두 글자로 적어 주세요.', $errors['post_fields.code'][0]);
        $this->assertSame(0, Post::where('board_id', $this->board->id)->count());
    }

    /**
     * 유형 열두 개의 값이 저장되고, 폼이 받은 값을 그대로 다시 보내도 바뀌지 않는다.
     *
     * @scenario case=all_types
     *
     * @effects every_type_round_trips
     *
     * @return void 반환값 없음
     */
    public function test_every_type_round_trips(): void
    {
        $options = ['options' => [['value' => 'a', 'label' => ['ko' => '가']], ['value' => 'b', 'label' => ['ko' => '나']]]];
        $values = [
            'text' => ['한 줄', '한 줄'],
            'textarea' => ["첫 줄\n둘째 줄", "첫 줄\n둘째 줄"],
            'number' => [1234, '1,234'],
            'boolean' => [false, '아니오'],
            'date' => ['2026-12-25', '2026-12-25'],
            'datetime' => ['2026-12-25T10:30', null],
            'date_range' => [['start' => '2026-12-24', 'end' => '2026-12-26'], null],
            'phone' => ['010-1234-5678', null],
            'email' => ['a@example.com', 'a@example.com'],
            'url' => ['https://example.com/x', 'https://example.com/x'],
            'choice' => ['a', '가'],
            'multi_choice' => [['a', 'b'], '가, 나'],
        ];
        foreach (array_keys($values) as $type) {
            $this->definePostField('f_'.$type, $type, in_array($type, ['choice', 'multi_choice'], true) ? $options : []);
        }

        $input = [];
        foreach ($values as $type => [$value]) {
            $input['f_'.$type] = $value;
        }
        $this->actingAs($this->createUser());
        $created = $this->postJson($this->postsUrl(), $this->body(['post_fields' => $input]))->assertStatus(201);
        $rows = collect($created->json('data.extra_fields'))->keyBy('type');
        $this->assertCount(count($values), $rows);
        foreach ($values as $type => [, $display]) {
            $this->assertNotEmpty($rows[$type]['display_value'], $type);
            if ($display !== null) {
                $this->assertSame($display, $rows[$type]['display_value'], $type);
            }
        }

        $id = (int) $created->json('data.id');
        $before = $this->rawValues($id);
        $form = $this->getJson($this->postsUrl("/form-data?post_id={$id}"))->assertOk()->json('data.post_field_values');
        $this->assertCount(count($values), $form);
        $this->putJson($this->postsUrl("/{$id}"), $this->body(['post_fields' => $form]))->assertOk();
        $this->assertSame($before, $this->rawValues($id));
    }

    /**
     * 수정 때 보내지 않은 항목은 남고, 값이 없는 필수 항목은 채워야 저장된다.
     *
     * @scenario case=partial_update
     *
     * @effects unsent_field_is_kept, cleared_field_is_removed, stored_required_field_may_be_omitted, newly_required_field_must_be_filled
     *
     * @return void 반환값 없음
     */
    public function test_update_keeps_unsent_fields_and_rechecks_required(): void
    {
        $this->defineEventFields();
        $this->actingAs($this->createUser());
        $id = (int) $this->postJson($this->postsUrl(), $this->body(['post_fields' => ['event_date' => '2026-12-25', 'region' => 'seoul', 'fee' => 100]]))->assertStatus(201)->json('data.id');

        $this->putJson($this->postsUrl("/{$id}"), ['post_fields' => ['region' => 'busan', 'fee' => '']])->assertOk();
        $this->assertSame(['event_date' => '2026-12-25', 'region' => 'busan'], $this->storedPostFields($id));

        // 값이 있는 필수 항목은 빼고 보내도 되고(부분 수정), 비워 보내면 오류다
        DB::table('field_definitions')->where('key', 'event_date')->update(['required' => true]);
        $this->forgetPostFieldMemo();
        $this->putJson($this->postsUrl("/{$id}"), ['title' => '제목만 수정'])->assertOk();
        $this->putJson($this->postsUrl("/{$id}"), ['post_fields' => ['event_date' => '']])->assertStatus(422)->assertJsonValidationErrors(['post_fields.event_date']);

        // 나중에 추가한 필수 항목은 글을 고칠 때 채워야 한다
        $this->definePostField('memo', 'text', ['required' => true]);
        $this->putJson($this->postsUrl("/{$id}"), ['title' => '다시 수정'])->assertStatus(422)->assertJsonValidationErrors(['post_fields.memo']);
        $this->putJson($this->postsUrl("/{$id}"), ['title' => '다시 수정', 'post_fields' => ['memo' => '채움']])->assertOk();
        $this->assertSame(['event_date' => '2026-12-25', 'region' => 'busan', 'memo' => '채움'], $this->storedPostFields($id));
    }

    /**
     * 꺼 둔 항목의 입력은 무시하고, 항목이 없는 게시판은 종전과 같다.
     *
     * @scenario case=disabled_and_empty
     *
     * @effects disabled_field_input_is_ignored, board_without_fields_ignores_bundle, board_without_fields_returns_empty_lists
     *
     * @return void 반환값 없음
     */
    public function test_disabled_fields_and_boards_without_fields(): void
    {
        $this->actingAs($this->createUser());

        $plain = $this->postJson($this->postsUrl(), $this->body(['post_fields' => ['event_date' => '2026-12-25']]))->assertStatus(201);
        $this->assertSame([], $plain->json('data.extra_fields'));
        $this->assertSame(0, DB::table('field_values')->where('owner_type', 'board_post')->where('owner_id', $plain->json('data.id'))->count());

        $list = $this->getJson($this->postsUrl())->assertOk();
        $this->assertSame([], $list->json('data.board.settings.post_field_list'));
        $this->assertSame([], $list->json('data.board.settings.post_field_search'));
        $this->assertSame([], $list->json('data.data.0.extra_fields'));
        $meta = $this->getJson($this->postsUrl('/form-meta'))->assertOk();
        $this->assertSame([], $meta->json('data.board.post_fields'));

        $this->definePostField('memo', 'text', ['enabled' => false, 'required' => true]);
        $id = (int) $this->postJson($this->postsUrl(), $this->body(['post_fields' => ['memo' => '무시']]))->assertStatus(201)->json('data.id');
        $this->assertSame([], $this->storedPostFields($id));
    }

    /**
     * 「오늘부터」로 받은 날짜가 지난 뒤에도 글의 다른 내용을 고칠 수 있고, 오류 문구에 내부 표기가 보이지 않는다.
     *
     * @scenario case=partial_update
     *
     * @effects passed_relative_date_does_not_block_update, format_messages_are_readable
     *
     * @return void 반환값 없음
     */
    public function test_passed_relative_date_does_not_block_editing(): void
    {
        $this->definePostField('event_at', 'datetime', ['required' => true, 'constraints' => ['min' => 'today']]);
        $this->definePostField('etc', 'choice', ['options' => [['value' => 'a', 'label' => ['ko' => '가', 'en' => 'A']]], 'constraints' => ['allow_other' => true]]);
        $member = $this->createUser();
        $id = $this->postWithFields(['event_at' => '2020-01-01T09:30'], ['user_id' => $member->id]);
        $this->actingAs($member);

        // 화면은 값을 모두 다시 보낸다
        $this->putJson($this->postsUrl("/{$id}"), ['title' => '제목만 수정', 'post_fields' => ['event_at' => '2020-01-01T09:30', 'etc' => null]])->assertOk();
        $this->putJson($this->postsUrl("/{$id}"), ['post_fields' => ['event_at' => '2020-01-02T09:30']])
            ->assertStatus(422)->assertJsonValidationErrors(['post_fields.event_at']);

        $errors = $this->putJson($this->postsUrl("/{$id}"), ['post_fields' => ['event_at' => '2020/01/02', 'etc' => ['value' => '__other__', 'other' => str_repeat('가', 101)]]])
            ->assertStatus(422)->json('errors');
        $this->assertStringContainsString('event_at 이름', $errors['post_fields.event_at'][0]);
        $this->assertStringNotContainsString('Y-m-d', $errors['post_fields.event_at'][0]);
        $this->assertStringContainsString('etc 이름', $errors['post_fields.etc'][0], '「기타」 오류에 항목 이름이 없다');
    }
}
