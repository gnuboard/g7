<?php

namespace Tests\Unit\Rules;

use App\Rules\PublicOutboundUrl;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 서버가 대신 호출하는 주소 규칙의 거절 문구 — 스킴이 맞지 않는 공개 주소를 「내부 네트워크 주소」라고 안내하지 않는다.
 *
 * https 만 받는 지점(주소로 언어팩 설치)에 http 공개 주소를 넣으면 거절은 맞지만 원인은 스킴이다. 내부 주소 문구가
 * 나오면 운영자가 https 로 바꾸면 된다는 것을 알 수 없다. http·https 를 모두 받는 다른 지점의 문구는 그대로다.
 */
class PublicOutboundUrlSchemeMessageTest extends TestCase
{
    /**
     * 내부 주소 허용 설정을 끈 상태로 맞춥니다(저장된 운영 설정이 시험에 새지 않게).
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('g7_settings.core.security.allow_internal_outbound_urls', false);
    }

    /**
     * 규칙을 돌려 첫 거절 문구를 돌려줍니다.
     *
     * @param  PublicOutboundUrl  $rule  규칙
     * @param  string  $url  검사할 주소
     * @return string|null 거절 문구 (통과면 null)
     */
    private function message(PublicOutboundUrl $rule, string $url): ?string
    {
        $validator = validator(['url' => $url], ['url' => [$rule]]);

        return $validator->fails() ? $validator->errors()->first('url') : null;
    }

    /**
     * https 만 받는 지점에 http 공개 주소를 넣으면 「https 주소만」 문구로 거절하고, 내부 주소는 종전 문구 그대로다.
     *
     * @scenario case=https_only_rule
     *
     * @effects disallowed_web_scheme_is_rejected_with_scheme_message, internal_address_keeps_internal_message
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function http_public_address_on_https_only_rule_gets_scheme_message(): void
    {
        $rule = new PublicOutboundUrl(schemes: ['https'], allowInternalOptIn: false);
        $schemeMessage = __('validation.outbound_url.scheme_not_allowed', ['schemes' => 'https']);
        $internalMessage = __('validation.outbound_url.internal_not_allowed');

        $this->assertNotSame('validation.outbound_url.scheme_not_allowed', $schemeMessage, '문구 키가 번역되지 않았다');
        $this->assertStringContainsString('https', $schemeMessage);

        $this->assertSame($schemeMessage, $this->message($rule, 'http://example.com/pack.zip'));
        $this->assertSame($schemeMessage, $this->message($rule, 'HTTP://example.com/pack.zip'));
        // 스킴이 맞으면 내부 주소 판정으로 간다
        $this->assertSame($internalMessage, $this->message($rule, 'https://127.0.0.1/pack.zip'));
        $this->assertSame($internalMessage, $this->message($rule, 'https://localhost/pack.zip'));
        $this->assertNull($this->message($rule, 'https://example.com/pack.zip'));
    }

    /**
     * http·https 를 모두 받는 지점(스케줄 주소·외부 API 주소)의 판정과 문구는 바뀌지 않는다.
     *
     * @scenario case=both_schemes_rule
     *
     * @effects rules_accepting_both_schemes_are_unchanged, internal_address_keeps_internal_message
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function rules_accepting_both_schemes_keep_their_messages(): void
    {
        $rule = new PublicOutboundUrl;
        $internalMessage = __('validation.outbound_url.internal_not_allowed');

        $this->assertNull($this->message($rule, 'http://example.com/hook'));
        $this->assertNull($this->message($rule, 'https://example.com/hook'));
        $this->assertSame($internalMessage, $this->message($rule, 'http://127.0.0.1/hook'));
        // 웹 주소가 아닌 스킴은 종전 문구 그대로
        $this->assertSame($internalMessage, $this->message($rule, 'ftp://example.com/hook'));

        Config::set('g7_settings.core.security.allow_internal_outbound_urls', true);
        $this->assertNull($this->message($rule, 'http://127.0.0.1/hook'));
        $this->assertSame(__('validation.outbound_url.invalid'), $this->message($rule, 'ftp://example.com/hook'));
    }

    /**
     * 새 문구가 한국어·영어와 번들 일본어팩에 모두 있다.
     *
     * @scenario case=message_catalog
     *
     * @effects scheme_message_exists_in_ko_en_ja
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function scheme_message_exists_in_korean_english_and_bundled_japanese(): void
    {
        foreach (['ko', 'en'] as $locale) {
            $message = __('validation.outbound_url.scheme_not_allowed', ['schemes' => 'https'], $locale);
            $this->assertNotSame('validation.outbound_url.scheme_not_allowed', $message, "{$locale} 문구가 없다");
            $this->assertStringContainsString('https', $message);
        }

        $japanese = require base_path('lang-packs/_bundled/g7-core-ja/backend/ja/validation.php');
        $this->assertIsString($japanese['outbound_url']['scheme_not_allowed'] ?? null);
        $this->assertStringContainsString(':schemes', $japanese['outbound_url']['scheme_not_allowed']);
    }
}
