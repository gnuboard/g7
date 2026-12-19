<?php

namespace Tests\Unit\Extension\Integrity;

use App\Extension\Integrity\PackageSigner;
use App\Extension\Integrity\SignatureBackend;
use App\Extension\Integrity\SodiumExtension;
use Tests\TestCase;

/**
 * 서명 확인 방식 판정 (7.2.3) — sodium 확장 → 순수 PHP(sodium_compat) → 확인 불가.
 *
 * 공유 호스팅에는 sodium 확장이 없는 서버가 흔하다. 종전에는 그 서버에서 서명된 공식 배포본도 「검증 불가」로 떨어졌다.
 * 순수 PHP 대체는 **확인에만** 쓴다 — 서명 생성(`extension:sign`·`extension:keygen`)은 sodium 확장을 요구한다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class SignatureBackendTest extends TestCase
{
    /**
     * 시험마다 순수 PHP 의 확장 위임 차단을 되돌린다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        \ParagonIE_Sodium_Compat::$disableFallbackForUnitTests = false;
        SodiumExtension::$forceForTests = null;

        parent::tearDown();
    }

    /**
     * 설정값별 판정 — auto 는 확장 우선, native/compat 강제, none 은 확인 끔.
     *
     * @scenario case=signature_backend_resolve
     *
     * @effects signature_backend_falls_back_to_pure_php_for_verification
     *
     * @return void 반환값 없음
     */
    public function test_resolve_follows_setting(): void
    {
        $this->assertTrue(SignatureBackend::compatAvailable(), 'sodium_compat 은 코어 의존성이다');

        config(['app.update.signature_backend' => 'auto']);
        $this->assertSame(SignatureBackend::nativeAvailable() ? SignatureBackend::Native : SignatureBackend::Compat, SignatureBackend::resolve());

        config(['app.update.signature_backend' => 'compat']);
        $this->assertSame(SignatureBackend::Compat, SignatureBackend::resolve());

        config(['app.update.signature_backend' => 'none']);
        $this->assertSame(SignatureBackend::None, SignatureBackend::resolve());
        $this->assertTrue(SignatureBackend::disabledBySetting());
        $this->assertFalse(SignatureBackend::None->canVerify());

        config(['app.update.signature_backend' => 'native']);
        $this->assertSame(SignatureBackend::nativeAvailable() ? SignatureBackend::Native : SignatureBackend::None, SignatureBackend::resolve());
    }

    /**
     * sodium 확장이 없는 서버 — auto 는 순수 PHP 로 확인하고, 서명 생성(키 만들기·ZIP 서명)은 거절한다.
     *
     * 순수 PHP 구현은 확인 전용이다 — 서명은 개인키를 다루므로 검증된 확장에서만 만든다(계획 §5).
     *
     * @scenario case=signature_backend_resolve
     *
     * @effects signature_backend_falls_back_to_pure_php_for_verification
     *
     * @return void 반환값 없음
     */
    public function test_without_extension_verifies_with_compat_and_refuses_signing(): void
    {
        SodiumExtension::$forceForTests = false;

        config(['app.update.signature_backend' => 'auto']);
        $this->assertSame(SignatureBackend::Compat, SignatureBackend::resolve());

        config(['app.update.signature_backend' => 'native']);
        $this->assertSame(SignatureBackend::None, SignatureBackend::resolve(), '확장을 강제했는데 없으면 확인 불가');

        $signer = app(PackageSigner::class);

        try {
            $signer->generateKey('acme');
            $this->fail('확장 없이 키를 만들면 안 된다');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('extensions.commands.keygen.sodium_missing'), $e->getMessage());
        }

        SodiumExtension::$forceForTests = true;
        $this->assertArrayHasKey('public_key', $signer->generateKey('acme'), '확장이 있으면 키를 만든다');
    }

    /**
     * 같은 서명 집합으로 확장·순수 PHP 의 판정이 같다 — 정상 서명 통과, 변조 서명·변조 본문 거부, 잘못된 길이는 예외 없이 거부.
     *
     * @scenario case=signature_backend_resolve
     *
     * @effects signature_backend_falls_back_to_pure_php_for_verification
     *
     * @return void 반환값 없음
     */
    public function test_native_and_compat_agree(): void
    {
        if (! SignatureBackend::nativeAvailable()) {
            $this->markTestSkipped('서명을 만들려면 sodium 확장이 필요하다');
        }

        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $public = sodium_crypto_sign_publickey($pair);
        $message = 'g7-7.2.3.zip|sha256|size';
        $signature = sodium_crypto_sign_detached($message, $secret);
        $tampered = $signature;
        $tampered[0] = chr(ord($tampered[0]) ^ 1);

        // 순수 PHP 경로가 확장으로 위임하지 않게 막는다 — 확장 없는 서버와 같은 계산을 하게 한다
        \ParagonIE_Sodium_Compat::$disableFallbackForUnitTests = true;

        foreach ([SignatureBackend::Native, SignatureBackend::Compat] as $backend) {
            $this->assertTrue($backend->verifyDetached($signature, $message, $public), $backend->value.' 정상 서명');
            $this->assertFalse($backend->verifyDetached($tampered, $message, $public), $backend->value.' 변조 서명');
            $this->assertFalse($backend->verifyDetached($signature, $message.'x', $public), $backend->value.' 변조 본문');
            $this->assertFalse($backend->verifyDetached('short', $message, $public), $backend->value.' 길이 오류');
        }

        $this->assertFalse(SignatureBackend::None->verifyDetached($signature, $message, $public));
    }
}
