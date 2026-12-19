<?php

namespace App\Extension\Integrity;

/**
 * 진짜 sodium 확장이 로드됐는지 한 곳에서 판정한다.
 *
 * 순수 PHP sodium_compat 은 전역 `sodium_*` 함수를 폴리필하므로 `function_exists` 로는 확장을 가려낼 수 없다 —
 * `extension_loaded('sodium')` 로 본다. 서명 확인 방식 판정(SignatureBackend)과 서명 생성 거절(PackageSigner·keygen)이 같은 기준을 쓴다.
 */
final class SodiumExtension
{
    /**
     * 시험 전용 — 확장 유무를 강제한다(null 이면 실제 환경). 확장을 내릴 수 없는 시험 서버에서
     * 「확장 없음 → 순수 PHP 로 확인」·「순수 PHP 로는 서명을 만들지 않는다」를 재려고 둔다.
     *
     * @internal
     *
     * @var bool|null
     */
    public static ?bool $forceForTests = null;

    /**
     * sodium 확장이 로드됐는지 판정합니다.
     *
     * @return bool 로드됐으면 true
     */
    public static function loaded(): bool
    {
        return self::$forceForTests ?? extension_loaded('sodium');
    }
}
