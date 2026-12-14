<?php

namespace Tests\Unit\Seo;

use App\Seo\ExpressionDiagnostics;
use App\Seo\ExpressionEvaluator;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * 봇 화면 식 평가기 — 식 하나의 계산 오류를 그 값에만 가둔다 (공개 #168, 7.2.3)
 *
 * 평가기의 공개 진입점(`evaluate()` 의 바인딩 하나, `evaluateRaw()` 의 단일 바인딩)이 식을 계산하다 오류가 나면 그
 * 바인딩만 빈 값(문자열 경로 `''`, 값 경로 null)으로 두고 진단 한 건을 남긴다. 종전에는 예외가 호출부로 번져
 * 봇 본문 전체·봇 화면 전체·편집기 미리보기(500)가 함께 무너졌다.
 *
 * 실패하는 식은 `'a'.repeat(-1)` 이다 — 브라우저도 RangeError 를 내는 식이다.
 *
 * @scenario-manifest tests/scenarios/seo-evaluation-error-containment.yaml
 */
class ExpressionEvaluationErrorContainmentTest extends TestCase
{
    private ExpressionEvaluator $evaluator;

    /**
     * 평가기와 빈 진단 수집기를 준비합니다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->evaluator = new ExpressionEvaluator;
        $this->evaluator->pullDiagnostics();
    }

    /**
     * 문자열 경로는 실패한 바인딩만 빈 글자로 두고 앞뒤 글자·다른 바인딩을 그대로 냅니다.
     *
     * @scenario case=string_path_binding
     *
     * @effects failing_binding_renders_empty_string
     *
     * @return void 없음
     */
    public function test_string_path_empties_only_the_failing_binding(): void
    {
        $result = $this->evaluator->evaluate("앞{{'a'.repeat(-1)}}뒤 / {{name}}", ['name' => 'hello']);

        $this->assertSame('앞뒤 / hello', $result);
    }

    /**
     * 값 경로는 실패한 단일 바인딩을 null 로 돌려줍니다.
     *
     * @scenario case=value_path_binding
     *
     * @effects failing_binding_returns_null
     *
     * @return void 없음
     */
    public function test_value_path_returns_null(): void
    {
        $this->assertNull($this->evaluator->evaluateRaw("{{'a'.repeat(-1)}}", []));
    }

    /**
     * 진단 한 건이 `{source, expression, message, exception_class}` 로 쌓이고, 꺼내면 비워집니다.
     *
     * @scenario case=diagnostic_record
     *
     * @effects diagnostic_recorded_once_per_source_and_expression
     *
     * @return void 없음
     */
    public function test_pull_diagnostics_returns_one_entry_then_empties(): void
    {
        $this->evaluator->withSource('structured_data.name', fn () => $this->evaluator->evaluate("{{'a'.repeat(-1)}}", []));

        $diagnostics = $this->evaluator->pullDiagnostics();

        $this->assertCount(1, $diagnostics);
        $this->assertSame('structured_data.name', $diagnostics[0]['source']);
        $this->assertSame("{{'a'.repeat(-1)}}", $diagnostics[0]['expression']);
        $this->assertNotSame('', $diagnostics[0]['message']);
        $this->assertSame(\ValueError::class, $diagnostics[0]['exception_class']);
        $this->assertSame([], $this->evaluator->pullDiagnostics());
    }

    /**
     * 같은 자리의 같은 식을 두 번 계산해도 진단은 한 건이고, 다른 자리면 따로 쌓입니다.
     *
     * @scenario case=diagnostic_record
     *
     * @effects diagnostic_recorded_once_per_source_and_expression
     *
     * @return void 없음
     */
    public function test_same_expression_is_recorded_once_per_source(): void
    {
        $this->evaluator->withSource('vars.a', function () {
            $this->evaluator->evaluate("{{'a'.repeat(-1)}}", []);
            $this->evaluator->evaluateRaw("{{'a'.repeat(-1)}}", []);
        });
        $this->evaluator->withSource('vars.b', fn () => $this->evaluator->evaluate("{{'a'.repeat(-1)}}", []));

        $sources = array_column($this->evaluator->pullDiagnostics(), 'source');

        $this->assertSame(['vars.a', 'vars.b'], $sources);
    }

    /**
     * `withSource()` 가 끝나면 이전 이름표로 되돌아갑니다 (중첩 포함, 예외가 나도).
     *
     * @scenario case=source_scope
     *
     * @effects source_label_restored_after_scope
     *
     * @return void 없음
     */
    public function test_with_source_restores_previous_label(): void
    {
        $this->evaluator->withSource('outer', function () {
            $this->evaluator->withSource('inner', fn () => $this->evaluator->evaluate("{{'a'.repeat(-1)}}", []));
            $this->evaluator->evaluate("{{'b'.repeat(-1)}}", []);
        });

        try {
            $this->evaluator->withSource('thrown', fn () => throw new \RuntimeException('밖의 오류'));
        } catch (\RuntimeException) {
            // 평가기 밖의 오류는 경계가 잡지 않는다 — 이름표만 되돌아가야 한다
        }
        $this->evaluator->evaluate("{{'c'.repeat(-1)}}", []);

        $this->assertSame(['inner', 'outer', null], array_column($this->evaluator->pullDiagnostics(), 'source'));
    }

    /**
     * 진단마다 서버 로그 `warning` 을 한 번 남깁니다 (레이아웃 이름·자리·식·오류).
     *
     * @scenario case=diagnostic_log
     *
     * @effects diagnostic_logged_as_warning
     *
     * @return void 없음
     */
    public function test_logs_warning_once_with_layout_and_source(): void
    {
        Log::spy();
        $this->evaluator->setDiagnosticLayout('board/boards');

        $this->evaluator->withSource('computed.total', function () {
            $this->evaluator->evaluateRaw("{{'a'.repeat(-1)}}", []);
            $this->evaluator->evaluateRaw("{{'a'.repeat(-1)}}", []);
        });

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
            return $message === '[SEO] Expression evaluation failed'
                && $context['layout'] === 'board/boards'
                && $context['source'] === 'computed.total'
                && $context['expression'] === "{{'a'.repeat(-1)}}"
                && $context['exception_class'] === \ValueError::class;
        });
    }

    /**
     * 진단은 요청 단위 수집기에 남아 평가기를 새로 만들어도 같은 곳에서 꺼낼 수 있습니다.
     *
     * @scenario case=diagnostic_record
     *
     * @effects diagnostic_recorded_once_per_source_and_expression
     *
     * @return void 없음
     */
    public function test_diagnostics_live_in_request_scoped_collector(): void
    {
        (new ExpressionEvaluator)->evaluate("{{'a'.repeat(-1)}}", []);

        $this->assertCount(1, ExpressionDiagnostics::instance()->pull());
    }
}
