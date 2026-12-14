<?php

namespace Tests\Unit\Seo;

use App\Seo\ExpressionEvaluator;
use Tests\TestCase;

/**
 * 봇 화면 식 평가기 — 백틱 문자열(`` `글자 ${식}` ``) 지원 (공개 #168, 7.2.3)
 *
 * 종전에는 백틱 문자열을 해석하는 코드가 없어 빈 값이 됐다. 분해기들(연산자·삼항·파이프·바인딩 끝 찾기)이 백틱 안의
 * `|`·`>`·`?`·`}}` 를 연산자·파이프·바인딩 끝으로 오인하지 않는지도 함께 잠근다.
 */
class ExpressionEvaluatorTemplateLiteralTest extends TestCase
{
    private ExpressionEvaluator $evaluator;

    /**
     * 평가기를 준비합니다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->evaluator = new ExpressionEvaluator;
    }

    /**
     * 이스케이프 네 가지(`` \` ``·`\$`·`\\`·`\n`)를 풉니다.
     *
     * @scenario entry_point=evaluate_raw, expression_form=single_binding
     *
     * @effects template_literal_is_supported
     *
     * @return void 없음
     */
    public function test_escapes_are_unescaped(): void
    {
        $this->assertSame('a`b', $this->evaluator->evaluateRaw('{{`a\`b`}}', []));
        $this->assertSame('${x}', $this->evaluator->evaluateRaw('{{`\${x}`}}', ['x' => 1]));
        $this->assertSame('a\\b', $this->evaluator->evaluateRaw('{{`a\\\\b`}}', []));
        $this->assertSame("a\nb", $this->evaluator->evaluateRaw('{{`a\nb`}}', []));
    }

    /**
     * `${}` 안에 삼항·`??`·비교·객체 리터럴·중첩 백틱 문자열이 와도 풉니다.
     *
     * @scenario entry_point=evaluate_raw, expression_form=single_binding
     *
     * @effects template_literal_is_supported
     *
     * @return void 없음
     */
    public function test_placeholder_accepts_operators_and_nested_templates(): void
    {
        $context = ['items' => ['a', 'b', 'c'], 'num' => 42, 'flag' => true, 'obj' => ['k' => 'v']];

        $this->assertSame('axb', $this->evaluator->evaluateRaw("{{`a\${flag ? 'x' : 'y'}b`}}", $context));
        $this->assertSame('d', $this->evaluator->evaluateRaw("{{`\${missing ?? 'd'}`}}", $context));
        $this->assertSame('true', $this->evaluator->evaluateRaw('{{`${num > 1}`}}', $context));
        $this->assertSame('v', $this->evaluator->evaluateRaw("{{`\${({k: 'v'}).k}`}}", $context));
        $this->assertSame('n=3', $this->evaluator->evaluateRaw("{{`\${(items ?? []).length > 0 ? `n=\${items.length}` : ''}`}}", $context));
    }

    /**
     * 백틱 안의 `|`·`>`·`?`·`}}` 는 파이프·연산자·바인딩 끝이 아닙니다.
     *
     * @scenario entry_point=evaluate, expression_form=single_binding
     *
     * @effects template_literal_is_supported
     *
     * @return void 없음
     */
    public function test_operator_characters_inside_template_are_text(): void
    {
        $context = ['num' => 42, 'name' => 'hello', 'obj' => ['k' => 'v']];

        $this->assertSame('big | hello', $this->evaluator->evaluate("{{`\${num > 1 ? 'big' : 'small'} | \${name}`}}", $context));
        $this->assertSame('a > b ? c', $this->evaluator->evaluate('{{`a > b ? c`}}', $context));
        $this->assertSame('v}}', $this->evaluator->evaluate('{{`${obj.k}}}`}}', $context));
    }

    /**
     * 글자와 섞인 바인딩 안의 백틱 문자열도 풀립니다.
     *
     * @scenario entry_point=evaluate, expression_form=embedded_binding
     *
     * @effects template_literal_is_supported
     *
     * @return void 없음
     */
    public function test_template_inside_embedded_binding(): void
    {
        $context = ['a' => 'X', 'items' => ['a', 'b', 'c']];

        $this->assertSame('앞 X 뒤', $this->evaluator->evaluate('앞 {{`${a}`}} 뒤', $context));
        $this->assertSame('/board/3건', $this->evaluator->evaluate('/board/{{`${items.length}건`}}', $context));
    }

    /**
     * 닫히지 않은 백틱 문자열은 예외 없이 빈 값입니다.
     *
     * @scenario entry_point=evaluate, expression_form=embedded_binding
     *
     * @effects template_literal_is_supported
     *
     * @return void 없음
     */
    public function test_unclosed_template_renders_empty_without_exception(): void
    {
        $this->assertSame('앞뒤', $this->evaluator->evaluate('앞{{`abc}}뒤', []));
        // 닫히지 않은 백틱은 끝의 `}}` 까지 문자열 안으로 보여 단일 바인딩이 아니다 — 문자열 경로로 가서 빈 글자
        $this->assertSame('', $this->evaluator->evaluateRaw('{{`abc}}', []));
    }

    /**
     * 백틱이 없는 식의 경로는 바뀌지 않습니다 (회귀 방지).
     *
     * @scenario entry_point=evaluate, expression_form=single_binding
     *
     * @effects template_literal_is_supported
     *
     * @return void 없음
     */
    public function test_expressions_without_backticks_are_unchanged(): void
    {
        $context = ['price' => 1000, 'a' => 'x'];

        $this->assertSame('1,000', $this->evaluator->evaluate('{{price | number}}', $context));
        $this->assertSame('x', $this->evaluator->evaluate("{{a || 'b'}}", $context));
        $this->assertSame('/shop/x', $this->evaluator->evaluate("{{'/shop/' + a}}", $context));
    }
}
