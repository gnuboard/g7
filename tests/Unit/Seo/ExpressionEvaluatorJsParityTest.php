<?php

namespace Tests\Unit\Seo;

use App\Seo\ExpressionEvaluator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 봇 화면 식 평가기 — 브라우저 평가기와 같은 결과를 내는 공용 사례 시험 (공개 #168)
 *
 * `tests/Fixtures/seo/expression-parity-cases.json` 을 브라우저 시험
 * (`resources/js/core/template-engine/__tests__/SafeExpressionEvaluator.parity.test.ts`)과 함께 읽는다.
 * 기대값의 정본은 브라우저 평가기의 실행 결과다 — 브라우저 시험이 통과하는 사례 파일에 PHP 평가기를 맞춘다.
 *
 * 사례마다 두 가지를 본다.
 *  ① 값 경로(`evaluateRaw`)의 결과가 기대값과 같다(정수 값 float 은 int, NaN·Infinity 는 표식으로 정규화).
 *  ② 문자열 경로(`evaluate`)의 결과가 「①의 값을 글자로 바꾼 것」과 같다 — null 은 빈 글자, 배열·객체는 JSON,
 *     그 밖은 `String(값)`(브라우저 `DataBindingEngine.formatValue` 와 같은 규칙). 문자열 경로만의 문법 구현이
 *     따로 남아 두 경로가 갈라지는 것을 막는다.
 *
 * 트러블슈팅 `[case:backend-77]` 의 회귀 그물이다.
 *
 * @scenario-manifest tests/scenarios/seo-expression-parity.yaml
 */
class ExpressionEvaluatorJsParityTest extends TestCase
{
    /**
     * 공용 사례 파일을 읽습니다.
     *
     * @return array{context: array<string, mixed>, cases: array<int, array{group: string, expr: string, expected: mixed}>} 사례 묶음
     */
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/seo/expression-parity-cases.json'), true);
    }

    /**
     * 사례를 공급합니다.
     *
     * @return array<string, array{0: string, 1: mixed}> 사례 이름 → [식, 기대값]
     */
    public static function parityCases(): array
    {
        $out = [];
        foreach (self::fixture()['cases'] as $case) {
            $out['['.$case['group'].'] '.$case['expr']] = [$case['expr'], $case['expected']];
        }

        return $out;
    }

    /**
     * 값 경로의 결과가 브라우저 결과와 같습니다.
     *
     * @scenario case=parity_fixture_raw
     *
     * @effects raw_result_matches_browser
     *
     * @param  string  $expr  식
     * @param  mixed  $expected  브라우저 결과(사례 파일 표기)
     * @return void 없음
     */
    #[DataProvider('parityCases')]
    public function test_raw_result_matches_browser(string $expr, mixed $expected): void
    {
        $value = (new ExpressionEvaluator)->evaluateRaw('{{'.$expr.'}}', self::fixture()['context']);

        $this->assertSame($expected, self::normalize($value));
    }

    /**
     * 문자열 경로의 결과가 값 경로 결과를 글자로 바꾼 것과 같습니다.
     *
     * @scenario case=parity_fixture_string
     *
     * @effects string_path_equals_stringified_raw
     *
     * @param  string  $expr  식
     * @param  mixed  $expected  브라우저 결과(사례 파일 표기)
     * @return void 없음
     */
    #[DataProvider('parityCases')]
    public function test_string_path_equals_stringified_value(string $expr, mixed $expected): void
    {
        $text = (new ExpressionEvaluator)->evaluate('{{'.$expr.'}}', self::fixture()['context']);

        $this->assertSame(self::format($expected), $text);
    }

    /**
     * PHP 값을 사례 파일 표기로 바꿉니다 — 정수 값 float 은 int, NaN·Infinity 는 표식.
     *
     * @param  mixed  $value  평가 결과
     * @return mixed 사례 파일과 비교할 값
     */
    private static function normalize(mixed $value): mixed
    {
        if (is_float($value)) {
            if (is_nan($value)) {
                return ['$nan' => true];
            }
            if (is_infinite($value)) {
                return ['$inf' => $value > 0 ? 1 : -1];
            }

            return $value == (int) $value && abs($value) < PHP_INT_MAX ? (int) $value : $value;
        }

        if (is_array($value)) {
            return array_map([self::class, 'normalize'], $value);
        }

        return $value;
    }

    /**
     * 사례 파일 표기의 값을 브라우저가 글자 자리에 그리는 글자로 바꿉니다 (`formatValue` 규칙).
     *
     * @param  mixed  $value  사례 파일 표기의 값
     * @return string 글자
     */
    private static function format(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value === ['$nan' => true] => 'NaN',
            $value === ['$inf' => 1] => 'Infinity',
            $value === ['$inf' => -1] => '-Infinity',
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
    }
}
