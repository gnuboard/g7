<?php

namespace Tests\Unit\Routing;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * 횟수 제한이 좁은 라우트는 자기 접두사를 가져야 한다.
 *
 * 접두사 없는 `throttle:N,1` 은 경로와 무관하게 회원(비로그인은 IP) 하나로 횟수를 센다. 화면을 여는 요청(600/분)이 올린 횟수가
 * 좁은 상한을 앞질러, 게시판 화면 몇 개를 본 회원의 글쓰기 본문 미디어와 쇼핑몰을 둘러본 구매자의 결제 요청이 429 로 막혔다 (7.2.3).
 */
class BundledThrottlePrefixTest extends TestCase
{
    /**
     * 분당 600회보다 좁은 제한에는 접두사가 있다.
     *
     * @scenario route=narrow_throttle
     *
     * @effects narrow_throttle_has_own_counter
     *
     * @return void 없음
     */
    public function test_narrow_throttles_have_their_own_prefix(): void
    {
        $root = dirname(__DIR__, 3);
        $files = (new Finder)->files()->name('*.php')->in(array_filter([
            $root.'/routes',
            ...glob($root.'/modules/_bundled/*/src/routes') ?: [],
            ...glob($root.'/plugins/_bundled/*/src/routes') ?: [],
        ], 'is_dir'));

        $shared = [];
        foreach ($files as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                if (preg_match('#^\s*(//|\*|/\*)#', $line)) {
                    continue;
                }
                if (preg_match('/[\'"]throttle:(\d+),\d+[\'"]/', $line, $m) && (int) $m[1] < 600) {
                    $shared[] = $file->getRelativePathname().':'.($number + 1).' '.$m[0].' ('.$file->getPath().')';
                }
            }
        }

        $this->assertSame([], $shared, "접두사가 없어 다른 화면 요청과 횟수를 함께 세는 제한입니다:\n".implode("\n", $shared));
    }
}
