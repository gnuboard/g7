<?php

namespace Tests\Unit\Http\Middleware;

use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Http\Middleware\SyncBoostWithDebugMode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mockery;
use Tests\TestCase;

/**
 * 디버그 모드에 따른 browser-logger 스크립트 유지·제거 단위 테스트.
 */
class SyncBoostWithDebugModeTest extends TestCase
{
    /**
     * Mockery 기대를 검증하고 닫은 뒤 부모 정리를 실행한다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * 저장된 디버그 모드로 미들웨어를 실행해 응답 본문을 돌려준다.
     *
     * @param  bool  $storedDebug  저장된 `debug.mode`
     * @return string 처리 후 응답 본문
     */
    private function handleWith(bool $storedDebug): string
    {
        $repo = Mockery::mock(ConfigRepositoryInterface::class);
        $repo->shouldReceive('get')->with('debug.mode', false)->andReturn($storedDebug);
        $html = '<html><body><script id="browser-logger-active">x</script>본문</body></html>';
        $response = (new SyncBoostWithDebugMode($repo))->handle(
            Request::create('/'),
            fn () => new Response($html, 200, ['content-type' => 'text/html'])
        );

        return (string) $response->getContent();
    }

    /**
     * 스위치가 꺼져 있으면 저장된 디버그 모드가 꺼짐일 때 스크립트를 제거한다 (현행 동작).
     *
     * @return void 반환값 없음
     *
     * @scenario switch=off, key_state=unlocked, surface=get_effective_value
     *
     * @effects runtime_overlay_noop_when_switch_off
     */
    public function test_removes_script_when_stored_debug_off(): void
    {
        config()->set('env-priority.enabled', false);

        $this->assertStringNotContainsString('browser-logger-active', $this->handleWith(false));
    }

    /**
     * `.env` 우선 모드에서 디버그 모드가 `.env` 로 켜졌으면 저장값이 꺼짐이어도 스크립트를 유지한다.
     *
     * @return void 반환값 없음
     *
     * @scenario switch=on, key_state=locked_plain, surface=get_effective_value
     *
     * @effects runtime_overlay_uses_effective_value_for_locked_keys
     */
    public function test_keeps_script_when_env_locked_debug_on(): void
    {
        config()->set('env-priority.enabled', true);
        config()->set('env-priority.explicit', ['APP_DEBUG' => true]);
        config()->set('app.debug', true);

        $this->assertStringContainsString('browser-logger-active', $this->handleWith(false));
    }

    /**
     * 반대 방향 — 저장값은 켜짐이어도 `.env` 로 꺼졌으면 스크립트를 제거한다.
     *
     * @return void 반환값 없음
     *
     * @scenario switch=on, key_state=locked_falsy, surface=inject
     *
     * @effects runtime_overlay_uses_effective_value_for_locked_keys
     */
    public function test_removes_script_when_env_locked_debug_off(): void
    {
        config()->set('env-priority.enabled', true);
        config()->set('env-priority.explicit', ['APP_DEBUG' => true]);
        config()->set('app.debug', false);

        $this->assertStringNotContainsString('browser-logger-active', $this->handleWith(true));
    }
}
