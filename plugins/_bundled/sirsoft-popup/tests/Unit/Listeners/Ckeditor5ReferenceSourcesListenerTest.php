<?php

namespace Plugins\Sirsoft\Popup\Tests\Unit\Listeners;

use App\Extension\HookManager;
use Illuminate\Support\Facades\Schema;
use Plugins\Sirsoft\Popup\Tests\PluginTestCase;

/**
 * 팝업 본문의 편집기 이미지 참조 등록 테스트 (매니페스트 listeners.yaml)
 *
 * 이 등록이 빠지면 팝업에만 쓰인 이미지가 「미참조」로 판정돼 자동 정리 대상이 된다.
 */
class Ckeditor5ReferenceSourcesListenerTest extends PluginTestCase
{
    /**
     * 훅 결과에 팝업 본문 열이 더해지고 앞선 등록은 남는다. 등록한 열은 실제로 있다.
     *
     * @scenario surface=editor_image_source_registered
     *
     * @effects editor_image_reference_registered
     *
     * @return void 반환값 없음
     */
    public function test_popup_body_is_registered_as_reference_source(): void
    {
        $existing = ['table' => 'notification_templates', 'columns' => ['body']];

        $sources = HookManager::applyFilters('sirsoft-ckeditor5.image.filter_reference_sources', [$existing]);

        $this->assertContains($existing, $sources);
        $this->assertContains(['table' => 'popups', 'columns' => ['body_html']], $sources);
        $this->assertTrue(Schema::hasColumn('popups', 'body_html'));
    }
}
