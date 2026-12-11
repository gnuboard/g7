<?php

namespace Tests\Unit\Extension\Vendor;

use App\Extension\Vendor\ComposerOutput;
use PHPUnit\Framework\TestCase;

/**
 * composer 실행 출력에서 실패 사유만 추리는 규칙을 잠급니다.
 *
 * 서버의 composer 가 PHP 보다 오래되면 실행할 때마다 `Deprecation Notice:` 가 수십 줄 나온다. 그대로 화면에
 * 실으면 실제 실패 사유(맨 끝 한두 줄)가 묻혀 운영자가 원인을 읽지 못한다 — 코어 업데이트 실패 화면 실사례.
 *
 * @scenario-manifest tests/scenarios/vendor-composer-failure-fallback.yaml
 */
class ComposerOutputTest extends TestCase
{
    /**
     * `Deprecation Notice:`·`Deprecated:` 줄을 걷어내고 실패 사유를 남깁니다.
     *
     * @scenario case=output_with_deprecation_noise
     *
     * @effects deprecation_noise_dropped_reason_kept
     *
     * @return void 반환값 없음
     */
    public function test_summarize_drops_deprecation_noise_and_keeps_reason(): void
    {
        $output = implode("\n", [
            'Deprecation Notice: Constant E_STRICT is deprecated in /usr/share/php/Composer/Util/Silencer.php:36',
            'Deprecation Notice: Composer\Pcre\Preg::replace(): Implicitly marking parameter $count as nullable is deprecated in /usr/share/php/Composer/Pcre/Preg.php:150',
            'PHP Deprecated:  Something old in /usr/share/php/x.php on line 3',
            'Deprecated: Something old in /usr/share/php/x.php on line 3',
            '',
            'In Factory.php line 703:',
            '',
            '  The HOME or COMPOSER_HOME environment variable must be set for composer to run correctly',
            '',
        ]);

        $summary = ComposerOutput::summarize($output);

        $this->assertStringNotContainsString('Deprecation Notice', $summary);
        $this->assertStringNotContainsString('Deprecated:', $summary);
        $this->assertStringContainsString('In Factory.php line 703:', $summary);
        $this->assertStringContainsString('The HOME or COMPOSER_HOME environment variable must be set', $summary);
    }

    /**
     * 사유가 길면 끝부분만 남깁니다(실패 사유는 출력의 끝에 온다).
     *
     * @scenario case=output_long
     *
     * @effects long_output_trimmed_to_tail
     *
     * @return void 반환값 없음
     */
    public function test_summarize_keeps_only_the_tail_of_long_output(): void
    {
        $lines = [];
        for ($i = 1; $i <= 100; $i++) {
            $lines[] = "line {$i}";
        }

        $summary = ComposerOutput::summarize(implode("\n", $lines), maxLines: 10);

        $this->assertStringNotContainsString('line 90'."\n", $summary."\n");
        $this->assertStringContainsString('line 91', $summary);
        $this->assertStringContainsString('line 100', $summary);
        $this->assertSame(10, count(explode("\n", $summary)));
    }

    /**
     * 걷어낼 줄뿐인 출력은 원문을 그대로 돌려줍니다 — 사유가 사라져 빈 화면이 되지 않게.
     *
     * @scenario case=output_noise_only
     *
     * @effects noise_only_output_returned_as_is
     *
     * @return void 반환값 없음
     */
    public function test_summarize_returns_original_when_only_noise(): void
    {
        $output = 'Deprecation Notice: only noise in /x.php:1';

        $this->assertSame($output, ComposerOutput::summarize($output));
    }
}
