<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 이동·복사 사전 점검과 대상 게시판 설정에 맞춘 조정 (분류·비밀글·추가 항목 값)
 */
#[Group('board')]
class AdminPostRelocatePreflightTest extends BoardTestCase
{
    use BuildsPostFields, BuildsPostRelocation;

    /**
     * 두 게시판과 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation(['categories' => ['잡담', '안내']]);
        $this->resetPostFields();
    }

    /**
     * 사전 점검은 처리될 수와 함께 가는 수를 알리고 DB 와 파일을 바꾸지 않는다.
     *
     * @scenario case=preflight
     *
     * @effects relocate_preflight_changes_nothing
     *
     * @return void 반환값 없음
     */
    public function test_preflight_reports_bundle_and_changes_nothing(): void
    {
        $seed = $this->seedBundle(['category' => '질문']);
        $files = Storage::disk('modules')->allFiles();

        $move = $this->relocatePreflight('move', [$seed['root']])->assertOk()->json('data.targets.0');
        $copy = $this->relocatePreflight('copy', [$seed['root']])->assertOk()->json('data.targets.0');

        $this->assertSame([1, ['replies' => 2, 'comments' => 3, 'attachments' => 2]], [$move['processable_count'], $move['bundle']]);
        $this->assertSame(['replies' => 1, 'comments' => 2, 'attachments' => 2], $copy['bundle'], '복사는 삭제된 것을 빼고 센다');
        $this->assertSame([['질문'], ['잡담', '안내']], [$move['missing_categories'], $move['target_categories']]);
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $this->target->id)->count());
        $this->assertSame(0, DB::table('board_post_relocations')->count());
        $this->assertSame($files, Storage::disk('modules')->allFiles());
    }

    /**
     * 설정이 맞지 않는 점을 코드별 글 수로 알린다.
     *
     * @scenario case=settings_mismatch
     *
     * @effects relocate_preflight_reports_warnings
     *
     * @return void 반환값 없음
     */
    public function test_warnings_count_mismatched_posts(): void
    {
        $seed = $this->seedBundle();
        $this->relocationFile($seed['root'], ['original_filename' => 'a.zip', 'size' => 2 * 1024 * 1024]);
        $codes = fn (array $attributes, string $action = 'move') => tap($this->target)->update($attributes)
            && ($rows = $this->relocatePreflight($action, [$seed['root']])->assertOk()->json('data.targets.0.warnings')) !== null
            ? array_column($rows, 'count', 'code') : [];

        $this->assertSame([], $codes(['max_file_count' => 2, 'allowed_extensions' => ['txt', 'zip']]), '맞는 설정이면 알림이 없다');
        $this->assertSame(['reply_depth_exceeded' => 2], $codes(['max_reply_depth' => 0]));
        DB::table('board_posts')->where('id', $seed['root'])->update(['category' => '질문']);
        $this->assertSame(['category_missing' => 1], $codes(['max_reply_depth' => 5, 'categories' => ['잡담']]));
        DB::table('board_posts')->where('id', $seed['root'])->update(['category' => null]);
        $this->assertSame(
            ['attachment_count_exceeded' => 1, 'attachment_size_exceeded' => 1, 'attachment_extension_not_allowed' => 1],
            $codes(['max_file_count' => 1, 'max_file_size' => 1, 'allowed_extensions' => ['txt']]),
        );
        $this->assertSame(
            ['file_upload_disabled' => 1, 'comments_disabled' => 2, 'replies_disabled' => 1, 'links_disabled' => 1, 'secret_forced' => 3, 'reactions_disabled' => 1, 'scraps_disabled' => 1, 'reports_disabled' => 1],
            $codes(['use_file_upload' => false, 'use_comment' => false, 'use_reply' => false, 'use_link' => false, 'use_reaction' => false, 'use_scrap' => false, 'use_report' => false, 'secret_mode' => 'always']),
        );
        $this->assertArrayNotHasKey('reactions_disabled', $codes([], 'copy'), '복사본은 반응이 0 이라 알릴 것이 없다');
        $this->assertSame(
            ['title_length' => 3, 'content_length' => 1],
            $codes(['use_file_upload' => true, 'use_comment' => true, 'use_reply' => true, 'use_link' => true, 'use_reaction' => true, 'use_scrap' => true, 'use_report' => true, 'secret_mode' => 'enabled',
                'max_file_count' => 5, 'max_file_size' => 10, 'allowed_extensions' => ['txt', 'zip'], 'max_title_length' => 5, 'min_title_length' => 3, 'max_content_length' => 50]),
        );
    }

    /**
     * 분류는 같은 이름이면 그대로, 없으면 고른 값이나 분류 없음으로 바뀐다.
     *
     * @scenario case=missing_category
     *
     * @effects relocate_resolves_missing_category
     *
     * @return void 반환값 없음
     */
    public function test_missing_category_follows_the_choice(): void
    {
        $same = $this->createTestPost(['category' => '잡담']);
        $dropped = $this->createTestPost(['category' => '질문']);
        $chosen = $this->createTestPost(['category' => '질문']);

        $this->relocate('move', [$same, $dropped])->assertOk();
        $this->relocate('move', [$chosen], [['board_id' => $this->target->id, 'missing_category' => '안내']])->assertOk();

        $this->assertSame(['잡담', null, '안내'], array_map(fn ($id) => DB::table('board_posts')->where('id', $id)->value('category'), [$same, $dropped, $chosen]));
    }

    /**
     * 모든 글이 비밀글인 게시판으로 옮기면 공개 글이 비밀글이 되고 수정 시각은 그대로다.
     *
     * @scenario case=always_secret_target
     *
     * @effects relocate_turns_posts_secret
     *
     * @return void 반환값 없음
     */
    public function test_always_secret_board_turns_posts_secret(): void
    {
        $this->target->update(['secret_mode' => 'always']);
        $id = $this->createTestPost(['updated_at' => '2026-01-01 00:00:00']);

        $this->relocate('move', [$id])->assertOk();

        $row = DB::table('board_posts')->where('id', $id)->first();
        $this->assertSame([1, '2026-01-01 00:00:00'], [(int) $row->is_secret, $row->updated_at]);
    }

    /**
     * 글 추가 항목 값은 키와 유형이 같은 항목에만 이어지고, 없는 항목의 값은 되돌려 놓으면 다시 보인다.
     *
     * @scenario case=extra_fields
     *
     * @effects relocate_carries_matching_extra_fields
     *
     * @return void 반환값 없음
     */
    public function test_extra_field_values_follow_matching_definitions(): void
    {
        $this->definePostField('place', 'text');
        $this->definePostField('only_here', 'text');
        $this->definePostField('fee', 'text');
        $this->definePostField('place', 'text', [], $this->target);
        $this->definePostField('fee', 'number', [], $this->target);
        $this->forgetPostFieldMemo();
        $id = $this->postWithFields(['place' => '서울', 'only_here' => '남는 값', 'fee' => '무료']);
        $values = fn (int $postId, $board) => array_column(app(PostFields::class)->valuesFor(collect([Post::findOrFail($postId)]), $board)[$postId] ?? [], 'value', 'key');

        $this->assertSame(1, array_column($this->relocatePreflight('move', [$id])->json('data.targets.0.warnings'), 'count', 'code')['fields_unavailable'] ?? null);

        $this->relocate('copy', [$id])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $copyId = (int) DB::table('board_posts')->where('board_id', $this->target->id)->value('id');
        $this->assertSame(['place' => '서울'], $values($copyId, $this->target));
        $this->assertSame(1, DB::table('field_values')->where('owner_type', PostFields::OWNER_POST)->where('owner_id', $copyId)->count(), '없는 항목의 값은 복사하지 않는다');

        $this->relocate('move', [$id])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->assertSame(['place' => '서울'], $values($id, $this->target));

        $this->actingAs($this->mover)->postJson("/api/modules/sirsoft-board/admin/board/{$this->target->slug}/posts/relocate", [
            'action' => 'move', 'ids' => [$id], 'targets' => [['board_id' => $this->board->id]],
        ])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->assertEqualsCanonicalizing(['place' => '서울', 'only_here' => '남는 값', 'fee' => '무료'], $values($id, $this->board));
        $this->resetPostFields();
    }

    /**
     * 같은 키가 다른 유형인 게시판에서는 항목 파일을 떼어 두고, 되돌아오면 도로 붙인다.
     *
     * @scenario case=mismatched_field_file
     *
     * @effects relocate_restores_detached_field_file
     *
     * @return void 반환값 없음
     */
    public function test_field_file_returns_after_a_board_with_another_type(): void
    {
        $seed = $this->seedBundle();
        $this->definePostField('doc', 'file');
        $this->definePostField('doc', 'text', [], $this->target);
        $this->forgetPostFieldMemo();
        DB::table('board_attachments')->where('id', $seed['file']->id)->update(['collection' => 'post_field', 'field_key' => 'doc']);
        $key = fn () => DB::table('board_attachments')->where('id', $seed['file']->id)->value('field_key');

        $this->relocate('move', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->assertNull($key());

        $this->actingAs($this->mover)->postJson("/api/modules/sirsoft-board/admin/board/{$this->target->slug}/posts/relocate", [
            'action' => 'move', 'ids' => [$seed['root']], 'targets' => [['board_id' => $this->board->id]],
        ])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->assertSame('doc', $key());
        $this->resetPostFields();
    }

    /**
     * 그 항목이 아예 없는 게시판을 거쳐 되돌아와도 항목 파일이 글 보기에 다시 보인다.
     *
     * @scenario case=field_file_round_trip
     *
     * @effects relocate_restores_detached_field_file
     *
     * @return void 반환값 없음
     */
    public function test_field_file_returns_after_a_board_without_the_field(): void
    {
        $seed = $this->seedBundle();
        $this->definePostField('doc', 'file');
        $this->forgetPostFieldMemo();
        DB::table('board_attachments')->where('id', $seed['file']->id)->update(['collection' => 'post_field', 'field_key' => 'doc', 'meta' => json_encode(['width' => 3])]);

        $this->relocate('move', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);
        $this->actingAs($this->mover)->postJson("/api/modules/sirsoft-board/admin/board/{$this->target->slug}/posts/relocate", [
            'action' => 'move', 'ids' => [$seed['root']], 'targets' => [['board_id' => $this->board->id]],
        ])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);

        $row = DB::table('board_attachments')->where('id', $seed['file']->id)->first(['field_key', 'meta']);
        $this->assertSame(['doc', ['width' => 3]], [$row->field_key, json_decode($row->meta, true)], '항목과 다른 메타가 처음 그대로다');
        $shown = app(PostFields::class)->valuesFor(collect([Post::findOrFail($seed['root'])]), $this->board)[$seed['root']] ?? [];
        $this->assertSame(['doc'], array_column($shown, 'key'));
        $this->resetPostFields();
    }

    /**
     * 원 게시판에서 꺼 둔 항목의 파일도 같은 항목이 있는 게시판으로 옮기면 그 항목에 이어진다.
     *
     * @scenario case=disabled_field_file
     *
     * @effects relocate_restores_detached_field_file
     *
     * @return void 반환값 없음
     */
    public function test_field_file_of_a_disabled_field_stays_attached(): void
    {
        $seed = $this->seedBundle();
        $this->definePostField('doc', 'file', ['enabled' => false]);
        $this->definePostField('doc', 'file', [], $this->target);
        $this->forgetPostFieldMemo();
        DB::table('board_attachments')->where('id', $seed['file']->id)->update(['collection' => 'post_field', 'field_key' => 'doc']);

        $this->relocate('move', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);

        $this->assertSame('doc', DB::table('board_attachments')->where('id', $seed['file']->id)->value('field_key'));
        $this->resetPostFields();
    }
}
