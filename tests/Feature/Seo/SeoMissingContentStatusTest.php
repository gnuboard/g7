<?php

namespace Tests\Feature\Seo;

use App\Seo\BotDetector;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Seo\Contracts\SeoRendererInterface;
use App\Seo\DataSourceResolver;
use App\Seo\SeoCacheRegenerator;
use App\Seo\SeoCacheStatsService;
use App\Seo\SeoMiddleware;
use App\Seo\SeoRenderer;
use App\Seo\TemplateRouteResolver;
use App\Services\LayoutService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 검색봇에게 없는 문서는 404, 옮겨진 문서는 301 로 답한다
 *
 * 종전에는 데이터 API 가 404 여도 대체값으로 그린 화면을 HTTP 200 으로 주고 캐시에 저장했다 — 지워진 글이 검색 결과에 계속 남는다.
 */
class SeoMissingContentStatusTest extends TestCase
{
    /** 오류 화면을 선언한 404 처리 */
    private const ERROR_PAGE = ['404' => ['handler' => 'showErrorPage', 'params' => ['target' => 'content']]];

    /**
     * 데이터 소스 하나를 부르고 「없는 화면」 판정을 돌려줍니다.
     *
     * @param  int  $status  API 응답 상태
     * @param  array<string, mixed>  $body  API 응답 본문
     * @param  array<string, mixed>|null  $errorHandling  데이터 소스의 오류 처리 선언
     * @return array{data_source: string, redirect_to: string|null}|null 판정
     */
    private function missingFor(int $status, array $body, ?array $errorHandling): ?array
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response($body, $status)]);
        $resolver = new DataSourceResolver;
        $resolver->resolve([array_filter(['id' => 'post', 'endpoint' => '/api/posts/1', 'method' => 'GET', 'errorHandling' => $errorHandling])], ['post'], [], 'ko');

        return $resolver->missingContent();
    }

    /**
     * 404 이고 오류 화면을 선언한 데이터 소스만 없는 화면으로 본다.
     *
     * @scenario case=undeclared_404
     *
     * @effects bot_missing_content_returns_404
     *
     * @return void 반환값 없음
     */
    public function test_only_declared_404_marks_missing(): void
    {
        $this->assertSame(['data_source' => 'post', 'redirect_to' => null], $this->missingFor(404, [], self::ERROR_PAGE));
        $this->assertSame(
            ['data_source' => 'post', 'redirect_to' => '/board/new/1'],
            $this->missingFor(404, ['errors' => ['redirect_to' => '/board/new/1']], ['404' => ['handler' => 'conditions', 'conditions' => [
                ['if' => '{{error.errors?.redirect_to}}', 'then' => ['handler' => 'navigate']],
                ['then' => ['handler' => 'showErrorPage']],
            ]]]),
            '조건 분기 안에 든 오류 화면 선언도 알아본다',
        );

        $this->assertNull($this->missingFor(404, [], null), '선언이 없으면 종전대로 대체값으로 그린다');
        $this->assertNull($this->missingFor(404, [], ['404' => ['handler' => 'suppress']]));
        $this->assertNull($this->missingFor(403, [], self::ERROR_PAGE + ['403' => ['handler' => 'showErrorPage']]));
        $this->assertNull($this->missingFor(500, [], self::ERROR_PAGE));
        $this->assertNull($this->missingFor(200, ['data' => ['id' => 1]], self::ERROR_PAGE));
    }

    /**
     * 판정은 resolve 한 번의 결과다 — 해석기는 싱글턴이라 앞 렌더의 판정이 남으면 정상 글이 404 가 된다.
     *
     * @scenario case=found
     *
     * @effects bot_missing_content_returns_404
     *
     * @return void 반환값 없음
     */
    public function test_verdict_resets_on_each_resolve(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 404)->push(['data' => ['id' => 2]], 200)]);
        $resolver = new DataSourceResolver;
        $sources = [['id' => 'post', 'endpoint' => '/api/posts/1', 'method' => 'GET', 'errorHandling' => self::ERROR_PAGE]];

        $resolver->resolve($sources, ['post'], [], 'ko');
        $this->assertNotNull($resolver->missingContent());
        $resolver->resolve($sources, ['post'], [], 'ko');
        $this->assertNull($resolver->missingContent());
    }

    /**
     * 기본 사용자 템플릿에서 없는 문서 오류 화면을 선언한 공개 화면이 모두 같은 판정을 받는다.
     *
     * @scenario case=bundled_screens
     *
     * @effects bot_missing_content_returns_404
     *
     * @param  string  $layout  레이아웃 경로
     * @param  string  $sourceId  문서를 주는 데이터 소스
     * @return void 반환값 없음
     */
    #[DataProvider('documentScreens')]
    public function test_bundled_document_screens_declare_missing(string $layout, string $sourceId): void
    {
        $json = json_decode((string) file_get_contents(base_path("templates/_bundled/sirsoft-basic/layouts/{$layout}.json")), true);
        $source = collect($json['data_sources'])->firstWhere('id', $sourceId);
        $this->assertContains($sourceId, $json['meta']['seo']['data_sources']);
        unset($source['if'], $source['conditions'], $source['params']);

        Http::fake(['*' => Http::response([], 404)]);
        $resolver = new DataSourceResolver;
        $resolver->resolve([$source], [$sourceId], ['slug' => 'x', 'id' => '1', 'uuid' => 'y'], 'ko');

        $this->assertSame($sourceId, $resolver->missingContent()['data_source'] ?? null);
    }

    /**
     * 없는 문서 오류 화면을 선언한 공개 화면 목록.
     *
     * @return array<string, array{0: string, 1: string}> 이름 => [레이아웃, 데이터 소스]
     */
    public static function documentScreens(): array
    {
        return [
            '게시판 목록' => ['board/index', 'posts'],
            '글 보기' => ['board/show', 'post'],
            '상품 상세' => ['shop/show', 'product'],
            '기획전' => ['shop/exhibition', 'exhibition'],
            '회원 프로필' => ['users/show', 'profile'],
            '회원 작성글' => ['users/posts', 'userProfile'],
            '안내 페이지' => ['page/show', 'page'],
        ];
    }

    /**
     * 봇 요청이 실제 렌더러를 지나 404 또는 301 로 끝나고 저장되지 않는다.
     *
     * 해석기·렌더러·미들웨어를 이어 붙여 재므로, 렌더러가 판정을 넘기지 않으면 여기서 200 이 된다.
     *
     * @scenario case=bot_request
     *
     * @effects bot_missing_content_returns_404, bot_moved_content_returns_301, missing_content_not_cached
     *
     * @param  string  $layout  레이아웃 경로
     * @param  string  $sourceId  문서를 주는 데이터 소스
     * @return void 반환값 없음
     */
    #[DataProvider('documentScreens')]
    public function test_bot_request_ends_in_404_or_301(string $layout, string $sourceId): void
    {
        $json = json_decode((string) file_get_contents(base_path("templates/_bundled/sirsoft-basic/layouts/{$layout}.json")), true);
        // 문서 자료원 하나만 남긴다 — 부모 레이아웃·조각을 합치지 않아 화면 노드는 그릴 것이 없다
        $json = ['components' => [], 'meta' => ['seo' => ['enabled' => true, 'data_sources' => [$sourceId]]],
            'data_sources' => [collect($json['data_sources'])->firstWhere('id', $sourceId)]];
        $this->mock(TemplateRouteResolver::class)->shouldReceive('resolve')->andReturn([
            'templateIdentifier' => 'sirsoft-basic', 'layoutName' => $layout, 'moduleIdentifier' => null, 'routeMeta' => [],
            'routeParams' => ['slug' => 'x', 'id' => '1', 'product_code' => 'p', 'userId' => '1'],
        ]);
        $this->mock(LayoutService::class)->shouldReceive('getLayout')->andReturn($json);

        $answers = [
            [404, null, [], 404],
            [301, 'https://example.com/board/new/1', ['errors' => ['redirect_to' => '/board/new/1']], 404],
            [200, null, ['data' => ['id' => 1]], 200],
        ];
        foreach ($answers as [$expected, $location, $body, $apiStatus]) {
            Http::swap(new Factory);
            Http::fake(['*' => Http::response($body, $apiStatus)]);
            $response = $this->bot(null, $expected === 200, [], app()->make(SeoRenderer::class));
            $this->assertSame([$expected, $location], [$response->getStatusCode(), $response->headers->get('Location')]);
        }
    }

    /**
     * 봇 요청을 보내고 응답을 돌려줍니다.
     *
     * @param  array{data_source: string, redirect_to: string|null}|null  $missing  없는 화면 판정
     * @param  bool  $cached  캐시에 저장되어야 하는지
     * @param  array<string, string>  $query  쿼리
     * @param  SeoRendererInterface|null  $realRenderer  실제 렌더러 (없으면 판정을 그대로 넣는 흉내)
     * @return Response 응답
     */
    private function bot(?array $missing, bool $cached, array $query = [], ?SeoRendererInterface $realRenderer = null): Response
    {
        config(['g7_settings.core.seo.bot_detection_enabled' => true, 'app.url' => 'https://example.com', 'app.locale' => 'ko', 'app.supported_locales' => ['ko', 'en']]);
        RateLimiter::clear('seo-render:127.0.0.1');
        RateLimiter::clear('seo-stats:127.0.0.1');
        $detector = $this->createMock(BotDetector::class);
        $detector->method('isBot')->willReturn(true);
        $cache = $this->createMock(SeoCacheManagerInterface::class);
        $cache->method('get')->willReturn(null);
        $cache->expects($cached ? $this->once() : $this->never())->method('putWithLayout');
        $renderer = $this->createMock(SeoRendererInterface::class);
        $renderer->method('render')->willReturnCallback(function (Request $request) use ($missing) {
            $request->attributes->set('seo_missing_content', $missing);

            return '<html>화면</html>';
        });

        return (new SeoMiddleware($detector, $cache, $realRenderer ?? $renderer, $this->createMock(SeoCacheStatsService::class)))
            ->handle(Request::create('/board/free/1', 'GET', $query), fn () => response('SPA'));
    }

    /**
     * 없는 글은 404 와 렌더한 화면, 정상 글은 200 과 캐시 저장이다.
     *
     * @scenario case=declared_404
     *
     * @effects bot_missing_content_returns_404, missing_content_not_cached
     *
     * @return void 반환값 없음
     */
    public function test_missing_content_is_404_and_not_cached(): void
    {
        $response = $this->bot(['data_source' => 'post', 'redirect_to' => null], false);
        $this->assertSame([404, '<html>화면</html>'], [$response->getStatusCode(), $response->getContent()]);

        $this->assertSame(200, $this->bot(null, true)->getStatusCode());
    }

    /**
     * 옮겨진 글은 사이트 주소로 된 301 이고, 기본이 아닌 언어 요청은 새 주소에도 그 언어를 붙인다.
     *
     * @scenario case=moved
     *
     * @effects bot_moved_content_returns_301
     *
     * @return void 반환값 없음
     */
    public function test_moved_content_is_301_to_the_new_address(): void
    {
        $moved = ['data_source' => 'post', 'redirect_to' => '/board/new/1'];

        $response = $this->bot($moved, false);
        $this->assertSame([301, 'https://example.com/board/new/1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        $this->assertSame('https://example.com/board/new/1?locale=en', $this->bot($moved, false, ['locale' => 'en'])->headers->get('Location'));
    }

    /**
     * 사이트 밖을 가리키는 새 주소는 따르지 않고 404 로 답한다.
     *
     * @scenario case=offsite_location
     *
     * @effects bot_moved_content_returns_301
     *
     * @return void 반환값 없음
     */
    public function test_offsite_location_is_ignored(): void
    {
        foreach (['https://evil.example', '//evil.example/x', '/\\evil.example', 'board/new/1'] as $path) {
            $response = $this->bot(['data_source' => 'post', 'redirect_to' => $path], false);
            $this->assertSame(404, $response->getStatusCode(), $path);
            $this->assertNull($response->headers->get('Location'), $path);
        }
    }

    /**
     * 미리 데우기도 없는 문서의 화면을 저장하지 않는다.
     *
     * @scenario case=regenerate
     *
     * @effects missing_content_not_cached
     *
     * @return void 반환값 없음
     */
    public function test_regenerator_skips_missing_content(): void
    {
        config(['app.locale' => 'ko', 'app.supported_locales' => ['ko']]);
        $cache = $this->createMock(SeoCacheManagerInterface::class);
        $cache->expects($this->never())->method('putWithLayout');
        $renderer = $this->createMock(SeoRendererInterface::class);
        $renderer->method('render')->willReturnCallback(function (Request $request) {
            $request->attributes->set('seo_missing_content', ['data_source' => 'post', 'redirect_to' => null]);

            return '<html></html>';
        });

        $this->assertFalse((new SeoCacheRegenerator($renderer, $cache))->renderAndCache('/board/free/1'));
    }
}
