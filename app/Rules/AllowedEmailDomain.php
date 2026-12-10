<?php

namespace App\Rules;

use App\Services\EmailDomainPolicyService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 가입 금지 메일 도메인 검증 규칙.
 *
 * 판정은 {@see EmailDomainPolicyService} 가 소유한다. 현재 메일을 넘기면 값이 그것과 같을 때(대소문자·
 * 앞뒤 공백 무시) 통과시킨다 — 이미 그 도메인으로 가입한 회원의 다른 칸 수정을 막지 않는다.
 *
 * @since 7.2.2
 */
class AllowedEmailDomain implements ValidationRule
{
    /**
     * @param  string|null  $currentEmail  현재 메일 (수정 요청일 때)
     */
    public function __construct(
        private ?string $currentEmail = null,
    ) {}

    /**
     * 메일 도메인이 금지 목록에 걸리면 실패시킵니다.
     *
     * @param  string  $attribute  검증 대상 필드명
     * @param  mixed  $value  검증 대상 값
     * @param  Closure  $fail  실패 콜백
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        if ($this->currentEmail !== null && mb_strtolower(trim($value)) === mb_strtolower(trim($this->currentEmail))) {
            return;
        }

        $policy = app(EmailDomainPolicyService::class);

        if ($policy->blockedEntryFor($value) !== null) {
            $fail($policy->message($value));
        }
    }
}
