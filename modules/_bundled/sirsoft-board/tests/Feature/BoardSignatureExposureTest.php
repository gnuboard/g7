<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 글쓴이 서명 노출 테스트
 *
 * 검증 목적 — 네 조건을 **모두** 만족할 때만 응답에 `author.signature` 가 실린다.
 * 1. 게시판 설정 use_signature 가 켜짐
 * 2. 회원 항목 signature 가 사용 중 (회원 항목 설정이 상위)
 * 3. 회원 글 (비회원 글에는 서명이 없다)
 * 4. 본문을 볼 수 있는 상태 (비밀글 미검증·삭제·블라인드면 서명도 가린다)
 *
 * 조건이 어긋나면 키를 **아예 싣지 않는다**(null 로 싣지 않는다) — 화면 조건이 하나로 모인다.
 */
#[Group('board')]
class BoardSignatureExposureTest extends BoardTestCase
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
        return 'board-signature';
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
            'name' => ['ko' => '서명 노출 테스트 게시판', 'en' => 'Signature Board'],
            'is_active' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => [],
            'use_signature' => true,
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
        $this->member->signature = "홍길동입니다.\n잘 부탁드립니다.";
        $this->member->save();

        $this->adminWithManage = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.manage",
            "sirsoft-board.{$slug}.admin.posts.read",
        ]);

        $this->grantUserRolePermissions(['posts.read', 'posts.write']);
    }

    /**
     * 회원 항목 「서명」을 끈 상태를 만듭니다.
     *
     * 저장 행이 있으면 끄고, 없으면(코어 선언만 있는 상태) 꺼진 저장 행을 만듭니다.
     * 항목 저장소의 요청 메모도 비워 같은 요청에서 바뀐 값을 읽게 합니다.
     *
     * @return void 반환값 없음
     */
    private function disableSignatureField(): void
    {
        $existing = DB::table('field_definitions')
            ->where('field_set', 'core.user')
            ->where('key', 'signature')
            ->first();

        if ($existing !== null) {
            DB::table('field_definitions')->where('id', $existing->id)->update(['enabled' => false]);
        } else {
            $declaration = collect((array) config('core.fields', []))
                ->first(fn ($field) => ($field['field_set'] ?? null) === 'core.user' && ($field['key'] ?? null) === 'signature');

            DB::table('field_definitions')->insert([
                'field_set' => 'core.user',
                'key' => 'signature',
                'type' => $declaration['type'] ?? 'textarea',
                'name' => json_encode($declaration['name'] ?? ['ko' => '서명'], JSON_UNESCAPED_UNICODE),
                'storage' => $declaration['storage'] ?? 'column',
                'storage_target' => $declaration['storage_target'] ?? 'signature',
                'source_type' => 'core',
                'source_identifier' => 'core',
                'enabled' => false,
                'required' => false,
                'sort_order' => $declaration['sort_order'] ?? 100,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 메모는 **인터페이스 바인딩**(scoped)에 붙어 있다 — 구상 클래스로 app() 하면 새 인스턴스를
        // 받아 엉뚱한 메모를 비운다. 그러면 저장 행이 비어 있다고 기억한 채 코어 선언(켜짐)으로 되돌아간다.
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();
    }

    /**
     * 글 상세 응답을 받습니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  User|null  $actor  요청자 (null 이면 비로그인)
     * @return TestResponse 응답
     */
    private function show(int $postId, ?User $actor = null): TestResponse
    {
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}";

        return $actor ? $this->actingAs($actor)->getJson($url) : $this->getJson($url);
    }

    /**
     * 회원 글을 만듭니다.
     *
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return int 게시글 ID
     */
    private function memberPost(array $attributes = []): int
    {
        return $this->createTestPost(array_merge([
            'user_id' => $this->member->id,
            'author_name' => null,
            'title' => '서명 시험 글',
            'content' => '본문입니다.',
        ], $attributes));
    }

    /**
     * 설정이 켜지고 회원 글이면 서명이 실린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_01
     *
     * @effects signature_01
     */
    #[Test]
    public function 설정이_켜지고_회원_글이면_서명이_실린다(): void
    {
        $postId = $this->memberPost();

        $response = $this->show($postId, $this->member);

        $response->assertOk();
        $this->assertSame("홍길동입니다.\n잘 부탁드립니다.", $response->json('data.author.signature'));
    }

    /**
     * 비로그인에게도 설정대로 서명이 보인다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_02
     *
     * @effects signature_02
     */
    #[Test]
    public function 비로그인에게도_설정대로_서명이_보인다(): void
    {
        $postId = $this->memberPost();

        $response = $this->show($postId);

        $response->assertOk();
        $this->assertSame("홍길동입니다.\n잘 부탁드립니다.", $response->json('data.author.signature'));
    }

    /**
     * 설정이 꺼지면 키가 실리지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_03
     *
     * @effects signature_03
     */
    #[Test]
    public function 설정이_꺼지면_키가_실리지_않는다(): void
    {
        $this->updateBoardSettings(['use_signature' => false]);
        $postId = $this->memberPost();

        $response = $this->show($postId, $this->member);

        $response->assertOk();
        $this->assertArrayNotHasKey('signature', $response->json('data.author'));
    }

    /**
     * 비회원 글에는 서명 키가 없다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_04
     *
     * @effects signature_04
     */
    #[Test]
    public function 비회원_글에는_서명_키가_없다(): void
    {
        $postId = $this->createTestPost([
            'user_id' => null,
            'author_name' => '비회원',
            'password' => Hash::make('guest-1234'),
            'title' => '비회원 글',
        ]);

        $response = $this->show($postId);

        $response->assertOk();
        $this->assertArrayNotHasKey('signature', $response->json('data.author'));
    }

    /**
     * 서명이 비어 있으면 키가 실리지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_05
     *
     * @effects signature_05
     */
    #[Test]
    public function 서명이_비어_있으면_키가_실리지_않는다(): void
    {
        $empty = $this->createUser();
        $empty->signature = '';
        $empty->save();

        $postId = $this->memberPost(['user_id' => $empty->id]);

        $response = $this->show($postId, $empty);

        $response->assertOk();
        $this->assertArrayNotHasKey('signature', $response->json('data.author'));
    }

    /**
     * 회원 항목 서명을 끄면 키가 실리지 않는다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_06
     *
     * @effects signature_06
     */
    #[Test]
    public function 회원_항목_서명을_끄면_키가_실리지_않는다(): void
    {
        // 회원 항목 설정이 상위다 — 게시판 설정이 켜져 있어도 보이지 않는다.
        // 항목은 저장 행(field_definitions)이 있으면 그것을, 없으면 코어 선언(config)을 쓴다.
        // 운영자가 관리자 화면에서 끈 상태를 재현하려면 저장 행을 끈다.
        $this->disableSignatureField();

        $postId = $this->memberPost();

        $response = $this->show($postId, $this->member);

        $response->assertOk();
        $this->assertArrayNotHasKey('signature', $response->json('data.author'));
    }

    /**
     * 블라인드 글은 본문과 함께 서명도 가린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_07
     *
     * @effects signature_07
     */
    #[Test]
    public function 블라인드_글은_본문과_함께_서명도_가린다(): void
    {
        $postId = $this->memberPost(['status' => 'blinded']);

        // 비로그인은 블라인드 본문을 볼 수 없다 — 서명도 실리지 않는다
        $response = $this->show($postId);

        $response->assertOk();
        $this->assertArrayNotHasKey('signature', $response->json('data.author'));
    }

    /**
     * 검증하지 않은 비밀글은 서명도 가린다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_08
     *
     * @effects signature_08
     */
    #[Test]
    public function 검증하지_않은_비밀글은_서명도_가린다(): void
    {
        $postId = $this->memberPost(['is_secret' => true]);

        // 제3자(비로그인)는 비밀글 본문을 볼 수 없다
        $response = $this->show($postId);

        $response->assertOk();
        $this->assertArrayNotHasKey('signature', $response->json('data.author'));
    }

    /**
     * 작성자 본인은 블라인드된 자기 글에서도 서명을 본다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_09
     *
     * @effects signature_09
     */
    #[Test]
    public function 작성자_본인은_블라인드된_자기_글에서도_서명을_본다(): void
    {
        // 서명은 **본문과 같은 게이트**를 쓴다 — 본문을 볼 수 있는 사람에게는 서명도 보인다.
        // 블라인드 글의 본문은 작성자 본인에게 보이므로(PostContentGate::canViewBlinded)
        // 서명도 함께 실린다. 「숨김」이 과하게 걸려 작성자에게까지 사라지지 않는지 잰다.
        $postId = $this->memberPost(['status' => 'blinded']);

        $response = $this->show($postId, $this->member);

        $response->assertOk();
        $this->assertSame("홍길동입니다.\n잘 부탁드립니다.", $response->json('data.author.signature'));
    }

    /**
     * 목록 응답도 서명 판정을 지나고 500 이 되지 않는다 — 를 단정합니다.
     *
     * 목록은 `PostCollection` 이 `new PostResource($post)` 로 리소스를 다시 감싸므로
     * `$this->resource` 가 곧 `Post` 가 아니다. 서명 판정이 그 값을 본문 게이트의 타입 지정
     * 인자로 넘기면 목록 응답 **전체가 500** 이 된다(2026-12-03 브라우저 실측에서 드러난 결함 —
     * 상세만 보던 시험 9건은 모두 통과했다).
     *
     * @return void 반환값 없음
     *
     * @scenario case=signature_10
     *
     * @effects signature_10
     */
    #[Test]
    public function 목록_응답도_서명_판정에서_깨지지_않는다(): void
    {
        $this->memberPost();

        $response = $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts");

        $response->assertOk();
        $this->assertNotEmpty($response->json('data.data'));
    }
}
