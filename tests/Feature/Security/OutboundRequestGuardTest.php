<?php

namespace Tests\Feature\Security;

use App\Enums\ScheduleResultStatus;
use App\Enums\ScheduleTriggerType;
use App\Enums\ScheduleType;
use App\Exceptions\LanguagePackOperationException;
use App\Exceptions\OutboundRedirectBlockedException;
use App\Extension\Helpers\GithubHelper;
use App\Extension\Integrity\PackageAcquirer;
use App\Models\Schedule;
use App\Models\ScheduleHistory;
use App\Rules\PublicOutboundUrl;
use App\Services\Analytics\CloudIpRangeService;
use App\Services\CoreUpdateService;
use App\Services\DriverConnectionTester;
use App\Services\GeoIpDatabaseService;
use App\Services\LanguagePackService;
use App\Services\Schedule\ScheduleDispatcher;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 서버가 대신 보내는 outbound 요청이 내부망을 타격하지 못하는지 검증한다 (SSRF 방어).
 *
 * 각 케이스는 `Http::fake()` 로 실제 통신을 가로챈 뒤 `Http::assertNothingSent()` 로
 * "요청 자체가 나가지 않았음" 을 확인한다 — 게이트 도입 전에는 요청이 실제로 전송된다.
 */
class OutboundRequestGuardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 테스트 준비
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response('ok', 200)]);

        // 개발 PC 에서 관리자 화면으로 「내부 주소 허용」을 켜 두면(storage/app/settings/security.json) 부팅 때
        // 설정으로 스며든다 — 기본값(차단)을 전제로 하는 단언이 환경에 따라 뒤집히지 않게 고정한다.
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', false);
    }

    /**
     * 언어팩 설치는 내부 네트워크 주소에서 내려받지 않는다.
     *
     * @param  string  $url  내부망을 가리키는 다운로드 URL
     *
     * @scenario host_form=ideographic_dot_u3002, target=loopback_or_private, entry_point=language_pack_url
     *
     * @effects language_pack_install_from_url_rejects_normalized_internal_host
     *
     * @return void 반환값 없음
     */
    #[DataProvider('internalUrlProvider')]
    public function test_language_pack_install_from_url_blocks_internal_addresses(string $url): void
    {
        $this->expectException(LanguagePackOperationException::class);

        try {
            app(LanguagePackService::class)->installFromUrl($url, null);
        } finally {
            Http::assertNothingSent();
        }
    }

    /**
     * 언어팩 다운로드는 원격 코드를 가져오므로, 내부 주소 허용 설정을 켜도 계속 차단한다.
     *
     * @scenario entry_point=language_pack_url, target=loopback_or_private
     *
     * @effects language_pack_install_from_url_rejects_normalized_internal_host
     *
     * @return void 반환값 없음
     */
    public function test_language_pack_install_stays_blocked_even_when_internal_is_allowed(): void
    {
        $this->allowInternalOutboundUrls();

        $this->expectException(LanguagePackOperationException::class);

        try {
            app(LanguagePackService::class)->installFromUrl('http://127.0.0.1/pack.zip', null);
        } finally {
            Http::assertNothingSent();
        }
    }

    /**
     * URL 호출 스케줄은 내부 네트워크 주소를 호출하지 않는다.
     *
     * @param  string  $url  내부망을 가리키는 스케줄 URL
     *
     * @scenario host_form=ideographic_dot_u3002, target=loopback_or_private, entry_point=schedule_url
     *
     * @effects schedule_url_rejects_normalized_internal_host
     *
     * @return void 반환값 없음
     */
    #[DataProvider('internalUrlProvider')]
    public function test_url_schedule_blocks_internal_addresses(string $url): void
    {
        $this->assertUrlScheduleIsBlocked($url);
    }

    /**
     * 사내 엔드포인트 주기 호출은 내부 주소 허용 설정으로 가능하다 (운영 옵트인).
     *
     * @scenario host_form=ascii, target=loopback_or_private, entry_point=schedule_url
     *
     * @effects allow_internal_outbound_setting_keeps_structural_check_only
     *
     * @return void 반환값 없음
     */
    public function test_url_schedule_allows_internal_address_when_setting_is_enabled(): void
    {
        $this->allowInternalOutboundUrls();

        $history = $this->runSchedule($this->makeUrlSchedule('http://192.168.0.10/cron'));

        $this->assertSame(ScheduleResultStatus::Success, $history->status);
        Http::assertSentCount(1);
    }

    /**
     * 내부 주소를 허용해도 userinfo(@) 로 목적지를 위장한 URL 은 계속 차단한다.
     *
     * @scenario host_form=ascii, target=loopback_or_private, entry_point=schedule_url
     *
     * @effects userinfo_disguised_host_is_rejected, allow_internal_outbound_setting_keeps_structural_check_only
     *
     * @return void 반환값 없음
     */
    public function test_url_schedule_blocks_userinfo_disguise_even_when_internal_is_allowed(): void
    {
        $this->allowInternalOutboundUrls();

        $this->assertUrlScheduleIsBlocked('http://example.com@169.254.169.254/latest/meta-data/');
    }

    /**
     * FormRequest 게이트(`PublicOutboundUrl` Rule)도 같은 정규화를 거친다.
     *
     * 이 Rule 이 스케줄 생성·언어팩 URL 설치 등의 프론트도어다. 서비스 계층만 막고
     * 여기가 열려 있으면 저장 자체는 성공해 위조 URL 이 설정에 남는다.
     *
     * @param  string  $url  내부망을 가리키는 URL
     *
     * @scenario host_form=ideographic_dot_u3002, target=loopback_or_private, entry_point=form_request_rule
     *
     * @effects form_request_rule_rejects_normalized_internal_host
     *
     * @return void 반환값 없음
     */
    #[DataProvider('internalUrlProvider')]
    public function test_public_outbound_url_rule_blocks_internal_addresses(string $url): void
    {
        $validator = validator(
            ['endpoint' => $url],
            ['endpoint' => [new PublicOutboundUrl(['http', 'https'])]],
        );

        $this->assertTrue(
            $validator->fails(),
            "차단되어야 하는 URL 이 FormRequest 게이트를 통과함: {$url}"
        );
    }

    /**
     * 정규화가 정상 외부 URL 까지 막지는 않는다 (프론트도어 회귀 방지).
     *
     * @scenario host_form=ascii, target=public, entry_point=form_request_rule
     * @scenario host_form=unicode_u_label, target=public, entry_point=form_request_rule
     *
     * @effects public_ascii_domain_still_allowed, real_internationalized_domain_still_allowed, punycode_a_label_still_allowed, non_standard_port_public_url_still_allowed
     *
     * @return void 반환값 없음
     */
    public function test_public_outbound_url_rule_still_allows_public_urls(): void
    {
        $urls = [
            'https://api.example.com/shipping/fee',
            'https://api.example.com:8443/shipping/fee',
            'https://github.com/owner/repo/releases/download/v1/pack.zip',
            // 정당한 국제화 도메인은 정규화 후에도 통과해야 한다.
            "https://\u{4F8B}\u{3048}.jp/shipping/fee",
            'https://xn--r8jz45g.jp/shipping/fee',
        ];

        foreach ($urls as $url) {
            $validator = validator(
                ['endpoint' => $url],
                ['endpoint' => [new PublicOutboundUrl(['http', 'https'])]],
            );

            $this->assertFalse($validator->fails(), "정상 URL 이 차단됨: {$url}");
        }
    }

    /**
     * URL 스케줄 실행이 차단되고 요청이 전송되지 않았음을 단언합니다.
     *
     * 실행기는 실행 실패를 예외로 전파하지 않고 실패 이력을 돌려준다. 차단도 그 경로를 그대로 탄다.
     *
     * @param  string  $url  호출 대상 URL
     * @return void 반환값 없음
     */
    private function assertUrlScheduleIsBlocked(string $url): void
    {
        $schedule = $this->makeUrlSchedule($url);

        $history = $this->runSchedule($schedule);

        $this->assertNotNull($history, "차단된 URL 스케줄의 실행 이력이 남지 않음: {$url}");
        $this->assertSame(
            ScheduleResultStatus::Failed,
            $history->status,
            "차단되어야 하는 URL 스케줄이 실행됨: {$url}"
        );
        Http::assertNothingSent();
        $this->assertSame(
            ScheduleResultStatus::Failed,
            $schedule->fresh()->last_result,
            "차단된 스케줄이 실패로 기록되지 않음: {$url}"
        );
    }

    /**
     * 웹소켓 연결 테스트는 localhost·사설 IP 를 정상 구성으로 허용한다 (기본 설치 동작).
     *
     * @param  string  $host  드라이버 설정의 websocket_host
     *
     * @scenario entry_point=websocket_host, target=loopback_or_private
     *
     * @effects websocket_test_allows_local_and_private_hosts
     *
     * @return void 반환값 없음
     */
    #[DataProvider('legitimateWebsocketHostProvider')]
    public function test_websocket_test_allows_local_and_private_hosts(string $host): void
    {
        $result = app(DriverConnectionTester::class)->testWebsocket([
            'websocket_host' => $host,
            'websocket_port' => 8080,
            'websocket_scheme' => 'http',
        ]);

        $this->assertTrue($result['success']);
    }

    /**
     * 웹소켓 연결 테스트는 정상 설정에서 나올 수 없는 위조 host 를 거부한다.
     *
     * @param  string  $host  구조적으로 위조된 websocket_host
     *
     * @scenario entry_point=websocket_host
     *
     * @effects websocket_test_rejects_structurally_forged_hosts
     *
     * @return void 반환값 없음
     */
    #[DataProvider('forgedWebsocketHostProvider')]
    public function test_websocket_test_rejects_structurally_forged_hosts(string $host): void
    {
        $result = app(DriverConnectionTester::class)->testWebsocket([
            'websocket_host' => $host,
            'websocket_port' => 8080,
            'websocket_scheme' => 'https',
        ]);

        $this->assertFalse($result['success']);
        Http::assertNothingSent();
    }

    /**
     * 내부망 URL 목록.
     *
     * @return array<string, array{string}> 데이터 케이스 (케이스 이름 → 테스트 인자)
     */
    public static function internalUrlProvider(): array
    {
        return [
            '클라우드 메타데이터' => ['http://169.254.169.254/latest/meta-data/'],
            '루프백' => ['http://127.0.0.1:8080/pack.zip'],
            'localhost' => ['http://localhost/pack.zip'],
            '사설 IP' => ['http://10.0.0.5/pack.zip'],
            'userinfo 위장' => ['https://github.com@127.0.0.1/pack.zip'],

            // 점 동등 유니코드 문자(U+3002·U+FF0E·U+FF61)와 전각 슬래시(U+FF0F)는
            // 연결 계층의 UTS#46 정규화에서 ASCII 로 바뀐다. 게이트가 원문으로만 판정하면
            // 검증 시점과 접속 시점의 host 가 달라져 내부망이 열린다.
            'U+3002 로 감춘 localhost' => ["http://localhost\u{3002}/pack.zip"],
            'U+FF0E 로 감춘 localhost' => ["http://localhost\u{FF0E}/pack.zip"],
            'U+FF61 로 감춘 localhost' => ["http://localhost\u{FF61}/pack.zip"],
            'U+3002 로 감춘 루프백 IP' => ["http://127\u{3002}0\u{3002}0\u{3002}1/pack.zip"],
            'U+FF0E 로 감춘 메타데이터' => ["http://169\u{FF0E}254\u{FF0E}169\u{FF0E}254/latest/meta-data/"],
            '전각 슬래시로 감춘 루프백' => ["http://127.0.0.1\u{FF0F}.example.com/pack.zip"],
            '후행 점 localhost' => ['http://localhost./pack.zip'],
        ];
    }

    /**
     * 정상 운영에서 쓰이는 웹소켓 host 목록 (기본값 포함).
     *
     * @return array<string, array{string}> 데이터 케이스 (케이스 이름 → 테스트 인자)
     */
    public static function legitimateWebsocketHostProvider(): array
    {
        return [
            '기본값 localhost' => ['localhost'],
            '루프백 IP' => ['127.0.0.1'],
            '사내 사설 IP' => ['192.168.0.10'],
            '공개 도메인' => ['ws.example.com'],
        ];
    }

    /**
     * 구조적으로 위조된 웹소켓 host 목록.
     *
     * @return array<string, array{string}> 데이터 케이스 (케이스 이름 → 테스트 인자)
     */
    public static function forgedWebsocketHostProvider(): array
    {
        return [
            'userinfo 위장' => ['example.com@169.254.169.254'],
            '제어문자 주입' => ["example.com\r\nX-Injected: 1"],
        ];
    }

    /**
     * 수동 실행 진입점(수동 실행 API 와 같은 경로)으로 스케줄을 실행합니다.
     *
     * @param  Schedule  $schedule  실행 대상 스케줄
     * @return ScheduleHistory|null 실행 이력
     */
    private function runSchedule(Schedule $schedule): ?ScheduleHistory
    {
        return app(ScheduleDispatcher::class)->dispatch($schedule->fresh(), ScheduleTriggerType::Manual);
    }

    /**
     * URL 호출 스케줄을 생성합니다.
     *
     * @param  string  $url  호출 대상 URL
     * @return Schedule 생성된 스케줄
     */
    private function makeUrlSchedule(string $url): Schedule
    {
        return Schedule::create([
            'name' => 'outbound 가드 테스트 스케줄',
            'type' => ScheduleType::Url,
            'command' => $url,
            'expression' => '* * * * *',
            'is_active' => true,
        ]);
    }

    /**
     * 관리자 환경설정에서 내부 주소 호출 허용을 켭니다.
     *
     * @return void 반환값 없음
     */
    private function allowInternalOutboundUrls(): void
    {
        Config::set('g7_settings.core.security.allow_internal_outbound_urls', true);
    }

    /**
     * 스케줄 URL 호출은 리다이렉트를 따라가되 매 홉 재검증 콜백을 건다.
     *
     * `Http::fake()` 는 Guzzle 핸들러를 대체해 리다이렉트를 실제로 따라가지 않으므로, 여기서는
     * **옵션이 걸려 있는지** 와 **그 판정자가 내부 주소를 거부하는지** 를 잰다. 실제 추종을 끊는지는
     * `Tests\Unit\Support\OutboundRedirectHopTest` 가 MockHandler 로 센다.
     *
     * @scenario case=internal_redirect_target__schedule_url
     *
     * @effects schedule_url_call_revalidates_each_redirect_hop
     *
     * @return void 반환값 없음
     */
    public function test_url_schedule_revalidates_every_redirect_hop(): void
    {
        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response('ok', 200);
        });

        $this->runSchedule($this->makeUrlSchedule('https://public.example.test/redir'));

        Http::assertSentCount(1);
        $onRedirect = $this->assertRedirectGuardDeclared($options);

        // 판정자가 내부 주소를 실제로 거부하는지 — 옵션만 걸고 판정이 느슨하면 막지 못한다.
        $this->assertRedirectHopBlocked($onRedirect, 'http://169.254.169.254/latest/meta-data/');
        $this->assertRedirectHopBlocked($onRedirect, 'http://redis:6379/');
    }

    /**
     * 「내부 주소 허용」을 켠 운영자의 스케줄은 리다이렉트 목적지도 같은 설정을 존중한다.
     *
     * @scenario case=internal_redirect_target__schedule_url
     *
     * @effects schedule_url_call_revalidates_each_redirect_hop
     *
     * @return void 반환값 없음
     */
    public function test_url_schedule_redirect_check_honours_the_internal_opt_in(): void
    {
        $this->allowInternalOutboundUrls();

        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response('ok', 200);
        });

        $this->runSchedule($this->makeUrlSchedule('http://192.168.0.10/cron'));

        $onRedirect = $this->assertRedirectGuardDeclared($options);

        // 설정을 켰으면 사내 주소로 넘기는 리다이렉트는 통과해야 한다(정상 운영).
        $onRedirect(...$this->redirectArgs('http://192.168.0.11/next'));

        // 켜도 userinfo 위장은 계속 거부한다.
        $this->assertRedirectHopBlocked($onRedirect, 'http://example.com@169.254.169.254/');
    }

    /**
     * 주소로 언어팩 설치는 리다이렉트 목적지도 「내부 주소 허용」과 무관하게 공개 주소만 받는다.
     *
     * @scenario case=internal_redirect_target__language_pack_url
     *
     * @effects language_pack_download_revalidates_each_redirect_hop
     *
     * @return void 반환값 없음
     */
    public function test_language_pack_download_revalidates_every_redirect_hop(): void
    {
        $this->allowInternalOutboundUrls();

        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response('not a zip', 200);
        });

        try {
            app(LanguagePackService::class)->installFromUrl('https://public.example.test/pack.zip', null);
        } catch (\Throwable) {
            // ZIP 이 아니므로 설치 자체는 실패한다 — 여기서는 전송 옵션만 본다.
        }

        $onRedirect = $this->assertRedirectGuardDeclared($options);

        // 원격 코드를 내려받는 지점이라 설정을 켜도 사내 주소로 넘기는 리다이렉트는 거부한다.
        $this->assertRedirectHopBlocked($onRedirect, 'http://192.168.0.10/pack.zip');
        $this->assertRedirectHopBlocked($onRedirect, 'http://instance-data/pack.zip');
    }

    /**
     * 서명 파일 내려받기도 리다이렉트 목적지를 다시 검사한다.
     *
     * @scenario case=internal_redirect_target__signature_download
     *
     * @effects signature_download_revalidates_each_redirect_hop
     *
     * @return void 반환값 없음
     */
    public function test_signature_download_revalidates_every_redirect_hop(): void
    {
        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response('signature', 200);
        });

        app(PackageAcquirer::class)->downloadSignature(
            'https://public.example.test/package.g7sig',
            storage_path('app/temp/outbound-guard-test'),
        );

        $onRedirect = $this->assertRedirectGuardDeclared($options);
        $this->assertRedirectHopBlocked($onRedirect, 'http://127.0.0.1/package.g7sig');
    }

    /**
     * GeoIP 데이터 내려받기는 진입 주소부터 검사한다 — 훅으로 목적지를 바꿔도 내부망으로 나가지 않는다.
     *
     * @scenario case=internal_redirect_target__geoip_download
     *
     * @effects geoip_download_validates_entry_url_and_does_not_retry_blocked_redirects
     *
     * @return void 반환값 없음
     */
    public function test_geoip_download_validates_the_entry_url(): void
    {
        $method = new \ReflectionMethod(GeoIpDatabaseService::class, 'downloadArchive');

        $result = $method->invoke(
            app(GeoIpDatabaseService::class),
            'http://169.254.169.254/geoip.tar.gz',
            storage_path('app/temp/outbound-guard-geoip.tar.gz'),
            ['timeout' => 5, 'retry_attempts' => 1, 'retry_delay_ms' => 0],
        );

        $this->assertFalse($result['success']);
        $this->assertSame('url_not_public', $result['status']);
        Http::assertNothingSent();
    }

    /**
     * 확장·코어 내려받기(GitHub)는 원격 응답이 준 주소를 검사하고, 리다이렉트도 다시 검사한다.
     *
     * 릴리스 자산은 S3·codeload 로 리다이렉트되므로 호스트 허용목록이 아니라 「공개 주소인가」로 판정한다.
     *
     * @scenario case=internal_redirect_target__github_download
     *
     * @effects github_download_validates_entry_url_and_revalidates_hops
     *
     * @return void 반환값 없음
     */
    public function test_github_download_validates_the_url_and_revalidates_hops(): void
    {
        $savePath = storage_path('app/temp/outbound-guard-archive.zip');

        try {
            GithubHelper::downloadArchive('http://169.254.169.254/o/r.zip', $savePath);
            $this->fail('내부 주소 아카이브 내려받기가 통과했습니다.');
        } catch (\RuntimeException) {
            Http::assertNothingSent();
        }

        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response('zipbytes', 200);
        });

        GithubHelper::downloadArchive('https://api.github.com/repos/o/r/zipball/v1', $savePath);

        $onRedirect = $this->assertRedirectGuardDeclared($options);

        // 정상 리다이렉트(릴리스 자산 → 공개 CDN)는 통과해야 한다.
        $onRedirect(...$this->redirectArgs('https://codeload.example.test/o/r/zip/v1'));
        $this->assertRedirectHopBlocked($onRedirect, 'http://100.100.100.200/latest/meta-data/');
    }

    /**
     * 앵커 없는 정규식 때문에 통과하던 위조 GitHub 주소를 거부한다.
     *
     * @scenario case=unanchored_github_url__parse_url
     *
     * @effects github_url_parsing_is_anchored_to_the_github_host
     *
     * @return void 반환값 없음
     */
    public function test_forged_github_urls_are_refused(): void
    {
        $this->assertFalse(GithubHelper::isGithubRepoUrl('https://evil.example/?x=github.com/owner/repo'));
        $this->assertFalse(GithubHelper::isGithubRepoUrl('https://github.com.evil.example/owner/repo'));
        $this->assertFalse(GithubHelper::isGithubRepoUrl('https://github.com@evil.example/owner/repo'));
        $this->assertTrue(GithubHelper::isGithubRepoUrl('https://github.com/owner/repo'));
        $this->assertTrue(GithubHelper::isGithubRepoUrl('https://www.github.com/owner/repo.git'));

        try {
            GithubHelper::parseUrl('https://evil.example/?x=github.com/owner/repo');
            $this->fail('위조 GitHub 주소가 owner/repo 로 읽혔습니다.');
        } catch (\RuntimeException) {
            // 기대한 거부
        }
    }

    /**
     * GeoIP 데이터 내려받기도 매 홉 재검증 옵션을 걸고, 그 판정자가 내부 주소를 거부한다.
     *
     * 목적지는 훅(`core.geoip.database.filter_download_context`)으로 설치된 어떤 확장이든 통째로
     * 바꿀 수 있다 — 진입 검증만으로는 302 로 내부를 가리키는 경로를 막지 못한다.
     *
     * @scenario case=internal_redirect_target__geoip_download
     *
     * @effects geoip_download_validates_entry_url_and_does_not_retry_blocked_redirects
     *
     * @return void 반환값 없음
     */
    public function test_geoip_download_revalidates_hops(): void
    {
        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response('archivebytes', 200);
        });

        $method = new \ReflectionMethod(GeoIpDatabaseService::class, 'downloadArchive');
        $method->invoke(
            app(GeoIpDatabaseService::class),
            'https://download.example.test/geoip.tar.gz',
            storage_path('app/temp/outbound-guard-geoip-hop.tar.gz'),
            ['timeout' => 5, 'retry_attempts' => 1, 'retry_delay_ms' => 0],
        );

        $onRedirect = $this->assertRedirectGuardDeclared($options);
        $this->assertRedirectHopBlocked($onRedirect, 'http://169.254.169.254/latest/meta-data/');
    }

    /**
     * 코어 최신 버전 조회도 매 홉 재검증 옵션을 걸고, 그 판정자가 내부 주소를 거부한다.
     *
     * @scenario case=internal_redirect_target__github_download
     *
     * @effects github_download_validates_entry_url_and_revalidates_hops
     *
     * @return void 반환값 없음
     */
    public function test_core_update_release_lookup_revalidates_hops(): void
    {
        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response(['tag_name' => 'v7.2.2'], 200);
        });

        $method = new \ReflectionMethod(CoreUpdateService::class, 'fetchLatestVersionFromGithub');
        $method->invoke(app(CoreUpdateService::class), 'https://github.com/gnuboard/g7');

        $onRedirect = $this->assertRedirectGuardDeclared($options);
        $this->assertRedirectHopBlocked($onRedirect, 'http://metadata.goog/computeMetadata/v1/');
    }

    /**
     * 클라우드 IP 대역 목록 내려받기도 매 홉 재검증 옵션을 걸고, 그 판정자가 내부 주소를 거부한다.
     *
     * @scenario case=internal_redirect_target__geoip_download
     *
     * @effects geoip_download_validates_entry_url_and_does_not_retry_blocked_redirects
     *
     * @return void 반환값 없음
     */
    public function test_cloud_ip_range_refresh_revalidates_hops(): void
    {
        Config::set('analytics.cloud_ip_ranges.sources', [
            'example' => 'https://ranges.example.test/ip-ranges.json',
        ]);

        $options = [];
        Http::fake(function ($request, array $requestOptions) use (&$options) {
            $options[] = $requestOptions;

            return Http::response(['prefixes' => []], 200);
        });

        app(CloudIpRangeService::class)->refresh();

        $onRedirect = $this->assertRedirectGuardDeclared($options);
        $this->assertRedirectHopBlocked($onRedirect, 'http://instance-data/latest/meta-data/');
    }

    /**
     * 전송 옵션에 매 홉 재검증 가드가 걸려 있는지 확인하고 그 콜백을 돌려줍니다.
     *
     * @param  array<int, array<string, mixed>>  $options  포획한 요청 옵션 목록
     * @return callable 리다이렉트 재검증 콜백
     */
    private function assertRedirectGuardDeclared(array $options): callable
    {
        $this->assertNotSame([], $options, '요청이 전송되지 않아 옵션을 포획하지 못했습니다.');

        $allowRedirects = $options[0]['allow_redirects'] ?? null;

        $this->assertIsArray($allowRedirects, '리다이렉트 재검증 옵션이 걸려 있지 않습니다.');
        $this->assertSame(['http', 'https'], $allowRedirects['protocols']);
        $this->assertIsCallable($allowRedirects['on_redirect']);

        return $allowRedirects['on_redirect'];
    }

    /**
     * 재검증 콜백이 그 주소를 거부하는지 확인합니다.
     *
     * @param  callable  $onRedirect  재검증 콜백
     * @param  string  $url  거부되어야 하는 리다이렉트 목적지
     * @return void 반환값 없음
     */
    private function assertRedirectHopBlocked(callable $onRedirect, string $url): void
    {
        try {
            $onRedirect(...$this->redirectArgs($url));
            $this->fail("차단되어야 하는 리다이렉트 목적지가 통과함: {$url}");
        } catch (OutboundRedirectBlockedException $e) {
            $this->assertSame($url, $e->url);
        }
    }

    /**
     * 재검증 콜백에 넘길 인자(요청·응답·목적지)를 만듭니다.
     *
     * @param  string  $url  리다이렉트 목적지
     * @return array{0: GuzzleRequest, 1: GuzzleResponse, 2: Uri} 콜백 인자
     */
    private function redirectArgs(string $url): array
    {
        return [
            new GuzzleRequest('GET', 'https://public.example.test/redir'),
            new GuzzleResponse(302, ['Location' => $url]),
            new Uri($url),
        ];
    }
}
