<?php

namespace Tests\Feature\Layout;

use App\Support\LayoutMarkup\LayoutMarkupCompiler;
use App\Support\LayoutMarkup\LintWarning;
use App\Support\LayoutMarkup\MarkupCompileContextResolver;
use Tests\TestCase;

/**
 * 번들 레이아웃 전부의 lint 경고·컴파일 산출이 변환 경량화 전과 같다 (7.2.3 ⑤).
 *
 * 설치 경로는 버려지는 lint 를 더는 돌리지 않는다(`compileWithoutLint()`). 그 변경이 lint 를 쓰는 소비자(편집기·`layout:*` 명령)의
 * 경고를 바꾸면 안 되고, lint 를 건너뛴 산출 JSON 은 종전 `compile()` 산출과 같아야 한다. 기준 파일
 * `tests/Feature/Layout/fixtures/bundled-lint-baseline.json` 은 **수정 전 코드**(7.2.2 이후 HEAD)로 뽑은 989개 파일의 경고(코드·줄·칸·문구)와 산출 지문이다.
 *
 * 레이아웃을 고쳐 소스 지문이 달라진 파일은 비교에서 빼고 개수만 알린다 — 경고가 바뀌는 것이 정상인 변경이다. 기준을 다시 뽑으려면
 * `G7_REGEN_LINT_BASELINE=1` 로 이 시험을 돌린다(다시 뽑기는 변경이 lint 를 건드리지 않았음을 확인한 뒤에만).
 */
class BundledLintOutputParityTest extends TestCase
{
    // @scenario case=install_compile_skips_lint_same_json

    /**
     * 번들 `.g7.html` 의 lint 경고와 산출 지문이 기준과 같고, lint 를 건너뛴 산출도 같다.
     *
     * @scenario case=bundled_lint_output_unchanged
     *
     * @effects lint_consumers_see_identical_warnings
     *
     * @return void 반환값 없음
     */
    public function test_bundled_lint_output_matches_the_pre_change_baseline(): void
    {
        $this->app->setLocale('ko');
        $baselinePath = __DIR__.'/fixtures/bundled-lint-baseline.json';
        $current = $this->collect();

        if (getenv('G7_REGEN_LINT_BASELINE') === '1') {
            file_put_contents($baselinePath, json_encode(['generated_from' => 'regenerated', 'files' => $current], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }

        $baseline = json_decode((string) file_get_contents($baselinePath), true)['files'];
        $compared = 0;
        $changedSources = [];

        foreach ($baseline as $relative => $expected) {
            if (! isset($current[$relative]) || $current[$relative]['source_sha1'] !== $expected['source_sha1']) {
                $changedSources[] = $relative;

                continue;
            }

            $actual = $current[$relative];
            $compared++;

            $this->assertSame($expected['warnings'] ?? null, $actual['warnings'] ?? null, "{$relative}: lint 경고가 기준과 다르다");
            $this->assertSame($expected['json_sha1'] ?? null, $actual['json_sha1'] ?? null, "{$relative}: 컴파일 산출이 기준과 다르다");
            $this->assertSame($actual['json_sha1'] ?? null, $actual['json_sha1_without_lint'] ?? null, "{$relative}: lint 를 건너뛴 산출이 compile() 산출과 다르다");
        }

        $this->assertGreaterThan(count($baseline) / 2, $compared, sprintf(
            '기준과 비교한 파일이 %d/%d 뿐이다 — 레이아웃 변경이 많이 쌓였으면 lint 영향이 없음을 확인한 뒤 G7_REGEN_LINT_BASELINE=1 로 기준을 다시 뽑는다 (소스가 바뀐 파일 예: %s)',
            $compared,
            count($baseline),
            implode(', ', array_slice($changedSources, 0, 5))
        ));
    }

    /**
     * 번들 `.g7.html` 전부를 컴파일해 경고·산출 지문을 모읍니다.
     *
     * @return array<string, array<string, mixed>> 상대 경로 → 결과
     */
    private function collect(): array
    {
        $repo = str_replace('\\', '/', base_path());
        $files = [];

        foreach (['modules/_bundled', 'plugins/_bundled', 'templates/_bundled'] as $root) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($repo.'/'.$root, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());

                if (str_ends_with($path, '.g7.html') && preg_match('#/(node_modules|tests|__tests__|dist)/#', $path) !== 1) {
                    $files[] = substr($path, strlen($repo) + 1);
                }
            }
        }

        sort($files);
        $resolver = new MarkupCompileContextResolver;
        $result = [];

        foreach ($files as $relative) {
            $absolute = $repo.'/'.$relative;
            $source = (string) file_get_contents($absolute);
            $entry = ['source_sha1' => sha1($source)];

            try {
                $compiled = (new LayoutMarkupCompiler)->compile($source, $absolute, $resolver->installContextFor($absolute));
                $entry['json_sha1'] = self::fingerprint($compiled->json);
                $entry['warnings'] = array_map(static fn (LintWarning $warning): array => [
                    'code' => $warning->getCode()->value,
                    'line' => $warning->getLine(),
                    'column' => $warning->getColumn(),
                    'message' => str_replace($repo.'/', '', str_replace('\\', '/', $warning->toMessage())),
                ], $compiled->warnings);
                $entry['json_sha1_without_lint'] = self::fingerprint((new LayoutMarkupCompiler)->compileWithoutLint($source, $absolute, $resolver->installContextFor($absolute)));
            } catch (\Throwable $e) {
                $entry['error'] = get_class($e).': '.str_replace($repo, '', str_replace('\\', '/', $e->getMessage()));
            }

            $result[$relative] = $entry;
        }

        return $result;
    }

    /**
     * 산출 JSON 지문.
     *
     * @param  array<string, mixed>  $json  컴파일 산출 JSON
     * @return string 산출 JSON 문자열의 sha1 지문
     */
    private static function fingerprint(array $json): string
    {
        return sha1((string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
