<?php

namespace Tests\Unit\CoreUpdate;

use App\Console\Commands\Concerns\HandlesPackageIntegrity;
use App\CoreUpdate\CoreUpdateOrchestrator;
use App\Exceptions\PackageIntegrityException;
use App\Extension\Integrity\PackageVerification;
use App\Extension\Integrity\PackageVerificationStatus;
use App\Support\PhpBinaryResolver;
use Illuminate\Console\Command;
use Tests\TestCase;

/**
 * 웹 코어 업데이트가 단계 도중 무결성 거절로 멈출 때의 실패 화면 문장 (7.2.3).
 *
 * 종전 문장은 「미서명으로 계속을 눌러 …」로, 실패 화면에 없는 단추를 가리켰다. 이제 사유별 문장이 「파일은 바뀌지 않았다」를 알리고,
 * 화면은 페이로드(`error.integrity`)로 「다시 시작」·차단 설정 링크를 고른다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class CoreUpdateIntegrityFailureMessageTest extends TestCase
{
    /**
     * 사유별 문장 키 — 확인 불가·미서명·차단·불일치(미신뢰).
     *
     * @scenario case=core_web_start_unsigned
     *
     * @effects web_core_update_start_409_and_signature_available_flag
     *
     * @return void 반환값 없음
     */
    public function test_message_key_per_reason(): void
    {
        $unverifiable = new PackageIntegrityException(new PackageVerification(PackageVerificationStatus::Unverifiable, 'sodium_missing'), PackageIntegrityException::CODE_UNSIGNED, true);
        $unsigned = new PackageIntegrityException(PackageVerification::unsigned(), PackageIntegrityException::CODE_UNSIGNED, true);
        $blocked = new PackageIntegrityException(PackageVerification::unsigned(), PackageIntegrityException::CODE_UNSIGNED, false, true);
        $rejected = new PackageIntegrityException(new PackageVerification(PackageVerificationStatus::Untrusted, 'key_unknown'), PackageIntegrityException::CODE_UNTRUSTED, false);

        $this->assertSame('extension_integrity.errors.package_unverifiable_update_failed', CoreUpdateOrchestrator::integrityFailureMessageKey($unverifiable));
        $this->assertSame('extension_integrity.errors.package_unsigned_update_failed', CoreUpdateOrchestrator::integrityFailureMessageKey($unsigned));
        $this->assertSame('extension_integrity.errors.package_blocked_update_failed', CoreUpdateOrchestrator::integrityFailureMessageKey($blocked));
        $this->assertSame('extension_integrity.errors.package_rejected_update_failed', CoreUpdateOrchestrator::integrityFailureMessageKey($rejected));

        $payload = $unverifiable->getPayload();
        $this->assertTrue($payload['can_continue']);
        $this->assertSame('unverifiable', $payload['status']);
    }

    /**
     * 세 로케일 모두 문장이 있고, 「파일은 바뀌지 않음」을 알리며 화면 단추 이름(미서명으로 계속)을 가리키지 않는다.
     *
     * @scenario case=core_web_start_unsigned
     *
     * @effects console_unsigned_refusal_has_no_screen_wording
     *
     * @return void 반환값 없음
     */
    public function test_messages_exist_and_do_not_point_to_missing_button(): void
    {
        foreach (['unverifiable', 'unsigned', 'blocked', 'rejected'] as $kind) {
            $key = "extension_integrity.errors.package_{$kind}_update_failed";
            foreach (['ko', 'en', 'ja'] as $locale) {
                $text = (string) __($key, ['reason' => ''], $locale);
                $this->assertNotSame($key, $text, "{$locale} {$key}");
            }
            $this->assertStringContainsString('파일은 바뀌지 않았습니다', (string) __($key, ['reason' => ''], 'ko'));
            $this->assertStringNotContainsString('미서명으로 계속', (string) __($key, ['reason' => ''], 'ko'));
        }
    }

    /**
     * 확인을 설정으로 끈 서버(G7_SIGNATURE_BACKEND=none)의 차단은 「sodium 확장을 켜라」 대신 설정을 되돌리는 길과 명령을 알린다.
     * 확장이 없어 확인하지 못한 서버(sodium_missing)는 종전대로 확장을 켜라고 한다. 웹·명령줄·명령줄 안내 줄 모두.
     *
     * @scenario case=signature_backend_resolve
     *
     * @effects unverifiable_by_setting_points_to_setting_not_sodium
     *
     * @return void 반환값 없음
     */
    public function test_blocked_by_disabled_setting_points_to_the_setting(): void
    {
        $disabled = new PackageVerification(PackageVerificationStatus::Unverifiable, 'verification_disabled');
        $missing = new PackageVerification(PackageVerificationStatus::Unverifiable, 'sodium_missing');

        $web = new PackageIntegrityException($disabled, PackageIntegrityException::CODE_UNSIGNED, false, true);
        $this->assertSame('extension_integrity.errors.package_unverifiable_disabled_blocked', $web->getMessageKey());
        $this->assertStringContainsString('G7_SIGNATURE_BACKEND', $web->getMessage());
        $this->assertStringContainsString(PhpBinaryResolver::artisanCommand('config:clear'), $web->getMessage());
        $this->assertStringNotContainsString('sodium', $web->getMessage());
        $this->assertSame('extension_integrity.errors.package_unverifiable_disabled_blocked_cli', $web->forConsole()->getMessageKey());

        $sodium = new PackageIntegrityException($missing, PackageIntegrityException::CODE_UNSIGNED, false, true);
        $this->assertSame('extension_integrity.errors.package_unverifiable_blocked', $sodium->getMessageKey());

        $command = new class extends Command
        {
            use HandlesPackageIntegrity;

            protected $signature = 'g7test:hint';

            /**
             * 보호 메서드를 시험에 연다.
             *
             * @param  PackageIntegrityException  $e  거절
             * @return string 안내 줄
             */
            public function hint(PackageIntegrityException $e): string
            {
                return $this->blockedHintFor($e);
            }
        };
        $this->assertStringContainsString(PhpBinaryResolver::artisanCommand('config:clear'), $command->hint($web));
        $this->assertStringNotContainsString('sodium', $command->hint($web));
        $this->assertStringContainsString('sodium', $command->hint($sodium));

        foreach (['ko', 'en', 'ja'] as $locale) {
            foreach (['errors.package_unverifiable_disabled_blocked', 'errors.package_unverifiable_disabled_blocked_cli', 'commands.unverifiable_disabled_blocked_hint'] as $key) {
                $this->assertNotSame("extension_integrity.{$key}", (string) __("extension_integrity.{$key}", [], $locale), "{$locale} {$key}");
            }
        }
    }
}
