<?php

namespace Tests\Feature\Extension\Integrity;

use App\CoreUpdate\CoreUpdateOptions;
use App\CoreUpdate\CoreUpdateRunState;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Integrity\UnsignedPackagePolicy;
use App\Services\CoreUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\Concerns\FakesCoreRelease;
use Tests\Concerns\PackageSignatureFixtures;
use Tests\TestCase;

/**
 * 웹 코어 업데이트 착수 전 서명 판정 (F1·F2, 7.2.3) — 서명 짝이 있어도 이 서버가 확인할 수 없으면 착수 전에 묻는다.
 *
 * 종전 착수 판정은 서명 짝이 **있으면** 그냥 통과시켜, sodium 이 없는 서버는 점검 모드에 들어간 뒤 다운로드 단계에서
 * 「서명을 확인할 수 없음」으로 실패했다. 이제 서명 문서를 받아 다운로드 단계와 같은 판정(`inspectDocument`)을 착수 전에 한다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class CoreUpdatePreflightIntegrityTest extends TestCase
{
    use FakesCoreRelease;
    use PackageSignatureFixtures;
    use RefreshDatabase;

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
     * 시험용 GitHub 주소·대기 폴더를 잡고 지난 실행 상태를 비운다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.update.github_url', 'https://github.com/sirsoft-test/g7');
        Config::set('app.update.github_token', '');
        Config::set('app.update.pending_path', $this->packageFixtureDir().DIRECTORY_SEPARATOR.'core_pending');
        $this->clearRunState();
    }

    /**
     * 이 시험이 만든 실행 상태와 패키지 픽스처를 지운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->clearRunState();
        $this->cleanupPackageFixtures();

        parent::tearDown();
    }

    /**
     * 확인 불가(none) + 서명 짝 → 착수 API 409 can_continue. 실행 상태 없음 · 점검 모드 미진입. 확인 응답이 확인 방식을 알린다.
     *
     * @scenario case=core_github_backend_none
     *
     * @effects web_core_update_start_409_and_signature_available_flag, core_github_release_with_backend_none_is_409_before_maintenance
     *
     * @return void 반환값 없음
     */
    public function test_unverifiable_signed_release_is_409_before_maintenance(): void
    {
        $builtin = $this->fixtureKey('sirsoft');
        $this->useBuiltinTestKey($builtin);
        $this->fakeCoreRelease($builtin);
        Config::set('app.update.signature_backend', 'none');
        $token = $this->adminToken(['core.settings.read', 'core.system.update']);
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $wasDown = app()->isDownForMaintenance();

        $this->withHeaders($headers)->postJson('/api/admin/core-update/check')
            ->assertOk()
            ->assertJsonPath('data.signature_available', true)
            ->assertJsonPath('data.signature_verifiable', false)
            ->assertJsonPath('data.signature_backend', 'none');

        $this->withHeaders($headers)->postJson('/api/admin/core-update/start', ['integrity_aware' => true])
            ->assertStatus(409)
            ->assertJsonPath('errors.integrity.status', 'unverifiable')
            ->assertJsonPath('errors.integrity.reason', 'verification_disabled')
            ->assertJsonPath('errors.integrity.can_continue', true);

        $this->assertFalse(app(CoreUpdateRunState::class)->exists(), '거절인데 실행 상태가 만들어졌다');
        $this->assertSame($wasDown, app()->isDownForMaintenance(), '거절인데 점검 모드가 바뀌었다');
    }

    /**
     * 차단 스위치 → 409 계속 불가. 확인할 수 있는 서버(순수 PHP 포함)는 같은 릴리스가 통과한다.
     *
     * @scenario case=core_web_start_unsigned
     *
     * @effects web_core_update_start_409_and_signature_available_flag
     *
     * @return void 반환값 없음
     */
    public function test_block_switch_and_verifiable_backend(): void
    {
        $builtin = $this->fixtureKey('sirsoft');
        $this->useBuiltinTestKey($builtin);
        $this->fakeCoreRelease($builtin);
        $service = app(CoreUpdateService::class);
        $aware = CoreUpdateOptions::fromValidated(['integrity_aware' => true])->integrityOptions();

        Config::set('app.update.signature_backend', 'none');
        Config::set('g7_settings.core.'.UnsignedPackagePolicy::BLOCK_SETTING, true);
        try {
            $service->preflightReleaseIntegrity('7.3.0', $aware);
            $this->fail('차단 스위치가 켜졌는데 확인할 수 없는 릴리스가 통과했다');
        } catch (PackageIntegrityException $e) {
            $this->assertSame(409, $e->getStatusCode());
            $this->assertFalse($e->canContinue);
            $this->assertTrue($e->blockedByPolicy);
        }

        // 착수 API 에서도 — 계속할 수 없는 409, 실행 상태·점검 모드 변화 없음
        $wasDown = app()->isDownForMaintenance();
        $this->withHeaders(['Authorization' => 'Bearer '.$this->adminToken(['core.settings.read', 'core.system.update']), 'Accept' => 'application/json'])
            ->postJson('/api/admin/core-update/start', ['integrity_aware' => true])
            ->assertStatus(409)
            ->assertJsonPath('errors.integrity.can_continue', false);
        $this->assertFalse(app(CoreUpdateRunState::class)->exists(), '차단 거절인데 실행 상태가 만들어졌다');
        $this->assertSame($wasDown, app()->isDownForMaintenance(), '차단 거절인데 점검 모드가 바뀌었다');

        Config::set('app.update.signature_backend', 'compat');
        $service->preflightReleaseIntegrity('7.3.0', $aware);
        $this->assertTrue(true, '순수 PHP 로 확인할 수 있으면 착수 전 판정을 통과한다');
    }

    /**
     * 콘솔 비대화형 — 확인할 수 없는 서명 릴리스면 묻지 않고 exit 1, `--allow-unsigned` 를 붙인 완성 명령을 알리고 점검 모드에 들어가지 않는다.
     *
     * @scenario case=core_web_start_unsigned
     *
     * @effects console_retry_command_names_the_command_once
     *
     * @return void 반환값 없음
     */
    public function test_console_noninteractive_stops_before_maintenance_with_retry_command(): void
    {
        $builtin = $this->fixtureKey('sirsoft');
        $this->useBuiltinTestKey($builtin);
        $this->fakeCoreRelease($builtin);
        Config::set('app.update.signature_backend', 'none');
        $wasDown = app()->isDownForMaintenance();

        $this->artisan('core:update', ['--no-interaction' => true, '--yes' => true])
            ->expectsOutputToContain('--allow-unsigned')
            ->assertExitCode(1);

        $this->assertSame($wasDown, app()->isDownForMaintenance(), '서명 거절인데 점검 모드가 바뀌었다');
        $this->assertFalse(app(CoreUpdateRunState::class)->exists());
    }

    /**
     * 공간이 모자라면 착수 API 가 실행 상태를 만들기 전에 422 로 멈춘다 — 문장에 정리 확인 명령 (F23·F24, 7.2.3).
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_start_refuses_when_space_is_short(): void
    {
        $builtin = $this->fixtureKey('sirsoft');
        $this->useBuiltinTestKey($builtin);
        $this->fakeCoreRelease($builtin);
        Config::set('app.update.signature_backend', 'compat');
        Config::set('app.update.disk_budget_mb', 1);
        $token = $this->adminToken(['core.settings.read', 'core.system.update']);
        $wasDown = app()->isDownForMaintenance();

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->postJson('/api/admin/core-update/start', ['integrity_aware' => true])
            ->assertStatus(422);

        $this->assertStringContainsString('storage:prune-leftovers --dry-run --days=0', (string) $response->json('message'));
        $this->assertIsInt($response->json('errors.disk.required_bytes'));
        $this->assertFalse(app(CoreUpdateRunState::class)->exists(), '공간 부족인데 실행 상태가 만들어졌다');
        $this->assertSame($wasDown, app()->isDownForMaintenance());
    }

    /**
     * 내장 키가 아닌 키로 서명한 코어 → 착수 전 422.
     *
     * @scenario case=core_web_start_unsigned
     *
     * @effects core_update_requires_builtin_key_signature
     *
     * @return void 반환값 없음
     */
    public function test_untrusted_key_is_422(): void
    {
        $this->useBuiltinTestKey($this->fixtureKey('sirsoft'));
        $this->fakeCoreRelease($this->fixtureKey('glitter'));

        // 착수 API — 422, 실행 상태·점검 모드 변화 없음
        $wasDown = app()->isDownForMaintenance();
        $this->withHeaders(['Authorization' => 'Bearer '.$this->adminToken(['core.settings.read', 'core.system.update']), 'Accept' => 'application/json'])
            ->postJson('/api/admin/core-update/start', ['integrity_aware' => true])
            ->assertStatus(422);
        $this->assertFalse(app(CoreUpdateRunState::class)->exists(), '미신뢰 거절인데 실행 상태가 만들어졌다');
        $this->assertSame($wasDown, app()->isDownForMaintenance(), '미신뢰 거절인데 점검 모드가 바뀌었다');

        try {
            app(CoreUpdateService::class)->preflightReleaseIntegrity('7.3.0', CoreUpdateOptions::fromValidated(['integrity_aware' => true])->integrityOptions());
            $this->fail('미신뢰 키 서명 코어가 통과했다');
        } catch (PackageIntegrityException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame('untrusted', $e->verification->status->value);
        }
    }
}
