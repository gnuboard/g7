<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 치명 종료(메모리 고갈·실행 시간 초과)로 끝난 프로세스가 쥐고 있던 **긴 잠금**을 그 자리에서 푼다.
 *
 * 작업 잠금의 자동 해제 수단은 지금까지 소멸자(`__destruct`)와 `finally` 뿐이었다. PHP 치명 오류는 둘 다 돌리지 않는다 —
 * 그래서 메모리 고갈로 죽은 확장 토글·설치가 600초(코어 업데이트 1800초) 잠금을 남겼고, 그동안의 모든 재시도가 409 로
 * 막혔다(운영자가 올바른 조치로 바꿔도 「다른 작업이 진행 중」으로 보였다). 잠금은 `cache:clear` 를 견디도록
 * 설계돼 있어 운영자가 지울 방법도 없다.
 *
 * `register_shutdown_function` 은 치명 오류 뒤에도 돈다. 잠금을 잡을 때 키와 소유자 토큰을 적어 두고, 종료가 치명이면
 * **소유자가 같을 때만** 푼다(`Cache::restoreLock($key, $owner)->release()`) — 그새 다른 프로세스가 잡은 잠금은 건드리지
 * 않는다. 정상 종료에는 아무것도 하지 않는다(그때는 소멸자·`finally` 가 이미 풀었다).
 *
 * 규약은 `CoreUpdateOrchestrator::handleFatalShutdown()` 과 같다 — 치명 타입만, 기록용 시간 재확보, 주입 가능한 오류.
 * OS 가 프로세스를 신호로 죽이는 경우(OOM kill·요청 시간 제한)는 종료 함수도 돌지 않는다 — 그쪽은 다음 요청의
 * 하트비트 회수가 맡는다(`ExtensionOperationLock` 의 「멈춘 잠금 회수」).
 */
final class FatalSafeLockRegistry
{
    /** 종료 함수가 잠금을 풀어 줄 치명 오류 종류 */
    private const FATAL_TYPES = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

    /** 치명 오류 직후 기록에 쓸 메모리 여유 (바이트) — 한도에 닿아 죽은 프로세스는 남은 메모리가 없다 */
    private const SHUTDOWN_HEADROOM_BYTES = 32 * 1024 * 1024;

    /** 소유자 토큰 없이 추적하는 잠금의 표지 — 잠금 구현이 만드는 토큰(무작위 16자)과 겹치지 않는다 */
    private const UNOWNED = '';

    /**
     * 추적 중인 잠금 — 키 => 소유자 토큰.
     *
     * @var array<string, string>
     */
    private static array $tracked = [];

    /**
     * 치명 종료 때 잠금을 푼 뒤 부를 마무리 — 키 => 콜백.
     *
     * 잠금만 풀면 끝나지 않는 작업이 있다(그 잠금 아래에서 돌던 일의 진행 상태가 「진행 중」으로 남는다).
     *
     * @var array<string, \Closure(): void>
     */
    private static array $onFatal = [];

    /** 종료 함수를 등록했는지 (프로세스당 1회) */
    private static bool $registered = false;

    /**
     * 종료 함수가 쓸 예비 메모리 — 치명 종료 때 먼저 놓아 기록할 자리를 만든다.
     */
    private static ?string $reserve = null;

    /**
     * 잡은 잠금을 추적합니다 — 이 프로세스가 치명 종료하면 종료 함수가 소유자 일치 시 풉니다.
     *
     * @param  string  $key  잠금 키
     * @param  string  $owner  잠금 소유자 토큰
     * @return void 반환값 없음
     */
    public static function track(string $key, string $owner): void
    {
        if ($owner === '') {
            return;
        }

        self::$tracked[$key] = $owner;
        self::registerOnce();
    }

    /**
     * 잠금 객체로 추적합니다 — 소유자 토큰을 꺼낼 수 없는 잠금 구현이면 추적하지 않습니다.
     *
     * @param  Lock  $lock  잡은 잠금
     * @param  string  $key  잠금 키
     * @return void 반환값 없음
     */
    public static function trackLock(Lock $lock, string $key): void
    {
        try {
            self::track($key, (string) $lock->owner());
        } catch (Throwable) {
            // 추적 실패는 잠금 동작과 무관하다 — 그 잠금은 종전처럼 유지 시간 만료로만 풀린다
        }
    }

    /**
     * 소유자 토큰을 알 수 없는 잠금을 추적합니다 — 치명 종료 때 소유자 확인 없이 풉니다.
     *
     * 프레임워크가 대신 잡아 주는 잠금(큐 잡의 중복 방지 잠금)은 소유자 토큰을 돌려주지 않는다. **그 잠금 아래에서
     * 지금 이 프로세스가 일하고 있다**는 사실이 호출 자리에서 보장될 때만 쓴다. 같은 키가 이미 소유자와 함께
     * 추적 중이면 그쪽이 더 엄격하므로 덮어쓰지 않는다.
     *
     * @param  string  $key  잠금 키
     * @param  \Closure(): void|null  $onFatal  치명 종료로 이 잠금을 푼 뒤 부를 마무리 (그 작업의 진행 상태를 실패로 끝내는 등)
     * @return bool 이 호출이 추적을 시작했으면 true (끝날 때 {@see untrack()} 할 책임이 호출자에게 있다)
     */
    public static function trackUnowned(string $key, ?\Closure $onFatal = null): bool
    {
        if (isset(self::$tracked[$key])) {
            return false;
        }

        self::$tracked[$key] = self::UNOWNED;
        if ($onFatal !== null) {
            self::$onFatal[$key] = $onFatal;
        }
        self::registerOnce();

        return true;
    }

    /**
     * 정상적으로 푼 잠금을 추적에서 뺍니다.
     *
     * @param  string  $key  잠금 키
     * @return void 반환값 없음
     */
    public static function untrack(string $key): void
    {
        unset(self::$tracked[$key], self::$onFatal[$key]);
    }

    /**
     * 추적 중인 잠금 (관측용).
     *
     * @return array<string, string> 키 => 소유자
     */
    public static function tracked(): array
    {
        return self::$tracked;
    }

    /**
     * 종료 처리 — 치명 오류로 끝났으면 추적 중인 잠금을 소유자 일치 시 풉니다.
     *
     * @param  array<string, mixed>|null  $lastError  마지막 오류 (null 이면 `error_get_last()`) — 테스트 주입용
     * @return int 실제로 푼 잠금 수
     */
    public static function handleFatalShutdown(?array $lastError = null): int
    {
        // 예비 메모리를 먼저 놓는다 — 메모리 고갈로 죽은 직후에는 로그 한 줄 쓸 자리도 없다.
        self::$reserve = null;

        $lastError ??= error_get_last();

        if (! is_array($lastError) || ! in_array((int) ($lastError['type'] ?? 0), self::FATAL_TYPES, true)) {
            return 0;
        }

        if (self::$tracked === []) {
            return 0;
        }

        self::reclaimHeadroom();

        $released = 0;
        foreach (self::$tracked as $key => $owner) {
            try {
                if ($owner === self::UNOWNED) {
                    Cache::lock($key)->forceRelease();
                    $released++;
                } elseif (Cache::restoreLock($key, $owner)->release()) {
                    $released++;
                }
            } catch (Throwable $e) {
                // 저장소에 닿지 못했다 — 유지 시간이 지나면 풀린다
                self::warn('치명 종료 후 작업 잠금 해제 실패', ['key' => $key, 'error' => $e->getMessage()]);
            }

            // 잠금을 풀었든 못 풀었든 마무리는 돌린다 — 그 작업은 어느 쪽이든 죽었다
            if (isset(self::$onFatal[$key])) {
                try {
                    (self::$onFatal[$key])();
                } catch (Throwable $e) {
                    self::warn('치명 종료 후 작업 마무리 실패', ['key' => $key, 'error' => $e->getMessage()]);
                }
            }
        }

        self::$tracked = [];
        self::$onFatal = [];

        if ($released > 0) {
            self::warn('치명 종료로 남을 뻔한 작업 잠금을 풀었습니다', [
                'released' => $released,
                'error' => (string) ($lastError['message'] ?? ''),
            ]);
        }

        return $released;
    }

    /**
     * 추적 상태를 비웁니다 (테스트 격리용).
     *
     * @return void 반환값 없음
     */
    public static function reset(): void
    {
        self::$tracked = [];
        self::$onFatal = [];
    }

    /**
     * 종료 함수를 프로세스당 한 번만 등록합니다.
     *
     * @return void 반환값 없음
     */
    private static function registerOnce(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;
        self::$reserve = str_repeat("\0", 256 * 1024);

        if (ExecutionEnvironment::hasFunction('register_shutdown_function')) {
            register_shutdown_function(static fn () => self::handleFatalShutdown());
        }
    }

    /**
     * 치명 종료 직후 해제·기록에 쓸 시간과 메모리를 다시 확보합니다.
     *
     * 시간: 제한이 없는 실행(명령줄)에는 걸지 않는다 — 걸면 없던 제한이 생긴다.
     * 메모리: 한도에 닿아 죽었으므로 현재 한도 위로 여유를 조금 연다(상향만).
     *
     * @return void 반환값 없음
     */
    private static function reclaimHeadroom(): void
    {
        if (ExecutionEnvironment::hasFunction('set_time_limit')
            && ExecutionEnvironment::hasFunction('ini_get')
            && (int) ini_get('max_execution_time') > 0) {
            @set_time_limit(30);
        }

        $limit = MemoryLimit::current();
        if ($limit !== null && $limit !== MemoryLimit::UNLIMITED) {
            MemoryLimit::raiseTo((string) ($limit + self::SHUTDOWN_HEADROOM_BYTES));
        }
    }

    /**
     * 경고를 남깁니다 — 로거가 이미 내려간 종료 단계에서도 던지지 않습니다.
     *
     * @param  string  $message  메시지
     * @param  array<string, mixed>  $context  문맥
     * @return void 반환값 없음
     */
    private static function warn(string $message, array $context): void
    {
        try {
            Log::warning($message, $context);
        } catch (Throwable) {
            // 기록 실패는 해제 결과에 영향을 주지 않는다
        }
    }
}
