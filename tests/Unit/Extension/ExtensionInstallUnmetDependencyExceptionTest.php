<?php

namespace Tests\Unit\Extension;

use App\Contracts\Extension\ModuleInterface;
use App\Contracts\Extension\PluginInterface;
use App\Extension\ModuleManager;
use App\Extension\PluginManager;
use App\Extension\TemplateManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionMethod;
use Tests\TestCase;

/**
 * 확장 설치의 의존성 미충족은 사용자 입력 오류(\RuntimeException)로 던져진다 — 2차 브라우저 실측 D28.
 *
 * 실측: 관리자 「수동 설치」로 의존 모듈이 없는 플러그인·템플릿 ZIP 을 올리자 문구는 맞지만 HTTP 500(서버 오류)으로 왔다.
 * 설치 서비스는 설치 원본 처리의 \RuntimeException 만 도메인 실패(422)로 승격하는데, 세 매니저의 의존성 검사가 맨 \Exception 을 던졌다.
 */
class ExtensionInstallUnmetDependencyExceptionTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * 플러그인 — 없는 모듈에 의존하면 \RuntimeException.
     *
     * @scenario extension_kind=plugin
     *
     * @effects unmet_dependency_install_returns_422
     *
     * @return void 반환값 없음
     */
    public function test_plugin_unmet_dependency_throws_runtime_exception(): void
    {
        $plugin = \Mockery::mock(PluginInterface::class);
        $plugin->shouldReceive('getDependencies')->andReturn(['modules' => ['campaign-missing-module' => '>=1.0.0']]);

        $this->assertRuntimeFailure(fn () => (new ReflectionMethod(PluginManager::class, 'checkDependencies'))->invoke(app(PluginManager::class), $plugin));
    }

    /**
     * 모듈 — 없는 모듈에 의존하면 \RuntimeException.
     *
     * @scenario extension_kind=module
     *
     * @effects unmet_dependency_install_returns_422
     *
     * @return void 반환값 없음
     */
    public function test_module_unmet_dependency_throws_runtime_exception(): void
    {
        $module = \Mockery::mock(ModuleInterface::class);
        $module->shouldReceive('getDependencies')->andReturn(['modules' => ['campaign-missing-module' => '>=1.0.0']]);

        $this->assertRuntimeFailure(fn () => (new ReflectionMethod(ModuleManager::class, 'checkDependencies'))->invoke(app(ModuleManager::class), $module));
    }

    /**
     * 템플릿 — 없는 모듈에 의존하면 \RuntimeException.
     *
     * @scenario extension_kind=template
     *
     * @effects unmet_dependency_install_returns_422
     *
     * @return void 반환값 없음
     */
    public function test_template_unmet_dependency_throws_runtime_exception(): void
    {
        $template = ['identifier' => 'campaign-template', 'g7_version' => null, 'dependencies' => ['modules' => ['campaign-missing-module' => '>=1.0.0']]];

        $this->assertRuntimeFailure(fn () => (new ReflectionMethod(TemplateManager::class, 'checkDependencies'))->invoke(app(TemplateManager::class), $template));
    }

    /**
     * 의존성 검사 실패가 \RuntimeException(서비스가 422 로 승격하는 형)이고 의존 대상 식별자를 담는지 본다.
     *
     * @param  callable  $call  검사 호출
     * @return void 반환값 없음
     */
    private function assertRuntimeFailure(callable $call): void
    {
        try {
            $call();
            $this->fail('의존성 미충족인데 예외가 없다');
        } catch (\Exception $e) {
            $this->assertInstanceOf(\RuntimeException::class, $e, '맨 \\Exception 은 서비스가 422 로 승격하지 못해 500 으로 나간다');
            $this->assertStringContainsString('campaign-missing-module', $e->getMessage());
        }
    }
}
