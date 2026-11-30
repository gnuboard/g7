<?php

namespace App\Services;

use App\Fields\FieldContext;
use App\Fields\Types\PhoneType;
use App\Models\User;

/**
 * 가입·정보 수정 화면의 실시간 중복 확인 (7.2.2).
 *
 * 화면이 칸을 벗어날 때 「쓸 수 있는 값인지」만 알려 준다 — 다른 회원의 정보는 돌려주지 않는다. 판정은 제출 때 쓰는
 * 정책 서비스(메일 금지 도메인·닉네임 정책·휴대폰 중복 금지)를 그대로 부른다. 결과는 참고용이고 제출을 막지 않는다
 * (확인과 제출 사이에 상태가 바뀔 수 있어 서버가 제출 때 다시 판정한다).
 *
 * 로그인한 회원이 부르면 본인 값은 중복으로 세지 않는다.
 *
 * @since 7.2.2
 */
class AvailabilityService
{
    /** 확인할 수 있는 칸 */
    public const FIELDS = ['email', 'nickname', 'mobile'];

    /** 사유: 다른 회원이 쓰는 값 */
    public const REASON_TAKEN = 'taken';

    /** 사유: 가입 금지 메일 도메인 */
    public const REASON_BLOCKED_DOMAIN = 'blocked_domain';

    /** 사유: 금지어 포함 */
    public const REASON_FORBIDDEN_WORD = 'forbidden_word';

    /** 사유: 형식 오류 등 쓸 수 없는 값 */
    public const REASON_INVALID = 'invalid';

    /**
     * @param  UserService  $users  회원 서비스
     * @param  EmailDomainPolicyService  $emailDomains  금지 도메인 정책
     * @param  NicknamePolicyService  $nicknames  닉네임 정책
     * @param  MobilePolicyService  $mobiles  휴대폰 중복 금지
     */
    public function __construct(
        private UserService $users,
        private EmailDomainPolicyService $emailDomains,
        private NicknamePolicyService $nicknames,
        private MobilePolicyService $mobiles,
    ) {}

    /**
     * 값을 쓸 수 있는지 판정합니다.
     *
     * @param  string  $field  칸 (email|nickname|mobile)
     * @param  string  $value  값
     * @param  User|null  $self  로그인한 회원 (본인 값 제외)
     * @return array{field: string, available: bool, reason: string|null, message: string} 판정
     */
    public function check(string $field, string $value, ?User $self = null): array
    {
        $value = trim($value);

        $reason = match ($field) {
            'email' => $this->emailReason($value, $self),
            'nickname' => $this->nicknameReason($value, $self),
            'mobile' => $this->mobileReason($value, $self),
            default => self::REASON_INVALID,
        };

        return [
            'field' => $field,
            'available' => $reason === null,
            'reason' => $reason,
            'message' => $this->message($field, $reason, $value),
        ];
    }

    /**
     * 메일 판정 — 형식 → 금지 도메인 → 중복.
     *
     * @param  string  $value  메일
     * @param  User|null  $self  본인
     * @return string|null 사유
     */
    private function emailReason(string $value, ?User $self): ?string
    {
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return self::REASON_INVALID;
        }

        $isOwn = $self !== null && mb_strtolower($value) === mb_strtolower((string) $self->email); // audit:allow resource-member-email-ungated 본인 비교값(응답 아님)

        if (! $isOwn && $this->emailDomains->blockedEntryFor($value) !== null) {
            return self::REASON_BLOCKED_DOMAIN;
        }

        return $this->users->isEmailAvailable($value, $self?->uuid) ? null : self::REASON_TAKEN;
    }

    /**
     * 닉네임 판정 — 사이트의 닉네임 정책(금지어, 켜져 있으면 중복)을 그대로 쓴다.
     *
     * @param  string  $value  닉네임
     * @param  User|null  $self  본인
     * @return string|null 사유
     */
    private function nicknameReason(string $value, ?User $self): ?string
    {
        if (mb_strlen($value) > 50) {
            return self::REASON_INVALID;
        }

        $surface = $self !== null ? FieldContext::SURFACE_SELF_UPDATE : FieldContext::SURFACE_SIGNUP;
        $violation = $this->nicknames->violation($self, $value, $surface, $self);

        return match ($violation['reason'] ?? null) {
            null => null,
            NicknamePolicyService::REASON_FORBIDDEN_WORD => self::REASON_FORBIDDEN_WORD,
            NicknamePolicyService::REASON_DUPLICATE => self::REASON_TAKEN,
            default => self::REASON_INVALID,
        };
    }

    /**
     * 휴대폰 판정 — 형식, 그리고 중복 금지가 켜져 있으면 숫자만 비교한 중복.
     *
     * @param  string  $value  휴대폰
     * @param  User|null  $self  본인
     * @return string|null 사유
     */
    private function mobileReason(string $value, ?User $self): ?string
    {
        if (mb_strlen($value) > 20 || preg_match(PhoneType::PATTERN, $value) !== 1 || MobilePolicyService::key($value) === null) {
            return self::REASON_INVALID;
        }

        if ($this->mobiles->uniqueEnabled() && $this->mobiles->taken($value, $self)) {
            return self::REASON_TAKEN;
        }

        return null;
    }

    /**
     * 화면에 보일 문구를 만듭니다.
     *
     * @param  string  $field  칸
     * @param  string|null  $reason  사유
     * @param  string  $value  값
     * @return string 문구
     */
    private function message(string $field, ?string $reason, string $value): string
    {
        if ($reason === self::REASON_BLOCKED_DOMAIN) {
            return $this->emailDomains->message($value);
        }

        return __('auth.availability.'.($reason ?? 'available'), [
            'attribute' => __('auth.availability.attributes.'.$field),
        ]);
    }
}
