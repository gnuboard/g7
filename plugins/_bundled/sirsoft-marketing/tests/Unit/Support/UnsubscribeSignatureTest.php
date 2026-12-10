<?php

namespace Plugins\Sirsoft\Marketing\Tests\Unit\Support;

use Plugins\Sirsoft\Marketing\Support\UnsubscribeSignature;
use Plugins\Sirsoft\Marketing\Tests\PluginTestCase;

/**
 * 수신거부 링크 서명 (1.1.6)
 *
 * 만료 없는 HMAC-SHA256. 서명 대상은 `{uuid}|{channel}`, 키는 앱 키에서 용도 문자열로 파생한다. 비교는 시간 일정 비교다.
 */
class UnsubscribeSignatureTest extends PluginTestCase
{
    /** 시험 uuid */
    private const UUID = '0b9f3c2e-5d1a-4e8b-9c7d-2f6a1e4b8c90';

    /**
     * 같은 입력이면 늘 같은 64자 hex 서명이고, 서명 대상·키 파생이 계약대로다.
     *
     * @scenario case=deterministic
     *
     * @effects unsubscribe_signature_contract
     *
     * @return void 반환값 없음
     */
    public function test_signature_is_deterministic_and_follows_derivation(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);

        $sig = UnsubscribeSignature::sign(self::UUID, 'email_subscription');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $sig);
        $this->assertSame($sig, UnsubscribeSignature::sign(self::UUID, 'email_subscription'));

        $derived = hash_hmac('sha256', 'sirsoft-marketing.unsubscribe', (string) config('app.key'));
        $this->assertSame($derived, UnsubscribeSignature::key());
        $this->assertSame(hash_hmac('sha256', self::UUID.'|email_subscription', $derived), $sig);
        $this->assertNotSame(hash_hmac('sha256', self::UUID.'|email_subscription', (string) config('app.key')), $sig, '앱 키를 그대로 쓰지 않는다');
    }

    /**
     * 검증은 같은 회원, 같은 채널, 같은 앱 키에서만 통과한다. 대문자 hex 도 같은 서명으로 본다.
     *
     * @scenario case=verify
     *
     * @effects unsubscribe_signature_contract
     *
     * @return void 반환값 없음
     */
    public function test_verify_accepts_only_matching_input(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $sig = UnsubscribeSignature::sign(self::UUID, 'email_subscription');

        $this->assertTrue(UnsubscribeSignature::verify(self::UUID, 'email_subscription', $sig));
        $this->assertTrue(UnsubscribeSignature::verify(self::UUID, 'email_subscription', strtoupper($sig)));
        $this->assertFalse(UnsubscribeSignature::verify(self::UUID, 'sms_subscription', $sig));
        $this->assertFalse(UnsubscribeSignature::verify('11111111-2222-4333-8444-555555555555', 'email_subscription', $sig));
        $tampered = substr($sig, 0, 63).($sig[63] === '0' ? '1' : '0');
        $this->assertFalse(UnsubscribeSignature::verify(self::UUID, 'email_subscription', $tampered));
        $this->assertFalse(UnsubscribeSignature::verify(self::UUID, 'email_subscription', ''));
        $this->assertFalse(UnsubscribeSignature::verify('', 'email_subscription', $sig));

        // 앱 키를 바꾸면 이미 보낸 링크는 무효가 된다
        config(['app.key' => 'base64:'.base64_encode(str_repeat('z', 32))]);
        $this->assertFalse(UnsubscribeSignature::verify(self::UUID, 'email_subscription', $sig));
    }

    /**
     * 비교는 `hash_equals` 로 한다 — 문자열 비교 연산자(`===`, `==`, strcmp)로 서명을 대조하지 않는다.
     *
     * @scenario case=constant_time
     *
     * @effects unsubscribe_signature_contract
     *
     * @return void 반환값 없음
     */
    public function test_verify_uses_hash_equals(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionMethod(UnsubscribeSignature::class, 'verify'))->getFileName());
        $method = new \ReflectionMethod(UnsubscribeSignature::class, 'verify');
        $lines = array_slice(explode("\n", $source), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);
        $body = implode("\n", $lines);

        $this->assertStringContainsString('hash_equals(', $body);
        $this->assertStringNotContainsString('strcmp(', $body);
    }
}
