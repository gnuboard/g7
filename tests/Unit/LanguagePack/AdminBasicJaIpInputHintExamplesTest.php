<?php

namespace Tests\Unit\LanguagePack;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 관리자 템플릿 일본어팩의 접근 제한 IP 입력 안내가 원문(ko)과 같은 입력 예시를 든다.
 *
 * 키가 있으면 키 대조는 통과하므로, 원문에 예시(와일드카드 `10.1.2.*`)가 더해져도 번역이 옛 문구로 남는 것은
 * 드러나지 않는다 — 일본어 운영자만 와일드카드를 쓸 수 있다는 것을 입력 안내에서 알 수 없게 된다.
 */
class AdminBasicJaIpInputHintExamplesTest extends TestCase
{
    /**
     * 화면 번역 파일에서 접근 제한 IP 입력 안내를 읽습니다.
     *
     * @param  string  $path  저장소 기준 경로
     * @return string 안내 문구
     */
    private function hint(string $path): string
    {
        $data = json_decode((string) file_get_contents(base_path($path)), true, 512, JSON_THROW_ON_ERROR);

        return (string) ($data['settings']['security']['ip_restriction']['ip_placeholder'] ?? '');
    }

    /**
     * 원문이 드는 주소 예시(단일 IP·CIDR·와일드카드)가 일본어 안내에도 모두 있다.
     *
     * @scenario case=admin_ja_ip_input_hint
     *
     * @effects japanese_ip_input_hint_carries_source_address_examples
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function japanese_hint_carries_every_address_example_of_the_korean_source(): void
    {
        $source = $this->hint('templates/_bundled/sirsoft-admin_basic/lang/partial/ko/admin.json');
        $japanese = $this->hint('lang-packs/_bundled/g7-template-sirsoft-admin_basic-ja/frontend/partial/admin.json');

        preg_match_all('/\d+(?:\.(?:\d+|\*)){3}(?:\/\d+)?/', $source, $matches);
        $examples = $matches[0];

        $this->assertNotSame('', $japanese, '일본어 안내가 없다');
        $this->assertGreaterThanOrEqual(3, count($examples), '원문에서 주소 예시를 찾지 못했다 — 훑기가 빗나갔다');
        $this->assertContains('10.1.2.*', $examples);
        foreach ($examples as $example) {
            $this->assertStringContainsString($example, $japanese, "일본어 안내에 예시 {$example} 가 없다");
        }
        $this->assertStringContainsString('ワイルドカード', $japanese);
    }
}
