<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 글쓰기 양식의 폼 데이터 적용 테스트
 *
 * 검증 목적:
 * - 새 글·답변글 본문에 기본 양식이 미리 깔린다 (content_mode 도 함께)
 * - 수정 모드는 양식을 깔지 않고 드롭다운 목록도 비운다(쓰던 글을 덮지 않는다)
 * - 「회원이 양식을 골라 부를 수 있음」이 꺼지면 사용자 응답의 post_templates 는 빈 배열이고,
 *   기본 양식은 그래도 본문에 들어간다
 * - 관리자 응답은 그 설정과 무관하게 언제나 전량을 싣는다
 * - 꺼진 양식(is_active=false)은 목록에서 빠지고, 기본 양식이 꺼지면 본문이 빈 값이다
 */
#[Group('board')]
class PostTemplateFormDataTest extends BoardTestCase
{
    private User $member;

    private User $adminWithManage;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-template-form';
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
            'name' => ['ko' => '양식 폼 데이터 테스트', 'en' => 'Post Template Form Board'],
            'is_active' => true,
            'secret_mode' => 'disabled',
            'use_reply' => true,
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

        $slug = $this->board->slug;

        $this->member = $this->createUser();
        $this->adminWithManage = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.manage",
            "sirsoft-board.{$slug}.admin.posts.read",
            "sirsoft-board.{$slug}.admin.posts.write",
        ]);

        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
    }

    /**
     * 양식 행을 직접 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return int 양식 ID
     */
    private function template(array $attributes = []): int
    {
        return DB::table('board_post_templates')->insertGetId(array_merge([
            'board_id' => $this->board->id,
            'name' => json_encode(['ko' => '상품 문의', 'en' => 'Product Inquiry'], JSON_UNESCAPED_UNICODE),
            'content' => "- 상품명:\n- 주문번호:",
            'content_mode' => 'text',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * 사용자 폼 데이터 URL 을 반환합니다.
     *
     * @param  string  $query  질의 문자열
     * @return string 사용자 폼 데이터 주소
     */
    private function userFormUrl(string $query = ''): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/form-data{$query}";
    }

    /**
     * 관리자 폼 데이터 URL 을 반환합니다.
     *
     * @param  string  $query  질의 문자열
     * @return string 관리자 폼 데이터 주소
     */
    private function adminFormUrl(string $query = ''): string
    {
        return "/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/form-data{$query}";
    }

    /**
     * 새 글 본문에 기본 양식이 깔린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_01
     *
     * @effects template_form_01
     */
    #[Test]
    public function 새_글_본문에_기본_양식이_깔린다(): void
    {
        $this->template(['is_default' => true, 'content' => "- 상품명:\n- 주문번호:"]);

        $this->actingAs($this->member)
            ->getJson($this->userFormUrl())
            ->assertOk()
            ->assertJsonPath('data.content', "- 상품명:\n- 주문번호:")
            ->assertJsonPath('data.content_mode', 'text');
    }

    /**
     * 답변글 본문에도 기본 양식이 깔린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_02
     *
     * @effects template_form_02
     */
    #[Test]
    public function 답변글_본문에도_기본_양식이_깔린다(): void
    {
        $this->template(['is_default' => true, 'content' => '답변 양식 본문']);
        $parentId = $this->createTestPost(['user_id' => $this->member->id, 'author_name' => null, 'title' => '원글']);

        $this->actingAs($this->member)
            ->getJson($this->userFormUrl("?parent_id={$parentId}"))
            ->assertOk()
            ->assertJsonPath('data.content', '답변 양식 본문')
            ->assertJsonPath('data.parent_id', $parentId);
    }

    /**
     * HTML 기본 양식은 content mode 도 html 로 온다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_03
     *
     * @effects template_form_03
     */
    #[Test]
    public function HTML_기본_양식은_content_mode_도_html_로_온다(): void
    {
        $this->template([
            'is_default' => true,
            'content_mode' => 'html',
            'content' => '<p>HTML 양식</p>',
        ]);

        $this->actingAs($this->member)
            ->getJson($this->userFormUrl())
            ->assertOk()
            ->assertJsonPath('data.content_mode', 'html')
            ->assertJsonPath('data.content', '<p>HTML 양식</p>');
    }

    /**
     * 기본 양식이 없으면 본문이 빈 값이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_04
     *
     * @effects template_form_04
     */
    #[Test]
    public function 기본_양식이_없으면_본문이_빈_값이다(): void
    {
        // 기본으로 지정하지 않은 양식만 있으면 종전처럼 빈 본문이다
        $this->template(['is_default' => false]);

        $this->actingAs($this->member)
            ->getJson($this->userFormUrl())
            ->assertOk()
            ->assertJsonPath('data.content', '')
            ->assertJsonPath('data.content_mode', 'text');
    }

    /**
     * 기본 양식이 꺼져 있으면 본문이 빈 값이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_05
     *
     * @effects template_form_05
     */
    #[Test]
    public function 기본_양식이_꺼져_있으면_본문이_빈_값이다(): void
    {
        $this->template(['is_default' => true, 'is_active' => false, 'content' => '꺼진 양식']);

        $this->actingAs($this->member)
            ->getJson($this->userFormUrl())
            ->assertOk()
            ->assertJsonPath('data.content', '');
    }

    /**
     * 고르기가 꺼지면 사용자 목록은 비지만 기본 양식은 깔린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_06
     *
     * @effects template_form_06
     */
    #[Test]
    public function 고르기가_꺼지면_사용자_목록은_비지만_기본_양식은_깔린다(): void
    {
        $this->updateBoardSettings(['allow_post_template_choice' => false]);
        $this->template(['is_default' => true, 'content' => '기본 양식 본문']);
        $this->template(['name' => json_encode(['ko' => '둘째'], JSON_UNESCAPED_UNICODE), 'sort_order' => 1]);

        $response = $this->actingAs($this->member)->getJson($this->userFormUrl());

        $response->assertOk()
            ->assertJsonPath('data.content', '기본 양식 본문')
            ->assertJsonPath('data.post_templates', []);
    }

    /**
     * 고르기가 켜지면 사용자 목록에 활성 양식이 전량 실린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_07
     *
     * @effects template_form_07
     */
    #[Test]
    public function 고르기가_켜지면_사용자_목록에_활성_양식이_전량_실린다(): void
    {
        $this->updateBoardSettings(['allow_post_template_choice' => true]);
        $this->template(['is_default' => true, 'sort_order' => 0]);
        $this->template(['name' => json_encode(['ko' => '둘째'], JSON_UNESCAPED_UNICODE), 'sort_order' => 1]);
        $this->template(['name' => json_encode(['ko' => '꺼진 것'], JSON_UNESCAPED_UNICODE), 'is_active' => false, 'sort_order' => 2]);

        $response = $this->actingAs($this->member)->getJson($this->userFormUrl());

        $response->assertOk();

        $templates = $response->json('data.post_templates');

        // 꺼진 양식은 사용자 응답에서 빠진다
        $this->assertCount(2, $templates);
        // 사용자 응답의 이름은 현재 언어 글자다(다국어 원본이 아니다)
        $this->assertIsString($templates[0]['name']);
        $this->assertArrayHasKey('content', $templates[0]);
        $this->assertArrayHasKey('content_mode', $templates[0]);
    }

    /**
     * 수정 모드는 양식을 깔지 않고 목록도 비운다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_08
     *
     * @effects template_form_08
     */
    #[Test]
    public function 수정_모드는_양식을_깔지_않고_목록도_비운다(): void
    {
        $this->updateBoardSettings(['allow_post_template_choice' => true]);
        $this->template(['is_default' => true, 'content' => '양식으로 덮이면 안 된다']);

        $postId = $this->createTestPost([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => '쓰던 글',
            'content' => '작성자가 쓴 본문입니다.',
        ]);

        $response = $this->actingAs($this->member)->getJson($this->userFormUrl("?post_id={$postId}"));

        $response->assertOk()
            ->assertJsonPath('data.content', '작성자가 쓴 본문입니다.')
            ->assertJsonPath('data.post_templates', []);
    }

    /**
     * 관리자 응답은 고르기가 꺼져 있어도 전량을 싣는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_09
     *
     * @effects template_form_09
     */
    #[Test]
    public function 관리자_응답은_고르기가_꺼져_있어도_전량을_싣는다(): void
    {
        // 운영자는 회원 선택을 꺼 둔 게시판에서도 양식을 고를 수 있다(제품 결정)
        $this->updateBoardSettings(['allow_post_template_choice' => false]);
        $this->template(['is_default' => true, 'sort_order' => 0]);
        $this->template(['name' => json_encode(['ko' => '둘째'], JSON_UNESCAPED_UNICODE), 'sort_order' => 1]);

        $response = $this->actingAs($this->adminWithManage)->getJson($this->adminFormUrl());

        $response->assertOk();
        $this->assertCount(2, $response->json('data.post_templates'));
    }

    /**
     * 관리자 수정 모드는 목록을 비운다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_10
     *
     * @effects template_form_10
     */
    #[Test]
    public function 관리자_수정_모드는_목록을_비운다(): void
    {
        $this->template(['is_default' => true]);
        $postId = $this->createTestPost(['title' => '관리자가 고칠 글']);

        $this->actingAs($this->adminWithManage)
            ->getJson($this->adminFormUrl("?post_id={$postId}"))
            ->assertOk()
            ->assertJsonPath('data.post_templates', []);
    }

    /**
     * 관리자 새 글 본문에도 기본 양식이 깔린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_11
     *
     * @effects template_form_11
     */
    #[Test]
    public function 관리자_새_글_본문에도_기본_양식이_깔린다(): void
    {
        $this->template(['is_default' => true, 'content' => '관리자 글쓰기 양식']);

        $this->actingAs($this->adminWithManage)
            ->getJson($this->adminFormUrl())
            ->assertOk()
            ->assertJsonPath('data.content', '관리자 글쓰기 양식');
    }

    /**
     * 사용자 글쓰기에서도 운영자는 고르기가 꺼져 있어도 전량을 받는다 — 를 단정합니다.
     *
     * 「회원 양식 고르기」 는 회원에게 거는 설정이다. 운영자(그 게시판의 관리 권한자)는 관리자 글쓰기와 같이
     * 사용자 글쓰기 화면에서도 양식을 고를 수 있어야 한다. 일반 회원은 종전대로 빈 목록이고, 수정 모드는 누구에게나 비운다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=template_form_12
     *
     * @effects template_form_12
     */
    #[Test]
    public function 사용자_글쓰기에서도_운영자는_고르기가_꺼져_있어도_전량을_받는다(): void
    {
        $this->updateBoardSettings(['allow_post_template_choice' => false]);
        $this->template(['is_default' => true, 'sort_order' => 0]);
        $this->template(['name' => json_encode(['ko' => '둘째'], JSON_UNESCAPED_UNICODE), 'sort_order' => 1]);
        $this->template(['name' => json_encode(['ko' => '꺼진 양식'], JSON_UNESCAPED_UNICODE), 'sort_order' => 2, 'is_active' => false]);

        // 운영자 — 그 게시판의 관리 권한자가 사용자 화면의 글쓰기 권한도 가진 경우(실제 게시판의 기본 구성)
        $slug = $this->board->slug;
        $manager = $this->createAdminUser(["sirsoft-board.{$slug}.posts.read", "sirsoft-board.{$slug}.posts.write"]);
        $this->resetPermissionMiddlewareCache();

        $operator = $this->actingAs($manager)->getJson($this->userFormUrl());
        $operator->assertOk();
        $this->assertCount(2, $operator->json('data.post_templates'), '운영자에게는 사용 중인 양식이 전량 실려야 한다(꺼진 양식 제외).');

        // 대조군 — 일반 회원은 설정을 따른다
        $this->actingAs($this->member)->getJson($this->userFormUrl())
            ->assertOk()
            ->assertJsonPath('data.post_templates', []);

        // 수정 모드는 운영자에게도 비운다 (쓰던 글을 양식으로 덮지 않는다)
        $postId = $this->createTestPost(['user_id' => $manager->id, 'author_name' => null]);
        $this->actingAs($manager)->getJson($this->userFormUrl('?post_id='.$postId))
            ->assertOk()
            ->assertJsonPath('data.post_templates', []);
    }
}
