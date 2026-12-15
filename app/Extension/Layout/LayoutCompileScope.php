<?php

namespace App\Extension\Layout;

use App\Extension\Helpers\ExtensionOperationLock;
use App\Extension\Traits\ValidatesLayoutFiles;
use App\Support\Filesystem\PathGuard;

/**
 * 레이아웃 마크업 컴파일 결과를 **작업 한 번 동안만** 기억하는 범위.
 *
 * 설치 한 번이 같은 파일을 여러 번 컴파일했다(7.2.3 실측, 번들 관리자 템플릿 `.g7.html` 229개):
 *
 * - 조각 파일은 레이아웃 목록 스캔에서 한 번(조각이라 버려짐), `<include>` 해석에서 또 한 번 — 두 경로의 캐시 키 모양이
 *   달라(구분자 `\` vs `/`) 서로를 못 알아봤다. 검증 1회에 컴파일 406번.
 * - 템플릿 설치는 같은 `layouts/` 를 검증(`validateLayouts`)과 등록(`registerLayouts`)에서 처음부터 다시 컴파일했고,
 *   오버라이드 등록은 모듈 디렉터리마다 또 컴파일했다.
 * - 조각 컴파일 결과는 정적 캐시에 상한 없이 남아 작업이 끝난 뒤에도 프로세스 내내 약 16MB 를 쥐었다.
 *
 * 이 범위는 키(정규화한 실제 경로 + mtime + 크기)로 컴파일 산출을 기억하고, **가장 바깥 범위가 닫힐 때 전부 놓는다**.
 * 파일이 작업 도중 바뀌면 mtime·크기가 달라져 새 키가 되므로 다시 컴파일한다 — 검증과 등록 사이에 파일이 바뀐 경우를
 * 지키던 「의도적 재검증」 의 목적은 그대로 지켜진다.
 *
 * 범위를 여는 곳은 둘이다: 확장 작업 잠금({@see ExtensionOperationLock}) 수명 — 설치·업데이트·활성화 한 번 전체,
 * 그리고 {@see ValidatesLayoutFiles::validateLayoutFiles()}·조각 정의 읽기 한 번 — 잠금 없이 도는 레이아웃 갱신·점검
 * 명령·백업 읽기. 둘은 겹쳐도 되고(깊이), 가장 바깥에서만 비운다.
 */
final class LayoutCompileScope
{
    /** 열린 범위 깊이 */
    private static int $depth = 0;

    /**
     * 컴파일 산출 (키 → JSON).
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $compiled = [];

    /**
     * 범위 안에서 디렉터리별로 한 번 정한 설치 소스 결정 (디렉터리 → 결정).
     *
     * @var array<string, array{source: string, reason: string|null}>
     */
    private static array $sourceDecisions = [];

    /**
     * 범위 안에서 이미 한 일 ({@see once()} 키 → true).
     *
     * @var array<string, true>
     */
    private static array $done = [];

    /**
     * 범위 안에서 일어난 번들 설치 소스 자동 전환 기록.
     *
     * @var array<int, array{path: string, reason: string}>
     */
    private static array $switches = [];

    /**
     * 시험 관측용 — 키별 실제 컴파일 횟수 (범위가 닫혀도 {@see resetForTesting()} 전까지 남는다).
     *
     * @var array<string, int>|null
     */
    private static ?array $compileCounts = null;

    /**
     * 범위를 엽니다.
     *
     * @return void 반환값 없음
     */
    public static function enter(): void
    {
        self::$depth++;
    }

    /**
     * 범위를 닫습니다 — 가장 바깥 범위면 기억한 산출·결정을 모두 놓습니다.
     *
     * @return void 반환값 없음
     */
    public static function leave(): void
    {
        if (self::$depth === 0) {
            return;
        }

        if (--self::$depth > 0) {
            return;
        }

        self::$compiled = [];
        self::$sourceDecisions = [];
        self::$done = [];
        self::$switches = [];
        // 확장 조각 읽기 캐시도 작업 단위로 놓는다 — 상한이 있어도 작업이 끝나면 쥘 이유가 없다.
        FragmentReadCache::flushCompiled();
    }

    /**
     * 범위를 연 채로 콜백을 실행합니다.
     *
     * @template T
     *
     * @param  callable(): T  $callback  실행할 작업
     * @return T 콜백 반환값
     */
    public static function run(callable $callback): mixed
    {
        self::enter();

        try {
            return $callback();
        } finally {
            self::leave();
        }
    }

    /**
     * 범위가 열려 있는지.
     *
     * @return bool 열려 있으면 true
     */
    public static function active(): bool
    {
        return self::$depth > 0;
    }

    /**
     * 파일 하나의 컴파일 산출을 범위 안에서 한 번만 만듭니다.
     *
     * 범위가 닫혀 있으면 기억하지 않고 그대로 컴파일한다. 컴파일 실패(예외)는 기억하지 않는다 — 다음 호출이 같은
     * 예외를 다시 받는다(오류 문구는 호출 경로마다 다르다).
     *
     * @param  string  $path  컴파일할 파일 경로
     * @param  callable(): array<string, mixed>  $compile  실제 컴파일
     * @return array<string, mixed> 컴파일 산출
     */
    public static function remember(string $path, callable $compile): array
    {
        $key = self::key($path);

        if (self::$depth > 0 && isset(self::$compiled[$key])) {
            return self::$compiled[$key];
        }

        $json = $compile();

        if (self::$compileCounts !== null) {
            self::$compileCounts[$key] = (self::$compileCounts[$key] ?? 0) + 1;
        }

        if (self::$depth > 0) {
            self::$compiled[$key] = $json;
        }

        return $json;
    }

    /**
     * 디렉터리의 설치 소스 결정을 범위 안에서 한 번만 내립니다 (범위 밖이면 매번 내린다).
     *
     * @param  string  $directory  레이아웃·조각 디렉터리
     * @param  callable(): array{source: string, reason: string|null}  $decide  결정
     * @return array{source: string, reason: string|null} 결정
     */
    public static function sourceDecision(string $directory, callable $decide): array
    {
        $key = self::directoryKey($directory);

        if (self::$depth > 0 && isset(self::$sourceDecisions[$key])) {
            return self::$sourceDecisions[$key];
        }

        $decision = $decide();

        if (self::$depth > 0) {
            self::$sourceDecisions[$key] = $decision;
        }

        return $decision;
    }

    /**
     * 디렉터리마다 한 번만 할 일을 범위 안에서 한 번만 합니다 (범위 밖이면 매번 한다).
     *
     * 메모리 예산 점검이 쓴다 — 같은 작업이 같은 디렉터리를 다시 검증할 때는 컴파일 산출을 기억에서 꺼내므로 새로 쓰는
     * 메모리가 거의 없다. 그때 남은 메모리를 처음 예상치와 다시 비교하면 이미 기억에 쓴 몫 때문에 멀쩡한 작업을 멈춘다.
     *
     * @param  string  $kind  할 일 종류
     * @param  string  $directory  디렉터리
     * @param  callable(): mixed  $callback  할 일
     * @return void 반환값 없음
     */
    public static function once(string $kind, string $directory, callable $callback): void
    {
        $key = $kind.'|'.self::directoryKey($directory);

        if (self::$depth > 0 && isset(self::$done[$key])) {
            return;
        }

        $callback();

        if (self::$depth > 0) {
            self::$done[$key] = true;
        }
    }

    /**
     * 자동 전환을 기록합니다 (같은 디렉터리는 한 번).
     *
     * @param  string  $directory  전환한 디렉터리
     * @param  string  $reason  사유 (`memory`·`time`)
     * @return void 반환값 없음
     */
    public static function recordSwitch(string $directory, string $reason): void
    {
        $relative = str_replace('\\', '/', $directory);
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';

        if (str_starts_with($relative, $base)) {
            $relative = substr($relative, strlen($base));
        }

        foreach (self::$switches as $switch) {
            if ($switch['path'] === $relative) {
                return;
            }
        }

        self::$switches[] = ['path' => $relative, 'reason' => $reason];
    }

    /**
     * 지금 범위에서 일어난 자동 전환 목록.
     *
     * @return array<int, array{path: string, reason: string}> 전환 목록
     */
    public static function switches(): array
    {
        return self::$switches;
    }

    /**
     * 기억 중인 컴파일 산출 수 (관측용).
     *
     * @return int 개수
     */
    public static function rememberedCount(): int
    {
        return count(self::$compiled);
    }

    /**
     * 키별 실제 컴파일 횟수 기록을 켭니다 (시험 전용).
     *
     * @return void 반환값 없음
     */
    public static function countCompilesForTesting(): void
    {
        self::$compileCounts = [];
    }

    /**
     * 키별 실제 컴파일 횟수 (시험 전용 — 켜지 않았으면 빈 배열).
     *
     * @return array<string, int> 키 → 횟수
     */
    public static function compileCounts(): array
    {
        return self::$compileCounts ?? [];
    }

    /**
     * 모든 상태를 처음으로 되돌립니다 (시험 격리용).
     *
     * @return void 반환값 없음
     */
    public static function resetForTesting(): void
    {
        self::$depth = 0;
        self::$compiled = [];
        self::$sourceDecisions = [];
        self::$done = [];
        self::$switches = [];
        self::$compileCounts = null;
    }

    /**
     * 파일 키 — 정규화한 실제 경로(구분자 `/`) + mtime + 크기.
     *
     * 레이아웃 목록 스캔은 OS 구분자 경로를, 조각 해석은 정규화한 경로를 넘긴다. 같은 파일이 같은 키가 되도록 여기서 맞춘다.
     *
     * @param  string  $path  파일 경로
     * @return string 키
     */
    private static function key(string $path): string
    {
        clearstatcache(true, $path);

        return self::directoryKey($path).'|'.(@filemtime($path) ?: 0).'|'.(@filesize($path) ?: 0);
    }

    /**
     * 경로 키 — 정규화한 실제 경로(구분자 `/`, 소문자 아님).
     *
     * @param  string  $path  경로
     * @return string 키
     */
    private static function directoryKey(string $path): string
    {
        return str_replace('\\', '/', PathGuard::resolve($path));
    }
}
