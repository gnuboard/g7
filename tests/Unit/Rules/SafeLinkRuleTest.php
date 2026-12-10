<?php

namespace Tests\Unit\Rules;

use App\Rules\SafeLinkRule;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 운영자 링크 주소 규칙(SafeLinkRule) 테스트
 *
 * 브라우저는 주소의 역슬래시(`\`)를 `/` 로 읽는다. `/\evil.com` 은 `/` 로 시작하고 `//` 로 시작하지 않아 사이트 안 경로로
 * 통과했지만, 브라우저에서는 `//evil.com`(외부 사이트)으로 이동했다. 이제 역슬래시가 든 값은 모두 거부한다.
 */
class SafeLinkRuleTest extends TestCase
{
    /**
     * 거부해야 하는 값.
     *
     * @return array<string, array{0: string}> 값
     */
    public static function rejectedProvider(): array
    {
        return [
            '역슬래시 우회 /\\host' => ['/\\evil.com'],
            '경로 안 역슬래시' => ['/a\\b'],
            '절대 주소 안 역슬래시' => ['https://example.com\\@evil.com'],
            '프로토콜 상대 주소' => ['//evil.com'],
            'javascript 스킴' => ['javascript:alert(1)'],
            '공백' => ['/a b'],
            '2049자' => ['/'.str_repeat('a', 2048)],
            // 잘못된 UTF-8 바이트가 섞이면 정규식 판정이 false 가 된다 — 그것을 통과로 보면 역슬래시 우회가 산다
            '잘못된 UTF-8 + 역슬래시 우회' => ['/\\evil.com/'.chr(255)],
            '잘못된 UTF-8 경로' => ['/a'.chr(255)],
        ];
    }

    /**
     * 통과해야 하는 값.
     *
     * @return array<string, array{0: string}> 값
     */
    public static function acceptedProvider(): array
    {
        return [
            '사이트 안 경로' => ['/path'],
            '쿼리 있는 경로' => ['/board/notice?page=2#top'],
            'https 주소' => ['https://example.com/a'],
            'http 주소' => ['http://example.com'],
            '2048자 경로' => ['/'.str_repeat('a', 2047)],
        ];
    }

    /**
     * 역슬래시·외부 우회·위험 스킴은 거부한다.
     *
     * @scenario case=rejects_unsafe_values
     *
     * @effects backslash_and_offsite_values_rejected
     *
     * @param  string  $value  검증할 값
     * @return void 반환값 없음
     */
    #[DataProvider('rejectedProvider')]
    public function test_rejects_unsafe_values(string $value): void
    {
        $this->assertTrue($this->fails($value), "거부해야 한다: {$value}");
    }

    /**
     * 사이트 안 경로와 http(s) 주소는 통과한다.
     *
     * @scenario case=accepts_safe_values
     *
     * @effects site_path_and_http_urls_accepted
     *
     * @param  string  $value  검증할 값
     * @return void 반환값 없음
     */
    #[DataProvider('acceptedProvider')]
    public function test_accepts_safe_values(string $value): void
    {
        $this->assertFalse($this->fails($value), "통과해야 한다: {$value}");
    }

    /**
     * 규칙을 돌려 실패했는지 돌려줍니다.
     *
     * @param  string  $value  검증할 값
     * @return bool 실패면 true
     */
    private function fails(string $value): bool
    {
        $failed = false;
        (new SafeLinkRule)->validate('link', $value, function () use (&$failed) {
            $failed = true;
        });

        return $failed;
    }
}
