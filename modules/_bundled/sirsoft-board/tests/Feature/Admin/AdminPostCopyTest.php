<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Sirsoft\Board\Fields\GuestAuthorFields;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Services\AttachmentService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostRelocation;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 복사 — 복사본은 원본과 독립이고, 반응·스크랩·조회수·신고는 0 에서 시작한다
 */
#[Group('board')]
class AdminPostCopyTest extends BoardTestCase
{
    use BuildsPostRelocation;

    /**
     * 두 게시판과 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareRelocation();
    }

    /**
     * 대상 게시판의 원글 복사본을 반환합니다.
     *
     * @return Post 복사본
     */
    private function copied(): Post
    {
        return Post::where('board_id', $this->target->id)->whereNull('parent_id')->sole();
    }

    /**
     * 살아 있는 답변·댓글·첨부·링크가 복사되고 부모 연결이 복사본 안에서 닫힌다.
     *
     * @scenario case=copy_bundle
     *
     * @effects relocate_copy_starts_counters_at_zero, relocate_copy_is_not_a_new_post
     *
     * @return void 반환값 없음
     */
    public function test_copy_duplicates_the_living_bundle_with_closed_parents(): void
    {
        $seed = $this->seedBundle(['is_notice' => true]);
        $source = Post::findOrFail($seed['root']);
        $this->assertTrue((bool) $source->is_notice);
        $created = $this->spyHook('sirsoft-board.post.after_create');

        $this->relocate('copy', [$seed['root']])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);

        $copy = $this->copied();
        $this->assertNotSame($seed['root'], $copy->id);
        $this->assertTrue((bool) $copy->is_notice, '공지는 공지로 복사된다');
        $this->assertSame(
            [$source->title, $source->user_id, (string) $source->created_at, (string) $source->updated_at],
            [$copy->title, $copy->user_id, (string) $copy->created_at, (string) $copy->updated_at],
        );
        $this->assertSame([0, 0, null, 1, 2, 1], [$copy->view_count, $copy->scrap_count, $copy->reaction_counts, $copy->replies_count, $copy->comments_count, $copy->attachments_count]);

        $replies = DB::table('board_posts')->where('board_id', $this->target->id)->whereNotNull('parent_id')->pluck('parent_id')->all();
        $this->assertSame([$copy->id], $replies, '삭제된 답변은 빠지고 부모는 복사본이다');
        $comments = DB::table('board_comments')->where('board_id', $this->target->id)->orderBy('id')->get();
        $this->assertCount(2, $comments);
        $this->assertSame([$copy->id, $copy->id], $comments->pluck('post_id')->all());
        $this->assertSame($comments[0]->id, $comments[1]->parent_id);
        $this->assertSame(1, $comments[0]->replies_count);

        foreach (['board_reactions', 'board_post_scraps', 'boards_reports', 'board_new'] as $table) {
            $this->assertSame(0, DB::table($table)->where('board_id', $this->target->id)->count(), "{$table} 은 복사하지 않는다");
        }
        $this->assertSame(0, (int) DB::table('board_post_links')->where('post_id', $copy->id)->value('click_count'));
        $this->assertCount(0, $created, '복사본은 새 글이 아니다 — 새 글 알림이 걸린 훅을 발화하지 않는다');
        $this->assertSame($seed['root'], (int) DB::table('board_post_relocations')->where('post_id', $copy->id)->value('source_post_id'));
        $this->assertSame(0, DB::table('board_post_relocations')->where('post_id', $seed['root'])->count(), '원본에는 기록이 생기지 않는다');
        $this->assertSame([1, 2], array_values((array) DB::table('boards')->where('id', $this->target->id)->first(['posts_count', 'comments_count'])));
    }

    /**
     * 복사본 첨부를 지워도 원본 파일과 행이 남는다.
     *
     * @scenario case=copy_attachment_deleted
     *
     * @effects relocate_copy_is_independent
     *
     * @return void 반환값 없음
     */
    public function test_deleting_the_copied_attachment_keeps_the_original(): void
    {
        $seed = $this->seedBundle();
        $this->relocate('copy', [$seed['root']])->assertOk();

        $copy = $this->copied();
        $file = $copy->attachments()->sole();
        $this->assertNotSame($seed['file']->hash, $file->hash);
        $this->assertStringStartsWith($this->target->slug.'/', $file->path);
        $this->assertSame(['파일 설명', 0], [$file->description, (int) $file->download_count]);
        $this->assertSame('data-'.$seed['file']->id, Storage::disk('modules')->get($this->diskPath($file->path)));
        $media = $copy->contentMedia()->sole();
        $this->assertStringContainsString("/boards/{$this->target->slug}/content-media/{$media->hash}", $copy->content);
        $this->assertStringNotContainsString($seed['media']->hash, $copy->content);

        app(AttachmentService::class)->purgeByPostIds([$copy->id]);

        $this->assertFalse(Storage::disk('modules')->exists($this->diskPath($file->path)));
        $this->assertTrue(Storage::disk('modules')->exists($this->diskPath($seed['file']->path)));
        $this->assertSame(1, DB::table('board_attachments')->where('id', $seed['file']->id)->whereNull('deleted_at')->count());
        $this->assertSame(1, (int) DB::table('board_posts')->where('id', $seed['root'])->value('attachments_count'));
    }

    /**
     * 대상 두 곳에 각각 독립된 복사본이 생긴다.
     *
     * @scenario case=copy_many_targets
     *
     * @effects relocate_copy_is_independent
     *
     * @return void 반환값 없음
     */
    public function test_copy_to_two_boards_makes_two_independent_copies(): void
    {
        $seed = $this->seedBundle();
        $second = $this->relocationBoard($this->board->slug.'-to2');
        $user = $this->createAdminUser(array_map(fn ($slug) => "sirsoft-board.{$slug}.admin.manage", [$this->board->slug, $this->target->slug, $second->slug]));

        $this->relocate('copy', [$seed['root']], [['board_id' => $this->target->id], ['board_id' => $second->id]], $user)
            ->assertOk()->assertJsonPath('data.targets.0.affected_count', 1)->assertJsonPath('data.targets.1.affected_count', 1);

        $hashes = DB::table('board_attachments')->whereIn('board_id', [$this->board->id, $this->target->id, $second->id])->pluck('hash');
        $this->assertCount(6, $hashes);
        $this->assertCount(6, $hashes->unique());
        $this->assertSame($this->board->id, (int) DB::table('board_posts')->where('id', $seed['root'])->value('board_id'));
    }

    /**
     * 비회원 글의 이름·비밀번호·작성자 항목 값이 복사본에도 있다.
     *
     * @scenario case=copy_guest_post
     *
     * @effects relocate_copy_keeps_guest_author_values
     *
     * @return void 반환값 없음
     */
    public function test_copy_keeps_guest_author_identity_and_values(): void
    {
        $postId = $this->createTestPost(['author_name' => '손님', 'password' => 'hash-value']);
        DB::table('field_definitions')->where('key', 'relocate_note')->delete();
        $definition = DB::table('field_definitions')->insertGetId(['field_set' => GuestAuthorFields::SET, 'key' => 'relocate_note', 'type' => 'text',
            'name' => json_encode(['ko' => '메모']), 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('field_values')->insert(['field_definition_id' => $definition, 'owner_type' => 'board_post', 'owner_id' => $postId,
            'value_text' => '남긴 말', 'value_index' => '남긴 말', 'unique_key' => 'only-one', 'created_at' => now(), 'updated_at' => now()]);
        $this->app->forgetScopedInstances();

        $this->relocate('copy', [$postId])->assertOk()->assertJsonPath('data.targets.0.affected_count', 1);

        $copy = $this->copied();
        $this->assertSame(['손님', 'hash-value'], [$copy->author_name, $copy->password]);
        $value = DB::table('field_values')->where('owner_type', 'board_post')->where('owner_id', $copy->id)->first();
        $this->assertSame(['남긴 말', null], [$value?->value_text, $value?->unique_key], '중복을 막는 값은 원본이 쥐고 있다');

        DB::table('field_values')->where('field_definition_id', $definition)->delete();
        DB::table('field_definitions')->where('id', $definition)->delete();
    }

    /**
     * 블라인드 글은 상태와 블라인드 사유 한 줄만 가지고 복사된다.
     *
     * @scenario case=copy_blinded_post
     *
     * @effects relocate_copy_keeps_blind_state
     *
     * @return void 반환값 없음
     */
    public function test_blinded_post_keeps_state_and_only_the_blind_reason(): void
    {
        $postId = $this->createTestPost(['status' => 'blinded', 'action_logs' => json_encode([['action' => 'restore', 'reason' => '옛 이력'], ['action' => 'blind', 'reason' => '광고']])]);

        $this->relocate('copy', [$postId])->assertOk();

        $copy = $this->copied();
        $this->assertSame('blinded', $copy->status->value);
        $this->assertSame([['action' => 'blind', 'reason' => '광고']], $copy->action_logs);
    }
}
