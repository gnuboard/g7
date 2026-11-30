<?php

namespace Plugins\Sirsoft\MessageBizppurio\Tests\Feature\Middleware;

use Illuminate\Http\Request;
use Plugins\Sirsoft\MessageBizppurio\Http\Middleware\BizppurioWebhookIpWhitelist;
use Plugins\Sirsoft\MessageBizppurio\Tests\PluginTestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * 비즈뿌리오 발송 결과 웹훅 IP 허용 판정을 고정합니다 (코어 7.2.2 의 IP 판정 사용).
 *
 * 이중 스택 서버는 IPv4 발신을 `::ffff:a.b.c.d` 로 보고한다. 정확 일치(in_array)로는 허용 IP 의 통보가 403 이 되어
 * 결과가 조용히 버려졌다. 운영 환경과 같게 판정하도록 미들웨어를 직접 부른다(로컬·테스트 환경 우회를 끈다).
 */
class WebhookIpWhitelistTest extends PluginTestCase
{
    /**
     * 운영 환경으로 미들웨어를 부르고 통과 여부를 돌려줍니다.
     *
     * @param  string  $ip  요청 IP
     * @return bool 통과하면 true
     */
    private function passes(string $ip): bool
    {
        $env = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $request = Request::create('/webhook', 'POST', [], [], [], ['REMOTE_ADDR' => $ip]);
            (new BizppurioWebhookIpWhitelist)->handle($request, fn () => response('ok'));

            return true;
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());

            return false;
        } finally {
            $this->app['env'] = $env;
        }
    }

    /**
     * 미들웨어 허용 목록의 첫 IPv4 를 돌려줍니다 — 업체가 공개한 통보 서버 주소를 시험에 다시 적지 않는다.
     *
     * @return string 허용 IPv4
     */
    private function allowedIpv4(): string
    {
        $ips = (new \ReflectionClassConstant(BizppurioWebhookIpWhitelist::class, 'ALLOWED_IPS'))->getValue();

        return (string) collect($ips)->first(fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false);
    }

    /**
     * 허용 IP 는 그대로·mapped 형태 모두 통과하고, 그 밖은 403 입니다.
     *
     * @scenario case=exact_mapped_and_other_ip
     *
     * @effects webhook_ip_allows_exact_and_mapped_rejects_other
     *
     * @return void 반환값 없음
     */
    public function test_allowed_ip_passes_in_exact_and_mapped_forms(): void
    {
        $allowed = $this->allowedIpv4();
        $this->assertNotSame('', $allowed, '허용 목록에 IPv4 가 없습니다.');

        $this->assertTrue($this->passes($allowed));
        $this->assertTrue($this->passes('::ffff:'.$allowed), 'IPv4-mapped 형태의 허용 IP 가 막혔습니다.');
        $this->assertFalse($this->passes('203.0.113.9'));
        $this->assertFalse($this->passes('::ffff:203.0.113.9'));
    }
}
