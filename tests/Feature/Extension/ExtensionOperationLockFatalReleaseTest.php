<?php

namespace Tests\Feature\Extension;

use App\Exceptions\ExtensionOperationInProgressException;
use App\Extension\Helpers\ExtensionOperationLock;
use App\Support\FatalSafeLockRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 치명 종료로 남은 확장 작업 잠금 회귀 테스트
 *
 * 제보 ②: 설치 중 메모리 고갈로 프로세스가 죽자 잠금이 남아, 운영자가 **올바른 조치(번들 vendor 방식)로 바꿔 재시도해도**
 * 「다른 작업이 진행 중」 409 가 났다. 공개 스레드에 돈 우회책 `cache:clear` 도 통하지 않는다 — 잠금 폴더는 일부러
 * `cache:clear` 를 견디게 분리돼 있다. 이 테스트는 그 사용자 경험(반증)을 그대로 잠그고, 수정 뒤에는 자동으로 뚫리는지 본다.
 */
class ExtensionOperationLockFatalReleaseTest extends TestCase
{
    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록·임시 파일)를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        FatalSafeLockRegistry::reset();
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * 프로세스가 치명 종료했을 때 남는 상태를 만든다 — 잠금은 저장소에 남고, 이 프로세스의 보유 기록은 사라진다.
     *
     * @param  string  $identifier  확장 식별자
     * @param  string  $operation  잠금 작업 이름
     * @param  int|null  $holderPid  하트비트에 적을 쥔 프로세스 PID (0 = 확인 불가, null = 이 프로세스 그대로)
     * @return string 잠금 키
     */
    private function leakLockLikeAFatalDeath(string $identifier, string $operation = 'install', ?int $holderPid = 0): string
    {
        $handle = ExtensionOperationLock::acquire('template', $identifier, $operation);

        // 프로세스가 죽으면 정적 보유 기록(self::$held)과 핸들이 함께 사라진다 — 소멸자도 finally 도 돌지 않는다.
        $held = new \ReflectionProperty(ExtensionOperationLock::class, 'held');
        $held->setValue(null, []);
        $key = (new \ReflectionProperty(ExtensionOperationLock::class, 'key'));
        $key->setValue($handle, null);
        unset($handle);

        $lockKey = ExtensionOperationLock::key('template', $identifier);

        // 하트비트의 쥔 프로세스 정보를 바꾼다 — 0 = 확인 불가(다른 서버·PID 미기록), 그 밖 = 그 PID (null 이면 이 프로세스 그대로)
        if ($holderPid !== null) {
            $file = ExtensionOperationLock::heartbeatPath($lockKey);
            $beat = json_decode((string) file_get_contents($file), true);
            $beat['pid'] = $holderPid;
            file_put_contents($file, json_encode($beat));
        }

        return $lockKey;
    }

    /**
     * 이 호스트에 없는 PID — 쥔 프로세스가 사라진 상황.
     *
     * @return int 존재하지 않는 프로세스 ID
     */
    private function deadPid(): int
    {
        return 2_000_000_000;
    }

    /**
     * 치명 종료 뒤 다음 요청은 409 를 받지 않는다.
     *
     * @scenario case=next_request_after_fatal_not_refused
     *
     * @effects fatal_death_does_not_leave_operation_lock
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function after_a_fatal_death_the_next_request_is_not_refused(): void
    {
        $this->leakLockLikeAFatalDeath('acme-fatal');

        // 종료 함수가 치명 오류를 보고 잠금을 푼다
        FatalSafeLockRegistry::handleFatalShutdown(['type' => E_ERROR, 'message' => 'Allowed memory size exhausted']);

        $next = ExtensionOperationLock::acquire('template', 'acme-fatal', 'install');
        $this->assertInstanceOf(ExtensionOperationLock::class, $next, '치명 종료 뒤 다음 요청이 409 를 받았다.');
        $next->release();
    }

    /**
     * 남은 잠금은 vendor 방식 변경·cache:clear 로 풀리지 않고, 쥔 프로세스를 확인할 수 없으면 유지 시간 만료로 풀린다.
     *
     * @scenario case=leaked_lock_survives_vendor_mode_and_cache_clear_until_ttl
     *
     * @effects abandoned_lock_reclaimed_by_heartbeat
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function leaked_lock_is_not_bypassed_by_changing_vendor_mode_or_cache_clear_and_expires_with_its_ttl(): void
    {
        // 종료 함수조차 돌지 못한 죽음(OS 강제 종료)을 흉내 — 레지스트리를 비워 해제 기회를 없앤다. PID 확인 불가(0).
        $this->leakLockLikeAFatalDeath('acme-killed');
        FatalSafeLockRegistry::reset();

        // 반증 ① — vendor 방식을 바꿔 다시 설치해도(같은 대상) 409
        try {
            ExtensionOperationLock::acquire('template', 'acme-killed', 'install');
            $this->fail('하트비트가 신선한데도 잠금을 빼앗았다 — 살아 있는 작업과 겹친다.');
        } catch (ExtensionOperationInProgressException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        // 반증 ② — cache:clear 로도 풀리지 않는다(잠금은 설계상 살아남는다). 회수 근거(하트비트)도 함께 살아남아야 한다.
        Artisan::call('cache:clear');
        $this->assertNotNull(ExtensionOperationLock::readHeartbeat(ExtensionOperationLock::key('template', 'acme-killed')), 'cache:clear 가 회수 근거를 지웠다 — 잠금만 남고 자동 회수가 불가능해진다.');
        try {
            ExtensionOperationLock::acquire('template', 'acme-killed', 'install');
            $this->fail('cache:clear 뒤 잠금 없이 진행됐다 — 운영 file 드라이버와 다른 결과다.');
        } catch (ExtensionOperationInProgressException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        // 쥔 프로세스를 확인할 수 없으면 하트비트가 오래 멈춰도 시간만으로는 빼앗지 않는다
        $start = Carbon::now();
        Carbon::setTestNow($start->copy()->addSeconds(ExtensionOperationLock::ABANDONED_AFTER_SECONDS + 1));
        try {
            ExtensionOperationLock::acquire('template', 'acme-killed', 'install');
            $this->fail('쥔 프로세스를 확인할 수 없는데 시간만으로 설치 잠금을 빼앗았다.');
        } catch (ExtensionOperationInProgressException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        // 유지 시간이 끝나면 저절로 풀린다(운영자 개입 없음)
        Carbon::setTestNow($start->copy()->addSeconds(ExtensionOperationLock::LOCK_SECONDS + 1));

        $next = ExtensionOperationLock::acquire('template', 'acme-killed', 'install');
        $this->assertInstanceOf(ExtensionOperationLock::class, $next, '유지 시간이 지났는데도 잠금이 풀리지 않았다.');
        $next->release();
    }

    /**
     * 고착 판정이 잠금 만료 전에 빈 잠금을 본다.
     *
     * @scenario case=stuck_recovery_sees_free_lock_before_ttl
     *
     * @effects abandoned_lock_reclaimed_by_heartbeat
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function stuck_recovery_sees_a_free_lock_before_the_ttl_expires(): void
    {
        // 업데이트를 하던 프로세스가 OS 에 의해 사라졌다(PID 없음) — 시간과 무관하게 바로 비었다고 본다
        $this->leakLockLikeAFatalDeath('acme-stuck', 'update', $this->deadPid());
        FatalSafeLockRegistry::reset();

        $this->assertTrue(ExtensionOperationLock::isFree('template', 'acme-stuck'), '쥔 프로세스가 사라졌는데 고착 판정이 유지 시간(600초) 만료를 기다린다.');
    }

    /**
     * 쥔 프로세스가 살아 있으면 하트비트가 오래 멈춰도 회수하지 않는다.
     *
     * @scenario case=live_holder_never_reclaimed
     *
     * @effects abandoned_lock_reclaimed_by_heartbeat
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function a_live_holder_is_never_reclaimed_even_after_a_long_silence(): void
    {
        $this->leakLockLikeAFatalDeath('acme-alive', 'install', null); // 이 프로세스 PID 그대로 = 살아 있음
        FatalSafeLockRegistry::reset();

        // 하트비트 유예(300초)는 넘겼지만 잠금 유지 시간(600초)은 남은 시점
        Carbon::setTestNow(Carbon::now()->addSeconds(ExtensionOperationLock::ABANDONED_AFTER_SECONDS + 100));

        $this->expectException(ExtensionOperationInProgressException::class);
        ExtensionOperationLock::acquire('template', 'acme-alive', 'install');
    }

    /**
     * 작업 종류별 — 하트비트를 남기지 않는 작업(설치·활성화·비활성화·제거)도, 남기는 작업(업데이트)도.
     *
     * @return array<string, array{0: string}> 작업 이름 => 작업
     */
    public static function operations(): array
    {
        return [
            'install' => ['install'],
            'activate' => ['activate'],
            'deactivate' => ['deactivate'],
            'uninstall' => ['uninstall'],
            'update' => ['update'],
        ];
    }

    /**
     * 프로세스를 확인할 수 없는 잠금은 어떤 작업이든 시간만으로 회수하지 않는다 — 긴 단계를 빼앗지 않는다.
     *
     * 설치·활성화도 하트비트 없이 수 분이 걸린다(실측: 알림 플러그인 활성화가 별도 프로세스 203초, 같은 프로세스 경합 시
     * 1,298초 · 확장 설치는 composer 단계를 포함). 하트비트 정지 시간만으로 회수하면 살아 있는 작업과 같은 작업이 겹쳐 돈다.
     * 확인할 수 없으면 잠금 유지 시간 만료(자동)에 맡긴다.
     *
     * @scenario case=unknown_holder_not_reclaimed_by_time
     *
     * @effects abandoned_lock_reclaimed_by_heartbeat
     *
     * @param  string  $operation  잠금을 쥔 작업
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('operations')]
    public function a_lock_with_unknown_holder_is_not_reclaimed_by_time_alone(string $operation): void
    {
        $this->leakLockLikeAFatalDeath('acme-long-'.$operation, $operation, 0);
        FatalSafeLockRegistry::reset();

        Carbon::setTestNow(Carbon::now()->addSeconds(ExtensionOperationLock::ABANDONED_AFTER_SECONDS + 60));

        try {
            ExtensionOperationLock::acquire('template', 'acme-long-'.$operation, $operation);
            $this->fail("쥔 프로세스를 확인할 수 없는데 하트비트 정지 시간만으로 {$operation} 잠금을 빼앗았다 — 살아 있는 작업과 겹친다.");
        } catch (ExtensionOperationInProgressException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    /**
     * 쥔 프로세스가 사라졌으면 시간과 무관하게 바로 회수한다.
     *
     * @scenario case=dead_holder_reclaimed_immediately
     *
     * @effects abandoned_lock_reclaimed_by_heartbeat
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function a_dead_holder_is_reclaimed_immediately(): void
    {
        $this->leakLockLikeAFatalDeath('acme-dead', 'install', $this->deadPid());
        FatalSafeLockRegistry::reset();

        $next = ExtensionOperationLock::acquire('template', 'acme-dead', 'install');
        $this->assertInstanceOf(ExtensionOperationLock::class, $next, 'PID 가 사라진 프로세스의 잠금을 회수하지 못했다.');
        $next->release();
    }
}
