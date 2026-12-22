<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Listeners\BoardNotificationDataListener;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Models\Report;
use Modules\Sirsoft\Board\Models\ReportLog;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 댓글 조회 범위(본인 댓글만)와 노출 차단이 글 상세 밖의 경로에서도 지켜지는지 검증합니다.
 *
 * 열람자는 글 읽기는 전체, 댓글 조회는 「본인만」인 회원이다. 글 상세의 댓글 목록에는 남의 댓글이 없는데 새글 모음·내 반응·
 * 내 신고·알림·검색에는 본문이 나가던 경로를 잰다. 내 댓글은 그대로 보이는지(대조군)를 함께 잰다.
 *
 * @scenario board-list-read-split
 */
class CommentReadScopeTest extends BoardTestCase
{
    /** 남의 댓글에만 있는 문장 */
    private const OTHER_BODY = '남의댓글본문문장';

    /** 내 댓글에만 있는 문장 */
    private const OWN_BODY = '내댓글본문문장';

    private User $viewer;

    private User $other;

    private int $postId;

    private int $otherCommentId;

    private int $ownCommentId;

    /**
     * 글 하나와 남의 댓글·내 댓글을 만들고 댓글 조회 범위를 「본인만」으로 둡니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->updateBoardSettings(['use_comment' => true, 'use_reaction' => true, 'use_comment_reaction' => true, 'use_report' => true]);
        $this->viewer = $this->createUser();
        $this->other = $this->createUser();
        $this->postId = $this->createTestPost(['title' => '범위 시험 글', 'user_id' => $this->other->id, 'author_name' => null]);
        $this->otherCommentId = $this->createTestComment($this->postId, ['content' => self::OTHER_BODY, 'user_id' => $this->other->id, 'author_name' => null]);
        $this->ownCommentId = $this->createTestComment($this->postId, ['content' => self::OWN_BODY, 'user_id' => $this->viewer->id, 'author_name' => null]);

        $this->grant(['posts.list' => null, 'posts.read' => null, 'comments.read' => 'self']);
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키와 범위로 바꿉니다.
     *
     * @param  array<string, string|null>  $keys  권한 키 => 범위
     * @return void 반환값 없음
     */
    private function grant(array $keys): void
    {
        $role = Role::where('identifier', 'user')->firstOrFail();
        $role->permissions()->detach($role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id'));

        foreach ($keys as $key => $scope) {
            $permission = Permission::updateOrCreate(['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"], [
                'name' => ['ko' => $key, 'en' => $key],
                'type' => 'user',
                'resource_route_key' => str_starts_with($key, 'comments.') ? 'comment' : 'post',
                'owner_key' => 'user_id',
            ]);
            $role->permissions()->syncWithoutDetaching([$permission->id => ['scope_type' => $scope]]);
        }

        $this->resetPermissionMiddlewareCache();
        PermissionHelper::clearPermissionScopeCache();
        $this->viewer->flushPermissionCaches();
    }

    /**
     * 새글 모음의 댓글 행 본문 미리보기는 댓글 조회 범위를 따른다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects comment_body_follows_comment_scope
     *
     * @return void 반환값 없음
     */
    public function test_board_new_hides_comment_outside_comment_scope(): void
    {
        $repo = app(BoardNewRepositoryInterface::class);
        foreach ([$this->otherCommentId => $this->other, $this->ownCommentId => $this->viewer] as $id => $user) {
            $repo->record(Comment::class, $id, (int) $this->board->id, (int) $user->id, now());
        }

        $rows = collect($this->actingAs($this->viewer, 'sanctum')
            ->getJson('/api/modules/sirsoft-board/boards/new?board='.$this->board->slug)->assertOk()->json('data.data'))->keyBy('target_id');

        $this->assertSame('', $rows[$this->otherCommentId]['content_preview']);
        $this->assertStringContainsString(self::OWN_BODY, (string) $rows[$this->ownCommentId]['content_preview']);
    }

    /**
     * 「내 반응」의 댓글 발췌와 본문 검색은 댓글 조회 범위를 따른다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects comment_body_follows_comment_scope, comment_body_search_follows_comment_scope
     *
     * @return void 반환값 없음
     */
    public function test_my_reactions_excerpt_and_search_follow_comment_scope(): void
    {
        $typeId = (int) (DB::table('board_reaction_types')->value('id') ?? DB::table('board_reaction_types')->insertGetId([
            'code' => 'like', 'name' => json_encode(['ko' => '좋아요']), 'icon' => 'heart', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]));
        foreach ([$this->otherCommentId, $this->ownCommentId] as $commentId) {
            DB::table('board_reactions')->insert([
                'board_id' => $this->board->id, 'target_type' => 'comment', 'target_id' => $commentId,
                'user_id' => $this->viewer->id, 'reaction_type_id' => $typeId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $url = '/api/modules/sirsoft-board/me/reactions?target_type=comment';

        $all = $this->actingAs($this->viewer, 'sanctum')->getJson($url)->assertOk();
        $this->assertCount(2, $all->json('data.data'), '행은 목록 판정으로 모두 실린다');
        $body = json_encode($all->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString(self::OTHER_BODY, $body);
        $this->assertStringContainsString(self::OWN_BODY, $body);

        $search = fn (string $q) => $this->actingAs($this->viewer, 'sanctum')
            ->getJson($url.'&search_field=title_content&search='.urlencode($q))->assertOk()->json('data.data');
        $this->assertCount(0, $search(self::OTHER_BODY), '볼 수 없는 댓글을 본문 검색으로 맞혀 볼 수 없다');
        $this->assertCount(1, $search(self::OWN_BODY));
    }

    /**
     * 「내 신고」의 댓글 발췌는 댓글 조회 범위를 따른다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects comment_body_follows_comment_scope
     *
     * @return void 반환값 없음
     */
    public function test_my_report_excerpt_follows_comment_scope(): void
    {
        $report = Report::factory()->create(['board_id' => $this->board->id, 'target_type' => 'comment', 'target_id' => $this->otherCommentId]);
        ReportLog::factory()->create([
            'report_id' => $report->id, 'reporter_id' => $this->viewer->id,
            'snapshot' => ['board_name' => '게시판', 'title' => '범위 시험 글', 'content' => self::OTHER_BODY, 'content_mode' => 'text', 'author_name' => '작성자'],
        ]);
        $row = fn () => $this->actingAs($this->viewer, 'sanctum')->getJson('/api/modules/sirsoft-board/me/reports')->assertOk()->json('data.data.0');

        $this->assertNull($row()['excerpt']);

        $this->grant(['posts.list' => null, 'posts.read' => null, 'comments.read' => null]);
        $this->assertSame(self::OTHER_BODY, $row()['excerpt'], '댓글 조회가 전체면 그대로 보인다');
    }

    /**
     * 알림의 댓글 본문도 받는 사람의 댓글 조회 범위를 따르고, 가린 문구와 게시판 이름은 받는 사람 언어로 고를 수 있게 언어별로 싣는다.
     *
     * @scenario actor=self_scope, list=granted, read=granted, access=denied
     *
     * @effects comment_body_follows_comment_scope, notification_texts_follow_recipient_locale
     *
     * @return void 반환값 없음
     */
    public function test_notification_masks_comment_outside_scope_with_localized_text(): void
    {
        DB::table('board_user_notification_settings')->insert([
            'user_id' => $this->viewer->id, 'notify_post_complete' => true, 'notify_post_reply' => true,
            'notify_comment' => true, 'notify_reply_comment' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->updateBoardSettings(['notify_author' => true, 'name' => ['ko' => '자유', 'en' => 'Free']]);
        $post = Post::findOrFail($this->createTestPost(['user_id' => $this->viewer->id, 'title' => '내 글']));
        $comment = Comment::findOrFail($this->createTestComment($post->id, ['user_id' => $this->other->id, 'content' => self::OTHER_BODY]));

        $extract = fn () => app(BoardNotificationDataListener::class)->extractData([], 'new_comment', [$comment->fresh(), $this->board->slug])['data'];
        $hidden = $extract();
        $this->assertSame(__('sirsoft-board::messages.notification_content_hidden', [], 'ko'), $hidden['comment_content']['ko']);
        $this->assertSame(__('sirsoft-board::messages.notification_content_hidden', [], 'en'), $hidden['comment_content']['en']);
        $this->assertSame(['ko' => '자유', 'en' => 'Free'], $hidden['board_name']);

        $this->grant(['posts.list' => null, 'posts.read' => null, 'comments.read' => null]);
        $post->user->flushPermissionCaches();
        $this->assertSame(self::OTHER_BODY, $extract()['comment_content']);
    }

    /**
     * 목록 보기만 있으면 목록 행에 작성자 서명을 싣지 않는다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects list_row_signature_needs_read
     *
     * @return void 반환값 없음
     */
    public function test_list_row_signature_needs_post_read(): void
    {
        $this->updateBoardSettings(['use_signature' => true]);
        $this->other->forceFill(['signature' => '서명글자'])->save();
        $signature = fn () => $this->actingAs($this->viewer, 'sanctum')
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts")->assertOk()->json('data.data.0.author.signature');

        $this->assertSame('서명글자', $signature());

        $this->splitMirrorPaused = true;
        $this->grant(['posts.list' => null]);
        $this->assertNull($signature());
    }

    /**
     * 「내 댓글」의 원글 제목 검색은 제목을 가린 블라인드 글을 찾아내지 않는다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects my_comments_title_search_skips_blinded_posts
     *
     * @return void 반환값 없음
     */
    public function test_my_comments_title_search_skips_blinded_post_titles(): void
    {
        $count = fn () => count($this->actingAs($this->viewer, 'sanctum')
            ->getJson('/api/modules/sirsoft-board/me/my-comments?search_field=post_title&search='.urlencode('범위 시험'))->assertOk()->json('data.data'));

        $this->assertSame(1, $count());
        DB::table('board_posts')->where('id', $this->postId)->update(['status' => 'blinded']);
        $this->assertSame(0, $count());
    }

    /**
     * 「사용 안 함」 게시판은 댓글 목록과 첨부 내려받기도 404 다 (첨부는 관리자 내려받기 권한이 있으면 열린다).
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects inactive_board_blocks_comments_and_attachments
     *
     * @return void 반환값 없음
     */
    public function test_inactive_board_blocks_comments_and_attachments(): void
    {
        $this->grant(['posts.list' => null, 'posts.read' => null, 'comments.read' => null, 'attachments.download' => null]);
        DB::table('board_attachments')->insert([
            'board_id' => $this->board->id, 'post_id' => $this->postId, 'hash' => 'inactive0001', 'original_filename' => 'a.txt', 'stored_filename' => 'a.txt',
            'disk' => 'local', 'path' => 'inactive-board/none.txt', 'mime_type' => 'text/plain', 'size' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}";
        $this->actingAs($this->viewer, 'sanctum')->getJson("{$base}/posts/{$this->postId}/comments")->assertOk();

        $this->updateBoardSettings(['is_active' => false]);
        $message = __('sirsoft-board::messages.boards.not_found');
        $this->actingAs($this->viewer, 'sanctum')->getJson("{$base}/posts/{$this->postId}/comments")->assertStatus(404)->assertJsonPath('message', $message);
        $this->actingAs($this->viewer, 'sanctum')->getJson("{$base}/attachment/inactive0001")->assertStatus(404)->assertJsonPath('message', $message);
    }

    /**
     * 수정 폼 부가 정보(form-meta)는 지워진 글·블라인드 글에서 404 다 — 첨부 목록을 싣지 않는다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects form_meta_blocks_unavailable_post
     *
     * @return void 반환값 없음
     */
    public function test_form_meta_is_not_found_for_blinded_and_deleted_post(): void
    {
        $this->grant(['posts.list' => null, 'posts.read' => null, 'posts.write' => null]);
        $own = $this->createTestPost(['user_id' => $this->viewer->id, 'title' => '내 글']);
        $status = fn () => $this->actingAs($this->viewer, 'sanctum')
            ->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/form-meta?post_id={$own}")->status();

        $this->assertSame(200, $status());
        DB::table('board_posts')->where('id', $own)->update(['status' => 'blinded']);
        $this->assertSame(404, $status());
        DB::table('board_posts')->where('id', $own)->update(['status' => 'published', 'deleted_at' => now()]);
        $this->assertSame(404, $status());
    }
}
