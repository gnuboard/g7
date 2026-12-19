<?php

namespace Tests\Feature\Console;

use App\CoreUpdate\CoreUpdatePreflight;
use App\Extension\Integrity\UnsignedPackagePolicy;
use App\Services\CoreUpdateService;
use App\Support\PhpBinaryResolver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `core:doctor` — 코어 업데이트 전 서버 진단 (7.2.3).
 *
 * 읽기만 하는 명령이다. 운영자가 출력을 그대로 질문 게시판에 붙이므로 비밀값·DB 접속 정보가 섞이면 안 된다.
 *
 * @scenario-manifest tests/scenarios/package-integrity.yaml
 */
class CoreDoctorCommandTest extends TestCase
{
    /**
     * GitHub 조회는 실패로 흉내 낸다 — 실패해도 다음 항목으로 넘어가야 한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(['message' => 'Not Found'], 404)]);
    }

    /**
     * --json 은 일곱 항목과 다음 할 일을 싣고, 업데이트 확인 실패는 경고(warn)로 둔다.
     *
     * @scenario case=core_doctor
     *
     * @effects core_doctor_reports_items_without_secrets
     *
     * @return void 반환값 없음
     */
    public function test_json_reports_every_item(): void
    {
        $exit = Artisan::call('core:doctor', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);

        $this->assertIsArray($payload);
        $this->assertSame(['php', 'signature', 'update', 'disk', 'writable', 'layout', 'last_failure'], array_keys($payload['items']));
        foreach ($payload['items'] as $key => $item) {
            $this->assertContains($item['status'], ['ok', 'warn', 'block'], $key);
        }
        $this->assertSame('warn', $payload['items']['update']['status']);
        $this->assertContains(PHP_BINARY.' artisan core:check-updates', $payload['next_steps']);
        $this->assertSame($payload['ok'] ? 0 : 1, $exit);
    }

    /**
     * 확인할 수 없는데 「미서명 패키지 차단」이 켜져 있으면 막힘 — 종료 코드 1.
     *
     * @scenario case=core_doctor
     *
     * @effects core_doctor_reports_items_without_secrets
     *
     * @return void 반환값 없음
     */
    public function test_blocked_item_exits_1(): void
    {
        config(['app.update.signature_backend' => 'none']);
        config(['settings.security.block_unsigned_packages' => true]);
        $this->app->instance(UnsignedPackagePolicy::class, new class extends UnsignedPackagePolicy
        {
            /**
             * 설정 저장소 없이 만든다(시험 대역).
             */
            public function __construct() {}

            /**
             * 차단 스위치가 늘 켜진 것으로 답한다.
             *
             * @return bool 늘 true
             */
            public function blocksUnsigned(): bool
            {
                return true;
            }
        });

        $exit = Artisan::call('core:doctor', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);

        $this->assertSame('block', $payload['items']['signature']['status']);
        $this->assertFalse($payload['ok']);
        $this->assertSame(1, $exit);
        // 막힌 항목마다 풀 명령 — 설정으로 끈 서버는 그 줄을 되돌린 뒤 설정 캐시를 비운다(계획 §J 8)
        $this->assertSame(PhpBinaryResolver::artisanCommand('config:clear'), $payload['items']['signature']['command']);
        $this->assertContains(PhpBinaryResolver::artisanCommand('config:clear'), $payload['next_steps']);
    }

    /**
     * 막힌 항목마다 다음 행동 명령이 있다 — 쓰기 권한이 막히면 웹 시작 전 점검과 같은 명령줄 업데이트 명령을 낸다(계획 §J 8).
     *
     * @scenario case=core_doctor
     *
     * @effects core_doctor_reports_items_without_secrets
     *
     * @return void 반환값 없음
     */
    public function test_every_blocked_item_has_a_next_command(): void
    {
        $this->app->instance(CoreUpdatePreflight::class, new class extends CoreUpdatePreflight
        {
            /**
             * 의존성 없이 만든다(시험 대역).
             */
            public function __construct() {}

            /**
             * 쓰기 권한이 막힌 것으로 답한다.
             *
             * @param  bool  $deep  깊은 검사 여부
             * @return array{ok: bool, checked: int, blocked: list<string>} 결과
             */
            public function checkWritableTargets(bool $deep = true): array
            {
                return ['ok' => false, 'checked' => 3, 'blocked' => ['app', 'config']];
            }

            /**
             * 공간 검사는 통과로 답한다.
             *
             * @param  bool  $deep  깊은 검사 여부
             * @return array<string, mixed> 결과
             */
            public function checkDiskSpace(bool $deep = true): array
            {
                return ['ok' => true, 'measurable' => true, 'free_bytes' => PHP_INT_MAX, 'required_bytes' => 0, 'source' => 'disk', 'scan_truncated' => false];
            }
        });

        Artisan::call('core:doctor', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true);

        $this->assertSame('block', $payload['items']['writable']['status']);
        $this->assertSame(PhpBinaryResolver::artisanCommand('core:update'), $payload['items']['writable']['command']);
        foreach ($payload['items'] as $key => $item) {
            if ($item['status'] === 'block') {
                $this->assertNotNull($item['command'], $key.' 막힘에 다음 행동 명령이 없다');
            }
        }
    }

    /**
     * 마지막 실패 — 리포트 이름의 시각 자리와 관계없이 가장 최근 실패 리포트를 찾는다.
     *
     * @scenario case=core_doctor
     *
     * @effects core_doctor_reports_items_without_secrets
     *
     * @return void 반환값 없음
     */
    public function test_last_failure_finds_latest_report(): void
    {
        $sample = CoreUpdateService::updateReportPath('failure');
        $file = dirname($sample).DIRECTORY_SEPARATOR.preg_replace('/\d{8}_\d{6}/', '29991231_235959', basename($sample));
        File::ensureDirectoryExists(dirname($file));
        file_put_contents($file, 'test');

        try {
            Artisan::call('core:doctor', ['--json' => true]);
            $payload = json_decode(Artisan::output(), true);
            $this->assertSame($file, $payload['items']['last_failure']['data']['path']);
        } finally {
            @unlink($file);
        }
    }

    /**
     * 사람이 읽는 출력에 앱 키·DB 비밀번호·DB 호스트·서버 호스트명·사이트 주소 호스트·GitHub 토큰이 없다 (DB 사용자 이름은 앱 루트 경로와 겹칠 수 있어 따로 보지 않는다 —
     * 이 명령은 DB 설정을 아예 읽지 않는다).
     *
     * @scenario case=core_doctor
     *
     * @effects core_doctor_reports_items_without_secrets
     *
     * @return void 반환값 없음
     */
    public function test_output_has_no_secrets(): void
    {
        Artisan::call('core:doctor');
        $text = Artisan::output();
        Artisan::call('core:doctor', ['--json' => true]);
        $text .= Artisan::output();

        foreach (array_filter([
            (string) config('app.key'),
            (string) config('database.connections.mysql.password'),
            (string) config('database.connections.mysql.host'),
            // 호스트명 — 서버 이름과 사이트 주소의 호스트(계획 §5 「비밀값 · 호스트명 미노출」)
            (string) gethostname(),
            (string) parse_url((string) config('app.url'), PHP_URL_HOST),
            (string) config('app.update.github_token'),
        ], fn (string $v) => strlen($v) >= 4) as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }
}
