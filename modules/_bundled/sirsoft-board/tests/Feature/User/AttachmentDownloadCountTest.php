<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 첨부 다운로드 횟수 테스트
 *
 * 검증 목적:
 * - 사용자 화면 내려받기만 센다: 200·304(재검증) 셈, 403·404 안 셈(S10)
 * - 같은 사람의 반복은 중복 창(1분으로 줄임) 안에 한 번, 창이 지나면 다시 센다
 * - 관리자 화면 내려받기(S9)·본문 이미지 미리보기는 세지 않는다
 * - 봇은 세지 않는다(S8)
 * - 응답(S13): 사용자 응답은 표시가 꺼진 게시판이면 download_count=null, 켜지면 숫자 / 관리자 응답은 늘 숫자
 * - 증가가 첨부 행의 updated_at 을 바꾸지 않는다(다운로드 캐시 검증자 Last-Modified 가 흔들리지 않는다)
 */
class AttachmentDownloadCountTest extends BoardTestCase
{
    /** 브라우저 UA */
    private const BROWSER_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'attachment-download-count';
    }

    /**
     * 첨부를 켜고 텍스트·이미지를 허용한 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '다운로드 수 게시판', 'en' => 'Download Count Board'],
            'is_active' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => [],
            'use_file_upload' => true,
            'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'zip', 'txt'],
            'show_download_count' => true,
        ];
    }

    /**
     * 공개 디스크를 가짜로 바꾸고 비회원에게 읽기·쓰기·첨부 권한을 주며 중복 창을 1분으로 줄입니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->setGuestPermissions(['posts.read', 'posts.write', 'attachments.upload', 'attachments.download']);
        config(['g7_settings.modules.sirsoft-board.spam_security.link_download_dedupe_minutes' => 1]);
    }

    /**
     * 200 내려받기를 세고, 창 안 반복은 세지 않으며, 창이 지나면 다시 센다.
     *
     * @scenario case=user_download_is_counted_once_per_window
     *
     * @effects download_count_incremented, duplicate_download_in_window_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_user_download_is_counted_once_per_window(): void
    {
        $row = $this->uploadAttachment();

        $this->download($row->hash)->assertStatus(200);
        $this->download($row->hash)->assertStatus(200);
        $this->assertSame(1, $this->downloads($row->id));

        $this->travel(61)->seconds();
        $this->download($row->hash)->assertStatus(200);
        $this->assertSame(2, $this->downloads($row->id));
    }

    /**
     * 브라우저 캐시 재검증(304)도 사용자가 파일을 받은 것이므로 센다.
     *
     * @scenario case=not_modified_revalidation_is_counted
     *
     * @effects download_count_incremented
     *
     * @return void 반환값 없음
     */
    public function test_not_modified_revalidation_is_counted(): void
    {
        $row = $this->uploadAttachment();

        $full = $this->download($row->hash)->assertStatus(200);
        $this->travel(61)->seconds();

        $this->download($row->hash, '127.0.0.1', ['If-None-Match' => (string) $full->headers->get('ETag')])->assertStatus(304);

        $this->assertSame(2, $this->downloads($row->id));
    }

    /**
     * 증가는 첨부 행의 updated_at 을 바꾸지 않는다 — 다음 재검증의 Last-Modified 가 그대로다.
     *
     * @scenario case=download_increment_keeps_updated_at
     *
     * @effects download_increment_keeps_updated_at
     *
     * @return void 반환값 없음
     */
    public function test_download_increment_keeps_updated_at(): void
    {
        $row = $this->uploadAttachment();
        $before = (string) DB::table('board_attachments')->where('id', $row->id)->value('updated_at');

        $this->travel(5)->minutes();
        $this->download($row->hash)->assertStatus(200);

        $this->assertSame(1, $this->downloads($row->id));
        $this->assertSame($before, (string) DB::table('board_attachments')->where('id', $row->id)->value('updated_at'));
    }

    /**
     * 게이트에 막힌 내려받기(잠긴 비밀글 403)는 세지 않는다.
     *
     * @scenario case=forbidden_download_is_not_counted
     *
     * @effects rejected_download_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_forbidden_download_is_not_counted(): void
    {
        $row = $this->uploadAttachment(['is_secret' => true]);

        $this->download($row->hash)->assertStatus(403);

        $this->assertSame(0, $this->downloads($row->id));
    }

    /**
     * 파일이 없는 첨부(404)는 세지 않는다.
     *
     * @scenario case=missing_file_download_is_not_counted
     *
     * @effects rejected_download_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_missing_file_download_is_not_counted(): void
    {
        $row = $this->uploadAttachment();
        // 저장소에 없는 파일을 가리키게 한다 — 서빙 정보가 비어 404 로 끝난다
        DB::table('board_attachments')->where('id', $row->id)->update(['path' => 'missing/'.$row->hash.'.txt']);

        $this->download($row->hash)->assertStatus(404);

        $this->assertSame(0, $this->downloads($row->id));
    }

    /**
     * 검색 봇의 내려받기는 세지 않는다.
     *
     * @scenario case=bot_download_is_not_counted
     *
     * @effects excluded_download_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_bot_download_is_not_counted(): void
    {
        // 봇 판별은 사이트 설정이다 — 설치본이 꺼 두어도 이 시험은 켠 상태를 잰다
        config(['g7_settings.core.seo.bot_detection_enabled' => true]);

        $row = $this->uploadAttachment();

        $this->download($row->hash, '66.249.66.1', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])
            ->assertStatus(200);

        $this->assertSame(0, $this->downloads($row->id));
    }

    /**
     * 관리자 화면 내려받기는 세지 않는다(S9). 같은 관리자가 사용자 화면에서 받으면 센다.
     *
     * @scenario case=admin_download_is_not_counted
     *
     * @effects admin_download_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_admin_download_is_not_counted(): void
    {
        $row = $this->uploadAttachment();
        $admin = $this->boardAdminWith(['admin.attachments.download', 'admin.posts.read']);
        // 사용자 화면 경로는 회원 역할 권한으로 통과한다
        $admin->roles()->attach(Role::where('identifier', 'user')->value('id'));
        $this->grantUserRolePermissions(['posts.read', 'attachments.download']);

        $this->actingAs($admin)
            ->get("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/attachments/download/{$row->hash}")
            ->assertStatus(200);
        $this->assertSame(0, $this->downloads($row->id));

        $this->actingAs($admin)->download($row->hash)->assertStatus(200);
        $this->assertSame(1, $this->downloads($row->id));
    }

    /**
     * 본문 이미지 미리보기·썸네일은 세지 않는다(S9).
     *
     * @scenario case=preview_is_not_counted
     *
     * @effects preview_not_counted
     *
     * @return void 반환값 없음
     */
    public function test_preview_is_not_counted(): void
    {
        $row = $this->uploadAttachment([], UploadedFile::fake()->image('photo.png', 40, 40));

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get("/api/modules/sirsoft-board/boards/{$this->board->slug}/attachment/{$row->hash}/preview", ['User-Agent' => self::BROWSER_UA])
            ->assertStatus(200);

        $this->assertSame(0, $this->downloads($row->id));
    }

    /**
     * 사용자 응답의 download_count 는 표시가 켜진 게시판이면 숫자, 꺼지면 null. 관리자 응답은 늘 숫자.
     *
     * @scenario case=response_download_count_follows_board_setting
     *
     * @effects user_response_download_count_follows_board_setting, admin_response_download_count_always_number
     *
     * @return void 반환값 없음
     */
    public function test_response_download_count_follows_board_setting(): void
    {
        $row = $this->uploadAttachment();
        DB::table('board_attachments')->where('id', $row->id)->update(['download_count' => 7]);

        $this->getJson($this->postUrl((int) $row->post_id))
            ->assertOk()
            ->assertJsonPath('data.attachments.0.download_count', 7);

        $this->updateBoardSettings(['show_download_count' => false]);

        $this->getJson($this->postUrl((int) $row->post_id))
            ->assertOk()
            ->assertJsonPath('data.attachments.0.download_count', null);

        $admin = $this->boardAdminWith(['admin.posts.read']);
        $this->actingAs($admin)
            ->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts/{$row->post_id}")
            ->assertOk()
            ->assertJsonPath('data.attachments.0.download_count', 7);
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 비회원 글에 첨부를 올리고 그 행을 돌려줍니다.
     *
     * @param  array<string, mixed>  $postAttributes  글 속성
     * @param  UploadedFile|null  $file  올릴 파일 (없으면 텍스트 파일)
     * @return object 첨부 행
     */
    private function uploadAttachment(array $postAttributes = [], ?UploadedFile $file = null): object
    {
        [$postId, $uploadHeaders] = $this->createGuestPostWithUploadToken(['title' => '다운로드 수 글'] + $postAttributes);

        $this->postJson(
            "/api/modules/sirsoft-board/boards/{$this->board->slug}/attachments",
            ['file' => $file ?? UploadedFile::fake()->createWithContent('notes.txt', str_repeat('download count fixture ', 16)), 'post_id' => $postId],
            $uploadHeaders
        )->assertStatus(201);

        return DB::table('board_attachments')->where('post_id', $postId)->orderByDesc('id')->first();
    }

    /**
     * 사용자 다운로드 API 를 부릅니다.
     *
     * @param  string  $hash  첨부 해시
     * @param  string  $ip  요청 IP
     * @param  array<string, string>  $headers  추가 헤더 (User-Agent 를 넘기면 기본 브라우저 UA 를 대신한다)
     * @return TestResponse 응답
     */
    private function download(string $hash, string $ip = '127.0.0.1', array $headers = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->get("/api/modules/sirsoft-board/boards/{$this->board->slug}/attachment/{$hash}", $headers + ['User-Agent' => self::BROWSER_UA]);
    }

    /**
     * 사용자 글 상세 URL 을 만듭니다.
     *
     * @param  int  $postId  글 ID
     * @return string API 주소
     */
    private function postUrl(int $postId): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts/{$postId}";
    }

    /**
     * DB 의 다운로드 횟수를 읽습니다.
     *
     * @param  int  $id  첨부 ID
     * @return int 다운로드 횟수
     */
    private function downloads(int $id): int
    {
        return (int) DB::table('board_attachments')->where('id', $id)->value('download_count');
    }

    /**
     * 이 게시판의 관리자 권한을 가진 관리자를 만듭니다.
     *
     * @param  array<int, string>  $actions  게시판 권한 키 목록
     * @return User 관리자
     */
    private function boardAdminWith(array $actions): User
    {
        $role = Role::create([
            'identifier' => 'download_count_admin_'.uniqid(),
            'name' => ['ko' => '다운로드 관리자', 'en' => 'Download Admin'],
            'is_active' => true,
        ]);

        foreach ($actions as $action) {
            $identifier = "sirsoft-board.{$this->board->slug}.{$action}";
            $permission = Permission::firstOrCreate(
                ['identifier' => $identifier],
                ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin']
            );
            $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        }

        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();

        return $user->fresh();
    }
}
