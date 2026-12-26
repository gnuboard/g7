<?php

namespace Tests\Feature\Support;

use App\Contracts\Extension\ModuleManagerInterface;
use App\Contracts\Extension\PluginManagerInterface;
use App\Contracts\Extension\TemplateManagerInterface;
use App\Exceptions\InsufficientDiskSpaceException;
use App\Services\ModuleService;
use App\Services\PluginService;
use App\Services\TemplateService;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

/**
 * 웹 확장 업데이트가 해제 도중 공간 부족으로 멈추면 실패 문장이 공간 부족 문장(필요·여유·정리 명령)이다 (계획 §I F26 · P6 「같은 문구」).
 *
 * 사전 검사를 지나 해제 쓰기에서 ENOSPC 가 나면 매니저는 원문 쓰기 경고를 `previous` 로 단 `InsufficientDiskSpaceException` 을 올린다.
 * 서비스가 이중 래핑을 피하려 `getPrevious()` 로 벗기면 「stream_copy_to_stream(): … No space left on device」 원문이 화면에 나갔다
 * (7.2.3 계획 대조 3회차가 찾은 결함).
 *
 * 커버 축: 확장 종류 module·plugin·template / 실패 원인 해제 중 공간 부족
 */
class ExtensionUpdateDiskSpaceMessageTest extends TestCase
{
    /** @var string 원문 쓰기 경고 */
    private const RAW_WARNING = 'stream_copy_to_stream(): Write of 8192 bytes failed with errno=28 No space left on device';

    /**
     * 해제 중 공간 부족 예외를 만든다 — 원문 경고를 previous 로 단다(`DiskSpaceGuard::wrapIfSpaceError` 와 같은 모양).
     *
     * @return InsufficientDiskSpaceException 공간 부족 예외
     */
    private function spaceFailure(): InsufficientDiskSpaceException
    {
        return new InsufficientDiskSpaceException(null, 1024, storage_path('app/temp'), null, new \RuntimeException(self::RAW_WARNING, 28));
    }

    /**
     * 실패 문장(검증 오류 첫 메시지)을 꺼낸다.
     *
     * @param  \Closure  $call  업데이트 호출
     * @return string 실패 문장
     */
    private function failureMessage(\Closure $call): string
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }

        $this->fail('업데이트가 실패해야 한다');
    }

    /**
     * 세 확장 종류 모두 공간 부족 문장을 싣고 원문 쓰기 경고를 싣지 않는다.
     *
     * @scenario case=disk_space_guard
     *
     * @effects disk_space_shortage_reported_as_space_not_extract_error
     *
     * @return void 반환값 없음
     */
    public function test_web_extension_update_shows_space_sentence_not_raw_write_warning(): void
    {
        $expected = $this->spaceFailure()->getMessage();

        $modules = Mockery::mock(ModuleManagerInterface::class);
        $modules->shouldReceive('loadModules');
        $modules->shouldReceive('updateModule')->andThrow($this->spaceFailure());
        $this->app->instance(ModuleManagerInterface::class, $modules);

        $plugins = Mockery::mock(PluginManagerInterface::class);
        $plugins->shouldReceive('loadPlugins');
        $plugins->shouldReceive('updatePlugin')->andThrow($this->spaceFailure());
        $this->app->instance(PluginManagerInterface::class, $plugins);

        $templates = Mockery::mock(TemplateManagerInterface::class);
        $templates->shouldReceive('ensureLoaded', 'loadTemplates');
        $templates->shouldReceive('updateTemplate')->andThrow($this->spaceFailure());
        $this->app->instance(TemplateManagerInterface::class, $templates);

        $messages = [
            'module' => $this->failureMessage(fn () => app(ModuleService::class)->updateModule('sirsoft-sample')),
            'plugin' => $this->failureMessage(fn () => app(PluginService::class)->updatePlugin('sirsoft-sample')),
            'template' => $this->failureMessage(fn () => app(TemplateService::class)->performVersionUpdate('sirsoft-sample')),
        ];

        foreach ($messages as $type => $message) {
            $this->assertStringContainsString($expected, $message, $type);
            $this->assertStringNotContainsString('stream_copy_to_stream', $message, $type);
        }
    }
}
