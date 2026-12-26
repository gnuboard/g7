<?php

namespace Tests\Unit\Support;

use App\Support\SecretLinkMasker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 주소에 실린 비밀 값 가림 테스트
 */
class SecretLinkMaskerTest extends TestCase
{
    private const TOKEN = 'aB3dE6gH9jK2mN5pQ8sT1vW4yZ7bC0eF3hJ6kM9nP2q';

    /**
     * 가려야 하는 글과 결과를 돌려줍니다.
     *
     * @return array<string, array{0: string, 1: string}> 원문과 기대 결과
     */
    public static function masked(): array
    {
        return [
            'query token' => ['/reset?token=abc&email=a', '/reset?token=******&email=a'],
            'escaped query' => ['<a href="/x?a=1&amp;sig=zz">', '<a href="/x?a=1&amp;sig=******">'],
            'path token at the end' => ['/shop/personal-payment/'.self::TOKEN, '/shop/personal-payment/******'],
            'path token before a full stop' => ['보기 /p/'.self::TOKEN.'. 끝', '보기 /p/******. 끝'],
            'path token before a query' => ['"/p/'.self::TOKEN.'?result=ok"', '"/p/******?result=ok"'],
            'path token before korean' => ['/p/'.self::TOKEN.'입니다', '/p/******입니다'],
        ];
    }

    /**
     * 쿼리와 경로의 비밀 값을 가린다.
     *
     * @scenario surface=admin_member_notifications
     *
     * @effects secret_link_masker_masks_query_and_path_tokens
     *
     * @param  string  $text  원문
     * @param  string  $expected  기대 결과
     * @return void 반환값 없음
     */
    #[DataProvider('masked')]
    public function test_masks_secret_values(string $text, string $expected): void
    {
        $this->assertSame($expected, SecretLinkMasker::mask($text));
        $this->assertTrue(SecretLinkMasker::hasSecret($text));
    }

    /**
     * 비밀이 아닌 긴 주소·파일 이름·base64 조각은 그대로 둔다.
     *
     * @scenario surface=admin_member_notifications
     *
     * @effects secret_link_masker_masks_query_and_path_tokens
     *
     * @return void 반환값 없음
     */
    public function test_leaves_ordinary_addresses_alone(): void
    {
        foreach ([
            '/board/notice/a-very-long-lowercase-slug-for-a-post-title-2026-12',
            '/storage/images/'.self::TOKEN.'.png',
            'data:image/png;base64,AAAA/'.self::TOKEN.'/BBBB==',
            '/mypage/orders?page=2',
        ] as $text) {
            $this->assertSame($text, SecretLinkMasker::mask($text));
            $this->assertFalse(SecretLinkMasker::hasSecret($text));
        }
        $this->assertNull(SecretLinkMasker::mask(null));
    }
}
