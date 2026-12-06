<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostTemplateService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 글쓰기 양식 CRUD 테스트
 *
 * 검증 목적:
 * - 등록·수정·삭제가 게시판 수정 권한으로 열린다
 * - 게시판당 개수 상한을 넘으면 422 (상한은 config 의 post_template_max)
 * - 기본 양식은 게시판당 1개 — 둘째를 기본으로 바꾸면 첫째가 꺼진다
 * - 양식 번호만으로 다른 게시판의 양식을 다루지 못한다(404)
 * - 게시판을 지우면 양식도 함께 지워진다
 * - 게시판 복사는 양식을 새 행으로 복제한다(원본과 독립)
 * - HTML 양식 본문의 스크립트는 저장 단계에서 걸러진다
 */
#[Group('board')]
#[Group('admin')]
class PostTemplateCrudTest extends BoardTestCase
{
    private User $adminWithUpdate;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-template-crud';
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
            'name' => ['ko' => '양식 CRUD 테스트 게시판', 'en' => 'Post Template CRUD Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'blocked_keywords' => [],
            'allow_post_template_choice' => false,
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

        $this->adminWithUpdate = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.delete',
        ]);
    }

    /**
     * 양식 API URL 을 반환합니다.
     *
     * @param  string  $suffix  URL 접미사
     * @param  string|null  $slug  게시판 slug (기본: 시험 게시판)
     * @return string 양식 API 주소
     */
    private function url(string $suffix = '', ?string $slug = null): string
    {
        $slug = $slug ?? $this->board->slug;

        return "/api/modules/sirsoft-board/admin/boards/{$slug}/post-templates{$suffix}";
    }

    /**
     * 양식 하나를 API 로 등록하고 ID 를 돌려줍니다.
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 입력
     * @return int 양식 ID
     */
    private function createTemplate(array $overrides = []): int
    {
        $response = $this->actingAs($this->adminWithUpdate)->postJson($this->url(), array_merge([
            'name' => ['ko' => '상품 문의', 'en' => 'Product Inquiry'],
            'content' => "- 상품명:\n- 주문번호:\n- 문의 내용:",
            'content_mode' => 'text',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 1,
        ], $overrides));

        $response->assertStatus(201);

        return (int) $response->json('data.id');
    }

    /**
     * 양식을 등록하고 목록에서 볼 수 있다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_01
     *
     * @effects template_crud_01
     */
    #[Test]
    public function 양식을_등록하고_목록에서_볼_수_있다(): void
    {
        $id = $this->createTemplate(['is_default' => true]);

        $this->assertDatabaseHas('board_post_templates', [
            'id' => $id,
            'board_id' => $this->board->id,
            'is_default' => 1,
            'is_active' => 1,
        ]);

        $this->actingAs($this->adminWithUpdate)
            ->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.is_default', true)
            // 관리자 응답은 다국어 원본을 싣는다 — 양식 창의 언어 탭이 그대로 읽는다
            ->assertJsonPath('data.items.0.name.ko', '상품 문의');
    }

    /**
     * 양식을 고치고 지울 수 있다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_02
     *
     * @effects template_crud_02
     */
    #[Test]
    public function 양식을_고치고_지울_수_있다(): void
    {
        $id = $this->createTemplate();

        $this->actingAs($this->adminWithUpdate)
            ->putJson($this->url("/{$id}"), [
                'name' => ['ko' => '반품 문의', 'en' => 'Return Inquiry'],
                'sort_order' => 5,
            ])
            ->assertOk();

        $row = DB::table('board_post_templates')->where('id', $id)->first();
        $this->assertStringContainsString('반품 문의', $row->name);
        $this->assertSame(5, (int) $row->sort_order);

        $this->actingAs($this->adminWithUpdate)
            ->deleteJson($this->url("/{$id}"))
            ->assertOk();

        $this->assertDatabaseMissing('board_post_templates', ['id' => $id]);
    }

    /**
     * 상한을 넘겨 등록하면 422 이고 행이 늘지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_03
     *
     * @effects template_crud_03
     */
    #[Test]
    public function 상한을_넘겨_등록하면_422_이고_행이_늘지_않는다(): void
    {
        $max = app(PostTemplateService::class)->maxPerBoard();

        for ($i = 0; $i < $max; $i++) {
            $this->createTemplate(['sort_order' => $i]);
        }

        $this->assertSame($max, DB::table('board_post_templates')->where('board_id', $this->board->id)->count());

        $this->actingAs($this->adminWithUpdate)
            ->postJson($this->url(), [
                'name' => ['ko' => '상한 초과', 'en' => 'Over Limit'],
                'content' => '상한을 넘긴 양식',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $this->assertSame($max, DB::table('board_post_templates')->where('board_id', $this->board->id)->count());
    }

    /**
     * 기본 양식은 게시판당 하나다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_04
     *
     * @effects template_crud_04
     */
    #[Test]
    public function 기본_양식은_게시판당_하나다(): void
    {
        $first = $this->createTemplate(['name' => ['ko' => '첫째'], 'is_default' => true, 'sort_order' => 1]);
        $second = $this->createTemplate(['name' => ['ko' => '둘째'], 'is_default' => false, 'sort_order' => 2]);

        // 둘째를 기본으로 바꾸면 첫째가 꺼진다
        $this->actingAs($this->adminWithUpdate)
            ->putJson($this->url("/{$second}"), ['is_default' => true])
            ->assertOk();

        $this->assertSame(0, (int) DB::table('board_post_templates')->where('id', $first)->value('is_default'));
        $this->assertSame(1, (int) DB::table('board_post_templates')->where('id', $second)->value('is_default'));
        $this->assertSame(
            1,
            DB::table('board_post_templates')->where('board_id', $this->board->id)->where('is_default', true)->count()
        );
    }

    /**
     * 다른 게시판의 양식은 이 게시판 권한으로 다룰 수 없다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_05
     *
     * @effects template_crud_05
     */
    #[Test]
    public function 다른_게시판의_양식은_이_게시판_권한으로_다룰_수_없다(): void
    {
        $other = Board::factory()->create(['slug' => 'post-template-other']);
        $otherTemplateId = DB::table('board_post_templates')->insertGetId([
            'board_id' => $other->id,
            'name' => json_encode(['ko' => '남의 양식'], JSON_UNESCAPED_UNICODE),
            'content' => '남의 게시판 양식',
            'content_mode' => 'text',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 이 게시판 slug 로 남의 양식 번호를 고치려 하면 없는 양식이다
        $this->actingAs($this->adminWithUpdate)
            ->putJson($this->url("/{$otherTemplateId}"), ['name' => ['ko' => '덮어쓰기']])
            ->assertStatus(404);

        $this->actingAs($this->adminWithUpdate)
            ->deleteJson($this->url("/{$otherTemplateId}"))
            ->assertStatus(404);

        $this->assertDatabaseHas('board_post_templates', ['id' => $otherTemplateId]);
    }

    /**
     * 게시판을 지우면 양식도 함께 지워진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_06
     *
     * @effects template_crud_06
     */
    #[Test]
    public function 게시판을_지우면_양식도_함께_지워진다(): void
    {
        $id = $this->createTemplate();

        $this->actingAs($this->adminWithUpdate);
        app(BoardService::class)->deleteBoard((int) $this->board->id);

        $this->assertDatabaseMissing('board_post_templates', ['id' => $id]);
    }

    /**
     * 게시판 복사는 양식을 새 행으로 복제한다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_07
     *
     * @effects template_crud_07
     */
    #[Test]
    public function 게시판_복사는_양식을_새_행으로_복제한다(): void
    {
        $sourceId = $this->createTemplate(['name' => ['ko' => '복사 대상'], 'is_default' => true]);

        $this->actingAs($this->adminWithUpdate);

        $service = app(BoardService::class);
        $copyData = $service->copyBoard((int) $this->board->id);

        // 복사 폼은 원본 번호를 그대로 되돌려 보낸다
        $this->assertSame((int) $this->board->id, (int) $copyData['copy_from_board_id']);

        $copyData['slug'] = 'post-template-copy';
        $copyData['name'] = ['ko' => '복사된 게시판', 'en' => 'Copied Board'];
        unset($copyData['board_managers'], $copyData['board_steps']);

        $copied = $service->createBoard($copyData);

        $copiedTemplates = DB::table('board_post_templates')->where('board_id', $copied->id)->get();

        $this->assertCount(1, $copiedTemplates);
        $this->assertNotSame($sourceId, (int) $copiedTemplates[0]->id, '원본 행이 옮겨졌다 — 새 행이어야 한다');
        $this->assertSame(1, (int) $copiedTemplates[0]->is_default);
        $this->assertStringContainsString('복사 대상', $copiedTemplates[0]->name);

        // 복제본을 고쳐도 원본은 그대로다(독립)
        DB::table('board_post_templates')->where('id', $copiedTemplates[0]->id)->update(['content' => '복제본만 바뀐 본문']);
        $this->assertNotSame(
            '복제본만 바뀐 본문',
            DB::table('board_post_templates')->where('id', $sourceId)->value('content')
        );
    }

    /**
     * HTML 양식의 스크립트는 저장 단계에서 걸러진다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_08
     *
     * @effects template_crud_08
     */
    #[Test]
    public function HTML_양식의_스크립트는_저장_단계에서_걸러진다(): void
    {
        $id = $this->createTemplate([
            'content_mode' => 'html',
            'content' => '<p>안내</p><script>alert(1)</script><img src="x" onerror="alert(2)">',
        ]);

        $stored = (string) DB::table('board_post_templates')->where('id', $id)->value('content');

        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('alert(1)', $stored);
        $this->assertStringNotContainsString('onerror', $stored);
        // 정상 태그는 남는다
        $this->assertStringContainsString('안내', $stored);
    }

    /**
     * 일반 글자 양식의 태그는 글자 그대로 저장된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_09
     *
     * @effects template_crud_09
     */
    #[Test]
    public function 일반_글자_양식의_태그는_글자_그대로_저장된다(): void
    {
        // 일반 글자 양식은 본문에 글자로 들어가고 화면이 글자로 그린다 — 거르지 않는다
        $id = $this->createTemplate([
            'content_mode' => 'text',
            'content' => '<script>alert(1)</script>',
        ]);

        $this->assertSame(
            '<script>alert(1)</script>',
            DB::table('board_post_templates')->where('id', $id)->value('content')
        );
    }

    /**
     * 이름이 비면 422 다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_10
     *
     * @effects template_crud_10
     */
    #[Test]
    public function 이름이_비면_422_다(): void
    {
        $this->actingAs($this->adminWithUpdate)
            ->postJson($this->url(), ['name' => [], 'content' => '이름 없는 양식'])
            ->assertStatus(422);
    }

    /**
     * 형태가 화이트리스트 밖이면 422 다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_11
     *
     * @effects template_crud_11
     */
    #[Test]
    public function 형태가_화이트리스트_밖이면_422_다(): void
    {
        $this->actingAs($this->adminWithUpdate)
            ->postJson($this->url(), [
                'name' => ['ko' => '잘못된 형태'],
                'content' => '본문',
                'content_mode' => 'xml',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['content_mode']);
    }

    /**
     * 본문이 상한을 넘으면 422 다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_12
     *
     * @effects template_crud_12
     */
    #[Test]
    public function 본문이_상한을_넘으면_422_다(): void
    {
        $this->actingAs($this->adminWithUpdate)
            ->postJson($this->url(), [
                'name' => ['ko' => '너무 긴 본문'],
                'content' => str_repeat('가', 65536),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['content']);
    }

    /**
     * 게시판 수정 권한이 없으면 등록이 403 이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_crud_13
     *
     * @effects template_crud_13
     */
    #[Test]
    public function 게시판_수정_권한이_없으면_등록이_403_이다(): void
    {
        $readerOnly = $this->createAdminUser(['sirsoft-board.boards.read']);

        $this->detachAdminRolePermission('sirsoft-board.boards.update');

        $this->actingAs($readerOnly)
            ->postJson($this->url(), ['name' => ['ko' => '권한 없음'], 'content' => '본문'])
            ->assertStatus(403);

        $this->assertSame(0, DB::table('board_post_templates')->where('board_id', $this->board->id)->count());
    }

    /**
     * 공유 admin 역할에서 권한 한 개를 뗍니다.
     *
     * `createAdminUser()` 가 권한을 공유 admin 역할에 붙이기 때문에, 「그 권한이 **없는** 운영자」
     * 분기를 재현하려면 역할에서 떼어야 합니다.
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
}
