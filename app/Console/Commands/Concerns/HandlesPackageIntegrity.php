<?php

namespace App\Console\Commands\Concerns;

use App\Exceptions\PackageIntegrityException;
use App\Extension\Integrity\PackageIntegrityOptions;
use App\Extension\Integrity\PackageVerification;
use App\Extension\Integrity\PackageVerificationStatus;
use App\Support\PhpBinaryResolver;
use Symfony\Component\Console\Input\ArgvInput;

/**
 * 설치·업데이트 Artisan 명령의 패키지 무결성 처리 (7.2.0).
 *
 * 명령 서명에 `{--allow-unsigned}` 와 `{--signature=}` 를 두고 이 트레이트를 쓴다(확인 질문은 `HasUnifiedConfirm`).
 *
 * - 미서명(검증 불가 포함): 대화형이면 묻고, 답할 수 없는 실행(cron·CI·`--no-interaction`)이면 `--allow-unsigned` 없이는
 *   사유와 안내, 그리고 `--allow-unsigned` 를 붙인 완성 명령(실행 PHP 경로 포함, 7.2.3)을 남기고 실패(exit 1)로 끝난다.
 *   `--force`·`--yes` 는 이 확인을 대신하지 않는다. 검증 불가(서명은 있으나 이 서버가 확인할 수 없음)는 「서명되지 않았습니다」가
 *   아니라 전용 질문(`unverifiable_confirm`)을 쓴다.
 * - 환경설정 「미서명 패키지 차단」이 켜져 있으면 `--allow-unsigned` 로도 진행하지 않는다.
 * - 서명 불일치·미신뢰 키는 늘 실패다.
 * - `--signature=` 를 비우면 ZIP 옆 `<ZIP이름>.sig.json`, 없으면 `<ZIP이름에서 .zip 을 뺀 이름>.sig.json`(릴리스 자산 이름,
 *   7.2.1+)을 자동으로 쓴다. 어떤 파일을 썼는지(못 찾았으면 찾아본 후보)를 한 줄로 출력한다(7.2.3).
 */
trait HandlesPackageIntegrity
{
    /**
     * 입력 옵션으로 무결성 선택을 만듭니다.
     *
     * @return PackageIntegrityOptions|null 무결성 선택 (`--signature` 파일이 없으면 오류를 출력하고 null)
     */
    protected function packageIntegrityOptionsFromInput(): ?PackageIntegrityOptions
    {
        $signature = $this->hasOption('signature') ? $this->option('signature') : null;
        $signaturePath = null;

        if (is_string($signature) && $signature !== '') {
            $resolved = realpath($signature);
            if ($resolved === false || ! is_file($resolved)) {
                $this->error('❌ '.__('extension_integrity.commands.signature_not_found', ['path' => $signature]));

                return null;
            }
            $signaturePath = $resolved;
        }

        return new PackageIntegrityOptions(
            allowUnsigned: $this->hasOption('allow-unsigned') && (bool) $this->option('allow-unsigned'),
            signaturePath: $signaturePath,
        );
    }

    /**
     * 작업을 실행하고, 미서명으로 멈추면 운영자 확인을 받아 한 번 더 실행합니다.
     *
     * 작업(`$run`)은 무결성 거절을 아무것도 바꾸기 전에 던져야 한다(설치·업데이트 매니저는 백업 전에 검증한다).
     * 거절 문장 자체는 출력하지 않는다 — 다시 던진 예외를 받는 명령의 실패 처리가 낸다. 여기서는 안내 줄만 더한다.
     * 다시 던지는 예외는 명령줄 문장(`PackageIntegrityException::forConsole()`)이다 — 화면 응답 문장의 「미서명으로 계속」
     * 단추 안내가 명령줄 출력에 섞이지 않게 한다.
     *
     * @template T
     *
     * @param  \Closure(PackageIntegrityOptions): T  $run  실행할 작업
     * @param  PackageIntegrityOptions  $options  처음 선택
     * @return T 작업 결과
     *
     * @throws PackageIntegrityException 계속할 수 없거나 운영자가 거절했을 때 (안내를 출력한 뒤)
     */
    protected function runWithIntegrityConsent(\Closure $run, PackageIntegrityOptions $options): mixed
    {
        try {
            return $run($options);
        } catch (PackageIntegrityException $e) {
            $this->renderSignatureSource($e->verification);

            if (! $e->canContinue || $options->allowUnsigned) {
                if ($e->blockedByPolicy) {
                    $this->line($this->blockedHintFor($e));
                }
                throw $e->forConsole();
            }

            // `--yes` 는 진행 확인에만 「예」로 답한다 — 미서명 동의는 `--allow-unsigned` 하나로만 한다.
            // 그래서 `canAnswerConfirmation()`·`unifiedConfirm()`(둘 다 `--yes` 를 「답함」으로 봄) 대신 질문을 실제로 띄울 수
            // 있는지(`canShowPrompt()`)로 가르고 `optionalConfirm()` 으로 묻는다. 종전에는 `-y` 만 준 비대화형 실행이 미서명
            // 패키지를 묻지도 않고 받아들였다.
            if (! $this->canShowPrompt()) {
                $this->line(__('extension_integrity.commands.unsigned_noninteractive_hint'));
                $retry = $this->integrityRetryCommand();
                if ($retry !== null) {
                    $this->line(__('extension_integrity.commands.retry_command', ['command' => $retry]));
                }
                throw $e->forConsole();
            }

            $confirmKey = $e->verification->status === PackageVerificationStatus::Unverifiable
                ? 'extension_integrity.commands.unverifiable_confirm'
                : 'extension_integrity.commands.unsigned_confirm';
            if (! $this->optionalConfirm(__($confirmKey, ['reason' => (string) $e->verification->reasonMessage()]), false)) {
                throw $e->forConsole();
            }

            return $run($options->allowingUnsigned());
        }
    }

    /**
     * 「미서명 패키지 차단」으로 막혔을 때의 안내 줄을 고릅니다.
     *
     * @param  PackageIntegrityException  $e  거절 예외
     * @return string 안내 문장 (검증 불가면 sodium 확장을 켜라는 안내, 확인을 설정으로 껐으면 설정을 되돌리는 안내)
     */
    protected function blockedHintFor(PackageIntegrityException $e): string
    {
        if ($e->verification->status === PackageVerificationStatus::Unverifiable && $e->verification->reason === 'verification_disabled') {
            // 확인을 설정으로 끈 서버 — sodium 확장을 켜도 소용없다. 설정을 되돌리는 명령을 알린다(7.2.3 실측 C2)
            return (string) __('extension_integrity.commands.unverifiable_disabled_blocked_hint', ['command' => PhpBinaryResolver::artisanCommand('config:clear')]);
        }

        return (string) __($e->verification->status === PackageVerificationStatus::Unverifiable
            ? 'extension_integrity.commands.unverifiable_blocked_hint'
            : 'extension_integrity.commands.unsigned_blocked_hint');
    }

    /**
     * 지금 실행한 명령에 `--allow-unsigned` 를 붙인 완성 명령을 만듭니다 (실행 PHP 경로 포함).
     *
     * 명령줄에서 받은 인자(`ArgvInput`)를 그대로 다시 쓴다. 다른 명령이 부른 실행(`Artisan::call`)처럼 원래 인자를 알 수
     * 없으면 명령 이름만 쓴다. 입력을 통째로 문자열로 바꾸면 명령 이름 토큰이 따옴표로 감싸져(`'core:update'`) 이름이 두 번
     * 실리므로, 날 토큰에서 명령 이름 자리를 빼고 나머지만 Symfony 와 같은 규칙으로 감싼다(7.2.3 콘솔 실측).
     *
     * @return string|null 완성 명령 (명령 이름도 모르면 null)
     */
    protected function integrityRetryCommand(): ?string
    {
        $arguments = $this->invokedArguments();
        if ($arguments === null) {
            return null;
        }

        if (! preg_match('/(^|\s)--allow-unsigned(\s|=|$)/', $arguments)) {
            $arguments .= ' --allow-unsigned';
        }

        return PhpBinaryResolver::artisanCommand($arguments);
    }

    /**
     * 이 명령을 실행한 인자를 명령 이름부터 다시 이어 붙입니다 (`artisan` 뒤에 올 부분).
     *
     * 명령줄에서 받은 인자(`ArgvInput`)를 그대로 다시 쓴다. 다른 명령이 부른 실행(`Artisan::call`)처럼 원래 인자를 알 수
     * 없으면 명령 이름만 쓴다. 입력을 통째로 문자열로 바꾸면 명령 이름 토큰이 따옴표로 감싸져(`'core:update'`) 이름이 두 번
     * 실리므로, 날 토큰에서 명령 이름 자리를 빼고 나머지만 Symfony 와 같은 규칙으로 감싼다(7.2.3 콘솔 실측).
     *
     * @return string|null 인자 문자열 (명령 이름도 모르면 null)
     */
    protected function invokedArguments(): ?string
    {
        $name = $this->getName();
        if (! is_string($name) || $name === '') {
            return null;
        }

        if (! $this->input instanceof ArgvInput) {
            return $name;
        }

        $all = $this->input->getRawTokens();
        $after = $this->input->getRawTokens(true);
        // 명령 이름 앞에 둔 옵션(`artisan --no-interaction core:update`)은 이름 앞에 그대로 둔다
        $before = array_slice($all, 0, max(0, count($all) - count($after) - 1));
        $escape = fn (array $tokens): string => implode(' ', array_map(function (string $token): string {
            if (preg_match('{^(-[^=]+=)(.+)}', $token, $match)) {
                return $match[1].$this->input->escapeToken($match[2]);
            }

            return ($token !== '' && $token[0] !== '-') ? $this->input->escapeToken($token) : $token;
        }, $tokens));

        return trim($escape($before).' '.$name.' '.$escape($after));
    }

    /**
     * 검증에 쓴 서명 파일(못 찾았으면 찾아본 후보)을 한 줄로 출력합니다.
     *
     * @param  PackageVerification|null  $verification  검증 결과
     * @return void 반환값 없음
     */
    protected function renderSignatureSource(?PackageVerification $verification): void
    {
        if ($verification === null) {
            return;
        }

        if ($verification->signatureFile !== null) {
            $this->line(__('extension_integrity.commands.signature_file_line', ['path' => $verification->signatureFile]));
        } elseif ($verification->searchedSignatureFiles !== []) {
            $this->line(__('extension_integrity.commands.signature_searched_line', ['paths' => implode(', ', $verification->searchedSignatureFiles)]));
        }
    }

    /**
     * 받은 패키지의 검증 결과 한 줄을 출력합니다.
     *
     * @param  array<string, mixed>|null  $integrity  `PackageVerification::toArray()` 결과 (없으면 출력 안 함)
     * @return void 반환값 없음
     */
    protected function renderPackageIntegrity(?array $integrity): void
    {
        if (! is_array($integrity) || ! is_string($integrity['status'] ?? null)) {
            return;
        }

        if (is_string($integrity['signature_file'] ?? null) && $integrity['signature_file'] !== '') {
            $this->line(__('extension_integrity.commands.signature_file_line', ['path' => $integrity['signature_file']]));
        }

        if ($integrity['status'] === PackageVerificationStatus::Verified->value) {
            $this->info('🔏 '.__('extension_integrity.commands.verified_line', [
                'label' => (string) ($integrity['signer_label'] ?? '-'),
                'key' => (string) ($integrity['key_id'] ?? '-'),
            ]));

            return;
        }

        $this->line(__('extension_integrity.commands.status_line', [
            'status' => __('extension_integrity.statuses.'.$integrity['status']),
        ]));
    }

    /**
     * key_id(`{label}:{hex}`) 에서 서명자 이름을 뗍니다.
     *
     * @param  string|null  $keyId  key_id
     * @return string|null 서명자 이름 (없으면 null)
     */
    protected function signerLabelOf(?string $keyId): ?string
    {
        if ($keyId === null || ! str_contains($keyId, ':')) {
            return null;
        }

        return strstr($keyId, ':', true) ?: null;
    }

    /**
     * 계속할 수 없는 무결성 거절을 출력합니다 (차단 스위치·불일치·미신뢰).
     *
     * @param  PackageIntegrityException  $e  거절 예외
     * @return void 반환값 없음
     */
    protected function reportPackageIntegrityRefusal(PackageIntegrityException $e): void
    {
        $this->error('❌ '.$e->forConsole()->getMessage());

        if ($e->blockedByPolicy) {
            $this->line($this->blockedHintFor($e));
        }
    }
}
