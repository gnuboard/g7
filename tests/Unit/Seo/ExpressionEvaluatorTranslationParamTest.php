<?php

namespace Tests\Unit\Seo;

use App\Seo\ExpressionEvaluator;
use Tests\TestCase;

/**
 * 봇(SEO) 화면 평가기의 `$t:키|이름={{값}}` 인자 분리 회귀 테스트 (7.1.1 출시 전 실측)
 *
 * 브라우저 렌더러는 `$t:` 인자 자리의 바인딩 값을 보호해 값의 `&`·`|`·`=` 를 구분자로 읽지 않는다(engine-v1.80.1).
 * 봇 화면 평가기는 인자를 나눈 뒤 바인딩을 풀어 값 글자는 지켰지만, 인자를 `|` 로 나눌 때 `{{…}}` 식 안의
 * 파이프(`{{v | date}}`)·`||` 까지 잘라 값이 사라지거나 식 조각이 문장에 섞였다. 인자를 나눌 때 식 구간을 보호한다.
 */
class ExpressionEvaluatorTranslationParamTest extends TestCase
{
    private ExpressionEvaluator $evaluator;

    /**
     * 테스트 초기화 — 번역 사전을 넣은 평가기를 준비합니다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->evaluator = new ExpressionEvaluator;
        $this->evaluator->setTranslations([
            'common' => [
                'select_item' => '{{name}} 선택',
                'row_cell' => '{{row}} {{column}}',
            ],
            'mypage' => ['updated_at' => '{{value}} 수정'],
        ]);
    }

    /**
     * 바인딩 값에 `&`·`|`·`=`·끝 ` /` 가 들어도 값이 잘리지 않습니다 (브라우저 렌더러와 같은 결과).
     *
     * @scenario entry_point=evaluate, expression_form=translation_key
     *
     * @effects seo_translation_param_value_kept_verbatim
     *
     * @return void 없음
     */
    public function test_bound_value_with_separators_is_kept(): void
    {
        $value = 'Tom & Jerry | a=b 머그컵 /';

        $result = $this->evaluator->evaluate('$t:common.select_item|name={{item.name}}', ['item' => ['name' => $value]]);

        $this->assertSame($value.' 선택', $result);
    }

    /**
     * 인자 식 안의 `||`·파이프는 인자 구분자가 아닙니다 — 식 전체를 값으로 풉니다.
     *
     * @scenario entry_point=evaluate, expression_form=translation_key
     *
     * @effects seo_translation_param_expression_not_split
     *
     * @return void 없음
     */
    public function test_pipe_and_logical_or_inside_binding_are_not_separators(): void
    {
        $this->assertSame(
            '대체 이름 선택',
            $this->evaluator->evaluate("\$t:common.select_item|name={{item.name || '대체 이름'}}", ['item' => ['name' => '']]),
        );

        $this->assertSame(
            '2026-10-17 수정',
            $this->evaluator->evaluate('$t:mypage.updated_at|value={{item.updated_at | date}}', ['item' => ['updated_at' => '2026-10-17 12:34:56']]),
        );
    }

    /**
     * 인자가 여럿이고 그중 일부가 글자 그대로여도 종전과 같습니다.
     *
     * @scenario entry_point=evaluate, expression_form=translation_key
     *
     * @effects seo_translation_param_value_kept_verbatim
     *
     * @return void 없음
     */
    public function test_multiple_params_unchanged(): void
    {
        $this->assertSame(
            '3번째 행 판매가',
            $this->evaluator->evaluate('$t:common.row_cell|row={{row}}|column=판매가', ['row' => '3번째 행']),
        );
    }

    /**
     * 리터럴만 있는 인자 식(`{{1}}`·`{{'abc'}}`·`{{true}}`)은 값으로 풉니다 — 브라우저 렌더러(engine-v1.80.1)와 같은 결과.
     *
     * @scenario entry_point=evaluate, expression_form=translation_key
     *
     * @effects seo_translation_param_value_kept_verbatim
     *
     * @return void 없음
     */
    public function test_literal_only_param_expressions_resolve_to_values(): void
    {
        $this->evaluator->setTranslations(['count' => ['of' => '{{count}}/{{max}}개'], 'common' => ['select_item' => '{{name}} 선택']]);

        $this->assertSame('1/3개', $this->evaluator->evaluate('$t:count.of|count={{1}}|max={{3}}', ['route' => []]));
        $this->assertSame('abc 선택', $this->evaluator->evaluate("\$t:common.select_item|name={{'abc'}}", ['route' => []]));
        $this->assertSame('true 선택', $this->evaluator->evaluate('$t:common.select_item|name={{true}}', ['route' => []]));
    }

    /**
     * 빈 인자 값은 빈 글자로 치환합니다 — 봇 화면은 자리표시자(`{{name}}`)를 색인 HTML 에 싣지 않습니다.
     *
     * 브라우저 렌더러는 `$t:키|이름=` 의 값이 비면 그 인자를 빼서 자리표시자가 남는다(빈 인자 진단 단서 —
     * TranslationEngine 「빈 파라미터 값 처리」 시험). 봇 화면은 없는 번역 키를 빈 글자로 내는 것과 같은 이유로
     * 자리표시자를 내지 않는다 — 검색 결과 요약에 `{{name}}` 이 실리면 안 된다. 의도된 차이다(seo-system.md 노드 키 표).
     *
     * @scenario entry_point=evaluate, expression_form=translation_key
     *
     * @effects seo_translation_empty_param_renders_empty
     *
     * @return void 없음
     */
    public function test_empty_param_value_renders_empty_text(): void
    {
        $this->evaluator->setTranslations(['count' => ['of' => '{{count}}/{{max}}개'], 'common' => ['select_item' => '{{name}} 선택']]);

        $this->assertSame(' 선택', $this->evaluator->evaluate('$t:common.select_item|name={{item.nope}}', ['item' => []]));
        $this->assertSame(' 선택', $this->evaluator->evaluate("\$t:common.select_item|name={{''}}", ['route' => []]));
        $this->assertSame(' 선택', $this->evaluator->evaluate('$t:common.select_item|name=', ['route' => []]));
        $this->assertSame('1/개', $this->evaluator->evaluate('$t:count.of|count={{1}}|max={{item.nope}}', ['item' => []]));

        foreach (['$t:common.select_item|name={{item.nope}}', '$t:count.of|count={{1}}|max={{item.nope}}'] as $expression) {
            $this->assertStringNotContainsString('{{', $this->evaluator->evaluate($expression, ['item' => []]), $expression);
        }
    }

    /**
     * 데이터에서 온 번역 인자 식은 계산하지 않고 글자 그대로 둡니다 — 브라우저와 같은 입력표.
     *
     * @scenario entry_point=evaluate, expression_form=data_expression
     *
     * @effects seo_data_param_expression_kept_literal
     *
     * @return void 없음
     */
    public function test_expression_from_data_is_not_evaluated(): void
    {
        $typed = '$t:common.select_item|name={{secret}}';
        $context = ['secret' => '비밀', 'user' => ['name' => $typed], 'list' => [['label' => $typed]]];

        $this->assertSame('{{secret}} 선택', $this->evaluator->evaluate('{{user.name}}', $context));
        $this->assertSame('회원 {{secret}} 선택', $this->evaluator->evaluate('회원 {{user.name}}', $context));
        $this->assertSame('{{secret}} 선택', $this->evaluator->evaluate("{{user.name || '-'}}", $context));
        $this->assertSame('{{secret}} 선택', $this->evaluator->evaluateRaw("{{user.name || '-'}}", $context));
        $this->assertSame('{{secret}} 선택', $this->evaluator->resolveTranslationsDeep($typed, $context));
        $this->assertSame([['label' => '{{secret}} 선택']], $this->evaluator->resolveTranslationsDeep($context['list'], $context));
    }

    /**
     * `raw:` 를 붙인 자리는 번역 키 모양의 값도 글자 그대로입니다. 폴백 문구는 `$t()` 로 번역됩니다.
     *
     * @scenario entry_point=evaluate, expression_form=raw_binding
     *
     * @effects seo_raw_binding_kept_verbatim
     *
     * @return void 없음
     */
    public function test_raw_binding_keeps_typed_text_and_function_fallback(): void
    {
        $typed = '$t:common.select_item|name={{secret}}';

        $this->assertSame($typed, $this->evaluator->evaluate('{{raw:user.name}}', ['user' => ['name' => $typed], 'secret' => '비밀']));
        $this->assertSame($typed, $this->evaluator->evaluate("{{raw:user.name ?? \$t('mypage.none')}}", ['user' => ['name' => $typed]]));
        $this->evaluator->setTranslations(['mypage' => ['none' => '이름 없음']]);
        $this->assertSame('이름 없음', $this->evaluator->evaluate("{{raw:user.name ?? \$t('mypage.none')}}", ['user' => ['name' => null]]));
    }

    /**
     * 한 글자에 `raw:` 값과 번역 문구가 섞이면 값은 글자 그대로, 바깥 문구는 번역합니다 (브라우저와 같음).
     *
     * 종전에는 `raw:` 가 하나라도 있으면 전체를 번역하지 않아, 봇 화면의 회원 글 목록 제목에 번역 키가 그대로 나갔다.
     *
     * @scenario entry_point=evaluate, expression_form=raw_binding
     *
     * @effects seo_raw_binding_kept_verbatim
     *
     * @return void 없음
     */
    public function test_raw_binding_mixed_with_text_translates_only_the_outside(): void
    {
        $typed = '$t:common.select_item|name={{secret}}';
        $this->evaluator->setTranslations(['common' => ['select_item' => '{name} 선택'], 'user' => ['posts_suffix' => '님의 글']]);
        $context = ['name' => '홍길동', 'typed' => $typed, 'label' => '$t:user.posts_suffix', 'secret' => '비밀', 'none' => ''];

        $this->assertSame('홍길동님의 글', $this->evaluator->evaluate('{{raw:name}}$t:user.posts_suffix', $context));
        $this->assertSame($typed.' 님의 글', $this->evaluator->evaluate('{{raw:typed}} $t:user.posts_suffix', $context));
        $this->assertSame('('.$typed.')', $this->evaluator->evaluate('({{raw:typed}})', $context));
        $this->assertSame('님의 글'.$typed, $this->evaluator->evaluate('{{label}}{{raw:typed}}', $context));
        $this->assertSame('님의 글', $this->evaluator->evaluate('{{raw:none}}$t:user.posts_suffix', $context));
        $this->assertSame('홍길동님의 글', $this->evaluator->evaluateRaw('{{raw:name}}$t:user.posts_suffix', $context));
    }

    /**
     * 레이아웃·설정 원문에 적힌 식은 종전처럼 계산합니다.
     *
     * @scenario entry_point=resolve_translations_deep, expression_form=layout_expression
     *
     * @effects seo_layout_param_expression_evaluated
     *
     * @return void 없음
     */
    public function test_expression_written_in_source_is_evaluated(): void
    {
        $context = ['user' => ['name' => '홍길동'], 'ok' => true];
        $pattern = ['content' => '$t:common.select_item|name={{user.name}}'];

        $this->assertSame(['content' => '홍길동 선택'], $this->evaluator->resolveTranslationsDeep($pattern, $context, false, $pattern));
        $this->assertSame('홍길동 선택', $this->evaluator->evaluate('{{ok ? `$t:common.select_item|name={{user.name}}` : ``}}', $context));
    }
}
