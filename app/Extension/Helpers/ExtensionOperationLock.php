<?php

namespace App\Extension\Helpers;

use App\CoreUpdate\BundledChildMarker;
use App\Exceptions\ExtensionOperationInProgressException;
use App\Exceptions\ExtensionOperationLockUnavailableException;
use App\Extension\Layout\LayoutCompileScope;
use App\Support\ConfigCacheHelper;
use App\Support\ExecutionEnvironment;
use App\Support\FatalSafeLockRegistry;
use App\Support\RouteCacheHelper;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * 같은 대상(확장·언어팩·코어)의 작업을 한 번에 하나만 수행하게 하는 원자적 잠금
 *
 * 상태 가드(ExtensionStatusGuard)는 status=updating 을 세운 뒤에야 막는다. 그 전 구간(업데이트 확인·백업)에 들어온 두 번째
 * 요청은 함께 통과해 업데이트가 두 번 수행됐다(공개 #138 실측 ② — 버튼 더블클릭). Manager 진입점에서 잠그므로 CLI·관리자 화면·
 * 일괄 업데이트가 같은 잠금을 공유한다. 7.1.5 부터 설치·활성화·비활성화·제거와 언어팩 작업, 코어 업데이트도 이 잠금을 쓴다.
 *
 * 잠금 저장소가 오류를 내면 작업을 시작하지 않는다(503). 7.1.4 까지는 잠금 없이 진행했는데(fail-open) 「재진입은 상태 가드가
 * 막는다」는 근거가 잠금 직후~`updating` 기록 사이 구간에서 성립하지 않아, 같은 확장의 업데이트가 동시에 여러 번 돌았다(공개 #161).
 *
 * 잡은 잠금은 이 객체가 사라질 때 풀린다 — 호출하는 메서드가 지역 변수로 들고 있으면 정상 반환이든 예외든 메서드를 빠져나가는
 * 순간 해제된다. 같은 프로세스가 이미 잡은 키를 다시 잡으면(Service 바깥 잠금 → 안쪽 Manager 진입점 등) 새로 잡지 않고 합류하며,
 * 가장 바깥 핸들이 사라질 때 실제로 풀린다.
 *
 * 오래 걸리는 작업은 {@see keepAlive()}·{@see wrapProgress()} 로 단계마다 유지 시간을 늘린다 — 10분이 넘는 업데이트가 잠금 만료로
 * 「멈춘 업데이트」로 오판되지 않게 한다.
 */
final class ExtensionOperationLock
{
    /**
     * 확장·언어팩 잠금 유지 시간(초). 프로세스가 죽어 해제하지 못해도 이 시간 뒤 풀린다. 진행 중에는 {@see keepAlive()} 가 늘린다.
     */
    public const LOCK_SECONDS = 600;

    /**
     * 코어 업데이트 잠금 키.
     */
    public const CORE_KEY = 'core-update';

    /**
     * 코어 업데이트 잠금 유지 시간(초).
     */
    public const CORE_LOCK_SECONDS = 1800;

    /**
     * 진행 콜백이 잠금을 늘리는 최소 간격(초) — 진행 콜백은 파일 단위로도 불리므로 매번 저장소를 건드리지 않는다.
     */
    public const HEARTBEAT_INTERVAL_SECONDS = 30;

    /**
     * 하트비트 정지 시간의 기준(초) — 운영 코드는 회수에 이 값을 쓰지 않는다. 시험이 「이만큼 멈춰도 시간만으로는
     * 회수하지 않는다」를 단언할 때 쓰는 기준값이다.
     *
     * 치명 오류는 종료 함수({@see FatalSafeLockRegistry})가 그 자리에서 풀지만, OS 가 프로세스를 신호로 죽이면(OOM kill·
     * 요청 시간 제한) 종료 함수도 돌지 않는다. 그 잠금은 유지 시간(600초)까지 모든 재시도를 409 로 막았다.
     *
     * 회수 근거는 시간이 아니라 **쥔 프로세스의 생사**다({@see reclaimIfAbandoned()}) — 같은 호스트에서 쥔 PID 가 사라졌으면
     * 바로 회수하고, 살아 있거나 확인할 수 없으면 회수하지 않는다(유지 시간 만료로 저절로 풀린다). 하트비트 정지 시간만으로
     * 회수하면 하트비트를 남기지 않고 수 분이 걸리는 설치·활성화(실측 최장 1,298초)를 살아 있는 채로 빼앗는다.
     */
    public const ABANDONED_AFTER_SECONDS = 300;

    /**
     * 이 프로세스가 잡은 잠금 — 같은 키를 다시 잡으면 합류한다.
     *
     * @var array<string, array{lock: Lock, depth: int}>
     */
    private static array $held = [];

    /**
     * 저장소 판정 불가를 이미 기록한 종류 — {@see isFree()} 가 목록 행마다 오류 로그를 쌓지 않게 한다.
     *
     * @var array<string, true>
     */
    private static array $loggedUnavailable = [];

    /**
     * 마지막으로 잠금을 늘린 시각(유닉스 초).
     */
    private ?int $lastKeepAliveAt = null;

    /**
     * refresh 미지원 경고를 이미 남겼는지.
     */
    private bool $refreshUnsupportedLogged = false;

    /**
     * 이 핸들이 캐시 재생성 묶기 구간을 열었는지 — 해제 때 한 번만 닫는다.
     */
    private bool $defersCacheRebuilds = false;

    /**
     * 이 핸들이 레이아웃 컴파일 기억 범위를 열었는지 — 해제 때 한 번만 닫는다.
     */
    private bool $opensCompileScope = false;

    /**
     * 잡은 잠금을 들고 있는 핸들을 만듭니다 — 이 객체가 사라질 때 잠금이 풀립니다(합류 핸들은 깊이만 줄인다).
     *
     * @param  string|null  $key  잡은 잠금 키 (해제 뒤 null)
     * @param  int  $seconds  잠금 유지 시간(초)
     */
    private function __construct(private ?string $key, private readonly int $seconds)
    {
        $this->lastKeepAliveAt = Carbon::now()->getTimestamp();

        // 확장 생명주기는 한 요청 안에서 라우트·config 캐시 재생성을 여러 번 요청한다(작업 본체·이벤트 리스너·오토로드
        // 갱신). 재생성마다 일회용 앱을 부팅하고 그 앱은 회수되지 않고 쌓이므로(회차마다 약 12MB, 실측) 128MB
        // 호스팅에서 토글 한 번이 500 으로 끝났다. 잠금을 쥔 동안의 요청을 모아 **잠금을 풀기 직전**(작업 바깥·잠금 안쪽)에
        // 한 번씩만 굽는다. 코어 업데이트는 단계마다 굽는 순서가 계약이라 묶지 않는다.
        if ($this->key !== self::CORE_KEY) {
            ConfigCacheHelper::beginDeferral();
            RouteCacheHelper::beginDeferral();
            $this->defersCacheRebuilds = true;

            // 같은 작업이 같은 레이아웃 파일을 여러 번 컴파일하지 않게 작업 동안만 산출을 기억한다 — 검증과 등록, 레이아웃 목록 스캔과
            // 조각 해석이 산출을 나눠 쓰고, 잠금을 풀 때 전부 놓는다({@see LayoutCompileScope}). 코어 업데이트는 번들 확장 여럿을 한 잠금
            // 안에서 갱신하므로 열지 않는다 — 기억이 확장 수만큼 쌓인다. 그 안의 검증은 호출마다 자기 범위를 연다.
            LayoutCompileScope::enter();
            $this->opensCompileScope = true;
        }
    }

    /**
     * 잠금 키를 반환합니다.
     *
     * 문자열은 7.1.4 와 같다 — 업그레이드 과도기에 옛 코드 프로세스와 새 코드 프로세스가 같은 키로 서로를 막는다.
     *
     * @param  string  $type  대상 종류 (module|plugin|template|language_pack)
     * @param  string  $identifier  대상 식별자
     * @return string 잠금 키
     */
    public static function key(string $type, string $identifier): string
    {
        return "extension-update:{$type}:{$identifier}";
    }

    /**
     * 잠금을 잡습니다. 돌려받은 객체를 지역 변수로 들고 있는 동안 잠금이 유지됩니다.
     *
     * @param  string  $type  대상 종류 (module|plugin|template|language_pack)
     * @param  string  $identifier  대상 식별자
     * @param  string  $operation  작업 (install|activate|deactivate|uninstall|update) — 거절 문구를 가른다
     * @return self 잠금 보유 객체
     *
     * @throws ExtensionOperationInProgressException 같은 대상의 작업이 이미 진행 중일 때 (409)
     * @throws ExtensionOperationLockUnavailableException 잠금 저장소가 오류를 낼 때 (503)
     */
    public static function acquire(string $type, string $identifier, string $operation = 'update'): self
    {
        return self::acquireKey(self::key($type, $identifier), self::LOCK_SECONDS, $type, $identifier, $operation);
    }

    /**
     * 코어 업데이트 잠금을 잡습니다.
     *
     * @return self 잠금 보유 객체
     *
     * @throws ExtensionOperationInProgressException 다른 코어 업데이트가 진행 중일 때
     * @throws ExtensionOperationLockUnavailableException 잠금 저장소가 오류를 낼 때
     */
    public static function acquireCore(): self
    {
        return self::acquireKey(self::CORE_KEY, self::CORE_LOCK_SECONDS, 'core', 'core', 'update');
    }

    /**
     * 키로 잠금을 잡습니다 — 이 프로세스가 이미 잡은 키면 합류합니다.
     *
     * @param  string  $key  잠금 키
     * @param  int  $seconds  잠금 유지 시간(초)
     * @param  string  $type  대상 종류 (문구·로그용)
     * @param  string  $identifier  대상 식별자 (문구·로그용)
     * @param  string  $operation  작업 (문구·로그용)
     * @return self 잠금 보유 객체
     *
     * @throws ExtensionOperationInProgressException 잠금을 다른 프로세스가 들고 있을 때
     * @throws ExtensionOperationLockUnavailableException 잠금 저장소가 오류를 낼 때
     */
    private static function acquireKey(string $key, int $seconds, string $type, string $identifier, string $operation): self
    {
        if (isset(self::$held[$key])) {
            self::$held[$key]['depth']++;

            return new self($key, $seconds);
        }

        try {
            $lock = Cache::lock($key, $seconds);
            $acquired = $lock->get();
        } catch (Throwable $e) {
            Log::error('확장 작업 잠금 저장소 오류 — 작업을 시작하지 않습니다', [
                'type' => $type,
                'identifier' => $identifier,
                'operation' => $operation,
                'error' => $e->getMessage(),
            ]);

            throw new ExtensionOperationLockUnavailableException($type, $identifier, $operation);
        }

        // 거절당했으면 쥔 프로세스가 아직 살아 있는지 하트비트로 본다 — 멈췄으면 그 소유자로만 풀고 한 번 더 잡는다.
        if (! $acquired && self::reclaimIfAbandoned($key)) {
            try {
                $acquired = $lock->get();
            } catch (Throwable) {
                $acquired = false;
            }
        }

        if (! $acquired) {
            throw new ExtensionOperationInProgressException($type, $identifier, $operation);
        }

        self::$held[$key] = ['lock' => $lock, 'depth' => 1];

        // 치명 종료(메모리 고갈 등)로 소멸자가 돌지 못해도 종료 함수가 소유자 일치 시 푼다.
        FatalSafeLockRegistry::trackLock($lock, $key);
        self::writeHeartbeat($key, (string) $lock->owner(), $seconds, $operation);

        // 코어 업데이트의 번들 항목 자식이면 소유자를 표식에 적는다 — 이 프로세스가 결과 없이 죽으면 부모가 그 소유자로만 푼다.
        try {
            BundledChildMarker::noteLock($key, (string) $lock->owner());
        } catch (Throwable) {
            // 기록 실패는 잠금 동작과 무관하다 — 부모는 소유자 기록 없이 정리한다
        }

        return new self($key, $seconds);
    }

    /**
     * 잠금이 비어 있는지 저장소에만 물어봅니다(이 프로세스의 보유 기록은 보지 않는다). 예외를 던지지 않습니다.
     *
     * 잡았다가 바로 푼다. 저장소가 오류를 내면 판정할 수 없다(null) — 목록 화면이 깨지지 않게 하고, 고착 정리는 하지 않는다.
     *
     * @param  string  $type  대상 종류 (module|plugin|template|language_pack)
     * @param  string  $identifier  대상 식별자
     * @return bool|null true 비어 있음 / false 다른 프로세스가 보유 중 / null 판정 불가(저장소 오류)
     */
    public static function isFree(string $type, string $identifier): ?bool
    {
        try {
            $key = self::key($type, $identifier);
            $lock = Cache::lock($key, 5);
            // 하트비트가 멈춘 잠금은 먼저 회수한다 — 고착 판정(`StuckUpdateRecovery`)이 유지 시간 만료를 기다리지 않게 한다.
            if (! $lock->get() && (! self::reclaimIfAbandoned($key) || ! $lock->get())) {
                return false;
            }
            $lock->release();

            return true;
        } catch (Throwable $e) {
            if (! isset(self::$loggedUnavailable[$type])) {
                self::$loggedUnavailable[$type] = true;
                Log::error('확장 작업 잠금 저장소 오류 — 진행 중 여부를 판정할 수 없어 멈춘 업데이트로 보지 않습니다', [
                    'type' => $type,
                    'identifier' => $identifier,
                    'error' => $e->getMessage(),
                ]);
            }

            return null;
        }
    }

    /**
     * 죽은 것을 확인한 프로세스가 남긴 잠금을 **그 소유자일 때만** 풉니다 — 그새 다른 작업이 잡았으면 소유자가 달라 그대로 둔다.
     *
     * @param  string  $key  잠금 키
     * @param  string  $owner  죽은 프로세스가 잡았던 소유자 토큰
     * @return bool 풀었으면 true (소유자가 다르거나 이미 비었거나 저장소 오류면 false)
     */
    public static function releaseAbandonedKey(string $key, string $owner): bool
    {
        try {
            return (bool) Cache::restoreLock($key, $owner)->release();
        } catch (Throwable $e) {
            Log::warning('죽은 작업이 남긴 작업 잠금을 풀지 못했습니다 — 유지 시간이 지나면 풀립니다', ['key' => $key, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * 잠금 유지 시간을 늘립니다(하트비트). 마지막 실행 뒤 {@see HEARTBEAT_INTERVAL_SECONDS} 가 지나지 않았으면 아무것도 하지 않습니다.
     *
     * 늘리기에 실패하면(만료·`cache:clear` 로 잠금이 사라짐) 같은 잠금으로 다시 잡는다. 그래도 실패하면 오류 로그만 남기고 계속한다 —
     * 업데이트 도중 중단은 롤백을 일으켜 더 위험하고, 멈춘 업데이트 오판은 `$touch`(행 `updated_at` 갱신)가 막는다.
     *
     * @param  \Closure|null  $touch  늘린 뒤 실행할 일 (예: 확장 행 `updated_at` 갱신) — 예외는 삼키고 기록한다
     * @param  bool  $force  간격과 무관하게 지금 늘린다 (스텝 경계·캐시 비우기 직후)
     * @return void 반환값 없음
     */
    public function keepAlive(?\Closure $touch = null, bool $force = false): void
    {
        $now = Carbon::now()->getTimestamp();
        if (! $force && $this->lastKeepAliveAt !== null && $now - $this->lastKeepAliveAt < self::HEARTBEAT_INTERVAL_SECONDS) {
            return;
        }
        $this->lastKeepAliveAt = $now;

        $lock = $this->key !== null ? (self::$held[$this->key]['lock'] ?? null) : null;
        if ($lock !== null) {
            $this->refreshLock($lock);
            self::writeHeartbeat((string) $this->key, (string) $lock->owner(), $this->seconds);
        }

        if ($touch !== null) {
            try {
                $touch();
            } catch (Throwable $e) {
                Log::error('확장 작업 하트비트 기록 실패 — 작업은 계속합니다', ['key' => $this->key, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * 진행 콜백을 감싸 부를 때마다 잠금을 늘리게 합니다(간격 제한 적용).
     *
     * @param  \Closure|null  $onProgress  원래 진행 콜백
     * @param  \Closure|null  $touch  늘린 뒤 실행할 일 (예: 확장 행 `updated_at` 갱신)
     * @return \Closure 감싼 진행 콜백 (인자를 그대로 넘긴다)
     */
    public function wrapProgress(?\Closure $onProgress, ?\Closure $touch = null): \Closure
    {
        return function (...$args) use ($onProgress, $touch) {
            $this->keepAlive($touch);

            return $onProgress !== null ? $onProgress(...$args) : null;
        };
    }

    /**
     * 잠금 유지 시간을 늘리고, 이미 잃었으면 다시 잡습니다.
     *
     * @param  Lock  $lock  이 프로세스가 잡은 잠금
     * @return void 반환값 없음
     */
    private function refreshLock(Lock $lock): void
    {
        try {
            if (! method_exists($lock, 'refresh')) {
                throw new RuntimeException('refresh unsupported');
            }
            if ($lock->refresh($this->seconds)) {
                return;
            }
        } catch (RuntimeException $e) {
            // refresh 를 지원하지 않는 범용 잠금(CacheLock 등) — 유지 시간은 처음 잡은 그대로 둔다
            if (! $this->refreshUnsupportedLogged) {
                $this->refreshUnsupportedLogged = true;
                Log::warning('작업 잠금 저장소가 잠금 연장을 지원하지 않습니다 — 처음 잡은 유지 시간을 따릅니다', ['key' => $this->key, 'error' => $e->getMessage()]);
            }

            return;
        } catch (Throwable $e) {
            Log::error('작업 잠금 연장 중 저장소 오류 — 작업은 계속합니다', ['key' => $this->key, 'error' => $e->getMessage()]);

            return;
        }

        // 잠금이 사라졌다(만료·캐시 비우기) — 같은 소유자로 다시 잡는다
        try {
            if ($lock->get()) {
                return;
            }
        } catch (Throwable $e) {
            Log::error('작업 잠금 재획득 중 저장소 오류 — 작업은 계속합니다', ['key' => $this->key, 'error' => $e->getMessage()]);

            return;
        }

        Log::error('작업 잠금을 잃었습니다 — 다른 프로세스가 같은 대상을 잡았을 수 있습니다. 작업은 계속합니다', ['key' => $this->key]);
    }

    /**
     * 잠금을 풉니다. 여러 번 불러도 한 번만 풉니다. 합류 핸들은 깊이만 줄이고, 깊이가 0 이 될 때 실제로 풉니다.
     *
     * @return void 반환값 없음
     */
    public function release(): void
    {
        $key = $this->key;
        $this->key = null;

        // 컴파일 기억부터 놓는다 — 굽기(일회용 앱 부팅)가 쓸 메모리를 먼저 돌려준다.
        $this->closeCompileScope();

        // 모아 둔 캐시 재생성은 잠금을 풀기 **전에** 굽는다 — 잠금 보호 안에서 끝나야 다음 작업이 반쯤 바뀐 상태를 굽지 않는다.
        $this->flushDeferredCacheRebuilds();

        if ($key === null || ! isset(self::$held[$key])) {
            return;
        }

        if (--self::$held[$key]['depth'] > 0) {
            return;
        }

        $lock = self::$held[$key]['lock'];
        unset(self::$held[$key]);
        FatalSafeLockRegistry::untrack($key);

        try {
            $lock->release();
        } catch (Throwable $e) {
            Log::warning('확장 작업 잠금을 풀지 못했습니다 — 유지 시간이 지나면 풀립니다', ['key' => $key, 'error' => $e->getMessage()]);
        }

        self::forgetHeartbeat($key);
    }

    /**
     * 잠금 하트비트 기록 키.
     *
     * @param  string  $key  잠금 키
     * @return string 기록 키
     */
    public static function heartbeatKey(string $key): string
    {
        return $key.':heartbeat';
    }

    /**
     * 잠금 하트비트 기록 파일 경로.
     *
     * 데이터 캐시가 아니라 파일에 둔다 — 잠금은 `cache:clear` 를 견디도록 설계돼 있는데(file 드라이버의 잠금 폴더 분리) 하트비트가
     * 데이터 캐시에 있으면 `cache:clear` 한 번에 회수 근거만 사라져 잠금이 유지 시간까지 남는다. 여러 서버가 잠금 저장소를 공유하면
     * 다른 서버는 이 파일을 보지 못해 회수하지 않는다(안전한 쪽 — 유지 시간 만료로 풀린다).
     *
     * @param  string  $key  잠금 키
     * @return string 절대 경로
     */
    public static function heartbeatPath(string $key): string
    {
        return storage_path('app/operation-locks/'.sha1(self::heartbeatKey($key)).'.json');
    }

    /**
     * 하트비트 기록을 읽습니다.
     *
     * @param  string  $key  잠금 키
     * @return array{owner: string, at: int, pid: int, host: string|null, operation: string}|null 기록 (없거나 깨졌으면 null — PID 미기록은 0, 작업 미기록은 `update`)
     */
    public static function readHeartbeat(string $key): ?array
    {
        $path = self::heartbeatPath($key);

        if (! is_file($path)) {
            return null;
        }

        $beat = json_decode((string) @file_get_contents($path), true);

        if (! is_array($beat) || ! is_string($beat['owner'] ?? null) || ! is_int($beat['at'] ?? null) || ($beat['key'] ?? null) !== $key) {
            return null;
        }

        return [
            'owner' => $beat['owner'],
            'at' => $beat['at'],
            'pid' => is_int($beat['pid'] ?? null) ? $beat['pid'] : 0,
            'host' => is_string($beat['host'] ?? null) ? $beat['host'] : null,
            'operation' => is_string($beat['operation'] ?? null) ? $beat['operation'] : 'update',
        ];
    }

    /**
     * 하트비트를 남긴 프로세스가 살아 있는지 — 같은 호스트에서 PID 로만 판정한다.
     *
     * @param  array{pid: int, host: string|null}  $beat  하트비트 기록
     * @return bool|null 살아 있으면 true, 사라졌으면 false, 판정할 수 없으면 null (다른 호스트·PID 미기록·조회 불가)
     */
    private static function holderAlive(array $beat): ?bool
    {
        $host = self::hostName();

        if ($beat['pid'] <= 0 || $host === null || $beat['host'] !== $host) {
            return null;
        }

        return BundledChildMarker::pidAlive($beat['pid']);
    }

    /**
     * 이 호스트의 이름 (함수가 막혔으면 null).
     *
     * @return string|null 호스트 이름
     */
    private static function hostName(): ?string
    {
        if (! ExecutionEnvironment::hasFunction('gethostname')) {
            return null;
        }

        $name = @gethostname();

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * 쥔 프로세스가 사라진 잠금을 그 소유자로만 풉니다 — 같은 호스트에서 기록된 PID 가 없어졌다는 근거가 있을 때만.
     *
     * 근거는 하트비트 기록(소유자·PID·호스트)이다. 기록이 없거나(옛 판 프로세스·저장소 비움), 쥔 프로세스가 살아 있거나,
     * 확인할 수 없으면 아무것도 하지 않는다(유지 시간 만료로 풀린다). 해제는 `restoreLock($key, $owner)` — 그새 다른
     * 프로세스가 잡았으면 소유자가 달라 풀리지 않는다.
     *
     * @param  string  $key  잠금 키
     * @return bool 회수했으면 true
     */
    public static function reclaimIfAbandoned(string $key): bool
    {
        $beat = self::readHeartbeat($key);

        if ($beat === null) {
            return false;
        }

        $silentFor = Carbon::now()->getTimestamp() - $beat['at'];

        // 1순위 근거: 쥔 프로세스가 살아 있는지 OS 에 묻는다(같은 호스트일 때만). 살아 있으면 절대 회수하지 않는다 —
        // PID 가 다른 프로세스에 재사용됐어도 「살아 있음」으로 보여 회수하지 않는 쪽(안전한 쪽)으로 기운다.
        $alive = self::holderAlive($beat);
        if ($alive === true) {
            return false;
        }

        // 프로세스를 확인할 수 없으면(다른 호스트·PID 미기록·조회 불가) 시간만으로는 어떤 작업도 회수하지 않는다. 업데이트는
        // 한 단계(composer 설치 등)가, 설치·활성화도 하트비트 없이 수 분을 넘긴다(실측: 알림 플러그인 활성화 별도 프로세스
        // 203초, 같은 프로세스 경합 시 1,298초). 살아 있는 작업의 잠금을 빼앗아 같은 작업이 겹쳐 도는 쪽이 유지 시간
        // 만료(자동)를 기다리는 쪽보다 위험하다.
        if ($alive === null) {
            return false;
        }

        if (! self::releaseAbandonedKey($key, $beat['owner'])) {
            Log::warning('하트비트가 멈춘 작업 잠금을 회수하지 못했습니다 — 유지 시간이 지나면 풀립니다', [
                'key' => $key,
                'silent_seconds' => $silentFor,
            ]);

            return false;
        }

        self::forgetHeartbeat($key);
        Log::warning('하트비트가 멈춘 작업 잠금을 회수했습니다 — 쥔 프로세스가 기록 없이 끝났습니다(강제 종료 추정)', [
            'key' => $key,
            'silent_seconds' => $silentFor,
        ]);

        return true;
    }

    /**
     * 하트비트(소유자·시각)를 남깁니다. 실패해도 잠금 동작에는 영향이 없습니다.
     *
     * @param  string  $key  잠금 키
     * @param  string  $owner  소유자 토큰
     * @param  int  $seconds  잠금 유지 시간(초) — 기록도 그만큼만 산다
     * @param  string|null  $operation  작업 (install|activate|deactivate|uninstall|update — null 이면 처음 적은 값)
     * @return void 반환값 없음
     */
    private static function writeHeartbeat(string $key, string $owner, int $seconds, ?string $operation = null): void
    {
        // 갱신(keepAlive)은 작업 이름을 모른다 — 처음 잡을 때 적은 값을 이어 쓴다.
        $operation ??= self::readHeartbeat($key)['operation'] ?? 'update';

        if ($owner === '') {
            return;
        }

        $path = self::heartbeatPath($key);
        $dir = dirname($path);

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        // 기록 실패는 무시한다 — 그 잠금은 회수 대상이 되지 않을 뿐이다(유지 시간 만료로 풀린다). 같은 폴더 임시 파일 → rename 으로
        // 바꿔 끼워, 회수 판정이 반쯤 쓰인 기록을 읽지 않게 한다.
        $pid = ExecutionEnvironment::hasFunction('getmypid') ? (int) getmypid() : 0;
        $temp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        $payload = (string) json_encode([
            'key' => $key,
            'owner' => $owner,
            'at' => Carbon::now()->getTimestamp(),
            'ttl' => $seconds,
            // 회수 판정의 1순위 근거 — 같은 호스트에서 이 PID 가 사라졌으면 쥔 프로세스는 죽었다.
            'pid' => $pid,
            'host' => self::hostName(),
            'operation' => $operation,
        ]);

        if (@file_put_contents($temp, $payload) === false || ! @rename($temp, $path)) {
            @unlink($temp);
        }
    }

    /**
     * 하트비트 기록을 지웁니다.
     *
     * @param  string  $key  잠금 키
     * @return void 반환값 없음
     */
    private static function forgetHeartbeat(string $key): void
    {
        // 남아도 해롭지 않다 — 다음 잠금이 덮어쓰고, 회수는 소유자가 일치할 때만 푼다.
        @unlink(self::heartbeatPath($key));
    }

    /**
     * 이 핸들이 연 레이아웃 컴파일 기억 범위를 닫습니다. 여러 번 불러도 한 번만 닫습니다.
     *
     * @return void 반환값 없음
     */
    private function closeCompileScope(): void
    {
        if (! $this->opensCompileScope) {
            return;
        }
        $this->opensCompileScope = false;

        LayoutCompileScope::leave();
    }

    /**
     * 이 핸들이 연 캐시 재생성 묶기 구간을 닫습니다(가장 바깥이면 그때 한 번 굽는다). 여러 번 불러도 한 번만 닫습니다.
     *
     * 굽기 실패는 잠금 해제를 막지 않는다 — 두 헬퍼가 실패를 기록하고 낡은 캐시를 지운다.
     *
     * @return void 반환값 없음
     */
    private function flushDeferredCacheRebuilds(): void
    {
        if (! $this->defersCacheRebuilds) {
            return;
        }
        $this->defersCacheRebuilds = false;

        // config 먼저 — 라우트 굽기의 일회용 앱이 새 config 로 부팅하게 한다(코어 업데이트 Step 11 과 같은 순서).
        try {
            ConfigCacheHelper::endDeferral();
        } catch (Throwable $e) {
            Log::warning('작업 잠금 해제 전 config 캐시 재생성 실패', ['error' => $e->getMessage()]);
        }

        try {
            RouteCacheHelper::endDeferral();
        } catch (Throwable $e) {
            Log::warning('작업 잠금 해제 전 라우트 캐시 재생성 실패', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 객체가 사라질 때(메서드를 빠져나갈 때) 잠금을 풉니다.
     */
    public function __destruct()
    {
        $this->release();
    }
}
