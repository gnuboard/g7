<?php

namespace Plugins\Sirsoft\PayNhnkcp\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Services\PluginSettingsService;
use App\Support\SensitiveSettingMask;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpCredentialService;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpApiMode;
use Plugins\Sirsoft\PayNhnkcp\Support\KcpPublicTestCredentials;

/**
 * 통신 방식을 REST 로 저장할 때 현재 모드(테스트/라이브)의 인증서·개인키가 쓸 수 있는지 검증한다.
 *
 * 잘못된 인증 자료로 REST 로 바꾸면 그 순간부터 결제·취소가 막힌다. 저장 전에 막아 운영자가 화면에서
 * 바로 고치게 한다. 입력이 없거나 화면이 마스크를 그대로 돌려보낸 항목은 저장된 값으로 본다
 * (저장 서비스도 같은 규칙으로 기존 값을 유지한다). 기존 방식으로 저장할 때, 그리고 이미 REST 이고 모드·인증 자료를
 * 바꾸지 않는 저장(새 설치에서 다른 설정만 저장)은 검사하지 않는다 — 그 상태의 인증 자료 문제는 시스템 점검이 알린다.
 * 테스트 모드에서 테스트 인증서·개인키를 둘 다 비우면 KCP 공개 테스트 인증 자료로 검사한다(PO 결정 2026-11-04).
 */
class ValidateKcpCredentialSettingsListener implements HookListenerInterface
{
    private const IDENTIFIER = 'sirsoft-pay_nhnkcp';

    /**
     * 구독할 훅 매핑을 반환합니다.
     *
     * @return array<string, array{method: string, type: string, priority: int}> 훅 구독 설정
     */
    public static function getSubscribedHooks(): array
    {
        return ['core.plugin_settings.update_validation_rules' => ['method' => 'rules', 'type' => 'filter', 'priority' => 10]];
    }

    /**
     * 기본 핸들러 — 이 리스너는 필터 메서드만 쓴다.
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void {}

    /**
     * `api_mode` 에 REST 인증 자료 검사 규칙을 더한다.
     *
     * @param  array<string, mixed>  $rules  기존 검증 규칙
     * @param  string  $identifier  플러그인 식별자
     * @param  array<string, mixed>  $input  이번 요청 입력값
     * @return array<string, mixed> 규칙
     */
    public function rules(array $rules, string $identifier, array $input = []): array
    {
        if ($identifier !== self::IDENTIFIER) {
            return $rules;
        }

        $rules['api_mode'] = array_merge((array) ($rules['api_mode'] ?? []), [function ($attribute, $value, $fail) use ($input) {
            if ($value !== KcpApiMode::REST) {
                return;
            }

            $errors = $this->credentialErrors($input);

            if ($errors !== []) {
                $fail(__(self::IDENTIFIER.'::messages.settings.rest_credentials_invalid', [
                    'reasons' => implode(', ', array_map(
                        fn (string $code) => __(self::IDENTIFIER.'::messages.settings.credential_errors.'.$code),
                        $errors,
                    )),
                ]));
            }
        }]);

        return $rules;
    }

    /**
     * 저장 뒤 적용될 현재 모드의 인증 자료를 검사해 오류 코드를 돌려준다.
     *
     * @param  array<string, mixed>  $input  이번 요청 입력값
     * @return list<string> 오류 코드 (비면 통과)
     */
    private function credentialErrors(array $input): array
    {
        $stored = app(PluginSettingsService::class)->get(self::IDENTIFIER) ?? [];
        $isTestMode = filter_var($this->effective('is_test_mode', $input, $stored) ?? true, FILTER_VALIDATE_BOOLEAN);
        $prefix = $isTestMode ? 'test_' : 'live_';

        if ($this->untouchedRest($input, $stored, $isTestMode, $prefix)) {
            return [];
        }

        $credentials = KcpPublicTestCredentials::resolve(
            $isTestMode,
            (string) $this->effective($prefix.'cert_pem', $input, $stored),
            (string) $this->effective($prefix.'private_key_pem', $input, $stored),
            (string) $this->effective($prefix.'private_key_password', $input, $stored),
        );

        return app(KcpCredentialService::class)->inspect($credentials['cert'], $credentials['key'], $credentials['password'])['errors'];
    }

    /**
     * 이미 REST 로 저장돼 있고 이번 저장이 모드·인증 자료를 바꾸지 않는지 판정한다.
     *
     * 새 설치는 REST 가 기본인데 인증 자료가 없다. 이때 다른 설정(사이트 코드·리다이렉트 URL 등)만 저장해도 막히지 않게
     * 검사를 건너뛴다 — 인증 자료가 없다는 사실은 시스템 점검 오류로 알린다. 기존 방식에서 REST 로 바꾸거나, 테스트/라이브
     * 모드를 바꾸거나, 인증 자료를 새로 넣거나 지우면(빈 값은 저장 서비스가 지운다 — 마스크만 유지) 검사한다.
     *
     * @param  array<string, mixed>  $input  이번 요청 입력값
     * @param  array<string, mixed>  $stored  저장된 설정 (복호화된 값)
     * @param  bool  $isTestMode  저장 뒤 적용될 테스트 모드 여부
     * @param  string  $prefix  저장 뒤 적용될 모드의 설정 키 앞글자
     * @return bool 검사를 건너뛰면 true
     */
    private function untouchedRest(array $input, array $stored, bool $isTestMode, string $prefix): bool
    {
        if (KcpApiMode::fromSettings($stored) !== KcpApiMode::REST
            || filter_var($stored['is_test_mode'] ?? true, FILTER_VALIDATE_BOOLEAN) !== $isTestMode) {
            return false;
        }

        foreach (['cert_pem', 'private_key_pem', 'private_key_password'] as $field) {
            $key = $prefix.$field;
            if ((string) $this->effective($key, $input, $stored) !== (string) ($stored[$key] ?? '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * 입력에 있으면 입력값, 없거나 마스크면 저장값을 고른다.
     *
     * @param  string  $key  설정 키
     * @param  array<string, mixed>  $input  이번 요청 입력값
     * @param  array<string, mixed>  $stored  저장된 설정 (복호화된 값)
     * @return mixed 저장 뒤 적용될 값
     */
    private function effective(string $key, array $input, array $stored): mixed
    {
        if (array_key_exists($key, $input) && $input[$key] !== SensitiveSettingMask::MASK) {
            return $input[$key];
        }

        return $stored[$key] ?? null;
    }
}
