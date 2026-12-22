<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Seo;

use App\Enums\ExtensionStatus;
use App\Extension\TemplateManager;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Plugin;
use App\Models\Role;
use App\Seo\SeoCacheManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 게시물 SEO 통합 회귀 테스트.
 *
 * 회귀: 첨부 이미지가 있는 게시물의 SEO 응답에 og:image 가 포함되어야 함.
 * (페이스북·슬랙·쓰레드 미리보기 카드 노출 조건)
 *
 * 셋업: ModuleTestCase (DatabaseTransactions — 빠름) + 의존성 모듈/플러그인/템플릿 활성화 +
 *        SeoRenderer 의 DataSourceResolver 가 사용하는 Http facade 만 같은 process 의
 *        internal kernel 로 redirect (외부 PHP-FPM 의 별도 connection 으로 인한 트랜잭션 미가시 회피).
 *        SeoRenderer / BoardModule.seoOgDefaults / DataSourceResolver 의 비즈니스 로직 자체는 실제 코드.
 */
class PostSeoOgImageRenderingTest extends ModuleTestCase
{
    /**
     * 의존 모듈·플러그인을 매니페스트 버전으로 등록하고 사용자 템플릿을 활성화한 뒤, 봇 렌더가 부르는 내부 API 를 같은 프로세스로 돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 의존성 모듈 (sirsoft-ecommerce / sirsoft-page) 을 active 상태로 등록 — 템플릿 의존 만족용
        // (전체 install 은 비용 크므로 Module DB 행만 직접 셋업)
        // 버전은 번들 매니페스트 실버전으로 등록한다. sirsoft-basic 템플릿은 의존성 제약
        // (예: sirsoft-ecommerce >=1.0.2) 을 두므로, 하드코딩 버전은 확장 버전 bump 시 stale 되어
        // installTemplate() 이 "버전이 맞지 않습니다" 로 실패 → 활성 user 템플릿 부재 →
        // SEO 라우트 미해석 → og:image 미출력으로 이어진다. updateOrCreate 로 기존 행의
        // stale 버전까지 매니페스트 값으로 교정한다(트랜잭션 롤백으로 격리).
        // 게시판 자신도 넣는다 — ModuleTestCase 가 1.0.0 으로 등록하므로, 템플릿이 게시판 최소 버전을
        // 올리면(>=1.2.0) 같은 이유로 설치가 실패한다.
        foreach ([
            ['sirsoft-board', 'sirsoft', '게시판', 'Board'],
            ['sirsoft-ecommerce', 'sirsoft', '이커머스', 'Ecommerce'],
            ['sirsoft-page', 'sirsoft', '페이지', 'Page'],
        ] as [$id, $vendor, $ko, $en]) {
            $manifestVersion = json_decode(
                (string) @file_get_contents(base_path("modules/_bundled/{$id}/module.json")),
                true
            )['version'] ?? '1.0.0';

            Module::updateOrCreate(
                ['identifier' => $id],
                [
                    'vendor' => $vendor,
                    'name' => ['ko' => $ko, 'en' => $en],
                    'status' => ExtensionStatus::Active->value,
                    'version' => $manifestVersion,
                    'config' => [],
                ]
            );
        }
        Plugin::firstOrCreate(
            ['identifier' => 'sirsoft-daum_postcode'],
            [
                'vendor' => 'sirsoft',
                'name' => ['ko' => '다음 우편번호', 'en' => 'Daum Postcode'],
                'status' => ExtensionStatus::Active->value,
                'version' => '1.0.0',
                'config' => [],
            ]
        );

        // 템플릿 활성화
        $tm = app(TemplateManager::class);
        try {
            $tm->installTemplate('sirsoft-basic');
        } catch (\Throwable) {
        }
        try {
            $tm->activateTemplate('sirsoft-basic');
        } catch (\Throwable) {
        }

        // SEO 캐시 격리
        try {
            app(SeoCacheManager::class)->clearAll();
        } catch (\Throwable) {
        }

        // Http facade redirect — DataSourceResolver 가 호출하는 외부 HTTP 를 같은 process 의 internal kernel 로
        Http::fake(function (Request $request) {
            $url = $request->url();
            $path = parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);
            $internal = $this->call($request->method(), $path.($query ? '?'.$query : ''));

            return Http::response($internal->getContent(), $internal->getStatusCode(), $internal->headers->all());
        });
    }

    /**
     * 회귀: 첨부 이미지가 있는 게시물 SEO 응답에 og:image 절대 URL 포함.
     *
     * @scenario case=image_attachment
     *
     * @effects post_seo_emits_og_image_from_attachment_preview
     *
     * @return void 반환값 없음
     */
    public function test_post_with_image_attachment_emits_og_image(): void
    {
        config([
            'g7_settings.core.seo.bot_detection_enabled' => true,
            'g7_settings.core.seo.bot_detection_library_enabled' => true,
            'g7_settings.modules.sirsoft-board.seo.seo_post_detail' => true,
        ]);

        $board = Board::factory()->create([
            'slug' => 'gallery-'.uniqid(),
            'is_active' => true,
        ]);

        // guest role 에 board posts read 권한 부여 — 봇/비로그인이 게시글 SEO 받을 수 있도록
        $readPerm = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$board->slug}.posts.read"],
            ['name' => ['ko' => '게시글 조회', 'en' => 'Read Posts'], 'type' => 'user']
        );
        Role::where('identifier', 'guest')->first()->permissions()->syncWithoutDetaching([$readPerm->id]);

        $post = Post::create([
            'board_id' => $board->id,
            'title' => '첨부 이미지 게시글',
            'content' => '본문 내용',
            'ip_address' => '127.0.0.1',
            'is_secret' => false,
            'user_id' => null,
        ]);

        Attachment::create([
            'board_id' => $board->id,
            'post_id' => $post->id,
            'hash' => substr(md5(uniqid('a', true)), 0, 12),
            'original_filename' => 'sample.jpg',
            'stored_filename' => 'sample.jpg',
            'disk' => 'local',
            'path' => 'attachments/sample.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
        ]);

        $response = $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1'])
            ->get("/board/{$board->slug}/{$post->id}");

        $body = (string) $response->getContent();

        $this->assertStringContainsString('og:image', $body, 'og:image 메타태그 출력 필수');
        $this->assertMatchesRegularExpression(
            '#<meta property="og:image" content="https?://[^"]+/api/modules/sirsoft-board/[^"]*/preview\?size=og"#',
            $body,
            'og:image 는 절대 URL + attachment preview 경로 + og 썸네일 규격(?size=og)'
        );
    }

    /**
     * 목록 보기만 있는 비회원(봇)이 글 주소를 열면 검색엔진용 화면에 본문(og:description 포함)이 실리지 않는다.
     * 글 읽기까지 주면 같은 주소에 본문이 실린다(「봇 렌더·OG 는 상세 API 판정을 따른다 — 시험으로 확인」).
     *
     * @scenario case=list_only_guest
     *
     * @effects post_seo_list_only_guest_gets_no_body
     *
     * @return void 반환값 없음
     */
    public function test_list_only_guest_bot_render_has_no_post_body(): void
    {
        config([
            'g7_settings.core.seo.bot_detection_enabled' => true,
            'g7_settings.core.seo.bot_detection_library_enabled' => true,
            'g7_settings.modules.sirsoft-board.seo.seo_post_detail' => true,
        ]);

        $board = Board::factory()->create([
            'slug' => 'seo-list-only-'.uniqid(),
            'is_active' => true,
        ]);
        $guest = Role::where('identifier', 'guest')->first();
        $grant = function (string $key) use ($board, $guest): void {
            $perm = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']
            );
            $guest->permissions()->syncWithoutDetaching([$perm->id]);
            PermissionMiddleware::clearGuestRoleCache();
        };
        $grant('posts.list');

        $post = Post::create([
            'board_id' => $board->id,
            'title' => '봇 렌더 목록만 제목',
            'content' => '봇렌더본문표식 문장',
            'ip_address' => '127.0.0.1',
            'is_secret' => false,
            'user_id' => null,
        ]);

        $listOnly = (string) $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1'])
            ->get("/board/{$board->slug}/{$post->id}")->getContent();
        $this->assertStringNotContainsString('봇렌더본문표식', $listOnly, '목록만 비회원 봇 화면에 본문이 없다');

        app(SeoCacheManager::class)->clearAll();
        $grant('posts.read');
        $reader = (string) $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1'])
            ->get("/board/{$board->slug}/{$post->id}")->getContent();
        $this->assertStringContainsString('봇렌더본문표식', $reader, '대조 — 글 읽기가 있으면 같은 주소에 본문이 실린다');
    }
}
