<?php

namespace Tests\Unit\Support\LayoutMarkup;

use App\Support\LayoutMarkup\ComponentManifest;
use App\Support\LayoutMarkup\MarkupCompileContextResolver;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 확장 하나의 병합 거부가 나머지 확장의 컴포넌트까지 없애지 않는다.
 *
 * 기본 템플릿을 복사한 템플릿이 설정 화면 부품의 주인 이름을 바꾸지 않으면 원본과 겹쳐 병합이 거부된다(공개 #166). 종전에는 그때
 * 템플릿 컴포넌트만으로 물러서, 멀쩡한 확장 컴포넌트가 모두 「없는 것」으로 보였다.
 */
class MarkupCompileContextRegistryTest extends TestCase
{
    /**
     * 확장 매니페스트를 만듭니다.
     *
     * @param  string  $owner  확장 식별자
     * @param  string  $component  컴포넌트 이름
     * @return ComponentManifest 매니페스트
     */
    private function extension(string $owner, string $component): ComponentManifest
    {
        return ComponentManifest::fromArray([
            'identifier' => $owner, 'version' => '1.0.0',
            'components' => ['basic' => [], 'composite' => [['name' => $component, 'type' => 'composite', 'description' => $component, 'path' => "src/{$component}.tsx", 'props' => []]], 'layout' => []],
        ]);
    }

    /**
     * 겹치는 확장 하나만 빠지고 앞뒤 확장은 남는다. 겹치는 것이 없으면 전부 남는다.
     *
     * @scenario case=registry_defect
     *
     * @effects registry_keeps_extensions_that_can_be_merged
     *
     * @return void 반환값 없음
     */
    public function test_only_the_rejected_extension_is_left_out(): void
    {
        $path = storage_path('framework/testing/registry-'.uniqid().'/components.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, (string) json_encode([
            'templateId' => 'test-registry', 'version' => '1.0.0',
            'components' => ['basic' => [['name' => 'Div', 'type' => 'basic', 'description' => 'Div', 'path' => 'src/Div.tsx', 'props' => []]], 'composite' => [], 'layout' => []],
        ]));

        try {
            $resolver = new MarkupCompileContextResolver;
            $extensions = [$this->extension('vendor-a', 'One'), $this->extension('vendor-a', 'One'), $this->extension('vendor-b', 'Two')];

            $registry = $resolver->registryForManifest($path, $extensions);
            $this->assertNotNull($registry->findByName('Div'));
            $this->assertNotNull($registry->findByName('vendor-a.One'));
            $this->assertNotNull($registry->findByName('vendor-b.Two'), '겹친 확장 뒤의 확장까지 사라졌다');

            $this->assertNotNull($resolver->registryForManifest($path, [$extensions[0], $extensions[2]])->findByName('vendor-b.Two'));
        } finally {
            File::deleteDirectory(dirname($path));
        }
    }
}
