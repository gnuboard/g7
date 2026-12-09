<?php

namespace Tests\Unit\Support;

use App\Execution\SubprocessCommandRunner;
use App\Support\AtomicBootstrapCache;
use App\Support\FreshAppBootBudget;
use App\Support\MemoryLimit;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 일회용 앱 부팅 메모리 예산
 *
 * 판정 3갈래 — 이 프로세스(여유 충분) / 별도 프로세스(여유 부족 + subprocess 가능) / 포기(둘 다 불가) — 와 512MB 상수를 잠근다.
 */
class FreshAppBootBudgetTest extends TestCase
{
    private string|false $originalLimit;

    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록)를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->originalLimit = ini_get('memory_limit');
        FreshAppBootBudget::reset();
    }

    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록·임시 파일)를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        if ($this->originalLimit !== false) {
            ini_set('memory_limit', $this->originalLimit);
        }
        FreshAppBootBudget::reset();

        parent::tearDown();
    }

    /**
     * 상향 목표는 인스톨러와 같은 512MB 로 고정이다.
     *
     * @scenario case=budget_raise_target_locked_512m
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function raise_target_is_locked_to_512m_like_the_installer(): void
    {
        $this->assertSame('512M', FreshAppBootBudget::RAISE_TARGET);
        $this->assertSame(512 * 1024 * 1024, MemoryLimit::bytes(FreshAppBootBudget::RAISE_TARGET));
    }

    /**
     * 예상 비용은 실측 곡선(1회 20MB, 이후 12MB)을 따른다.
     *
     * @scenario case=budget_boot_cost_curve
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function boot_cost_follows_the_measured_curve(): void
    {
        $this->assertSame(20 * 1024 * 1024, FreshAppBootBudget::nextBootCost(), '1회차 실측 +20MB');
        FreshAppBootBudget::recordInProcessBoot();
        $this->assertSame(12 * 1024 * 1024, FreshAppBootBudget::nextBootCost(), '2회차 이후 실측 +12MB');
    }

    /**
     * 상향 뒤 여유가 있으면 이 프로세스에서 굽는다.
     *
     * @scenario case=budget_headroom_bakes_in_process
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function enough_headroom_bakes_in_process_after_raising(): void
    {
        ini_set('memory_limit', (string) (memory_get_usage(true) + 16 * 1024 * 1024));

        $decision = FreshAppBootBudget::decide();

        // 512MB 로 올린 뒤에는 여유가 충분하다
        $this->assertSame(MemoryLimit::RAISE_RAISED, $decision['raise']);
        $this->assertSame(FreshAppBootBudget::IN_PROCESS, $decision['decision']);
        $this->assertSame(512 * 1024 * 1024, MemoryLimit::current());
    }

    /**
     * 굽기 뒤에도 한도의 4분의 1을 남겨 다음 작업이 쓸 자리를 지킨다.
     *
     * @scenario case=budget_reserve_quarter_of_limit
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function reserve_keeps_a_quarter_of_the_limit_for_the_next_operation(): void
    {
        ini_set('memory_limit', '512M');
        $this->assertSame(128 * 1024 * 1024, FreshAppBootBudget::reserveBytes(), '512MB 에서는 128MB 를 남긴다 — 다음 작업(템플릿 설치 +20~60MB)의 자리.');

        // 작은 한도는 기준값으로 넘긴다 — 긴 묶음 실행에서는 사용량이 이미 128MB 를 넘어 실제 한도를 그만큼 내릴 수 없다
        $this->assertSame(32 * 1024 * 1024, FreshAppBootBudget::reserveBytes(128 * 1024 * 1024));
        $this->assertSame(32 * 1024 * 1024, FreshAppBootBudget::reserveBytes(64 * 1024 * 1024), '한도의 4분의 1이 32MB 보다 작으면 32MB 를 남긴다.');

        // 굽기가 한도 근처까지 이어지지 않는다 — 남은 100MB 는 1회 비용(12MB) + 여유(128MB)에 못 미친다
        ini_set('memory_limit', (string) (memory_get_usage(true) + 600 * 1024 * 1024));
        FreshAppBootBudget::recordInProcessBoot();
        FreshAppBootBudget::overrideHeadroomForTesting(static fn (): int => 100 * 1024 * 1024);
        $this->assertNotSame(FreshAppBootBudget::IN_PROCESS, FreshAppBootBudget::decide()['decision']);
    }

    /**
     * 무제한이면 종전 경로를 지킨다.
     *
     * @scenario case=budget_unlimited_in_process
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unlimited_memory_keeps_the_in_process_path(): void
    {
        ini_set('memory_limit', '-1');

        $this->assertSame(FreshAppBootBudget::IN_PROCESS, FreshAppBootBudget::decide()['decision']);
    }

    /**
     * 상향 뒤에도 여유가 없으면 이 프로세스에서 굽지 않는다.
     *
     * @scenario case=budget_insufficient_never_in_process
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function insufficient_headroom_after_raise_never_bakes_in_process(): void
    {
        // 512MB 로 올린 뒤에도 남은 여유가 예상 비용 + 여유분보다 작은 상황 (일회용 앱이 이미 여럿 쌓인 요청)
        FreshAppBootBudget::overrideHeadroomForTesting(static fn (): int => 8 * 1024 * 1024);

        $decision = FreshAppBootBudget::decide();

        $this->assertNotSame(FreshAppBootBudget::IN_PROCESS, $decision['decision'], '여유가 없는데 이 프로세스에서 일회용 앱을 띄우려 했다 — 치명 종료한다.');
        $this->assertContains($decision['decision'], [FreshAppBootBudget::SUBPROCESS, FreshAppBootBudget::SKIP]);
        $this->assertSame('insufficient_memory', $decision['reason']);
    }

    /**
     * 자식 프로세스가 임시 출력 경로 env 를 물려받는다.
     *
     * @scenario case=budget_child_inherits_temp_output_path
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function child_process_inherits_the_redirected_temp_output_path(): void
    {
        // AtomicBootstrapCache 가 굽는 동안 출력 경로를 임시 파일로 돌린다 — 자식이 그 값을 받아야 실제 파일을 덮지 않는다.
        $seen = null;
        AtomicBootstrapCache::regenerate(
            'APP_ROUTES_CACHE',
            base_path('bootstrap/cache/i990-probe.php'),
            function () use (&$seen): void {
                $seen = SubprocessCommandRunner::inheritedEnvironment()['APP_ROUTES_CACHE'] ?? null;
            },
            static fn () => null,
        );

        $this->assertIsString($seen);
        $this->assertStringContainsString('i990-probe.', $seen);
        $this->assertStringEndsWith('.tmp.php', $seen, '자식이 받는 출력 경로가 임시 파일이 아니다 — 원자성이 깨진다.');
    }

    /**
     * 자식에 memory_limit 을 -d 로 넘긴다.
     *
     * @scenario case=budget_child_gets_memory_limit_flag
     *
     * @effects fresh_app_boot_respects_memory_budget
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function subprocess_runner_passes_ini_overrides_as_d_flags(): void
    {
        $runner = new SubprocessCommandRunner('php', ['memory_limit' => FreshAppBootBudget::RAISE_TARGET]);
        $settings = new \ReflectionProperty(SubprocessCommandRunner::class, 'iniSettings');

        $this->assertSame(['memory_limit' => '512M'], $settings->getValue($runner));
    }
}
