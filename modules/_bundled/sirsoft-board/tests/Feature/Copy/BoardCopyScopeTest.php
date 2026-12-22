<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Copy;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Helpers\PermissionHelper;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\BoardCopyService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 복사의 원본 범위 검사
 *
 * 복사 저장(`copy_from_board_id`)은 원본 게시판을 게시판 조회(`boards.read`) 범위로 볼 수 있어야 한다 — 종전에는 존재만
 * 검사해 범위 밖 게시판의 설정·권한·양식을 번호만으로 복제할 수 있었다. 관리자 게시판 목록 행의
 * `abilities.can_copy_with_posts` 는 「게시판 만들기 + 원본 조회 범위 + 원본 관리자 글 조회 전체 범위」가 모두 있을 때만 true 이고,
 * false 인 관리자가 「설정과 글 데이터」로 저장하면 403 이다.
 *
 * 위임 관리자는 「본인만」 범위로 게시판을 본다 — 원본의 작성자(`created_by`)를 그 관리자로 두면 범위 안, 다른 관리자로 두면 범위 밖이다.
 *
 * @scenario board-copy-with-posts
 */
class BoardCopyScopeTest extends ModuleTestCase
{
    private const PREFIX = 'cps-';

    private const LIST_URL = '/api/modules/sirsoft-board/admin/boards?per_page=999';

    private const STORE_URL = '/api/modules/sirsoft-board/admin/boards';

    private User $admin;

    private Board $source;

    /** @var array<string, mixed> 전체 관리자가 받은 복사 폼 데이터 (저장 요청 본문의 바탕) */
    private array $form;

    /**
     * 지난 실행의 잔여를 지우고, 전체 관리자가 원본 게시판을 만든 뒤 게시판 조회 권한의 범위 메타를 실설치와 맞춥니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $old = DB::table('boards')->where('slug', 'like', self::PREFIX.'%')->pluck('id');
        DB::table('board_posts')->whereIn('board_id', $old)->delete();
        DB::table('board_copy_jobs')->where('source_board_slug', 'like', self::PREFIX.'%')->delete();
        DB::table('permissions')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('boards')->whereIn('id', $old)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        BoardType::firstOrCreate(
            ['slug' => 'default'],
            ['name' => ['ko' => '기본', 'en' => 'Default'], 'is_active' => true, 'is_default' => true]
        );

        config(['queue.default' => 'sync']);

        $this->admin = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.delete',
        ]);
        $this->actingAs($this->admin);

        $this->source = app(BoardService::class)->createBoard([
            'slug' => self::PREFIX.'src',
            'name' => ['ko' => '범위 원본', 'en' => 'Scope source'],
            'type' => 'default',
            'board_manager_ids' => [$this->admin->uuid],
        ]);

        $this->form = $this->getJson("/api/modules/sirsoft-board/admin/boards/form-data?copy_id={$this->source->id}")
            ->assertOk()->json('data');

        // 시험 DB 의 권한 행은 범위 메타가 비어 있다 — 실설치(모듈 정의 boards 카테고리)와 같게 맞춘다(PermissionScopeTest 와 같은 방식)
        Permission::where('identifier', 'sirsoft-board.boards.read')->firstOrFail()
            ->update(['resource_route_key' => 'board', 'owner_key' => 'created_by']);
        PermissionHelper::clearPermissionScopeCache();
    }

    /**
     * 위임 관리자를 만들고 로그인합니다 — 게시판 조회는 「본인만」 범위, 나머지는 인자대로.
     *
     * @param  string  $tag  역할 식별 꼬리
     * @param  bool  $canCreate  게시판 만들기 권한
     * @param  bool  $ownsSource  원본의 작성자를 이 관리자로 둘지 (= 원본이 조회 범위 안)
     * @param  string|null  $postsScope  원본 관리자 글 조회 범위 — 'all'·'self'·null(권한 없음)
     * @return User 위임 관리자
     */
    private function delegate(string $tag, bool $canCreate, bool $ownsSource, ?string $postsScope): User
    {
        $role = Role::firstOrCreate(
            ['identifier' => 'sirsoft-board.'.self::PREFIX.$tag],
            ['name' => ['ko' => "범위 위임 {$tag}", 'en' => "Scope delegate {$tag}"], 'is_active' => true]
        );

        $grants = [
            Permission::where('identifier', 'sirsoft-board.boards.read')->value('id') => ['scope_type' => 'self', 'granted_at' => now()],
        ];
        if ($canCreate) {
            $grants[Permission::where('identifier', 'sirsoft-board.boards.create')->value('id')] = ['scope_type' => null, 'granted_at' => now()];
        }
        if ($postsScope !== null) {
            $postsRead = Permission::where('identifier', "sirsoft-board.{$this->source->slug}.admin.posts.read")->firstOrFail();
            $grants[$postsRead->id] = ['scope_type' => $postsScope === 'all' ? null : 'self', 'granted_at' => now()];
        }
        $role->permissions()->syncWithoutDetaching($grants);

        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        DB::table('boards')->where('id', $this->source->id)->update(['created_by' => $ownsSource ? $user->id : $this->admin->id]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($user);

        return $user;
    }

    /**
     * 관리자 게시판 목록에서 원본 행을 찾습니다 (범위 밖이면 null).
     *
     * @return array<string, mixed>|null 행
     */
    private function sourceRow(): ?array
    {
        return collect($this->getJson(self::LIST_URL)->assertOk()->json('data.data'))
            ->firstWhere('id', $this->source->id);
    }

    /**
     * 원본을 복사해 저장하는 요청 본문을 만듭니다 — 복사 폼 데이터에서 권한 설정은 비우고 담당자는 요청한 관리자 본인으로.
     *
     * @param  User  $actor  요청할 관리자
     * @param  string  $slug  복사본 슬러그
     * @param  string  $mode  복사 범위 (settings|with_posts)
     * @return array<string, mixed> 요청 본문
     */
    private function copyPayload(User $actor, string $slug, string $mode): array
    {
        return [
            ...$this->form,
            'slug' => $slug,
            'name' => ['ko' => "복사본 {$slug}", 'en' => "Copy {$slug}"],
            'copy_from_board_id' => $this->source->id,
            'copy_mode' => $mode,
            'permissions' => [],
            'board_manager_ids' => [$actor->uuid],
            'board_step_ids' => [],
        ];
    }

    /**
     * 원본이 게시판 조회 범위 밖인 관리자가 `copy_from_board_id` 로 저장하면 403(auth.scope_denied)이고 게시판이 생기지 않는다.
     * 같은 권한의 관리자가 범위 안 원본을 복사하면 201 이다(결함 ⑤).
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects copy_store_checks_source_read_scope
     *
     * @return void 반환값 없음
     */
    public function test_copy_store_rejects_source_outside_read_scope(): void
    {
        $outside = $this->delegate('out', canCreate: true, ownsSource: false, postsScope: null);
        $res = $this->postJson(self::STORE_URL, $this->copyPayload($outside, self::PREFIX.'out-dst', 'settings'));
        $res->assertStatus(403);
        $this->assertSame(__('auth.scope_denied'), $res->json('message'));
        $this->assertNull(Board::where('slug', self::PREFIX.'out-dst')->first(), '범위 밖 원본으로 게시판이 생겼다');

        $inside = $this->delegate('in', canCreate: true, ownsSource: true, postsScope: null);
        $res = $this->postJson(self::STORE_URL, $this->copyPayload($inside, self::PREFIX.'in-dst', 'settings'));
        $this->assertSame(201, $res->status(), (string) json_encode($res->json(), JSON_UNESCAPED_UNICODE));
        $this->assertNotNull(Board::where('slug', self::PREFIX.'in-dst')->first());
    }

    /**
     * 목록 행 `abilities.can_copy_with_posts` 진리표 — 게시판 만들기 유무 × 원본 조회 범위 안/밖 × 원본 관리자 글 조회 전체/본인.
     * true 는 셋 다 충족(만들기 O·범위 안·전체)일 때만이다. 범위 밖 원본은 목록 행이 없고 서비스 판정도 false 다(D23·S15).
     *
     * @scenario mode=with_posts, ability=locked, outcome=failed
     *
     * @effects can_copy_with_posts_truth_table
     *
     * @return void 반환값 없음
     */
    public function test_can_copy_with_posts_truth_table(): void
    {
        $n = 0;
        foreach ([true, false] as $canCreate) {
            foreach ([true, false] as $inScope) {
                foreach (['all', 'self'] as $postsScope) {
                    $n++;
                    $label = sprintf('만들기=%s 범위=%s 글조회=%s', $canCreate ? 'O' : 'X', $inScope ? '안' : '밖', $postsScope);
                    $this->delegate("tt{$n}", $canCreate, $inScope, $postsScope);
                    $expected = $canCreate && $inScope && $postsScope === 'all';

                    $this->assertSame($expected, app(BoardCopyService::class)->canCopyWithPosts($this->source->fresh()), "서비스 판정 — {$label}");

                    $row = $this->sourceRow();
                    if (! $inScope) {
                        $this->assertNull($row, "범위 밖 원본은 목록에 없다 — {$label}");

                        continue;
                    }
                    $this->assertNotNull($row, "범위 안 원본은 목록에 있다 — {$label}");
                    $this->assertSame($expected, $row['abilities']['can_copy_with_posts'] ?? null, "목록 행 can_copy_with_posts — {$label}");
                }
            }
        }
        $this->assertSame(8, $n);
    }

    /**
     * 목록 행이 false(원본 관리자 글 조회가 본인 범위)인 관리자가 `copy_mode=with_posts` 로 저장하면 403 이고 메시지는
     * 「원본 게시판 전체 조회 권한이 없어 글 데이터를 복사할 수 없습니다」다. 같은 관리자의 「설정만」 저장은 201 이다.
     *
     * @scenario mode=with_posts, ability=locked, outcome=failed
     *
     * @effects with_posts_store_denied_message_when_ability_false
     *
     * @return void 반환값 없음
     */
    public function test_with_posts_store_denied_when_row_ability_false(): void
    {
        $actor = $this->delegate('deny', canCreate: true, ownsSource: true, postsScope: 'self');
        $this->assertFalse($this->sourceRow()['abilities']['can_copy_with_posts']);

        app()->setLocale('ko');
        $res = $this->postJson(self::STORE_URL, $this->copyPayload($actor, self::PREFIX.'deny-dst', 'with_posts'), ['Accept-Language' => 'ko']);
        $res->assertStatus(403);
        $this->assertSame('원본 게시판 전체 조회 권한이 없어 글 데이터를 복사할 수 없습니다', $res->json('message'));
        $this->assertNull(Board::where('slug', self::PREFIX.'deny-dst')->first());
        $this->assertSame(0, DB::table('board_copy_jobs')->where('source_board_id', $this->source->id)->count());

        $res = $this->postJson(self::STORE_URL, $this->copyPayload($actor, self::PREFIX.'deny-set', 'settings'));
        $this->assertSame(201, $res->status(), (string) json_encode($res->json(), JSON_UNESCAPED_UNICODE));
    }

    /**
     * 「게시판 만들기」만 있고 「게시판 조회」가 없는 관리자는 API 로도 복사할 수 없다 — 범위 검사는 권한이 아예 없는 사람을
     * 통과시키므로 보유를 따로 본다.
     *
     * @scenario mode=with_posts, ability=locked, outcome=failed
     *
     * @effects copy_store_requires_source_read_permission
     *
     * @return void 반환값 없음
     */
    public function test_copy_store_rejects_actor_without_board_read_permission(): void
    {
        $actor = $this->delegate('noread', canCreate: true, ownsSource: true, postsScope: 'all');
        $readId = Permission::where('identifier', 'sirsoft-board.boards.read')->value('id');
        $actor->roles()->firstOrFail()->permissions()->detach($readId);
        $this->app['auth']->forgetGuards();
        $this->actingAs($actor->fresh());

        foreach (['settings', 'with_posts'] as $i => $mode) {
            $slug = self::PREFIX.'noread-'.$i;
            $this->postJson(self::LIST_URL, $this->copyPayload($actor, $slug, $mode))->assertForbidden();
            $this->assertDatabaseMissing('boards', ['slug' => $slug]);
        }
        $this->assertFalse(app(BoardCopyService::class)->canCopyWithPosts($this->source));
    }

    /**
     * 복사 폼 데이터는 원본 글이 실제로 쓰는 분류를 싣는다 — 폼에서 지운 분류의 글이 분류 없이 복사된다고 저장 전에 알린다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects copy_form_reports_used_categories
     *
     * @return void 반환값 없음
     */
    public function test_copy_form_reports_categories_used_by_source_posts(): void
    {
        $row = [
            'board_id' => $this->source->id, 'title' => '글', 'content' => '본문', 'content_mode' => 'text', 'author_name' => '작성자',
            'ip_address' => '127.0.0.1', 'is_notice' => false, 'is_secret' => false, 'status' => 'published', 'trigger_type' => 'admin',
            'depth' => 0, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null,
        ];
        DB::table('board_posts')->insert([
            [...$row, 'category' => '질문'], [...$row, 'category' => '공지'], [...$row, 'category' => '질문'],
            [...$row, 'category' => null], [...$row, 'category' => ''], [...$row, 'category' => '버린 분류', 'deleted_at' => now()],
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin);
        $res = $this->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$this->source->id.'&copy_mode=with_posts')->assertOk();

        $this->assertSame(['공지', '질문'], $res->json('data.copy_source.used_categories'));
    }

    /**
     * 게시판 조회 범위(본인만) 밖 게시판의 관리자 글 목록은 서버 오류(500)가 아니라 403 이다.
     *
     * @scenario mode=with_posts, ability=locked, outcome=failed
     *
     * @effects admin_post_list_out_of_scope_is_403
     *
     * @return void 반환값 없음
     */
    public function test_admin_post_list_outside_board_scope_is_forbidden(): void
    {
        $url = "/api/modules/sirsoft-board/admin/board/{$this->source->slug}/posts";

        $this->delegate('listscope', canCreate: false, ownsSource: false, postsScope: 'all');
        $this->getJson($url)->assertForbidden()->assertJsonPath('message', __('auth.scope_denied'));

        $this->delegate('listscope2', canCreate: false, ownsSource: true, postsScope: 'all');
        $this->getJson($url)->assertOk();
    }

    /**
     * 한국어 이름만 있는 게시판의 활동 로그도 다른 언어로 볼 때 이름이 비지 않는다.
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects activity_log_board_name_falls_back
     *
     * @return void 반환값 없음
     */
    public function test_activity_log_shows_korean_only_board_name_in_other_locales(): void
    {
        config(['queue.default' => 'sync']);
        $board = app(BoardService::class)->createBoard([
            'slug' => self::PREFIX.'koonly', 'name' => ['ko' => '한글이름만'], 'type' => 'default', 'board_manager_ids' => [$this->admin->uuid],
        ]);
        app(BoardService::class)->updateBoard($board->id, ['per_page' => 21]);

        $logs = ActivityLog::where('loggable_type', $board->getMorphClass())->where('loggable_id', $board->id)->get();
        $this->assertGreaterThanOrEqual(2, $logs->count());
        foreach (['en', 'ja', 'ko'] as $locale) {
            app()->setLocale($locale);
            foreach ($logs as $log) {
                $this->assertStringContainsString('한글이름만', $log->localized_description, "{$locale} · {$log->action}");
            }
        }
        app()->setLocale('ko');
    }
}
