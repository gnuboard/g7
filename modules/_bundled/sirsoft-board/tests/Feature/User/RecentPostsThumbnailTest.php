<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 최근글 응답의 썸네일 필드 테스트
 *
 * 종전 최근글 응답에는 썸네일 필드 자체가 없었다 — 위젯이 썸네일·카드 형태를 그릴 수 없었다.
 *
 * 캐시에는 **URL 을 담지 않는다**: 보호 글 썸네일은 30분 한시 서명 URL 이라 24시간 공용 캐시에
 * 앉으면 만료되고 비열람자에게도 샌다. 캐시에는 첨부 해시와 보호 여부만 담고 URL 은 응답 시점에
 * 만든다(S16).
 */
class RecentPostsThumbnailTest extends ModuleTestCase
{
    private Board $board;

    /**
     * 공개 게시판과 썸네일 변종 글을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Board::where('is_active', true)->update(['is_active' => false]);
        Cache::flush();

        $this->board = Board::factory()->create(['is_active' => true, 'name' => ['ko' => '썸네일', 'en' => 'Thumb']]);

        $role = Role::where('identifier', 'guest')->first();
        if ($role) {
            $permission = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.posts.read"],
                ['name' => ['ko' => 'read', 'en' => 'read'], 'type' => 'user']
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
            PermissionMiddleware::clearGuestRoleCache();
        }
    }

    /**
     * 응답에 `thumbnail_url` 필드가 있고, 이미지가 없는 글은 null 이다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects recent_includes_thumbnail_url_field
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function response_carries_the_thumbnail_url_field(): void
    {
        $this->insertPost('이미지 없는 글');

        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $response->assertStatus(200);

        $response->assertJsonStructure(['data' => [['id', 'title', 'thumbnail_url']]]);
        $this->assertNull($response->json('data.0.thumbnail_url'));
    }

    /**
     * 첨부 이미지가 본문 첫 이미지 캐시보다 앞선다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects recent_thumbnail_prefers_attachment
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function attachment_takes_precedence_over_the_content_image(): void
    {
        $postId = $this->insertPost('첨부와 본문 둘 다', ['content_thumbnail_url' => '/media/inline/body.png']);
        $this->insertImageAttachment($postId, 'hashATT001');

        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');

        $response->assertStatus(200);
        $this->assertStringContainsString('/attachment/hashATT001/preview', (string) $response->json('data.0.thumbnail_url'));
    }

    /**
     * 첨부 이미지가 없으면 본문 첫 이미지 캐시로 폴백한다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects recent_thumbnail_falls_back_to_content_image
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function content_image_is_used_when_there_is_no_attachment(): void
    {
        $this->insertPost('본문 이미지만', ['content_thumbnail_url' => '/media/inline/body.png']);

        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');

        $response->assertStatus(200);
        $this->assertSame('/media/inline/body.png', $response->json('data.0.thumbnail_url'));
    }

    /**
     * 비밀글은 제목은 보이고 썸네일은 null 이다.
     *
     * 열람 권한 판정은 글 하나하나의 비밀번호·스레드 경로까지 보는 요청 단위 판정이라 공용 목록에서는
     * 재지 않는다 — 제목 공개 정책(2026-02-04)은 그대로 두고 값만 가린다.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects recent_thumbnail_null_for_secret_post
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function secret_post_shows_its_title_but_no_thumbnail(): void
    {
        $postId = $this->insertPost('비밀글 제목', ['is_secret' => true, 'content_thumbnail_url' => '/media/inline/secret.png']);
        $this->insertImageAttachment($postId, 'hashSEC001');

        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $response->assertStatus(200);

        $this->assertSame('비밀글 제목', $response->json('data.0.title'));
        $this->assertNull($response->json('data.0.thumbnail_url'), '비밀글 썸네일 주소가 응답에 실렸다.');
        $this->assertStringNotContainsString('hashSEC001', (string) json_encode($response->json('data'), JSON_UNESCAPED_UNICODE), '비밀글 첨부 해시가 응답에 실렸다.');
    }

    /**
     * 블라인드 글은 제목도 썸네일도 최근글 목록에 실리지 않는지 확인합니다.
     *
     * 계획 8절은 「비밀글·블라인드 글은 `thumbnail_url=null`」을 요구한다. 비밀글은 제목을 보이고
     * 값만 가리는 정책(2026-02-04)이지만 블라인드 글은 성질이 다르다 — 목록 쿼리가 `published`
     * 로 좁히므로 **행 자체가 실리지 않는다.** 그 사실을 재는 시험이 없으면 누군가 목록 조건을
     * 넓혔을 때 블라인드 글의 제목과 첨부 해시가 공개 응답으로 함께 나간다.
     *
     * @scenario aspect=thumbnail_gate
     *
     * @effects recent_excludes_blinded_post
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function blinded_post_is_absent_from_the_recent_list(): void
    {
        $postId = $this->insertPost('블라인드 글 제목', [
            'status' => PostStatus::Blinded->value,
            'content_thumbnail_url' => '/media/inline/blinded.png',
        ]);
        $this->insertImageAttachment($postId, 'hashBLIND01');

        $this->insertPost('정상 글 제목');

        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $response->assertStatus(200);

        $payload = (string) json_encode($response->json('data'), JSON_UNESCAPED_UNICODE);

        $this->assertNotEmpty($response->json('data'), '정상 글조차 실리지 않았다 — 이 시험이 블라인드 제외를 잴 수 없다.');
        $this->assertStringNotContainsString('블라인드 글 제목', $payload, '블라인드 글 제목이 최근글 응답에 실렸다.');
        $this->assertStringNotContainsString('hashBLIND01', $payload, '블라인드 글 첨부 해시가 최근글 응답에 실렸다.');
        $this->assertStringNotContainsString('blinded.png', $payload, '블라인드 글 본문 이미지 주소가 최근글 응답에 실렸다.');
    }

    /**
     * SVG 첨부는 대표 이미지로 쓰지 않는다.
     *
     * @scenario aspect=thumbnail_source
     *
     * @effects recent_thumbnail_excludes_svg
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function svg_attachment_is_not_used_as_the_thumbnail(): void
    {
        $postId = $this->insertPost('SVG 첨부 글');
        $this->insertImageAttachment($postId, 'hashSVG001', 'image/svg+xml');

        $response = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');

        $response->assertStatus(200);
        $this->assertNull($response->json('data.0.thumbnail_url'));
    }

    /**
     * 서명 URL 이 캐시에 들어가지 않는다 — 두 번째 조회의 주소가 새로 만들어진다.
     *
     * @scenario aspect=cache_axis
     *
     * @effects recent_thumbnail_not_stored_in_cache
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function thumbnail_url_is_assembled_after_the_cache(): void
    {
        $postId = $this->insertPost('캐시 확인 글');
        $this->insertImageAttachment($postId, 'hashCAC001');

        $first = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $first->assertStatus(200);

        // 두 번째 요청은 캐시 적중(게시글 쿼리 0)인데도 썸네일 주소가 그대로 조립돼야 한다
        DB::enableQueryLog();
        $second = $this->getJson('/api/modules/sirsoft-board/boards/posts/recent?limit=5');
        $postQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'board_posts'))->count();
        DB::disableQueryLog();

        $second->assertStatus(200);
        $this->assertSame(0, $postQueries, '두 번째 요청이 캐시를 쓰지 않았다 — 캐시 축 확인이 성립하지 않는다.');
        $this->assertSame($first->json('data.0.thumbnail_url'), $second->json('data.0.thumbnail_url'));
        $this->assertStringContainsString('/attachment/hashCAC001/preview', (string) $second->json('data.0.thumbnail_url'));
    }

    // ========== 헬퍼 ==========

    /**
     * 글 한 건을 직접 넣습니다.
     *
     * @param  string  $title  제목
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return int 만든 글 ID
     */
    private function insertPost(string $title, array $attributes = []): int
    {
        return (int) DB::table('board_posts')->insertGetId(array_merge([
            'board_id' => $this->board->id,
            'title' => $title,
            'content' => '내용',
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'is_secret' => false,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * 이미지 첨부 한 건을 직접 넣습니다.
     *
     * @param  int  $postId  글 ID
     * @param  string  $hash  첨부 해시
     * @param  string  $mimeType  MIME 타입
     * @return void 반환값 없음
     */
    private function insertImageAttachment(int $postId, string $hash, string $mimeType = 'image/png'): void
    {
        DB::table('board_attachments')->insert([
            'board_id' => $this->board->id,
            'post_id' => $postId,
            'hash' => $hash,
            'original_filename' => 'image.png',
            'stored_filename' => $hash.'.png',
            'disk' => 'local',
            'path' => 'boards/'.$this->board->id.'/'.$hash.'.png',
            'mime_type' => $mimeType,
            'size' => 1024,
            'collection' => 'default',
            'order' => 0,
            'trigger_type' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
