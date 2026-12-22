<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Notification;

require_once __DIR__.'/../../BoardTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\HookManager;
use App\Extension\ModuleManager;
use App\Helpers\PermissionHelper;
use App\Http\Middleware\PermissionMiddleware;
use App\Listeners\NotificationHookListener;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GenericNotification;
use App\Support\LocalizedValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Sirsoft\Board\Listeners\BoardNotificationDataListener;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;

/**
 * 알림 본문 가림 — 받는 사람 기준 판정
 *
 * 댓글·대댓글 알림의 `comment_content` 는 **받는 사람**이 그 글(읽기 범위·비밀글)과 댓글(비밀 댓글)을 읽을 수 있을 때만
 * 본문을 싣고, 아니면 `sirsoft-board::messages.notification_content_hidden` 문구를 싣는다. 받는 사람이 목록 보기 권한이
 * 없으면 `post_title` 은 `notification_title_hidden` 이다(답변글 알림 포함). 판정에 현재 로그인한 사람(댓글 쓴 사람)의
 * 권한은 섞이지 않는다. 새 글 관리자 알림은 바뀌지 않는다.
 *
 * @scenario board-list-read-split
 */
class NotificationBodyMaskTest extends BoardTestCase
{
    use BuildsBoardGroups;

    /** 분리 자체를 시험한다 — 비추기를 끈다 */
    protected static bool $mirrorListWithRead = false;

    private const BODY = '알림으로 갈 댓글 본문입니다';

    private User $postAuthor;

    private User $commenter;

    /**
     * 작성자 알림을 켠 게시판과 글 작성자·댓글 작성자를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->updateBoardSettings(['notify_author' => true, 'notify_admin_on_post' => true, 'use_reply' => true]);
        PermissionHelper::clearPermissionScopeCache();

        $this->postAuthor = $this->member();
        $this->commenter = $this->member();
    }

    /**
     * 알림 설정을 모두 켠 일반 회원(user 역할)을 만든다.
     *
     * @return User 회원
     */
    private function member(): User
    {
        $user = $this->createUser();
        DB::table('board_user_notification_settings')->insert([
            'user_id' => $user->id,
            'notify_post_complete' => true,
            'notify_post_reply' => true,
            'notify_comment' => true,
            'notify_reply_comment' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /**
     * 역할에 이 게시판 권한을 주어진 키로 바꿉니다 (키 => 범위, 범위 없으면 값에 키 문자열).
     *
     * @param  string  $roleIdentifier  역할 식별자
     * @param  array<int|string, string|null>  $keys  권한 키 목록 또는 키 => scope_type
     * @return void 반환값 없음
     */
    private function setRolePermissions(string $roleIdentifier, array $keys): void
    {
        $role = Role::firstOrCreate(['identifier' => $roleIdentifier], ['name' => ['ko' => $roleIdentifier, 'en' => $roleIdentifier]]);
        $role->permissions()->detach($role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id'));

        foreach ($keys as $k => $v) {
            [$key, $scope] = is_int($k) ? [$v, null] : [$k, $v];
            $attrs = ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user'];
            if ($key === 'posts.read' || $key === 'posts.list' || $key === 'posts.read-secret') {
                $attrs += ['resource_route_key' => 'post', 'owner_key' => 'user_id'];
            }
            $perm = Permission::updateOrCreate(['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"], $attrs);
            DB::table('role_permissions')->insert([
                'role_id' => $role->id, 'permission_id' => $perm->id, 'scope_type' => $scope,
                'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        PermissionMiddleware::clearGuestRoleCache();
        PermissionHelper::clearPermissionScopeCache();
    }

    /**
     * 글을 만들고 모델로 돌려준다.
     *
     * @param  array<string, mixed>  $attributes  속성
     * @return Post 글
     */
    private function makePost(array $attributes = []): Post
    {
        return Post::withTrashed()->findOrFail($this->createTestPost($attributes + ['user_id' => $this->postAuthor->id, 'title' => '알림 글 제목']));
    }

    /**
     * 댓글을 만들고 모델로 돌려준다.
     *
     * @param  Post  $post  글
     * @param  array<string, mixed>  $attributes  속성
     * @return Comment 댓글
     */
    private function comment(Post $post, array $attributes = []): Comment
    {
        return Comment::withTrashed()->findOrFail($this->createTestComment($post->id, $attributes + ['user_id' => $this->commenter->id, 'content' => self::BODY]));
    }

    /**
     * 알림 데이터를 뽑는다.
     *
     * @param  string  $type  알림 유형
     * @param  array<int, mixed>  $args  훅 인수
     * @return array<string, mixed> 알림 데이터
     */
    private function extract(string $type, array $args): array
    {
        return app(BoardNotificationDataListener::class)->extractData([], $type, $args)['data'];
    }

    /**
     * 본문 가림 문구를 돌려줍니다.
     *
     * @return array<string, string> 언어별 가림 문구
     */
    private function hidden(): array
    {
        return LocalizedValue::translateAll(fn () => __('sirsoft-board::messages.notification_content_hidden'));
    }

    /**
     * 받는 사람(글 작성자)이 글 읽기·댓글 조회가 있으면 본문을, 하나라도 없으면 가림 문구를 받는다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects notification_body_masked_without_read
     *
     * @return void 반환값 없음
     */
    public function test_comment_body_follows_recipient_read_and_comment_permissions(): void
    {
        $post = $this->makePost();
        $comment = $this->comment($post);

        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read']);
        $this->assertSame(self::BODY, $this->extract('new_comment', [$comment, $this->board->slug])['comment_content']);

        $this->setRolePermissions('user', ['posts.list', 'comments.read']);
        $this->postAuthor->flushPermissionCaches();
        $data = $this->extract('new_comment', [$comment->fresh(), $this->board->slug]);
        $this->assertSame($this->hidden(), $data['comment_content']);
        $this->assertSame('알림 글 제목', $data['post_title']);

        $this->setRolePermissions('user', ['posts.list', 'posts.read']);
        $this->postAuthor->flushPermissionCaches();
        $this->assertSame($this->hidden(), $this->extract('new_comment', [$comment->fresh(), $this->board->slug])['comment_content']);
    }

    /**
     * 받는 사람의 글 읽기 범위가 본인 글만인데 남의 글이면 가린다(대댓글 알림 — 받는 사람은 부모 댓글 작성자).
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects notification_body_masked_without_read
     *
     * @return void 반환값 없음
     */
    public function test_self_scope_reader_gets_hidden_body_for_others_post(): void
    {
        $recipient = $this->member();
        $recipient->roles()->detach();
        $recipient->roles()->attach(Role::firstOrCreate(['identifier' => 'notif949-self'], ['name' => ['ko' => '본인만', 'en' => 'Self']])->id);
        $this->setRolePermissions('notif949-self', ['posts.list' => null, 'posts.read' => 'self', 'comments.read' => null]);

        $post = $this->makePost();
        $parent = $this->comment($post, ['user_id' => $recipient->id]);
        $reply = $this->comment($post, ['parent_id' => $parent->id, 'depth' => 1]);

        $this->assertSame($this->hidden(), $this->extract('reply_comment', [$reply, $this->board->slug])['comment_content']);

        // 같은 역할이 자기 글이면 본문을 받는다
        $own = $this->makePost(['user_id' => $recipient->id]);
        $parent2 = $this->comment($own, ['user_id' => $recipient->id]);
        $reply2 = $this->comment($own, ['parent_id' => $parent2->id, 'depth' => 1]);
        $this->assertSame(self::BODY, $this->extract('reply_comment', [$reply2, $this->board->slug])['comment_content']);
    }

    /**
     * 접근 제한 그룹: 권한이 모두 있어도 명단 밖 받는 사람에게는 본문과 제목을 싣지 않고, 명단 안이면 싣는다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects notification_body_masked_without_read, notification_title_hidden_without_list
     *
     * @return void 반환값 없음
     */
    public function test_group_restriction_masks_recipient_outside_the_access_list(): void
    {
        $insider = $this->member();
        $group = $this->makeGroup('notif949-grp', ['use_access_restriction' => true, 'access_user_uuids' => [$insider->uuid]]);
        $this->board = $this->putBoardInGroup($this->board, $group);
        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read']);

        $outside = $this->extract('new_comment', [$this->comment($this->makePost()), $this->board->slug]);
        $this->assertSame($this->hidden(), $outside['comment_content']);
        $this->assertSame(LocalizedValue::translateAll(fn () => __('sirsoft-board::messages.notification_title_hidden')), $outside['post_title']);

        $inside = $this->extract('new_comment', [$this->comment($this->makePost(['user_id' => $insider->id])), $this->board->slug]);
        $this->assertSame(self::BODY, $inside['comment_content']);
        $this->assertSame('알림 글 제목', $inside['post_title']);
    }

    /**
     * 비밀글: 받는 사람이 글 작성자가 아니고 비밀글 읽기·관리 권한이 없으면 가린다. posts.read-secret 이 있으면 본다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects notification_secret_masked_for_recipient
     *
     * @return void 반환값 없음
     */
    public function test_secret_post_is_masked_for_non_author_recipient(): void
    {
        $recipient = $this->member();
        $post = $this->makePost(['is_secret' => true]);
        $parent = $this->comment($post, ['user_id' => $recipient->id]);
        $reply = $this->comment($post, ['parent_id' => $parent->id, 'depth' => 1]);

        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read']);
        $this->assertSame($this->hidden(), $this->extract('reply_comment', [$reply, $this->board->slug])['comment_content']);

        // 비밀글 작성자 본인은 본다
        $this->assertSame(self::BODY, $this->extract('new_comment', [$this->comment($post), $this->board->slug])['comment_content']);

        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read', 'posts.read-secret']);
        $recipient->flushPermissionCaches();
        $this->assertSame(self::BODY, $this->extract('reply_comment', [$reply->fresh(), $this->board->slug])['comment_content']);
    }

    /**
     * 비밀 댓글: 받는 사람이 댓글·글·부모 댓글 작성자가 아니고 비밀 권한이 없으면 가린다.
     * 대댓글 알림의 받는 사람(부모 댓글 작성자)은 비밀 대댓글을 본다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects notification_secret_masked_for_recipient
     *
     * @return void 반환값 없음
     */
    public function test_secret_comment_visibility_by_recipient_relation(): void
    {
        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read']);
        $post = $this->makePost();

        // 부모 댓글 작성자는 비밀 대댓글을 본다
        $recipient = $this->member();
        $parent = $this->comment($post, ['user_id' => $recipient->id]);
        $secretReply = $this->comment($post, ['parent_id' => $parent->id, 'depth' => 1, 'is_secret' => true]);
        $this->assertSame(self::BODY, $this->extract('reply_comment', [$secretReply, $this->board->slug])['comment_content']);

        // 글 작성자는 비밀 댓글을 본다
        $this->assertSame(self::BODY, $this->extract('new_comment', [$this->comment($post, ['is_secret' => true]), $this->board->slug])['comment_content']);

        // 댓글·글·부모 댓글 어느 작성자도 아닌 받는 사람은 두 알림 유형으로 만들 수 없다(받는 사람이 늘 글 작성자·부모 댓글 작성자다) —
        // 그래서 두 유형이 함께 쓰는 받는 사람 기준 판정을 직접 부른다
        $stranger = $this->member();
        $method = new \ReflectionMethod(BoardNotificationDataListener::class, 'recipientCanReadComment');
        $secretComment = $this->comment($post, ['is_secret' => true]);
        $this->assertFalse($method->invoke(app(BoardNotificationDataListener::class), $this->board, $post, $secretComment, $stranger));
        $this->assertTrue($method->invoke(app(BoardNotificationDataListener::class), $this->board, $post, $this->comment($post), $stranger));
    }

    /**
     * 현재 로그인한 사람(댓글 쓴 사람)이 비밀글 읽기·게시판 관리 권한을 가져도 받는 사람 판정에 섞이지 않는다.
     *
     * @scenario actor=member, list=granted, read=granted, access=denied
     *
     * @effects notification_actor_permission_not_mixed
     *
     * @return void 반환값 없음
     */
    public function test_actor_permissions_do_not_leak_into_recipient_verdict(): void
    {
        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read']);

        $actorRole = Role::firstOrCreate(['identifier' => 'notif949-actor'], ['name' => ['ko' => '쓴 사람', 'en' => 'Actor']]);
        $this->commenter->roles()->attach($actorRole->id);
        $this->setRolePermissions('notif949-actor', ['posts.list', 'posts.read', 'comments.read', 'posts.read-secret', 'manager']);
        $this->actingAs($this->commenter);

        $recipient = $this->member();
        $post = $this->makePost(['is_secret' => true]);
        $parent = $this->comment($post, ['user_id' => $recipient->id]);
        $reply = $this->comment($post, ['parent_id' => $parent->id, 'depth' => 1]);

        $this->assertTrue(PermissionHelper::check("sirsoft-board.{$this->board->slug}.posts.read-secret", $this->commenter), '전제: 쓴 사람은 비밀글 권한이 있다');
        $this->assertSame($this->hidden(), $this->extract('reply_comment', [$reply, $this->board->slug])['comment_content']);

        // 비밀 댓글(공개 글) — 받는 사람(글 작성자 아닌 제3자)은 못 보고, 쓴 사람의 관리 권한도 섞이지 않는다
        $method = new \ReflectionMethod(BoardNotificationDataListener::class, 'recipientCanReadComment');
        $open = $this->makePost();
        $this->assertFalse($method->invoke(app(BoardNotificationDataListener::class), $this->board, $open, $this->comment($open, ['is_secret' => true]), $recipient));
    }

    /**
     * 받는 사람이 목록 보기 권한이 없으면 제목 대신 「게시글」 — 댓글·답변글 알림 모두.
     *
     * @scenario actor=member, list=denied, read=granted, access=denied
     *
     * @effects notification_title_hidden_without_list
     *
     * @return void 반환값 없음
     */
    public function test_title_hidden_without_list_permission(): void
    {
        $this->setRolePermissions('user', ['posts.read', 'comments.read']);
        $post = $this->makePost();
        $titleHidden = LocalizedValue::translateAll(fn () => __('sirsoft-board::messages.notification_title_hidden'));

        $data = $this->extract('new_comment', [$this->comment($post), $this->board->slug]);
        $this->assertSame($titleHidden, $data['post_title']);
        $this->assertSame(self::BODY, $data['comment_content']);

        $reply = Post::findOrFail($this->createTestPost(['parent_id' => $post->id, 'depth' => 1, 'user_id' => $this->commenter->id, 'title' => '답변']));
        $this->assertSame($titleHidden, $this->extract('post_reply', [$reply, $this->board->slug])['post_title']);

        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read']);
        $this->postAuthor->flushPermissionCaches();
        $this->assertSame('알림 글 제목', $this->extract('post_reply', [$reply->fresh(), $this->board->slug])['post_title']);
    }

    /**
     * 새 글 관리자 알림은 바뀌지 않는다 — 받는 관리자가 목록 권한이 없어도 제목을 그대로 싣는다.
     *
     * @scenario actor=member, list=denied, read=denied, access=allowed
     *
     * @effects notification_new_post_admin_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_new_post_admin_notification_is_unchanged(): void
    {
        $this->setRolePermissions('user', []);
        $managerRole = Role::firstOrCreate(['identifier' => "sirsoft-board.{$this->board->slug}.manager"], ['name' => ['ko' => '관리자', 'en' => 'Manager']]);
        $manager = User::factory()->create();
        $manager->roles()->attach($managerRole->id);

        $post = $this->makePost(['title' => '관리자 알림 제목', 'is_secret' => true]);
        $result = app(BoardNotificationDataListener::class)->extractData([], 'new_post_admin', [$post, $this->board->slug]);

        $this->assertSame('관리자 알림 제목', $result['data']['post_title']);
        $this->assertArrayNotHasKey('comment_content', $result['data']);
        $this->assertContains($manager->id, collect($result['context']['related_users']['board_managers'])->pluck('id')->all());
    }

    /**
     * 받는 사람을 더한 알림은 한 사람씩 판정한다 — 못 읽는 사람은 가리고, 글쓴이가 못 읽어도 읽을 수 있는 사람은 본다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects notification_body_masked_without_read
     *
     * @return void 반환값 없음
     */
    public function test_each_added_recipient_is_judged_separately(): void
    {
        $post = $this->makePost();
        $comment = $this->comment($post);
        $listener = app(BoardNotificationDataListener::class);
        $reader = $this->createUser();
        $this->setRolePermissions('mask-reader', ['posts.list', 'posts.read', 'comments.read']);
        $reader->roles()->sync([Role::where('identifier', 'mask-reader')->value('id')]);
        $blocked = $this->createUser();
        $this->setRolePermissions('mask-blocked', []);
        $blocked->roles()->sync([Role::where('identifier', 'mask-blocked')->value('id')]);

        $send = function (User $to) use ($listener, $comment): array {
            $result = $listener->extractData([], 'new_comment', [$comment, $this->board->slug]);

            return $listener->personalizeBoardData($result['data'], User::findOrFail($to->id), 'new_comment', $result['context']);
        };

        // 글쓴이가 읽을 수 있는 사이트 — 더한 수신자 중 못 읽는 사람은 제목·본문이 가려진다
        $this->setRolePermissions('user', ['posts.list', 'posts.read', 'comments.read']);
        $masked = $send($blocked);
        $this->assertSame($this->hidden(), $masked['comment_content']);
        $this->assertSame(LocalizedValue::translateAll(fn () => __('sirsoft-board::messages.notification_title_hidden')), $masked['post_title']);
        $this->assertSame(self::BODY, $send($reader)['comment_content']);

        // 글쓴이가 읽을 수 없는 사이트 — 읽을 수 있는 다른 수신자는 원래 제목·본문을 받는다
        $this->setRolePermissions('user', []);
        $open = $send($reader);
        $this->assertSame(self::BODY, $open['comment_content']);
        $this->assertSame('알림 글 제목', $open['post_title']);
        $this->assertSame($this->hidden(), $send($this->postAuthor)['comment_content']);
    }

    /**
     * 댓글 훅부터 실제로 보내는 알림까지 — 글을 읽을 수 없는 글쓴이에게 나가는 메일과 사이트 알림에 댓글 본문과 글 제목이 없다.
     *
     * 리스너만 부르는 시험은 정의·수신자 풀이·수신자별 재판정이 이어지는지 재지 못한다.
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects notification_masked_through_dispatch
     *
     * @return void 반환값 없음
     */
    public function test_dispatched_notification_is_masked_end_to_end(): void
    {
        config(['telescope.enabled' => false]);
        $helper = app(NotificationSyncHelper::class);
        foreach (app(ModuleManager::class)->getModule('sirsoft-board')->getNotificationDefinitions() as $data) {
            $definition = $helper->syncDefinition($data + ['extension_type' => 'module', 'extension_identifier' => 'sirsoft-board']);
            foreach ($data['templates'] ?? [] as $template) {
                $helper->syncTemplate($definition->id, $template);
            }
        }
        app(NotificationHookListener::class)->registerDynamicHooks();

        $send = function (array $keys): string {
            $this->setRolePermissions('user', $keys);
            Notification::fake();
            HookManager::doAction('sirsoft-board.comment.after_create', $this->comment($this->makePost()), $this->board->slug);
            $author = User::findOrFail($this->postAuthor->id);
            $sent = Notification::sent($author, GenericNotification::class);
            $this->assertNotEmpty($sent, '글쓴이에게 알림이 나가지 않았다');

            return $sent->map(fn ($n) => json_encode([
                in_array('mail', (array) $n->via($author), true) ? (string) $n->toMail($author)->render() : '',
                in_array('database', (array) $n->via($author), true) ? $n->toArray($author) : [],
            ], JSON_UNESCAPED_UNICODE))->implode('');
        };

        $open = $send(['posts.list', 'posts.read', 'comments.read']);
        $this->assertStringContainsString(self::BODY, $open);
        $this->assertStringContainsString('알림 글 제목', $open);

        $noRead = $send(['posts.list']);
        $this->assertStringNotContainsString(self::BODY, $noRead);
        $this->assertStringContainsString('알림 글 제목', $noRead);

        $nothing = $send([]);
        $this->assertStringNotContainsString(self::BODY, $nothing);
        $this->assertStringNotContainsString('알림 글 제목', $nothing);
    }
}
