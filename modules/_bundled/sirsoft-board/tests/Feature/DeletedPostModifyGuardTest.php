<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 지워진 글·블라인드 글의 사용자 경로 차단 회귀 테스트
 *
 * 회귀 내용: 글 수정·삭제 판정(`PostModifyGate`)은 작성자 신분만 보고 글의 **상태**를 보지 않았다.
 * 그래서 글 번호를 아는 작성자가 이미 지워진 자기 글이나 운영자가 블라인드한 자기 글을 사용자 API 로
 * 계속 고치고 지울 수 있었다 — 상세 조회로는 보이지 않는 글이다.
 *
 * 검증 목적:
 * - 소프트 삭제된 글: 사용자 `PUT`·`DELETE`·수정 폼 조회 세 경로 모두 404, 내용 불변
 * - 블라인드된 글: 같은 셋 404, 내용 불변
 * - 정상 글은 종전대로 200 (차단이 과하게 걸리지 않는다)
 * - 관리 권한자는 관리자 경로로 종전처럼 다룬다
 */
#[Group('board')]
class DeletedPostModifyGuardTest extends BoardTestCase
{
    private User $author;

    private User $adminWithManage;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'deleted-post-guard';
    }

    /**
     * 이 테스트에 맞춘 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 slug
     * @return array 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '삭제·블라인드 글 차단 테스트', 'en' => 'Deleted Post Guard Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
            'comment_lock_modify_count' => 0,
            'comment_lock_delete_count' => 0,
        ];
    }

    /**
     * 테스트 환경을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $slug = $this->board->slug;

        $this->author = $this->createUser();
        $this->adminWithManage = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.manage",
            "sirsoft-board.{$slug}.admin.posts.read",
            "sirsoft-board.{$slug}.admin.posts.write",
        ]);

        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
    }

    /**
     * 사용자 게시글 API URL 을 반환합니다.
     *
     * @param  string  $suffix  URL 접미사
     * @return string 사용자 게시글 API 주소
     */
    private function userUrl(string $suffix = ''): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts{$suffix}";
    }

    /**
     * 작성자 본인의 글을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return int 게시글 ID
     */
    private function authorPost(array $attributes = []): int
    {
        return $this->createTestPost(array_merge([
            'user_id' => $this->author->id,
            'author_name' => null,
            'title' => '원래 제목',
            'content' => '원래 본문입니다. 충분히 긴 본문입니다.',
        ], $attributes));
    }

    /**
     * 세 사용자 경로(수정·삭제·폼 조회)가 모두 404 인지 확인합니다.
     *
     * @param  int  $postId  게시글 ID
     * @return void 반환값 없음
     */
    private function assertAllUserPathsNotFound(int $postId): void
    {
        $before = DB::table('board_posts')->where('id', $postId)->first();

        $this->actingAs($this->author)
            ->putJson($this->userUrl("/{$postId}"), [
                'title' => '고쳐지면 안 되는 제목',
                'content' => '고쳐지면 안 되는 본문입니다. 충분히 깁니다.',
            ])
            ->assertStatus(404);

        $this->actingAs($this->author)
            ->deleteJson($this->userUrl("/{$postId}"))
            ->assertStatus(404);

        $this->actingAs($this->author)
            ->getJson($this->userUrl("/form-data?post_id={$postId}"))
            ->assertStatus(404);

        $after = DB::table('board_posts')->where('id', $postId)->first();

        $this->assertSame($before->title, $after->title, '제목이 바뀌었다');
        $this->assertSame($before->content, $after->content, '본문이 바뀌었다');
        $this->assertSame($before->deleted_at, $after->deleted_at, '삭제 시각이 바뀌었다');
    }

    /**
     * 소프트 삭제된 글은 사용자 세 경로 모두 404 다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_01
     *
     * @effects guard_01
     */
    #[Test]
    public function 소프트_삭제된_글은_사용자_세_경로_모두_404_다(): void
    {
        $postId = $this->authorPost([
            'deleted_at' => now(),
            'status' => 'deleted',
            'trigger_type' => 'user',
        ]);

        $this->assertAllUserPathsNotFound($postId);
    }

    /**
     * 블라인드된 글은 사용자 세 경로 모두 404 다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_02
     *
     * @effects guard_02
     */
    #[Test]
    public function 블라인드된_글은_사용자_세_경로_모두_404_다(): void
    {
        $postId = $this->authorPost(['status' => 'blinded']);

        $this->assertAllUserPathsNotFound($postId);
    }

    /**
     * 정상 글은 종전대로 수정된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_03
     *
     * @effects guard_03
     */
    #[Test]
    public function 정상_글은_종전대로_수정된다(): void
    {
        $postId = $this->authorPost();

        $this->actingAs($this->author)
            ->putJson($this->userUrl("/{$postId}"), [
                'title' => '정상 글 수정',
                'content' => '정상 글은 막히지 않는다. 충분히 긴 본문입니다.',
            ])
            ->assertOk();

        $this->assertSame('정상 글 수정', DB::table('board_posts')->where('id', $postId)->value('title'));
    }

    /**
     * 정상 글의 수정 폼은 종전대로 열린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_04
     *
     * @effects guard_04
     */
    #[Test]
    public function 정상_글의_수정_폼은_종전대로_열린다(): void
    {
        $postId = $this->authorPost();

        $this->actingAs($this->author)
            ->getJson($this->userUrl("/form-data?post_id={$postId}"))
            ->assertOk()
            ->assertJsonPath('data.id', $postId);
    }

    /**
     * 관리 권한자는 블라인드 글을 관리자 경로로 고칠 수 있다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_05
     *
     * @effects guard_05
     */
    #[Test]
    public function 관리_권한자는_블라인드_글을_관리자_경로로_고칠_수_있다(): void
    {
        $postId = $this->authorPost(['status' => 'blinded']);

        $this->actingAs($this->adminWithManage)
            ->putJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$postId}", [
                'title' => '관리자가 고친 블라인드 글',
                'content' => '관리자 경로는 종전처럼 다룬다. 충분히 긴 본문입니다.',
            ])
            ->assertOk();

        $this->assertSame(
            '관리자가 고친 블라인드 글',
            DB::table('board_posts')->where('id', $postId)->value('title')
        );
    }

    /**
     * 관리 권한자는 사용자 경로로도 블라인드 글을 다룰 수 있다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_06
     *
     * @effects guard_06
     */
    #[Test]
    public function 관리_권한자는_사용자_경로로도_블라인드_글을_다룰_수_있다(): void
    {
        // 차단은 「관리 권한이 없는」 요청에만 걸린다 — 관리 권한자에게 404 를 주면
        // 관리자가 사용자 화면에서 블라인드 글을 정리하던 경로가 끊긴다.
        //
        // 사용자 라우트는 **사용자 유형** 권한(posts.read)을 먼저 본다. 관리 권한만 가진 계정은
        // 그 미들웨어에서 403 이라 게이트까지 닿지 않으므로, 이 시험은 사용자 역할도 함께 준
        // 계정으로 「게이트가 관리 권한자를 통과시키는지」만 잰다.
        $postId = $this->authorPost(['status' => 'blinded']);

        $userRole = Role::where('identifier', 'user')->first();
        $this->adminWithManage->roles()->syncWithoutDetaching([$userRole->id]);
        $this->resetPermissionMiddlewareCache();

        $this->actingAs($this->adminWithManage)
            ->getJson($this->userUrl("/form-data?post_id={$postId}"))
            ->assertOk();
    }
}
