<?php

namespace Tests\Unit\Services;

use App\Models\LayoutExtension;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Models\TemplateLayoutExtensionVersion;
use App\Models\TemplateLayoutVersion;
use App\Services\LayoutExtensionService;
use App\Services\LayoutService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 버전 복원 — 번들 코드가 타는 서비스 경로(LayoutService::restoreVersion · LayoutExtensionService::restoreExtensionVersion).
 *
 * 7.2.2 에서 복원 쓰기가 저장소에서 서비스로 옮겨졌다. 저장소의 deprecated 호환 경로(7.3.0 제거)는
 * LayoutVersionRepositoryTest·LayoutExtensionVersionRepositoryTest 가 따로 지킨다 — 두 경로가 같은 결과(lock_version +1,
 * 내용 복원, 없는 버전 예외)를 내는지 각각 잠근다.
 */
class LayoutRestoreVersionServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 같은 스위트의 레이아웃/GDPR 미들웨어 의존 테스트와 migrate:fresh 정합성을 맞추기 위해 GDPR 플러그인 마이그레이션을 선언한다.
     *
     * @var array<string>
     */
    protected array $requiredExtensions = [
        'plugins/sirsoft-gdpr',
    ];

    /**
     * 레이아웃 복원은 lock_version 을 올리고 내용을 되돌린다.
     *
     * @effects restore_version_increments_lock_version_for_layout_and_extension
     *
     * @return void 반환값 없음
     */
    public function test_layout_restore_increments_lock_version_and_restores_content(): void
    {
        $template = Template::factory()->create();
        $layout = TemplateLayout::factory()->create(['template_id' => $template->id]);
        $layout->forceFill(['lock_version' => 4, 'content' => ['components' => [['type' => 'basic', 'name' => 'Span']]]])->save();
        $target = TemplateLayoutVersion::factory()->create(['layout_id' => $layout->id, 'version' => 1, 'content' => ['components' => []]]);

        app(LayoutService::class)->restoreVersion($template->id, $layout->name, $target->id);

        $layout->refresh();
        $this->assertSame(5, (int) $layout->lock_version);
        $this->assertEquals(['components' => []], $layout->content);
    }

    /**
     * 확장 조각 복원도 lock_version 을 올리고 내용을 되돌린다(레이아웃 본체와 동형).
     *
     * @effects restore_version_increments_lock_version_for_layout_and_extension, restore_extension_version_restores_content_and_creates_new_version
     *
     * @return void 반환값 없음
     */
    public function test_extension_restore_increments_lock_version_and_restores_content(): void
    {
        $template = Template::factory()->create();
        $extension = LayoutExtension::factory()->create(['template_id' => $template->id]);
        $oldContent = ['extension_point' => 'header', 'components' => [['type' => 'basic', 'name' => 'Span']]];
        $extension->forceFill(['lock_version' => 2, 'content' => ['extension_point' => 'footer']])->save();
        $target = TemplateLayoutExtensionVersion::factory()->create(['extension_id' => $extension->id, 'version' => 1, 'content' => $oldContent]);

        app(LayoutExtensionService::class)->restoreExtensionVersion($extension->id, $target->id);

        $extension->refresh();
        $this->assertSame(3, (int) $extension->lock_version);
        $this->assertEquals($oldContent, $extension->content);
    }

    /**
     * 없는 확장 버전 복원은 예외다.
     *
     * @effects restore_extension_version_restores_content_and_creates_new_version
     *
     * @return void 반환값 없음
     */
    public function test_extension_restore_of_missing_version_throws(): void
    {
        $template = Template::factory()->create();
        $extension = LayoutExtension::factory()->create(['template_id' => $template->id]);

        $this->expectException(ModelNotFoundException::class);

        app(LayoutExtensionService::class)->restoreExtensionVersion($extension->id, 99999);
    }
}
