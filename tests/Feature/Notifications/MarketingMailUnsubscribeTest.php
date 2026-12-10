<?php

namespace Tests\Feature\Notifications;

use App\Extension\HookManager;
use App\Mail\DbTemplateMail;
use App\Models\NotificationDefinition;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\GenericNotification;
use App\Services\NotificationDefinitionService;
use App\Services\NotificationTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 광고성 메일의 수신거부 — 코어 예약 키 `_marketing`, 필터 `core.mail.filter_unsubscribe_url`, 헤더와 본문 안내 (7.2.2).
 */
class MarketingMailUnsubscribeTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER_URL = 'https://g7.test/api/plugins/sirsoft-marketing/unsubscribe?u=x&c=email_subscription&sig=y';

    private const PAGE_URL = 'https://g7.test/unsubscribe?u=x&c=email_subscription&sig=y';

    /** @var int 필터가 불린 횟수 */
    private int $filterCalls = 0;

    /**
     * 캐시를 비우고 필터 호출 횟수를 센다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->filterCalls = 0;
    }

    /**
     * 테스트가 건 필터를 지운다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        HookManager::clearFilter(GenericNotification::UNSUBSCRIBE_URL_FILTER);
        parent::tearDown();
    }

    /**
     * 수신거부 주소 필터를 겁니다.
     *
     * @param  mixed  $answer  필터가 돌려줄 값
     * @return void 반환값 없음
     */
    private function answerFilter(mixed $answer): void
    {
        HookManager::addFilter(GenericNotification::UNSUBSCRIBE_URL_FILTER, function ($urls) use ($answer) {
            $this->filterCalls++;

            return $answer;
        });
    }

    /**
     * 메일 템플릿을 만듭니다.
     *
     * @param  string  $body  본문 (ko)
     * @return void 반환값 없음
     */
    private function template(string $body): void
    {
        $definition = NotificationDefinition::create([
            'type' => 'i960_coupon',
            'hook_prefix' => 'sirsoft-ecommerce',
            'extension_type' => 'module',
            'extension_identifier' => 'sirsoft-ecommerce',
            'name' => ['ko' => '쿠폰', 'en' => 'Coupon'],
            'variables' => [],
            'channels' => ['mail'],
            'hooks' => [],
            'is_active' => true,
            'is_default' => true,
        ]);
        NotificationTemplate::create([
            'definition_id' => $definition->id,
            'channel' => 'mail',
            'subject' => ['ko' => '쿠폰 발급', 'en' => 'Coupon'],
            'body' => ['ko' => $body, 'en' => $body],
            'is_active' => true,
            'is_default' => true,
        ]);
        app(NotificationDefinitionService::class)->invalidateCache('i960_coupon');
        app(NotificationTemplateService::class)->invalidateCache('i960_coupon', 'mail');
    }

    /**
     * 알림을 메일로 렌더합니다.
     *
     * @param  array<string, mixed>  $data  알림 data
     * @param  object|null  $notifiable  받는 사람 (기본: 새 회원)
     * @return array{mail: DbTemplateMail, body: string} 메일과 본문
     */
    private function render(array $data, ?object $notifiable = null): array
    {
        $notifiable ??= User::factory()->create(['language' => 'ko']);
        $mail = (new GenericNotification('i960_coupon', 'sirsoft-ecommerce', $data, 'module', 'sirsoft-ecommerce'))->toMail($notifiable);

        return ['mail' => $mail, 'body' => (string) ($mail->content()->with['body'] ?? '')];
    }

    /**
     * 광고성 표시가 있고 주는 쪽이 주소를 주면 헤더 두 개와 본문 끝 안내 문단 한 개가 붙는다.
     *
     * @scenario case=marketing_with_provider
     *
     * @effects marketing_mail_has_list_unsubscribe_headers, footer_appended_when_body_has_no_placeholder
     *
     * @return void 반환값 없음
     */
    public function test_marketing_mail_gets_headers_and_footer(): void
    {
        $this->template('<p>쿠폰이 발급되었습니다</p>');
        $this->answerFilter(['header' => self::HEADER_URL, 'page' => self::PAGE_URL]);

        ['mail' => $mail, 'body' => $body] = $this->render([GenericNotification::MARKETING_KEY => true]);

        $this->assertSame('<'.self::HEADER_URL.'>', $mail->headers()->text['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $mail->headers()->text['List-Unsubscribe-Post']);
        $this->assertSame(1, substr_count($body, 'g7-unsubscribe-footer'));
        // 주소의 & 는 HTML 속성 안에서 이스케이프된다.
        $this->assertStringContainsString('href="'.e(self::PAGE_URL).'"', $body);
        $this->assertStringContainsString(__('notification.unsubscribe_link_text', [], 'ko'), $body);
    }

    /**
     * 본문에 `{unsubscribe_url}` 이 있으면 그 자리에 주소가 들어가고 안내 문단은 붙지 않는다.
     *
     * @scenario case=marketing_with_placeholder
     *
     * @effects placeholder_replaced_without_footer
     *
     * @return void 반환값 없음
     */
    public function test_placeholder_is_replaced_and_no_footer(): void
    {
        $this->template('<p>그만 받기: <a href="{unsubscribe_url}">여기</a></p>');
        $this->answerFilter(['header' => self::HEADER_URL, 'page' => self::PAGE_URL]);

        ['body' => $body] = $this->render([GenericNotification::MARKETING_KEY => true]);

        $this->assertStringNotContainsString('{unsubscribe_url}', $body);
        $this->assertStringContainsString('unsubscribe?u=x', $body);
        $this->assertSame(0, substr_count($body, 'g7-unsubscribe-footer'));
    }

    /**
     * 주는 쪽이 없거나(필터 무응답) 값이 주소가 아니거나 한 값만 오면 헤더도 안내도 없다.
     *
     * @scenario case=marketing_without_provider
     *
     * @effects no_provider_no_headers, invalid_urls_dropped_together
     *
     * @return void 반환값 없음
     */
    public function test_no_or_invalid_provider_answer_adds_nothing(): void
    {
        $this->template('<p>본문</p>');

        foreach ([null, ['header' => 'javascript:alert(1)', 'page' => self::PAGE_URL], ['header' => self::HEADER_URL], 'https://x'] as $answer) {
            HookManager::clearFilter(GenericNotification::UNSUBSCRIBE_URL_FILTER);
            if ($answer !== null) {
                $this->answerFilter($answer);
            }

            ['mail' => $mail, 'body' => $body] = $this->render([GenericNotification::MARKETING_KEY => true]);

            $this->assertArrayNotHasKey('List-Unsubscribe', $mail->headers()->text);
            $this->assertSame(0, substr_count($body, 'g7-unsubscribe-footer'));
        }
    }

    /**
     * 광고성 표시가 없거나 받는 사람이 회원이 아니면 필터를 부르지 않는다.
     *
     * @scenario case=not_marketing
     *
     * @effects non_marketing_mail_has_no_unsubscribe_headers, filter_not_called_for_non_marketing_or_guest
     *
     * @return void 반환값 없음
     */
    public function test_filter_not_called_without_marker_or_for_guest(): void
    {
        $this->template('<p>본문</p>');
        $this->answerFilter(['header' => self::HEADER_URL, 'page' => self::PAGE_URL]);

        ['mail' => $mail] = $this->render([]);
        $this->assertArrayNotHasKey('List-Unsubscribe', $mail->headers()->text);

        // 값이 true 가 아닌 표시(문자열 '1')도 광고 메일로 보지 않는다.
        $this->render([GenericNotification::MARKETING_KEY => '1']);

        $guest = new class
        {
            public string $email = 'guest@example.com';

            public string $name = '비회원';
        };
        $this->render([GenericNotification::MARKETING_KEY => true], $guest);

        $this->assertSame(0, $this->filterCalls);
    }
}
