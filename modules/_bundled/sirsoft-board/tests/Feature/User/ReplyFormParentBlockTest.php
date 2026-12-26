<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// 테스트 베이스 클래스 수동 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 답글 작성 폼 진입 단계 부모글 차단 테스트 (44)
 *
 * 블라인드/삭제된 부모글에 답글 작성 폼(form-meta/form-data)으로 직접 진입할 때
 * 폼이 열리며 부모글 원문(제목/본문)이 노출되는지 검증합니다.
 *
 * 기존 차단은 제출(ParentPostValidationRule) 단계에만 존재하여,
 * 폼 진입 단계에서는 부모글 정보가 그대로 응답되는 결함이 있었습니다.
 *
 * @scenario viewer=regular
 */
class ReplyFormParentBlockTest extends BoardTestCase
{
    /** posts.read 를 줄 때 posts.list 를 함께 줄지 — 원글 제목 시험만 두 권한을 따로 재려고 끈다 */
    protected static bool $mirrorListWithRead = true;

    private User $writer;

    /**
     * 권한 비추기 설정을 처음 값으로 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        self::$mirrorListWithRead = true;
        parent::tearDown();
    }

    /**
     * 이 시험이 쓰는 게시판 슬러그를 돌려준다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'reply-block';
    }

    /**
     * 답글과 댓글을 켜고 답글 깊이 3, 비밀글과 금지어를 끈 시험용 게시판 속성을 돌려준다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 생성 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '답글 차단 테스트 게시판', 'en' => 'Reply Block Test Board'],
            'is_active' => true,
            'use_comment' => true,
            'use_reply' => true,
            'max_reply_depth' => 3,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
        ];
    }

    /**
     * 게시글 작성 권한을 가진 user 역할 사용자를 답글 폼 진입자로 만든다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $slug = $this->board->slug;

        // posts.write 권한 보유 사용자 (답글 작성 폼 진입 권한)
        $this->writer = User::factory()->create();
        $userRole = Role::where('identifier', 'user')->first();
        if ($userRole) {
            $writePerm = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$slug}.posts.write"],
                ['name' => ['ko' => '게시글 작성', 'en' => 'Write Posts'], 'type' => 'user']
            );
            $userRole->permissions()->syncWithoutDetaching([$writePerm->id]);
            $this->writer->roles()->attach($userRole->id);
        }
    }

    /**
     * 답글 작성 폼 메타 API 주소를 만든다.
     *
     * @param  int  $parentId  부모 게시글 ID
     * @return string form-meta API 경로
     */
    private function formMetaUrl(int $parentId): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/form-meta?parent_id={$parentId}";
    }

    /**
     * 답글 작성 폼 데이터 API 주소를 만든다.
     *
     * @param  int  $parentId  부모 게시글 ID
     * @return string form-data API 경로
     */
    private function formDataUrl(int $parentId): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/form-data?parent_id={$parentId}";
    }

    // ==========================================
    // 블라인드 부모글
    // ==========================================

    /**
     * 블라인드 부모글로 form-meta 를 요청하면 404 이고 부모 제목과 본문이 응답에 없는지 확인한다.
     *
     * @scenario viewer=regular
     *
     * @effects form_meta_blocks_blinded_parent_and_hides_original
     *
     * @return void 반환값 없음
     */
    public function test_form_meta_blocks_blinded_parent_and_hides_original(): void
    {
        $parentId = $this->createTestPost([
            'title' => '블라인드 부모 제목 SECRET',
            'content' => '블라인드 부모 본문 SECRET',
            'status' => 'blinded',
            'trigger_type' => 'report',
        ]);

        $response = $this->actingAs($this->writer, 'sanctum')
            ->getJson($this->formMetaUrl($parentId));

        $response->assertNotFound();
        $this->assertStringNotContainsString('블라인드 부모 제목 SECRET', $this->decodedContent($response));
        $this->assertStringNotContainsString('블라인드 부모 본문 SECRET', $this->decodedContent($response));
    }

    /**
     * 블라인드 부모글로 form-data 를 요청하면 404 이고 부모 제목과 본문이 응답에 없는지 확인한다.
     *
     * @scenario viewer=regular
     *
     * @effects form_data_blocks_blinded_parent_and_hides_original
     *
     * @return void 반환값 없음
     */
    public function test_form_data_blocks_blinded_parent_and_hides_original(): void
    {
        $parentId = $this->createTestPost([
            'title' => '블라인드 부모 제목 SECRET',
            'content' => '블라인드 부모 본문 SECRET',
            'status' => 'blinded',
            'trigger_type' => 'report',
        ]);

        $response = $this->actingAs($this->writer, 'sanctum')
            ->getJson($this->formDataUrl($parentId));

        $response->assertNotFound();
        $this->assertStringNotContainsString('블라인드 부모 제목 SECRET', $this->decodedContent($response));
        $this->assertStringNotContainsString('블라인드 부모 본문 SECRET', $this->decodedContent($response));
    }

    // ==========================================
    // 삭제된 부모글
    // ==========================================

    /**
     * 삭제된 부모글로 form-meta 를 요청하면 404 이고 부모 제목과 본문이 응답에 없는지 확인한다.
     *
     * @scenario viewer=regular
     *
     * @effects form_meta_blocks_deleted_parent_and_hides_original
     *
     * @return void 반환값 없음
     */
    public function test_form_meta_blocks_deleted_parent_and_hides_original(): void
    {
        $parentId = $this->createTestPost([
            'title' => '삭제 부모 제목 SECRET',
            'content' => '삭제 부모 본문 SECRET',
            'status' => 'deleted',
            'deleted_at' => now(),
        ]);

        $response = $this->actingAs($this->writer, 'sanctum')
            ->getJson($this->formMetaUrl($parentId));

        $response->assertNotFound();
        $this->assertStringNotContainsString('삭제 부모 제목 SECRET', $this->decodedContent($response));
        $this->assertStringNotContainsString('삭제 부모 본문 SECRET', $this->decodedContent($response));
    }

    /**
     * 삭제된 부모글로 form-data 를 요청하면 404 이고 부모 제목과 본문이 응답에 없는지 확인한다.
     *
     * @scenario viewer=regular
     *
     * @effects form_data_blocks_deleted_parent_and_hides_original
     *
     * @return void 반환값 없음
     */
    public function test_form_data_blocks_deleted_parent_and_hides_original(): void
    {
        $parentId = $this->createTestPost([
            'title' => '삭제 부모 제목 SECRET',
            'content' => '삭제 부모 본문 SECRET',
            'status' => 'deleted',
            'deleted_at' => now(),
        ]);

        $response = $this->actingAs($this->writer, 'sanctum')
            ->getJson($this->formDataUrl($parentId));

        $response->assertNotFound();
        $this->assertStringNotContainsString('삭제 부모 제목 SECRET', $this->decodedContent($response));
        $this->assertStringNotContainsString('삭제 부모 본문 SECRET', $this->decodedContent($response));
    }

    // ==========================================
    // 정상 부모글 (회귀 방지 — 차단되면 안 됨)
    // ==========================================

    /**
     * 정상 부모글이면 form-meta 가 200 으로 열리고 parent_post 제목을 싣는지 확인한다.
     *
     * @scenario viewer=regular
     *
     * @effects form_meta_allows_published_parent
     *
     * @return void 반환값 없음
     */
    public function test_form_meta_allows_published_parent(): void
    {
        // 원글 제목은 목록 보기 권한이 있는 회원에게만 나간다 — 글쓰기만 있는 기본 작성자에게 목록 보기를 더한다
        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
        $parentId = $this->createTestPost([
            'title' => '정상 부모 제목',
            'content' => '정상 부모 본문',
            'status' => 'published',
        ]);

        $response = $this->actingAs($this->writer, 'sanctum')
            ->getJson($this->formMetaUrl($parentId));

        $response->assertOk();
        $response->assertJsonPath('data.parent_post.title', '정상 부모 제목');
    }

    /**
     * 목록에서 원글을 볼 수 없는 회원에게는 답글 폼이 열리되 원글의 제목·작성자·분류·날짜가 없다. 목록 권한이 있으면 보인다.
     *
     * @scenario case=parent_title_hidden_without_list
     *
     * @effects parent_title_hidden_without_list, reply_form_still_opens
     *
     * @return void 반환값 없음
     */
    public function test_parent_title_follows_list_permission(): void
    {
        $author = $this->createUser();
        $parentId = $this->createTestPost(['title' => '원글 제목', 'content' => '원글 본문', 'category' => '분류A', 'user_id' => $author->id, 'author_name' => '원글작성자']);

        foreach (['denied' => [['posts.write-reply'], null], 'granted' => [['posts.write-reply', 'posts.list'], null], 'self_scope' => [['posts.write-reply', 'posts.list'], 'self']] as $case => [$keys, $scope]) {
            $this->setUserRolePermissions($keys, $scope);
            $visible = $case === 'granted';

            $meta = $this->actingAs($this->writer, 'sanctum')->getJson($this->formMetaUrl($parentId))->assertOk()->json('data.parent_post');
            $data = $this->getJson($this->formDataUrl($parentId))->assertOk()->json('data');

            $this->assertSame(! $visible, $meta['title_hidden'], $case);
            $this->assertNull($meta['content'], $case);
            $this->assertSame($visible ? 'Re: 원글 제목' : 'Re:', $data['title'], $case);
            $this->assertSame($visible ? '분류A' : null, $data['category'], $case);
            if ($visible) {
                $this->assertSame('원글 제목', $meta['title']);
            } else {
                foreach (['title', 'author', 'category', 'created_at', 'created_at_formatted'] as $key) {
                    $this->assertNull($meta[$key], $case.' '.$key);
                }
            }
        }
    }

    /**
     * 원글 작성자는 목록 권한이 없어도 자기 글 묶음의 원글 제목을 본다.
     *
     * @scenario case=thread_author_sees_title
     *
     * @effects thread_author_sees_title
     *
     * @return void 반환값 없음
     */
    public function test_thread_author_sees_own_parent_title(): void
    {
        $this->setUserRolePermissions(['posts.write-reply'], null);
        $rootId = $this->createTestPost(['title' => '내 원글', 'user_id' => $this->writer->id]);
        $answerId = $this->createTestPost(['title' => 'Re: 내 원글', 'user_id' => $this->createUser()->id, 'parent_id' => $rootId, 'depth' => 1]);

        $this->actingAs($this->writer, 'sanctum');
        $this->getJson($this->formMetaUrl($answerId))->assertOk()
            ->assertJsonPath('data.parent_post.title', 'Re: 내 원글')->assertJsonPath('data.parent_post.title_hidden', false);
        $this->getJson($this->formDataUrl($answerId))->assertOk()->assertJsonPath('data.title', 'Re: Re: 내 원글');
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키와 범위로 바꿉니다.
     *
     * @param  array<int, string>  $keys  권한 키
     * @param  string|null  $listScope  목록 보기 권한의 범위 (null 이면 전체)
     * @return void 반환값 없음
     */
    private function setUserRolePermissions(array $keys, ?string $listScope): void
    {
        self::$mirrorListWithRead = false;
        $slug = $this->board->slug;
        $role = Role::where('identifier', 'user')->first();
        $role->permissions()->detach($role->permissions()->where('identifier', 'like', "sirsoft-board.{$slug}.%")->pluck('permissions.id'));

        foreach ($keys as $key) {
            $permission = Permission::firstOrCreate(['identifier' => "sirsoft-board.{$slug}.{$key}"], ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']);
            // 범위(본인 글만)는 무엇이 본인 것인지 적힌 권한에서만 걸린다 — 설치본과 같은 메타를 둔다
            $permission->forceFill(['resource_route_key' => 'post', 'owner_key' => 'user_id'])->save();
            $role->permissions()->attach($permission->id, ['scope_type' => $key === 'posts.list' ? $listScope : null]);
        }

        $this->resetPermissionMiddlewareCache();
        // 앞 요청에서 읽어 둔 역할·권한 관계를 버린다
        $this->writer = User::findOrFail($this->writer->id);
    }

    /**
     * JSON 응답 본문을 유니코드 이스케이프 해제하여 반환합니다.
     *
     * Laravel JSON 응답은 한글을 \uXXXX로 직렬화하므로, 원문 노출 여부 검증 시
     * 디코딩 후 비교해야 합니다.
     *
     * @param  TestResponse  $response  테스트 응답
     * @return string 디코딩된 본문 문자열
     */
    private function decodedContent($response): string
    {
        return json_encode($response->json(), JSON_UNESCAPED_UNICODE) ?: '';
    }

    /**
     * 관리자 화면의 답글 폼은 목록 권한과 무관하게 원글 제목을 싣는다.
     *
     * @scenario case=admin_form_keeps_title
     *
     * @effects admin_form_keeps_title
     *
     * @return void 반환값 없음
     */
    public function test_admin_form_keeps_parent_title(): void
    {
        $slug = $this->board->slug;
        $parentId = $this->createTestPost(['title' => '관리자 원글', 'user_id' => $this->createUser()->id]);
        $this->actingAs($this->createAdminUser(["sirsoft-board.{$slug}.admin.posts.read", "sirsoft-board.{$slug}.admin.posts.write"]), 'sanctum');

        $base = "/api/modules/sirsoft-board/admin/board/{$slug}/posts";
        $parent = $this->getJson("{$base}/form-meta?parent_id={$parentId}")->assertOk()->json('data.parent_post');
        $this->assertSame('관리자 원글', $parent['title']);
        $this->assertArrayNotHasKey('title_hidden', $parent);
        $this->getJson("{$base}/form-data?parent_id={$parentId}")->assertOk()->assertJsonPath('data.title', 'Re: 관리자 원글');
    }
}
