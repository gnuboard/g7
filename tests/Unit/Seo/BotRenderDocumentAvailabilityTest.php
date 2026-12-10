<?php

namespace Tests\Unit\Seo;

use App\Seo\ComponentHtmlMapper;
use App\Seo\ExpressionEvaluator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 봇 화면(서버 렌더)이 기본 사용자 템플릿의 문서 링크를 가용 여부로 거른다.
 *
 * 사람 화면은 가용 여부 응답이 false 인 문서의 링크를 숨기는데, 봇 화면은 레이아웃의 식을 서버 평가기로 푼다.
 * 서버 평가기가 풀지 못하는 모양의 식이면 조용히 「거르지 않음」으로 떨어져 없는 문서의 링크가 봇 화면에만 남는다.
 * 그래서 번들 레이아웃의 실제 식을 서버 평가기로 풀어 잰다.
 */
class BotRenderDocumentAvailabilityTest extends TestCase
{
    /**
     * 번들 사용자 템플릿의 레이아웃 JSON 을 읽습니다.
     *
     * @param  string  $relative  layouts 아래 경로
     * @return array<string, mixed> 레이아웃
     */
    private function layout(string $relative): array
    {
        return json_decode((string) file_get_contents(base_path('templates/_bundled/sirsoft-basic/layouts/'.$relative)), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * 트리에서 조건에 맞는 첫 노드를 찾습니다.
     *
     * @param  mixed  $node  트리
     * @param  callable  $match  판정
     * @return array<string, mixed>|null 노드
     */
    private function find(mixed $node, callable $match): ?array
    {
        if (! is_array($node)) {
            return null;
        }
        if ($match($node)) {
            return $node;
        }
        foreach ($node as $child) {
            if (($found = $this->find($child, $match)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * 평가 문맥을 만듭니다.
     *
     * @param  array<string, string>  $documents  템플릿 설정 「문서」 값
     * @param  array<string, bool>|null  $items  가용 여부 응답 (null 이면 응답 없음)
     * @param  array<int, string>  $degraded  일시 장애로 받지 못한 데이터 소스 id (봇 렌더가 싣는다)
     * @return array<string, mixed> 문맥
     */
    private function context(array $documents, ?array $items, array $degraded = []): array
    {
        return [
            '_global' => ['templateSettings' => ['documents' => $documents], 'activeModules' => ['sirsoft-page'], 'seoDegradedSources' => $degraded],
            'pageAvailability' => $items === null ? null : ['data' => ['items' => $items]],
        ];
    }

    /**
     * 상속원의 봇 화면 데이터소스 목록에 가용 여부가 있고, 그 주소와 조건을 서버 평가기가 풀 수 있다.
     *
     * @scenario case=seo_bot_render
     *
     * @effects bot_render_fetches_document_availability
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function base_layout_lets_the_bot_render_fetch_document_availability(): void
    {
        $base = $this->layout('_user_base.json');
        $this->assertContains('pageAvailability', $base['meta']['seo']['data_sources']);

        $source = collect($base['data_sources'])->firstWhere('id', 'pageAvailability');
        $context = $this->context(['about' => '/page/none', 'faq' => '', 'contact' => 'https://example.com/c'], null);
        $evaluator = app(ExpressionEvaluator::class);

        $endpoint = (string) $evaluator->evaluate($source['endpoint'], $context);
        $this->assertStringNotContainsString('{{', $endpoint);
        $this->assertSame('/page/none,/page/terms,/page/privacy,/page/refund', rawurldecode((string) parse_url($endpoint, PHP_URL_QUERY) === '' ? '' : substr((string) parse_url($endpoint, PHP_URL_QUERY), strlen('paths='))));
        $this->assertTrue((new ComponentHtmlMapper)->isRenderable(['if' => $source['if']], $context, $evaluator));
    }

    /**
     * 푸터에 넘기는 문서 주소는 가용 여부가 false 인 문서를 빈 값으로 바꾼다(봇 화면 꼬리말은 넘겨받은 주소만 본다).
     * 있는 문서, 바깥 주소, 응답 없음은 주소 그대로이고, 비운 주소는 빈 값 그대로다.
     *
     * @scenario case=seo_bot_render
     *
     * @effects footer_document_link_props_drop_unavailable_documents
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function footer_document_links_drop_unavailable_documents_in_the_server_evaluator(): void
    {
        $footer = $this->find($this->layout('_user_base.json'), fn (array $node) => ($node['name'] ?? null) === 'Footer');
        $this->assertNotNull($footer);
        $links = $footer['props']['documentLinks'];
        $evaluator = app(ExpressionEvaluator::class);
        $documents = ['about' => '/page/none', 'faq' => '', 'contact' => 'https://example.com/c', 'terms' => '/page/terms'];
        $context = $this->context($documents, ['/page/none' => false, '/page/terms' => true, '/page/privacy' => true, '/page/refund' => false]);

        $this->assertSame('', $evaluator->evaluate($links['about'], $context), '없는 문서의 주소가 봇 화면 푸터로 넘어간다');
        $this->assertSame('', $evaluator->evaluate($links['faq'], $context));
        $this->assertSame('https://example.com/c', $evaluator->evaluate($links['contact'], $context));
        $this->assertSame('/page/terms', $evaluator->evaluate($links['terms'], $context));
        $this->assertSame('/page/privacy', $evaluator->evaluate($links['privacy'], $context), '설정에 없는 칸은 기본 주소');
        $this->assertSame('', $evaluator->evaluate($links['refund'], $context), '기본 주소의 문서가 없어도 뺀다');

        // 가용 여부 API 가 없는 옛 페이지 모듈(응답 없음, 장애 아님)이면 종전처럼 모두 남긴다
        $this->assertSame('/page/none', $evaluator->evaluate($links['about'], $this->context($documents, null)));
    }

    /**
     * 미발행(초안) 페이지를 문서로 지정했는데 봇 렌더가 가용 여부를 일시 장애(시간 초과)로 받지 못하면, 사이트 안 페이지
     * 주소의 링크를 내지 않는다 — 「받지 못함 → 모두 남김」이면 초안 페이지로 가는 링크를 봇이 수집한다. 바깥 주소는 남긴다.
     *
     * @scenario case=seo_bot_render
     *
     * @effects bot_render_hides_page_links_when_availability_fetch_degraded
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function draft_page_links_are_hidden_when_the_availability_fetch_is_degraded(): void
    {
        $footer = $this->find($this->layout('_user_base.json'), fn (array $node) => ($node['name'] ?? null) === 'Footer');
        $links = $footer['props']['documentLinks'];
        $button = $this->find($this->layout('partials/home/_welcome_card.json'), fn (array $node) => ($node['id'] ?? null) === 'welcome_learn_more');
        $evaluator = app(ExpressionEvaluator::class);
        $documents = ['about' => '/page/draft-page', 'contact' => 'https://example.com/c'];

        // 받았다면: 초안 페이지는 false 로 와서 빠진다
        $fetched = $this->context($documents, ['/page/draft-page' => false, '/page/terms' => true]);
        $this->assertSame('', $evaluator->evaluate($links['about'], $fetched));
        $this->assertFalse((new ComponentHtmlMapper)->isRenderable(['if' => $button['if']], $fetched, $evaluator));

        // 받지 못했다면(시간 초과): 사이트 안 페이지 주소는 내지 않고 바깥 주소는 남긴다
        $degraded = $this->context($documents, null, ['pageAvailability']);
        $this->assertSame('', $evaluator->evaluate($links['about'], $degraded), '받지 못한 렌더에서 초안 페이지 링크가 봇 화면에 남는다');
        $this->assertSame('', $evaluator->evaluate($links['terms'], $degraded));
        $this->assertSame('https://example.com/c', $evaluator->evaluate($links['contact'], $degraded));
        $this->assertFalse((new ComponentHtmlMapper)->isRenderable(['if' => $button['if']], $degraded, $evaluator));

        // 다른 데이터 소스만 장애면 문서 링크는 그대로다
        $other = $this->context($documents, ['/page/draft-page' => true], ['boards']);
        $this->assertSame('/page/draft-page', $evaluator->evaluate($links['about'], $other));
        $this->assertTrue((new ComponentHtmlMapper)->isRenderable(['if' => $button['if']], $other, $evaluator));
    }

    /**
     * 홈 환영 카드의 소개 문서 단추도 서버 평가기에서 가용 여부로 가려진다.
     *
     * @scenario case=seo_bot_render
     *
     * @effects welcome_card_document_button_hidden_for_unavailable_document
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function welcome_card_button_is_hidden_for_an_unavailable_document_in_the_server_evaluator(): void
    {
        $button = $this->find($this->layout('partials/home/_welcome_card.json'), fn (array $node) => ($node['id'] ?? null) === 'welcome_learn_more');
        $this->assertNotNull($button);
        $mapper = new ComponentHtmlMapper;
        $evaluator = app(ExpressionEvaluator::class);
        $renderable = fn (array $documents, ?array $items) => $mapper->isRenderable(['if' => $button['if']], $this->context($documents, $items), $evaluator);

        $this->assertFalse($renderable(['about' => '/page/none'], ['/page/none' => false]));
        $this->assertFalse($renderable([], ['/page/about' => false]));
        $this->assertFalse($renderable(['about' => ''], ['/page/about' => true]));
        $this->assertTrue($renderable(['about' => '/page/intro'], ['/page/intro' => true]));
        $this->assertTrue($renderable(['about' => '/page/intro'], null));
    }
}
