<?php

namespace Plugins\Sirsoft\Ckeditor5\Tests\Unit\Services;

use App\Contracts\Extension\HookListenerInterface;
use App\Contracts\Extension\PluginInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Contracts\Repositories\ModuleRepositoryInterface;
use App\Contracts\Repositories\PluginRepositoryInterface;
use App\Enums\ExtensionStatus;
use App\Extension\HookManager;
use App\Models\Plugin as PluginRecord;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Plugins\Sirsoft\Ckeditor5\Models\Ckeditor5ImageUpload;
use Plugins\Sirsoft\Ckeditor5\Repositories\Contracts\ImageReferenceSourceRepositoryInterface;
use Plugins\Sirsoft\Ckeditor5\Services\ImageReferenceScanService;
use Plugins\Sirsoft\Ckeditor5\Tests\PluginTestCase;

/**
 * 업로드 이미지 참조 판정 테스트
 *
 * 본문에 박히는 URL 이 두 형태(해시 API 폴백형 / 디스크 직접 URL)라 판정 토큰도 둘입니다.
 * 한 형태만 검사하면 다른 형태로 저장된 이미지를 "미참조" 로 오판해 삭제하게 되므로,
 * 두 변종 모두를 회귀로 고정합니다.
 */
class ImageReferenceScanServiceTest extends PluginTestCase
{
    private ImageReferenceScanService $service;

    /**
     * 참조 판정 서비스를 컨테이너에서 꺼내 둡니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ImageReferenceScanService::class);
    }

    /**
     * 업로드 기록을 생성합니다.
     *
     * @param  string  $hash  이미지 해시
     * @param  string  $filename  저장 파일명
     * @return Ckeditor5ImageUpload 생성된 기록
     */
    private function makeUpload(string $hash = 'abcdef012345', string $filename = 'aaaaaaaa-bbbb.png'): Ckeditor5ImageUpload
    {
        return Ckeditor5ImageUpload::create([
            'hash' => $hash,
            'original_name' => 'sample.png',
            'file_path' => "images/2026/08/14/{$filename}",
            'storage_disk' => 'plugins',
            'file_size' => 100,
            'mime_type' => 'image/png',
        ]);
    }

    /**
     * 코어 소유 참조 소스(알림 템플릿 본문)에 임의 내용을 담은 행을 만듭니다.
     *
     * @param  string  $content  본문
     * @return void 반환값 없음
     */
    private function seedCoreSourceContent(string $content): void
    {
        // 코어 참조 소스(알림 템플릿 본문). 옛 mail_templates 는 7.1.0 신규 설치에 없다.
        $definitionId = DB::table('notification_definitions')->insertGetId([
            'type' => 'reference-scan-test-'.uniqid(),
            'hook_prefix' => 'core.test',
            'extension_type' => 'core',
            'extension_identifier' => 'core',
            'name' => json_encode(['ko' => '참조 스캔 테스트']),
            'variables' => '[]',
            'channels' => '["mail"]',
            'hooks' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('notification_templates')->insert([
            'definition_id' => $definitionId,
            'channel' => 'mail',
            'subject' => json_encode(['ko' => '참조 스캔 테스트']),
            'body' => json_encode(['ko' => $content]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 확장이 훅으로 등록하지 않으면 참조 소스는 코어 테이블(template_layouts·notification_templates)뿐이고 board_posts 는 없다.
     *
     * @effects reference_sources_default_core_only
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function default_sources_are_core_only_when_no_extension_registers(): void
    {
        $tables = array_column($this->service->getReferenceSources(), 'table');

        $this->assertContains('template_layouts', $tables);
        $this->assertContains('notification_templates', $tables);
        $this->assertNotContains('board_posts', $tables, '훅 미등록 상태에서는 모듈 소스가 포함되지 않아야 한다.');
    }

    /**
     * 확장이 참조 소스 filter 훅으로 pages 테이블을 덧붙이면 소스 목록에 포함된다.
     *
     * @effects reference_sources_hook_append
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function extensions_can_append_sources_through_the_filter_hook(): void
    {
        HookManager::addFilter(
            ImageReferenceScanService::FILTER_REFERENCE_SOURCES,
            fn (array $sources) => [...$sources, ['table' => 'pages', 'columns' => ['content']]],
        );

        $tables = array_column(app(ImageReferenceScanService::class)->getReferenceSources(), 'table');

        $this->assertContains('pages', $tables);
    }

    /**
     * 본문에 해시 API 폴백 URL 이 있으면 그 업로드는 참조로 판정된다.
     *
     * @effects reference_match_hash_api_url
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function hash_form_url_in_content_counts_as_referenced(): void
    {
        $upload = $this->makeUpload(hash: 'a1b2c3d4e5f6');
        $this->seedCoreSourceContent('<img src="/api/plugins/sirsoft-ckeditor5/images/a1b2c3d4e5f6">');

        $this->assertTrue($this->service->isReferenced($upload));
    }

    /**
     * 해시가 없는 디스크 직접 URL 도 저장 파일명으로 매칭돼 참조로 판정된다.
     *
     * @effects reference_match_direct_url
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function direct_disk_url_in_content_counts_as_referenced(): void
    {
        $upload = $this->makeUpload(hash: 'ffffffffffff', filename: '9f8e7d6c-1234.webp');
        $this->seedCoreSourceContent('<img src="https://cdn.test/assets/ckeditor5/images/2026/08/14/9f8e7d6c-1234.webp">');

        $this->assertTrue(
            $this->service->isReferenced($upload),
            '직접 URL 은 해시를 포함하지 않으므로 저장 파일명으로 매칭되어야 한다.'
        );
    }

    /**
     * 이미지를 담지 않은 본문만 있으면 업로드는 미참조로 판정된다.
     *
     * @effects reference_unreferenced
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function content_without_the_image_leaves_it_unreferenced(): void
    {
        $upload = $this->makeUpload(hash: '0123456789ab', filename: 'unused-file.png');
        $this->seedCoreSourceContent('<p>이미지가 없는 본문</p>');

        $this->assertFalse($this->service->isReferenced($upload));
    }

    /**
     * LIKE 와일드카드가 들어간 파일명이 임의 문자로 해석되면 무관한 본문이 매칭된다.
     *
     * @effects reference_like_escape
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function like_wildcards_in_the_filename_do_not_match_arbitrary_content(): void
    {
        $upload = $this->makeUpload(hash: 'cafebabe1234', filename: 'a%b_c.png');
        $this->seedCoreSourceContent('<img src="/files/aXXXbYc.png">');

        $this->assertFalse(
            $this->service->isReferenced($upload),
            '% 와 _ 는 이스케이프되어 리터럴로 비교되어야 한다.'
        );
    }

    /**
     * 불량 선언은 건너뛰되 **반드시 흔적을 남긴다**.
     *
     * 조용히 건너뛰면 확장이 등록한 소스가 오타 하나로 빠져도 아무도 모른 채 그 확장의
     * 콘텐츠에 박힌 이미지가 "미참조" 로 분류된다 — 삭제 방향의 오판이라 경고가 유일한
     * 발견 통로다. skip 동작과 경고를 함께 고정한다.
     *
     * @effects reference_invalid_source_skipped, reference_invalid_source_warns
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function invalid_source_declarations_are_skipped_without_breaking_the_scan(): void
    {
        Log::spy();

        HookManager::addFilter(
            ImageReferenceScanService::FILTER_REFERENCE_SOURCES,
            fn (array $sources) => [
                ...$sources,
                ['table' => 'no_such_table_here', 'columns' => ['content']],
                ['table' => 'template_layouts', 'columns' => ['no_such_column']],
                ['columns' => ['content']],
            ],
        );

        $service = app(ImageReferenceScanService::class);
        $tables = array_column($service->getReferenceSources(), 'table');

        $this->assertNotContains('no_such_table_here', $tables);
        $this->assertContains('template_layouts', $tables);

        // 형식 자체가 깨진 선언(table 키 없음) 1건
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message) => is_string($message) && str_contains($message, '형식이 올바르지 않아'))
            ->once();

        // 실재하지 않는 테이블 1건 + 실재하지 않는 컬럼 1건
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message) => is_string($message) && str_contains($message, '존재하는 테이블/컬럼이 없어'))
            ->twice();

        // 불량 선언이 섞여도 판정 자체는 정상 동작해야 한다.
        $upload = $this->makeUpload(hash: 'deadbeef0000', filename: 'skip-test.png');
        $this->seedCoreSourceContent('<img src="/api/plugins/sirsoft-ckeditor5/images/deadbeef0000">');

        $this->assertTrue($service->isReferenced($upload));
    }

    /**
     * 일괄 판정(mapReferenced)은 업로드 id 마다 참조 여부를 따로 돌려준다 — 참조 1건 true, 미참조 1건 false.
     *
     * @effects reference_map_batch
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function map_referenced_reports_each_upload_separately(): void
    {
        $referenced = $this->makeUpload(hash: '111111111111', filename: 'used.png');
        $unreferenced = $this->makeUpload(hash: '222222222222', filename: 'unused.png');

        $this->seedCoreSourceContent('<img src="/api/plugins/sirsoft-ckeditor5/images/111111111111">');

        $map = $this->service->mapReferenced(collect([$referenced, $unreferenced]));

        $this->assertTrue($map[$referenced->id]);
        $this->assertFalse($map[$unreferenced->id]);
    }

    /**
     * 참조 소스를 등록하는 플러그인이 꺼져 있으면 판정이 불완전하다고 본다. 등록하지 않는 플러그인이 꺼진 것은 상관없다.
     *
     * @effects reference_sources_inactive_plugin_detected
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function an_inactive_plugin_that_registers_sources_marks_the_scan_incomplete(): void
    {
        $listener = new class implements HookListenerInterface
        {
            /**
             * 참조 소스 필터 훅을 구독한다고 알린다.
             *
             * @return array<string, mixed> 구독 훅
             */
            public static function getSubscribedHooks(): array
            {
                return [ImageReferenceScanService::FILTER_REFERENCE_SOURCES => ['method' => 'handle', 'type' => 'filter']];
            }

            /**
             * 훅을 받는 자리만 채운다(판정은 구독 목록만 본다).
             *
             * @param  mixed  ...$args  훅 인수
             * @return void 반환값 없음
             */
            public function handle(...$args): void {}
        };
        $scan = function (string $status, array $listeners): bool {
            $modules = Mockery::mock(ModuleRepositoryInterface::class);
            $modules->shouldReceive('getAll')->andReturn(new Collection);
            $plugins = Mockery::mock(PluginRepositoryInterface::class);
            $plugins->shouldReceive('getAll')->andReturn(new Collection([(new PluginRecord)->forceFill(['identifier' => 'rel-sample', 'status' => $status])]));
            $instance = Mockery::mock(PluginInterface::class);
            $instance->shouldReceive('getHookListeners')->andReturn($listeners);
            $manager = Mockery::mock(PluginManagerInterface::class);
            $manager->shouldReceive('getPlugin')->with('rel-sample')->andReturn($instance);

            return (new ImageReferenceScanService(app(ImageReferenceSourceRepositoryInterface::class), $modules, $plugins, $manager))->hasPotentiallyMissingSources();
        };

        $this->assertTrue($scan(ExtensionStatus::Inactive->value, [$listener::class]));
        $this->assertFalse($scan(ExtensionStatus::Inactive->value, []));
        $this->assertFalse($scan(ExtensionStatus::Active->value, [$listener::class]));
        $this->assertFalse($scan(ExtensionStatus::Uninstalled->value, [$listener::class]));
    }
}
