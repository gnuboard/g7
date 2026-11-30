<?php

namespace Tests\Unit\Services;

use App\Models\Template;
use App\Models\TemplateLayout;
use App\Models\TemplateLayoutVersion;
use App\Services\LayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * LayoutService::forceDeleteLayoutByName 단위 테스트 — `playwright:seed-layout` 제거가 타는 실제 경로.
 *
 * 이름으로 재등록되는 픽스처 레이아웃은 soft delete 잔여 행이 남으면 재등록이 충돌하므로 영구 삭제한다.
 * 버전 이력은 버전 저장소가 먼저 지운다 — DB CASCADE 를 꺼도 고아 버전이 남지 않아야 한다.
 */
class LayoutServiceForceDeleteByNameTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 레이아웃 본 행과 버전 이력이 함께 영구 삭제된다 (FK 를 꺼도 고아 버전 0).
     *
     * @effects force_delete_by_name_removes_layout_and_versions
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function force_delete_by_name_removes_layout_and_its_versions(): void
    {
        $template = Template::factory()->create();
        $layout = TemplateLayout::factory()->create(['template_id' => $template->id, 'name' => 'e2e_sandbox']);
        foreach ([1, 2] as $v) {
            TemplateLayoutVersion::create(['layout_id' => $layout->id, 'version' => $v, 'content' => $layout->content, 'changes_summary' => []]);
        }

        Schema::disableForeignKeyConstraints();
        $deleted = app(LayoutService::class)->forceDeleteLayoutByName($template->id, 'e2e_sandbox');
        Schema::enableForeignKeyConstraints();

        $this->assertTrue($deleted);
        $this->assertFalse(TemplateLayout::withTrashed()->whereKey($layout->id)->exists(), 'soft delete 잔여 행이 남지 않는다');
        $this->assertSame(0, TemplateLayoutVersion::query()->where('layout_id', $layout->id)->count(), 'FK 를 꺼도 고아 버전이 없다 — 명시 삭제');
    }

    /**
     * 대상이 없으면 false, 다른 템플릿의 같은 이름 레이아웃은 건드리지 않는다.
     *
     * @effects force_delete_by_name_returns_false_when_absent, delete_by_name_does_not_touch_same_name_in_other_template
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function force_delete_by_name_is_scoped_to_the_template(): void
    {
        $target = Template::factory()->create();
        $other = Template::factory()->create();
        TemplateLayout::factory()->create(['template_id' => $other->id, 'name' => 'e2e_sandbox']);

        $this->assertFalse(app(LayoutService::class)->forceDeleteLayoutByName($target->id, 'e2e_sandbox'));
        $this->assertTrue(TemplateLayout::query()->where('template_id', $other->id)->where('name', 'e2e_sandbox')->exists());
    }
}
