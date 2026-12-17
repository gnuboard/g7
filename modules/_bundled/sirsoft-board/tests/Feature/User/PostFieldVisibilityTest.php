<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글 추가 항목 값이 본문과 같은 사람에게만 보이는지
 *
 * 상세, 목록, 수정 폼의 응답에서 비밀글, 블라인드, 삭제 글의 값을 보는 사람마다 확인하고, 목록의 값 조회가 쪽마다 한 번인지 본다.
 *
 * @scenario-manifest tests/scenarios/board-post-fields.yaml
 */
#[Group('board')]
#[Group('fields')]
class PostFieldVisibilityTest extends BoardTestCase
{
    use BuildsPostFields;

    private const FIELDS = ['event_date' => '2026-12-25', 'region' => 'seoul'];

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-visibility';
    }

    /**
     * 행사 항목 세 개와 목록에 보이지 않는 항목 하나로 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
        $this->updateBoardSettings(['secret_mode' => 'enabled', 'use_reply' => true]);
        $this->setGuestPermissions(['posts.read', 'posts.write']);
        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
        $this->defineEventFields();
        $this->definePostField('detail', 'textarea');
    }

    /**
     * 보는 사람을 정해 상세 응답에 실린 항목 키를 읽습니다.
     *
     * @param  int  $postId  글 ID
     * @param  User|null  $viewer  보는 사람 (비회원 null)
     * @return array<int, string> 실린 항목 키
     */
    private function detailKeys(int $postId, ?User $viewer = null): array
    {
        $this->app['auth']->forgetGuards();
        $request = $viewer === null ? $this : $this->actingAs($viewer);

        return array_column($request->getJson($this->postsUrl("/{$postId}"))->assertOk()->json('data.extra_fields'), 'key');
    }

    /**
     * 목록 응답에서 한 글의 값을 읽습니다.
     *
     * @param  int  $postId  글 ID
     * @param  User|null  $viewer  보는 사람 (비회원 null)
     * @return array<int, array<string, mixed>>|null 실린 값 (글이 목록에 없으면 null)
     */
    private function listRows(int $postId, ?User $viewer = null): ?array
    {
        $this->app['auth']->forgetGuards();
        $request = $viewer === null ? $this : $this->actingAs($viewer);

        return collect($request->getJson($this->postsUrl())->assertOk()->json('data.data'))->firstWhere('id', $postId)['extra_fields'] ?? null;
    }

    /**
     * 공개 글은 누구에게나 보이고, 목록에는 목록 표시 항목만 실린다.
     *
     * @scenario case=public_post
     *
     * @effects detail_carries_all_filled_fields, list_carries_only_list_fields, list_rows_have_no_raw_value, form_contract_matches_board
     *
     * @return void 반환값 없음
     */
    public function test_public_post_shows_values(): void
    {
        $postId = $this->postWithFields(self::FIELDS + ['detail' => '상세 안내'], ['user_id' => $this->createUser()->id]);

        $this->assertSame(['event_date', 'region', 'detail'], $this->detailKeys($postId));
        $this->assertSame([
            ['key' => 'event_date', 'label' => '행사일', 'display_value' => '2026-12-25'],
            ['key' => 'region', 'label' => '지역', 'display_value' => '서울'],
        ], $this->listRows($postId));

        $settings = $this->getJson($this->postsUrl())->json('data.board.settings');
        $this->assertSame(['event_date', 'region', 'fee'], array_column($settings['post_field_list'], 'key'));
        $this->assertSame(['event_date', 'region', 'fee'], array_column($settings['post_field_search'], 'key'));
        $meta = $this->getJson($this->postsUrl('/form-meta'))->json('data.board');
        $this->assertSame(['post_fields.event_date', 'post_fields.region', 'post_fields.fee', 'post_fields.detail'], array_column($meta['post_fields'], 'name'));
    }

    /**
     * 답변글 모음의 값도 함께 실리고, 잠긴 비밀 답변의 값은 빠진다.
     *
     * @scenario case=replies
     *
     * @effects replies_carry_values, locked_reply_has_no_values
     *
     * @return void 반환값 없음
     */
    public function test_replies_in_detail_follow_the_same_gate(): void
    {
        $author = $this->createUser();
        $root = $this->postWithFields(self::FIELDS, ['user_id' => $author->id]);
        $open = $this->postWithFields(['region' => 'busan'], ['user_id' => $author->id, 'parent_id' => $root, 'depth' => 1]);
        $secret = $this->postWithFields(['region' => 'busan'], ['user_id' => $this->createUser()->id, 'parent_id' => $root, 'depth' => 1, 'is_secret' => true]);

        $replies = collect($this->getJson($this->postsUrl("/{$root}"))->assertOk()->json('data.replies'))->keyBy('id');
        $this->assertSame(['부산'], array_column($replies[$open]['extra_fields'], 'display_value'));
        $this->assertSame([], $replies[$secret]['extra_fields']);
    }

    /**
     * 비밀글의 값은 글쓴이와 열람 권한자, 비밀번호를 맞힌 사람에게만 보인다.
     *
     * @scenario case=secret_post
     *
     * @effects secret_values_hidden_from_guest_and_others, secret_values_visible_to_author, secret_values_visible_to_manager, secret_values_visible_after_password
     *
     * @return void 반환값 없음
     */
    public function test_secret_post_values_follow_the_body_gate(): void
    {
        $author = $this->createUser();
        $secretId = $this->postWithFields(self::FIELDS, ['user_id' => $author->id, 'is_secret' => true]);

        $this->assertSame([], $this->detailKeys($secretId));
        $this->assertSame([], $this->detailKeys($secretId, $this->createUser()));
        $this->assertSame(['event_date', 'region'], $this->detailKeys($secretId, $author));
        $this->assertSame([], $this->listRows($secretId));
        $this->assertSame([], $this->listRows($secretId, $this->createUser()));
        $this->assertCount(2, $this->listRows($secretId, $author));

        $manager = $this->createAdminUser(["sirsoft-board.{$this->board->slug}.admin.posts.read", "sirsoft-board.{$this->board->slug}.admin.manage"]);
        $this->resetPermissionMiddlewareCache();
        $adminUrl = "/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts";
        $this->assertCount(2, $this->actingAs($manager)->getJson("{$adminUrl}/{$secretId}")->assertOk()->json('data.extra_fields'));

        // 비회원 비밀글 — 비밀번호를 맞힌 응답에는 실린다
        $this->app['auth']->forgetGuards();
        $guestId = $this->postWithFields(self::FIELDS, ['user_id' => null, 'is_secret' => true, 'password' => Hash::make('guest-1234')]);
        $this->assertSame([], $this->detailKeys($guestId));
        $verified = $this->postJson($this->postsUrl("/{$guestId}/verify-password"), ['password' => 'guest-1234'])->assertOk();
        $this->assertSame(['event_date', 'region'], array_column($verified->json('data.extra_fields'), 'key'));
    }

    /**
     * 블라인드 글과 삭제된 글의 값은 본문을 볼 수 있는 사람에게만 실린다.
     *
     * @scenario case=blinded_and_deleted
     *
     * @effects blinded_values_hidden_from_public, blinded_values_visible_to_author, deleted_values_visible_to_manager_only
     *
     * @return void 반환값 없음
     */
    public function test_blinded_and_deleted_posts_hide_values(): void
    {
        $author = $this->createUser();
        $blindedId = $this->postWithFields(self::FIELDS, ['user_id' => $author->id, 'status' => 'blinded']);
        $deletedId = $this->postWithFields(self::FIELDS, ['user_id' => $author->id, 'status' => 'deleted', 'deleted_at' => now()]);

        $this->assertSame([], $this->detailKeys($blindedId));
        $this->assertSame([], $this->listRows($blindedId));
        $this->assertSame(['event_date', 'region'], $this->detailKeys($blindedId, $author));

        $reader = $this->createAdminUser(["sirsoft-board.{$this->board->slug}.admin.posts.read"]);
        $this->resetPermissionMiddlewareCache();
        $adminUrl = "/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts";
        $this->assertSame([], $this->actingAs($reader)->getJson("{$adminUrl}/{$blindedId}")->assertOk()->json('data.extra_fields'));
        // 관리 권한이 없는 관리자의 목록에 삭제된 글이 나오더라도 값은 비어 있고, 사용자 화면에서는 값이 새지 않는다
        $readerRows = collect($this->actingAs($reader)->getJson($adminUrl)->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame([], $readerRows[$deletedId]['extra_fields'] ?? []);
        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->listRows($deletedId) ?? []);
        $this->assertSame([], $this->getJson($this->postsUrl("/{$deletedId}"))->json('data.extra_fields') ?? []);

        $manager = $this->createAdminUser(["sirsoft-board.{$this->board->slug}.admin.manage"]);
        $this->resetPermissionMiddlewareCache();
        $rows = collect($this->actingAs($manager)->getJson($adminUrl)->assertOk()->json('data.data'))->keyBy('id');
        $this->assertCount(2, $rows[$blindedId]['extra_fields']);
        $this->assertCount(2, $rows[$deletedId]['extra_fields']);
    }

    /**
     * 비밀글 수정 폼은 비밀번호를 맞히기 전에는 값을 싣지 않는다.
     *
     * @scenario case=form_data
     *
     * @effects locked_form_has_no_values, verified_form_has_values
     *
     * @return void 반환값 없음
     */
    public function test_edit_form_values_follow_the_body_gate(): void
    {
        $postId = $this->postWithFields(self::FIELDS, ['user_id' => null, 'is_secret' => true, 'password' => Hash::make('guest-1234')]);
        $url = $this->postsUrl("/form-data?post_id={$postId}");

        $this->assertSame([], (array) $this->getJson($url)->assertOk()->json('data.post_field_values'));
        app(PostService::class)->storeDeleteVerifyToken($this->board->slug, $postId, 'token-visibility-1');
        $this->assertSame(self::FIELDS, $this->getJson($url, [PostService::VERIFY_TOKEN_HEADER => 'token-visibility-1'])->assertOk()->json('data.post_field_values'));
    }

    /**
     * 글이 늘어도 목록의 값 조회는 한 번이다.
     *
     * @scenario case=query_count
     *
     * @effects list_values_loaded_in_one_query
     *
     * @return void 반환값 없음
     */
    public function test_list_reads_values_in_one_query(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postWithFields(self::FIELDS, ['user_id' => null]);
        }

        DB::enableQueryLog();
        $this->getJson($this->postsUrl())->assertOk();
        $queries = array_filter(DB::getQueryLog(), fn ($entry) => str_contains($entry['query'], 'field_values') && str_contains($entry['query'], 'owner_id'));
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
    }

    /**
     * 수정 폼의 값도 본문을 볼 수 있는 사람에게만 실린다 — 글쓰기 권한만 있는 관리자는 블라인드 글과 삭제된 글의 값을 받지 못한다.
     *
     * @scenario case=form_data
     *
     * @effects form_values_follow_body_gate_for_every_viewer, form_values_hidden_for_blinded_and_deleted
     *
     * @return void 반환값 없음
     */
    public function test_edit_form_hides_values_of_unreadable_posts(): void
    {
        $author = $this->createUser();
        $secretId = $this->postWithFields(self::FIELDS, ['user_id' => $author->id, 'is_secret' => true]);
        $blindedId = $this->postWithFields(self::FIELDS, ['user_id' => $author->id, 'status' => 'blinded']);
        $deletedId = $this->postWithFields(self::FIELDS, ['user_id' => $author->id, 'status' => 'deleted', 'deleted_at' => now()]);
        $userForm = fn (int $id) => $this->getJson($this->postsUrl("/form-data?post_id={$id}"));

        // 사용자 화면: 글쓴이만 자기 비밀글의 값을 받고, 남에게는 폼이 열리지 않는다. 블라인드·삭제 글은 없는 글이다
        $this->assertSame(self::FIELDS, $this->actingAs($author)->getJson($this->postsUrl("/form-data?post_id={$secretId}"))->assertOk()->json('data.post_field_values'));
        $userForm($blindedId)->assertNotFound();
        $userForm($deletedId)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->createUser());
        $userForm($secretId)->assertForbidden();

        $slug = $this->board->slug;
        $adminForm = fn (User $admin, int $id) => (array) $this->actingAs($admin)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts/form-data?post_id={$id}")->assertOk()->json('data.post_field_values');

        $writer = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write"]);
        $this->resetPermissionMiddlewareCache();
        foreach ([$secretId, $blindedId, $deletedId] as $id) {
            $this->assertSame([], $adminForm($writer, $id));
        }

        $manager = $this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write", "sirsoft-board.{$slug}.admin.manage"]);
        $this->resetPermissionMiddlewareCache();
        foreach ([$secretId, $blindedId, $deletedId] as $id) {
            $this->assertSame(self::FIELDS, $adminForm($manager, $id));
        }
    }
}
