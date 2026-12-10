<?php

namespace Tests\Unit\Console;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * 명령줄 진행 막대의 첫 줄에 자리표시 글자(`%message%`)가 그대로 찍히지 않는다.
 *
 * 진행 막대 형식에 `%message%` 를 쓰고 문구를 넣기 전에 `start()` 를 부르면 첫 프레임에 자리표시가 그대로 나온다.
 * 명령 전체를 돌리지 않고 소스를 훑는다 — 형식에 `%message%` 를 쓰는 모든 명령이 시작 전에 문구를 넣는지 본다.
 */
class ProgressBarInitialMessageTest extends TestCase
{
    /**
     * 전제 — 문구를 넣지 않고 시작하면 자리표시가 그대로 찍히고, 먼저 넣으면 찍히지 않는다.
     *
     * @scenario case=bar_output_premise
     *
     * @effects unset_message_placeholder_is_printed_verbatim, message_set_before_start_hides_placeholder
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unset_message_placeholder_is_printed_verbatim_by_the_progress_bar(): void
    {
        $render = function (bool $setMessageFirst): string {
            $output = new BufferedOutput;
            $bar = new ProgressBar($output, 3);
            $bar->setFormat(' %current%/%max% [%bar%] %message%');
            if ($setMessageFirst) {
                $bar->setMessage('준비 중');
            }
            $bar->start();

            return $output->fetch();
        };

        $this->assertStringContainsString('%message%', $render(false));
        $this->assertStringNotContainsString('%message%', $render(true));
    }

    /**
     * `%message%` 형식을 쓰는 모든 명령은 `start()` 전에 `setMessage()` 를 부른다.
     *
     * @scenario case=command_source_scan
     *
     * @effects every_console_progress_bar_sets_message_before_start
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function every_console_progress_bar_sets_a_message_before_start(): void
    {
        $checked = 0;
        $offenders = [];

        foreach ((new Finder)->files()->in(app_path('Console'))->name('*.php') as $file) {
            $source = $file->getContents();
            if (! preg_match_all('/->setFormat\([^;]*%message%[^;]*\);/', $source, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($matches[0] as [$statement, $offset]) {
                $after = substr($source, $offset + strlen($statement));
                $startAt = strpos($after, '->start()');
                if ($startAt === false) {
                    continue;
                }
                $checked++;
                if (! str_contains(substr($after, 0, $startAt), '->setMessage(')) {
                    $offenders[] = $file->getRelativePathname();
                }
            }
        }

        $this->assertGreaterThanOrEqual(3, $checked, '검사한 진행 막대가 너무 적다 — 훑기가 빗나갔다');
        $this->assertSame([], $offenders, '문구를 넣기 전에 진행 막대를 시작하는 명령이 있다');
    }
}
