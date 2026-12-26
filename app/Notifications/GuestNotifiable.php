<?php

namespace App\Notifications;

use App\Contracts\Notifications\GuestRecipientInterface;
use App\Services\NotificationRecipientCapability;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Notifications\Notifiable;

/**
 * 비회원(게스트) 알림 수신자
 *
 * user_id 없이 이메일/이름/로케일만 가진 익명 수신자를 1급 Notifiable 로 표현합니다.
 * 회원(User)과 동일하게 Laravel Notifiable 트레잇 + HasLocalePreference 계약을
 * 구현하므로, GenericNotification 의 via()/toMail()/toArray() 및
 * BaseNotification::resolveNotifiableLocale() 이 분기 없이 동일하게 동작합니다.
 *
 * 발송 경로는 회원과 100% 공유합니다 — 훅 → NotificationHookListener →
 * NotificationRecipientResolver → $notifiable->notify(). resolver 가 비회원
 * 컨텍스트(표준 키 guest_recipient)일 때 이 객체를 수신자로 반환합니다.
 *
 * 특정 도메인(이커머스 등)에 종속되지 않는 순수 코어 값 객체입니다. 어떤 확장이든
 * 컨텍스트에 표준 키 `guest_recipient: {email, phone, name, locale}` 를 채우면 재사용됩니다.
 *
 * 이메일과 휴대폰 중 **하나만 있어도** 수신자가 됩니다(7.2.3). 휴대폰만 있는 비회원은 메일 채널을
 * 「건너뜀」으로 기록하고 문자·알림톡 같은 다른 채널은 계속 받습니다 — 종전에는 이메일이 없으면 수신자를
 * 만들지 않아 문자·알림톡까지 나가지 않았습니다.
 */
final class GuestNotifiable implements GuestRecipientInterface, HasLocalePreference
{
    use Notifiable;

    /**
     * @param  string|null  $email  수신자 이메일 (휴대폰이 있으면 비어도 된다)
     * @param  string|null  $name  수신자 표시명
     * @param  string|null  $locale  수신자 선호 로케일 (미지정 시 app locale 폴백)
     * @param  string|null  $phone  수신자 휴대폰 (숫자만, 문자·알림톡 채널이 읽는다)
     */
    public function __construct(
        public readonly ?string $email,
        public readonly ?string $name = null,
        private readonly ?string $locale = null,
        public readonly ?string $phone = null,
    ) {}

    /**
     * 컨텍스트의 표준 guest_recipient 배열에서 수신자를 생성합니다.
     *
     * 이메일(형식이 맞는 것)과 휴대폰(숫자 9~15자리) 중 하나라도 유효하면 수신자를 만듭니다. 둘 다 없거나
     * 잘못되면 null 을 반환하여 발송 대상에서 제외합니다. 형식이 틀린 이메일은 버리고 휴대폰만으로 만듭니다.
     *
     * @param  array  $guest  표준 키 배열 (['email' => ..., 'phone' => ..., 'name' => ..., 'locale' => ...])
     * @return self|null 유효한 수신자 또는 null (무효 시)
     */
    public static function fromContext(array $guest): ?self
    {
        $email = trim((string) ($guest['email'] ?? ''));
        $email = ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : null;
        $phone = self::normalizePhone($guest['phone'] ?? null);

        if ($email === null && $phone === null) {
            return null;
        }

        $name = isset($guest['name']) ? trim((string) $guest['name']) : null;
        $locale = isset($guest['locale']) ? trim((string) $guest['locale']) : null;

        return new self(
            email: $email,
            name: ($name === '' ? null : $name),
            locale: ($locale === '' ? null : $locale),
            phone: $phone,
        );
    }

    /**
     * 휴대폰 번호를 숫자만 남겨 정규화합니다. (9~15자리가 아니면 null)
     *
     * @param  mixed  $phone  입력값
     * @return string|null 숫자만 남긴 번호
     */
    public static function normalizePhone(mixed $phone): ?string
    {
        if (! is_string($phone) && ! is_int($phone)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';

        return (strlen($digits) >= 9 && strlen($digits) <= 15) ? $digits : null;
    }

    /**
     * 이메일이 있는 수신자인지 확인합니다. (메일 채널 판정)
     *
     * @return bool 이메일이 있으면 true
     */
    public function hasEmail(): bool
    {
        return $this->email !== null && $this->email !== '';
    }

    /**
     * 사이트 관리자 이메일(환경설정 > 일반 `general.admin_email`) 수신자를 만듭니다.
     *
     * 수신자 규칙 `site_admin_email` 이 쓴다. 회원 계정이 아니라 주소 하나뿐이므로 다른 비회원 수신자와 같이
     * **메일만** 받는다 — 사이트 알림(database) 등 비회원을 허용하지 않는 채널은 발송 단계에서 건너뛰고,
     * 관리자 화면 주소처럼 권한을 묻는 치환은 {@see NotificationRecipientCapability} 가 거짓으로 판정한다.
     *
     * @param  mixed  $email  설정에 저장된 관리자 이메일
     * @return self|null 유효한 주소면 수신자, 비었거나 형식이 틀리면 null
     */
    public static function fromSiteAdminEmail(mixed $email): ?self
    {
        return is_string($email) ? self::fromContext(['email' => $email]) : null;
    }

    /**
     * 컨텍스트의 표준 guest_recipient 배열로 되돌립니다 — fromContext() 의 역 (공개 #139).
     *
     * 알림 대량 발송이 자식 잡에 수신자를 실을 때 쓴다. 큐 인자 직렬화(HookArgumentSerializer)는 모델이 아닌
     * 객체를 null 로 바꾸므로 비회원 수신자는 이 배열로 싣고 워커가 fromContext() 로 다시 만든다.
     *
     * @return array{email: string|null, phone: string|null, name: string|null, locale: string|null} 표준 키 배열
     */
    public function toContext(): array
    {
        return ['email' => $this->email, 'phone' => $this->phone, 'name' => $this->name, 'locale' => $this->locale];
    }

    /**
     * 메일 채널 수신자 라우팅 (Laravel MailChannel 계약).
     *
     * @return array<string, string>|string|null 표시명이 있으면 [email => name], 없으면 email, 이메일이 없으면 null
     */
    public function routeNotificationForMail(): array|string|null
    {
        if (! $this->hasEmail()) {
            return null;
        }

        return $this->name !== null && $this->name !== ''
            ? [$this->email => $this->name]
            : $this->email;
    }

    /**
     * 수신자 선호 로케일 (HasLocalePreference 계약).
     *
     * 명시된 locale 이 지원 로케일이면 그 값을, 아니면 null 을 반환하여
     * BaseNotification::resolveNotifiableLocale() 의 app locale 폴백을 태웁니다.
     * (회원은 사이트 기본 로케일을 직접 반환하지만, 게스트는 명시값만 신뢰합니다.)
     *
     * @return string|null 지원 로케일이면 해당 값, 아니면 null
     */
    public function preferredLocale(): ?string
    {
        $supported = config('app.supported_locales', ['ko', 'en']);

        return ($this->locale && in_array($this->locale, $supported, true))
            ? $this->locale
            : null;
    }

    /**
     * dedup/식별용 합성 키.
     *
     * 회원(정수 id)과 절대 충돌하지 않도록 `guest:` prefix + 이메일 해시를 사용합니다.
     * 이메일이 없는 비회원은 `guest:phone:` + 휴대폰 해시입니다(이메일 기준 키와 겹치지 않는다).
     * NotificationRecipientResolver 의 중복 제거와 NotificationDeliveryGuard 의 중복 발송 방지가 이 키로 게스트를 구분합니다.
     *
     * @return string "guest:" + sha1(소문자 이메일) 또는 "guest:phone:" + sha1(휴대폰 숫자)
     */
    public function getKey(): string
    {
        if ($this->hasEmail()) {
            return 'guest:'.sha1(strtolower((string) $this->email));
        }

        return 'guest:phone:'.sha1((string) $this->phone);
    }

    /**
     * 게스트(비회원) 수신자 여부 (GuestRecipientInterface 계약).
     *
     * @return bool 항상 true
     */
    public function isGuest(): bool
    {
        return true;
    }
}
