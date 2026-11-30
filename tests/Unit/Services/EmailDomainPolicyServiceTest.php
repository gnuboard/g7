<?php

namespace Tests\Unit\Services;

use App\Services\EmailDomainPolicyService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 가입 금지 메일 도메인 판정 규약을 고정합니다.
 *
 * 판정이 너무 넓으면 비슷한 이름의 정상 도메인(`notmailinator.com`)이 가입을 못 하고, 너무 좁으면
 * 일회용 메일 서비스가 하위 도메인으로 빠져나간다. 둘 다 오류 없이 조용히 일어난다.
 */
class EmailDomainPolicyServiceTest extends TestCase
{
    /**
     * 금지 목록을 설정 미러에 넣습니다.
     *
     * @param  array<int, mixed>  $domains  금지 도메인 항목
     * @return EmailDomainPolicyService 서비스
     */
    private function policy(array $domains): EmailDomainPolicyService
    {
        config(['g7_settings.core.security.registration_blocked_email_domains' => $domains]);

        return app(EmailDomainPolicyService::class);
    }

    /**
     * 항목 정리 사례를 제공합니다.
     *
     * @return array<string, array{0: mixed, 1: mixed, 2: bool}> [입력, 정리 결과, 저장 가능 여부]
     */
    public static function entryProvider(): array
    {
        return [
            '그대로' => ['mailinator.com', 'mailinator.com', true],
            '앞 @' => ['@Mailinator.COM', 'mailinator.com', true],
            '앞 *.' => ['*.tempmail.org', 'tempmail.org', true],
            '앞뒤 공백·끝 점' => ['  sub.example.net. ', 'sub.example.net', true],
            '점 없음' => ['localhost', 'localhost', false],
            '라벨 하이픈 시작' => ['-bad.com', '-bad.com', false],
            '공백 포함' => ['bad domain.com', 'bad domain.com', false],
            'invalid 최상위' => ['social.invalid', 'social.invalid', false],
            '빈 값' => ['', '', false],
            '숫자' => [123, 123, false],
        ];
    }

    /**
     * 입력 항목을 정리하고 도메인 형식만 저장 가능으로 판정합니다.
     *
     * @param  mixed  $input  입력
     * @param  mixed  $normalized  기대 정리 결과
     * @param  bool  $valid  기대 저장 가능 여부
     * @return void 반환값 없음
     *
     * @effects email_domain_entries_are_normalized
     */
    #[DataProvider('entryProvider')]
    public function test_entries_are_normalized_and_validated(mixed $input, mixed $normalized, bool $valid): void
    {
        $this->assertSame($normalized, EmailDomainPolicyService::normalizeEntry($input));
        $this->assertSame($valid, EmailDomainPolicyService::isValidEntry(EmailDomainPolicyService::normalizeEntry($input)));
    }

    /**
     * 같은 도메인과 하위 도메인만 걸리고, 비슷한 이름은 걸리지 않습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario email_domain=not_listed|exact|subdomain|lookalike
     *
     * @effects blocked_domain_matches_exact_and_subdomain_only
     */
    public function test_matches_exact_and_subdomain_only(): void
    {
        $policy = $this->policy(['@MailInator.com', 'tempmail.org', 'not a domain']);

        $this->assertSame(['mailinator.com', 'tempmail.org'], $policy->blockedDomains(), '형식 밖 항목은 판정에서 빠져야 합니다.');
        $this->assertSame('mailinator.com', $policy->blockedEntryFor('a@mailinator.com'));
        $this->assertSame('mailinator.com', $policy->blockedEntryFor('A@Sub.MAILINATOR.com.'));
        $this->assertSame('tempmail.org', $policy->blockedEntryFor('x@a.b.tempmail.org'));
        $this->assertNull($policy->blockedEntryFor('a@notmailinator.com'));
        $this->assertNull($policy->blockedEntryFor('a@mailinator.com.kr'));
        $this->assertNull($policy->blockedEntryFor('a@example.com'));
        $this->assertNull($policy->blockedEntryFor('no-at-sign'));
        $this->assertNull($policy->blockedEntryFor(null));
        $this->assertSame('mailinator.com', $policy->blockedEntryFor('"weird@local"@mailinator.com'), '마지막 @ 뒤를 도메인으로 봐야 합니다.');

        $this->assertStringContainsString('sub.mailinator.com', $policy->message('a@sub.mailinator.com'));
        $this->assertArrayHasKey('email', $policy->exception('a@mailinator.com')->errors());
    }

    /**
     * 목록이 비었거나 배열이 아니면 어떤 메일도 막지 않습니다.
     *
     * @return void 반환값 없음
     *
     * @effects empty_domain_list_keeps_previous_behavior
     */
    public function test_empty_or_malformed_list_blocks_nothing(): void
    {
        $this->assertNull($this->policy([])->blockedEntryFor('a@mailinator.com'));

        config(['g7_settings.core.security.registration_blocked_email_domains' => 'mailinator.com']);
        $this->assertSame([], app(EmailDomainPolicyService::class)->blockedDomains());
    }
}
