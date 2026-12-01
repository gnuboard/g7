<?php

namespace Tests\Unit\Support;

use App\Exceptions\OutboundRedirectBlockedException;
use App\Support\OutboundRedirectGuard;
use App\Support\OutboundUrlValidator;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 리다이렉트 재검증 가드가 만드는 Guzzle 옵션과 판정 클로저를 직접 검증한다.
 *
 * 싱크별 통합 테스트는 `Http::fake()` 가 Guzzle 핸들러를 대체해 실제 리다이렉트를 따라가지 않으므로,
 * "가드가 실제로 막는다" 는 이 단위 검증(클로저 직접 호출)과 MockHandler 다중 홉 검증이 함께 증명한다.
 *
 * @scenario-manifest tests/scenarios/outbound-redirect-revalidation.yaml
 */
class OutboundRedirectGuardTest extends TestCase
{
    /**
     * 옵션은 리다이렉트를 따라가되 상한·프로토콜·재검증 콜백을 선언한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_options__shape
     *
     * @effects guard_declares_redirect_revalidation_options
     */
    #[Test]
    public function it_declares_followed_redirects_with_a_revalidation_callback(): void
    {
        $options = OutboundRedirectGuard::options(static fn (string $url): bool => true);

        $this->assertArrayHasKey('allow_redirects', $options);
        $this->assertSame(OutboundRedirectGuard::DEFAULT_MAX_REDIRECTS, $options['allow_redirects']['max']);
        $this->assertSame(['http', 'https'], $options['allow_redirects']['protocols']);
        $this->assertTrue($options['allow_redirects']['strict']);
        $this->assertFalse($options['allow_redirects']['referer']);
        $this->assertIsCallable($options['allow_redirects']['on_redirect']);
    }

    /**
     * 상한은 호출부가 낮출 수 있다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=guard_options__max_override
     *
     * @effects guard_declares_redirect_revalidation_options
     */
    #[Test]
    public function it_allows_the_caller_to_lower_the_hop_limit(): void
    {
        $options = OutboundRedirectGuard::options(static fn (string $url): bool => true, 2);

        $this->assertSame(2, $options['allow_redirects']['max']);
    }

    /**
     * 판정자가 거부한 홉에서는 예외를 던진다 — 클로저를 직접 꺼내 호출해 잰다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=internal_redirect_target__guard_closure
     *
     * @effects guard_closure_throws_on_disallowed_hop
     */
    #[Test]
    public function it_throws_when_a_hop_is_not_allowed(): void
    {
        $options = OutboundRedirectGuard::options(
            static fn (string $url): bool => OutboundUrlValidator::isPublicHttpUrl($url, ['schemes' => ['http', 'https']]),
        );
        $onRedirect = $options['allow_redirects']['on_redirect'];

        $this->expectException(OutboundRedirectBlockedException::class);

        $onRedirect(
            new Request('GET', 'https://public.example.test/redir'),
            new Response(302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            new Uri('http://169.254.169.254/latest/meta-data/'),
        );
    }

    /**
     * 예외는 차단된 주소를 보관해 호출부가 로그·사유에 쓸 수 있게 한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=internal_redirect_target__guard_closure
     *
     * @effects guard_closure_throws_on_disallowed_hop
     */
    #[Test]
    public function the_exception_carries_the_blocked_url(): void
    {
        $options = OutboundRedirectGuard::options(static fn (string $url): bool => false);
        $onRedirect = $options['allow_redirects']['on_redirect'];

        try {
            $onRedirect(
                new Request('GET', 'https://public.example.test/redir'),
                new Response(302, ['Location' => 'http://redis:6379/']),
                new Uri('http://redis:6379/'),
            );
            $this->fail('차단되어야 하는 홉에서 예외가 나오지 않았습니다.');
        } catch (OutboundRedirectBlockedException $e) {
            $this->assertSame('http://redis:6379/', $e->url);
        }
    }

    /**
     * 판정자가 허용한 홉은 그대로 지나간다 — 정상 리다이렉트(GitHub 릴리스→S3)를 깨지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=public_redirect_target__guard_closure
     *
     * @effects public_redirect_hops_stay_allowed
     */
    #[Test]
    public function it_lets_a_public_hop_through(): void
    {
        $seen = [];
        $options = OutboundRedirectGuard::options(static function (string $url) use (&$seen): bool {
            $seen[] = $url;

            return OutboundUrlValidator::isPublicHttpUrl($url, ['schemes' => ['http', 'https']]);
        });

        ($options['allow_redirects']['on_redirect'])(
            new Request('GET', 'https://api.github.com/repos/o/r/zipball/v1'),
            new Response(302, ['Location' => 'https://codeload.example.test/o/r/zip/v1']),
            new Uri('https://codeload.example.test/o/r/zip/v1'),
        );

        $this->assertSame(['https://codeload.example.test/o/r/zip/v1'], $seen);
    }
}
