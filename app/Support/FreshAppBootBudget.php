<?php

namespace App\Support;

use App\Execution\CommandRunnerResolver;
use App\Execution\Exceptions\CommandExecutionException;
use App\Execution\ExecutionMode;
use App\Execution\SubprocessCommandRunner;
use Throwable;

/**
 * 부팅 캐시(라우트·config)를 **이 프로세스 안에서** 구워도 되는지 판정하는 메모리 예산.
 *
 * `route:cache`·`config:cache` 는 새 Application 을 부팅한다. 그 일회용 앱은 굽고 나도 회수되지 않고 이 프로세스에
 * 남는다 — 1차 약 20MB, 이후 회차마다 약 12MB 씩 쌓인다(로컬 실측: 부팅 68MB → 1회 88MB → 4회 124MB → 12회
 * 214MB, `unset`·`gc_collect_cycles`·컨테이너 복원 뒤에도 회수 0). 128MB 호스팅에서 확장 토글 한 번이 그 자리에서
 * 치명 종료했고, 치명 종료는 잡히지 않는다.
 *
 * 판정 순서:
 * 1. 한도를 512MB 까지 올린다(인스톨러와 같은 값, 상향만) — 안전망이다. 제보 ② 는 바로 그 512MB 에서 터졌다.
 * 2. 올린 뒤에도 「남은 메모리 < 이번 부팅 예상 비용 + 여유」면 이 프로세스에서 굽지 않는다.
 * 3. 실행 모드가 별도 프로세스(subprocess)면 자식 프로세스(`-d memory_limit=512M`)에서 굽는다 — 일회용 앱이 자식과 함께 사라진다.
 * 4. 둘 다 안 되면 굽지 않고 낡은 캐시만 지운다(호출부). 다음 요청은 비캐시로 정확하게 부팅하고, 관리자 화면이 경고한다.
 */
final class FreshAppBootBudget
{
    /** 이 프로세스에서 굽기 — 종전 경로 */
    public const IN_PROCESS = 'inprocess';

    /** 자식 프로세스에서 굽기 */
    public const SUBPROCESS = 'subprocess';

    /** 굽지 않기 (낡은 캐시만 지움) */
    public const SKIP = 'skip';

    /** 굽기 직전 올릴 한도 — 인스톨러 in-process 부팅·서브프로세스 `-d` 와 같은 값 */
    public const RAISE_TARGET = '512M';

    /** 일회용 앱 1회차 비용 (바이트) — 로컬 실측 +20MB (1차 부팅 68MB → 88MB) */
    public const FIRST_BOOT_BYTES = 20 * 1024 * 1024;

    /** 일회용 앱 2회차 이후 비용 (바이트) — 로컬 실측 회차마다 +12MB */
    public const LATER_BOOT_BYTES = 12 * 1024 * 1024;

    /** 예상 비용 위에 남겨 둘 여유 (바이트) — 굽기 뒤 응답 직렬화·로그·캐시 파일 문자열(라우트 캐시 약 1.5MB) 몫 */
    public const SAFETY_BYTES = 32 * 1024 * 1024;

    /** 이 프로세스에서 이미 구운 횟수 (일회용 앱 누적 수) */
    private static int $inProcessBoots = 0;

    /**
     * 테스트 주입용 판정 재정의 — `fn (): array{decision: string, reason: string}`.
     *
     * @var (callable(): array{decision: string, reason: string})|null
     */
    private static $override = null;

    /**
     * 테스트 주입용 남은 메모리 측정 — `fn (): ?int`. 실제 사용량을 한도 가까이 끌어올리지 않고 여유 부족 갈래를 잰다.
     *
     * @var (callable(): ?int)|null
     */
    private static $headroomProbe = null;

    /**
     * 이번 굽기를 어디서 할지 판정합니다.
     *
     * @return array{decision: string, reason: string, headroom: int|null, needed: int, raise: string} 판정과 근거
     */
    public static function decide(): array
    {
        if (self::$override !== null) {
            return (self::$override)() + ['headroom' => null, 'needed' => self::nextBootCost(), 'raise' => MemoryLimit::RAISE_UNKNOWN];
        }

        $raise = MemoryLimit::raiseTo(self::RAISE_TARGET);
        $headroom = self::$headroomProbe !== null ? (self::$headroomProbe)() : MemoryLimit::headroom();
        $needed = self::nextBootCost() + self::reserveBytes();

        // 무제한·판독 불가 — 제약이 없거나 알 수 없다. 종전 경로를 지킨다(근거 없이 굽기를 포기하지 않는다).
        if ($headroom === null || $headroom >= $needed) {
            return ['decision' => self::IN_PROCESS, 'reason' => 'headroom', 'headroom' => $headroom, 'needed' => $needed, 'raise' => $raise];
        }

        if (self::subprocessAvailable()) {
            return ['decision' => self::SUBPROCESS, 'reason' => 'insufficient_memory', 'headroom' => $headroom, 'needed' => $needed, 'raise' => $raise];
        }

        return ['decision' => self::SKIP, 'reason' => 'insufficient_memory', 'headroom' => $headroom, 'needed' => $needed, 'raise' => $raise];
    }

    /**
     * 이번 일회용 앱 부팅의 예상 비용 (바이트) — 1회차 20MB, 이후 12MB.
     *
     * @return int 바이트
     */
    public static function nextBootCost(): int
    {
        return self::$inProcessBoots === 0 ? self::FIRST_BOOT_BYTES : self::LATER_BOOT_BYTES;
    }

    /**
     * 굽기 뒤에도 남겨 둘 여유 (바이트) — `SAFETY_BYTES` 와 한도의 4분의 1 중 큰 쪽.
     *
     * 굽기만 따지면 32MB 면 되지만, 굽기는 작업(확장 켜기·템플릿 설치)의 **끝**에 오고 같은 프로세스가 다음 작업을 이어 할 수
     * 있다. 실측(512MB 한 프로세스에서 확장 47개 연속 설치·활성화): 32MB 만 남기면 이 프로세스에서 굽기가 한도 근처까지
     * 이어져(사용량 482MB) 굽기는 별도 프로세스로 넘어갔지만, 다음 템플릿 설치가 레이아웃 컴파일에 쓸 자리(+20~60MB)가 없어
     * 치명 종료했다. 한도의 4분의 1을 남기면 512MB 에서는 128MB, 128MB 에서는 32MB 다.
     *
     * @param  int|null  $limit  기준 한도 (바이트, null 이면 지금 프로세스의 한도)
     * @return int 바이트
     */
    public static function reserveBytes(?int $limit = null): int
    {
        $limit ??= MemoryLimit::current();

        if ($limit === null || $limit <= 0) {
            return self::SAFETY_BYTES;
        }

        return max(self::SAFETY_BYTES, intdiv($limit, 4));
    }

    /**
     * 이 프로세스에서 한 번 구웠음을 기록합니다 (일회용 앱 1개가 남았다).
     *
     * @return void 반환값 없음
     */
    public static function recordInProcessBoot(): void
    {
        self::$inProcessBoots++;
    }

    /**
     * 이 프로세스에서 구운 횟수 (관측용).
     *
     * @return int 횟수
     */
    public static function inProcessBoots(): int
    {
        return self::$inProcessBoots;
    }

    /**
     * 자식 프로세스에서 Artisan 굽기 명령을 실행합니다 — 한도를 512MB 로 지정하고 부모의 env 를 물려준다.
     *
     * 부모가 `AtomicBootstrapCache` 로 돌려 둔 임시 출력 경로(`APP_ROUTES_CACHE`·`APP_CONFIG_CACHE`)가 env 로 자식에게
     * 넘어가야 한다 — 빠뜨리면 자식이 실제 캐시 파일을 덮어써 바꿔 끼우기의 원자성이 깨진다. 상속 env 는
     * `SubprocessCommandRunner::inheritedEnvironment()`(getenv + `$_ENV`)라 그 값을 담는다.
     *
     * @param  string  $command  Artisan 명령 (`route:cache`·`config:cache`)
     * @return void 반환값 없음
     *
     * @throws CommandExecutionException 자식이 실패로 끝났을 때 (호출부가 낡은 캐시를 지우고 경고 표식을 남긴다)
     */
    public static function runInChild(string $command): void
    {
        $resolver = app(CommandRunnerResolver::class);
        $runner = $resolver->resolve(ExecutionMode::Subprocess);
        $binary = $runner instanceof SubprocessCommandRunner ? $runner->phpBinary() : null;

        $result = (new SubprocessCommandRunner($binary, ['memory_limit' => self::RAISE_TARGET]))->run($command);

        if ($result->exitCode !== 0) {
            throw new CommandExecutionException('exceptions.execution.child_failed', [
                'command' => $command,
                'code' => (string) $result->exitCode,
                'output' => mb_substr(trim($result->output), -500),
            ]);
        }
    }

    /**
     * 판정을 고정합니다 (테스트 전용). null 이면 해제.
     *
     * @param  (callable(): array{decision: string, reason: string})|null  $override  판정 콜백
     * @return void 반환값 없음
     */
    public static function overrideForTesting(?callable $override): void
    {
        self::$override = $override;
    }

    /**
     * 상태를 비웁니다 (테스트 격리용).
     *
     * @return void 반환값 없음
     */
    public static function reset(): void
    {
        self::$inProcessBoots = 0;
        self::$override = null;
        self::$headroomProbe = null;
    }

    /**
     * 남은 메모리 측정을 고정합니다 (테스트 전용). null 이면 해제.
     *
     * @param  (callable(): ?int)|null  $probe  남은 바이트를 돌려주는 콜백
     * @return void 반환값 없음
     */
    public static function overrideHeadroomForTesting(?callable $probe): void
    {
        self::$headroomProbe = $probe;
    }

    /**
     * 별도 프로세스로 구울 수 있는 환경인지 — 실행 모드 해석기가 subprocess 를 고르고 `proc_open` 이 살아 있어야 한다.
     *
     * 해석기는 `proc_open` 이 막힌 호스팅에서 스스로 in-process 로 떨어진다. 판정 실패는 불가로 본다.
     *
     * @return bool 가능하면 true
     */
    private static function subprocessAvailable(): bool
    {
        if (! ExecutionEnvironment::hasFunction('proc_open')) {
            return false;
        }

        try {
            return app(CommandRunnerResolver::class)->resolveMode() === ExecutionMode::Subprocess;
        } catch (Throwable) {
            return false;
        }
    }
}
