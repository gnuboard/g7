<?php

namespace Tests\Concerns;

use App\CoreUpdate\CoreUpdateRunState;
use App\Enums\ExtensionOwnerType;
use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * 코어 7.3.0 릴리스를 GitHub 응답으로 흉내 내는 시험 도구 — 코어 업데이트 서명·착수 판정 시험이 함께 쓴다.
 *
 * `PackageSignatureFixtures` 와 함께 쓴다(ZIP 경로·서명).
 */
trait FakesCoreRelease
{
    /**
     * 가짜 릴리스 응답·자산 바이트 (Http::fake 콜백이 읽는다)
     *
     * @var array<string, mixed>
     */
    private array $fakeRelease = [];

    /**
     * 가짜 ZIP 자산 바이트
     *
     * @var string
     */
    private string $fakeZipBytes = '';

    /**
     * 가짜 서명 자산 바이트
     *
     * @var string
     */
    private string $fakeSigBytes = '';

    /**
     * 가짜 응답을 이미 등록했는지
     *
     * @var bool
     */
    private bool $fakeRegistered = false;

    /**
     * 코어 7.3.0 릴리스를 가짜로 등록합니다 (`$key` 가 null 이면 서명 자산 없음).
     *
     * @param  array<string, mixed>|null  $key  서명 키
     * @return void 반환값 없음
     */
    protected function fakeCoreRelease(?array $key): void
    {
        $files = [
            'composer.json' => '{"name":"gnuboard/g7"}',
            'app/Placeholder.php' => "<?php\n",
            'config/app.php' => "<?php\nreturn ['version' => env('APP_VERSION', '7.3.0')];\n",
        ];
        $zip = $this->makeCoreZip('g7-7.3.0.zip', $files);
        $zipball = File::get($this->makeCoreZip('core-zipball.zip', $files));
        $assets = [];
        $sig = null;
        if ($key !== null) {
            $sig = $this->signPackage($zip, $key, 'core', 'g7', '7.3.0');
            $assets = [
                ['name' => 'g7-7.3.0.zip', 'size' => filesize($zip), 'url' => 'https://api.github.com/repos/sirsoft-test/g7/releases/assets/1'],
                ['name' => 'g7-7.3.0.zip.sig.json', 'size' => filesize($sig), 'url' => 'https://api.github.com/repos/sirsoft-test/g7/releases/assets/2'],
            ];
        }

        // Http::fake 는 먼저 등록한 응답이 이기므로 한 번만 등록하고, 응답 내용은 속성으로 바꾼다
        $this->fakeRelease = ['tag_name' => 'v7.3.0', 'zipball_url' => 'https://api.github.com/repos/sirsoft-test/g7/zipball/v7.3.0', 'assets' => $assets];
        $this->fakeZipBytes = File::get($zip);
        $this->fakeSigBytes = $sig !== null ? File::get($sig) : '';

        if ($this->fakeRegistered) {
            return;
        }
        $this->fakeRegistered = true;

        Http::fake(function (Request $request) {
            $url = $request->url();

            return match (true) {
                str_ends_with($url, '/repos/sirsoft-test/g7/releases/latest'),
                str_ends_with($url, '/repos/sirsoft-test/g7/releases/tags/v7.3.0') => Http::response($this->fakeRelease, 200),
                str_ends_with($url, '/repos/sirsoft-test/g7/git/refs/tags/v7.3.0') => Http::response(['ref' => 'refs/tags/v7.3.0'], 200),
                str_ends_with($url, '/releases/assets/1') => Http::response($this->fakeZipBytes, 200),
                str_ends_with($url, '/releases/assets/2') => Http::response($this->fakeSigBytes, 200),
                str_ends_with($url, '/zipball/v7.3.0') => Http::response($this->fakeZipBytes, 200),
                str_contains($url, 'raw.githubusercontent.com') => Http::response('# Changelog', 200),
                default => Http::response(['message' => 'Not Found'], 404),
            };
        });
    }

    /**
     * 코어 배포본 모양의 ZIP 을 만듭니다 (루트 `g7-7.3.0/`).
     *
     * @param  string  $name  파일 이름
     * @param  array<string, string>  $files  파일
     * @return string ZIP 경로
     */
    protected function makeCoreZip(string $name, array $files): string
    {
        $path = $this->packageFixtureDir().DIRECTORY_SEPARATOR.$name;
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $relative => $content) {
            $zip->addFromString('g7-7.3.0/'.$relative, $content);
        }
        $zip->close();

        return $path;
    }

    /**
     * 웹 업데이트 실행 상태 파일을 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function clearRunState(): void
    {
        $dir = storage_path(str_replace('/', DIRECTORY_SEPARATOR, CoreUpdateRunState::DIRECTORY));
        foreach ([CoreUpdateRunState::FILENAME, CoreUpdateRunState::APPLY_LIST_FILENAME] as $file) {
            @unlink($dir.DIRECTORY_SEPARATOR.$file);
        }
    }

    /**
     * 권한을 가진 관리자 토큰을 만듭니다.
     *
     * @param  array<int, string>  $permissions  권한 식별자
     * @return string API 토큰
     */
    protected function adminToken(array $permissions): string
    {
        $user = User::factory()->create();
        $ids = [];
        foreach ($permissions as $identifier) {
            $ids[] = Permission::firstOrCreate(['identifier' => $identifier], [
                'name' => json_encode(['ko' => $identifier, 'en' => $identifier]),
                'description' => json_encode(['ko' => $identifier, 'en' => $identifier]),
                'extension_type' => ExtensionOwnerType::Core,
                'extension_identifier' => 'core',
                'type' => PermissionType::Admin,
            ])->id;
        }
        $role = Role::create([
            'identifier' => 'core_updater_'.uniqid(),
            'name' => json_encode(['ko' => '업데이트', 'en' => 'Updater']),
            'description' => json_encode(['ko' => '시험', 'en' => 'Test']),
            'is_active' => true,
        ]);
        $role->permissions()->sync($ids);
        $admin = Role::firstOrCreate(['identifier' => 'admin'], [
            'name' => json_encode(['ko' => '관리자', 'en' => 'Administrator']),
            'description' => json_encode(['ko' => '관리자', 'en' => 'Administrator']),
            'extension_type' => ExtensionOwnerType::Core,
            'extension_identifier' => 'core',
            'is_active' => true,
        ]);
        $user->roles()->attach($admin->id, ['assigned_at' => now(), 'assigned_by' => null]);
        $user->roles()->attach($role->id, ['assigned_at' => now(), 'assigned_by' => null]);

        return $user->createToken('t')->plainTextToken;
    }
}
