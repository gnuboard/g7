<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 댓글 수 기준 글 수정·삭제 잠금 테스트
 *
 * 검증 목적:
 * - 임계값 0 = 제한 없음 (판정 자체를 건너뛴다)
 * - 경계: 댓글 수가 임계값보다 1 적으면 통과, 임계값과 같으면 422
 * - 수정 임계값과 삭제 임계값이 서로 독립이다
 * - 첨부 추가·본문 이미지 추가·첨부 삭제·첨부 순서 변경도 **수정 임계값**으로 막힌다
 * - 비회원 글도 같게 막힌다(회원·비회원 구분 없음)
 * - 관리 권한자는 잠금과 무관하게 통과한다
 * - 관리자 경로의 「본인 글」 분기는 막히고, admin.manage 분기는 통과한다
 * - 관리자 일괄 삭제는 이 잠금을 받지 않는다(2026-12-04 결정 — 일괄 세 라우트가 admin.manage 를 요구한다)
 *
 * 세는 값은 비정규화 컬럼 `board_posts.comments_count` 다 — 소프트 삭제 댓글만 빠진
 * 「살아 있는 댓글 전부」(대댓글·블라인드 댓글 포함)와 같은 수다. 이 시험은 그 컬럼을
 * 직접 세팅해 경계를 잰다(댓글 행 생성·삭제 훅의 재계산은 CountSyncIntegrationTest 소관).
 */
#[Group('board')]
class CommentLockTest extends BoardTestCase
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
        return 'comment-lock';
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
            'name' => ['ko' => '댓글 수 잠금 테스트 게시판', 'en' => 'Comment Lock Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'use_comment' => true,
            'use_file_upload' => true,
            'allowed_extensions' => ['jpg', 'png', 'txt'],
            'blocked_keywords' => [],
            // 이전 테스트가 바꾼 값이 잔류하지 않도록 매 테스트 기본값(제한 없음)으로 리셋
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

        $this->grantUserRolePermissions(['posts.read', 'posts.write', 'attachments.upload']);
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
     * 관리자 게시글 API URL 을 반환합니다.
     *
     * @param  string  $suffix  URL 접미사
     * @return string 관리자 게시글 API 주소
     */
    private function adminUrl(string $suffix = ''): string
    {
        return "/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts{$suffix}";
    }

    /**
     * 공유 admin 역할에서 권한 한 개를 뗍니다.
     *
     * `createAdminUser()` 가 권한을 공유 admin 역할에 붙이기 때문에, 「그 권한이 **없는** 운영자」
     * 분기를 재현하려면 역할에서 떼어야 합니다. 권한 미들웨어의 메모도 함께 비웁니다.
     *
     * @param  string  $identifier  권한 식별자
     * @return void 반환값 없음
     */
    private function detachAdminRolePermission(string $identifier): void
    {
        $roleId = DB::table('roles')->where('identifier', 'admin')->value('id');
        $permissionId = DB::table('permissions')->where('identifier', $identifier)->value('id');

        if ($roleId !== null && $permissionId !== null) {
            DB::table('role_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete();
        }

        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 살아 있는 댓글 수를 글에 기록합니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  int  $count  댓글 수
     * @return void 반환값 없음
     */
    private function setCommentCount(int $postId, int $count): void
    {
        DB::table('board_posts')->where('id', $postId)->update(['comments_count' => $count]);
    }

    /**
     * 회원 글을 만들고 댓글 수를 기록합니다.
     *
     * @param  int  $commentCount  살아 있는 댓글 수
     * @return int 게시글 ID
     */
    private function memberPostWithComments(int $commentCount): int
    {
        $postId = $this->createTestPost([
            'user_id' => $this->author->id,
            'author_name' => null,
            'title' => '잠금 시험 글',
        ]);

        $this->setCommentCount($postId, $commentCount);

        return $postId;
    }

    /**
     * 임계값 0 이면 댓글이 많아도 수정된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_01
     *
     * @effects comment_lock_01
     */
    #[Test]
    public function 임계값_0_이면_댓글이_많아도_수정된다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 0]);
        $postId = $this->memberPostWithComments(50);

        $response = $this->actingAs($this->author)
            ->putJson($this->userUrl("/{$postId}"), [
                'title' => '제한 없음에서 고친 제목',
                'content' => '본문도 함께 고친다. 충분히 긴 본문입니다.',
            ]);

        $response->assertOk();
        $this->assertSame('제한 없음에서 고친 제목', DB::table('board_posts')->where('id', $postId)->value('title'));
    }

    /**
     * 댓글 수가 임계값보다 적으면 수정된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_02
     *
     * @effects comment_lock_02
     */
    #[Test]
    public function 댓글_수가_임계값보다_적으면_수정된다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 3]);
        $postId = $this->memberPostWithComments(2);

        $this->actingAs($this->author)
            ->putJson($this->userUrl("/{$postId}"), [
                'title' => '경계 안쪽 제목',
                'content' => '임계값보다 하나 적으면 통과한다. 충분히 긴 본문입니다.',
            ])
            ->assertOk();
    }

    /**
     * 댓글 수가 임계값과 같으면 422 이고 글이 바뀌지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_03
     *
     * @effects comment_lock_03
     */
    #[Test]
    public function 댓글_수가_임계값과_같으면_422_이고_글이_바뀌지_않는다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 3]);
        $postId = $this->memberPostWithComments(3);
        $before = DB::table('board_posts')->where('id', $postId)->value('title');

        $response = $this->actingAs($this->author)
            ->putJson($this->userUrl("/{$postId}"), [
                'title' => '막혀야 하는 제목',
                'content' => '임계값에 이르면 거부된다. 충분히 긴 본문입니다.',
            ]);

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));
        $this->assertSame($before, DB::table('board_posts')->where('id', $postId)->value('title'));
    }

    /**
     * 수정 임계값과 삭제 임계값은 서로 독립이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_04
     *
     * @effects comment_lock_04
     */
    #[Test]
    public function 수정_임계값과_삭제_임계값은_서로_독립이다(): void
    {
        // 수정만 잠근다 — 삭제는 제한 없음(0)
        $this->updateBoardSettings([
            'comment_lock_modify_count' => 3,
            'comment_lock_delete_count' => 0,
        ]);
        $postId = $this->memberPostWithComments(3);

        $this->actingAs($this->author)
            ->putJson($this->userUrl("/{$postId}"), ['title' => '막힘', 'content' => '막혀야 하는 본문입니다.'])
            ->assertStatus(422);

        $this->actingAs($this->author)
            ->deleteJson($this->userUrl("/{$postId}"))
            ->assertOk();
    }

    /**
     * 삭제 임계값에 걸리면 삭제가 422 이고 글이 남는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_05
     *
     * @effects comment_lock_05
     */
    #[Test]
    public function 삭제_임계값에_걸리면_삭제가_422_이고_글이_남는다(): void
    {
        $this->updateBoardSettings(['comment_lock_delete_count' => 2]);
        $postId = $this->memberPostWithComments(2);

        $response = $this->actingAs($this->author)->deleteJson($this->userUrl("/{$postId}"));

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));
        $this->assertNull(DB::table('board_posts')->where('id', $postId)->value('deleted_at'));
    }

    /**
     * 잠긴 글에 첨부를 더하면 422 다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_06
     *
     * @effects comment_lock_06
     */
    #[Test]
    public function 잠긴_글에_첨부를_더하면_422_다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 1]);
        $postId = $this->memberPostWithComments(1);

        $response = $this->actingAs($this->author)->postJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments",
            [
                'post_id' => $postId,
                'file' => UploadedFile::fake()->create('note.txt', 8, 'text/plain'),
            ]
        );

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));
    }

    /**
     * 잠긴 글의 첨부를 지우면 422 다 — 를 단정합니다.
     *
     * 첨부를 떼는 것도 글 내용을 바꾸는 일이라 **수정 임계값**의 잠금을 받는다(2026-12-04 결정).
     * 막지 않으면 잠긴 글에서 글쓴이가 사진·자료만 지워 내용을 사실상 바꿀 수 있다.
     * 되돌리면(컨트롤러의 잠금 판정을 빼면) 이 단정이 red 가 된다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_12
     *
     * @effects comment_lock_12
     */
    #[Test]
    public function 잠긴_글의_첨부를_지우면_422_다(): void
    {
        // 잠금 전에 첨부를 붙여 둔다(임계값 0 = 제한 없음)
        $this->updateBoardSettings(['comment_lock_modify_count' => 0]);
        $postId = $this->memberPostWithComments(1);

        $upload = $this->actingAs($this->author)->postJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments",
            [
                'post_id' => $postId,
                'file' => UploadedFile::fake()->create('keep.txt', 8, 'text/plain'),
            ]
        );
        $upload->assertStatus(201);
        $attachmentId = (int) $upload->json('data.data.id');

        // 이제 잠근다
        $this->updateBoardSettings(['comment_lock_modify_count' => 1]);

        $response = $this->actingAs($this->author)->deleteJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments/{$attachmentId}"
        );

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));

        // 파일 행이 그대로 남아 있어야 한다 — 거부가 실제로 삭제를 막았는지 본다
        $this->assertNull(DB::table('board_attachments')->where('id', $attachmentId)->value('deleted_at'));
    }

    /**
     * 잠긴 글의 첨부 순서를 바꾸면 422 다 — 를 단정합니다.
     *
     * 되돌리면(reorder 의 잠금 판정을 빼면) 이 단정이 red 가 된다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_13
     *
     * @effects comment_lock_13
     */
    #[Test]
    public function 잠긴_글의_첨부_순서를_바꾸면_422_다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 0]);
        $postId = $this->memberPostWithComments(1);

        $ids = [];

        foreach (['a.txt', 'b.txt'] as $name) {
            $upload = $this->actingAs($this->author)->postJson(
                "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments",
                [
                    'post_id' => $postId,
                    'file' => UploadedFile::fake()->create($name, 8, 'text/plain'),
                ]
            );
            $upload->assertStatus(201);
            $ids[] = (int) $upload->json('data.data.id');
        }

        $this->updateBoardSettings(['comment_lock_modify_count' => 1]);

        $response = $this->actingAs($this->author)->patchJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments/reorder",
            ['order' => [
                ['id' => $ids[1], 'order' => 0],
                ['id' => $ids[0], 'order' => 1],
            ]]
        );

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));
    }

    /**
     * 잠긴 글에 본문 이미지를 더하면 422 다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_07
     *
     * @effects comment_lock_07
     */
    #[Test]
    public function 잠긴_글에_본문_이미지를_더하면_422_다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 1]);
        $postId = $this->memberPostWithComments(1);

        $response = $this->actingAs($this->author)->postJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/content-media",
            [
                'post_id' => $postId,
                // temp_key 는 uuid 규칙이다 — 형식이 어긋나면 잠금 판정 전에 검증이 422 를 낸다
                'temp_key' => (string) Str::uuid(),
                'file' => UploadedFile::fake()->image('inline.jpg', 10, 10),
            ]
        );

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));
    }

    /**
     * 비회원 글도 같은 사유로 막힌다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_08
     *
     * @effects comment_lock_08
     */
    #[Test]
    public function 비회원_글도_같은_사유로_막힌다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 3]);

        $postId = $this->createTestPost([
            'user_id' => null,
            'author_name' => '비회원',
            'password' => Hash::make('i948pass!'),
            'title' => '비회원 글',
        ]);
        $this->setCommentCount($postId, 3);

        $response = $this->putJson($this->userUrl("/{$postId}"), [
            'title' => '비회원이 고치려는 제목',
            'content' => '비회원도 같게 막힌다. 충분히 긴 본문입니다.',
            'password' => 'i948pass!',
        ]);

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));
    }

    /**
     * 관리 권한자는 잠금과 무관하게 수정된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_09
     *
     * @effects comment_lock_09
     */
    #[Test]
    public function 관리_권한자는_잠금과_무관하게_수정된다(): void
    {
        $this->updateBoardSettings(['comment_lock_modify_count' => 1]);
        $postId = $this->memberPostWithComments(99);

        $this->actingAs($this->adminWithManage)
            ->putJson($this->adminUrl("/{$postId}"), [
                'title' => '관리자가 고친 제목',
                'content' => '관리 권한자는 잠금을 받지 않는다. 충분히 긴 본문입니다.',
            ])
            ->assertOk();

        $this->assertSame('관리자가 고친 제목', DB::table('board_posts')->where('id', $postId)->value('title'));
    }

    /**
     * 관리자 경로의 본인 글 분기는 잠금을 받는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_10
     *
     * @effects comment_lock_10
     */
    #[Test]
    public function 관리자_경로의_본인_글_분기는_잠금을_받는다(): void
    {
        // admin.manage 없이 admin.posts.write 만 가진 운영자가 **자기 글**을 고치는 분기 —
        // 관리 권한자가 아니라 작성자라 사용자 경로와 같은 잠금을 받는다.
        //
        // createAdminUser() 는 권한을 **공유 admin 역할**에 붙이므로, setUp 에서 준
        // admin.manage 가 이 시험의 운영자에게도 걸린다. 그 분기를 실제로 타려면 이 시험에서만
        // admin.manage 를 역할에서 떼어 둔다(RefreshDatabase 라 다른 시험에 남지 않는다).
        $slug = $this->board->slug;
        $writerOnly = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.posts.read",
            "sirsoft-board.{$slug}.admin.posts.write",
        ]);

        $this->detachAdminRolePermission("sirsoft-board.{$slug}.admin.manage");

        $this->updateBoardSettings(['comment_lock_modify_count' => 2]);

        $postId = $this->createTestPost([
            'user_id' => $writerOnly->id,
            'author_name' => null,
            'title' => '운영자 본인 글',
        ]);
        $this->setCommentCount($postId, 2);

        $response = $this->actingAs($writerOnly)->putJson($this->adminUrl("/{$postId}"), [
            'title' => '본인 글을 고치려는 제목',
            'content' => '관리자 경로의 본인 글 분기. 충분히 긴 본문입니다.',
        ]);

        $response->assertStatus(422);
        $this->assertSame('comment_locked', $response->json('errors.code'));
        $this->assertSame('운영자 본인 글', DB::table('board_posts')->where('id', $postId)->value('title'));
    }

    /**
     * 관리 권한자의 일괄 삭제는 잠긴 글도 지운다 — 를 단정합니다.
     *
     * 단건 삭제에서 관리 권한자가 잠금을 면제받으므로(`PostModifyGate::allows()` 의 관리 권한 선통과)
     * 일괄에서만 건너뛰면 같은 운영자에게 규칙이 어긋난다. 일괄 3종은 라우트가 `admin.manage` 를
     * 요구하므로 여기에 도달하는 호출자는 전부 면제 대상이다(2026-12-04 결정).
     *
     * @return void 반환값 없음
     *
     * @scenario case=comment_lock_11
     *
     * @effects comment_lock_11
     */
    #[Test]
    public function 관리_권한자의_일괄_삭제는_잠긴_글도_지운다(): void
    {
        $this->updateBoardSettings(['comment_lock_delete_count' => 2]);

        $locked = $this->memberPostWithComments(2);
        $free = $this->memberPostWithComments(1);

        $response = $this->actingAs($this->adminWithManage)
            ->deleteJson($this->adminUrl('/bulk'), ['ids' => [$locked, $free]]);

        $response->assertOk();

        // 잠금 사유로 건너뛴 항목이 없어야 한다 — 되돌리면(사유를 되살리면) 이 단정이 red 가 된다.
        $skipped = collect($response->json('data.skipped') ?? []);
        $this->assertSame(
            [],
            $skipped->where('reason', 'comment_locked')->values()->all(),
            '관리 권한자의 일괄 삭제가 댓글 수 잠금으로 글을 건너뛰었다'
        );

        // 둘 다 지워진다
        $this->assertNotNull(DB::table('board_posts')->where('id', $locked)->value('deleted_at'));
        $this->assertNotNull(DB::table('board_posts')->where('id', $free)->value('deleted_at'));
    }
}
