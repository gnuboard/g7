<?php

namespace App\Support;

use App\Exceptions\OutboundRedirectBlockedException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

/**
 * 리다이렉트를 따라가되 **매 홉** 목적지를 다시 검사하는 Guzzle 옵션을 만든다.
 *
 * 최초 URL 만 검사하면 302 로 내부 주소를 가리키는 공개 호스트에 뚫린다 — 검증은 통과하고, 요청은
 * 내부망으로 나가고, 응답 본문이 되돌아온다. 전면 비추종은 쓰지 않는다: 업데이트 경로의 GitHub 릴리스가
 * S3 로 리다이렉트하므로 전면 차단하면 실제 설치가 깨진다.
 *
 * **싱크마다 손으로 옵션을 달지 않고 이 한 곳을 쓰는 이유**: 같은 결함군의 선행 신고에서 한 싱크만
 * 고치고 나머지를 빠뜨려 재발했다. 새 outbound 싱크는 이 옵션을 붙이는 것만으로 같은 기준을 받는다.
 *
 * 판정은 하지 않는다 — 어떤 주소를 허용할지는 싱크가 자기 정책(「내부 주소 허용」 설정 존중 여부,
 * https 전용 여부)에 맞춰 판정자로 넘긴다. 이 클래스는 그 판정자를 매 홉 부르고 거부를 예외로 끊는다.
 *
 * ```php
 * Http::timeout(30)
 *     ->withOptions(OutboundRedirectGuard::options(
 *         static fn (string $url): bool => OutboundUrlValidator::isPublicHttpUrl($url),
 *     ))
 *     ->get($url);
 * ```
 *
 * 방어 범위: **목적지 주소**다. DNS 재바인딩(검사 시점과 연결 시점 사이에 같은 이름이 내부 IP 로
 * 재해석되는 공격)은 막지 못한다 — `OutboundUrlValidator` 와 같은 경계다.
 *
 * @since 7.2.2
 */
final class OutboundRedirectGuard
{
    /** 기본 리다이렉트 홉 상한 */
    public const DEFAULT_MAX_REDIRECTS = 5;

    /**
     * 매 홉 재검증 Guzzle 옵션을 만듭니다.
     *
     * `protocols` 를 http·https 로 못박아 `file://`·`gopher://` 로 꺾이는 리다이렉트를 막고,
     * `strict` 로 301·302 에서도 원래 메서드를 유지하며(POST 가 조용히 GET 으로 바뀌지 않게),
     * `referer` 는 끈다(내부 주소가 Referer 헤더로 새지 않게).
     *
     * @param  callable(string): bool  $isAllowed  각 홉의 URL 을 허용할지 판정 (true 면 따라간다)
     * @param  int  $max  따라갈 홉 상한 (기본 5)
     * @return array{allow_redirects: array{max: int, protocols: array<int, string>, strict: bool, referer: bool, on_redirect: callable}} Guzzle 전송 옵션
     */
    public static function options(callable $isAllowed, int $max = self::DEFAULT_MAX_REDIRECTS): array
    {
        return [
            'allow_redirects' => [
                'max' => $max,
                'protocols' => ['http', 'https'],
                'strict' => true,
                'referer' => false,
                'on_redirect' => static function (
                    RequestInterface $request,
                    ResponseInterface $response,
                    UriInterface $uri,
                ) use ($isAllowed): void {
                    if (! $isAllowed((string) $uri)) {
                        throw new OutboundRedirectBlockedException((string) $uri);
                    }
                },
            ],
        ];
    }
}
