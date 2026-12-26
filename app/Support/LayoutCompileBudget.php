<?php

namespace App\Support;

use App\Exceptions\LayoutMemoryBudgetException;
use App\Extension\Traits\ResolvesLayoutInstallSource;
use Illuminate\Support\Facades\Log;

/**
 * 레이아웃 검증·등록(마크업 컴파일 + 조각 펼치기) 직전의 메모리 예산 (7.2.3).
 *
 * 7.2.2 는 부팅 캐시 굽기 직전에만 한도를 512MB 로 올렸다({@see FreshAppBootBudget}). 그보다 무거운 레이아웃 등록(번들 관리자
 * 템플릿 한 번에 +50MB, 실측)은 한도를 올리지 않아, CLI 한도가 256MB 인 호스팅에서 운영자가 `-d memory_limit=` 를 손으로
 * 붙여야 설치가 됐다 — 같은 일을 하는 형제 경로가 가드를 공유하지 않는 비대칭이다. 규율은 그쪽을 그대로 옮긴다:
 *
 * - 한도는 올리기만 한다. 판독할 수 없으면 바꾸지 않는다. 올린 뒤 다시 읽어 실제로 적용됐는지 본다({@see MemoryLimit}).
 * - 못 올렸으면 관측값과 함께 경고 로그를 남긴다.
 * - 올리지 못했고 남은 메모리가 예상치보다 작으면 **컴파일을 시작하지 않고** 명확한 예외로 멈춘다 — 치명 종료는 잡히지 않아
 *   사유가 사라진다.
 *
 * 예상치는 읽을 소스 바이트에 실측 배율을 곱한다. 배율은 넉넉히 잡되 정상 설치를 막지 않게 정했다 — 막는 쪽으로 틀리면
 * 원래 되던 설치가 안 된다 — 한도가 작아도 설치는 동작해야 한다.
 */
final class LayoutCompileBudget
{
    /** 올릴 한도 — 캐시 굽기·인스톨러와 같은 값 */
    public const RAISE_TARGET = FreshAppBootBudget::RAISE_TARGET;

    /**
     * `auto`(마크업 컴파일) 소스 1바이트당 예상 메모리 (바이트).
     *
     * 7.2.3 실측(PHP 8.3.26, 번들 관리자 템플릿 마크업 3.4MB, 검증 1회): 수정 전 피크 +48MB(약 14배) → 수정 후 +28MB(약 8.2배).
     * 확장마다 조각 재사용 정도가 달라 약 1.2배 여유를 둬 10배로 둔다.
     */
    public const AUTO_BYTES_PER_SOURCE_BYTE = 10;

    /**
     * `json`(짝 `.json` 직접 등록) 소스 1바이트당 예상 메모리 (바이트) — 같은 실측에서 `.json` 9.6MB → 수정 후 피크 +24MB(약 2.5배),
     * 약 1.2배 여유를 둬 3배.
     */
    public const JSON_BYTES_PER_SOURCE_BYTE = 3;

    /** 예상치 하한 (바이트) — 작은 확장이라도 부팅 뒤 컴파일러·검증기 적재 몫이 있다 */
    public const FLOOR_BYTES = 8 * 1024 * 1024;

    /**
     * 시험 주입용 남은 메모리 측정 — `fn (): ?int`.
     *
     * @var (callable(): ?int)|null
     */
    private static $headroomProbe = null;

    /**
     * 경로별 「못 올림」 경고를 이미 남겼는지 — 같은 작업이 같은 디렉터리를 여러 번 검증해도 한 줄만 남긴다.
     *
     * @var array<string, true>
     */
    private static array $warned = [];

    /**
     * 한도를 올리고 여유를 잽니다 (예외 없이).
     *
     * @param  string  $layoutsPath  검증할 레이아웃·조각 디렉터리
     * @param  string  $source  설치 소스 (`auto`|`json`)
     * @return array{raise: string, limit: int|null, headroom: int|null, needed: int} 상향 결과·한도·남은 메모리(무제한·판독 불가면 null)·필요 추정
     */
    public static function assess(string $layoutsPath, string $source): array
    {
        $raise = MemoryLimit::raiseTo(self::RAISE_TARGET);
        $headroom = self::$headroomProbe !== null ? (self::$headroomProbe)() : MemoryLimit::headroom();

        return [
            'raise' => $raise,
            'limit' => MemoryLimit::current(),
            'headroom' => $headroom,
            'needed' => self::needed($layoutsPath, $source),
        ];
    }

    /**
     * 한도를 확보하고, 여유가 모자라면 명확한 예외로 멈춥니다.
     *
     * @param  string  $layoutsPath  검증할 레이아웃·조각 디렉터리
     * @param  string  $source  설치 소스 (`auto`|`json`)
     * @param  string  $identifier  확장 식별자 (문구용)
     * @return array{raise: string, limit: int|null, headroom: int|null, needed: int} {@see assess()} 결과
     *
     * @throws LayoutMemoryBudgetException 남은 메모리가 필요 추정보다 작을 때
     */
    public static function ensure(string $layoutsPath, string $source, string $identifier): array
    {
        $budget = self::assess($layoutsPath, $source);

        if ($budget['raise'] === MemoryLimit::RAISE_BLOCKED && ! isset(self::$warned[$layoutsPath])) {
            self::$warned[$layoutsPath] = true;

            Log::warning('레이아웃 등록 전 메모리 한도를 올리지 못했습니다 (호스팅 잠금 등)', [
                'identifier' => $identifier,
                'target' => self::RAISE_TARGET,
                'limit' => $budget['limit'],
                'headroom' => $budget['headroom'],
                'needed' => $budget['needed'],
            ]);
        }

        if ($budget['headroom'] !== null && $budget['headroom'] < $budget['needed']) {
            throw new LayoutMemoryBudgetException($identifier, $budget['limit'], $budget['headroom'], $budget['needed']);
        }

        return $budget;
    }

    /**
     * 필요 메모리 추정 (바이트).
     *
     * @param  string  $layoutsPath  레이아웃·조각 디렉터리
     * @param  string  $source  설치 소스 (`auto`|`json`)
     * @return int 바이트
     */
    public static function needed(string $layoutsPath, string $source): int
    {
        $factor = $source === 'json' ? self::JSON_BYTES_PER_SOURCE_BYTE : self::AUTO_BYTES_PER_SOURCE_BYTE;

        return max(self::FLOOR_BYTES, self::sourceBytes($layoutsPath, $source) * $factor);
    }

    /**
     * 그 소스 모드가 읽을 파일들의 바이트 합 (재귀).
     *
     * `auto` 는 `.g7.html` + 짝 없는 `.json`, `json` 은 `.json` + 짝 없는 `.g7.html` 이다 — 규약({@see ResolvesLayoutInstallSource})과 같다.
     *
     * @param  string  $layoutsPath  레이아웃·조각 디렉터리
     * @param  string  $source  설치 소스 (`auto`|`json`)
     * @return int 바이트 (디렉터리가 없으면 0)
     */
    public static function sourceBytes(string $layoutsPath, string $source): int
    {
        if (! is_dir($layoutsPath)) {
            return 0;
        }

        $markup = [];
        $json = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($layoutsPath, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $path = strtolower(str_replace('\\', '/', $file->getPathname()));

            if (str_ends_with($path, '.g7.html')) {
                $markup[substr($path, 0, -strlen('.g7.html'))] = (int) $file->getSize();
            } elseif (str_ends_with($path, '.json')) {
                $json[substr($path, 0, -strlen('.json'))] = (int) $file->getSize();
            }
        }

        [$primary, $secondary] = $source === 'json' ? [$json, $markup] : [$markup, $json];

        return array_sum($primary) + array_sum(array_diff_key($secondary, $primary));
    }

    /**
     * 남은 메모리 측정을 고정합니다 (시험 전용). null 이면 해제.
     *
     * @param  (callable(): ?int)|null  $probe  남은 바이트를 돌려주는 콜백
     * @return void 반환값 없음
     */
    public static function overrideHeadroomForTesting(?callable $probe): void
    {
        self::$headroomProbe = $probe;
    }

    /**
     * 상태를 비웁니다 (시험 격리용).
     *
     * @return void 반환값 없음
     */
    public static function reset(): void
    {
        self::$headroomProbe = null;
        self::$warned = [];
    }
}
