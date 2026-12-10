<?php

namespace App\Services;

use App\Rules\AllowedEmailDomain;
use Illuminate\Validation\ValidationException;

/**
 * 가입 금지 메일 도메인 정책 (환경설정 > 보안 > 회원가입).
 *
 * 공개 가입·관리자 회원 추가·관리자 메일 변경 요청 규칙({@see AllowedEmailDomain})과
 * 요청을 거치지 않는 가입 경로(소셜·SSO 자동 생성, SCIM, 관리자 사전 등록 — 전부
 * `AuthService::register()` 를 지난다)가 같은 판정을 쓴다.
 *
 * 항목은 하위 도메인까지 막는다(`mailinator.com` 은 `x.mailinator.com` 도 막는다). 이미 그 도메인으로
 * 가입한 회원은 건드리지 않는다 — 판정은 새 가입과 메일을 **바꿀 때만** 한다.
 *
 * @since 7.2.2
 */
class EmailDomainPolicyService
{
    /** 설정 키 */
    public const SETTING_KEY = 'security.registration_blocked_email_domains';

    /** 저장할 수 있는 최대 항목 수 */
    public const MAX_ENTRIES = 500;

    /** 도메인 형식 — 라벨 1~63자(영숫자·하이픈, 앞뒤 하이픈 불가), 점 1개 이상 */
    private const DOMAIN_REGEX = '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    /**
     * 입력 항목 하나를 저장 형태로 정리합니다.
     *
     * 앞뒤 공백·앞 `@`·앞 `*.`·끝 점을 떼고 소문자로 바꾼다. 형식 판정은 하지 않는다({@see isValidEntry()}).
     *
     * @param  mixed  $entry  입력 항목
     * @return mixed 정리한 문자열 (문자열이 아니면 그대로 — 검증이 거른다)
     */
    public static function normalizeEntry(mixed $entry): mixed
    {
        if (! is_string($entry)) {
            return $entry;
        }

        $entry = mb_strtolower(trim($entry));
        $entry = ltrim($entry, '@');

        if (str_starts_with($entry, '*.')) {
            $entry = substr($entry, 2);
        }

        return rtrim($entry, '.');
    }

    /**
     * 정리한 항목이 저장할 수 있는 도메인인지 판정합니다.
     *
     * 최상위 도메인이 `invalid` 인 항목은 받지 않는다 — 소셜 가입이 메일 없는 회원에게 붙이는 자리표시
     * 메일(`@social.invalid`)을 막아 소셜 가입 전체가 실패하는 사고를 막는다.
     *
     * @param  mixed  $entry  정리한 항목
     * @return bool 저장할 수 있으면 true
     */
    public static function isValidEntry(mixed $entry): bool
    {
        if (! is_string($entry) || preg_match(self::DOMAIN_REGEX, $entry) !== 1) {
            return false;
        }

        return ! str_ends_with($entry, '.invalid');
    }

    /**
     * 설정의 금지 도메인 목록을 반환합니다 (정리·중복 제거, 형식 밖 항목 제외).
     *
     * @return array<int, string> 금지 도메인
     */
    public function blockedDomains(): array
    {
        $entries = g7_core_settings(self::SETTING_KEY, []);

        if (! is_array($entries)) {
            return [];
        }

        $domains = [];

        foreach ($entries as $entry) {
            $normalized = self::normalizeEntry($entry);

            if (self::isValidEntry($normalized)) {
                $domains[$normalized] = $normalized;
            }
        }

        return array_values($domains);
    }

    /**
     * 메일 주소가 걸리는 금지 항목을 반환합니다.
     *
     * 도메인은 마지막 `@` 뒤, 소문자, 끝 점 제거. 도메인이 항목과 같거나 `.항목` 으로 끝나면 걸린다
     * (`notmailinator.com` 은 `mailinator.com` 에 걸리지 않는다).
     *
     * @param  string|null  $email  메일 주소
     * @return string|null 걸린 항목 (없으면 null)
     */
    public function blockedEntryFor(?string $email): ?string
    {
        $domain = self::domainOf($email);

        if ($domain === null) {
            return null;
        }

        foreach ($this->blockedDomains() as $entry) {
            if ($domain === $entry || str_ends_with($domain, '.'.$entry)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * 메일 주소의 도메인을 반환합니다.
     *
     * @param  string|null  $email  메일 주소
     * @return string|null 도메인 (없으면 null)
     */
    public static function domainOf(?string $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $at = strrpos($email, '@');

        if ($at === false) {
            return null;
        }

        $domain = rtrim(mb_strtolower(trim(substr($email, $at + 1))), '.');

        return $domain === '' ? null : $domain;
    }

    /**
     * 금지 도메인 오류 문구를 만듭니다.
     *
     * @param  string  $email  걸린 메일 주소
     * @return string 오류 문구
     */
    public function message(string $email): string
    {
        return __('validation.auth.email.blocked_domain', ['domain' => (string) self::domainOf($email)]);
    }

    /**
     * 금지 도메인 검증 예외를 만듭니다.
     *
     * @param  string  $email  걸린 메일 주소
     * @param  string  $attribute  오류를 붙일 칸
     * @return ValidationException 검증 예외
     */
    public function exception(string $email, string $attribute = 'email'): ValidationException
    {
        return ValidationException::withMessages([$attribute => [$this->message($email)]]);
    }
}
