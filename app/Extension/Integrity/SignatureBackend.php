<?php

namespace App\Extension\Integrity;

/**
 * 이 서버가 패키지 서명(Ed25519)을 확인하는 방식.
 *
 * - Native: PHP sodium 확장
 * - Compat: 순수 PHP 구현(`paragonie/sodium_compat`) — sodium 확장이 없는 공유호스팅용. 확인에만 쓴다
 * - None: 확인할 수 없음(또는 설정으로 끔) — 서명이 있어도 `unverifiable` 이 되어 미서명 정책을 따른다
 *
 * sodium_compat 은 확장이 없을 때 전역 `sodium_*` 함수를 폴리필하므로 `function_exists('sodium_…')` 로는
 * 진짜 확장을 가려낼 수 없다 — 판정은 `extension_loaded('sodium')` 와 compat 클래스 존재로 한다.
 *
 * 설정 `app.update.signature_backend`(`G7_SIGNATURE_BACKEND`): auto | native | compat | none.
 *
 * @since 7.2.3
 */
enum SignatureBackend: string
{
    /** PHP sodium 확장 */
    case Native = 'native';

    /** 순수 PHP 구현(sodium_compat) */
    case Compat = 'compat';

    /** 확인할 수 없음 */
    case None = 'none';

    /** 설정 값: 자동 */
    public const SETTING_AUTO = 'auto';

    /**
     * 설정과 서버 환경으로 백엔드를 정합니다.
     *
     * @return self 이 서버의 서명 확인 방식
     */
    public static function resolve(): self
    {
        $setting = strtolower(trim((string) config('app.update.signature_backend', self::SETTING_AUTO)));

        return match ($setting) {
            'native' => self::nativeAvailable() ? self::Native : self::None,
            'compat' => self::compatAvailable() ? self::Compat : self::None,
            'none' => self::None,
            default => self::nativeAvailable() ? self::Native : (self::compatAvailable() ? self::Compat : self::None),
        };
    }

    /**
     * 확인이 설정으로 꺼졌는지 판정합니다.
     *
     * @return bool 설정 값이 none 이면 true
     */
    public static function disabledBySetting(): bool
    {
        return strtolower(trim((string) config('app.update.signature_backend', self::SETTING_AUTO))) === 'none';
    }

    /**
     * 진짜 sodium 확장이 로드됐는지 판정합니다 (서명 생성 가능 여부의 기준).
     *
     * @return bool sodium 확장이 있으면 true
     */
    public static function nativeAvailable(): bool
    {
        return SodiumExtension::loaded() && function_exists('sodium_crypto_sign_verify_detached');
    }

    /**
     * 순수 PHP 구현을 쓸 수 있는지 판정합니다.
     *
     * @return bool sodium_compat 클래스가 있으면 true
     */
    public static function compatAvailable(): bool
    {
        return class_exists(\ParagonIE_Sodium_Compat::class);
    }

    /**
     * 서명을 확인할 수 있는지 판정합니다.
     *
     * @return bool None 이 아니면 true
     */
    public function canVerify(): bool
    {
        return $this !== self::None;
    }

    /**
     * 분리 서명을 확인합니다.
     *
     * @param  string  $signature  64바이트 서명
     * @param  string  $message  서명 대상 문자열
     * @param  string  $publicKey  32바이트 공개키
     * @return bool 서명이 맞으면 true (None 이거나 형식 오류면 false)
     */
    public function verifyDetached(string $signature, string $message, string $publicKey): bool
    {
        try {
            return match ($this) {
                // 확장이 없거나 함수가 막힌 서버에서 Native 를 직접 써도 치명 오류가 나지 않게 확인한다
                self::Native => self::nativeAvailable() && sodium_crypto_sign_verify_detached($signature, $message, $publicKey),
                self::Compat => \ParagonIE_Sodium_Compat::crypto_sign_verify_detached($signature, $message, $publicKey),
                self::None => false,
            };
        } catch (\SodiumException|\TypeError|\RangeException) {
            return false;
        }
    }

    /**
     * 사람이 읽는 이름을 현재 로케일로 돌려줍니다.
     *
     * @return string 표시 이름 (sodium 확장 / 순수 PHP / 불가)
     */
    public function label(): string
    {
        return (string) __('extension_integrity.backend.'.$this->value);
    }
}
