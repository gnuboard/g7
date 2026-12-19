<?php

namespace Tests\Feature\LanguagePack;

use App\Enums\LanguagePackStatus;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\Support\ExtensionUpdateReport;
use App\Models\LanguagePack;
use App\Services\LanguagePackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Concerns\PackageSignatureFixtures;
use Tests\TestCase;

/**
 * 언어팩 업데이트는 패키지 받기·서명 검증을 「업데이트 중」 기록과 백업 **앞에서** 한다 (F9·F10, 7.2.3).
 *
 * 종전에는 백업을 만들고 상태를 「업데이트 중」으로 쓴 뒤 서명 거절(409)을 던졌다. 넘겨받은 모델 사본에는 「업데이트 중」이 남아,
 * 같은 모델로 「예」를 답해 다시 실행하면 `assertNotInProgress()` 에 걸렸다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class LanguagePackUpdateIntegrityOrderTest extends TestCase
{
    use PackageSignatureFixtures;
    use RefreshDatabase;

    /** 시험 언어팩 식별자 */
    private const PACK = 'glitter-core-ja';

    /** @var list<string> 시험 전 백업 디렉토리 */
    private array $backupsBefore = [];

    /** @var list<string> 시험 전 `_pending` 하위 디렉토리 */
    private array $pendingBefore = [];

    /**
     * 스키마를 다시 만들지 않고 트랜잭션으로 격리합니다.
     *
     * @return void 반환값 없음
     */
    public function refreshDatabase(): void
    {
        $this->beginDatabaseTransaction();
    }

    /**
     * 시험 제작자 키를 신뢰 목록에 올려 둔다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->trustVendorKey($this->fixtureKey('glitter'), ['glitter']);
        Config::set('app.update.github_token', '');
        $this->backupsBefore = $this->backups();
        $this->pendingBefore = $this->pending();
    }

    /**
     * 시험이 만든 활성 디렉토리·백업·_pending·고정 파일만 지운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::deleteDirectory(base_path('lang-packs/'.self::PACK));
        foreach (array_diff($this->backups(), $this->backupsBefore) as $dir) {
            File::deleteDirectory($dir);
        }
        foreach (array_diff($this->pending(), $this->pendingBefore) as $dir) {
            File::deleteDirectory($dir);
        }
        $this->cleanupPackageFixtures();

        parent::tearDown();
    }

    /**
     * 미서명 새 판 → 409 를 「업데이트 중」 기록·백업 없이 던지고, 콘솔에서 「예」로 답하면 실제 업데이트가 성공한다.
     *
     * @scenario case=language_pack_verify_before_backup
     *
     * @effects language_pack_update_rejects_before_backup_and_retry_succeeds
     *
     * @return void 반환값 없음
     */
    public function test_unsigned_update_rejects_before_state_change_and_retry_succeeds(): void
    {
        $v1 = File::get($this->packZip('1.0.0'));
        $v2 = File::get($this->packZip('1.1.0'));
        $tag = 'v1.0.0';
        Http::fake(function (Request $request) use (&$tag, $v1, $v2) {
            return match (true) {
                str_ends_with($request->url(), '/repos/glitter/core-ja/releases/latest') => Http::response(['tag_name' => $tag, 'zipball_url' => 'https://api.github.com/repos/glitter/core-ja/zipball/'.$tag, 'assets' => []], 200),
                str_ends_with($request->url(), '/zipball/v1.0.0') => Http::response($v1, 200),
                str_ends_with($request->url(), '/zipball/v1.1.0') => Http::response($v2, 200),
                default => Http::response(['message' => 'Not Found'], 404),
            };
        });

        $service = app(LanguagePackService::class);
        $pack = $service->installFromGithub('https://github.com/glitter/core-ja', false, null, false, new PackageIntegrityOptions(true));
        $statusBefore = $pack->status;
        $backups = count($this->backups());

        $tag = 'v1.1.0';
        try {
            $service->performUpdate($pack, false, PackageIntegrityOptions::none(), 'github');
            $this->fail('미서명 새 판은 확인 없이 진행하지 않는다');
        } catch (PackageIntegrityException $e) {
            $this->assertTrue($e->canContinue);
        }

        $this->assertSame($statusBefore, LanguagePack::query()->where('identifier', self::PACK)->value('status'), 'DB 상태를 바꾸지 않았다');
        $this->assertNotSame(LanguagePackStatus::Updating->value, $pack->status, '넘겨받은 모델에도 「업데이트 중」이 남지 않는다');
        $this->assertCount($backups, $this->backups(), '백업을 만들지 않았다');
        $this->assertNull($service->lastUpdateOutcome());

        // 콘솔에서 「예」 — 같은 거절을 묻고, 답하면 대역 없이 실제 performUpdate 로 다시 돌아 성공한다
        $reason = (string) $e->verification->reasonMessage();
        // Laravel 의 PendingCommand 는 optionalConfirm 의 질문을 가로채지 못해 Symfony CommandTester 로 실제 입력을 넣는다
        $tester = new CommandTester(Artisan::all()['language-pack:update']);
        $tester->setInputs(['yes']);
        $this->assertSame(0, $tester->execute(['identifier' => self::PACK, '--source' => 'github']));
        $this->assertStringContainsString(__('extension_integrity.commands.unsigned_confirm', ['reason' => $reason]), $tester->getDisplay());

        $updated = LanguagePack::query()->where('identifier', self::PACK)->firstOrFail();
        $this->assertSame('1.1.0', $updated->version);
        $this->assertSame('unsigned', $updated->integrity_status);
    }

    /**
     * 신뢰하지 않는 키로 서명한 새 판 → 422 를 「업데이트 중」 기록·백업 없이 던진다(계속할 수 없다).
     *
     * @scenario case=language_pack_verify_before_backup
     *
     * @effects language_pack_update_rejects_before_backup_and_retry_succeeds
     *
     * @return void 반환값 없음
     */
    public function test_untrusted_signature_rejects_with_422_before_state_change(): void
    {
        $v1 = File::get($this->packZip('1.0.0'));
        $zip2 = $this->packZip('1.1.0');
        $sig2 = File::get($this->signPackage($zip2, $this->makeTestKey('stranger'), 'language_pack', self::PACK, '1.1.0'));
        $v2 = File::get($zip2);
        $tag = 'v1.0.0';
        Http::fake(function (Request $request) use (&$tag, $v1, $v2, $sig2) {
            $base = self::PACK.'-1.1.0';
            $assets = $tag === 'v1.1.0' ? [
                ['name' => $base.'.zip', 'browser_download_url' => 'https://github.com/glitter/core-ja/releases/download/v1.1.0/'.$base.'.zip', 'size' => strlen($v2)],
                ['name' => $base.'.sig.json', 'browser_download_url' => 'https://github.com/glitter/core-ja/releases/download/v1.1.0/'.$base.'.sig.json', 'size' => strlen($sig2)],
            ] : [];

            return match (true) {
                str_ends_with($request->url(), '/repos/glitter/core-ja/releases/latest') => Http::response(['tag_name' => $tag, 'zipball_url' => 'https://api.github.com/repos/glitter/core-ja/zipball/'.$tag, 'assets' => $assets], 200),
                str_ends_with($request->url(), '/zipball/v1.0.0') => Http::response($v1, 200),
                str_ends_with($request->url(), '.sig.json') => Http::response($sig2, 200),
                str_ends_with($request->url(), '-1.1.0.zip') => Http::response($v2, 200),
                default => Http::response(['message' => 'Not Found'], 404),
            };
        });

        $service = app(LanguagePackService::class);
        $pack = $service->installFromGithub('https://github.com/glitter/core-ja', false, null, false, new PackageIntegrityOptions(true));
        $statusBefore = $pack->status;
        $backups = count($this->backups());

        $tag = 'v1.1.0';
        try {
            $service->performUpdate($pack, false, PackageIntegrityOptions::none()->allowingUnsigned(), 'github');
            $this->fail('신뢰하지 않는 키의 서명은 미서명 동의로도 통과하지 않는다');
        } catch (PackageIntegrityException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertFalse($e->canContinue);
        }

        $this->assertSame($statusBefore, LanguagePack::query()->where('identifier', self::PACK)->value('status'), 'DB 상태를 바꾸지 않았다');
        $this->assertCount($backups, $this->backups(), '백업을 만들지 않았다');
        $this->assertSame('1.0.0', LanguagePack::query()->where('identifier', self::PACK)->value('version'));
    }

    /**
     * URL 설치에서 서명 파일 주소를 받아도 옛 관리자 화면 표식(legacyClient)이 남는다 (F11).
     *
     * @scenario case=language_pack_verify_before_backup
     *
     * @effects language_pack_update_rejects_before_backup_and_retry_succeeds
     *
     * @return void 반환값 없음
     */
    public function test_install_from_url_keeps_legacy_client_flag(): void
    {
        $method = new \ReflectionMethod(LanguagePackService::class, 'installFromUrl');
        $source = implode('', array_slice(file((string) $method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $this->assertStringContainsString('new PackageIntegrityOptions($integrity->allowUnsigned, $signaturePath, $integrity->legacyClient)', $source);
    }

    /**
     * 새 판 받기가 실패하면(아무것도 바꾸기 전) 「바뀐 것 없음」으로 판정해 웹 실패 응답이 재시도 명령을 싣게 한다.
     *
     * 종전에는 받기를 「업데이트 중」 기록 앞으로 옮긴 뒤 이 실패의 판정이 비어(null) 재시도 명령이 사라졌다(7.2.3 계획 대조 A2).
     *
     * @scenario case=language_pack_verify_before_backup
     *
     * @effects language_pack_update_rejects_before_backup_and_retry_succeeds
     *
     * @return void 반환값 없음
     */
    public function test_download_failure_before_state_change_is_unchanged_with_retry_command(): void
    {
        $v1 = File::get($this->packZip('1.0.0'));
        $tag = 'v1.0.0';
        Http::fake(function (Request $request) use (&$tag, $v1) {
            return match (true) {
                str_ends_with($request->url(), '/repos/glitter/core-ja/releases/latest') => Http::response(['tag_name' => $tag, 'zipball_url' => 'https://api.github.com/repos/glitter/core-ja/zipball/'.$tag, 'assets' => []], 200),
                str_ends_with($request->url(), '/zipball/v1.0.0') => Http::response($v1, 200),
                default => Http::response('upstream error', 500),
            };
        });

        $service = app(LanguagePackService::class);
        $pack = $service->installFromGithub('https://github.com/glitter/core-ja', false, null, false, new PackageIntegrityOptions(true));
        $backups = count($this->backups());

        $tag = 'v1.1.0';
        try {
            $service->performUpdate($pack, false, new PackageIntegrityOptions(true), 'github');
            $this->fail('받기에 실패했는데 업데이트가 끝났다');
        } catch (PackageIntegrityException $e) {
            $this->fail('받기 실패가 서명 거절로 보였다: '.$e->getMessage());
        } catch (\Throwable) {
            // 기대한 실패
        }

        $this->assertSame('unchanged', $service->lastUpdateOutcome());
        $this->assertCount($backups, $this->backups(), '백업을 만들지 않았다');
        $this->assertNotNull(
            ExtensionUpdateReport::retryCommand('lang_pack', $pack->identifier, $service->lastUpdateOutcome(), ['source' => 'github']),
            '바뀐 것 없음이면 재시도 명령을 싣는다',
        );
    }

    /**
     * 시험 언어팩 ZIP.
     *
     * @param  string  $version  판
     * @return string ZIP 경로
     */
    private function packZip(string $version): string
    {
        return $this->makePackageZip('language_pack', self::PACK, $version, [
            'namespace' => 'glitter',
            'vendor' => 'glitter',
            'name' => ['ko' => '시험 일본어', 'en' => 'Test JA'],
            'scope' => 'core',
            'target_identifier' => null,
            'locale' => 'ja',
            'locale_native_name' => '日本語',
            'g7_version' => '>=7.0.0',
        ], ['backend/ja/messages.php' => "<?php\nreturn ['hello' => 'こんにちは'];\n"]);
    }

    /**
     * 이 팩의 백업 디렉토리 목록.
     *
     * @return list<string> 경로
     */
    private function backups(): array
    {
        return glob(storage_path('app/extension_backups/lang-packs/'.self::PACK.'_*'), GLOB_ONLYDIR) ?: [];
    }

    /**
     * `lang-packs/_pending` 하위 디렉토리 목록.
     *
     * @return list<string> 경로
     */
    private function pending(): array
    {
        $root = base_path('lang-packs/_pending');

        return File::isDirectory($root) ? File::directories($root) : [];
    }
}
