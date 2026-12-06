<?php

namespace Tests\Unit\Extension;

use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Tests\Support\Hooks\ThrowingHookListener;
use Tests\TestCase;

/**
 * HookManager 리스너 단위 격리 API (공개 #170).
 *
 * `applyFiltersIsolated()`·`doActionIsolated()` 는 던진 리스너만 건너뛰고 같은 훅의 나머지 리스너를 이어 부른다.
 * 실패 레코드는 훅·출처(확장 식별자)·리스너 클래스·운영자용 라벨·예외 문구를 담는다. 비격리 경로(`applyFilters`·
 * `doAction`)는 종전대로 예외를 호출부로 올린다 — 격리는 호출부가 고르는 선택이다.
 */
class HookManagerListenerIsolationTest extends TestCase
{
    private const HOOK = 'test.issue170.isolation';

    /**
     * 필터 — 던진 리스너를 건너뛰고 직전 값으로 다음 리스너를 잇는다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects isolated_filter_continues_with_previous_value
     *
     * @return void 반환값 없음
     */
    public function test_isolated_filter_skips_throwing_listener_and_keeps_previous_value(): void
    {
        HookManager::addFilter(self::HOOK, fn (array $v): array => [...$v, 'a'], 10);
        HookManager::addFilter(self::HOOK, function (): never {
            throw new \RuntimeException('b 결함');
        }, 20);
        HookManager::addFilter(self::HOOK, fn (array $v, string $extra): array => [...$v, 'c:'.$extra], 30);

        $failures = null;
        $result = HookManager::applyFiltersIsolated(self::HOOK, ['base'], ['x'], $failures);

        $this->assertSame(['base', 'a', 'c:x'], $result);
        $this->assertCount(1, $failures);
        $this->assertSame(self::HOOK, $failures[0]['hook']);
        $this->assertSame('b 결함', $failures[0]['message']);
        $this->assertStringStartsWith(self::HOOK.' · ', $failures[0]['label']);
    }

    /**
     * 액션 — 던진 리스너만 건너뛰고 다음 리스너를 부른다. `\Error` 계열도 잡는다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects isolated_action_continues_after_throwing_listener
     *
     * @return void 반환값 없음
     */
    public function test_isolated_action_runs_every_other_listener(): void
    {
        $called = [];
        HookManager::addAction(self::HOOK, function (array $payload) use (&$called): void {
            $called[] = 'a:'.$payload['id'];
        }, 10);
        HookManager::addAction(self::HOOK, function (): never {
            throw new \TypeError('타입 결함');
        }, 20);
        HookManager::addAction(self::HOOK, function (array $payload) use (&$called): void {
            $called[] = 'c:'.$payload['id'];
        }, 30);

        $failures = null;
        HookManager::doActionIsolated(self::HOOK, [['id' => 7]], $failures);

        $this->assertSame(['a:7', 'c:7'], $called, '인자 배열 한 겹이 리스너 인자 하나로 그대로 가야 한다');
        $this->assertCount(1, $failures);
        $this->assertSame('타입 결함', $failures[0]['message']);
        $this->assertNull(HookManager::getRunningHook(), '실행 중 훅 스택이 비워지지 않았다');
    }

    /**
     * 모든 리스너가 던지면 필터는 원래 값, 실패는 리스너 수만큼.
     *
     * @scenario site_kind=registry_filter, listeners=all_throw, driver=inline
     *
     * @effects all_throwing_listeners_leave_original_value
     *
     * @return void 반환값 없음
     */
    public function test_all_listeners_throwing_leaves_the_original_value(): void
    {
        foreach ([10, 20, 30] as $priority) {
            HookManager::addFilter(self::HOOK, function () use ($priority): never {
                throw new \RuntimeException("결함 {$priority}");
            }, $priority);
        }

        $failures = null;
        $this->assertSame('원본', HookManager::applyFiltersIsolated(self::HOOK, '원본', [], $failures));
        $this->assertSame(['결함 10', '결함 20', '결함 30'], array_column($failures, 'message'));
    }

    /**
     * 출처 식별 — 레지스트라 등록은 확장 식별자·리스너 클래스를, 코어 출처는 「코어」를 라벨에 싣는다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects listener_failure_names_extension_and_listener
     *
     * @return void 반환값 없음
     */
    public function test_failure_names_the_extension_and_listener_from_the_registrar(): void
    {
        HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
            self::HOOK => ['method' => 'filter', 'type' => 'filter', 'priority' => 10],
        ], 'vendor-boom');
        HookListenerRegistrar::registerFromCache(ThrowingHookListener::class, [
            self::HOOK => ['method' => 'filter', 'type' => 'filter', 'priority' => 20],
        ], 'core');

        $failures = null;
        HookManager::applyFiltersIsolated(self::HOOK, [], [], $failures);

        $this->assertSame(['vendor-boom', 'core'], array_column($failures, 'source'));
        $this->assertSame([ThrowingHookListener::class, ThrowingHookListener::class], array_column($failures, 'listener'));
        $this->assertSame(self::HOOK.' · 확장 vendor-boom(ThrowingHookListener)', $failures[0]['label']);
        $this->assertSame(self::HOOK.' · 코어(ThrowingHookListener)', $failures[1]['label']);
    }

    /**
     * 출처 식별 — 맵이 없을 때(직접 addFilter) 배열 콜러블은 클래스로, 클로저는 정의 위치로 추론한다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects listener_failure_source_is_inferred_without_registrar
     *
     * @return void 반환값 없음
     */
    public function test_failure_source_is_inferred_for_direct_registrations(): void
    {
        HookManager::addFilter(self::HOOK, [new ThrowingHookListener, 'filter'], 10);
        HookManager::addFilter(self::HOOK, function (): never {
            throw new \RuntimeException('클로저 결함');
        }, 20);

        $failures = null;
        HookManager::applyFiltersIsolated(self::HOOK, [], [], $failures);

        $this->assertSame(ThrowingHookListener::class, $failures[0]['listener']);
        $this->assertNull($failures[0]['source'], '확장·코어 어느 쪽도 아니면 출처는 비운다');
        $this->assertSame(self::HOOK.' · 출처 미상(ThrowingHookListener)', $failures[0]['label']);
        $this->assertSame(self::class, $failures[1]['listener'], '클로저는 정의한 클래스로 추론한다');
    }

    /**
     * `removeFilter` 로 중간 리스너를 지운 뒤 추가한 리스너도 제 출처로 식별된다(인덱스 어긋남 방지).
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects listener_source_map_stays_aligned_after_remove
     *
     * @return void 반환값 없음
     */
    public function test_source_map_stays_aligned_after_remove_filter(): void
    {
        $a = fn ($v) => $v;
        $b = fn ($v) => $v;
        HookManager::addFilter(self::HOOK, $a, 10, 'vendor-a::A');
        HookManager::addFilter(self::HOOK, $b, 10, 'vendor-b::B');
        HookManager::removeFilter(self::HOOK, $a);
        HookManager::addFilter(self::HOOK, function (): never {
            throw new \RuntimeException('d 결함');
        }, 10, 'vendor-d::D');
        HookManager::removeFilter(self::HOOK, $b);
        HookManager::addFilter(self::HOOK, function (): never {
            throw new \RuntimeException('e 결함');
        }, 10, 'vendor-e::E');

        $failures = null;
        HookManager::applyFiltersIsolated(self::HOOK, null, [], $failures);

        $this->assertSame(['vendor-d', 'vendor-e'], array_column($failures, 'source'));
        $this->assertSame(['D', 'E'], array_column($failures, 'listener'));
    }

    /**
     * Laravel 미러(`Event::listen('hook.x')`)도 발화하되 묶음 하나로 격리하고, 출처를 `event-mirror` 로 남긴다.
     *
     * @scenario site_kind=after_action, listeners=one_throws, driver=inline
     *
     * @effects mirror_listeners_isolated_as_one_unit
     *
     * @return void 반환값 없음
     */
    public function test_event_mirror_is_dispatched_and_isolated_as_a_unit(): void
    {
        $called = [];
        HookManager::addAction(self::HOOK, function () use (&$called): void {
            $called[] = 'array';
        });
        Event::listen('hook.'.self::HOOK, function () use (&$called): void {
            $called[] = 'mirror-1';

            throw new \RuntimeException('미러 결함');
        });

        $failures = null;
        HookManager::doActionIsolated(self::HOOK, [], $failures);

        $this->assertSame(['array', 'mirror-1'], $called, '배열 리스너는 한 번, 미러 리스너도 발화해야 한다');
        $this->assertSame(['event-mirror'], array_column($failures, 'source'));
        $this->assertSame(self::HOOK.' · 이벤트 미러 리스너', $failures[0]['label']);
    }

    /**
     * 비격리 경로는 종전대로 첫 예외를 호출부로 올리고 뒤 리스너를 부르지 않는다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects non_isolated_paths_still_propagate
     *
     * @return void 반환값 없음
     */
    public function test_non_isolated_paths_still_propagate_the_exception(): void
    {
        $called = [];
        HookManager::addFilter(self::HOOK, function (): never {
            throw new \RuntimeException('필터 결함');
        }, 10);
        HookManager::addFilter(self::HOOK, function ($v) use (&$called) {
            $called[] = 'filter-after';

            return $v;
        }, 20);
        HookManager::addAction(self::HOOK, function (): never {
            throw new \RuntimeException('액션 결함');
        }, 10);
        HookManager::addAction(self::HOOK, function () use (&$called): void {
            $called[] = 'action-after';
        }, 20);

        try {
            HookManager::applyFilters(self::HOOK, 1);
            $this->fail('필터 예외가 삼켜졌다');
        } catch (\RuntimeException $e) {
            $this->assertSame('필터 결함', $e->getMessage());
        }

        try {
            HookManager::doAction(self::HOOK);
            $this->fail('액션 예외가 삼켜졌다');
        } catch (\RuntimeException $e) {
            $this->assertSame('액션 결함', $e->getMessage());
        }

        $this->assertSame([], $called, '비격리 경로가 뒤 리스너를 불렀다');
        $this->assertNull(HookManager::getRunningHook());
    }

    /**
     * 실패 보고는 (훅·리스너·예외 클래스) 단위로 프로세스에 한 번만 — `resetAll()` 이 그 기억과 출처 맵을 함께 비운다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects listener_failure_is_reported_once_and_reset_clears_memory
     *
     * @return void 반환값 없음
     */
    public function test_failure_is_reported_once_per_process_and_reset_all_clears_the_memory(): void
    {
        Exceptions::fake();
        Log::spy();
        $register = function (): void {
            HookManager::addFilter(self::HOOK, function (): never {
                throw new \RuntimeException('반복 결함');
            }, 10, 'vendor-boom::Boom');
        };

        $register();
        for ($i = 0; $i < 3; $i++) {
            HookManager::applyFiltersIsolated(self::HOOK, null);
        }

        Exceptions::assertReportedCount(1);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $m, array $c = []): bool => ($c['hook'] ?? null) === self::HOOK)->once();

        // 같은 리스너가 resetAll 뒤에 다시 던지면 다시 보고된다(보고 기억이 비워짐)
        HookManager::resetAll();
        $register();
        HookManager::applyFiltersIsolated(self::HOOK, null);
        Exceptions::assertReportedCount(2);

        // 출처 없이 같은 자리에 등록하면 옛 출처가 붙지 않는다(출처 맵이 비워짐)
        HookManager::resetAll();
        HookManager::addFilter(self::HOOK, function (): never {
            throw new \RuntimeException('반복 결함');
        }, 10);

        $failures = null;
        HookManager::applyFiltersIsolated(self::HOOK, null, [], $failures);

        $this->assertNull($failures[0]['source'], 'resetAll 이 출처 맵을 비우지 않았다');
    }

    /**
     * 구 이름 헬퍼 — 표준 이름 체인이 던져도 구 이름은 직전 값으로 발화하고, 원 예외는 그대로 올라간다.
     *
     * @scenario site_kind=registry_filter, listeners=one_throws, driver=inline
     *
     * @effects legacy_name_fires_even_if_standard_name_throws
     *
     * @return void 반환값 없음
     */
    public function test_legacy_name_still_fires_when_the_standard_name_throws(): void
    {
        $legacyValue = null;
        HookManager::addFilter(self::HOOK, fn (array $v): array => [...$v, 'standard-1'], 10);
        HookManager::addFilter(self::HOOK, function (): never {
            throw new \RuntimeException('표준 결함');
        }, 20);
        HookManager::addFilter(self::HOOK.'.legacy', function (array $v) use (&$legacyValue): array {
            $legacyValue = $v;

            return $v;
        });

        try {
            HookManager::applyFiltersWithLegacyName(self::HOOK, self::HOOK.'.legacy', ['base']);
            $this->fail('표준 이름의 예외가 삼켜졌다');
        } catch (\RuntimeException $e) {
            $this->assertSame('표준 결함', $e->getMessage());
        }
        $this->assertSame(['base', 'standard-1'], $legacyValue, '구 이름 구독자가 표준 이름 결함에 함께 끊겼다');

        $legacyCalled = false;
        HookManager::addAction(self::HOOK, function (): never {
            throw new \RuntimeException('표준 액션 결함');
        });
        HookManager::addAction(self::HOOK.'.legacy', function () use (&$legacyCalled): void {
            $legacyCalled = true;
        });

        try {
            HookManager::doActionWithLegacyName(self::HOOK, self::HOOK.'.legacy');
            $this->fail('표준 이름의 액션 예외가 삼켜졌다');
        } catch (\RuntimeException $e) {
            $this->assertSame('표준 액션 결함', $e->getMessage());
        }
        $this->assertTrue($legacyCalled, '구 이름 액션이 표준 이름 결함에 함께 끊겼다');
    }
}
