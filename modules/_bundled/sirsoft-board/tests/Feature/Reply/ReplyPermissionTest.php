<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Reply;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 답변글 작성 권한(posts.write-reply) 진리표
 *
 * 답변은 `posts.write-reply` 로, 새 글은 `posts.write` 로 판정한다. 회원인 원글 작성자는 답변 권한이 없어도 자기 글 묶음에
 * 답변할 수 있다(S11). 폼 데이터·폼 메타·저장 세 경로가 같은 결과를 낸다.
 *
 * 진리표(계획 8절): (write O/X) × (write-reply O/X) × (원글 작성자·묶음 안 다른 답변의 작성자·비회원 원글 묶음의 회원·남의 묶음의
 * 원글 작성자) × (묶음의 원글·묶음 안 답변). 작성자 예외는 회원 원글에만 있다 — 비회원 원글 묶음엔 예외가 없다. 비밀글·공지·깊이 초과
 * 규칙은 작성자 예외와 답변 권한 뒤에 그대로 걸린다.
 *
 * @scenario board-reply-html-permission
 */
class ReplyPermissionTest extends BoardTestCase
{
    protected static bool $mirrorListWithRead = false;

    private User $member;

    private User $author;

    private int $rootId;

    /**
     * 답변을 켠 게시판과 회원 원글을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->updateBoardSettings(['use_reply' => true, 'max_reply_depth' => 3]);
        $this->member = $this->createUser();
        $this->author = $this->createUser();
        $this->rootId = $this->createTestPost(['user_id' => $this->author->id, 'title' => '원글']);
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키로 바꿉니다.
     *
     * @param  array<int, string>  $keys  권한 키
     * @return void 반환값 없음
     */
    private function setUserPermissions(array $keys): void
    {
        $role = Role::where('identifier', 'user')->first();
        $role->permissions()->detach($role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id'));
        foreach ($keys as $key) {
            $perm = Permission::firstOrCreate(['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"], ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
        // 한 시험 안에서 권한을 바꿔 다시 요청할 때 모델에 남은 권한 캐시가 이전 판정을 돌려주지 않게 비운다
        $this->member->flushPermissionCaches();
        $this->member->unsetRelation('roles');
        $this->author->flushPermissionCaches();
        $this->author->unsetRelation('roles');
    }

    /**
     * 사용자 글 저장(답변 포함)을 요청합니다.
     *
     * @param  User  $user  요청자
     * @param  int|null  $parentId  부모 글 ID (없으면 원글)
     * @return TestResponse 응답
     */
    private function store(User $user, ?int $parentId)
    {
        return $this->actingAs($user, 'sanctum')->postJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts", array_filter([
            'title' => '답변 시험',
            'content' => '답변 본문입니다. 열 글자를 넘깁니다.',
            'parent_id' => $parentId,
        ], fn ($v) => $v !== null));
    }

    /**
     * 사용자 답변 폼 데이터를 요청합니다.
     *
     * @param  User  $user  요청자
     * @param  int  $parentId  부모 글 ID
     * @return TestResponse 응답
     */
    private function formData(User $user, int $parentId)
    {
        return $this->actingAs($user, 'sanctum')->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/form-data?parent_id={$parentId}");
    }

    /**
     * 글쓰기만 있는 회원은 남의 글에 답변할 수 없다 — 저장·폼 데이터 모두 403.
     *
     * @scenario surface=store, access=denied
     *
     * @effects write_without_write_reply_cannot_reply
     *
     * @return void 반환값 없음
     */
    public function test_write_without_write_reply_cannot_reply(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);

        $this->store($this->member, $this->rootId)->assertStatus(403);
        $this->formData($this->member, $this->rootId)->assertStatus(403);
        $this->store($this->member, null)->assertSuccessful();
    }

    /**
     * 답변 권한만 있는 회원은 답변은 쓰고 새 글은 못 쓴다.
     *
     * @scenario surface=store, access=allowed
     *
     * @effects write_reply_without_write_can_reply_only
     *
     * @return void 반환값 없음
     */
    public function test_write_reply_without_write_can_reply_only(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);

        $this->formData($this->member, $this->rootId)->assertOk();
        $this->store($this->member, $this->rootId)->assertSuccessful();
        $this->store($this->member, null)->assertStatus(403);
    }

    /**
     * 회원인 원글 작성자는 답변 권한이 없어도 자기 글 묶음에 답변한다(S11).
     *
     * @scenario surface=store, access=allowed
     *
     * @effects root_author_can_reply_without_write_reply
     *
     * @return void 반환값 없음
     */
    public function test_root_author_can_reply_without_write_reply(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);

        $this->store($this->author, $this->rootId)->assertSuccessful();
    }

    /**
     * 공지에는 답변 권한이 있어도 답변할 수 없다(결함 ④ 묶음 — 폼 데이터 단계에서 403).
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects notice_cannot_be_replied
     *
     * @return void 반환값 없음
     */
    public function test_notice_cannot_be_replied_in_form_data(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $noticeId = $this->createTestPost(['is_notice' => true, 'title' => '공지']);

        $this->formData($this->member, $noticeId)->assertStatus(403);
    }

    /**
     * 글 응답의 can_write_reply 는 작성자 예외를 반영한다.
     *
     * @scenario surface=post_ability, access=allowed
     *
     * @effects root_author_can_reply_without_write_reply
     *
     * @return void 반환값 없음
     */
    public function test_post_ability_reflects_author_exception(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);

        $mine = $this->actingAs($this->author, 'sanctum')->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$this->rootId}");
        $mine->assertOk();
        $this->assertTrue((bool) $mine->json('data.abilities.can_write_reply'));

        $other = $this->actingAs($this->member, 'sanctum')->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$this->rootId}");
        $this->assertFalse((bool) $other->json('data.abilities.can_write_reply'));
    }

    /**
     * 답변 권한도 없고 원글 작성자도 아닌 회원의 글 응답은 can_write_reply 가 거짓이다(버튼을 그리지 않는다).
     *
     * @scenario surface=post_ability, access=denied
     *
     * @effects write_without_write_reply_cannot_reply
     *
     * @return void 반환값 없음
     */
    public function test_post_ability_is_false_without_write_reply_for_non_author(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);

        $res = $this->actingAs($this->member, 'sanctum')->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$this->rootId}");
        $res->assertOk();
        $this->assertFalse($res->json('data.abilities.can_write_reply'));
    }

    /**
     * 답변글 작성 권한이 있으면 답변 폼 데이터가 열리고 부모 글 ID 를 싣는다.
     *
     * @scenario surface=form_data, access=allowed
     *
     * @effects write_reply_without_write_can_reply_only
     *
     * @return void 반환값 없음
     */
    public function test_form_data_opens_with_write_reply(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);

        $res = $this->formData($this->member, $this->rootId);
        $res->assertOk();
        $this->assertSame($this->rootId, (int) $res->json('data.parent_id'));
    }

    /**
     * 폼 메타(답변 모드)를 요청합니다.
     *
     * @param  User  $user  요청자
     * @param  int  $parentId  부모 글 ID
     * @return TestResponse 응답
     */
    private function formMeta(User $user, int $parentId): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/form-meta?parent_id={$parentId}");
    }

    /**
     * 폼 데이터·폼 메타·저장 세 경로의 응답 코드를 [form_data, form_meta, store] 로 돌려줍니다.
     *
     * @param  User  $user  요청자
     * @param  int  $parentId  부모 글 ID
     * @return array{form_data: int, form_meta: int, store: int} 경로별 응답 코드
     */
    private function threePaths(User $user, int $parentId): array
    {
        return [
            'form_data' => $this->formData($user, $parentId)->status(),
            'form_meta' => $this->formMeta($user, $parentId)->status(),
            'store' => $this->store($user, $parentId)->status(),
        ];
    }

    /**
     * 진리표 행 — (write O/X) × (write-reply O/X) × 요청자 유형.
     *
     * 요청자 유형: root_author(이 묶음의 회원 원글 작성자), reply_author(이 묶음 안 답변의 작성자 — 원글 작성자 아님),
     * guest_root_member(비회원 원글 묶음에 답변하려는 회원), other_root_author(남의 묶음에 답변하려는, 자기 원글이 있는 회원).
     * 기대: 답변 권한이 있으면 허용, 없으면 root_author 만 허용(작성자 예외). 글쓰기 권한은 결과를 바꾸지 않는다.
     *
     * @return array<string, array{0: bool, 1: bool, 2: string, 3: bool}> [write, write-reply, 요청자 유형, 허용 여부]
     */
    public static function truthTable(): array
    {
        $rows = [];
        foreach ([true, false] as $write) {
            foreach ([true, false] as $writeReply) {
                foreach (['root_author', 'reply_author', 'guest_root_member', 'other_root_author'] as $actor) {
                    $label = sprintf('write=%s reply=%s %s', $write ? 'O' : 'X', $writeReply ? 'O' : 'X', $actor);
                    $rows[$label] = [$write, $writeReply, $actor, $writeReply || $actor === 'root_author'];
                }
            }
        }

        return $rows;
    }

    /**
     * 진리표 — 묶음의 원글과 묶음 안 답변 둘 다에 대해 폼 데이터·폼 메타·저장 세 경로가 같은 결과(허용 200·200·201, 거부 403·403·403)다.
     *
     * @scenario surface=store, access=allowed
     *
     * @effects reply_truth_table_three_paths_agree, root_author_can_reply_without_write_reply, write_without_write_reply_cannot_reply
     *
     * @param  bool  $write  글쓰기 권한 부여 여부
     * @param  bool  $writeReply  답변 쓰기 권한 부여 여부
     * @param  string  $actor  요청자 유형
     * @param  bool  $allowed  허용 기대 여부
     * @return void 반환값 없음
     */
    #[DataProvider('truthTable')]
    public function test_reply_truth_table_three_paths_agree(bool $write, bool $writeReply, string $actor, bool $allowed): void
    {
        $this->setUserPermissions(array_values(array_filter([
            'posts.list',
            'posts.read',
            $write ? 'posts.write' : null,
            $writeReply ? 'posts.write-reply' : null,
        ])));

        $replyAuthor = $this->createUser();
        $childId = $this->createTestPost(['user_id' => $replyAuthor->id, 'parent_id' => $this->rootId, 'depth' => 1, 'title' => '묶음 안 답변']);

        $guestRootId = $this->createTestPost(['user_id' => null, 'author_name' => '손님', 'title' => '비회원 원글']);
        $guestChildId = $this->createTestPost(['user_id' => $this->member->id, 'parent_id' => $guestRootId, 'depth' => 1, 'title' => '비회원 원글 아래 답변']);

        $otherRootId = $this->createTestPost(['user_id' => $this->member->id, 'title' => '다른 회원 원글']);

        [$user, $targets] = match ($actor) {
            'root_author' => [$this->author, [$this->rootId, $childId]],
            'reply_author' => [$replyAuthor, [$this->rootId, $childId]],
            // 비회원 원글 묶음 — 묶음 안 답변을 쓴 회원이라도 원글 작성자가 아니므로 예외가 없다
            'guest_root_member' => [$this->member, [$guestRootId, $guestChildId]],
            // 자기 원글(otherRootId)이 있는 회원이 남(author)의 묶음에 답변하려 한다
            'other_root_author' => [$this->member, [$this->rootId, $childId]],
        };
        $this->assertNotNull($otherRootId);

        $expected = $allowed
            ? ['form_data' => 200, 'form_meta' => 200, 'store' => 201]
            : ['form_data' => 403, 'form_meta' => 403, 'store' => 403];

        foreach ($targets as $targetId) {
            $this->assertSame($expected, $this->threePaths($user, $targetId), "대상 글 {$targetId}");
        }
    }

    /**
     * 진리표 넷째 축 — (write O/X) × (write-reply O/X) × (원글 작성자·묶음 안 답변의 작성자·비회원 원글 묶음의 회원) × (비밀글·공지·깊이 초과).
     *
     * @return array<string, array{0: bool, 1: bool, 2: string, 3: string}> [write, write-reply, 요청자 유형, 답변 대상 상태]
     */
    public static function blockedTargetTable(): array
    {
        $rows = [];
        foreach ([true, false] as $write) {
            foreach ([true, false] as $writeReply) {
                foreach (['root_author', 'reply_author', 'guest_root_member'] as $actor) {
                    foreach (['secret', 'notice', 'depth'] as $state) {
                        $rows[sprintf('write=%s reply=%s %s %s', $write ? 'O' : 'X', $writeReply ? 'O' : 'X', $actor, $state)] = [$write, $writeReply, $actor, $state];
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * 비밀글·공지·깊이 초과 규칙은 권한·작성자 예외와 곱해도 그대로다.
     *
     * 답변 자격(답변 권한 또는 회원 원글 작성자)이 없으면 상태와 무관하게 세 경로 모두 403 이다. 자격이 있으면 공지·깊이 초과는
     * 폼 403·저장 422 다. 비밀글은 세 요청자 모두 그 글을 열 수 있어(원글 작성자, 그 아래 답변을 쓴 사람 — SecretContentGate 스레드 경로
     * 규칙) 답변된다. 열 수 없는 회원이 막히는 칸은 test_secret_root_blocks_outsider_but_not_its_author 가 잰다.
     * 글쓰기 권한은 어느 칸도 바꾸지 않는다.
     *
     * @scenario surface=store, access=denied
     *
     * @effects reply_truth_table_three_paths_agree, reply_rules_apply_after_permission
     *
     * @param  bool  $write  글쓰기 권한 부여 여부
     * @param  bool  $writeReply  답변 쓰기 권한 부여 여부
     * @param  string  $actor  요청자 유형
     * @param  string  $state  답변 대상 상태
     * @return void 반환값 없음
     */
    #[DataProvider('blockedTargetTable')]
    public function test_reply_rules_hold_for_every_permission_and_actor(bool $write, bool $writeReply, string $actor, string $state): void
    {
        $this->setUserPermissions(array_values(array_filter([
            'posts.list',
            'posts.read',
            $write ? 'posts.write' : null,
            $writeReply ? 'posts.write-reply' : null,
        ])));

        $user = $actor === 'root_author' ? $this->author : $this->member;
        $root = $actor === 'guest_root_member'
            ? ['user_id' => null, 'author_name' => '손님', 'password' => Hash::make('guest-1234')]
            : ['user_id' => $this->author->id];
        $rootId = $this->createTestPost($root + ['title' => '원글', 'is_secret' => $state === 'secret', 'is_notice' => $state === 'notice']);
        $targetId = $rootId;

        // 요청자를 묶음 안 답변의 작성자로 만든다(원글 작성자는 자기 답변이 없어도 된다). 깊이 초과는 한도(3)에 닿은 답변이 대상이다
        $parentId = $rootId;
        for ($depth = 1; $depth <= ($state === 'depth' ? 3 : 1); $depth++) {
            $parentId = $this->createTestPost(['user_id' => $user->id, 'parent_id' => $parentId, 'depth' => $depth, 'title' => "답변 {$depth}"]);
        }
        if ($state === 'depth') {
            $targetId = $parentId;
        }

        $expected = match (true) {
            ! $writeReply && $actor !== 'root_author' => ['form_data' => 403, 'form_meta' => 403, 'store' => 403],
            $state !== 'secret' => ['form_data' => 403, 'form_meta' => 403, 'store' => 422],
            default => ['form_data' => 200, 'form_meta' => 200, 'store' => 201],
        };

        $this->assertSame($expected, $this->threePaths($user, $targetId));
    }

    /**
     * 글쓰기·답변 권한이 둘 다 없는 회원 원글 작성자 — 자기 묶음(원글과 그 아래 남의 답변)에는 세 경로 모두 성공하고, 남의 묶음은 세 경로 모두 403.
     *
     * @scenario surface=store, access=allowed
     *
     * @effects root_author_can_reply_without_write_reply
     *
     * @return void 반환값 없음
     */
    public function test_root_author_without_write_and_write_reply_replies_only_in_own_thread(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);
        $replyAuthor = $this->createUser();
        $childId = $this->createTestPost(['user_id' => $replyAuthor->id, 'parent_id' => $this->rootId, 'depth' => 1]);
        $grandChildId = $this->createTestPost(['user_id' => $replyAuthor->id, 'parent_id' => $childId, 'depth' => 2]);
        $foreignRootId = $this->createTestPost(['user_id' => $this->member->id, 'title' => '남의 원글']);

        foreach ([$this->rootId, $childId, $grandChildId] as $targetId) {
            $this->assertSame(['form_data' => 200, 'form_meta' => 200, 'store' => 201], $this->threePaths($this->author, $targetId), "자기 묶음 {$targetId}");
        }
        $this->assertSame(['form_data' => 403, 'form_meta' => 403, 'store' => 403], $this->threePaths($this->author, $foreignRootId));

        // 새 글은 여전히 글쓰기 권한을 본다 — 작성자 예외는 답변에만 있다
        $this->store($this->author, null)->assertStatus(403);
    }

    /**
     * 비회원 원글엔 작성자 예외가 없다 — 답변 권한 없는 비회원은 401(로그인 안내), 답변 권한 없는 회원은 403. 세 경로가 같다.
     *
     * @scenario surface=store, access=denied
     *
     * @effects guest_root_has_no_author_exception
     *
     * @return void 반환값 없음
     */
    public function test_guest_root_thread_has_no_author_exception(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);
        $this->setGuestPermissions(['posts.list', 'posts.read', 'posts.write']);
        $guestRootId = $this->createTestPost(['user_id' => null, 'author_name' => '손님', 'title' => '비회원 원글']);
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";

        $this->getJson("{$base}/form-data?parent_id={$guestRootId}")->assertStatus(401);
        $this->getJson("{$base}/form-meta?parent_id={$guestRootId}")->assertStatus(401);
        $this->postJson($base, [
            'title' => '비회원 답변', 'content' => '답변 본문입니다. 열 글자를 넘깁니다.', 'parent_id' => $guestRootId,
            'author_name' => '손님', 'password' => 'guest-1234',
        ])->assertStatus(401);

        $this->assertSame(['form_data' => 403, 'form_meta' => 403, 'store' => 403], $this->threePaths($this->member, $guestRootId));
    }

    /**
     * 비밀글 원글 — 답변 권한이 있어도 비밀글을 열 수 없는 회원은 폼 진입(404, 글 존재 숨김)·저장(422 parent_id) 모두 막힌다.
     * 원글 작성자는 답변 권한이 없어도 자기 비밀글 묶음에 답변한다.
     *
     * @scenario surface=store, access=denied
     *
     * @effects reply_rules_apply_after_permission
     *
     * @return void 반환값 없음
     */
    public function test_secret_root_blocks_outsider_but_not_its_author(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $secretRootId = $this->createTestPost(['user_id' => $this->author->id, 'is_secret' => true, 'title' => '비밀 원글']);

        $this->formData($this->member, $secretRootId)->assertStatus(404);
        $this->formMeta($this->member, $secretRootId)->assertStatus(404);
        $this->store($this->member, $secretRootId)->assertStatus(422)->assertJsonValidationErrors(['parent_id']);

        $this->setUserPermissions(['posts.list', 'posts.read']);
        $this->assertSame(['form_data' => 200, 'form_meta' => 200, 'store' => 201], $this->threePaths($this->author, $secretRootId));
    }

    /**
     * 공지·깊이 초과 — 답변 권한이 있어도, 원글 작성자 예외여도 폼 진입 403·저장 422(parent_id) 로 막힌다.
     *
     * @scenario surface=store, access=denied
     *
     * @effects notice_cannot_be_replied, reply_rules_apply_after_permission
     *
     * @return void 반환값 없음
     */
    public function test_notice_and_depth_rules_apply_after_permission(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $noticeId = $this->createTestPost(['user_id' => $this->author->id, 'is_notice' => true, 'title' => '공지']);
        $d1 = $this->createTestPost(['user_id' => $this->author->id, 'parent_id' => $this->rootId, 'depth' => 1]);
        $d2 = $this->createTestPost(['user_id' => $this->author->id, 'parent_id' => $d1, 'depth' => 2]);
        $d3 = $this->createTestPost(['user_id' => $this->author->id, 'parent_id' => $d2, 'depth' => 3]);

        foreach ([$this->member, $this->author] as $user) {
            foreach ([$noticeId, $d3] as $targetId) {
                $this->formData($user, $targetId)->assertStatus(403);
                $this->formMeta($user, $targetId)->assertStatus(403);
                $this->store($user, $targetId)->assertStatus(422)->assertJsonValidationErrors(['parent_id']);
            }
        }

        // 작성자 예외(답변 권한 없음)여도 같은 규칙
        $this->setUserPermissions(['posts.list', 'posts.read']);
        foreach ([$noticeId, $d3] as $targetId) {
            $this->formData($this->author, $targetId)->assertStatus(403);
            $this->formMeta($this->author, $targetId)->assertStatus(403);
            $this->store($this->author, $targetId)->assertStatus(422)->assertJsonValidationErrors(['parent_id']);
        }
    }

    /**
     * 답변 폼 메타의 원글 본문은 글 읽기 권한이 있을 때만 싣는다 — 답변 진입은 읽기를 요구하지 않는다.
     *
     * 「목록 보기 + 답변글 작성」만 있는 회원은 답변 폼을 열지만 원글은 제목만 받고 본문·첨부·링크·항목 값은 빈 값이다.
     * 「글 읽기」를 더하면 같은 요청이 본문을 받는다.
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects reply_form_parent_body_requires_read
     *
     * @return void 반환값 없음
     */
    public function test_reply_form_meta_hides_parent_body_without_read(): void
    {
        $parentId = $this->createTestPost(['user_id' => $this->author->id, 'title' => '읽기 시험 원글', 'content' => '원글 본문 비밀 문장입니다.']);

        $this->setUserPermissions(['posts.list', 'posts.write-reply']);
        $denied = $this->formMeta($this->member, $parentId)->assertOk();
        $this->assertSame('읽기 시험 원글', $denied->json('data.parent_post.title'));
        $this->assertNull($denied->json('data.parent_post.content'));
        $this->assertSame([], $denied->json('data.parent_post.links'));
        $this->assertStringNotContainsString('원글 본문 비밀 문장', $denied->getContent());

        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $allowed = $this->formMeta($this->member, $parentId)->assertOk();
        $this->assertStringContainsString('원글 본문 비밀 문장', (string) $allowed->json('data.parent_post.content'));
    }

    /**
     * 수정 폼은 글쓰기 권한만으로 열리고 비회원 글은 소유 확인 없이 열린다 — 「글 읽기」가 없는 사람에게 남의 비회원 글
     * 본문·첨부·링크·추가 항목 값을 싣지 않는다. 비밀번호를 맞힌 작성자와 「글 읽기」가 있는 사람은 받는다.
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects edit_form_body_requires_read
     *
     * @return void 반환값 없음
     */
    public function test_edit_form_hides_guest_post_body_without_read(): void
    {
        $postId = $this->createTestPost(['title' => '비회원 수정 시험 글', 'content' => '비회원 글 본문 비밀 문장입니다.', 'password' => Hash::make('guest-pass')]);
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";

        $this->setUserPermissions(['posts.list', 'posts.write']);
        $denied = $this->actingAs($this->member, 'sanctum')->getJson("{$base}/form-data?post_id={$postId}")->assertOk();
        $this->assertSame('비회원 수정 시험 글', $denied->json('data.title'));
        $this->assertSame('', $denied->json('data.content'));
        $this->assertSame([], $denied->json('data.links'));
        $this->assertStringNotContainsString('비회원 글 본문 비밀 문장', $denied->getContent());
        $meta = $this->actingAs($this->member, 'sanctum')->getJson("{$base}/form-meta?post_id={$postId}")->assertOk();
        $this->assertSame([], $meta->json('data.attachments'));

        $verified = $this->actingAs($this->member, 'sanctum')->getJson("{$base}/form-data?post_id={$postId}&password=guest-pass")->assertOk();
        $this->assertStringContainsString('비회원 글 본문 비밀 문장', (string) $verified->json('data.content'));

        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write']);
        $allowed = $this->actingAs($this->member, 'sanctum')->getJson("{$base}/form-data?post_id={$postId}")->assertOk();
        $this->assertStringContainsString('비회원 글 본문 비밀 문장', (string) $allowed->json('data.content'));
    }

    // @scenario surface=modify, access=denied
    /**
     * 답변 권한만 있는 회원은 자기가 쓴 답변을 고치고 지운다 — 남의 답변과 원글은 못 한다(부채 결정 1).
     *
     * @scenario surface=modify, access=allowed
     *
     * @effects replier_can_modify_own_reply
     *
     * @return void 반환값 없음
     */
    public function test_replier_modifies_and_deletes_own_reply_only(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $own = $this->createTestPost(['user_id' => $this->member->id, 'parent_id' => $this->rootId, 'depth' => 1, 'title' => '내 답변']);
        $others = $this->createTestPost(['user_id' => $this->createUser()->id, 'parent_id' => $this->rootId, 'depth' => 1, 'title' => '남의 답변']);
        $ownRoot = $this->createTestPost(['user_id' => $this->member->id, 'title' => '내 원글']);
        $body = ['title' => '고친 제목', 'content' => '고친 본문입니다. 열 글자를 넘깁니다.'];
        $this->actingAs($this->member, 'sanctum');

        $this->getJson("{$base}/{$own}")->assertOk()->assertJsonPath('data.abilities.can_modify', true)->assertJsonPath('data.abilities.can_write', false);
        $this->getJson("{$base}/form-data?post_id={$own}")->assertOk();
        $this->getJson("{$base}/form-meta?post_id={$own}")->assertOk();
        $this->putJson("{$base}/{$own}", $body)->assertOk();
        $this->assertDatabaseHas('board_posts', ['id' => $own, 'title' => '고친 제목']);

        $this->putJson("{$base}/{$others}", $body)->assertStatus(403);
        $this->deleteJson("{$base}/{$others}")->assertStatus(403);
        $this->assertDatabaseHas('board_posts', ['id' => $others, 'title' => '남의 답변', 'deleted_at' => null]);

        // 원글은 글쓰기 권한이 있어야 고친다
        $this->getJson("{$base}/{$ownRoot}")->assertOk()->assertJsonPath('data.abilities.can_modify', false);
        $this->putJson("{$base}/{$ownRoot}", $body)->assertStatus(403);
        $this->getJson("{$base}/form-data?post_id={$ownRoot}")->assertStatus(403);

        $this->deleteJson("{$base}/{$own}")->assertOk();
        $this->assertSoftDeleted('board_posts', ['id' => $own]);
    }

    /**
     * 원글 작성자 예외로 쓴 답변도 글쓰기·답변 권한 없이 고치고 지운다. 답변 권한이 전혀 없는 회원은 자기 답변도 못 고친다.
     *
     * @scenario surface=modify, access=allowed
     *
     * @effects replier_can_modify_own_reply
     *
     * @return void 반환값 없음
     */
    public function test_author_exception_reply_is_modifiable(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $body = ['title' => '고친 제목', 'content' => '고친 본문입니다. 열 글자를 넘깁니다.'];
        $exception = $this->createTestPost(['user_id' => $this->author->id, 'parent_id' => $this->rootId, 'depth' => 1]);
        $revoked = $this->createTestPost(['user_id' => $this->member->id, 'parent_id' => $this->rootId, 'depth' => 1]);

        $this->actingAs($this->author, 'sanctum')->putJson("{$base}/{$exception}", $body)->assertOk();
        $this->actingAs($this->author, 'sanctum')->deleteJson("{$base}/{$exception}")->assertOk();
        $this->actingAs($this->member, 'sanctum')->putJson("{$base}/{$revoked}", $body)->assertStatus(403);
        $this->actingAs($this->member, 'sanctum')->deleteJson("{$base}/{$revoked}")->assertStatus(403);
    }

    /**
     * 비회원 답변도 답변 권한만으로 비밀번호를 확인한다. 권한이 없으면 비밀번호가 맞아도 401 이다.
     *
     * @scenario surface=modify, access=allowed
     *
     * @effects replier_can_modify_own_reply
     *
     * @return void 반환값 없음
     */
    public function test_guest_replier_verifies_password_for_own_reply(): void
    {
        $this->setGuestPermissions(['posts.list', 'posts.read', 'posts.write-reply']);
        $base = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts";
        $hash = Hash::make('guest-pass');
        $reply = $this->createTestPost(['parent_id' => $this->rootId, 'depth' => 1, 'password' => $hash]);
        $root = $this->createTestPost(['password' => $hash]);

        $this->postJson("{$base}/{$reply}/verify-password-for-modify", ['password' => 'guest-pass'])->assertOk();
        $this->postJson("{$base}/{$root}/verify-password-for-modify", ['password' => 'guest-pass'])->assertStatus(401)
            ->assertJsonPath('errors.required_permissions', null);

        $this->setGuestPermissions(['posts.list', 'posts.read']);
        $this->postJson("{$base}/{$reply}/verify-password-for-modify", ['password' => 'guest-pass'])->assertStatus(401);
    }
}
