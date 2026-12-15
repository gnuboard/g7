<?php

namespace Tests\Feature\Extension;

use App\Extension\Layout\FragmentReadCache;
use App\Extension\Layout\LayoutCompileScope;
use App\Extension\Traits\ValidatesLayoutFiles;
use App\Support\LayoutMarkup\LayoutPartialOrigin;
use Tests\TestCase;

/**
 * 레이아웃 검증 결과의 보유량 (7.2.3 ②).
 *
 * 수정 전 실측(PHP 8.3.26, 번들 관리자 템플릿 `.g7.html` 229개, 검증 1회): 결과를 쥔 채 +47MB, 결과를 놓아도 +16MB 가
 * 남았다. 원인은 둘이다 — 조각 출처 표식을 걷어낸 판(`data`)을 만들면서 트리 전체를 한 벌 더 복사했고(`original` 과 두 벌),
 * 조각 컴파일 결과를 정적 캐시에 상한 없이 쥐었다. 수정 후 +23.5MB / +3.3MB.
 *
 * 등록 결과(레이아웃 수·`data`·`original`)는 수정 전과 같아야 한다 — 걷어낸 판은 표식을 모두 지운 판과 값이 같다.
 */
class LayoutValidationRetentionTest extends TestCase
{
    /** 결과를 쥔 동안 늘어나도 되는 메모리 (바이트) — 수정 전 47MB, 수정 후 23.5MB 실측 */
    private const RETAINED_LIMIT = 32 * 1024 * 1024;

    /** 결과를 놓은 뒤 남아도 되는 메모리 (바이트) — 수정 전 16MB(조각 캐시), 수정 후 3.3MB 실측 */
    private const RELEASED_LIMIT = 8 * 1024 * 1024;

    /**
     * 정적 상태를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (class_exists(LayoutCompileScope::class)) {
            LayoutCompileScope::resetForTesting();
        }
        FragmentReadCache::flush();
    }

    /**
     * 정적 상태를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        if (class_exists(LayoutCompileScope::class)) {
            LayoutCompileScope::resetForTesting();
        }
        FragmentReadCache::flush();

        parent::tearDown();
    }

    /**
     * 번들 관리자 템플릿 검증 1회의 보유량이 목표 이하이고, 결과를 놓으면 컴파일 산출도 함께 놓인다.
     *
     * @scenario case=validation_retention_within_target
     *
     * @effects layout_validation_holds_one_copy, compile_results_released_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_bundled_admin_template_validation_retention_stays_within_target(): void
    {
        $harness = $this->harness();
        $path = $this->bundledAdminLayouts();

        // 클래스·설정·번역 적재 몫을 빼려고 **다른** 번들 템플릿으로 한 번 먼저 돌린다 — 같은 디렉터리로 미리 돌리면 수정 전
        // 정적 조각 캐시가 그때 차서 잰 구간에 캐시 몫이 안 잡힌다(그 캐시를 놓지 않는 것이 잡으려는 결함이다).
        $harness->run(base_path('templates/_bundled/sirsoft-basic/layouts'));
        gc_collect_cycles();

        $base = memory_get_usage();
        $result = $harness->run($path);
        gc_collect_cycles();
        $retained = memory_get_usage() - $base;

        $this->assertNotEmpty($result);
        $this->assertLessThanOrEqual(self::RETAINED_LIMIT, $retained, sprintf('검증 결과를 쥔 동안 %.1fMB 늘었다 (목표 %dMB 이하)', $retained / 1048576, self::RETAINED_LIMIT / 1048576));

        unset($result);
        gc_collect_cycles();
        $released = memory_get_usage() - $base;

        $this->assertLessThanOrEqual(self::RELEASED_LIMIT, $released, sprintf('결과를 놓았는데 %.1fMB 가 남았다 — 컴파일 산출을 놓지 않는다 (목표 %dMB 이하)', $released / 1048576, self::RELEASED_LIMIT / 1048576));
    }

    /**
     * 검증이 끝나면 작업 범위 기억과 조각 읽기 캐시가 비워진다.
     *
     * @scenario case=compile_memo_released_after_validation
     *
     * @effects compile_results_released_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_compile_memo_is_released_after_validation(): void
    {
        $this->harness()->run($this->bundledAdminLayouts());

        $this->assertSame(0, LayoutCompileScope::rememberedCount(), '검증이 끝났는데 컴파일 산출을 쥐고 있다');
        $this->assertFalse(LayoutCompileScope::active(), '검증이 범위를 닫지 않았다');
        $this->assertSame(0, FragmentReadCache::compiledCount(), '작업이 끝났는데 조각 읽기 캐시를 쥐고 있다');
    }

    /**
     * 등록 결과는 수정 전과 같다 — `data` 는 `original` 에서 표식을 모두 지운 값, 작업 범위 안팎에서 결과가 같다.
     *
     * @scenario case=registration_result_unchanged
     *
     * @effects layout_validation_holds_one_copy
     *
     * @return void 반환값 없음
     */
    public function test_registration_result_is_unchanged(): void
    {
        $harness = $this->harness();
        $path = $this->bundledAdminLayouts();

        $standalone = $harness->run($path);
        $scoped = LayoutCompileScope::run(fn (): array => [$harness->run($path), $harness->run($path)]);

        $this->assertSame($harness->count($path), count($standalone), '등록 레이아웃 수가 소스 수와 다르다');

        foreach ($standalone as $i => $layout) {
            $this->assertSame(self::fullCopyStrip($layout['original']), $layout['data'], "{$layout['layout_name']}: data 가 표식을 모두 지운 original 과 다르다");
            $this->assertFalse(LayoutPartialOrigin::has($layout['data']), "{$layout['layout_name']}: data 에 표식이 남았다");
        }

        $this->assertEquals($standalone, $scoped[0], '작업 범위 안의 검증 결과가 단독 검증과 다르다');
        $this->assertEquals($standalone, $scoped[1], '같은 범위의 두 번째 검증(기억 재사용) 결과가 다르다');
    }

    /**
     * 표식을 지울 때 표식이 없는 서브트리는 복사하지 않는다 — 큰 무표식 트리를 걷어도 메모리가 거의 늘지 않는다.
     *
     * @scenario case=strip_shares_unmarked_subtrees
     *
     * @effects layout_validation_holds_one_copy
     *
     * @return void 반환값 없음
     */
    public function test_strip_shares_unmarked_subtrees(): void
    {
        $tree = ['components' => []];
        for ($i = 0; $i < 3000; $i++) {
            $tree['components'][] = ['name' => 'Div', 'props' => ['className' => "c{$i}", 'data' => ['x' => [$i, $i + 1]]], 'children' => [['name' => 'Span', 'text' => "t{$i}"]]];
        }
        $tree['components'][1500]['children'][0][LayoutPartialOrigin::KEY] = 'partials/demo';

        gc_collect_cycles();
        $base = memory_get_usage();
        $stripped = LayoutPartialOrigin::strip($tree);
        $grown = memory_get_usage() - $base;

        $this->assertSame(self::fullCopyStrip($tree), $stripped, '걷어낸 값이 종전 결과와 다르다');
        $this->assertLessThan(256 * 1024, $grown, sprintf('표식 하나를 걷는 데 %.1fKB 를 새로 썼다 — 무표식 서브트리를 복사한다', $grown / 1024));
    }

    /**
     * 조각 읽기 캐시는 상한(형제 기억과 같은 규율)을 넘겨 쌓지 않는다.
     *
     * @scenario case=fragment_read_cache_capped
     *
     * @effects compile_results_released_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_fragment_read_cache_is_capped(): void
    {
        for ($i = 0; $i < 100; $i++) {
            FragmentReadCache::rememberCompiled("k{$i}", ['i' => $i]);
        }

        $this->assertSame(FragmentReadCache::MAX_COMPILED, FragmentReadCache::compiledCount());
        $this->assertNull(FragmentReadCache::compiled('k0'), '가장 오래된 항목부터 놓아야 한다');
        $this->assertSame(['i' => 99], FragmentReadCache::compiled('k99'));
    }

    /**
     * 종전 구현 그대로 표식을 지운 값 (비교 기준).
     *
     * @param  mixed  $value  값
     * @return mixed 표식이 없는 값
     */
    private static function fullCopyStrip(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        unset($value[LayoutPartialOrigin::KEY]);

        foreach ($value as $key => $child) {
            if (is_array($child)) {
                $value[$key] = self::fullCopyStrip($child);
            }
        }

        return $value;
    }

    /**
     * 번들 관리자 템플릿 레이아웃 디렉터리.
     *
     * @return string 경로
     */
    private function bundledAdminLayouts(): string
    {
        return base_path('templates/_bundled/sirsoft-admin_basic/layouts');
    }

    /**
     * 검증 트레이트를 직접 부르는 하니스.
     *
     * @return object 하니스
     */
    private function harness(): object
    {
        return new class
        {
            use ValidatesLayoutFiles;

            /**
             * 레이아웃 디렉터리를 설치 경로와 같은 검증으로 읽습니다.
             *
             * @param  string  $path  레이아웃 디렉터리
             * @return array<int, array<string, mixed>> 검증 결과
             */
            public function run(string $path): array
            {
                return $this->validateLayoutFiles($path, 'sirsoft-admin_basic', 'template', true);
            }

            /**
             * 조각을 뺀 설치 대상 레이아웃 수를 셉니다.
             *
             * @param  string  $path  레이아웃 디렉터리
             * @return int 조각을 뺀 레이아웃 수
             */
            public function count(string $path): int
            {
                return $this->countInstallableLayouts($path, true);
            }
        };
    }
}
