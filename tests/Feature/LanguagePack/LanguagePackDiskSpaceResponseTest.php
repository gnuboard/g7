<?php

namespace Tests\Feature\LanguagePack;

use App\Enums\LanguagePackScope;
use App\Enums\LanguagePackStatus;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Models\LanguagePack;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\LanguagePackService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 언어팩 설치·업데이트의 공간 부족 응답 — 운영 모드에서도 모듈·코어와 같은 공간 문장(필요·여유·정리 확인 명령)을 싣는다.
 *
 * 계획 P6 「같은 검사, 같은 문구」. 종전에는 일반 catch 로 가 「언어팩 설치에 실패했습니다.」만 남았다(7.2.3 계획 대조 2회차).
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class LanguagePackDiskSpaceResponseTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 설치·업데이트 권한을 가진 관리자.
     */
    private User $manager;

    /**
     * 권한 시드와 관리자를 준비하고 운영 모드(debug 끔)로 둔다 — 사유가 debug 에서만 보이는 결함을 재기 위해.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->seed(RolePermissionSeeder::class);

        $this->manager = User::factory()->create();
        $role = Role::query()->create([
            'identifier' => 'lp_disk_space_'.uniqid(),
            'name' => ['ko' => '테스트', 'en' => 'Test'],
            'description' => ['ko' => '', 'en' => ''],
            'is_active' => true,
        ]);
        $role->permissions()->attach(Permission::query()->whereIn('identifier', [
            'core.language_packs.read', 'core.language_packs.install', 'core.language_packs.update',
        ])->pluck('id')->all());
        $this->manager->roles()->attach($role->id);
    }

    /**
     * 시험용 공간 부족 예외 — 필요 2GB, 여유 10MB.
     *
     * @return InsufficientDiskSpaceException 예외
     */
    private function shortage(): InsufficientDiskSpaceException
    {
        return new InsufficientDiskSpaceException(2 * 1024 ** 3, 10 * 1024 ** 2, base_path('lang-packs'));
    }

    /**
     * GitHub 설치가 공간 부족이면 422 와 공간 문장(필요·여유·prune 명령)을 운영 모드에서도 싣는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_install_shortage_keeps_space_message_without_debug(): void
    {
        $exception = $this->shortage();
        $this->mock(LanguagePackService::class, function ($mock) use ($exception): void {
            $mock->shouldReceive('installFromGithub')->once()->andThrow($exception);
        });
        Sanctum::actingAs($this->manager);

        $response = $this->postJson('/api/admin/language-packs/install-from-github', [
            'github_url' => 'https://github.com/example/lang-pack',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', __(InsufficientDiskSpaceException::MESSAGE_KEY, $exception->messageParams()))
            ->assertJsonPath('errors.disk.required_bytes', 2 * 1024 ** 3)
            ->assertJsonPath('errors.disk.free_bytes', 10 * 1024 ** 2);
        $this->assertStringContainsString('storage:prune-leftovers --dry-run --days=0', (string) $response->json('message'));
        $this->assertNotSame(__('language_packs.install_failed'), $response->json('message'));
    }

    /**
     * 업데이트가 공간 부족이면 같은 공간 문장에 「바뀐 것 없음」과 재시도 명령을 함께 싣는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_update_shortage_keeps_space_message_and_retry_command(): void
    {
        $pack = LanguagePack::query()->create([
            'identifier' => 'sirsoft-core-ja',
            'vendor' => 'sirsoft',
            'scope' => LanguagePackScope::Core->value,
            'target_identifier' => null,
            'locale' => 'ja',
            'locale_name' => 'Japanese',
            'locale_native_name' => '日本語',
            'text_direction' => 'ltr',
            'version' => '1.0.0',
            'status' => LanguagePackStatus::Active->value,
            'is_protected' => false,
            'manifest' => [],
            'source_type' => 'zip',
        ]);
        $exception = $this->shortage();
        $this->mock(LanguagePackService::class, function ($mock) use ($pack, $exception): void {
            $mock->shouldReceive('find')->andReturn($pack);
            $mock->shouldReceive('performUpdate')->once()->andThrow($exception);
            $mock->shouldReceive('lastUpdateOutcome')->andReturn('unchanged');
        });
        Sanctum::actingAs($this->manager);

        $response = $this->postJson('/api/admin/language-packs/'.$pack->id.'/update');

        $response->assertStatus(422)
            ->assertJsonPath('message', __(InsufficientDiskSpaceException::MESSAGE_KEY, $exception->messageParams()))
            ->assertJsonPath('data.outcome', 'unchanged')
            ->assertJsonPath('data.no_update', false);
        $this->assertStringContainsString('language-pack:update sirsoft-core-ja', (string) $response->json('data.retry_command'));
    }

    /**
     * 번들 설치가 공간 부족이면 ZIP·GitHub 설치와 같은 422 공간 문장 — 일반 500 「설치 실패」가 아니다(7.2.3 계획 대조 4회차).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_bundled_install_shortage_keeps_space_message_without_debug(): void
    {
        $exception = $this->shortage();
        $this->mock(LanguagePackService::class, function ($mock) use ($exception): void {
            $mock->shouldReceive('installFromBundled')->once()->andThrow($exception);
        });
        Sanctum::actingAs($this->manager);

        $response = $this->postJson('/api/admin/language-packs/install-from-bundled', [
            'identifier' => 'sirsoft-core-ja',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', __(InsufficientDiskSpaceException::MESSAGE_KEY, $exception->messageParams()))
            ->assertJsonPath('errors.disk.required_bytes', 2 * 1024 ** 3);
        $this->assertNotSame(__('language_packs.install_failed'), $response->json('message'));
    }

    /**
     * ZIP 미리보기가 공간 부족이면 같은 공간 문장 — 「미리보기에 실패했습니다」만 남지 않는다(7.2.3 계획 대조 4회차).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_manifest_preview_shortage_keeps_space_message_without_debug(): void
    {
        $exception = $this->shortage();
        $this->mock(LanguagePackService::class, function ($mock) use ($exception): void {
            $mock->shouldReceive('previewManifest')->once()->andThrow($exception);
        });
        Sanctum::actingAs($this->manager);

        $response = $this->postJson('/api/admin/language-packs/manifest-preview', [
            'file' => UploadedFile::fake()->create('pack.zip', 4, 'application/zip'),
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', __(InsufficientDiskSpaceException::MESSAGE_KEY, $exception->messageParams()))
            ->assertJsonPath('errors.disk.free_bytes', 10 * 1024 ** 2);
        $this->assertNotSame(__('language_packs.preview_failed'), $response->json('message'));
    }

    /**
     * 사전 검사를 지나 활성 폴더로 옮기는 복사에서 공간이 차면 공간 부족 예외로 올린다 — 「다른 프로그램이 파일을 열고
     * 있을 수 있다」(`install_directory_replace_failed`)로 감싸지 않는다(계획 §I F26, 7.2.3 계획 대조 4회차).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_placement_copy_out_of_space_is_reported_as_space(): void
    {
        $root = storage_path('framework/testing/lp-place-'.uniqid());
        $source = $root.'/src';
        $target = $root.'/lang-packs/zz-disk-place-test';
        File::ensureDirectoryExists($source);
        File::put($source.'/language-pack.json', '{}');

        // 복사 쓰기만 가득 찬 장치처럼 실패시킨다 — 그 밖의 파일 연산은 실제로 돈다
        File::partialMock()->shouldReceive('copy')->andReturnUsing(static function (): bool {
            trigger_error('copy(): Write of 2 bytes failed with errno=28 No space left on device', E_USER_WARNING);

            return false;
        });

        try {
            (new ReflectionMethod(LanguagePackService::class, 'placeInstallDirectory'))
                ->invoke(app(LanguagePackService::class), $source, $target, ['identifier' => 'zz-disk-place-test', 'version' => '1.0.0']);
            $this->fail('공간이 찬 배치 복사가 성공으로 끝났다');
        } catch (InsufficientDiskSpaceException $e) {
            $this->assertStringContainsString('storage:prune-leftovers', $e->getMessage());
        } finally {
            \Mockery::close();
            File::clearResolvedInstance('files');
            File::swap(new Filesystem);
            File::deleteDirectory($root);
        }
    }
}
