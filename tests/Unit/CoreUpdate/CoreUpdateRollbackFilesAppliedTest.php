<?php

namespace Tests\Unit\CoreUpdate;

use App\CoreUpdate\CoreUpdateOptions;
use App\CoreUpdate\CoreUpdateOrchestrator;
use App\CoreUpdate\CoreUpdateRunState;
use App\CoreUpdate\CoreUpdateStep;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Integrity\PackageVerification;
use App\Extension\Integrity\PackageVerificationStatus;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 웹 되돌리기가 남기는 `rollback.files_were_applied` 를 잠근다 — 실패 화면이 「바뀐 것 없음」과 수동 복구 안내 중 하나를 고르는 근거다.
 *
 * - 내려받기 단계의 무결성 거절은 `error.integrity` 페이로드와 단추를 가리키지 않는 문장, `files_were_applied=false` 로 남는다(계획 §5).
 * - 적용(조각 복사)·vendor 교체(`VendorCopy`)가 **도중에** 실패하면 「적용 완료」 기록은 없어도 파일이 바뀌었을 수 있으므로 true 다(7.2.3 계획 대조가 찾은 결함).
 * - 적용 앞의 `Vendor`(받은 배포본 안 composer 설치) 실패는 사이트를 건드리지 않으므로 false 다(계획 대조 3회차).
 *
 * 커버 축: failing_step download·vendor(_pending)·apply·vendor_copy·apply 완료 뒤 / 되돌리기 결과 restored·restore_failed
 */
class CoreUpdateRollbackFilesAppliedTest extends TestCase
{
    /** @var string 격리한 실행 상태 파일 경로 */
    private string $statePath;

    /**
     * 이 시험 전용 실행 상태 파일을 잡는다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->statePath = storage_path('framework/testing/rollback-applied-'.uniqid().'/'.CoreUpdateRunState::FILENAME);
        File::ensureDirectoryExists(dirname($this->statePath));
        $this->app->instance(CoreUpdateRunState::class, new CoreUpdateRunState($this->statePath));
    }

    /**
     * 이 시험이 만든 실행 상태 폴더를 지운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->statePath));

        parent::tearDown();
    }

    /**
     * 실행을 하나 만들고 끝낸 단계를 적은 뒤, 지정 단계 실패로 되돌리기에 들어가 결과를 확정한다.
     *
     * @param  list<string>  $completed  끝낸 단계
     * @param  CoreUpdateStep  $failed  실패한 단계
     * @param  \Throwable  $e  실패 원인
     * @param  bool  $restored  되돌리기 결과
     * @return array<string, mixed> 실행 상태 전체
     */
    private function failAndFinish(array $completed, CoreUpdateStep $failed, \Throwable $e, bool $restored = true): array
    {
        $state = app(CoreUpdateRunState::class);
        $state->start(new CoreUpdateOptions, '7.2.1', '7.2.2', 1);
        $state->patch(['completed_steps' => $completed]);

        $orchestrator = app(CoreUpdateOrchestrator::class);
        $enter = new \ReflectionMethod($orchestrator, 'enterRollback');
        $enter->invoke($orchestrator, $failed, $e);
        $finish = new \ReflectionMethod($orchestrator, 'finishRollback');
        $finish->invoke($orchestrator, $restored, []);

        return $state->all();
    }

    /**
     * 내려받기 단계 무결성 거절 — 페이로드·단추 없는 문장·파일 미적용.
     *
     * @scenario actor=with_permission, failing_step=download, rollback_outcome=restored
     *
     * @effects the_failed_screen_offers_restart_unsigned_or_blocked_settings_link, the_failed_screen_shows_recovery_only_when_files_were_applied
     *
     * @return void 반환값 없음
     */
    public function test_download_integrity_reject_keeps_payload_and_reports_nothing_applied(): void
    {
        $e = new PackageIntegrityException(new PackageVerification(PackageVerificationStatus::Unverifiable, 'verification_disabled'), PackageIntegrityException::CODE_UNSIGNED, true);

        $run = $this->failAndFinish(['preflight', 'maintenance'], CoreUpdateStep::Download, $e);

        $this->assertSame('download', $run['error']['step']);
        $this->assertTrue($run['error']['integrity']['can_continue']);
        $this->assertSame('unverifiable', $run['error']['integrity']['status']);
        $this->assertStringNotContainsString('미서명으로 계속', (string) $run['error']['message']);
        $this->assertFalse($run['rollback']['files_were_applied']);
    }

    /**
     * 적용·vendor 교체가 도중에 실패하면 파일이 바뀌었을 수 있다 — 「바뀐 것 없음」을 내지 않는다.
     *
     * @scenario actor=with_permission, failing_step=apply, rollback_outcome=restore_failed
     *
     * @effects the_failed_screen_shows_recovery_only_when_files_were_applied
     *
     * @return void 반환값 없음
     */
    public function test_failure_during_apply_or_vendor_counts_as_changed(): void
    {
        $prefix = ['preflight', 'maintenance', 'download', 'backup'];

        $apply = $this->failAndFinish([...$prefix, 'vendor', 'plan'], CoreUpdateStep::Apply, new \RuntimeException('copy failed'), false);
        $this->assertTrue($apply['rollback']['files_were_applied'], '조각 복사 도중 실패');

        $vendorCopy = $this->failAndFinish([...$prefix, 'vendor', 'plan', 'apply'], CoreUpdateStep::VendorCopy, new \RuntimeException('swap failed'), false);
        $this->assertTrue($vendorCopy['rollback']['files_were_applied'], 'vendor 교체 도중 실패');
        $this->assertTrue(CoreUpdateOrchestrator::filesMayHaveChanged($prefix, CoreUpdateStep::VendorCopy->value), 'vendor 교체 단계 실패는 그 자체로 바뀌었을 수 있다');

        // 적용 앞의 composer 설치는 받은 배포본(_pending) 안에서만 돈다 — 사이트는 그대로다(계획 대조 3회차 C1)
        $pendingComposer = $this->failAndFinish($prefix, CoreUpdateStep::Vendor, new \RuntimeException('composer failed'));
        $this->assertFalse($pendingComposer['rollback']['files_were_applied'], '_pending 안 composer 설치 실패는 사이트를 바꾸지 않는다');

        $backup = $this->failAndFinish(['preflight', 'maintenance', 'download'], CoreUpdateStep::Backup, new \RuntimeException('no space'));
        $this->assertFalse($backup['rollback']['files_were_applied'], '백업 단계 실패는 사이트를 바꾸지 않는다');

        $this->assertTrue(CoreUpdateOrchestrator::filesMayHaveChanged([...$prefix, 'vendor', 'plan', 'apply'], CoreUpdateStep::Migrate->value));
    }
}
