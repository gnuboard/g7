<?php

namespace Tests\Unit\Seo;

use App\Seo\ComponentHtmlMapper;
use App\Seo\ExpressionEvaluator;
use Tests\TestCase;

/**
 * 봇 화면 번역 토큰(`$t:`) 누출 회귀 — 공개 #169.
 *
 * 봇(SEO) 화면의 컴포넌트 마크업은 값을 내보내기 전에 `$t:` 번역 토큰을 풀어야 한다.
 * React 는 props 를 ①바인딩 → ②번역 패스 순으로 풀고 ②는 모든 값에 무조건 재귀로 돈다.
 * PHP 에는 그 ②가 독립 계층으로 없었고, 표현식 평가기의 `evaluate()` 가 우연히 같은 일을
 * 겸하는 지점만 정상이었다. 그래서 같은 레이아웃의 같은 종류 값이 어느 자리에 놓였는지에
 * 따라 봇 화면에만 `$t:키` 원문이 글자로 나갔다(12 지점).
 *
 * 이 파일은 그 12 지점 + 재발 방지 소스 계약 2건 + 정상 대조 8건 + React 패리티 3건을
 * 한 매니페스트(`seo-bot-translation-token-leak.yaml`)의 `case` 축 하나로 잠근다.
 *
 * 트러블슈팅 `[case:backend-76]` 의 회귀 그물이다.
 *
 * 주의 — raw 바인딩 결과(`{{raw:…}}`)는 번역 면제가 정답이다(P3). 그래서 「응답 전체에서
 * `$t:` 0건」을 전제로 쓰지 않고, 각 케이스가 자기 자리의 결과만 exact-string 으로 단언한다.
 */
class ComponentHtmlMapperTranslationLeakTest extends TestCase
{
    private ComponentHtmlMapper $mapper;

    private ExpressionEvaluator $evaluator;

    /**
     * 테스트 초기화 — 매퍼·평가기와 테스트 전용 번역 사전(`leak.*`)을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->mapper = new ComponentHtmlMapper;
        $this->evaluator = new ExpressionEvaluator;
        $this->evaluator->setTranslations($this->translations());

        $this->mapper->setComponentMap($this->componentMap());
        $this->mapper->setRenderModes($this->renderModes());
        $this->mapper->setSelfClosing(['img', 'input', 'hr', 'br']);
        $this->mapper->setTextProps(['text']);
        $this->mapper->setAttrMap(['className' => 'class']);
        // 함정 1 — buildAttributes() 는 허용 목록 밖 prop 을 조용히 버린다. 대조 케이스가 재는
        // `aria-label` 을 넣지 않으면 그 테스트는 아무것도 재지 못한다.
        $this->mapper->setAllowedAttrs(['class', 'id', 'href', 'src', 'alt', 'aria-label', 'value']);
    }

    /**
     * 테스트 전용 번역 사전을 반환합니다.
     *
     * @return array 번역 사전
     */
    private function translations(): array
    {
        return [
            'leak' => [
                'content' => '내용 번역',
                'attr' => '속성 번역',
                'item' => '아이템 번역',
                'label' => '라벨 번역',
                'deep' => '중첩 번역',
                'branch' => '분기 번역',
                'fmt' => '포맷 번역',
                'param' => '인자 번역 {{n}}',
                // 편집기 인라인 편집이 만드는 사용자 번역 모양 — 자리표시가 단일 중괄호다.
                'single' => '{p0}에 오신 것을 환영합니다',
                'mixed' => '{a}·{{b}}·:c',
                'pair' => '{p0}/{p1}',
            ],
        ];
    }

    /**
     * 케이스가 쓰는 컴포넌트 매핑을 반환합니다.
     *
     * @return array 컴포넌트 매핑
     */
    private function componentMap(): array
    {
        return [
            'Div' => ['tag' => 'div'],
            'Span' => ['tag' => 'span'],
            'LeakFields' => ['tag' => 'div', 'render' => 'leak_fields'],
            'LeakCard' => ['tag' => 'div', 'render' => 'leak_card', 'props_source' => 'card'],
            'LeakSelect' => ['tag' => 'select', 'render' => 'leak_options', 'props_source' => 'options'],
            'LeakList' => ['tag' => 'ul', 'render' => 'leak_list', 'props_source' => 'items'],
            'LeakAuthor' => ['tag' => 'span', 'render' => 'leak_format', 'format' => '{author.nickname}'],
            'LeakFormat' => ['tag' => 'span', 'render' => 'leak_format', 'format' => '{title}'],
        ];
    }

    /**
     * 케이스가 쓰는 렌더 모드를 반환합니다 (fields 정의는 withFields() 로 케이스마다 주입).
     *
     * @param  array  $fields  `leak_fields` 의 필드 정의
     * @param  array  $cardFields  `leak_card` 의 필드 정의
     * @return array 렌더 모드 정의
     */
    private function renderModes(array $fields = [], array $cardFields = []): array
    {
        return [
            'leak_fields' => ['type' => 'fields', 'source' => '$all_props', 'fields' => $fields],
            'leak_card' => ['type' => 'fields', 'source' => '$props_source', 'fields' => $cardFields],
            'leak_options' => [
                'type' => 'iterate',
                'source' => '$props_source',
                'item_tag' => 'option',
                'item_attrs' => ['value' => '{value}'],
                'item_content' => '{label}',
            ],
            'leak_list' => ['type' => 'iterate', 'source' => '$props_source', 'item_tag' => 'li'],
            'leak_format' => ['type' => 'format'],
        ];
    }

    /**
     * fields 렌더 모드의 필드 정의를 이 케이스 것으로 바꿉니다.
     *
     * @param  array  $fields  `$all_props` 소스(`LeakFields`)의 필드 정의
     * @param  array  $cardFields  `$props_source` 소스(`LeakCard`)의 필드 정의
     * @return void 반환값 없음
     */
    private function withFields(array $fields, array $cardFields = []): void
    {
        $this->mapper->setRenderModes($this->renderModes($fields, $cardFields));
    }

    /**
     * 컴포넌트 배열을 봇 HTML 로 렌더링합니다.
     *
     * @param  array  $components  컴포넌트 배열
     * @param  array  $context  데이터 컨텍스트
     * @return string 렌더링된 HTML
     */
    private function render(array $components, array $context = []): string
    {
        return $this->mapper->render($components, $context, $this->evaluator);
    }

    /**
     * 비공개 메서드를 호출합니다.
     *
     * @param  object  $target  대상 인스턴스
     * @param  string  $method  메서드명
     * @param  array  $args  인자
     * @return mixed 반환값
     */
    private function invokePrivate(object $target, string $method, array $args): mixed
    {
        return (new \ReflectionMethod($target, $method))->invokeArgs($target, $args);
    }

    /**
     * 주석을 걷어낸 소스를 줄 배열로 돌려줍니다 (소스 계약 공용).
     *
     * @param  string  $relativePath  저장소 기준 경로
     * @return array 줄 배열 (0-based)
     */
    private function strippedSourceLines(string $relativePath): array
    {
        $source = (string) file_get_contents(base_path($relativePath));

        // 주석을 걷어낸다 — 설명문이 판정 대상 이름을 언급하므로 자기충족을 피한다.
        $code = (string) preg_replace(['#/\*.*?\*/#s', '#//[^\n]*#'], '', $source);

        return preg_split('~\r\n|\r|\n~', $code) ?: [];
    }

    // =========================================================================
    // 누출 12건 — 수정 전 red
    // =========================================================================

    /**
     * ① `$all_props` 의 `{{` 없는 스칼라 prop 의 `$t:` 가 번역된다 (제보된 그 자리).
     *
     * `resolveAllProps()` 의 마지막 갈래가 `{{` 없는 문자열을 원문 그대로 데이터에 넣어,
     * `{tagline}` 으로 꺼낸 값이 `$t:leak.content` 글자로 나갔다.
     *
     * @scenario case=all_props_scalar_prop
     *
     * @effects bot_html_resolves_translation_tokens_in_all_props
     *
     * @return void 반환값 없음
     */
    public function test_all_props_scalar_prop_translation_token_is_resolved(): void
    {
        $this->withFields([['tag' => 'p', 'content' => '{tagline}']]);

        $html = $this->render([['name' => 'LeakFields', 'props' => ['tagline' => '$t:leak.content']]]);

        $this->assertStringContainsString('<p>내용 번역</p>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ② 중첩 props 객체 안의 `$t:` 도 번역된다 (이슈가 미확인으로 남긴 재귀 경로).
     *
     * @scenario case=nested_props_recursion
     *
     * @effects bot_html_resolves_translation_tokens_in_nested_props
     *
     * @return void 반환값 없음
     */
    public function test_nested_all_props_translation_token_is_resolved(): void
    {
        $this->withFields([['tag' => 'a', 'attrs' => ['href' => '/blog'], 'content' => '{social.blog}']]);

        $html = $this->render([['name' => 'LeakFields', 'props' => ['social' => ['blog' => '$t:leak.deep']]]]);

        $this->assertStringContainsString('<a href="/blog">중첩 번역</a>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ③ `$props_source` 로 꺼낸 컨텍스트 데이터 값의 `$t:` 가 `{field}` 치환 뒤에도 번역된다.
     *
     * 데이터 출처 축 — props 가 아니라 바인딩이 가리키는 컨텍스트 객체에서 온 값이다.
     *
     * @scenario case=field_pattern_prop_value
     *
     * @effects bot_html_resolves_translation_tokens_in_field_patterns
     *
     * @return void 반환값 없음
     */
    public function test_field_pattern_value_from_context_data_is_translated(): void
    {
        $this->withFields([], [['tag' => 'span', 'content' => '{badge}']]);

        $html = $this->render(
            [['name' => 'LeakCard', 'props' => ['card' => '{{card}}']]],
            ['card' => ['badge' => '$t:leak.label']],
        );

        $this->assertStringContainsString('<span>라벨 번역</span>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ④ 리터럴과 섞인 혼합 패턴(`[{badge}]`)에서 치환해 넣은 값도 번역된다.
     *
     * 사본 정규식은 패턴 속 리터럴 `$t:` 만 보고, 치환해 넣은 **값**은 보지 않았다.
     *
     * @scenario case=field_content_mixed_pattern
     *
     * @effects bot_html_resolves_translation_tokens_in_mixed_field_content
     *
     * @return void 반환값 없음
     */
    public function test_mixed_field_content_pattern_translates_substituted_value(): void
    {
        $this->withFields([], [['tag' => 'span', 'content' => '[{badge}]']]);

        $html = $this->render(
            [['name' => 'LeakCard', 'props' => ['card' => '{{card}}']]],
            ['card' => ['badge' => '$t:leak.label']],
        );

        $this->assertStringContainsString('<span>[라벨 번역]</span>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ⑤ iterate 모드 항목 속성(`item_attrs`)의 `$t:` 가 번역된다.
     *
     * 같은 `<option>` 안에서 내용(`item_content`)은 `evaluate()` 를 거쳐 번역되는데
     * 속성을 만드는 `buildIterateItemAttributes()` 는 평가기를 받지 않아 원문이 나갔다.
     *
     * @scenario case=iterate_item_attrs_no_evaluator
     *
     * @effects bot_html_resolves_translation_tokens_in_iterate_item_attrs
     *
     * @return void 반환값 없음
     */
    public function test_iterate_item_attributes_resolve_translation_tokens(): void
    {
        $html = $this->render(
            [['name' => 'LeakSelect', 'props' => ['options' => '{{opts}}']]],
            ['opts' => [['value' => '$t:leak.attr', 'label' => '$t:leak.label']]],
        );

        $this->assertStringContainsString('<option value="속성 번역">라벨 번역</option>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ⑥ iterate 모드의 문자열 배열 항목이 번역된다 (`e($item)` 직행 갈래).
     *
     * @scenario case=iterate_string_item
     *
     * @effects bot_html_resolves_translation_tokens_in_iterate_string_items
     *
     * @return void 반환값 없음
     */
    public function test_iterate_string_items_resolve_translation_tokens(): void
    {
        $html = $this->render(
            [['name' => 'LeakList', 'props' => ['items' => '{{list}}']]],
            ['list' => ['$t:leak.item', 'plain']],
        );

        $this->assertStringContainsString('<li>아이템 번역</li><li>plain</li>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ⑦ fields 모드 `iterate` 의 `item_content` 로 꺼낸 항목 값이 번역된다.
     *
     * 같은 함수의 `item_attrs` 는 `resolveFieldContent()` 를 거치는데 `item_content` 만
     * `resolveFieldPattern()` 이라 패턴에 리터럴 `$t:` 를 적어도 풀리지 않던 유일한 자리다.
     *
     * @scenario case=field_iterate_item_content
     *
     * @effects bot_html_resolves_translation_tokens_in_field_iterate_items
     *
     * @return void 반환값 없음
     */
    public function test_field_iterate_item_content_resolves_translation_tokens(): void
    {
        $this->withFields([[
            'tag' => 'nav',
            'iterate' => 'links',
            'item_tag' => 'a',
            'item_content' => '{label}',
            'item_attrs' => ['href' => '{href}'],
        ]]);

        $html = $this->render(
            [['name' => 'LeakFields', 'props' => ['links' => '{{menu}}']]],
            ['menu' => [['label' => '$t:leak.label', 'href' => '/a']]],
        );

        $this->assertStringContainsString('<a href="/a">라벨 번역</a>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ⑧ fields 모드 `iterate` 의 문자열 배열 항목이 번역된다 (⑥ 과 동형).
     *
     * @scenario case=field_iterate_string_item
     *
     * @effects bot_html_resolves_translation_tokens_in_field_iterate_items
     *
     * @return void 반환값 없음
     */
    public function test_field_iterate_string_items_resolve_translation_tokens(): void
    {
        $this->withFields([['tag' => 'div', 'iterate' => 'tags', 'item_tag' => 'span']]);

        $html = $this->render(
            [['name' => 'LeakFields', 'props' => ['tags' => '{{tags}}']]],
            ['tags' => ['$t:leak.item']],
        );

        $this->assertStringContainsString('<span>아이템 번역</span>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ⑨ `$switch` 의 `$cases` 적중·`$default` 폴백 두 갈래 값이 모두 번역된다.
     *
     * `resolveSwitchValue()` 는 `{{` 가 있을 때만 재평가했다. 속성 자리(C8)는 그 뒤
     * `evaluate()` 를 한 번 더 타서 살아남지만 데이터 자리(`$all_props`)는 원문이 나갔다.
     *
     * @scenario case=switch_case_value
     *
     * @effects bot_html_resolves_translation_tokens_in_switch_values
     *
     * @return void 반환값 없음
     */
    public function test_switch_case_and_default_values_resolve_translation_tokens(): void
    {
        $this->withFields([['tag' => 'h2', 'content' => '{heading}']]);

        $component = [[
            'name' => 'LeakFields',
            'props' => [
                'heading' => [
                    '$switch' => '{{mode}}',
                    '$cases' => ['a' => '$t:leak.branch'],
                    '$default' => '$t:leak.branch',
                ],
            ],
        ]];

        $caseHit = $this->render($component, ['mode' => 'a']);
        $defaultHit = $this->render($component, ['mode' => 'zzz']);

        $this->assertStringContainsString('<h2>분기 번역</h2>', $caseHit, '$cases 적중 갈래');
        $this->assertStringContainsString('<h2>분기 번역</h2>', $defaultHit, '$default 폴백 갈래');
        $this->assertStringNotContainsString('$t:', $caseHit.$defaultHit);
    }

    /**
     * ⑩ format 모드의 dot 경로 치환(`{author.nickname}`)이 번역된다.
     *
     * 같은 함수의 스칼라 갈래는 `evaluate()` 라서 `{key}` 는 되고 `{key.sub}` 는 안 되는 모드였다.
     *
     * @scenario case=format_mode_dot_notation
     *
     * @effects bot_html_resolves_translation_tokens_in_format_dot_notation
     *
     * @return void 반환값 없음
     */
    public function test_format_mode_dot_notation_resolves_translation_tokens(): void
    {
        $html = $this->render(
            [['name' => 'LeakAuthor', 'props' => ['author' => '{{person}}']]],
            ['person' => ['nickname' => '$t:leak.content']],
        );

        $this->assertStringContainsString('<span>내용 번역</span>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ⑪ 설정 패턴의 `$t:defer:` 가 같은 키로 즉시 해석되고 `:키` 파편이 남지 않는다.
     *
     * 매퍼의 사본 정규식에는 평가기 원본의 `(?:defer:)?` 가 없어 `$t:defer` 만 매치돼
     * 빈 글자로 치환되고 `:leak.content` 파편이 출력됐다 — 원문 통과보다 나쁜 결과다.
     *
     * @scenario case=defer_prefix_regex_copy
     *
     * @effects bot_html_accepts_defer_prefix_in_every_regex_copy
     *
     * @return void 반환값 없음
     */
    public function test_defer_prefixed_tokens_are_resolved_in_field_content(): void
    {
        $this->withFields([
            ['tag' => 'p', 'content' => '$t:defer:leak.content'],
            ['tag' => 'em', 'content' => '$t:defer:leak.param|n=7'],
        ]);

        $html = $this->render([['name' => 'LeakFields', 'props' => ['x' => '1']]]);

        $this->assertStringContainsString('<p>내용 번역</p>', $html);
        $this->assertStringContainsString('<em>인자 번역 7</em>', $html, '인자 변종');
        $this->assertStringNotContainsString(':leak.', $html, 'defer 접두사 파편');
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * ⑫-a 번역이 널 가능한 인스턴스 상태로 분기하지 않는다 (소스 계약).
     *
     * 종전 설정 패턴 번역은 fields 렌더가 잠시 채워 두는 평가기 속성에 의존했고, 그 속성이
     * 비어 있으면 예외 없이 **조용히** 원문이 나갔다. 평가기를 담는 널 가능 속성과 그 속성에 대한
     * 널 검사·널 안전 호출이 0건이어야 한다.
     *
     * @scenario case=nullable_fields_evaluator_state
     *
     * @effects bot_html_translation_never_depends_on_nullable_state
     *
     * @return void 반환값 없음
     */
    public function test_translation_resolution_never_branches_on_nullable_evaluator_state(): void
    {
        $code = implode("\n", $this->strippedSourceLines('app/Seo/ComponentHtmlMapper.php'));

        preg_match_all('/\?\s*ExpressionEvaluator\s+\$(\w+)\s*(?:=|;)/', $code, $properties);
        // 선언부에 `private`·`protected` 가 붙은 것만 속성이다(메서드 매개변수 기본값은 제외).
        $nullableProperties = [];
        foreach ($properties[1] as $name) {
            if (preg_match('/(?:private|protected|public)\s+\?\s*ExpressionEvaluator\s+\$'.$name.'\b/', $code) === 1) {
                $nullableProperties[] = $name;
            }
        }

        preg_match_all('/(?:&&|\|\||!|\()\s*\$this->(\w*[Ee]valuator)\s*(?:\)|&&|\|\||===|!==)|\$this->(\w*[Ee]valuator)\?->/', $code, $nullChecks);
        $branches = array_values(array_filter(array_merge($nullChecks[1], $nullChecks[2])));

        $this->assertSame([], $nullableProperties, '평가기를 담는 널 가능 인스턴스 속성이 있다');
        $this->assertSame([], $branches, '평가기 인스턴스 속성의 널 검사·널 안전 호출이 있다 — 비면 조용히 원문이 나간다');
    }

    /**
     * ⑫-b 설정 패턴의 `$t:` 가 fields 렌더 모드 **밖**에서도 번역된다.
     *
     * 종전 설정 패턴 번역은 fields 렌더가 잠시 세팅한 상태가 있을 때만 동작했다. 그 상태를
     * 한 번도 세팅하지 않은 새 인스턴스에서 같은 일을 시킨다. 판정 경로는 수정 설계에 묶지
     * 않는다 — 패턴 해석 헬퍼가 평가기를 받도록 바뀌었으면 그것을 직접 부르고, 순수 치환
     * 함수로 남았으면(번역 책임이 상류로 올라갔으면) fields 가 아닌 모드(iterate `item_attrs`)로
     * 같은 설정 패턴을 그려 본다.
     *
     * @scenario case=nullable_fields_evaluator_state
     *
     * @effects bot_html_translation_never_depends_on_nullable_state
     *
     * @return void 반환값 없음
     */
    public function test_field_content_resolves_tokens_outside_fields_mode(): void
    {
        $fresh = new ComponentHtmlMapper;

        $method = new \ReflectionMethod($fresh, 'resolveFieldContent');
        $takesEvaluator = false;
        foreach ($method->getParameters() as $parameter) {
            if ((string) $parameter->getType() === ExpressionEvaluator::class
                || (string) $parameter->getType() === '?'.ExpressionEvaluator::class) {
                $takesEvaluator = true;
            }
        }

        if ($takesEvaluator) {
            $result = $this->invokePrivate($fresh, 'resolveFieldContent', ['$t:leak.content', [], $this->evaluator, []]);
            $this->assertSame('내용 번역', $result);

            return;
        }

        $fresh->setComponentMap(['LeakSelect' => ['tag' => 'select', 'render' => 'labelled', 'props_source' => 'options']]);
        $fresh->setRenderModes(['labelled' => [
            'type' => 'iterate',
            'source' => '$props_source',
            'item_tag' => 'option',
            'item_attrs' => ['value' => '{value}', 'aria-label' => '$t:leak.content'],
        ]]);
        $fresh->setSelfClosing([]);

        $html = $fresh->render(
            [['name' => 'LeakSelect', 'props' => ['options' => '{{opts}}']]],
            ['opts' => [['value' => 'v']]],
            $this->evaluator,
        );

        $this->assertStringContainsString('<option value="v" aria-label="내용 번역"></option>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * S1 format 모드의 SEO 변수 폴백 값(`meta.seo.vars`)의 `$t:` 가 번역된다.
     *
     * 설정 접두사(`$core_settings:` 등)로 해석된 SEO 변수는 평가기를 거치지 않은 설정값 원문이라,
     * 그 값에 `$t:` 가 있으면 `e()` 직행으로 원문이 나갔다. 브라우저 화면은 같은 설정값을 바인딩
     * prop 으로 받아 번역 패스를 태운다. 「의심」 재현 판정(S1)에서 재현돼 함께 닫았다.
     * `defaults` 축은 모드 진입점 번역이 덮는다(같은 메서드에서 대조).
     *
     * @scenario case=format_mode_seo_vars_fallback
     *
     * @effects bot_html_resolves_translation_tokens_in_format_seo_vars
     *
     * @return void 반환값 없음
     */
    public function test_format_mode_seo_vars_fallback_resolves_translation_tokens(): void
    {
        $this->mapper->setComponentMap(array_merge($this->componentMap(), [
            'LeakSite' => ['tag' => 'span', 'render' => 'leak_format', 'format' => '{site_name}'],
            'LeakSiteDefault' => ['tag' => 'span', 'render' => 'leak_format', 'format' => '{site_name}', 'defaults' => ['site_name' => '$t:leak.label']],
        ]));
        $this->mapper->setSeoVars(['site_name' => '$t:leak.content']);

        $fromVars = $this->render([['name' => 'LeakSite']]);

        $this->mapper->setSeoVars([]);
        $fromDefaults = $this->render([['name' => 'LeakSiteDefault']]);

        $this->assertSame('<span>내용 번역</span>', $fromVars, 'SEO 변수 폴백');
        $this->assertSame('<span>라벨 번역</span>', $fromDefaults, 'defaults 폴백');
    }

    // =========================================================================
    // 전수 소스 계약 — 재발 방지의 본체
    // =========================================================================

    /**
     * 값을 태그·속성 자리로 내보내는 **모든 지점**이 번역을 거친다 (소스 계약).
     *
     * 동작 테스트 12건은 자기가 세운 경로만 잰다 — 13번째 방출 지점이 새로 생기면 전부
     * 초록으로 통과한다(href 축에서 실제로 여섯 번째 지점이 남았던 그 형태).
     *
     * 모집단: 주석을 걷어낸 소스에서 `e(` 호출 줄 ∪ 태그 조립 줄(`"<{$`). 판정 범위는
     * **감싸는 메서드 전체**다. 그 메서드가 ① 직접 평가·번역을 부르거나(`->evaluate(`·
     * `->evaluateRaw(`·`resolveTranslation…`) ② 상류에서 이미 번역된 값만 받는 헬퍼여야 한다.
     * ②는 「이 파일 안의 호출자가 **전부** 공용 번역 패스(`resolveTranslationsDeep(`)를 부르거나
     * 그 자신이 ②인 메서드」로 판정한다(최대 고정점 + 패스 보유 메서드에서의 도달성).
     * 호출자가 `evaluate(` 만 가진 것은 ②의 근거가 되지 못한다 — 그 평가는 호출자 자신이
     * 내보내는 값에만 적용되기 때문이다(⑤ 가 정확히 그 사각이었다).
     *
     * 의도된 비번역 지점 2곳은 사유와 함께 허용한다.
     *
     * @scenario case=text_emission_point_census
     *
     * @effects every_text_emission_point_resolves_translation_tokens
     *
     * @return void 반환값 없음
     */
    public function test_every_text_emission_point_resolves_translation_tokens(): void
    {
        $lines = $this->strippedSourceLines('app/Seo/ComponentHtmlMapper.php');

        // 의도된 비번역 지점 (메서드명 → 사유)
        $intentionallyLiteral = [
            // React DynamicRenderer 는 children 배열의 문자열을 표현식·번역 없이 그대로 그린다.
            // 여기서 번역하면 반대 방향의 패리티 격차가 생긴다.
            'render' => 'children 문자열 텍스트 노드 — React 도 리터럴',
            // 이미 그려진 마크업을 `<a href>` 로 감쌀 뿐이고, 목적지는 resolveNavigateHref() 가 evaluate 로 푼 URL 이다.
            'applyNavigateLink' => '이미 그린 마크업 + 평가된 URL 래핑',
        ];

        $declaration = '/^\s*(?:private|protected|public)\s+(?:static\s+)?function\s+(\w+)/';
        $bodies = [];
        $emissions = [];
        $current = null;
        foreach ($lines as $index => $line) {
            if (preg_match($declaration, $line, $m) === 1) {
                $current = $m[1];
                $bodies[$current] = '';
            }
            if ($current === null) {
                continue;
            }
            $bodies[$current] .= $line."\n";
            if (preg_match('/(?<![\w>$:])e\(|"<\{\$/', $line) === 1) {
                $emissions[$current][] = ($index + 1).': '.substr(trim($line), 0, 90);
            }
        }

        $this->assertNotEmpty($emissions, '방출 지점을 하나도 찾지 못했다 — 이 검사가 아무것도 재지 않는다');
        $this->assertGreaterThanOrEqual(10, count($emissions), '방출 메서드 모집단이 비정상적으로 작다 — 패턴이 깨졌다');

        $direct = fn (string $body): bool => preg_match('/->evaluate\(|->evaluateRaw\(|resolveTranslation/', $body) === 1;
        $holdsPass = fn (string $body): bool => str_contains($body, 'resolveTranslationsDeep(');

        // 호출 그래프 (이 파일 안)
        $callers = [];
        foreach ($bodies as $caller => $body) {
            preg_match_all('/\$this->(\w+)\(/', $body, $calls);
            foreach (array_unique($calls[1]) as $callee) {
                if ($callee !== $caller) {
                    $callers[$callee][] = $caller;
                }
            }
        }

        // ② 판정 — 최대 고정점: 직접 평가가 없는 메서드를 모두 후보로 두고, 호출자 중 하나라도
        // (패스 보유도 아니고 후보도 아니면) 후보에서 뺀다. 변화가 없을 때까지 반복.
        $inherited = [];
        foreach ($bodies as $name => $body) {
            if (! $direct($body) && ! empty($callers[$name])) {
                $inherited[$name] = true;
            }
        }
        do {
            $changed = false;
            foreach (array_keys($inherited) as $name) {
                foreach ($callers[$name] as $caller) {
                    if (! $holdsPass($bodies[$caller] ?? '') && ! isset($inherited[$caller])) {
                        unset($inherited[$name]);
                        $changed = true;
                        break;
                    }
                }
            }
        } while ($changed);

        // 도달성 — 후보끼리만 서로 부르는 고립된 순환은 받아들이지 않는다.
        $reachable = [];
        $queue = array_keys(array_filter($bodies, $holdsPass));
        while ($queue !== []) {
            $name = array_shift($queue);
            foreach ($callers as $callee => $list) {
                if (isset($inherited[$callee]) && ! isset($reachable[$callee]) && in_array($name, $list, true)) {
                    $reachable[$callee] = true;
                    $queue[] = $callee;
                }
            }
        }

        $unresolved = [];
        foreach ($emissions as $method => $sites) {
            if (isset($intentionallyLiteral[$method]) || $direct($bodies[$method])) {
                continue;
            }
            if (isset($inherited[$method], $reachable[$method])) {
                continue;
            }
            $unresolved[] = $method.'() — '.implode(' | ', $sites);
        }

        $this->assertSame(
            [],
            $unresolved,
            '번역을 거치지 않고 값을 내보내는 방출 지점이 있다 — 봇 화면에만 $t: 원문이 나간다'
        );
    }

    /**
     * `$t:` 를 담은 정규식 리터럴 사본이 **전부** `$t:defer:` 접두사를 받는다 (소스 계약).
     *
     * 평가기 원본에는 `(?:defer:)?` 가 있는데 매퍼 사본에는 없어 ⑪ 의 파편이 나갔다.
     * 사본 수를 강제하지 않는다 — 공용 해석기로 합쳐져 1벌만 남아도 통과한다. 사본이 있으면
     * 서로 갈리지 않음만 잠근다.
     *
     * @scenario case=defer_prefix_in_every_regex_copy
     *
     * @effects bot_html_accepts_defer_prefix_in_every_regex_copy
     *
     * @return void 반환값 없음
     */
    public function test_every_translation_token_regex_copy_accepts_the_defer_prefix(): void
    {
        $literals = [];
        foreach (glob(base_path('app/Seo').'/{,*/}*.php', GLOB_BRACE) ?: [] as $file) {
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);
            $code = implode("\n", $this->strippedSourceLines(str_replace('\\', '/', $relative)));
            preg_match_all("/'(\\/[^']*\\\\\\\$t:[^']*)'/", $code, $m);
            foreach ($m[1] as $literal) {
                $literals[] = [basename($file), $literal];
            }
        }

        $this->assertNotEmpty($literals, '$t: 정규식 리터럴을 하나도 찾지 못했다 — 이 검사가 아무것도 재지 않는다');

        $missing = [];
        foreach ($literals as [$file, $literal]) {
            if (! str_contains($literal, '(?:defer:)?')) {
                $missing[] = $file.': '.$literal;
            }
        }

        $this->assertSame([], $missing, 'defer 접두사를 받지 않는 $t: 정규식 사본이 있다 — `:키` 파편이 나간다');
    }

    // =========================================================================
    // 정상 대조 8건 — 수정 전·후 모두 green (red 로 바뀌면 과잉수정)
    // =========================================================================

    /**
     * C1 fields `content` 에 `$t:` 를 직접 적은 설정은 계속 번역된다.
     *
     * @scenario case=control_literal_field_content
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_literal_field_content_stays_translated(): void
    {
        $this->withFields([['tag' => 'p', 'content' => '$t:leak.content']]);

        $html = $this->render([['name' => 'LeakFields', 'props' => ['x' => '1']]]);

        $this->assertStringContainsString('<p>내용 번역</p>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * C2 바인딩 prop 을 `{field}` 로 꺼내는 기본 경로는 그대로다.
     *
     * @scenario case=control_binding_field_content
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_binding_field_content_stays_resolved(): void
    {
        $this->withFields([['tag' => 'p', 'content' => '{greeting}']]);

        $html = $this->render(
            [['name' => 'LeakFields', 'props' => ['greeting' => '{{hello}}']]],
            ['hello' => '안녕'],
        );

        $this->assertStringContainsString('<p>안녕</p>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * C3 번역 인자(`|n=7`)는 계속 채워진다.
     *
     * @scenario case=control_translation_param
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_translation_parameters_still_fill(): void
    {
        $this->withFields([['tag' => 'p', 'content' => '$t:leak.param|n=7']]);

        $html = $this->render([['name' => 'LeakFields', 'props' => ['x' => '1']]]);

        $this->assertStringContainsString('<p>인자 번역 7</p>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * 편집기 사용자 번역의 단일 중괄호 자리표시(`{p0}`)가 봇 화면에서도 인자로 채워진다.
     *
     * 편집기는 바인딩 칩이 섞인 텍스트를 인라인 편집하면 `$t:custom.<레이아웃>.<n>|p0={{…}}` 로
     * 키화하고, 번역 값의 자리표시를 `{p0}` 로 저장한다. React 번역기는 `{{key}}`·`{key}` 를 모두
     * 채우는데 봇 쪽은 `{{key}}`·`:key` 만 채워, 봇 화면에만 `{p0}` 글자가 나갔다(편집기 저장 실측).
     * 노드 `text` 는 라이브에서 재현된 모양(식 안의 `?? $t('…')` 포함) 그대로다.
     *
     * @scenario case=single_brace_param_in_node_text
     *
     * @effects bot_html_fills_single_brace_translation_params
     *
     * @return void 반환값 없음
     */
    public function test_single_brace_translation_param_in_node_text_is_filled(): void
    {
        $html = $this->render(
            [['name' => 'Span', 'text' => "\$t:leak.single|p0={{site.name ?? \$t('leak.content')}}"]],
            ['site' => ['name' => '그누보드7']],
        );

        $this->assertStringContainsString('<span>그누보드7에 오신 것을 환영합니다</span>', $html);
        $this->assertStringNotContainsString('{p0}', $html);
    }

    /**
     * 단일 중괄호 · 이중 중괄호 · 콜론 자리표시가 한 번역 값 안에서 모두 채워진다.
     *
     * @scenario case=single_brace_param_mixed_forms
     *
     * @effects bot_html_fills_single_brace_translation_params
     *
     * @return void 반환값 없음
     */
    public function test_single_brace_param_mixed_with_other_placeholder_forms(): void
    {
        $this->assertSame('1·2·3', $this->evaluator->evaluate('$t:leak.mixed|a=1|b=2|c=3', []));
    }

    /**
     * 인자 값에 든 다른 인자의 자리표시는 다시 치환하지 않는다 — 값은 글자 그대로 들어간다
     * (React `replaceParams` engine-v1.80.1 과 같은 결과). 인자를 주지 않은 자리표시는 그대로 남는다.
     *
     * @scenario case=param_value_not_reinterpreted
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_param_value_placeholder_is_not_reinterpreted(): void
    {
        $this->assertSame('{p1}/X', $this->evaluator->evaluate('$t:leak.pair|p0={p1}|p1=X', []));
        $this->assertSame('{p0}/{p1}', $this->evaluator->evaluate('$t:leak.pair', []));
    }

    /**
     * C4 노드 `text` 의 `$t:` 는 계속 번역된다.
     *
     * @scenario case=control_node_text
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_node_text_stays_translated(): void
    {
        $html = $this->render([['name' => 'Span', 'text' => '$t:leak.content']]);

        $this->assertStringContainsString('<span>내용 번역</span>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * C5 HTML 속성 축(`buildAttributes()`)의 `$t:` 는 계속 번역된다.
     *
     * @scenario case=control_build_attributes
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_attribute_value_stays_translated(): void
    {
        $html = $this->render([['name' => 'Div', 'props' => ['aria-label' => '$t:leak.attr']]]);

        $this->assertStringContainsString('aria-label="속성 번역"', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * C6 iterate 모드 `item_content` 는 계속 번역된다 (⑤ 와 같은 요소 안의 비대칭 쌍).
     *
     * @scenario case=control_iterate_item_content
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_iterate_item_content_stays_translated(): void
    {
        $html = $this->render(
            [['name' => 'LeakSelect', 'props' => ['options' => '{{opts}}']]],
            ['opts' => [['value' => 'v', 'label' => '$t:leak.item']]],
        );

        $this->assertStringContainsString('<option value="v">아이템 번역</option>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * C7 format 모드 비-dot 치환(`{title}`)은 계속 번역된다 (⑩ 의 대칭 쌍).
     *
     * @scenario case=control_format_plain_key
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_format_plain_key_stays_translated(): void
    {
        $html = $this->render([['name' => 'LeakFormat', 'props' => ['title' => '$t:leak.fmt']]]);

        $this->assertStringContainsString('<span>포맷 번역</span>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * C8 `$switch` 가 **속성** 자리면 해석 뒤 `evaluate()` 를 타 계속 번역된다 (⑨ 와의 비대칭 증거).
     *
     * @scenario case=control_switch_in_attribute
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_control_switch_in_attribute_stays_translated(): void
    {
        $html = $this->render(
            [[
                'name' => 'Div',
                'props' => [
                    'aria-label' => ['$switch' => '{{mode}}', '$cases' => ['a' => '$t:leak.branch']],
                ],
            ]],
            ['mode' => 'a'],
        );

        $this->assertStringContainsString('aria-label="분기 번역"', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    // =========================================================================
    // React 패리티 3건 — 과잉수정 방지
    // =========================================================================

    /**
     * P1 bare `$t:` prop 은 번역된다 (React 기준선 — `DynamicRenderer.propActionTranslation`).
     *
     * @scenario case=parity_bare_prop_translated
     *
     * @effects translated_surfaces_keep_previous_behavior
     *
     * @return void 반환값 없음
     */
    public function test_parity_bare_translation_prop_is_translated(): void
    {
        $html = $this->render([['name' => 'Span', 'props' => ['text' => '$t:leak.label']]]);

        $this->assertStringContainsString('<span>라벨 번역</span>', $html);
        $this->assertStringNotContainsString('$t:', $html);
    }

    /**
     * P2 액션 정의 객체의 `params` 안 `$t:` 는 번역하지 않고, 마크업으로도 나가지 않는다.
     *
     * React 는 액션 정의를 번역 패스에서 건너뛴다(실행 시점에 디스패처가 응답 문맥으로 번역).
     * 봇 쪽 공용 패스가 액션 안까지 내려가면 응답 없는 문맥으로 번역해 인자가 빈 글자로 굳는다.
     *
     * @scenario case=parity_action_params_raw
     *
     * @effects action_params_keep_raw_translation_tokens
     *
     * @return void 반환값 없음
     */
    public function test_parity_action_params_are_not_translated_into_markup(): void
    {
        $this->withFields([['tag' => 'p', 'content' => '{tagline}']]);

        $props = [
            'tagline' => '평문',
            'onSelect' => ['handler' => 'toast', 'params' => ['message' => '$t:leak.content']],
        ];

        $html = $this->render([[
            'name' => 'LeakFields',
            'props' => $props,
            'actions' => [['type' => 'click', 'handler' => 'toast', 'params' => ['message' => '$t:leak.label']]],
        ]]);

        $this->assertStringContainsString('<p>평문</p>', $html);
        $this->assertStringNotContainsString('내용 번역', $html);
        $this->assertStringNotContainsString('라벨 번역', $html);
        $this->assertStringNotContainsString('$t:', $html);

        // 데이터 축에서도 액션 params 는 원문 그대로다 (번역 패스가 액션 정의 안으로 내려가지 않는다).
        $data = $this->invokePrivate($this->mapper, 'resolveAllProps', [$props, [], $this->evaluator]);
        $this->assertSame('$t:leak.content', $data['onSelect']['params']['message']);
    }

    /**
     * P3 번역 면제 바인딩(`{{raw:…}}`) 결과와 JSON 모양 문자열의 `$t:` 는 번역하지 않는다.
     *
     * 여기만 `$t:` 가 남는 것이 정답이다 — `ExpressionEvaluatorRawPrefixTest` 가 잠근 반대 방향 계약.
     *
     * @scenario case=parity_raw_prefix_exempt
     *
     * @effects raw_prefix_results_stay_untranslated
     *
     * @return void 반환값 없음
     */
    public function test_parity_raw_prefixed_binding_result_is_translation_exempt(): void
    {
        $this->withFields([['tag' => 'span', 'content' => '{tagline}']]);

        $html = $this->render(
            [['name' => 'LeakFields', 'props' => ['tagline' => '{{raw:post.title}}']]],
            ['post' => ['title' => '$t:leak.content']],
        );

        $this->assertStringContainsString('<span>$t:leak.content</span>', $html);
        $this->assertStringNotContainsString('내용 번역', $html);

        // JSON 모양 문자열은 데이터로 본다 (React engine-v1.26.1 과 같은 가드)
        $json = '{"text":"$t:leak.content"}';
        $data = $this->invokePrivate($this->mapper, 'resolveAllProps', [['payload' => $json], [], $this->evaluator]);
        $this->assertSame($json, $data['payload']);
    }

    /**
     * 목록 데이터에 든 식은 계산하지 않는다. 레이아웃에 적힌 목록의 식은 한 번만 푼다.
     *
     * @scenario case=iterate_data_expression
     *
     * @effects seo_list_item_expression_kept_literal
     *
     * @return void 반환값 없음
     */
    public function test_list_item_expression_from_data_is_not_evaluated(): void
    {
        $context = ['secret' => '비밀', 'typed' => '{{secret}}', 'opts' => [['value' => 'v', 'label' => '{{secret}}'], ['value' => 'w', 'label' => '$t:leak.param|n={{secret}}']]];

        $html = $this->render([['name' => 'LeakSelect', 'props' => ['options' => '{{opts}}']]], $context);
        $this->assertStringContainsString('<option value="v">{{secret}}</option>', $html);
        $this->assertStringContainsString('<option value="w">인자 번역 {{secret}}</option>', $html);

        $html = $this->render([['name' => 'LeakSelect', 'props' => ['options' => [
            ['value' => 'a', 'label' => '{{typed}}'],
            ['value' => 'b', 'label' => '$t:leak.param|n={{secret}}'],
        ]]]], $context);
        $this->assertStringContainsString('<option value="a">{{secret}}</option>', $html);
        $this->assertStringContainsString('<option value="b">인자 번역 비밀</option>', $html);
    }

    /**
     * `raw:` 를 붙인 목록·객체 prop 도 봇 화면에 나오고 번역되지 않는다.
     *
     * @scenario case=raw_list_and_object
     *
     * @effects seo_raw_list_rendered_verbatim
     *
     * @return void 반환값 없음
     */
    public function test_raw_list_and_object_are_rendered_without_translation(): void
    {
        $context = ['a' => ['opts' => [['value' => 'v', 'label' => '$t:leak.item']], 'card' => ['title' => '$t:leak.item']]];

        $this->assertStringContainsString(
            '<option value="v">$t:leak.item</option>',
            $this->render([['name' => 'LeakSelect', 'props' => ['options' => '{{raw:a?.opts ?? []}}']]], $context)
        );

        $this->withFields([], [['tag' => 'h3', 'content' => '{title}']]);
        $this->assertStringContainsString(
            '<h3>$t:leak.item</h3>',
            $this->render([['name' => 'LeakCard', 'props' => ['card' => '{{raw:a.card}}']]], $context)
        );
    }

    /**
     * 반복 렌더는 목록을 미리 번역하지 않습니다 — 항목 자리의 `raw:` 는 원문을, 나머지 자리는 번역을 냅니다.
     *
     * 종전에는 목록 전체를 글자로 만들어 먼저 번역해, 항목에 `raw:` 를 붙여도 봇 화면에서만 번역 문구가 나갔습니다.
     *
     * @scenario case=iteration_raw_item
     *
     * @effects seo_iteration_item_raw_kept_verbatim
     *
     * @return void 반환값 없음
     */
    public function test_iteration_keeps_raw_items_and_translates_the_rest(): void
    {
        $context = ['posts' => ['data' => [['title' => '$t:leak.item', 'label' => '$t:leak.item']]]];
        $node = fn (string $text) => [['name' => 'Span', 'text' => $text, 'iteration' => ['source' => '{{posts?.data ?? []}}', 'item_var' => 'post']]];

        $this->assertStringContainsString('$t:leak.item', $this->render($node('{{raw:post.title}}'), $context));
        $this->assertStringNotContainsString('$t:', $this->render($node('{{post.label}}'), $context));
        $this->assertNotSame('', strip_tags($this->render($node('{{post.label}}'), $context)));
    }

    /**
     * 글자와 섞인 `raw:` 값은 원문을, 옆에 적힌 번역 문구는 번역을 냅니다 — 글자 자리와 prop 자리 모두.
     *
     * 종전에는 `raw:` 가 섞이면 옆의 `$t:키` 까지 키 글자 그대로 나가, 봇 화면의 회원 글 목록 제목이 깨졌습니다.
     *
     * @scenario case=parity_raw_prefix_exempt
     *
     * @effects raw_prefix_results_stay_untranslated
     *
     * @return void 반환값 없음
     */
    public function test_raw_value_mixed_with_text_translates_only_the_outside(): void
    {
        $context = ['post' => ['title' => '$t:leak.content']];
        $mixed = '{{raw:post.title}} $t:leak.content';

        $this->withFields([['tag' => 'span', 'content' => '{tagline}']]);
        $this->assertStringContainsString(
            '<span>$t:leak.content 내용 번역</span>',
            $this->render([['name' => 'LeakFields', 'props' => ['tagline' => $mixed]]], $context)
        );
        $this->assertStringContainsString('$t:leak.content 내용 번역', $this->render([['name' => 'Span', 'text' => $mixed]], $context));
    }
}
