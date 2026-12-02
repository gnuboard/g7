<?php

namespace Modules\Sirsoft\Board\Tests\Unit\Support;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Support\PostContentGate;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 블라인드·삭제 열람 판정의 단일 출처(`Support\PostContentGate`) 행위 고정 시험.
 *
 * 전수조사 ④ 는 「같은 판정을 사본으로 들고 있어 한 곳만 고쳐지는 자리」를 닫는 작업이다.
 * 사본이던 `CommentResource`·`AttachmentService` 를 이 게이트 호출로 바꾸기 **전에** 이 시험을
 * 초록으로 확인하고, 바꾼 뒤 같은 시험이 그대로 초록인지 본다(행위 보존 리팩터링).
 * 그래서 이 시험은 게이트의 규칙을 **바꾸지 않고 현재 규칙을 기록**한다.
 *
 * 고정하는 규칙
 * - 블라인드: 회원 작성자 본인 OR 게시판 관리자. 비회원 글(작성자 null)은 본인 판정이 불가능하다.
 * - 삭제: 게시판 관리자만 — 작성자 본인은 인정하지 않는다.
 * - 게시판 슬러그를 모르면 관리자 예외가 닫힌다(fail-closed).
 * - 첨부 서빙 변종은 사용자 요청에서도 `admin.manage` 를 인정한다(사용자 화면 다운로드 경로가
 *   관리자 권한자에게 열려 있던 종전 동작 — 좁히면 그 권한자가 받던 파일이 막힌다).
 *
 * @see \Modules\Sirsoft\Board\Support\PostContentGate
 */
class BlindedContentGateTest extends ModuleTestCase
{
    /**
     * 판정 대상 게시판
     */
    private Board $board;

    /**
     * 시험 환경 준비 — 게시판 1개와 관리 권한 2종의 권한 행을 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create(['slug' => 'gate-'.uniqid()]);

        foreach ([['manager', 'user'], ['admin.manage', 'admin']] as [$action, $type]) {
            Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$action}"],
                ['name' => ['ko' => $action, 'en' => $action], 'type' => $type]
            );
        }
    }

    /**
     * 게이트 인스턴스를 돌려줍니다.
     *
     * @return PostContentGate 판정 게이트
     */
    private function gate(): PostContentGate
    {
        return app(PostContentGate::class);
    }

    /**
     * 글을 만듭니다.
     *
     * @param  int|null  $authorId  작성자 회원 ID (null 이면 비회원 글)
     * @param  PostStatus  $status  글 상태
     * @param  bool  $deleted  소프트 삭제 여부
     * @return Post 생성된 글
     */
    private function makePost(?int $authorId, PostStatus $status = PostStatus::Blinded, bool $deleted = false): Post
    {
        $post = Post::create([
            'board_id' => $this->board->id,
            'title' => '게이트 시험 글',
            'content' => '본문',
            'content_mode' => 'text',
            'user_id' => $authorId,
            'author_name' => $authorId ? '회원' : '비회원',
            'status' => $status->value,
            'depth' => 0,
        ]);

        if ($deleted) {
            $post->delete();
        }

        return $post;
    }

    /**
     * 이 게시판의 권한 하나를 전용 역할로 가진 회원을 만듭니다.
     *
     * 공용 `user` 역할에 권한을 얹으면 같은 역할을 쓰는 다른 회원(작성자·제3자)까지 권한자가 되어
     * 대조군이 성립하지 않는다. 권한 메타(`resource_route_key`·`owner_key`)는 실제 게시판 권한과
     * 같게 심는다 — 게시판 단위 스코프 판정이 이 메타를 본다.
     *
     * @param  string  $action  권한 액션 (`manager` · `admin.manage`)
     * @return \App\Models\User 그 권한만 가진 회원
     */
    private function userWith(string $action): \App\Models\User
    {
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.{$action}"],
            ['name' => ['ko' => $action, 'en' => $action], 'type' => str_starts_with($action, 'admin.') ? 'admin' : 'user']
        );
        $permission->forceFill(['resource_route_key' => 'board', 'owner_key' => 'created_by'])->save();

        $role = Role::create([
            'identifier' => 'gate-'.str_replace('.', '-', $action).'-'.uniqid(),
            'name' => ['ko' => $action, 'en' => $action],
        ]);
        $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);

        $user = \App\Models\User::factory()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * 요청 단위 권한 캐시를 비웁니다 — 같은 테스트에서 권한을 바꿔 다시 재면 캐시가 앞 판정을 돌려줍니다.
     *
     * @return void 반환값 없음
     */
    private function resetGateCaches(): void
    {
        \App\Http\Middleware\PermissionMiddleware::clearGuestRoleCache();
        PostContentGate::clearPermissionCache();
    }

    /**
     * 열람자를 바꿉니다.
     *
     * 게이트는 보유 판정을 `PermissionMiddleware` 에 넘기고 그 미들웨어는 `$request->user()` 를 본다 —
     * HTTP 왕복이 없는 이 시험에서는 요청의 사용자 해석기를 직접 심어야 `Auth::login()` 만으로는 비회원으로
     * 떨어지지 않는다. 캐시도 함께 비운다(요청 인스턴스를 재사용하므로 앞 열람자의 판정이 남는다).
     *
     * @param  \App\Models\User|null  $user  열람자 (null 이면 비로그인)
     * @return void 반환값 없음
     */
    private function viewAs(?\App\Models\User $user): void
    {
        if ($user === null) {
            Auth::logout();
        } else {
            Auth::login($user);
        }

        request()->setUserResolver(fn () => $user);
        $this->resetGateCaches();
    }

    /**
     * 블라인드 글: 회원 작성자 본인은 원문을 본다.
     *
     * @scenario surface=post_body, access=allowed
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_블라인드_글은_작성자_본인에게_열린다(): void
    {
        $author = $this->createUser();
        $post = $this->makePost($author->id);

        $this->viewAs($author);

        $this->assertTrue($this->gate()->canViewBlinded($post->user_id, request(), $this->board->slug));
    }

    /**
     * 블라인드 글: 제3자 회원은 원문을 보지 못한다.
     *
     * @scenario surface=post_body, access=denied
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_블라인드_글은_제3자에게_닫힌다(): void
    {
        $author = $this->createUser();
        $other = $this->createUser();
        $post = $this->makePost($author->id);

        $this->viewAs($other);

        $this->assertFalse($this->gate()->canViewBlinded($post->user_id, request(), $this->board->slug));
    }

    /**
     * 블라인드 글: 비로그인은 원문을 보지 못한다.
     *
     * @scenario surface=post_body, access=denied
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_블라인드_글은_비로그인에게_닫힌다(): void
    {
        $author = $this->createUser();
        $post = $this->makePost($author->id);

        $this->viewAs(null);

        $this->assertFalse($this->gate()->canViewBlinded($post->user_id, request(), $this->board->slug));
    }

    /**
     * 블라인드 글: 게시판 관리자(사용자 화면 `manager`)는 원문을 본다.
     *
     * @scenario surface=post_body, access=allowed
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_블라인드_글은_게시판_관리자에게_열린다(): void
    {
        $author = $this->createUser();
        $post = $this->makePost($author->id);
        $manager = $this->userWith('manager');

        $this->viewAs($manager);

        $this->assertTrue($this->gate()->canViewBlinded($post->user_id, request(), $this->board->slug));
    }

    /**
     * 블라인드 비회원 글: 작성자 판정이 불가능하므로 관리자만 본다.
     *
     * @scenario surface=post_body, access=denied
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_블라인드_비회원_글은_본인_판정이_없어_회원에게_닫힌다(): void
    {
        $viewer = $this->createUser();
        $post = $this->makePost(null);

        $this->viewAs($viewer);

        $this->assertFalse($this->gate()->canViewBlinded($post->user_id, request(), $this->board->slug));
    }

    /**
     * 게시판 슬러그를 모르면 관리자 예외가 닫힌다(작성자 본인만 통과).
     *
     * @scenario surface=post_body, access=denied
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_슬러그가_없으면_관리자_예외가_닫힌다(): void
    {
        $post = $this->makePost($this->createUser()->id);
        $manager = $this->userWith('manager');

        $this->viewAs($manager);

        $this->assertFalse($this->gate()->canViewBlinded($post->user_id, request(), null));
    }

    /**
     * 삭제 글: 작성자 본인도 원문을 보지 못한다(블라인드와 다른 축).
     *
     * @scenario surface=post_body, access=denied
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_삭제_글은_작성자_본인에게도_닫힌다(): void
    {
        $author = $this->createUser();
        $this->makePost($author->id, PostStatus::Published, deleted: true);

        $this->viewAs($author);

        $this->assertFalse($this->gate()->canViewDeleted(request(), $this->board->slug));
    }

    /**
     * 삭제 글: 게시판 관리자는 원문을 본다.
     *
     * @scenario surface=post_body, access=allowed
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_삭제_글은_게시판_관리자에게_열린다(): void
    {
        $this->makePost($this->createUser()->id, PostStatus::Published, deleted: true);
        $manager = $this->userWith('manager');

        $this->viewAs($manager);

        $this->assertTrue($this->gate()->canViewDeleted(request(), $this->board->slug));
    }

    /**
     * 삭제 글: 사용자 요청에서도 `admin.manage` 를 인정한다(종전 동작).
     *
     * @scenario surface=post_body, access=allowed
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_삭제_글은_사용자_요청에서도_admin_manage_를_인정한다(): void
    {
        $actor = $this->userWith('admin.manage');

        $this->viewAs($actor);

        $this->assertTrue($this->gate()->canViewDeleted(request(), $this->board->slug));
    }

    /**
     * 삭제 글: 슬러그가 없으면 닫힌다.
     *
     * @scenario surface=post_body, access=denied
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_삭제_글은_슬러그가_없으면_닫힌다(): void
    {
        $manager = $this->userWith('manager');

        $this->viewAs($manager);

        $this->assertFalse($this->gate()->canViewDeleted(request(), null));
    }

    /**
     * 댓글도 같은 판정을 쓴다 — 작성자 본인은 열리고 제3자는 닫힌다.
     *
     * 사본이던 `CommentResource` 의 사설 판정이 이 게이트로 바뀌어도 결과가 같아야 한다.
     *
     * @scenario surface=my_comments, access=allowed
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_블라인드_댓글도_같은_판정을_받는다(): void
    {
        $author = $this->createUser();
        $other = $this->createUser();
        $post = $this->makePost($author->id, PostStatus::Published);

        $comment = Comment::create([
            'board_id' => $this->board->id,
            'post_id' => $post->id,
            'user_id' => $author->id,
            'author_name' => '회원',
            'content' => '댓글 본문',
            'status' => PostStatus::Blinded->value,
            'depth' => 0,
        ]);

        $this->viewAs($author);
        $this->assertTrue($this->gate()->canViewBlinded($comment->user_id, request(), $this->board->slug));

        $this->viewAs($other);
        $this->assertFalse($this->gate()->canViewBlinded($comment->user_id, request(), $this->board->slug));
    }

    /**
     * 첨부 서빙 변종: 작성자 본인과 게시판 관리 권한자(둘 중 하나)에게 열리고 제3자에게 닫힌다.
     *
     * `AttachmentService::assertBlindedPostAttachmentAccess()` 가 들고 있던 사설 판정을 그대로 옮긴
     * 것이라, 사용자 화면 요청에서도 `admin.manage` 를 인정한다(`canViewBlinded` 와 다른 지점).
     *
     * @scenario surface=attachment_serving, access=allowed
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_첨부_서빙_변종은_작성자와_admin_manage_에게_열린다(): void
    {
        $author = $this->createUser();
        $post = $this->makePost($author->id);
        $actor = $this->userWith('admin.manage');

        $this->viewAs($author);
        $this->assertTrue($this->gate()->canViewBlindedAttachment($post->user_id, $this->board->slug));

        $this->viewAs($actor);
        $this->assertTrue($this->gate()->canViewBlindedAttachment($post->user_id, $this->board->slug));
    }

    /**
     * 첨부 서빙 변종: 제3자에게는 닫힌다 (대조군).
     *
     * @scenario surface=attachment_serving, access=denied
     *
     * @effects blinded_and_deleted_gate_has_single_source
     *
     * @return void 반환값 없음
     */
    public function test_첨부_서빙_변종은_제3자에게_닫힌다(): void
    {
        $author = $this->createUser();
        $third = $this->createUser();
        $post = $this->makePost($author->id);

        $this->viewAs($third);

        $this->assertFalse($this->gate()->canViewBlindedAttachment($post->user_id, $this->board->slug));
    }
}
