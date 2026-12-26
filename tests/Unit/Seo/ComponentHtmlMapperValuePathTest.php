<?php

namespace Tests\Unit\Seo;

use App\Seo\ComponentHtmlMapper;
use App\Seo\ExpressionEvaluator;
use Tests\TestCase;

/**
 * 봇 화면 매퍼 — 값 경로(`evaluateRaw`)를 쓰는 자리에서 「묶음 뒤 접근」이 풀리고, 배열·참거짓 값이 예외 없이 글자가 된다
 * (공개 #168, 7.2.3)
 *
 * 매퍼는 단일 바인딩 글자 노드의 판정, `$all_props` props, 정적 링크 `disabled` 판정에 값 경로를 쓴다. 종전에는 값 경로가
 * `(목록 ?? []).length` 를 null 로 돌려줘 글자 노드 전체가 사라지고 개수가 비었다. 필드 패턴 값 글자 변환은 PHP
 * `(string)` 이라 API 가 배열 필드를 주면 예외로 본문 전체가 비었다.
 *
 * @scenario-manifest tests/scenarios/seo-expression-parity.yaml
 */
class ComponentHtmlMapperValuePathTest extends TestCase
{
    private ComponentHtmlMapper $mapper;

    private ExpressionEvaluator $evaluator;

    /**
     * 실제 seo-config.json 으로 매퍼를 준비합니다.
     *
     * @return void 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->mapper = new ComponentHtmlMapper;
        $this->evaluator = new ExpressionEvaluator;

        $config = json_decode((string) file_get_contents(base_path('templates/_bundled/sirsoft-basic/seo-config.json')), true);
        $this->mapper->setComponentMap($config['component_map'] ?? []);
        $this->mapper->setRenderModes($config['render_modes'] ?? []);
        $this->mapper->setSelfClosing($config['self_closing'] ?? []);
        $this->mapper->setTextProps($config['text_props'] ?? []);
        $this->mapper->setAttrMap($config['attr_map'] ?? []);
        $this->mapper->setAllowedAttrs($config['allowed_attrs'] ?? []);
    }

    /**
     * 글자 노드가 `{{(items ?? []).length}}` 하나뿐이면 개수가 나갑니다.
     *
     * @scenario case=value_path_consumers
     *
     * @effects value_path_consumers_render_browser_values
     *
     * @return void 없음
     */
    public function test_single_binding_text_node_renders_count(): void
    {
        $html = $this->mapper->render(
            [['type' => 'basic', 'name' => 'Span', 'text' => '{{(items ?? []).length}}']],
            ['items' => ['a', 'b', 'c']],
            $this->evaluator,
        );

        $this->assertStringContainsString('<span>3</span>', $html);
    }

    /**
     * `$all_props` props 의 `(x ?? []).length`·`(x ?? [])[0]?.name` 이 필드에 나갑니다.
     *
     * @scenario case=value_path_consumers
     *
     * @effects value_path_consumers_render_browser_values
     *
     * @return void 없음
     */
    public function test_all_props_receive_postfix_values(): void
    {
        $this->mapper->setRenderModes(['probe_fields' => [
            'type' => 'fields',
            'source' => '$all_props',
            'fields' => [['tag' => 'b', 'content' => '{count}'], ['tag' => 'i', 'content' => '{first}']],
        ]]);
        $this->mapper->setComponentMap(['Probe' => ['tag' => 'div', 'render' => 'probe_fields']]);

        $html = $this->mapper->render(
            [['name' => 'Probe', 'props' => ['count' => '{{(boards ?? []).length}}', 'first' => '{{(boards ?? [])[0]?.name}}']]],
            ['boards' => [['name' => 'Free'], ['name' => 'QnA']]],
            $this->evaluator,
        );

        $this->assertStringContainsString('<b>2</b>', $html);
        $this->assertStringContainsString('<i>Free</i>', $html);
    }

    /**
     * 정적 링크의 `disabled="{{(x ?? []).length}}"` 를 값으로 판정합니다 — 개수가 있으면 링크 주소를 뺀다.
     *
     * @scenario case=value_path_consumers
     *
     * @effects value_path_consumers_render_browser_values
     *
     * @return void 없음
     */
    public function test_static_link_disabled_uses_value_path(): void
    {
        $component = [['type' => 'basic', 'name' => 'A', 'props' => ['href' => '/page/faq', 'disabled' => '{{(locks ?? []).length}}'], 'text' => 'FAQ']];

        $locked = $this->mapper->render($component, ['locks' => ['x']], $this->evaluator);
        $open = $this->mapper->render($component, ['locks' => []], $this->evaluator);

        $this->assertStringNotContainsString('href="/page/faq"', $locked);
        $this->assertStringContainsString('href="/page/faq"', $open);
    }

    /**
     * 필드 패턴 값이 배열·참거짓이어도 예외 없이 브라우저 글자 규칙으로 나갑니다.
     *
     * @scenario case=value_path_consumers
     *
     * @effects field_pattern_values_stringify_like_browser
     *
     * @return void 없음
     */
    public function test_field_pattern_array_and_bool_values_do_not_throw(): void
    {
        $this->mapper->setRenderModes(['probe_list' => [
            'type' => 'iterate',
            'source' => '$props_source',
            'item_tag' => 'li',
            'item_content' => '{tags}',
            'badge_field' => 'flag',
        ]]);
        $this->mapper->setComponentMap(['ProbeList' => ['tag' => 'ul', 'render' => 'probe_list', 'props_source' => 'rows']]);

        $html = $this->mapper->render(
            [['name' => 'ProbeList', 'props' => ['rows' => '{{rows}}']]],
            ['rows' => [['tags' => ['a', 'b'], 'flag' => true]]],
            $this->evaluator,
        );

        // 배열 필드는 JSON, 참거짓 배지는 'true' — 종전 (string) 은 배열에서 예외, 참은 '1' 이었다
        $this->assertStringContainsString('[&quot;a&quot;,&quot;b&quot;]', $html);
        $this->assertStringContainsString('<span>(true)</span>', $html);
    }

    /**
     * format 모드의 점 없는 `{key}` 자리에 목록·객체 prop 이 와도 예외 없이 브라우저 글자 규칙으로 나갑니다.
     *
     * 같은 함수의 점 경로 갈래(`{author.name}`)는 글자가 아닌 prop 을 값 그대로 쓰는데, 점 없는 갈래는 PHP
     * `(string)` 이라 사용자 정의 레이아웃이 별점 `value` 에 목록을 넘기면 예외로 봇 본문 전체가 비었다.
     *
     * @scenario case=value_path_consumers
     *
     * @effects field_pattern_values_stringify_like_browser
     *
     * @return void 없음
     */
    public function test_format_placeholder_array_and_object_props_do_not_throw(): void
    {
        $html = $this->mapper->render(
            [
                ['name' => 'StarRating', 'props' => ['value' => [4, 5]]],
                ['name' => 'UserInfo', 'props' => ['author' => ['name' => 'kim'], 'subText' => ['k' => 'v']]],
                ['name' => 'StarRating', 'props' => ['value' => true, 'max' => 3]],
            ],
            [],
            $this->evaluator,
        );

        $this->assertStringContainsString('<span>[4,5] / 5</span>', $html);
        $this->assertStringContainsString('<span>kim · {&quot;k&quot;:&quot;v&quot;}</span>', $html);
        $this->assertStringContainsString('<span>true / 3</span>', $html);
    }
}
