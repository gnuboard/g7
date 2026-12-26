<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Html;

require_once __DIR__.'/../../BoardTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Support\PostBodyHtml;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 글 본문 HTML 저장 정화
 *
 * `content_mode=html` 로 저장·수정하는 글은 `PostBodyHtml::sanitize`(코어 `ContentHtmlPolicy::forStorage()`)를 거친다 —
 * script·on* 이벤트 속성·javascript: 주소가 빠진다. 권한 있는 사람의 CKEditor 서식(figure·figcaption·class·style·img·표·링크
 * target/rel·목록·인용·소제목)은 정화 뒤에도 그대로 남아야 한다(S13). 글자(text) 모드 저장은 정화하지 않고 원문 그대로 둔다.
 * 정화는 저장 시점만이라, 이미 저장된 글은 읽기·목록 요청으로 바뀌지 않는다.
 *
 * @scenario board-reply-html-permission
 */
class PostBodyHtmlSanitizeTest extends BoardTestCase
{
    protected static bool $mirrorListWithRead = false;

    /**
     * CKEditor 5 가 만드는 서식 묶음 — 이 조각들이 정화 뒤 그대로 남아야 한다(S13 고정 목록).
     *
     * @var array<string, string>
     */
    private const CKEDITOR_FRAGMENTS = [
        'h2' => '<h2>소제목 둘</h2>',
        'h3' => '<h3>소제목 셋</h3>',
        'h4' => '<h4>소제목 넷</h4>',
        'p.class+style' => '<p class="text-big" style="color:red;text-align:center">서식 문단 <strong>굵게</strong> <em>기울임</em></p>',
        'figure.image+img(src,alt,width)+figcaption' => '<figure class="image image-style-side"><img src="/storage/board/a.png" alt="그림 설명" width="300"><figcaption>그림 캡션</figcaption></figure>',
        'figure.table+table/thead/tbody/tr/td' => '<figure class="table"><table><thead><tr><th>머리칸</th></tr></thead><tbody><tr><td>본문칸</td></tr></tbody></table></figure>',
        'a[target][rel]' => '<a href="https://example.com/page" target="_blank" rel="noopener noreferrer">바깥 링크</a>',
        'ul/li' => '<ul><li>점 목록</li></ul>',
        'ol/li' => '<ol><li>번호 목록</li></ol>',
        'blockquote' => '<blockquote><p>인용문</p></blockquote>',
    ];

    private User $member;

    /**
     * HTML 사용 권한을 가진 회원을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $this->createUser();

        $role = Role::where('identifier', 'user')->first();
        foreach (['posts.list', 'posts.read', 'posts.write', 'posts.use-html'] as $key) {
            $perm = Permission::firstOrCreate(['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"], ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
    }

    /**
     * 이 게시판 사용자 글 API 주소를 만듭니다.
     *
     * @param  string  $tail  경로 뒤에 붙일 조각
     * @return string 요청 주소
     */
    private function url(string $tail = ''): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts{$tail}";
    }

    /**
     * 제목으로 저장된 본문을 읽습니다.
     *
     * @param  string  $title  글 제목
     * @return string 저장된 본문
     */
    private function savedContent(string $title): string
    {
        return (string) DB::table('board_posts')->where('board_id', $this->board->id)->where('title', $title)->value('content');
    }

    /**
     * 위험 요소 — script(내용째)·on* 이벤트 속성·javascript: 주소(대소문자·앞 공백 섞어도)가 저장 본문에서 빠지고, 그 둘레 글자는 남는다.
     *
     * @scenario surface=store, access=allowed
     *
     * @effects html_store_is_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_dangerous_markup_is_removed_on_store(): void
    {
        $this->actingAs($this->member, 'sanctum')->postJson($this->url(), [
            'title' => '위험 요소',
            'content' => '<p onclick="steal()">문단</p><script>alert(1)</script>'
                .'<a href="javascript:alert(2)">링크1</a><a href=" JaVaScRiPt:alert(3)">링크2</a>'
                .'<img src="/storage/x.png" onerror="alert(4)"><div onmouseover="x()">상자</div>',
            'content_mode' => 'html',
        ])->assertSuccessful();

        $saved = $this->savedContent('위험 요소');
        $this->assertStringNotContainsStringIgnoringCase('<script', $saved);
        $this->assertStringNotContainsString('alert(1)', $saved);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $saved);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $saved);
        foreach (['문단', '링크1', '링크2', '상자', '/storage/x.png'] as $kept) {
            $this->assertStringContainsString($kept, $saved);
        }
    }

    /**
     * CKEditor 서식 묶음이 저장(새 글)과 수정 뒤에도 조각째 남는다(S13). 지워지는 조각이 생기면 이 시험이 그 조각 이름으로 실패한다.
     *
     * @scenario surface=store, access=allowed
     *
     * @effects ckeditor_formatting_survives_sanitize
     *
     * @return void 반환값 없음
     */
    public function test_ckeditor_formatting_bundle_survives_store_and_update(): void
    {
        $html = implode('', self::CKEDITOR_FRAGMENTS);

        $created = $this->actingAs($this->member, 'sanctum')->postJson($this->url(), [
            'title' => 'CKEditor 서식', 'content' => $html, 'content_mode' => 'html',
        ])->assertSuccessful();
        $this->assertFragmentsKept($this->savedContent('CKEditor 서식'), '저장');

        $postId = (int) DB::table('board_posts')->where('board_id', $this->board->id)->where('title', 'CKEditor 서식')->value('id');
        $this->assertGreaterThan(0, $postId, (string) $created->getContent());

        $this->actingAs($this->member, 'sanctum')->putJson($this->url("/{$postId}"), [
            'title' => 'CKEditor 서식 수정', 'content' => $html.'<script>alert(9)</script>', 'content_mode' => 'html',
        ])->assertSuccessful();
        $updated = $this->savedContent('CKEditor 서식 수정');
        $this->assertFragmentsKept($updated, '수정');
        $this->assertStringNotContainsString('<script', $updated, '수정 저장도 정화한다');
    }

    /**
     * 관리자 화면 저장도 같은 정화를 거친다(비회원·회원·관리자 모두 같다 — 계획 D-4).
     *
     * @scenario surface=admin_post_form, access=allowed
     *
     * @effects html_store_is_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_admin_html_store_is_sanitized_the_same_way(): void
    {
        $slug = $this->board->slug;
        $admin = $this->createAdminUser([
            "sirsoft-board.{$slug}.admin.posts.read",
            "sirsoft-board.{$slug}.admin.posts.write",
            "sirsoft-board.{$slug}.admin.manage",
        ]);

        $this->actingAs($admin)->postJson("/api/modules/sirsoft-board/admin/board/{$slug}/posts", [
            'title' => '관리자 정화',
            'content' => self::CKEDITOR_FRAGMENTS['figure.image+img(src,alt,width)+figcaption'].'<script>alert(1)</script><p onclick="x()">관리자 문단</p>',
            'content_mode' => 'html',
        ])->assertStatus(201);

        $saved = $this->savedContent('관리자 정화');
        $this->assertStringContainsString(self::CKEDITOR_FRAGMENTS['figure.image+img(src,alt,width)+figcaption'], $saved);
        $this->assertStringNotContainsString('<script', $saved);
        $this->assertStringNotContainsString('onclick', $saved);
        $this->assertStringContainsString('관리자 문단', $saved);
    }

    /**
     * 글자(text) 모드 저장은 정화하지 않는다 — 태그처럼 보이는 글자도 원문 그대로 저장된다(화면이 글자로 그린다).
     *
     * @scenario surface=store, access=allowed
     *
     * @effects text_mode_store_not_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_text_mode_store_keeps_raw_content(): void
    {
        $raw = '부등호 a<b 와 <script>alert(1)</script> 그리고 <p onclick="x()">글자</p> 를 그대로 적습니다';

        $this->actingAs($this->member, 'sanctum')->postJson($this->url(), [
            'title' => '글자 원문', 'content' => $raw, 'content_mode' => 'text',
        ])->assertSuccessful();

        $this->assertSame($raw, $this->savedContent('글자 원문'));
    }

    /**
     * 정화는 저장 시점만 — 정화 이전에 저장된 html 글은 상세·목록·폼 데이터 요청으로 DB 값이 바뀌지 않는다.
     *
     * @scenario surface=store, access=allowed
     *
     * @effects stored_posts_unchanged_by_sanitize
     *
     * @return void 반환값 없음
     */
    public function test_existing_stored_post_is_not_rewritten(): void
    {
        $legacy = '<p onclick="old()">예전 글</p><script>alert("legacy")</script>';
        $postId = $this->createTestPost(['user_id' => $this->member->id, 'title' => '예전 html 글', 'content' => $legacy, 'content_mode' => 'html']);

        $this->actingAs($this->member, 'sanctum')->getJson($this->url("/{$postId}"))->assertOk();
        $this->actingAs($this->member, 'sanctum')->getJson($this->url())->assertOk();
        $this->actingAs($this->member, 'sanctum')->getJson($this->url("/form-data?post_id={$postId}"))->assertOk();

        $this->assertSame($legacy, (string) DB::table('board_posts')->where('id', $postId)->value('content'));
    }

    /**
     * 저장 본문에 CKEditor 조각이 모두 남았는지 확인합니다 — 빠진 조각 이름을 모아 한 번에 실패시킨다.
     *
     * @param  string  $saved  저장된 본문
     * @param  string  $stage  저장 단계 이름 (실패 문구용)
     * @return void 반환값 없음
     */
    private function assertFragmentsKept(string $saved, string $stage): void
    {
        $missing = [];
        foreach (self::CKEDITOR_FRAGMENTS as $name => $fragment) {
            if (! str_contains($saved, $fragment)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, "{$stage} 뒤 정화가 지운 CKEditor 서식 조각 — 확인 필요:\n{$saved}");
    }

    /**
     * 글자 글을 본문 없이 html 로만 바꿔도 저장된 본문을 거른다.
     *
     * @scenario surface=update, access=allowed
     *
     * @effects html_store_is_sanitized
     *
     * @return void 반환값 없음
     */
    public function test_switching_mode_to_html_without_content_sanitizes_stored_body(): void
    {
        $this->actingAs($this->member, 'sanctum')->postJson($this->url(), [
            'title' => '모드만 변경', 'content' => '<p onclick="steal()">남는 글자</p><script>alert(1)</script>', 'content_mode' => 'text',
        ])->assertSuccessful();
        $this->assertStringContainsString('<script>', $this->savedContent('모드만 변경'), '글자 글은 거르지 않는다');
        $id = DB::table('board_posts')->where('board_id', $this->board->id)->where('title', '모드만 변경')->value('id');

        $this->actingAs($this->member, 'sanctum')->putJson($this->url("/{$id}"), ['content_mode' => 'html'])->assertSuccessful();

        $saved = $this->savedContent('모드만 변경');
        $this->assertSame('html', DB::table('board_posts')->where('board_id', $this->board->id)->where('id', $id)->value('content_mode'));
        $this->assertStringNotContainsStringIgnoringCase('<script', $saved);
        $this->assertStringNotContainsString('onclick', $saved);
        $this->assertStringContainsString('남는 글자', $saved);
    }

    /**
     * 글자 강등은 태그를 떼고 `<br>`·블록 경계를 줄바꿈으로 살린다(4-D-3·D6) — 여는 블록 앞도 경계라 앞 글자에 붙지 않고, 빈 줄을 더 만들지 않는다.
     *
     * @scenario surface=form_data, access=denied
     *
     * @effects html_downgrade_keeps_block_boundaries
     *
     * @return void 반환값 없음
     */
    public function test_plain_text_downgrade_keeps_block_boundaries(): void
    {
        $cases = [
            '중첩 목록' => ['<ul><li>항목<ul><li>하위</li></ul></li><li>둘</li></ul>', "항목\n하위\n\n둘"],
            '인용 안 문단' => ['<blockquote>인용<p>문단</p></blockquote>', "인용\n문단"],
            '글자 뒤 소제목' => ['앞글<h2>제목</h2>뒤', "앞글\n제목\n뒤"],
            '정의 목록' => ['<dl><dt>용어</dt><dd>뜻</dd></dl>', "용어\n뜻"],
            '이어진 문단' => ['<p>가</p><p>나<br>다</p>', "가\n나\n다"],
            '표' => ['<table><tbody><tr><td>1</td><td>2</td></tr><tr><td>3</td><td>4</td></tr></tbody></table>', "1 2\n3 4"],
        ];

        foreach ($cases as $name => [$html, $text]) {
            $this->assertSame($text, PostBodyHtml::toPlainText($html), $name);
        }
    }
}
