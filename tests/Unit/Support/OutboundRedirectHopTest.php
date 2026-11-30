<?php

namespace Tests\Unit\Support;

use App\Exceptions\OutboundRedirectBlockedException;
use App\Support\OutboundRedirectGuard;
use App\Support\OutboundUrlValidator;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 가드가 실제 Guzzle 리다이렉트 추종을 중간에서 끊는지 잰다.
 *
 * `Http::fake()` 는 Guzzle 핸들러를 통째로 대체하므로 리다이렉트가 실제로 따라가지지 않는다 —
 * 옵션 단언만으로는 "가드가 실제로 막는다" 를 증명하지 못한다. 여기서는 응답 큐를 쥔 MockHandler 를
 * 실제 Guzzle 클라이언트에 꽂고, **두 번째 응답이 소비되지 않았음**(`$queue->count()`)으로 센다.
 *
 * @scenario-manifest tests/scenarios/outbound-redirect-revalidation.yaml
 */
class OutboundRedirectHopTest extends TestCase
{
    /** @var array<int, string> 실제로 전송된 요청의 URI (가장 바깥 핸들러에서 기록) */
    private array $requests = [];

    /**
     * 가드 옵션을 단 Guzzle 클라이언트와 응답 큐를 만듭니다.
     *
     * 요청 기록은 `$this->requests` 에 쌓는다 — 배열을 반환해 구조분해로 받으면 참조가 끊겨
     * 기록이 빈 배열로 보인다.
     *
     * @param  array<int, Response>  $responses  응답 큐
     * @param  int  $max  홉 상한
     * @return array{0: Client, 1: MockHandler} [클라이언트, 응답 큐]
     */
    private function client(array $responses, int $max = OutboundRedirectGuard::DEFAULT_MAX_REDIRECTS): array
    {
        $this->requests = [];
        $queue = new MockHandler($responses);
        $stack = HandlerStack::create($queue);
        $stack->push(function (callable $handler) {
            return function ($request, array $options) use ($handler) {
                $this->requests[] = (string) $request->getUri();

                return $handler($request, $options);
            };
        });

        $options = OutboundRedirectGuard::options(
            static fn (string $url): bool => OutboundUrlValidator::isPublicHttpUrl($url, ['schemes' => ['http', 'https']]),
            $max,
        ) + ['handler' => $stack, 'http_errors' => false];

        return [new Client($options), $queue];
    }

    /**
     * 공개 호스트가 302 로 내부 주소를 가리키면 그 주소로 두 번째 요청이 나가지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=multi_hop_redirect__mock_handler
     *
     * @effects blocked_redirect_does_not_consume_the_next_response
     */
    #[Test]
    public function it_stops_before_requesting_an_internal_redirect_target(): void
    {
        [$client, $queue] = $this->client([
            new Response(302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            new Response(200, [], 'INTERNAL-SECRET'),
        ]);

        try {
            $client->get('https://public.example.test/redir');
            $this->fail('차단되어야 하는 리다이렉트를 따라갔습니다.');
        } catch (OutboundRedirectBlockedException $e) {
            $this->assertSame('http://169.254.169.254/latest/meta-data/', $e->url);
        }

        $this->assertCount(1, $this->requests, '두 번째 요청이 나갔습니다: '.implode(', ', $this->requests));
        $this->assertSame('https://public.example.test/redir', $this->requests[0]);
        $this->assertSame(1, $queue->count(), '두 번째 응답이 소비됐습니다(리다이렉트 추종).');
    }

    /**
     * 여러 홉을 거친 뒤 내부로 꺾이는 경우에도 그 홉에서 끊는다 — 앞선 공개 홉은 따라간다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=multi_hop_redirect__mock_handler
     *
     * @effects blocked_redirect_does_not_consume_the_next_response
     */
    #[Test]
    public function it_follows_public_hops_and_stops_at_the_internal_one(): void
    {
        [$client, $queue] = $this->client([
            new Response(302, ['Location' => 'https://hop2.example.test/next']),
            new Response(302, ['Location' => 'http://redis:6379/']),
            new Response(200, [], 'INTERNAL-SECRET'),
        ]);

        try {
            $client->get('https://hop1.example.test/start');
            $this->fail('차단되어야 하는 리다이렉트를 따라갔습니다.');
        } catch (OutboundRedirectBlockedException $e) {
            $this->assertSame('http://redis:6379/', $e->url);
        }

        $this->assertSame(
            ['https://hop1.example.test/start', 'https://hop2.example.test/next'],
            $this->requests,
            '공개 홉은 따라가고 내부 홉 직전에 멈춰야 합니다.',
        );
        $this->assertSame(1, $queue->count(), '내부 주소의 응답이 소비됐습니다.');
    }

    /**
     * 공개 주소로만 넘기는 리다이렉트는 끝까지 따라간다 — 정상 내려받기(릴리스 자산→S3)가 깨지지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=public_redirect_target__guard_closure
     *
     * @effects public_redirect_hops_stay_allowed
     */
    #[Test]
    public function it_follows_a_fully_public_redirect_chain(): void
    {
        [$client, $queue] = $this->client([
            new Response(302, ['Location' => 'https://codeload.example.test/o/r/zip/v1']),
            new Response(200, [], 'ZIPBYTES'),
        ]);

        $response = $client->get('https://api.github.com/repos/o/r/zipball/v1');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ZIPBYTES', (string) $response->getBody());
        $this->assertCount(2, $this->requests);
        $this->assertSame(0, $queue->count(), '정상 리다이렉트가 끝까지 따라가지지 않았습니다.');
    }

    /**
     * `file://` 로 꺾는 리다이렉트는 프로토콜 가드가 막는다 — 로컬 파일을 읽어 오지 못한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=protocol_downgrade_redirect__mock_handler
     *
     * @effects non_http_redirect_protocol_is_refused
     */
    #[Test]
    public function it_refuses_a_redirect_to_a_non_http_protocol(): void
    {
        [$client, $queue] = $this->client([
            new Response(302, ['Location' => 'file:///etc/passwd']),
            new Response(200, [], 'FILECONTENT'),
        ]);

        try {
            $client->get('https://public.example.test/to-file');
            $this->fail('file:// 로 꺾는 리다이렉트가 통과했습니다.');
        } catch (\Throwable $e) {
            // Guzzle 은 허용 프로토콜 밖이면 BadResponseException, 가드가 먼저 보면 전용 예외다 —
            // 어느 쪽이든 두 번째 응답이 소비되지 않은 것이 판정 기준이다.
            $this->assertNotInstanceOf(AssertionFailedError::class, $e);
        }

        $this->assertCount(1, $this->requests);
        $this->assertSame(1, $queue->count(), 'file:// 목적지의 응답이 소비됐습니다.');
    }

    /**
     * 홉 상한을 넘으면 더 따라가지 않는다 — 무한 리다이렉트로 요청을 소모하지 못한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=hop_limit_exceeded__mock_handler
     *
     * @effects redirect_hop_limit_is_declared
     */
    #[Test]
    public function it_stops_following_after_the_hop_limit(): void
    {
        [$client, $queue] = $this->client([
            new Response(302, ['Location' => 'https://a.example.test/2']),
            new Response(302, ['Location' => 'https://a.example.test/3']),
            new Response(302, ['Location' => 'https://a.example.test/4']),
            new Response(200, [], 'NEVER'),
        ], max: 2);

        try {
            $client->get('https://a.example.test/1');
            $this->fail('상한을 넘어 리다이렉트를 따라갔습니다.');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(AssertionFailedError::class, $e);
        }

        // 최초 요청 + 허용된 2 홉 = 3 회. 네 번째 응답은 남아 있어야 한다.
        $this->assertCount(3, $this->requests, '요청 횟수가 상한과 다릅니다: '.implode(', ', $this->requests));
        $this->assertSame(1, $queue->count());
    }
}
