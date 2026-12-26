<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../ModuleTestCase.php';

use App\Contracts\Extension\StorageInterface;
use App\Extension\HookManager;
use App\Fields\FieldSetRegistry;
use App\Models\FieldDefinition;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\FieldDefinitionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Http\Resources\BoardResource;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Models\PostTemplate;
use Modules\Sirsoft\Board\Repositories\Contracts\AttachmentRepositoryInterface;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\ContentMedia\BoardContentMediaStore;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 복제(copyBoard) 회귀 테스트
 *
 * 16:
 *  - 16-(1) 복제 저장 시 board_manager_ids 누락 → 422
 *  - 16-(2) 복제 시 권한 미복사 + 역할 identifier 교차 게시판 누수
 *
 * copyBoard() 가 역할/관계 파생 5필드(board_manager_ids/board_managers/
 * board_step_ids/board_steps/permissions)를 채워 반환하고, permissions 의
 * roles 에서 옛 slug 스코프(manager/step) identifier 를 제거하는지 검증한다.
 */
class BoardCloneTest extends ModuleTestCase
{
    private User $adminUser;

    private BoardService $boardService;

    /**
     * 각 테스트 전에 필요한 상태를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 이전 실행 잔여 정리 (DatabaseTransactions 비활성 환경 호환)
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('permissions')->where('identifier', 'like', 'sirsoft-board.clone-src-%')->delete();
        DB::table('permissions')->where('identifier', 'like', 'sirsoft-board.clone-dst-%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.clone-src-%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.clone-dst-%')->delete();
        DB::table('boards')->where('slug', 'like', 'clone-src-%')->delete();
        DB::table('boards')->where('slug', 'like', 'clone-dst-%')->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        // 게시판 유형(basic) 보장 — store API 의 type 검증에 필요
        if (! Schema::hasTable('board_types')) {
            $this->artisan('migrate', [
                '--path' => $this->getModuleBasePath().'/database/migrations',
                '--realpath' => true,
            ]);
        }
        BoardType::firstOrCreate(
            ['slug' => 'default'],
            ['name' => ['ko' => '기본', 'en' => 'Default'], 'is_active' => true, 'is_default' => true]
        );

        // 게시판 권한을 가진 관리자 (form-data/store API 의 permission 미들웨어 통과)
        $this->adminUser = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.delete',
        ]);
        $this->actingAs($this->adminUser);

        $this->boardService = app(BoardService::class);
    }

    /**
     * manager 사용자가 지정된 원본 게시판을 생성합니다.
     *
     * @param  string  $slug  만들 게시판 슬러그
     * @param  User  $manager  관리자로 지정할 사용자
     * @param  User|null  $step  스텝으로 지정할 사용자(없으면 비움)
     * @return Board 만든 원본 게시판
     */
    private function createSourceBoardWithManager(string $slug, User $manager, ?User $step = null): Board
    {
        return $this->boardService->createBoard([
            'slug' => $slug,
            'name' => ['ko' => "복제원본 {$slug}", 'en' => "Source {$slug}"],
            'type' => 'default',
            'board_manager_ids' => [$manager->uuid],
            'board_step_ids' => $step ? [$step->uuid] : [],
        ]);
    }

    /**
     * 16-(1)/(2): copyBoard 반환에 board_manager_ids 와 manager 객체 배열이 채워진다.
     *
     * @scenario original_permissions=default
     *
     * @effects clone_includes_manager_ids, clone_includes_manager_objects_with_labels, board_copy_still_resolves_roles
     *
     * @return void 반환값 없음
     */
    public function test_copy_board_includes_manager_ids_and_objects(): void
    {
        $manager = User::factory()->create(['name' => 'Manager One']);
        $board = $this->createSourceBoardWithManager('clone-src-1', $manager);

        $copyData = $this->boardService->copyBoard($board->id);

        // 16-(1): board_manager_ids 가 원본 manager uuid 를 포함 (누락 시 422)
        $this->assertArrayHasKey('board_manager_ids', $copyData);
        $this->assertContains($manager->uuid, $copyData['board_manager_ids']);

        // 16-(2): board_managers 객체 배열이 라벨 데이터({uuid,name,email})를 포함
        $this->assertArrayHasKey('board_managers', $copyData);
        $managerObj = collect($copyData['board_managers'])->firstWhere('uuid', $manager->uuid);
        $this->assertNotNull($managerObj, 'board_managers 에 원본 manager 객체가 없습니다.');
        $this->assertSame($manager->name, $managerObj['name']);
        $this->assertSame($manager->email, $managerObj['email']);

        // step 키도 존재 (빈 배열이라도)
        $this->assertArrayHasKey('board_step_ids', $copyData);
        $this->assertArrayHasKey('board_steps', $copyData);

        // add_to_menu 는 boolean 으로 채워져야 한다 (누락 시 폼 Toggle 이 undefined 로
        // 초기화되어 저장 시 boolean 검증에 걸림 → 422)
        $this->assertArrayHasKey('add_to_menu', $copyData);
        $this->assertIsBool($copyData['add_to_menu']);
    }

    /**
     * 4-3 형식 일치: copyBoard 의 role 데이터가 BoardResource 산출과 동일 구조여야 한다.
     *
     * @scenario original_permissions=default
     *
     * @effects clone_role_data_matches_resource_output
     *
     * @return void 반환값 없음
     */
    public function test_copy_board_role_data_matches_resource_output(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Match']);
        $step = User::factory()->create(['name' => 'Step Match']);
        $board = $this->createSourceBoardWithManager('clone-src-2', $manager, $step);

        $copyData = $this->boardService->copyBoard($board->id);

        $expected = BoardResource::getBoardRoleData(
            "sirsoft-board.{$board->slug}"
        );

        $this->assertSame($expected['board_manager_ids'], $copyData['board_manager_ids']);
        $this->assertSame($expected['board_managers'], $copyData['board_managers']);
        $this->assertSame($expected['board_step_ids'], $copyData['board_step_ids']);
        $this->assertSame($expected['board_steps'], $copyData['board_steps']);
    }

    /**
     * 4-4 (C) 누수 차단: copyBoard 반환 permissions 의 roles 에 옛 slug 스코프
     * manager/step identifier 가 없어야 하고, 비-스코프 역할은 보존되어야 한다.
     *
     * @scenario original_permissions=custom
     *
     * @effects clone_strips_old_slug_scope_roles, clone_preserves_non_scope_roles
     *
     * @return void 반환값 없음
     */
    public function test_copy_board_strips_old_slug_scope_roles_but_keeps_others(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Leak']);
        $board = $this->createSourceBoardWithManager('clone-src-3', $manager);

        // 원본 권한에 비-스코프 역할(member)을 하나 추가해 보존 여부 검증
        $memberRole = Role::firstOrCreate(
            ['identifier' => 'member'],
            ['name' => ['ko' => '회원', 'en' => 'Member']]
        );
        $permission = Permission::where('identifier', "sirsoft-board.{$board->slug}.posts.read")->first();
        $this->assertNotNull($permission, 'posts.read 권한이 생성되지 않았습니다.');
        $permission->roles()->syncWithoutDetaching([$memberRole->id]);

        $copyData = $this->boardService->copyBoard($board->id);

        $this->assertArrayHasKey('permissions', $copyData);

        $oldManager = "sirsoft-board.{$board->slug}.manager";
        $oldStep = "sirsoft-board.{$board->slug}.step";

        $foundMember = false;
        foreach ($copyData['permissions'] as $key => $roles) {
            $roles = is_array($roles) ? $roles : (array) $roles;
            $this->assertNotContains($oldManager, $roles, "{$key} 권한에 옛 slug manager 역할이 남아있습니다 (누수).");
            $this->assertNotContains($oldStep, $roles, "{$key} 권한에 옛 slug step 역할이 남아있습니다 (누수).");
            if (in_array('member', $roles, true)) {
                $foundMember = true;
            }
        }

        $this->assertTrue($foundMember, '비-스코프 역할(member)이 복제 permissions 에서 유실되었습니다.');
    }

    /**
     * 16-(1) 저장 회귀: form-data(copy_id) 응답을 그대로 새 slug 만 바꿔 저장하면
     * 422 가 아니라 201 로 생성되고, manager 명단이 원본과 동일하게 승계된다.
     *
     * @scenario original_permissions=default
     *
     * @effects clone_saved_201, managers_copied
     *
     * @return void 반환값 없음
     */
    public function test_clone_form_data_saves_201_and_inherits_managers(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Save']);
        $source = $this->createSourceBoardWithManager('clone-src-save', $manager);

        // 복제 폼 데이터 로드 (실제 컨트롤러 경로: copy_id → copyBoard + formatPermissionsForFrontend)
        $formResponse = $this->actingAs($this->adminUser)
            ->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$source->id);
        $formResponse->assertStatus(200);
        $form = $formResponse->json('data');

        // 폼이 그대로 보내는 payload 를 모사 (새 slug 만 변경)
        $form['slug'] = 'clone-dst-save';
        $payload = $form;

        $storeResponse = $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-board/admin/boards', $payload);

        // 422 아님 → 201
        $storeResponse->assertStatus(201);

        // manager 명단 승계 확인
        $newManagerRole = Role::where('identifier', 'sirsoft-board.clone-dst-save.manager')->first();
        $this->assertNotNull($newManagerRole);
        $this->assertTrue(
            $newManagerRole->users()->where('users.id', $manager->id)->exists(),
            '복제본 manager 역할에 원본 manager 가 승계되지 않았습니다.'
        );
    }

    /**
     * 16-(2) 누수 차단 (Feature): 복제 저장 후 새 게시판 권한에 원본 slug 스코프
     * 역할(sirsoft-board.{src}.manager/step)이 attach 되지 않는다 (교차 게시판 누수 0).
     *
     * @scenario original_permissions=custom
     *
     * @effects permissions_copied, no_cross_board_role_leak
     *
     * @return void 반환값 없음
     */
    public function test_clone_save_does_not_leak_source_scope_roles(): void
    {
        $manager = User::factory()->create(['name' => 'Manager NoLeak']);
        $source = $this->createSourceBoardWithManager('clone-src-leak', $manager);

        $form = $this->actingAs($this->adminUser)
            ->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$source->id)
            ->json('data');
        $form['slug'] = 'clone-dst-leak';

        $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-board/admin/boards', $form)
            ->assertStatus(201);

        // 새 게시판 권한 전체를 순회하며 원본 스코프 역할 부재 확인
        $newPermissions = Permission::where('identifier', 'like', 'sirsoft-board.clone-dst-leak.%')->get();
        $this->assertNotEmpty($newPermissions, '복제본 권한이 생성되지 않았습니다.');

        $srcManager = 'sirsoft-board.clone-src-leak.manager';
        $srcStep = 'sirsoft-board.clone-src-leak.step';

        foreach ($newPermissions as $permission) {
            $assigned = $permission->roles()->pluck('identifier')->toArray();
            $this->assertNotContains($srcManager, $assigned, "{$permission->identifier} 에 원본 manager 역할 누수.");
            $this->assertNotContains($srcStep, $assigned, "{$permission->identifier} 에 원본 step 역할 누수.");
        }
    }

    /**
     * 권한 양성 복사: 원본의 커스텀 역할 할당(member)이 복제 저장 후 새 게시판
     * 동일 권한에 그대로 복사된다. (누수 차단과 별개로, 의도 권한이 실제 승계되는지)
     *
     * @scenario original_permissions=custom
     *
     * @effects permissions_copied, custom_role_assignment_preserved
     *
     * @return void 반환값 없음
     */
    public function test_clone_save_copies_custom_role_assignment(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Custom']);
        $source = $this->createSourceBoardWithManager('clone-src-custom', $manager);

        // 원본 posts.read 권한에 비-스코프 커스텀 역할(member) 할당
        $memberRole = Role::firstOrCreate(
            ['identifier' => 'member'],
            ['name' => ['ko' => '회원', 'en' => 'Member']]
        );
        $srcPerm = Permission::where('identifier', "sirsoft-board.{$source->slug}.posts.read")->first();
        $this->assertNotNull($srcPerm);
        $srcPerm->roles()->syncWithoutDetaching([$memberRole->id]);

        // 복제 폼 로드 → 새 slug 저장
        $form = $this->actingAs($this->adminUser)
            ->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$source->id)
            ->json('data');
        $form['slug'] = 'clone-dst-custom';

        $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-board/admin/boards', $form)
            ->assertStatus(201);

        // 새 게시판 posts.read 권한에 member 역할이 복사되어야 한다
        $dstPerm = Permission::where('identifier', 'sirsoft-board.clone-dst-custom.posts.read')->first();
        $this->assertNotNull($dstPerm, '복제본 posts.read 권한이 생성되지 않았습니다.');
        $assigned = $dstPerm->roles()->pluck('identifier')->toArray();
        $this->assertContains('member', $assigned, '원본의 커스텀 역할(member)이 복제본에 복사되지 않았습니다.');
    }

    /**
     * 추가버그(1): copyBoard 반환에 add_to_menu 가 boolean 으로 채워져,
     * 복제 폼 저장이 boolean 검증(422)에 걸리지 않는다.
     *
     * @scenario original_permissions=default
     *
     * @effects clone_includes_add_to_menu_boolean
     *
     * @return void 반환값 없음
     */
    public function test_copy_board_includes_add_to_menu_as_boolean(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Menu']);
        $source = $this->createSourceBoardWithManager('clone-src-menu', $manager);

        $copyData = $this->boardService->copyBoard($source->id);

        $this->assertArrayHasKey('add_to_menu', $copyData);
        $this->assertIsBool($copyData['add_to_menu']);
    }

    /**
     * 복제는 링크·첨부 설정 4개(use_link·link_count·show_download_count·use_file_description)를 원본 값으로 옮긴다.
     *
     * copyBoard 반환(복제 폼 초기값)에 원본 값이 실리고, 그 폼을 그대로 저장한 새 게시판도 같은 값을 가진다.
     * 기본값(전부 꺼짐·개수 2)과 다른 값으로 원본을 만들어, 기본값으로 채워져 우연히 같아지는 경우를 가른다.
     *
     * @scenario original_permissions=default
     *
     * @effects clone_copies_link_and_attachment_settings
     *
     * @return void 반환값 없음
     */
    public function test_copy_board_carries_link_and_attachment_settings(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Link']);
        $source = $this->createSourceBoardWithManager('clone-src-link', $manager);
        $source->update([
            'use_link' => true,
            'link_count' => 4,
            'show_download_count' => true,
            'use_file_description' => true,
        ]);

        $copyData = $this->boardService->copyBoard($source->id);

        $this->assertTrue($copyData['use_link']);
        $this->assertSame(4, $copyData['link_count']);
        $this->assertTrue($copyData['show_download_count']);
        $this->assertTrue($copyData['use_file_description']);

        // 복제 폼(form-data?copy_id) 응답을 새 slug 로만 바꿔 저장 — 새 게시판도 같은 값
        $form = $this->actingAs($this->adminUser)
            ->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$source->id)
            ->assertStatus(200)
            ->json('data');
        $form['slug'] = 'clone-dst-link';

        $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-board/admin/boards', $form)
            ->assertStatus(201);

        $copied = Board::where('slug', 'clone-dst-link')->firstOrFail();
        $this->assertTrue($copied->use_link);
        $this->assertSame(4, $copied->link_count);
        $this->assertTrue($copied->show_download_count);
        $this->assertTrue($copied->use_file_description);
    }

    /**
     * 추가버그(2): add_to_menu 검증 실패 메시지가 필드명(add_to_menu)이 아니라
     * 한글 라벨로 치환되어 노출된다.
     *
     * @effects add_to_menu_validation_uses_translated_label
     *
     * @return void 반환값 없음
     */
    public function test_add_to_menu_validation_error_uses_translated_label(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Label']);

        // 한글 라벨 치환을 결정적으로 검증하기 위해 locale 고정
        app()->setLocale('ko');

        $payload = [
            'slug' => 'clone-dst-label',
            'name' => ['ko' => '라벨 테스트', 'en' => 'Label Test'],
            'type' => 'default',
            'board_manager_ids' => [$manager->uuid],
            'add_to_menu' => 'not-a-boolean', // boolean 위반 유도
        ];

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/modules/sirsoft-board/admin/boards', $payload, ['Accept-Language' => 'ko']);

        $response->assertStatus(422);
        $message = $response->json('errors.add_to_menu.0') ?? $response->json('message');

        // 원시 필드명(add_to_menu / "add to menu")이 그대로 노출되지 않고 한글 라벨로 치환되어야 함
        $this->assertStringNotContainsString('add to menu', (string) $message);
        $this->assertStringNotContainsString('add_to_menu', (string) $message);
        $this->assertStringContainsString('관리자 메뉴에 표시', (string) $message);
    }

    /**
     * 복제 폼 데이터(form-data?copy_id)를 그대로 새 슬러그로 저장하고 복사본을 돌려줍니다.
     *
     * @param  Board  $source  원본 게시판
     * @param  string  $slug  복사본 슬러그
     * @return Board 복사본 게시판
     */
    private function saveCopy(Board $source, string $slug): Board
    {
        $form = $this->actingAs($this->adminUser)
            ->getJson('/api/modules/sirsoft-board/admin/boards/form-data?copy_id='.$source->id)
            ->assertStatus(200)
            ->json('data');
        $form['slug'] = $slug;

        $res = $this->actingAs($this->adminUser)->postJson('/api/modules/sirsoft-board/admin/boards', $form);
        $this->assertSame(201, $res->status(), (string) json_encode($res->json('errors'), JSON_UNESCAPED_UNICODE));

        return Board::where('slug', $slug)->firstOrFail();
    }

    /**
     * 게시판에 글 추가 항목 하나를 정의합니다.
     *
     * @param  Board  $board  게시판
     * @param  string  $key  항목 키
     * @return FieldDefinition 항목
     */
    private function defineField(Board $board, string $key): FieldDefinition
    {
        app(FieldSetRegistry::class)->flush();
        $set = app(FieldSetRegistry::class)->get(PostFields::setKey($board));
        $this->assertNotNull($set, '게시판의 글 추가 항목 집합이 등록돼 있어야 한다');

        return app(FieldDefinitionService::class)->create($set, [
            'key' => $key,
            'type' => 'text',
            'name' => ['ko' => $key.' 이름', 'en' => $key.' name'],
            'enabled' => true,
            'required' => false,
        ]);
    }

    /**
     * 순서·잠금·운영자 수정 기록을 원본 기본값과 다르게 매긴 항목 두 개를 원본에 만들고 복사합니다.
     *
     * @param  string  $suffix  슬러그 꼬리
     * @return array{0: Board, 1: Board} 원본, 복사본
     */
    private function copyWithTunedFields(string $suffix): array
    {
        $manager = User::factory()->create(['name' => 'Manager Fields']);
        $source = $this->createSourceBoardWithManager('clone-src-'.$suffix, $manager);
        $first = $this->defineField($source, 'cf_first');
        $second = $this->defineField($source, 'cf_second');
        // 만든 순서와 반대로 순서를 매기고 잠금·운영자 수정 기록을 붙인다 — 만들기 경로의 기본값과 다른 값
        FieldDefinition::whereKey($first->id)->toBase()->update([
            'sort_order' => 7,
            'locks' => json_encode(['required' => 'fields.locks.default']),
            'user_overrides' => json_encode(['name.ko', 'required']),
        ]);
        FieldDefinition::whereKey($second->id)->toBase()->update(['sort_order' => 3]);

        return [$source, $this->saveCopy($source, 'clone-dst-'.$suffix)];
    }

    /**
     * 게시판의 항목 정의를 키 순으로 [키, 순서, 잠금, 운영자 수정 기록] 으로 읽습니다.
     *
     * @param  Board  $board  게시판
     * @return array<int, array{0: string, 1: int, 2: mixed, 3: mixed}> 항목 목록
     */
    private function fieldShape(Board $board): array
    {
        return FieldDefinition::query()->where('field_set', PostFields::setKey($board))->orderBy('key')->get()
            ->map(fn (FieldDefinition $d) => [$d->key, (int) $d->sort_order, $d->locks, $d->user_overrides])->all();
    }

    /**
     * 결함 ⑦: 복사는 글 추가 항목 정의의 순서(sort_order)·잠금(locks)을 원본 그대로 옮긴다. 만들기 경로는 순서를 맨 끝 값으로
     * 새로 매기고 잠금을 받지 않아, 종전 복사본은 순서가 뒤섞이고 잠금이 풀렸다.
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects clone_post_field_definitions_keep_sort_order_locks_overrides
     *
     * @return void 반환값 없음
     */
    public function test_copy_keeps_field_definition_sort_order_and_locks(): void
    {
        [$source, $copy] = $this->copyWithTunedFields('fields');

        $pick = fn (array $rows) => array_map(fn (array $r) => [$r[0], $r[1], $r[2]], $rows);
        $this->assertSame([
            ['cf_first', 7, ['required' => 'fields.locks.default']],
            ['cf_second', 3, null],
        ], $pick($this->fieldShape($copy)));
        $this->assertSame($pick($this->fieldShape($source)), $pick($this->fieldShape($copy)));
    }

    /**
     * 결함 ⑦: 복사는 글 추가 항목 정의의 운영자 수정 기록(user_overrides)도 원본 그대로 옮긴다(계획 C-6 「user_overrides 를 넘기게」).
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects clone_post_field_definitions_keep_sort_order_locks_overrides
     *
     * @return void 반환값 없음
     */
    public function test_copy_keeps_field_definition_user_overrides(): void
    {
        [$source, $copy] = $this->copyWithTunedFields('fields-ov');

        $pick = fn (array $rows) => array_map(fn (array $r) => [$r[0], $r[3]], $rows);
        $this->assertSame([
            ['cf_first', ['name.ko', 'required']],
            ['cf_second', null],
        ], $pick($this->fieldShape($copy)), '복사본 항목의 운영자 수정 기록이 원본과 다르다');
    }

    /**
     * 결함 ⑦: 복사는 글쓰기 양식 본문의 본문 미디어를 복사본 게시판 폴더의 새 파일로 복제하고 주소를 바꿔 쓴다.
     * 원본 게시판을 지워 원본 파일이 사라져도 복사본 양식의 그림 파일은 남는다.
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects clone_post_template_content_media_rewritten, clone_post_template_media_visible_to_writers
     *
     * @return void 반환값 없음
     */
    public function test_copy_duplicates_template_media_and_rewrites_address(): void
    {
        $storage = (fn () => $this->storage)->call(app(PostRelocationService::class));
        $this->assertInstanceOf(StorageInterface::class, $storage);

        $manager = User::factory()->create(['name' => 'Manager Template']);
        $source = $this->createSourceBoardWithManager('clone-src-tpl', $manager);

        $stored = Str::uuid()->toString().'.png';
        $sourcePath = 'clone-src-tpl/content-media/2026/12/21/'.$stored;
        $storage->put('attachments', $sourcePath, 'png-bytes');
        // 양식 본문 그림은 글에 매이지 않은 행(board_id 0·글 없음)이다
        $media = Attachment::create([
            'board_id' => 0, 'post_id' => null, 'temp_key' => null, 'original_filename' => 'tpl.png',
            'stored_filename' => $stored, 'disk' => $storage->getDisk(), 'path' => $sourcePath,
            'mime_type' => 'image/png', 'size' => 9, 'collection' => Attachment::COLLECTION_CONTENT_MEDIA, 'order' => 1,
        ]);
        $sourceUrl = '/api/modules/sirsoft-board/boards/clone-src-tpl/content-media/'.$media->hash;
        PostTemplate::create([
            'board_id' => $source->id, 'name' => ['ko' => '그림 양식', 'en' => 'Image template'],
            'content' => '<p>양식</p><img src="'.$sourceUrl.'">', 'content_mode' => 'html',
            'is_default' => false, 'is_active' => true, 'sort_order' => 1,
        ]);

        $copy = $this->saveCopy($source, 'clone-dst-tpl');

        $content = (string) PostTemplate::where('board_id', $copy->id)->value('content');
        $this->assertStringNotContainsString('/boards/clone-src-tpl/', $content, '복사본 양식이 원본 게시판 주소를 가리킨다');
        $this->assertSame(1, preg_match('#/boards/clone-dst-tpl/content-media/([A-Za-z0-9]{12})#', $content, $m), '복사본 양식이 새 주소를 가리킨다');
        $this->assertNotSame($media->hash, $m[1], '새 해시');

        $copiedRow = Attachment::where('hash', $m[1])->firstOrFail();
        $this->assertStringStartsWith('clone-dst-tpl/content-media/', (string) $copiedRow->path);
        $this->assertNotSame($sourcePath, $copiedRow->path, '새 파일');

        // 글을 쓰려고 양식을 불러온 회원에게 복사본 양식 그림이 보이고, 글을 올리면 자기 글로 복제할 수 있다
        $copyUrl = '/api/modules/sirsoft-board/boards/clone-dst-tpl/content-media/'.$m[1];
        $member = $this->createUser();
        $this->actingAs($member)->get($copyUrl)->assertOk();
        $store = app(BoardContentMediaStore::class);
        $this->assertTrue($store->mayClone($store->context('clone-dst-tpl', $copy), $copiedRow), '글을 올릴 때 양식 그림을 복제하지 못한다');

        // 편집 중인 남의 임시 그림(임시 키 있음)은 주소를 알아도 보이지 않는다
        $temp = app(AttachmentRepositoryInterface::class)->duplicate($copiedRow, ['temp_key' => 'someone-else']);
        $this->actingAs($member)->get('/api/modules/sirsoft-board/boards/clone-dst-tpl/content-media/'.$temp->hash)->assertForbidden();

        // 게시판을 읽지도 쓰지도 못하는 사람에게는 양식 그림도 보이지 않는다
        $permissionIds = Permission::whereIn('identifier', ['sirsoft-board.clone-dst-tpl.posts.read', 'sirsoft-board.clone-dst-tpl.posts.write'])->pluck('id');
        Role::query()->get()->each(fn (Role $role) => $role->permissions()->detach($permissionIds));
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::findOrFail($member->id))->get($copyUrl)->assertForbidden();

        // 원본 게시판을 지우면 원본 폴더(그림 포함)가 사라지지만 복사본 양식 그림은 남는다
        $this->boardService->deleteBoard($source->id);
        $this->assertFalse($storage->exists('attachments', $sourcePath), '전제 — 원본 그림 파일이 지워졌다');
        $this->assertTrue($storage->exists('attachments', (string) $copiedRow->path), '원본 삭제 뒤 복사본 양식 그림 파일이 사라졌다');

        $storage->delete('attachments', (string) $copiedRow->path);
    }

    /**
     * S23: 「설정만」 복사도 끝에 게시판 단위 훅 `sirsoft-board.board.after_copy` 를 한 번(mode=settings) 내고, 활동 로그
     * `board.copy` 를 한 줄 남긴다 — 설명은 「원본 → 복사본, 설정만」(board_copy) 이고 인자에 source_name·board_name·posts 가 있다.
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects settings_copy_fires_after_copy_hook_once, settings_copy_activity_logged
     *
     * @return void 반환값 없음
     */
    public function test_settings_copy_fires_after_copy_hook_and_activity_log(): void
    {
        $calls = [];
        HookManager::addAction('sirsoft-board.board.after_copy', function ($source, $target, $mode, $counts = []) use (&$calls): void {
            $calls[] = [(int) $source->id, (string) $target->slug, $mode, $counts];
        });

        $manager = User::factory()->create(['name' => 'Manager Hook']);
        $source = $this->createSourceBoardWithManager('clone-src-hook', $manager);

        $copy = $this->saveCopy($source, 'clone-dst-hook');

        $this->assertSame([[(int) $source->id, 'clone-dst-hook', 'settings', []]], $calls, 'after_copy 훅 1회(mode=settings)');

        $logs = DB::table('activity_logs')->where('action', 'board.copy')
            ->where('loggable_type', $copy->getMorphClass())->where('loggable_id', $copy->id)->get();
        $this->assertCount(1, $logs, '활동 로그 board.copy 1건');
        $this->assertSame('sirsoft-board::activity_log.description.board_copy_settings', $logs[0]->description_key);
        $params = json_decode((string) $logs[0]->description_params, true);
        $this->assertSame(['source_name', 'board_name', 'posts'], array_keys($params));
        $this->assertSame(0, $params['posts']);
        $this->assertStringContainsString('복제원본 clone-src-hook', (string) json_encode($params['source_name'], JSON_UNESCAPED_UNICODE));
        $properties = json_decode((string) $logs[0]->properties, true);
        $this->assertSame('settings', $properties['mode']);
        $this->assertSame((int) $source->id, (int) $properties['source_board_id']);
        $this->assertSame((int) $this->adminUser->id, (int) $logs[0]->user_id);
    }

    /**
     * 1.3.2 까지 남은 복사 로그(복사본 이름만 실은 `board_copy`)는 새 문구로 바뀌지 않아 자리표시자 없이 그대로 읽힌다.
     *
     * @scenario mode=settings, ability=allowed, outcome=completed
     *
     * @effects settings_copy_activity_logged
     *
     * @return void 반환값 없음
     */
    public function test_legacy_copy_log_rows_render_without_placeholders(): void
    {
        foreach (['ko', 'en'] as $locale) {
            $legacy = __('sirsoft-board::activity_log.description.board_copy', ['board_name' => 'OLD'], $locale);
            $this->assertStringContainsString('OLD', $legacy);
            $this->assertStringNotContainsString(':', str_replace(['OLD'], '', $legacy), "{$locale} 옛 로그 문구에 치환되지 않은 자리표시자가 없다");

            $settings = __('sirsoft-board::activity_log.description.board_copy_settings', ['source_name' => 'SRC', 'board_name' => 'DST', 'posts' => 0], $locale);
            $this->assertStringContainsString('SRC', $settings);
            $this->assertStringContainsString('DST', $settings);
        }
    }
}
