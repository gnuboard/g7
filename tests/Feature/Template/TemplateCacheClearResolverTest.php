<?php

namespace Tests\Feature\Template;

use App\Extension\HookManager;
use App\Extension\TemplateManager;
use App\Models\Template;
use App\Models\TemplateLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 템플릿 캐시 무효화가 레이아웃 해석 캐시까지 비우는지 (7.2.2)
 *
 * 종전에는 템플릿 캐시를 비워도 레이아웃 해석 캐시(상속·확장 병합 결과)가 남아 옛 병합 결과가 TTL 까지 나갈 수 있었고,
 * `core.layout_resolver.before/after_all_cache_clear` 는 발화처가 없었다. 이제 `clearTemplateCache()` 가 템플릿 행을 찾은 뒤
 * 해석 캐시 전체 무효화를 부른다.
 */
class TemplateCacheClearResolverTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 템플릿 캐시 무효화가 해석 캐시 전체 무효화 훅을 템플릿 id 로 한 번씩 낸다.
     *
     * @scenario case=template_cache_clear
     *
     * @effects template_cache_clear_also_clears_resolution_cache
     *
     * @return void 반환값 없음
     */
    public function test_clear_template_cache_clears_resolution_cache(): void
    {
        $template = Template::factory()->create(['identifier' => 'test-resolver-tpl', 'type' => 'user', 'status' => 'active']);
        TemplateLayout::factory()->create(['template_id' => $template->id, 'name' => 'home']);

        $events = [];
        $before = function (int $templateId) use (&$events) {
            $events[] = ['before', $templateId];
        };
        $after = function (int $templateId, int $count) use (&$events) {
            $events[] = ['after', $templateId, $count];
        };
        HookManager::addAction('core.layout_resolver.before_all_cache_clear', $before);
        HookManager::addAction('core.layout_resolver.after_all_cache_clear', $after);

        try {
            app(TemplateManager::class)->clearTemplateCache('test-resolver-tpl');
        } finally {
            HookManager::removeAction('core.layout_resolver.before_all_cache_clear', $before);
            HookManager::removeAction('core.layout_resolver.after_all_cache_clear', $after);
        }

        $this->assertSame([['before', $template->id], ['after', $template->id, 1]], $events);
    }

    /**
     * 템플릿 행이 없으면(제거 뒤) 해석 캐시 훅은 나지 않고 오류도 없다.
     *
     * @scenario case=template_missing
     *
     * @effects template_cache_clear_skips_resolution_without_record
     *
     * @return void 반환값 없음
     */
    public function test_missing_template_skips_resolution_cache(): void
    {
        $fired = 0;
        $before = function () use (&$fired) {
            $fired++;
        };
        HookManager::addAction('core.layout_resolver.before_all_cache_clear', $before);

        try {
            $count = app(TemplateManager::class)->clearTemplateCache('no-such-template');
        } finally {
            HookManager::removeAction('core.layout_resolver.before_all_cache_clear', $before);
        }

        $this->assertSame(0, $fired);
        $this->assertGreaterThan(0, $count);
    }
}
