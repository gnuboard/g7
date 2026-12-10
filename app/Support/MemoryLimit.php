<?php

namespace App\Support;

/**
 * PHP `memory_limit` 판독·여유 계산·상향의 단일 지점.
 *
 * 메모리 한도를 다루는 코드가 여러 곳에 흩어져 있었고 규칙이 서로 달랐다 — 썸네일 생성은
 * 원본 픽셀을 남은 메모리 안에서만 여는 가드를 갖고 있었지만 같은 엔진을 부르는 업로드 축소는
 * 그 가드를 공유하지 않아, 작은 바이트·큰 픽셀 이미지 하나가 공유호스팅 프로세스를 치명 종료시켰다.
 * 규율은 웹 인스톨러의 in-process 부팅(`installerBootLaravelForInProcess()`)을 그대로 옮긴다:
 *
 * - 판독할 수 없으면(함수 차단·해석 불가) 아무것도 바꾸지 않는다 — 근거 없는 변경은 하향일 수 있다.
 * - 상향만 한다. 무제한(-1)이면 건드리지 않는다.
 * - 상향 뒤 다시 읽어 실제로 적용됐는지 확인한다 — 호스팅이 값을 잠그면 `ini_set` 은 조용히 실패한다.
 *
 * `ini_get`·`ini_set` 은 호스팅 표준 차단 목록에 있으므로 반드시 `ExecutionEnvironment::hasFunction()`
 * 으로 가드한다(PHP 8 은 차단 함수를 함수 테이블에서 지워 `@` 로도 막을 수 없다).
 */
final class MemoryLimit
{
    /** 무제한 표기 */
    public const UNLIMITED = -1;

    /** 상향 결과 — 이미 충분하거나 무제한이라 바꾸지 않음 */
    public const RAISE_UNCHANGED = 'unchanged';

    /** 상향 결과 — 목표 이상으로 실제 적용됨 */
    public const RAISE_RAISED = 'raised';

    /** 상향 결과 — 시도했지만 재조회 값이 목표에 못 미침(차단·잠금) */
    public const RAISE_BLOCKED = 'blocked';

    /** 상향 결과 — 현재 한도를 읽을 수 없어 시도하지 않음 */
    public const RAISE_UNKNOWN = 'unknown';

    /**
     * 테스트 주입용 한도 적용 — `fn (string $target): void`. 호스팅이 값을 잠가(`php_admin_value`) `ini_set` 이 조용히
     * 실패하는 상황은 명령줄에서 만들 수 없어, 적용 단계만 바꿔 끼워 재조회 갈래를 잰다.
     *
     * @var (callable(string): void)|null
     */
    private static $applyOverride = null;

    /**
     * php.ini 크기 표기(`512M`·`1G`·`131072K`·`-1`)를 바이트로 바꾼다.
     *
     * @param  string|null  $value  ini 표기 값
     * @return int|null 바이트 수 (무제한은 -1, 해석 불가·빈값은 null)
     */
    public static function bytes(?string $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^-?\d+$/', $value) === 1) {
            $bytes = (int) $value;

            // 음수는 -1 만 의미가 있다(무제한). 그 밖의 음수는 해석 불가로 본다.
            if ($bytes < 0) {
                return $bytes === self::UNLIMITED ? self::UNLIMITED : null;
            }

            return $bytes;
        }

        // 소수(`20.5M`)는 PHP 가 정수 부분만 적용한다(「interpreting as "20M"」) — 판정도 실제 한도와 같게 정수 부분만 읽는다.
        if (preg_match('/^(\d+)(?:\.\d+)?\s*([KMGkmg])$/', $value, $m) !== 1) {
            return null;
        }

        $multiplier = match (strtolower($m[2])) {
            'k' => 1024,
            'm' => 1024 ** 2,
            default => 1024 ** 3,
        };

        return (int) $m[1] * $multiplier;
    }

    /**
     * 현재 `memory_limit` (바이트).
     *
     * @return int|null 바이트 수 (무제한은 -1, 판독 불가는 null)
     */
    public static function current(): ?int
    {
        if (! ExecutionEnvironment::hasFunction('ini_get')) {
            return null;
        }

        $raw = ini_get('memory_limit');

        if ($raw === false) {
            return null;
        }

        $bytes = self::bytes((string) $raw);

        // 0 은 PHP 가 사실상 할당을 거부하는 값이다 — 판정 근거로 쓰지 않는다.
        return $bytes === 0 ? null : $bytes;
    }

    /**
     * 한도까지 남은 메모리 (바이트).
     *
     * @return int|null 남은 바이트 (무제한·판독 불가면 null — 호출자는 「제약 없음/모름」으로 다룬다)
     */
    public static function headroom(): ?int
    {
        $limit = self::current();

        if ($limit === null || $limit === self::UNLIMITED) {
            return null;
        }

        return max(0, $limit - memory_get_usage(true));
    }

    /**
     * 한도를 목표값까지 올린다 (상향만).
     *
     * @param  string  $target  목표 ini 표기 (예: `512M`)
     * @return string self::RAISE_* 중 하나
     */
    public static function raiseTo(string $target): string
    {
        $targetBytes = self::bytes($target);
        $current = self::current();

        if ($targetBytes === null || $targetBytes <= 0 || $current === null) {
            return self::RAISE_UNKNOWN;
        }

        if ($current === self::UNLIMITED || $current >= $targetBytes) {
            return self::RAISE_UNCHANGED;
        }

        if (! ExecutionEnvironment::hasFunction('ini_set')) {
            return self::RAISE_BLOCKED;
        }

        if (self::$applyOverride !== null) {
            (self::$applyOverride)($target);
        } else {
            @ini_set('memory_limit', $target);
        }

        $applied = self::current();

        return $applied === self::UNLIMITED || ($applied !== null && $applied >= $targetBytes)
            ? self::RAISE_RAISED
            : self::RAISE_BLOCKED;
    }

    /**
     * 한도 적용 단계를 바꿔 끼웁니다 (테스트 전용). null 이면 해제.
     *
     * @param  (callable(string): void)|null  $apply  적용 콜백 — 목표 표기(`512M`)를 받는다
     * @return void 반환값 없음
     */
    public static function overrideApplyForTesting(?callable $apply): void
    {
        self::$applyOverride = $apply;
    }

    /**
     * 남은 메모리 안에서 안전하게 디코드할 수 있는 원본 픽셀 수 상한.
     *
     * GD 트루컬러는 픽셀당 약 4~5바이트를 쓰고(6000×6000 원본에 약 150MB 실측), 축소 대상 캔버스가
     * 동시에 살아 있다. 그래서 남은 메모리의 **절반**을 픽셀당 5바이트로 나눈 값까지만 연다 —
     * 썸네일 생성기가 쓰던 식 그대로다(두 경로가 같은 상한을 공유해야 한쪽만 터지는 일이 없다).
     *
     * @param  int  $configured  설정 상한 (픽셀 수)
     * @return int 픽셀 수 상한 (최소 1)
     */
    public static function maxDecodablePixels(int $configured): int
    {
        $configured = max(1, $configured);
        $headroom = self::headroom();

        if ($headroom === null) {
            return $configured;
        }

        return max(1, min($configured, intdiv($headroom, 2 * 5)));
    }
}
