<?php

namespace Tests\Unit\Support\TemplateCompat;

use App\Extension\Traits\CollectsFragmentSources;
use App\Extension\Traits\ValidatesLayoutFiles;
use App\Services\TemplateCompat\TemplateCompatibilityService;
use App\Services\TemplateCompat\TemplateCompatSubject;
use App\Support\TemplateCompat\TemplateSlotContract;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 배포하는 기본 템플릿은 호환성 점검에서 오류·경고가 0 이다 (공개 #166).
 *
 * 기준 구현이 깨끗하지 않으면 운영자는 자기 템플릿의 결과도 믿지 못한다. 모든 번들 확장을 켠 상태로 잰다 — 설치 여부와 무관하게
 * 저장소의 원본(`templates/_bundled`·`modules/_bundled`·`plugins/_bundled`)만 읽는다.
 */
class BundledTemplatesCleanTest extends TestCase
{
    /**
     * 번들 확장의 조각·레이아웃을 설치 경로와 같은 읽기로 모으는 도우미를 만듭니다.
     *
     * @return object `layouts(경로)`·`fragments(경로)` 를 가진 객체
     */
    private function reader(): object
    {
        config(['template.layout_markup.install_source' => 'json']);

        return new class
        {
            use CollectsFragmentSources;
            use ValidatesLayoutFiles;

            /**
             * 레이아웃 디렉토리를 조각까지 풀어 읽습니다.
             *
             * @param  string  $path  레이아웃 디렉토리
             * @param  string  $identifier  소유 식별자
             * @param  string  $type  소유 종류 (`template`|`module`)
             * @param  string|null  $target  이 종류 템플릿의 화면만 (`user`|`admin`, 없으면 전부)
             * @return array<int, array{layout_name: string, data: array<string, mixed>}> 레이아웃 목록
             */
            public function layouts(string $path, string $identifier, string $type, ?string $target = null): array
            {
                $this->onlyLayoutTargetType = $target;

                return is_dir($path) ? $this->validateLayoutFiles($path, $identifier, $type, true) : [];
            }

            /**
             * 조각 디렉토리를 읽습니다.
             *
             * @param  string  $path  조각 디렉토리
             * @return array<int, array{path: string, data: array<string, mixed>, key: string}> 조각 목록
             */
            public function fragments(string $path): array
            {
                return is_dir($path) ? $this->loadFragmentDefinitions($path, glob($path.'/*.json') ?: []) : [];
            }
        };
    }

    /**
     * 번들 확장 디렉토리를 돌려줍니다.
     *
     * @return array<string, array{kind: string, dir: string}> 식별자 → 종류와 경로
     */
    private static function extensions(): array
    {
        $extensions = [];
        foreach (['modules', 'plugins'] as $kind) {
            foreach (glob(base_path("{$kind}/_bundled/*"), GLOB_ONLYDIR) ?: [] as $dir) {
                $extensions[basename($dir)] = ['kind' => $kind, 'dir' => $dir];
            }
        }

        return $extensions;
    }

    /**
     * 번들 확장의 API 라우트를 운영과 같은 접두로 등록합니다 — 시험 환경에는 켜진 확장이 없다.
     *
     * @return void 반환값 없음
     */
    private function registerBundledApiRoutes(): void
    {
        foreach (self::extensions() as $identifier => $extension) {
            $file = $extension['dir'].'/src/routes/api.php';
            if (is_file($file)) {
                Route::prefix("api/{$extension['kind']}/{$identifier}")->group($file);
            }
        }
    }

    /**
     * 기준 구현 템플릿.
     *
     * @return array<string, array{0: string, 1: string}> 식별자, 종류
     */
    public static function templateProvider(): array
    {
        return ['사용자' => ['sirsoft-basic', 'user'], '관리자' => ['sirsoft-admin_basic', 'admin']];
    }

    /**
     * 번들 확장을 모두 켠 기준에서 기본 템플릿의 오류·경고가 0 이다.
     *
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $type  템플릿 종류
     *
     * @scenario case=bundled_clean
     *
     * @effects bundled_templates_have_no_errors_or_warnings
     *
     * @return void 반환값 없음
     */
    #[DataProvider('templateProvider')]
    public function test_bundled_template_has_no_errors_or_warnings(string $identifier, string $type): void
    {
        $this->registerBundledApiRoutes();
        $reader = $this->reader();
        $root = base_path("templates/_bundled/{$identifier}");
        $extensions = self::extensions();

        $fragments = [];
        foreach ($extensions as $owner => $extension) {
            foreach ($reader->fragments($extension['dir'].'/resources/extensions') as $definition) {
                $fragments[] = ['owner' => $owner, 'name' => $owner, 'key' => $definition['key'], 'data' => $definition['data']];
            }
        }
        $this->assertGreaterThan(50, count($fragments), '번들 조각을 읽지 못했다');

        $layouts = array_map(static fn (array $layout): array => [$layout, true], $reader->layouts($root.'/layouts', $identifier, 'template'));
        $this->assertGreaterThan(30, count($layouts), '번들 레이아웃을 읽지 못했다');
        foreach ($extensions as $owner => $extension) {
            foreach ($reader->layouts($extension['dir'].'/resources/layouts', $owner, 'module', $type) as $layout) {
                $layouts[] = [$layout, false];
            }
        }

        $result = app(TemplateCompatibilityService::class)->inspect(new TemplateCompatSubject(
            identifier: $identifier,
            type: $type,
            manifest: json_decode((string) file_get_contents($root.'/template.json'), true),
            root: $root,
            eachLayout: static function (callable $visit) use ($layouts): void {
                foreach ($layouts as [$layout, $owned]) {
                    $visit($layout['layout_name'], $layout['data'], $owned);
                }
            },
            fragments: $fragments,
            routes: json_decode((string) file_get_contents($root.'/routes.json'), true)['routes'] ?? [],
            activeExtensions: array_combine(array_keys($extensions), array_keys($extensions)),
        ));

        $problems = [];
        foreach ($result['items'] as $item) {
            // 확장 컴포넌트가 설치됐는지는 시험 환경의 설치 상태라 이 시험의 대상이 아니다
            if (in_array($item['level'], ['error', 'warning'], true) && ! str_contains($item['subject'], 'extension_component')) {
                $problems[] = "{$item['level']} {$item['code']} {$item['subject']} @ ".($item['location']['label'] ?? '-');
            }
        }

        $this->assertSame([], $problems);
        $this->assertSame(0, $result['summary']['review'], '기본 템플릿의 코어 하한이 확인 필요 항목보다 낮다');
    }

    /**
     * 번들 조각이 겨냥하는 템플릿 확장점은 모두 계약 목록에 있거나, 확장 화면이 스스로 여는 자리다.
     *
     * 새 조각이 새 확장점을 쓰기 시작했는데 목록(과 문서 표)에 없으면 템플릿 제작자가 그 자리를 알 길이 없다.
     *
     * @scenario case=bundled_clean
     *
     * @effects bundled_fragment_points_are_in_the_contract
     *
     * @return void 반환값 없음
     */
    public function test_bundled_fragment_points_are_in_the_contract(): void
    {
        $reader = $this->reader();
        $known = [...TemplateSlotContract::USER_POINTS, ...TemplateSlotContract::ADMIN_POINTS];
        $unknown = [];
        $count = 0;

        foreach (self::extensions() as $owner => $extension) {
            foreach ($reader->fragments($extension['dir'].'/resources/extensions') as $definition) {
                $point = $definition['data']['extension_point'] ?? null;
                if (! is_string($point)) {
                    continue;
                }
                $count++;
                if (! isset($known[$point]) && ! $this->openedByExtension($point)) {
                    $unknown[] = "{$owner}:{$definition['key']} → {$point}";
                }
            }
        }

        $this->assertGreaterThan(20, $count);
        $this->assertSame([], $unknown, 'TemplateSlotContract 와 문서 표에 확장점을 더한다');
    }

    /**
     * 번들 확장의 자기 화면이 그 확장점을 여는지 봅니다.
     *
     * @param  string  $point  확장점 이름
     * @return bool 열면 true
     */
    private function openedByExtension(string $point): bool
    {
        foreach (self::extensions() as $extension) {
            $layouts = $extension['dir'].'/resources/layouts';
            if (! is_dir($layouts)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($layouts, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getFilename(), '.json') && str_contains((string) file_get_contents($file->getPathname()), '"'.$point.'"')) {
                    return true;
                }
            }
        }

        return false;
    }
}
