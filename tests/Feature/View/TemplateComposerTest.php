<?php

namespace Tests\Feature\View;

use App\Exceptions\TemplateNotFoundException;
use App\Extension\HookManager;
use App\Http\View\Composers\TemplateComposer;
use App\Http\View\Composers\UserTemplateComposer;
use App\Models\Template;
use App\Services\TemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Tests\TestCase;

class TemplateComposerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 같은 스위트의 GDPR 미들웨어 의존 테스트와 migrate:fresh 정합성을 맞추기 위해
     * GDPR 플러그인 마이그레이션을 일관 선언한다.
     *
     * @var array<string>
     */
    protected array $requiredExtensions = [
        'plugins/sirsoft-gdpr',
    ];

    /**
     * TemplateComposer가 활성화된 템플릿 ID를 뷰에 전달하는지 테스트
     *
     * @scenario case=composer_template
     *
     * @effects template_composer_provides_active_admin_template
     *
     * @return void 반환값 없음
     */
    public function test_template_composer_provides_active_admin_template(): void
    {
        // Arrange: 활성화된 admin 템플릿 생성
        $activeTemplate = Template::factory()->create([
            'identifier' => 'sirsoft-admin_basic',
            'type' => 'admin',
            'status' => 'active',
        ]);

        // 비활성화된 템플릿도 생성 (이건 반환되지 않아야 함)
        Template::factory()->create([
            'identifier' => 'another-admin',
            'type' => 'admin',
            'status' => 'inactive',
        ]);

        // Act: View Composer 실행
        // TemplateComposer 는 activeAdminTemplate 외에도 frontendSettings 를 전달함
        $view = $this->mock(View::class);
        $view->shouldReceive('with')
            ->once()
            ->with('activeAdminTemplate', 'sirsoft-admin_basic');
        // 나머지 with() 호출은 임의 인자 허용 (frontendSettings, pluginSettings, moduleSettings 등 다수)
        $view->shouldReceive('with')->withAnyArgs();

        $composer = app(TemplateComposer::class);
        $composer->compose($view);

        // Assert: View에 올바른 템플릿 ID가 전달되었는지 확인 (이미 mock으로 검증됨)
        $this->assertTrue(true);
    }

    /**
     * 활성화된 템플릿이 없을 때 null을 반환하는지 테스트
     *
     * @scenario case=composer_template
     *
     * @effects template_composer_provides_active_admin_template
     *
     * @return void 반환값 없음
     */
    public function test_template_composer_provides_default_when_no_active_template(): void
    {
        // Arrange: 활성화된 템플릿 없음
        Template::factory()->create([
            'identifier' => 'inactive-template',
            'type' => 'admin',
            'status' => 'inactive',
        ]);

        // Act: View Composer 실행
        $view = $this->mock(View::class);
        $view->shouldReceive('with')
            ->once()
            ->with('activeAdminTemplate', null); // 활성화된 템플릿이 없으면 null
        // 나머지 with() 호출은 임의 인자 허용 (frontendSettings, pluginSettings, moduleSettings 등 다수)
        $view->shouldReceive('with')->withAnyArgs();

        $composer = app(TemplateComposer::class);
        $composer->compose($view);

        // Assert: View에 null이 전달되었는지 확인 (이미 mock으로 검증됨)
        $this->assertTrue(true);
    }

    /**
     * TemplateService의 getActiveTemplateIdentifier 메서드가 정상 작동하는지 테스트
     *
     * @scenario case=composer_template
     *
     * @effects template_service_resolves_active_template_identifier
     *
     * @return void 반환값 없음
     */
    public function test_template_service_returns_active_template_identifier(): void
    {
        // Arrange: 활성화된 admin 템플릿 생성
        $activeTemplate = Template::factory()->create([
            'identifier' => 'test-admin-template',
            'type' => 'admin',
            'status' => 'active',
        ]);

        // Act
        $templateService = app(TemplateService::class);
        $identifier = $templateService->getActiveTemplateIdentifier('admin');

        // Assert
        $this->assertEquals('test-admin-template', $identifier);
    }

    /**
     * TemplateService가 활성화된 템플릿이 없을 때 예외를 던지는지 테스트
     *
     * @scenario case=composer_template
     *
     * @effects template_service_resolves_active_template_identifier
     *
     * @return void 반환값 없음
     */
    public function test_template_service_returns_null_when_no_active_template(): void
    {
        // Arrange: 활성화된 템플릿 없음
        Template::factory()->create([
            'identifier' => 'inactive-template',
            'type' => 'admin',
            'status' => 'inactive',
        ]);

        // Act & Assert: 예외가 던져져야 함
        $this->expectException(TemplateNotFoundException::class);

        $templateService = app(TemplateService::class);
        $templateService->getActiveTemplateIdentifier('admin');
    }

    /**
     * 관리자·사람 셸 컴포저가 core.shell.filter_head_tags 를 발화하고 문맥 shell(admin|user)·path·locale·templateIdentifier 를
     * 넘기며, 필터가 돌려준 태그를 허용 규칙으로 걸러 shellHeadTags 로 뷰에 넘긴다(공개 #173).
     *
     * @scenario case=composer_context
     *
     * @effects shell_head_tags_hook_receives_shell_context
     *
     * @return void 반환값 없음
     */
    public function test_shell_composers_fire_head_tags_hook_with_shell_context(): void
    {
        Template::factory()->create(['identifier' => 'sirsoft-admin_basic', 'type' => 'admin', 'status' => 'active']);
        Template::factory()->create(['identifier' => 'sirsoft-basic', 'type' => 'user', 'status' => 'active']);
        $this->app->instance('request', Request::create('/board/free//'));

        $contexts = [];
        HookManager::clearFilter('core.shell.filter_head_tags');
        HookManager::addFilter('core.shell.filter_head_tags', function (array $tags, array $ctx) use (&$contexts) {
            $contexts[] = $ctx;
            $tags[] = ['tag' => 'meta', 'attrs' => ['name' => 'x-shell', 'content' => $ctx['shell']]];
            $tags[] = ['tag' => 'script', 'attrs' => ['src' => '/x.js']];

            return $tags;
        });

        try {
            $captured = [];
            foreach ([TemplateComposer::class, UserTemplateComposer::class] as $class) {
                $view = $this->mock(View::class);
                $view->shouldReceive('with')->withAnyArgs()->andReturnUsing(function ($key, $value = null) use (&$captured, $class, $view) {
                    if ($key === 'shellHeadTags') {
                        $captured[$class] = $value;
                    }

                    return $view;
                });
                app($class)->compose($view);
            }
        } finally {
            HookManager::clearFilter('core.shell.filter_head_tags');
        }

        $this->assertSame(['admin', 'user'], array_column($contexts, 'shell'));
        $this->assertSame('/board/free', $contexts[0]['path']);
        $this->assertSame(app()->getLocale(), $contexts[1]['locale']);
        $this->assertSame('sirsoft-admin_basic', $contexts[0]['templateIdentifier']);
        $this->assertSame('sirsoft-basic', $contexts[1]['templateIdentifier']);
        $this->assertSame([['tag' => 'meta', 'attrs' => ['name' => 'x-shell', 'content' => 'admin']]], $captured[TemplateComposer::class]);
        $this->assertSame([['tag' => 'meta', 'attrs' => ['name' => 'x-shell', 'content' => 'user']]], $captured[UserTemplateComposer::class]);
    }

    /**
     * 필터가 예외를 던지거나 배열이 아닌 값을 돌려주면 shellHeadTags 는 빈 목록이다(셸은 깨지지 않는다).
     *
     * @scenario case=composer_isolation
     *
     * @effects shell_head_tags_filter_failure_isolated
     *
     * @return void 반환값 없음
     */
    public function test_shell_head_tags_filter_failure_is_isolated(): void
    {
        Template::factory()->create(['identifier' => 'sirsoft-basic', 'type' => 'user', 'status' => 'active']);

        foreach ([fn () => throw new \RuntimeException('boom'), fn () => 'not-an-array'] as $filter) {
            HookManager::clearFilter('core.shell.filter_head_tags');
            HookManager::addFilter('core.shell.filter_head_tags', $filter);

            $captured = 'unset';
            $view = $this->mock(View::class);
            $view->shouldReceive('with')->withAnyArgs()->andReturnUsing(function ($key, $value = null) use (&$captured, &$view) {
                if ($key === 'shellHeadTags') {
                    $captured = $value;
                }

                return $view;
            });

            try {
                app(UserTemplateComposer::class)->compose($view);
            } finally {
                HookManager::clearFilter('core.shell.filter_head_tags');
            }

            $this->assertSame([], $captured);
        }
    }
}
