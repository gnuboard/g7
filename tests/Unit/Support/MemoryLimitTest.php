<?php

namespace Tests\Unit\Support;

use App\Support\MemoryLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MemoryLimit 판독·상향 규율
 *
 * 인스톨러 in-process 부팅의 규율을 코어로 옮긴 것이다 — 판독 불가면 무변경, 상향만, 재조회로 실적용 확인.
 */
class MemoryLimitTest extends TestCase
{
    private string|false $original;

    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록)를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->original = ini_get('memory_limit');
    }

    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록·임시 파일)를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        MemoryLimit::overrideApplyForTesting(null);

        if ($this->original !== false) {
            ini_set('memory_limit', $this->original);
        }

        parent::tearDown();
    }

    /**
     * ini 표기 → 바이트 표.
     *
     * @return array<string, array{0: string|null, 1: int|null}> 사례 이름 => [ini 표기, 기대 바이트]
     */
    public static function notations(): array
    {
        return [
            '512M' => ['512M', 512 * 1024 * 1024],
            '1G' => ['1G', 1024 ** 3],
            '131072K' => ['131072K', 131072 * 1024],
            '소문자 m' => ['256m', 256 * 1024 * 1024],
            // PHP 는 소수 단위를 정수 부분만 읽는다(「Invalid quantity "20.5M", interpreting as "20M"」 실측) — 판정이 실제 한도와 같아야 한다
            '소수 G' => ['1.5G', 1024 ** 3],
            '소수 M' => ['20.5M', 20 * 1024 * 1024],
            '바이트 정수' => ['134217728', 134217728],
            '무제한' => ['-1', -1],
            '그 밖의 음수' => ['-2', null],
            '빈값' => ['', null],
            'null' => [null, null],
            '문자' => ['abc', null],
            '알 수 없는 단위' => ['1x', null],
            '0' => ['0', 0],
        ];
    }

    /**
     * ini 크기 표기를 바이트로 해석한다.
     *
     * @scenario case=memory_limit_notation_table
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @param  string|null  $value  ini 표기
     * @param  int|null  $expected  기대 바이트
     * @return void 반환값 없음
     */
    #[Test]
    #[DataProvider('notations')]
    public function parses_ini_size_notation(?string $value, ?int $expected): void
    {
        $this->assertSame($expected, MemoryLimit::bytes($value));
    }

    /**
     * 상향만 하고 내리지 않는다.
     *
     * @scenario case=memory_limit_never_lowers
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function raise_never_lowers_the_limit(): void
    {
        ini_set('memory_limit', '1G');

        $this->assertSame(MemoryLimit::RAISE_UNCHANGED, MemoryLimit::raiseTo('512M'));
        $this->assertSame('1G', ini_get('memory_limit'));
    }

    /**
     * 무제한은 건드리지 않는다.
     *
     * @scenario case=memory_limit_unlimited_untouched
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function raise_leaves_unlimited_untouched(): void
    {
        ini_set('memory_limit', '-1');

        $this->assertSame(MemoryLimit::RAISE_UNCHANGED, MemoryLimit::raiseTo('512M'));
        $this->assertSame('-1', ini_get('memory_limit'));
    }

    /**
     * 상향 뒤 재조회로 실적용을 확인한다.
     *
     * @scenario case=memory_limit_raise_rereads
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function raise_applies_and_confirms_by_rereading(): void
    {
        ini_set('memory_limit', (string) (memory_get_usage(true) + 64 * 1024 * 1024));

        $this->assertSame(MemoryLimit::RAISE_RAISED, MemoryLimit::raiseTo('512M'));
        $this->assertSame(512 * 1024 * 1024, MemoryLimit::current());
    }

    /**
     * 적용했는데 다시 읽은 값이 목표에 못 미치면 `blocked` 다 — 호스팅이 값을 잠가 `ini_set` 이 조용히 실패한 경우.
     *
     * 이 판정이 없으면 한도가 오르지 않았는데도 「올랐다」고 보고해, 굽기 예산이 그 한도로 일회용 앱을 띄우다 치명
     * 종료한다. 잠긴 한도(`php_admin_value`)는 명령줄에서 만들 수 없어 적용 단계만 아무것도 하지 않게 바꿔 끼운다.
     *
     * @scenario case=memory_limit_raise_blocked_when_reread_falls_short
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function raise_reports_blocked_when_the_reread_value_falls_short(): void
    {
        $before = (string) (memory_get_usage(true) + 64 * 1024 * 1024);
        ini_set('memory_limit', $before);
        $applied = [];
        MemoryLimit::overrideApplyForTesting(static function (string $target) use (&$applied): void {
            $applied[] = $target;
        });

        $this->assertSame(MemoryLimit::RAISE_BLOCKED, MemoryLimit::raiseTo('512M'));
        $this->assertSame(['512M'], $applied, '적용을 시도하지 않고 판정했다 — 이 시험이 재조회 갈래에 닿지 않는다');
        $this->assertSame((int) $before, MemoryLimit::current());
    }

    /**
     * 해석 불가 목표는 시도하지 않는다.
     *
     * @scenario case=memory_limit_unreadable_target_skipped
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unreadable_target_is_not_attempted(): void
    {
        $before = ini_get('memory_limit');

        $this->assertSame(MemoryLimit::RAISE_UNKNOWN, MemoryLimit::raiseTo('lots'));
        $this->assertSame($before, ini_get('memory_limit'));
    }

    /**
     * 무제한이면 여유는 null 이고 설정 상한을 쓴다.
     *
     * @scenario case=memory_limit_unlimited_headroom_null
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function headroom_is_null_when_unlimited(): void
    {
        ini_set('memory_limit', '-1');

        $this->assertNull(MemoryLimit::headroom());
        $this->assertSame(1234, MemoryLimit::maxDecodablePixels(1234), '무제한이면 설정 상한을 그대로 쓴다.');
    }

    /**
     * 디코드 픽셀 상한은 남은 메모리의 절반을 픽셀당 5바이트로 나눈 값이다.
     *
     * @scenario case=memory_limit_decodable_pixels_formula
     *
     * @effects memory_limit_reads_and_raises_safely
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function decodable_pixels_use_half_of_the_headroom_at_five_bytes_per_pixel(): void
    {
        ini_set('memory_limit', (string) (memory_get_usage(true) + 100 * 1024 * 1024));

        // 실사용량(2MB 단위)이 호출 사이에 바뀔 수 있다 — 앞뒤로 잰 남은 메모리 사이에 있으면 같은 식이다.
        $before = MemoryLimit::headroom();
        $pixels = MemoryLimit::maxDecodablePixels(PHP_INT_MAX);
        $after = MemoryLimit::headroom();
        $this->assertNotNull($before);
        $this->assertNotNull($after);
        $this->assertGreaterThanOrEqual(intdiv(min($before, $after), 10), $pixels);
        $this->assertLessThanOrEqual(intdiv(max($before, $after), 10), $pixels);
        $this->assertSame(500, MemoryLimit::maxDecodablePixels(500), '설정 상한이 더 작으면 그 값을 쓴다.');
    }
}
