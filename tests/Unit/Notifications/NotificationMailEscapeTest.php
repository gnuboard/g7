<?php

namespace Tests\Unit\Notifications;

use App\Extension\HookArgumentSerializer;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\GenericNotification;
use App\Notifications\NotificationVariables;
use App\Services\NotificationTemplateService;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 알림 메일 본문은 변수 값을 글자로 이스케이프하고, 일부러 HTML 을 넣는 변수(HtmlString)만 그대로 통과시키는지 검증합니다.
 *
 * 메일 본문은 HTML 인데 치환(`NotificationContentBehavior::replaceVariables`)이 값을 그대로 끼워 넣어, 비회원이 주문자 이름에
 * `<a href=…>[주문 확인하기]</a>` 를 적으면 판매자 메일에 진짜 링크가 생겼다(피싱·열람 추적·가짜 공지). 메일 본문 치환만
 * 이스케이프하고, 제목(메일 머리글)·사이트 알림·확장 채널로 넘기는 data 는 글자 그대로 둔다.
 *
 * @scenario-manifest tests/scenarios/notification-mail-escape.yaml
 */
class NotificationMailEscapeTest extends TestCase
{
    /** 시험용 알림 유형 */
    private const TYPE = 'zz_mail_escape';

    /** 고객이 적은 악용 입력 */
    private const HOSTILE = '홍길동<a href="https://evil.example/login">[주문 확인하기]</a>';

    /**
     * 메일·사이트 알림 템플릿을 메모리 객체로 대신합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $template = new NotificationTemplate;
        $template->subject = ['ko' => '{orderer_name}님 주문'];
        $template->body = ['ko' => '<p>{orderer_name}님이 주문했습니다.</p><div>{message}</div><p>{table}</p>'];
        $template->is_active = true;

        $service = $this->createMock(NotificationTemplateService::class);
        $service->method('resolve')->willReturn($template);
        $this->app->instance(NotificationTemplateService::class, $service);
    }

    /**
     * 악용 입력과 HTML 변수를 실은 알림을 만듭니다.
     *
     * @return GenericNotification 알림
     */
    private function notification(): GenericNotification
    {
        return new GenericNotification(self::TYPE, 'core.test', [
            'orderer_name' => self::HOSTILE,
            'message' => new HtmlString('첫 줄<br />'.e('<b>둘째</b>')),
            'table' => new HtmlString('<table><tr><td>A</td></tr></table>'),
        ]);
    }

    /**
     * 수신자를 만듭니다.
     *
     * @return User 수신자
     */
    private function recipient(): User
    {
        return new User(['email' => 'buyer@example.test', 'language' => 'ko']);
    }

    /**
     * 메일 본문의 고객 입력은 태그가 아니라 글자로 들어가고, HtmlString 변수만 HTML 로 남는다. 제목은 이스케이프하지 않는다.
     *
     * @return void 반환값 없음
     *
     * @scenario channel=mail
     *
     * @effects mail_body_escapes_plain_values, html_marked_values_pass_through, mail_subject_not_escaped
     */
    #[Test]
    public function mail_body_escapes_customer_text_but_keeps_marked_html(): void
    {
        $mail = $this->notification()->toMail($this->recipient());
        $body = $mail->content()->with['body'];

        $this->assertStringNotContainsString('<a href', $body, '고객이 적은 링크가 메일에서 링크가 되지 않는다');
        $this->assertStringContainsString(e(self::HOSTILE), $body, '고객이 적은 글자는 그대로 보인다');
        $this->assertStringContainsString('<div>첫 줄<br />&lt;b&gt;둘째&lt;/b&gt;</div>', $body, 'HtmlString 은 한 번만 이스케이프된 채 통과');
        // 블록 HTML 변수만 든 문단은 걷힌다 — 이스케이프한 일반 값은 블록 태그가 없어 문단을 걷게 하지 못한다
        $this->assertStringContainsString('<table><tr><td>A</td></tr></table>', $body);
        $this->assertStringNotContainsString('<p><table>', $body);

        $this->assertSame(self::HOSTILE.'님 주문', $mail->envelope()->subject, '제목은 메일 머리글이라 글자 그대로');
    }

    /**
     * 사이트 알림 본문과 저장 data 는 이스케이프하지 않고, HtmlString 은 글자(JSON 으로 저장 가능한 값)로 바뀐다.
     *
     * @return void 반환값 없음
     *
     * @scenario channel=database
     *
     * @effects non_mail_channels_keep_plain_text, html_marked_values_stored_as_strings
     */
    #[Test]
    public function database_payload_is_not_escaped_and_stores_strings(): void
    {
        $payload = $this->notification()->toArray($this->recipient());

        $this->assertStringContainsString(self::HOSTILE, $payload['body'], '사이트 알림은 글자로 그려지므로 이스케이프하지 않는다');
        $this->assertIsString($payload['data']['table']);
        $this->assertSame('{"table":"<table><tr><td>A<\/td><\/tr><\/table>"}', json_encode(['table' => $payload['data']['table']]));
        $this->assertIsString($this->notification()->getDataFor($this->recipient())['message'], '확장 채널로 넘기는 data 도 글자');
    }

    /**
     * 치환표는 요청할 때만 이스케이프한다.
     *
     * @return void 반환값 없음
     *
     * @scenario channel=replacements
     *
     * @effects mail_body_escapes_plain_values
     */
    #[Test]
    public function replacements_escape_only_when_asked(): void
    {
        $data = ['name' => '<b>A&B</b>', 'html' => new HtmlString('<i>x</i>'), 'langs' => ['ko' => '<가>', 'en' => '<A>']];

        $this->assertSame(['{name}' => '<b>A&B</b>', '{html}' => '<i>x</i>', '{langs}' => '<가>'], NotificationVariables::replacements($data, 'ko'));
        $this->assertSame(
            ['{name}' => '&lt;b&gt;A&amp;B&lt;/b&gt;', '{html}' => '<i>x</i>', '{langs}' => '&lt;가&gt;'],
            NotificationVariables::replacements($data, 'ko', escapeHtml: true),
        );
    }

    /**
     * 여럿에게 나누어 큐로 보낼 때도 HtmlString 표시가 지켜진다(종전에는 일반 객체라 null 이 되어 자리가 비었다).
     *
     * @return void 반환값 없음
     *
     * @scenario channel=queue
     *
     * @effects html_marked_values_survive_queue
     */
    #[Test]
    public function html_string_round_trips_through_hook_queue(): void
    {
        $restored = HookArgumentSerializer::deserialize(HookArgumentSerializer::serialize([['table' => new HtmlString('<table></table>')]]));

        $this->assertInstanceOf(HtmlString::class, $restored[0]['table']);
        $this->assertSame('<table></table>', $restored[0]['table']->toHtml());
    }
}
