<?php

namespace Tests\Feature\Support;

use App\Exceptions\ExtensionUpdateFailedException;
use App\Extension\Support\ExtensionUpdateReport;
use App\Http\Resources\UnplacedBundledNoticeResource;
use App\Services\Queue\QueueWorkerRegistry;
use App\Services\UnplacedBundledNoticeService;
use App\Support\BootstrapCacheMarker;
use App\Support\PhpBinaryResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * 웹 화면이 「복사해 칠 명령」을 그리는 응답마다 PHP 꼬리표(`php_note`)를 싣는다 — 명령이 `php` 그대로일 때만.
 *
 * 계획 §H 「결과가 php 그대로이고 웹이면 안내 끝에 꼬리표」. D24 가 손으로 열거한 네 곳 밖의 응답(확장 업데이트 실패·
 * 정리된 업데이트·미배치 번들 안내·부트스트랩 캐시 배너·큐 supervisor 명령)을 같은 규칙으로 맞춘다(D32, 7.2.3 계획 대조 2회차).
 *
 * @scenario-manifest tests/scenarios/core-update-web.yaml
 */
class PhpBinaryNotePayloadTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 웹 경로 판정과 탐지 경로 대역, 이 시험이 남긴 캐시 표식을 되돌린다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        PhpBinaryResolver::$consoleOverrideForTests = null;
        (new \ReflectionProperty(PhpBinaryResolver::class, 'detectedWebBinary'))->setValue(null, null);
        BootstrapCacheMarker::clear(BootstrapCacheMarker::ROUTES);

        parent::tearDown();
    }

    /**
     * 웹 요청으로 보고, 탐지한 CLI 경로를 정한다.
     *
     * @param  string  $detected  탐지한 PHP 경로 (`php` 면 실제 경로를 모름)
     * @return void 반환값 없음
     */
    private function webWithDetected(string $detected): void
    {
        PhpBinaryResolver::$consoleOverrideForTests = false;
        (new \ReflectionProperty(PhpBinaryResolver::class, 'detectedWebBinary'))->setValue(null, $detected);
        config(['process.php_binary' => '']);
    }

    /**
     * 각 응답의 꼬리표를 모은다.
     *
     * @return array<string, mixed> 응답별 php_note
     */
    private function notes(): array
    {
        $failure = ExtensionUpdateReport::failureFields(
            new ExtensionUpdateFailedException('실패', 'unchanged'), 'module', 'sirsoft-board'
        );

        $notice = (new UnplacedBundledNoticeResource(app(UnplacedBundledNoticeService::class)->noticeFor(null, ['module'])))->toArray(request());

        return [
            'extension_update_failure' => $failure['php_note'],
            // 화면이 받는 모양 그대로 — 리소스가 칸을 골라 내보내므로 서비스 결과가 아니라 리소스 출력을 잰다
            'unplaced_bundled_notice' => array_key_exists('php_note', $notice) ? $notice['php_note'] : 'missing',
            'bootstrap_cache' => BootstrapCacheMarker::summary()['php_note'],
            'queue_status' => app(QueueWorkerRegistry::class)->statusReport()['php_note'],
        ];
    }

    /**
     * 실제 경로를 모르는 웹 서버면 네 응답 모두 꼬리표를 싣고, 경로를 알면 모두 null 이다.
     *
     * @scenario actor=with_permission
     *
     * @effects guidance_commands_use_server_php_path
     *
     * @return void 반환값 없음
     */
    public function test_command_payloads_carry_php_note_only_when_path_unknown(): void
    {
        BootstrapCacheMarker::mark(BootstrapCacheMarker::ROUTES, 'insufficient_memory');

        $this->webWithDetected('php');
        $unknown = $this->notes();
        foreach ($unknown as $payload => $note) {
            $this->assertSame(__('common.php_binary_note'), $note, $payload.' 가 경로 모름 꼬리표를 싣지 않았다');
        }

        $this->webWithDetected('/usr/local/php84/bin/php');
        foreach ($this->notes() as $payload => $note) {
            $this->assertNull($note, $payload.' 가 경로를 아는데도 꼬리표를 실었다');
        }
    }

    /**
     * 재시도 명령이 없는 실패(판정 못 함)와 표식이 없는 캐시 요약에는 꼬리표를 싣지 않는다 — 그릴 명령이 없다.
     *
     * @scenario actor=with_permission
     *
     * @effects guidance_commands_use_server_php_path
     *
     * @return void 반환값 없음
     */
    public function test_no_command_means_no_php_note(): void
    {
        $this->webWithDetected('php');

        $failure = ExtensionUpdateReport::failureFields(new \RuntimeException('판정 못 함'), 'module', 'sirsoft-board');
        $this->assertNull($failure['retry_command']);
        $this->assertNull($failure['php_note']);

        BootstrapCacheMarker::clear(BootstrapCacheMarker::ROUTES);
        $this->assertSame(['unavailable' => [], 'php_note' => null], BootstrapCacheMarker::summary());
    }
}
