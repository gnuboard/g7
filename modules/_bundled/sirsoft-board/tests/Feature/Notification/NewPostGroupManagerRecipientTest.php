<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Notification;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Extension\Helpers\NotificationSyncHelper;
use App\Extension\HookManager;
use App\Extension\ModuleManager;
use App\Listeners\NotificationHookListener;
use App\Models\NotificationTemplate;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GenericNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Sirsoft\Board\Listeners\BoardNotificationDataListener;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 새 글 관리자 알림의 그룹 관리자 관계(D5).
 *
 * 알림 데이터는 `board_group_managers` 관계에 그 게시판 그룹의 그룹 관리자를 싣는다. 기본 수신자 선언은 그대로라
 * 운영자가 이 관계를 고른 때만 받는다. 게시판의 관리자 알림이 꺼져 있으면 아무도 받지 않는다.
 * 그룹 관리자는 관리자 글 화면 주소를 받는다.
 */
class NewPostGroupManagerRecipientTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private Board $board;

    private User $groupAdmin;

    private BoardGroup $group;

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        $group = $this->makeGroup('gr941-noti');
        $this->board = $this->putBoardInGroup($this->makeBoard('gr941-noti-board', ['notify_admin_on_post' => true]), $group);
        $this->groupAdmin = $this->makeMember();
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupService::class)->saveAdmins($group, [$this->groupAdmin->uuid]);
        $this->app['auth']->forgetGuards();
        $this->group = $group;
    }

    /**
     * 그룹 관리자가 `board_group_managers` 관계에 실린다. 기존 `board_managers` 관계는 그대로다.
     *
     * @scenario surface=notification
     *
     * @effects group_managers_notification_relation
     *
     * @return void 반환값 없음
     */
    public function test_group_admins_are_offered_as_relation(): void
    {
        $result = app(BoardNotificationDataListener::class)->extractData([], 'new_post_admin', [$this->makePost(), $this->board->slug]);

        $related = $result['context']['related_users'];
        $this->assertSame([$this->groupAdmin->id], $related['board_group_managers']->pluck('id')->all());
        $this->assertArrayHasKey('board_managers', $related);
    }

    /**
     * 게시판 관리자도 최고 관리자도 없는 사이트에서도 그룹 관리자 관계는 버려지지 않는다(D20).
     * 두 관계가 모두 빌 때만 빈 결과다.
     *
     * @scenario surface=notification
     *
     * @effects group_managers_notification_relation
     *
     * @return void 반환값 없음
     */
    public function test_group_admins_kept_when_no_board_manager_and_no_super_admin(): void
    {
        User::query()->update(['is_super' => false]);
        $this->assertNull(User::superAdmins()->first(), '전제 — 최고 관리자가 없다');

        $result = app(BoardNotificationDataListener::class)->extractData([], 'new_post_admin', [$this->makePost(), $this->board->slug]);

        $related = $result['context']['related_users'] ?? [];
        $this->assertArrayHasKey('board_group_managers', $related, '게시판 관리자가 없다고 그룹 관리자 알림까지 버렸다');
        $this->assertSame([$this->groupAdmin->id], $related['board_group_managers']->pluck('id')->all());
        $this->assertTrue($related['board_managers']->isEmpty());

        // 대조군 — 그룹 관리자도 없으면 빈 결과(받을 사람이 없다)
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupService::class)->saveAdmins($this->group, []);
        $this->app['auth']->forgetGuards();
        $empty = app(BoardNotificationDataListener::class)->extractData([], 'new_post_admin', [$this->makePost(), $this->board->slug]);
        $this->assertEmpty($empty['context']['related_users'] ?? []);
    }

    /**
     * 기본 수신자 선언은 바뀌지 않는다 — 정의가 관계를 열어 둘 뿐 기본 템플릿 수신자는 게시판 관리자다.
     *
     * @scenario surface=notification
     *
     * @effects group_managers_notification_relation
     *
     * @return void 반환값 없음
     */
    public function test_default_recipients_do_not_include_group_admins(): void
    {
        $module = app(ModuleManager::class)->getModule('sirsoft-board');
        $definition = collect($module->getNotificationDefinitions())->firstWhere('type', 'new_post_admin');

        $this->assertStringNotContainsString('board_group_managers', json_encode($definition['templates'] ?? []));
    }

    /**
     * 게시판 관리자 알림이 꺼져 있으면 아무도 받지 않는다.
     *
     * @scenario surface=notification
     *
     * @effects group_managers_notification_relation
     *
     * @return void 반환값 없음
     */
    public function test_board_notification_off_sends_nothing(): void
    {
        $this->board->update(['notify_admin_on_post' => false]);

        $result = app(BoardNotificationDataListener::class)->extractData([], 'new_post_admin', [$this->makePost(), $this->board->slug]);

        $this->assertEmpty($result['context']['related_users'] ?? []);
    }

    /**
     * 그룹 관리자에게 가는 링크는 관리자 글 화면 주소다(S7 로 boards.read 를 가진다).
     *
     * @scenario surface=notification
     *
     * @effects group_managers_notification_relation
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_gets_admin_post_link(): void
    {
        $data = app(BoardNotificationDataListener::class)->personalizeBoardData(
            ['post_url' => '/board/gr941-noti-board/1'],
            $this->groupAdmin->fresh(),
            'new_post_admin',
            ['board_slug' => $this->board->slug, 'post_id' => 1],
        );

        $this->assertStringContainsString('/admin/board/gr941-noti-board/post/1', $data['post_url']);
    }

    /**
     * 새 글을 만듭니다.
     *
     * @return Post 게시글
     */
    private function makePost(): Post
    {
        $id = DB::table('board_posts')->insertGetId([
            'board_id' => $this->board->id,
            'title' => '새 글',
            'content' => '본문',
            'author_name' => '작성자',
            'ip_address' => '127.0.0.1',
            'status' => 'published',
            'trigger_type' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Post::query()->findOrFail($id);
    }

    /**
     * 운영자가 템플릿 수신자에 `board_group_managers` 를 고르면 새 글 훅이 그룹 관리자에게 실제로 알림을 보낸다.
     * 고르지 않은(기본) 상태에서는 보내지 않는다.
     *
     * @scenario surface=notification
     *
     * @effects group_managers_notification_relation
     *
     * @return void 반환값 없음
     */
    public function test_group_admin_receives_notification_when_operator_selects_relation(): void
    {
        $this->bootNotificationFlow();

        $this->firePostCreated();
        Notification::assertNotSentTo($this->groupAdmin, GenericNotification::class);

        $this->selectGroupManagersRelation();
        Notification::fake();
        $this->firePostCreated();

        Notification::assertSentTo($this->groupAdmin, GenericNotification::class);
    }

    /**
     * 게시판 관리자이면서 그룹 관리자인 사람은 한 번만 받는다 — 그룹 관리자만인 사람과 받은 수가 같다.
     *
     * @scenario surface=notification
     *
     * @effects group_managers_notification_relation
     *
     * @return void 반환값 없음
     */
    public function test_board_manager_who_is_also_group_admin_receives_once(): void
    {
        $both = $this->makeMember();
        $managerRole = Role::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.manager"],
            ['name' => ['ko' => '게시판 관리자', 'en' => 'Board manager'], 'is_active' => true]
        );
        $both->roles()->attach($managerRole->id);
        $this->actingAs($this->superAdminForGroups);
        app(BoardGroupService::class)->saveAdmins($this->group, [$this->groupAdmin->uuid, $both->uuid]);
        $this->app['auth']->forgetGuards();

        $this->bootNotificationFlow();
        $this->selectGroupManagersRelation();
        Notification::fake();
        $this->firePostCreated();

        $single = Notification::sent($this->groupAdmin, GenericNotification::class)->count();
        $overlap = Notification::sent($both, GenericNotification::class)->count();
        $this->assertGreaterThan(0, $single);
        $this->assertSame($single, $overlap, '두 관계에 다 든 사람이 중복으로 받았다');
        $this->assertSame(1, Notification::sent($both, GenericNotification::class)->filter(fn ($n) => in_array('database', (array) $n->via($both), true))->count(), 'database 채널 알림이 정확히 1건이어야 한다');
    }

    /**
     * 게시판 알림 정의를 동기화하고 정의 기반 훅을 켭니다 (시험 부트에서는 돌지 않는다 — ReportNotificationTest 와 같은 방식).
     *
     * @return void 반환값 없음
     */
    private function bootNotificationFlow(): void
    {
        Notification::fake();
        config(['telescope.enabled' => false]);

        $module = app(ModuleManager::class)->getModule('sirsoft-board');
        $helper = app(NotificationSyncHelper::class);
        foreach ($module->getNotificationDefinitions() as $data) {
            $data['extension_type'] = 'module';
            $data['extension_identifier'] = 'sirsoft-board';
            $definition = $helper->syncDefinition($data);
            foreach ($data['templates'] ?? [] as $template) {
                $helper->syncTemplate($definition->id, $template);
            }
        }

        app(NotificationHookListener::class)->registerDynamicHooks();
    }

    /**
     * 운영자가 알림 관리에서 「그룹 관리자」를 고른 상태로 새 글 관리자 알림 템플릿 수신자를 바꿉니다.
     *
     * @return void 반환값 없음
     */
    private function selectGroupManagersRelation(): void
    {
        $templates = NotificationTemplate::query()->whereHas('definition', fn ($q) => $q->where('type', 'new_post_admin'))->get();
        $this->assertNotEmpty($templates, '전제 — 새 글 관리자 알림 템플릿이 동기화됐다');

        foreach ($templates as $template) {
            $template->update(['recipients' => [
                ['type' => 'related_user', 'relation' => 'board_managers', 'exclude_trigger_user' => true],
                ['type' => 'related_user', 'relation' => 'board_group_managers', 'exclude_trigger_user' => true],
            ]]);
        }
    }

    /**
     * 비회원 작성 새 글의 생성 훅을 냅니다 (PostService::createPost 가 내는 것과 같은 인자).
     *
     * @return void 반환값 없음
     */
    private function firePostCreated(): void
    {
        HookManager::doAction('sirsoft-board.post.after_create', $this->makePost(), $this->board->slug, []);
    }
}
