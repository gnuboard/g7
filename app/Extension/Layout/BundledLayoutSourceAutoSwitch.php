<?php

namespace App\Extension\Layout;

use App\Extension\Support\LifecycleWarnings;
use App\Extension\Traits\ResolvesLayoutInstallSource;
use App\Support\ExecutionEnvironment;
use App\Support\LayoutCompileBudget;
use App\Support\MemoryLimit;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * 번들 확장의 레이아웃을 조건에 따라 `.g7.html` 컴파일 없이 짝 `.json` 으로 등록합니다 (7.2.3).
 *
 * 공유호스팅에서 확장 설치가 메모리 고갈로 죽을 때 제보자가 성공한 처방은 `LAYOUT_INSTALL_SOURCE=json` 이었다. 실측으로는
 * 메모리 이득이 작고(번들 관리자 템플릿 +50MB → +44MB) **시간 이득이 크다**(10.6초 → 1.5초) — 그래서 이 전환은 실행 시간
 * 초과 예방과 여유가 빠듯할 때의 보조 수단이고, 메모리의 본체 처방은 한도 확보와 보유 축소다({@see LayoutCompileBudget}).
 *
 * `json` 은 구조 강검증·lint·주석 보존 검사를 건너뛴다. 그래서 전환은 **번들 확장만** 한다 — 번들은
 * 출하 전에 같은 컴파일·검사를 통과했고, 짝 `.json` 은 그 산출이라 저장소 게이트(왕복 동기 시험)가 일치를 지킨다.
 * 「번들」의 판정 근거는 **바이트**다: 검증하는 디렉터리의 `.g7.html`·`.json` 이 전부 `_bundled` 원본과 같아야 한다.
 * 운영자가 고쳤거나, 다른 판으로 업데이트했거나, 남이 만든 확장이면 하나라도 다르거나 원본이 없어 전환하지 않는다.
 *
 * 전환 조건(모두):
 * 1. 설정이 `auto` 이고 운영자가 값을 명시하지 않았다 — `.env` 의 `LAYOUT_INSTALL_SOURCE`, CLI `--layout-source`.
 *    관리자 창의 「고급 설정」은 기본값 `auto` 를 늘 보내므로 `json` 을 고른 경우만 명시로 본다(그때는 이미 `json` 이다).
 * 2. 여유가 모자란다 — 한도를 올린 뒤에도 남은 메모리가 컴파일 예상치보다 작거나, 남은 실행 시간이 컴파일 예상 시간보다 짧다.
 * 3. 디렉터리가 번들 원본과 바이트까지 같고, 모든 `.g7.html` 에 짝 `.json` 이 있다.
 *
 * 결정은 작업 범위({@see LayoutCompileScope}) 안에서 디렉터리마다 한 번만 내린다 — 같은 작업의 검증과 등록이 서로 다른
 * 소스를 읽지 않게 한다. 전환 사실은 범위에 기록되어 업데이트 결과(`layout_source`·`layout_source_auto`)·활동 로그·수명주기
 * 경고로 나간다.
 */
final class BundledLayoutSourceAutoSwitch
{
    use ResolvesLayoutInstallSource;

    /** 사유 — 메모리 여유 부족 */
    public const REASON_MEMORY = 'memory';

    /** 사유 — 실행 시간 여유 부족 */
    public const REASON_TIME = 'time';

    /**
     * 마크업 1MB 당 컴파일 예상 시간(초) — 로컬 실측(번들 관리자 템플릿 마크업 3.4MB: 콜드 10.6초)을 올림한 값.
     * 공유호스팅 CPU 가 더 느릴 수 있어 넉넉히 잡는다(일찍 전환하는 쪽이 안전하다 — 번들만 대상이다).
     */
    public const SECONDS_PER_MARKUP_MB = 4.0;

    /**
     * 시험 주입용 여유 판정 — `fn (string $path): ?string`(사유 또는 null).
     *
     * @var (callable(string): ?string)|null
     */
    private static $shortageOverride = null;

    /**
     * 시험 주입용 번들 원본 루트 판정 — `fn (string $path): ?string`(대조할 원본 디렉터리 또는 null).
     *
     * @var (callable(string): ?string)|null
     */
    private static $bundledRootOverride = null;

    /**
     * 디렉터리의 설치 소스를 정합니다 — 작업 범위 안에서는 디렉터리마다 한 번.
     *
     * @param  string  $layoutsPath  레이아웃·조각 디렉터리
     * @return array{source: string, reason: string|null} 소스(`auto`|`json`)와 자동 전환 사유(전환하지 않았으면 null)
     */
    public static function settle(string $layoutsPath): array
    {
        return LayoutCompileScope::sourceDecision($layoutsPath, static fn (): array => self::decide($layoutsPath));
    }

    /**
     * 결정에 따라 콜백 동안만 설치 소스를 덮습니다 (자동 전환이 아니면 덮지 않는다).
     *
     * @template T
     *
     * @param  array{source: string, reason: string|null}  $decision  {@see settle()} 결과
     * @param  Closure(): T  $callback  실행할 검증·읽기
     * @return T 콜백 반환값
     */
    public static function apply(array $decision, Closure $callback): mixed
    {
        if ($decision['reason'] === null) {
            return $callback();
        }

        return LayoutInstallSourceScope::run('json', $callback);
    }

    /**
     * 자동 전환 여부를 판정합니다 (기억 없이).
     *
     * @param  string  $layoutsPath  레이아웃·조각 디렉터리
     * @return array{source: string, reason: string|null} 결정
     */
    public static function decide(string $layoutsPath): array
    {
        $configured = self::normalizeLayoutInstallSource(config('template.layout_markup.install_source'));

        if ($configured === 'json' || config('template.layout_markup.install_source_explicit') === true || ! is_dir($layoutsPath)) {
            return ['source' => $configured, 'reason' => null];
        }

        $reason = self::shortage($layoutsPath);

        if ($reason === null || ! self::isBundledCopyWithPairs($layoutsPath)) {
            return ['source' => 'auto', 'reason' => null];
        }

        LayoutCompileScope::recordSwitch($layoutsPath, $reason);

        // 운영자에게 보이는 안내 — 설치·업데이트·갱신 결과 창과 CLI 가 수명주기 안내로 싣는다(실패가 아니다).
        LifecycleWarnings::current()->notice('layout_source_auto', self::relative($layoutsPath), __('extensions.warnings.layout_source_auto_'.$reason));

        Log::notice('번들 확장 레이아웃을 짝 .json 으로 등록합니다 (여유 부족 — 컴파일 생략)', [
            'path' => self::relative($layoutsPath),
            'reason' => $reason,
            'memory_limit' => MemoryLimit::current(),
            'headroom' => MemoryLimit::headroom(),
        ]);

        return ['source' => 'json', 'reason' => $reason];
    }

    /**
     * 실행 결과에 실을 설치 소스 — 설정값과 이 작업에서 일어난 자동 전환을 함께 싣는다.
     *
     * 업데이트·갱신 결과의 `layout_source` 는 활동 로그가 읽는다. 전환이 있었으면 실제로 쓴 `json` 을 싣고, 전환한
     * 디렉터리와 사유를 `layout_source_auto` 로 덧붙인다(없으면 빈 배열).
     *
     * @param  string  $configured  설정·명령이 고른 소스 (`auto`|`json`)
     * @return array{layout_source: string, layout_source_auto: array<int, array{path: string, reason: string}>} 결과 칸
     */
    public static function resultFields(string $configured): array
    {
        $switches = LayoutCompileScope::switches();

        return [
            'layout_source' => $switches !== [] ? 'json' : $configured,
            'layout_source_auto' => $switches,
        ];
    }

    /**
     * 컴파일할 여유가 모자란지 판정합니다.
     *
     * @param  string  $layoutsPath  레이아웃·조각 디렉터리
     * @return string|null 모자라면 사유(`memory`·`time`), 넉넉하면 null
     */
    public static function shortage(string $layoutsPath): ?string
    {
        if (self::$shortageOverride !== null) {
            return (self::$shortageOverride)($layoutsPath);
        }

        // 한도부터 올린다 — 올려서 충분하면 전환하지 않는다(컴파일 경로가 기본이다).
        $budget = LayoutCompileBudget::assess($layoutsPath, 'auto');

        if ($budget['headroom'] !== null && $budget['headroom'] < $budget['needed']) {
            return self::REASON_MEMORY;
        }

        $remaining = self::remainingSeconds();

        if ($remaining !== null && $remaining < self::estimatedCompileSeconds($layoutsPath)) {
            return self::REASON_TIME;
        }

        return null;
    }

    /**
     * 디렉터리가 번들 원본과 바이트까지 같고 모든 `.g7.html` 에 짝 `.json` 이 있는지.
     *
     * @param  string  $layoutsPath  레이아웃·조각 디렉터리
     * @return bool 전환해도 되면 true
     */
    public static function isBundledCopyWithPairs(string $layoutsPath): bool
    {
        $bundledRoot = self::bundledCounterpart($layoutsPath);

        if ($bundledRoot === null || ! is_dir($bundledRoot)) {
            return false;
        }

        $base = rtrim(str_replace('\\', '/', $layoutsPath), '/');
        $sameDirectory = rtrim(str_replace('\\', '/', $bundledRoot), '/') === $base;
        $markupCount = 0;

        foreach (self::sourceFiles($layoutsPath) as $file) {
            $normalized = str_replace('\\', '/', $file);
            $relative = substr($normalized, strlen($base) + 1);
            $isMarkup = str_ends_with(strtolower($normalized), '.g7.html');

            if ($isMarkup) {
                $markupCount++;

                if (! is_file(substr($file, 0, -strlen('.g7.html')).'.json')) {
                    return false;
                }
            }

            if ($sameDirectory) {
                continue;
            }

            $original = $bundledRoot.'/'.$relative;

            if (! is_file($original) || filesize($original) !== filesize($file) || sha1_file($original) !== sha1_file($file)) {
                return false;
            }
        }

        // 마크업이 하나도 없으면 컴파일할 것도 없다 — 전환할 이유가 없다.
        return $markupCount > 0;
    }

    /**
     * 남은 실행 시간 (초) — 제한이 없으면 null.
     *
     * @return float|null 남은 초
     */
    public static function remainingSeconds(): ?float
    {
        // `ini_get` 은 호스팅 표준 차단 목록에 있다 — 읽을 수 없으면 제한을 모르는 것으로 본다(시간을 이유로 전환하지 않는다).
        if (! ExecutionEnvironment::hasFunction('ini_get')) {
            return null;
        }

        $max = (int) ini_get('max_execution_time');

        if ($max <= 0) {
            return null;
        }

        $started = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));

        return $max - (microtime(true) - $started);
    }

    /**
     * 디렉터리 마크업을 컴파일하는 데 걸릴 예상 시간 (초).
     *
     * @param  string  $layoutsPath  레이아웃·조각 디렉터리
     * @return float 예상 초
     */
    public static function estimatedCompileSeconds(string $layoutsPath): float
    {
        return LayoutCompileBudget::sourceBytes($layoutsPath, 'auto') / 1048576 * self::SECONDS_PER_MARKUP_MB;
    }

    /**
     * 여유 판정을 고정합니다 (시험 전용). null 이면 해제.
     *
     * @param  (callable(string): ?string)|null  $override  사유를 돌려주는 콜백
     * @return void 반환값 없음
     */
    public static function overrideShortageForTesting(?callable $override): void
    {
        self::$shortageOverride = $override;
    }

    /**
     * 대조할 번들 원본 디렉터리를 고정합니다 (시험 전용). null 이면 해제.
     *
     * @param  (callable(string): ?string)|null  $override  원본 디렉터리를 돌려주는 콜백
     * @return void 반환값 없음
     */
    public static function overrideBundledRootForTesting(?callable $override): void
    {
        self::$bundledRootOverride = $override;
    }

    /**
     * 활성 디렉터리에 대응하는 `_bundled` 원본 디렉터리 — `{modules|plugins|templates}/{id}/…` 만 대상이다.
     *
     * `_bundled` 안을 직접 검증하면 자기 자신이 원본이다. 그 밖의 경로(`_pending`·백업·임시 디렉터리)는 null.
     *
     * @param  string  $layoutsPath  검증하는 디렉터리
     * @return string|null 원본 디렉터리 (구분자 `/`)
     */
    private static function bundledCounterpart(string $layoutsPath): ?string
    {
        if (self::$bundledRootOverride !== null) {
            return (self::$bundledRootOverride)($layoutsPath);
        }

        $relative = self::relative($layoutsPath);
        $segments = explode('/', $relative);

        if (count($segments) < 2 || ! in_array($segments[0], ['modules', 'plugins', 'templates'], true)) {
            return null;
        }

        $base = rtrim(str_replace('\\', '/', base_path()), '/');

        if ($segments[1] === '_bundled') {
            return count($segments) >= 3 ? $base.'/'.$relative : null;
        }

        if (str_starts_with($segments[1], '_')) {
            return null;
        }

        return $base.'/'.$segments[0].'/_bundled/'.implode('/', array_slice($segments, 1));
    }

    /**
     * 디렉터리 아래의 레이아웃 소스 파일 (`.g7.html`·`.json`, 재귀).
     *
     * @param  string  $directory  디렉터리
     * @return \Generator<int, string> 파일 경로
     */
    private static function sourceFiles(string $directory): \Generator
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            $name = strtolower($file->getFilename());

            if ($file->isFile() && (str_ends_with($name, '.g7.html') || str_ends_with($name, '.json'))) {
                yield $file->getPathname();
            }
        }
    }

    /**
     * 저장소 루트 기준 상대 경로 (구분자 `/`).
     *
     * @param  string  $path  경로
     * @return string 상대 경로
     */
    private static function relative(string $path): string
    {
        $normalized = rtrim(str_replace('\\', '/', $path), '/');
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';

        return str_starts_with($normalized, $base) ? substr($normalized, strlen($base)) : $normalized;
    }
}
