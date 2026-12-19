<?php

namespace App\Exceptions;

use App\Extension\Integrity\PackageVerification;
use App\Extension\Integrity\PackageVerificationStatus;
use App\Support\PhpBinaryResolver;

/**
 * 패키지 무결성 검증이 설치·업데이트를 멈췄을 때의 예외.
 *
 * - 409 `package_unsigned`: 미서명·검증 불가 — `canContinue` 가 true 면 화면이 「미서명으로 계속」을 보여 같은 요청을
 *   `allow_unsigned=1` 로 다시 보낸다. 환경설정 「미서명 패키지 차단」이 켜져 있으면 false(계속 불가).
 * - 422 `package_signature_invalid`·`package_signer_untrusted`: 서명 불일치·미신뢰 키 — 늘 차단.
 *
 * 응답 `errors` 에는 표지(`package_unsigned`·`package_signature_invalid`·`package_signer_untrusted` 중 하나 = true)와
 * `integrity` 페이로드를 싣는다 — 화면이 같은 409 의 다른 계약(작업 잠금·의존 경고)과 이 거절을 가른다.
 *
 * @since 7.2.0
 */
class PackageIntegrityException extends \RuntimeException
{
    /** 미서명 표지·코드 */
    public const CODE_UNSIGNED = 'package_unsigned';

    /** 서명 불일치 표지·코드 */
    public const CODE_INVALID = 'package_signature_invalid';

    /** 미신뢰 키 표지·코드 */
    public const CODE_UNTRUSTED = 'package_signer_untrusted';

    /**
     * 예외를 만듭니다.
     *
     * @param  PackageVerification  $verification  검증 결과
     * @param  string  $integrityCode  표지 코드 (CODE_* 중 하나)
     * @param  bool  $canContinue  운영자 확인으로 계속할 수 있는지
     * @param  bool  $blockedByPolicy  「미서명 패키지 차단」 스위치로 막혔는지
     * @param  bool  $console  명령줄 출력용 문장인지 — 화면 단추 안내(「미서명으로 계속」을 눌러)를 뺀 문장을 쓴다
     */
    public function __construct(
        public readonly PackageVerification $verification,
        public readonly string $integrityCode,
        public readonly bool $canContinue = false,
        public readonly bool $blockedByPolicy = false,
        public readonly bool $console = false,
    ) {
        parent::__construct((string) __($this->getMessageKey(), $this->getMessageParams()));
    }

    /**
     * 같은 거절을 명령줄 문장으로 다시 만듭니다.
     *
     * 화면 응답(409) 문장은 경고 창의 「미서명으로 계속」 단추를 누르라고 안내한다. 명령줄에는 그 단추가 없고, 진행 방법은
     * 따로 출력하는 `--allow-unsigned` 안내다 — 화면 문장을 그대로 찍으면 누를 수 없는 단추를 안내한다.
     *
     * @return self 명령줄 문장의 예외 (판정·표지·페이로드는 같다)
     */
    public function forConsole(): self
    {
        return $this->console ? $this : new self($this->verification, $this->integrityCode, $this->canContinue, $this->blockedByPolicy, console: true);
    }

    /**
     * 응답 상태 코드를 돌려줍니다.
     *
     * @return int 409(미서명) 또는 422(불일치·미신뢰)
     */
    public function getStatusCode(): int
    {
        return $this->integrityCode === self::CODE_UNSIGNED ? 409 : 422;
    }

    /**
     * 응답 문장 키를 돌려줍니다.
     *
     * @return string 다국어 키
     */
    public function getMessageKey(): string
    {
        if ($this->integrityCode === self::CODE_UNSIGNED) {
            $unverifiable = $this->verification->status === PackageVerificationStatus::Unverifiable;

            if ($this->blockedByPolicy) {
                // 검증 불가는 「서명되지 않은」 패키지가 아니다 — 전용 차단 문장(7.2.3)
                if ($unverifiable && $this->verification->reason === 'verification_disabled') {
                    // 확인을 설정으로 끈 서버 — 「sodium 확장을 켜라」는 도움이 되지 않는다. 설정을 되돌리는 길을 알린다(7.2.3 실측 C2)
                    return $this->console
                        ? 'extension_integrity.errors.package_unverifiable_disabled_blocked_cli'
                        : 'extension_integrity.errors.package_unverifiable_disabled_blocked';
                }

                if ($unverifiable) {
                    return $this->console
                        ? 'extension_integrity.errors.package_unverifiable_blocked_cli'
                        : 'extension_integrity.errors.package_unverifiable_blocked';
                }

                return 'extension_integrity.errors.package_unsigned_blocked';
            }

            $key = $unverifiable
                ? 'extension_integrity.errors.package_unverifiable'
                : 'extension_integrity.errors.package_unsigned';

            return $this->console ? $key.'_cli' : $key;
        }

        return 'extension_integrity.errors.'.$this->integrityCode;
    }

    /**
     * 응답 문장 치환 값을 돌려줍니다.
     *
     * @return array<string, string> 치환 값
     */
    public function getMessageParams(): array
    {
        return [
            'reason' => (string) ($this->verification->reasonMessage() ?? ''),
            // 확인을 설정으로 끈 서버의 차단 문장이 설정 캐시 비우기 명령을 싣는다(이 서버의 PHP 경로)
            'command' => PhpBinaryResolver::artisanCommand('config:clear'),
        ];
    }

    /**
     * 응답 `errors` 칸 내용을 돌려줍니다.
     *
     * @return array<string, mixed> 표지 + integrity 페이로드
     */
    public function getErrors(): array
    {
        return [
            $this->integrityCode => true,
            'integrity' => $this->getPayload(),
        ];
    }

    /**
     * 화면·명령이 쓰는 검증 페이로드를 돌려줍니다.
     *
     * @return array<string, mixed> 페이로드
     */
    public function getPayload(): array
    {
        return $this->verification->toArray() + [
            'code' => $this->integrityCode,
            'can_continue' => $this->canContinue,
            'blocked_by_policy' => $this->blockedByPolicy,
        ];
    }
}
