<?php

namespace App\Extension;

use App\Contracts\Extension\HookManagerInterface;
use App\Events\GenericBroadcastEvent;
use App\Models\PermissionHook;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Testing\Fakes\EventFake;

class HookManager implements HookManagerInterface
{
    private static array $hooks = [];

    private static array $filters = [];

    private static array $dispatching = [];

    /**
     * `hook.*` 미러를 등록한 이벤트 디스패처 집합 (디스패처가 사라지면 같이 사라진다).
     *
     * @var \WeakMap<object, true>|null
     */
    private static ?\WeakMap $mirroredDispatchers = null;

    /**
     * 필터 등록이 바뀔 때마다 올라가는 번호 — 필터 결과를 요청 안에서 메모하는 쪽이 비교한다.
     */
    private static int $filterRevision = 0;

    /**
     * 구 훅 이름 사용 경고를 이미 남긴 훅 이름 집합 — 요청마다 한 번씩만 경고합니다.
     *
     * @var array<string, bool>
     */
    private static array $legacyHookNoticeShown = [];

    /**
     * 현재 실행 중인 훅 이름 스택 — 정책 Listener 등 "어느 훅에서 호출되었는지" 알아야 하는
     * 단일 핸들러 패턴에 사용됩니다. (내부 전용)
     *
     * @var array<int, string>
     */
    private static array $runningHookStack = [];

    /**
     * 필터 콜백의 등록 출처 — `$filters` 와 같은 키 3단([훅][우선순위][인덱스]) => "{출처}::{리스너 FQCN}".
     *
     * `getFilters()` 반환 모양을 지키려고 콜백 배열과 따로 둔다. 레지스트라가 등록한 콜백만 채워지고, 실패 기록이
     * 「어느 확장의 어느 리스너」인지 말하는 데만 쓴다(정상 발화 경로는 읽지 않는다).
     *
     * @var array<string, array<int, array<int, string>>>
     */
    private static array $filterSources = [];

    /**
     * 액션 콜백의 등록 출처 — `$hooks` 와 같은 키 3단 => "{출처}::{리스너 FQCN}".
     *
     * @var array<string, array<int, array<int, string>>>
     */
    private static array $actionSources = [];

    /**
     * 격리 실행에서 이미 경고·보고한 실패 키 — (훅|출처|리스너|예외 클래스) 단위로 프로세스에 한 번만 남긴다.
     *
     * @var array<string, true>
     */
    private static array $listenerFailureLogged = [];

    /**
     * Hook 이벤트를 발생시켜 등록된 콜백들을 실행합니다.
     *
     * 리스너가 던지면 예외가 그대로 호출부로 올라가고 같은 훅의 뒤 리스너는 불리지 않습니다. 리스너 하나의 실패가
     * 다른 리스너를 막으면 안 되는 자리는 {@see self::doActionIsolated()} 를 씁니다.
     *
     * @param  string  $hookName  Hook 이름
     * @param  mixed  ...$args  Hook에 전달할 인수들
     * @return void 없음
     */
    public static function doAction(string $hookName, ...$args): void
    {
        // 가드 플래그 설정 (addAction으로 등록된 콜백의 Event::listen 중복 실행 방지)
        self::$dispatching[$hookName] = true;
        self::$runningHookStack[] = $hookName;

        try {
            self::runActionChain($hookName, $args, false);

            // Laravel 이벤트 시스템에도 전달 (직접 Event::listen으로 등록한 외부 리스너용)
            Event::dispatch("hook.{$hookName}", $args);
        } finally {
            array_pop(self::$runningHookStack);
            unset(self::$dispatching[$hookName]);
        }
    }

    /**
     * Action 훅을 리스너 단위로 격리해 실행합니다 — 던진 리스너만 건너뛰고 나머지를 모두 부릅니다.
     *
     * 실행 순서·`getRunningHook()`·미러 이중실행 가드는 {@see self::doAction()} 과 같습니다. Laravel 미러
     * (`Event::listen('hook.{이름}')` 로 직접 단 외부 리스너)도 발화하되, 디스패처가 리스너 단위 제어 지점을 주지 않으므로
     * 미러 전체를 한 묶음으로 감쌉니다 — 미러 리스너 하나가 던지면 그 뒤 미러 리스너는 돌지 못하고 출처 `event-mirror`
     * 실패가 남습니다.
     *
     * 인수는 가변인자가 아니라 **배열**로 받습니다 — `doAction($h, $a, $b)` 는 `doActionIsolated($h, [$a, $b])` 이고,
     * 배열 하나를 넘기던 훅(`doAction($h, [...])`)은 `doActionIsolated($h, [[...]])` 입니다.
     *
     * @param  string  $hookName  Hook 이름
     * @param  array<int, mixed>  $args  리스너에 넘길 인수 목록
     * @param  array<int, array{hook: string, source: string|null, listener: string|null, label: string, message: string}>|null  $failures  이 호출에서 던진 리스너의 실패 레코드 (출력)
     * @return void 없음
     */
    public static function doActionIsolated(string $hookName, array $args = [], ?array &$failures = null): void
    {
        $failures = [];
        self::$dispatching[$hookName] = true;
        self::$runningHookStack[] = $hookName;

        try {
            self::runActionChain($hookName, $args, true, $failures);

            try {
                Event::dispatch("hook.{$hookName}", $args);
            } catch (\Throwable $e) {
                $failures[] = self::recordListenerFailure($hookName, null, 'event-mirror', $e);
            }
        } finally {
            array_pop(self::$runningHookStack);
            unset(self::$dispatching[$hookName]);
        }
    }

    /**
     * Action 훅의 배열 리스너를 우선순위 순으로 실행합니다 (doAction·doActionIsolated·미러 공통).
     *
     * `$isolate = false` 는 종전 `doAction()` 본문과 의미가 같습니다 — 첫 예외에서 멈추고 그대로 올립니다.
     *
     * @param  string  $hookName  Hook 이름
     * @param  array<int, mixed>  $args  리스너 인수
     * @param  bool  $isolate  true 면 리스너마다 예외를 잡아 실패 레코드로 모읍니다
     * @param  array<int, array<string, mixed>>|null  $failures  실패 레코드 누적 (격리 때만)
     * @return void 없음
     */
    private static function runActionChain(string $hookName, array $args, bool $isolate, ?array &$failures = null): void
    {
        if (empty(self::$hooks[$hookName])) {
            return;
        }

        $hooks = self::$hooks[$hookName];
        ksort($hooks);

        foreach ($hooks as $priority => $callbacks) {
            foreach ($callbacks as $index => $callback) {
                if (! $isolate) {
                    call_user_func_array($callback, $args);

                    continue;
                }

                try {
                    call_user_func_array($callback, $args);
                } catch (\Throwable $e) {
                    $failures[] = self::recordListenerFailure($hookName, $callback, self::$actionSources[$hookName][$priority][$index] ?? null, $e);
                }
            }
        }
    }

    /**
     * 현재 실행 중인 (가장 내부의) 훅 이름을 반환합니다.
     * 단일 handler 메서드가 여러 훅에 구독되어 "어느 훅에서 호출되었는지" 구분이 필요할 때 사용.
     *
     * @return string|null 실행 중 훅 이름 또는 null (최상위 컨텍스트)
     */
    public static function getRunningHook(): ?string
    {
        $count = count(self::$runningHookStack);

        return $count > 0 ? self::$runningHookStack[$count - 1] : null;
    }

    /**
     * Filter를 적용하여 데이터를 변환합니다.
     *
     * 리스너가 던지면 예외가 그대로 호출부로 올라갑니다. 리스너 하나의 실패가 같은 훅의 다른 리스너 기여까지
     * 버리면 안 되는 자리는 {@see self::applyFiltersIsolated()} 를 씁니다.
     *
     * @param  string  $filterName  Filter 이름
     * @param  mixed  $value  변환할 원본 값
     * @param  mixed  ...$args  Filter에 전달할 추가 인수들
     * @return mixed 변환된 값
     */
    public static function applyFilters(string $filterName, $value, ...$args)
    {
        // 등록된 필터가 있는지 확인
        if (! isset(self::$filters[$filterName])) {
            return $value;
        }

        self::runFilterChain($filterName, $value, $args, false);

        return $value;
    }

    /**
     * Filter 를 리스너 단위로 격리해 적용합니다 — 던진 리스너만 건너뛰고 직전 값으로 다음 리스너를 잇습니다.
     *
     * 리스너가 모두 던지면 원래 값이 돌아옵니다. 반환값 형식(배열이 아님 등)은 검사하지 않습니다 — 호출부의 기존
     * 검증이 맡습니다. 리스너는 받은 값에 보태서 돌려주는 형태(가산·멱등)여야 합니다 — 던진 리스너가 값을 바꾸던
     * 중이었더라도 그 변경은 체인에 들어가지 않고, 이미 만든 외부 부수효과는 되돌리지 않습니다.
     *
     * 추가 인수는 가변인자가 아니라 **배열**로 받습니다 — `applyFilters($h, $v, $a)` 는 `applyFiltersIsolated($h, $v, [$a])`.
     *
     * @param  string  $filterName  Filter 이름
     * @param  mixed  $value  변환할 원본 값
     * @param  array<int, mixed>  $args  리스너에 넘길 추가 인수 목록
     * @param  array<int, array{hook: string, source: string|null, listener: string|null, label: string, message: string}>|null  $failures  이 호출에서 던진 리스너의 실패 레코드 (출력)
     * @return mixed 변환된 값
     */
    public static function applyFiltersIsolated(string $filterName, mixed $value, array $args = [], ?array &$failures = null): mixed
    {
        $failures = [];

        if (! isset(self::$filters[$filterName])) {
            return $value;
        }

        self::runFilterChain($filterName, $value, $args, true, $failures);

        return $value;
    }

    /**
     * Filter 체인을 우선순위 순으로 적용합니다 (applyFilters·applyFiltersIsolated·구 이름 헬퍼 공통).
     *
     * 값은 참조로 갱신합니다 — 비격리 체인이 중간에 던져도 호출부는 직전까지 적용된 값을 들고 있습니다(구 이름
     * 헬퍼가 그 값으로 구 이름 체인을 잇습니다). `$isolate = false` 는 종전 `applyFilters()` 본문과 의미가 같습니다.
     *
     * @param  string  $filterName  Filter 이름
     * @param  mixed  $value  변환 중인 값 (참조로 갱신)
     * @param  array<int, mixed>  $args  추가 인수
     * @param  bool  $isolate  true 면 리스너마다 예외를 잡아 실패 레코드로 모읍니다
     * @param  array<int, array<string, mixed>>|null  $failures  실패 레코드 누적 (격리 때만)
     * @return void 없음
     */
    private static function runFilterChain(string $filterName, mixed &$value, array $args, bool $isolate, ?array &$failures = null): void
    {
        if (! isset(self::$filters[$filterName])) {
            return;
        }

        $filters = self::$filters[$filterName];
        ksort($filters);

        foreach ($filters as $priority => $callbacks) {
            foreach ($callbacks as $index => $callback) {
                if (! $isolate) {
                    $value = call_user_func_array($callback, array_merge([$value], $args));

                    continue;
                }

                try {
                    $value = call_user_func_array($callback, array_merge([$value], $args));
                } catch (\Throwable $e) {
                    $failures[] = self::recordListenerFailure($filterName, $callback, self::$filterSources[$filterName][$priority][$index] ?? null, $e);
                }
            }
        }
    }

    /**
     * 격리 실행에서 던진 리스너 하나의 실패 레코드를 만들고, 프로세스에 한 번만 경고·보고합니다.
     *
     * 레코드의 `label` 은 운영자가 그대로 읽는 「훅 · 누구(짧은 클래스명)」 조각입니다 — 호출부는 `label.': '.message`
     * 로 실패 원장·로그에 남깁니다. 경고·`report()` 는 (훅|출처|리스너|예외 클래스) 키로 한 번만 — 고장 난 핫 필터가
     * 요청마다 스택 트레이스를 쌓지 않게 합니다. 매 발화 기록은 호출부의 원장이 맡습니다.
     *
     * @param  string  $hookName  훅 이름
     * @param  callable|null  $callback  던진 콜백 (미러 묶음이면 null)
     * @param  string|null  $sourceKey  등록 출처 키 "{출처}::{리스너 FQCN}" 또는 'event-mirror' (없으면 null)
     * @param  \Throwable  $e  던진 예외
     * @return array{hook: string, source: string|null, listener: string|null, label: string, message: string} 실패 레코드
     */
    private static function recordListenerFailure(string $hookName, ?callable $callback, ?string $sourceKey, \Throwable $e): array
    {
        $where = null;

        if ($sourceKey === 'event-mirror') {
            $source = 'event-mirror';
            $listener = null;
        } elseif ($sourceKey !== null && str_contains($sourceKey, '::')) {
            [$source, $listener] = explode('::', $sourceKey, 2);
            $source = $source === 'unknown' ? ExtensionManager::resolveExtensionByFqcn($listener) : $source;
        } else {
            [$source, $listener, $where] = self::describeCallback($callback);
        }

        $short = $listener !== null ? class_basename($listener) : null;
        $who = match (true) {
            $source === 'event-mirror' => '이벤트 미러 리스너',
            $source === 'core' => '코어('.($short ?? $where ?? '?').')',
            $source !== null => '확장 '.$source.'('.($short ?? $where ?? '?').')',
            default => '출처 미상('.($short ?? $where ?? '?').')',
        };

        $record = [
            'hook' => $hookName,
            'source' => $source,
            'listener' => $listener,
            'label' => $hookName.' · '.$who,
            'message' => $e->getMessage(),
        ];

        $key = $hookName.'|'.($source ?? '').'|'.($listener ?? $where ?? '').'|'.$e::class;
        if (! isset(self::$listenerFailureLogged[$key])) {
            self::$listenerFailureLogged[$key] = true;
            Log::warning('훅 리스너가 던져 그 리스너만 건너뛰고 이어 갑니다', [
                'hook' => $hookName,
                'source' => $source,
                'listener' => $listener ?? $where,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            report($e);
        }

        return $record;
    }

    /**
     * 출처 맵이 없는 콜백(확장이 addFilter 를 직접 부름 등)의 출처·리스너를 추론합니다 — 실패 시점에만 돕니다.
     *
     * 배열 콜러블은 그 클래스, 호출 가능 객체는 그 클래스, 클로저는 캡처한 `$listenerClass` → 정의한 클래스(스코프)
     * → 정의 파일 경로 순으로 봅니다. 클래스가 `App\` 이면 코어, 확장 네임스페이스면 그 확장 식별자, 파일이
     * `modules/`·`plugins/` 아래면 그 디렉터리 이름이 출처입니다.
     *
     * @param  callable|null  $callback  던진 콜백
     * @return array{0: string|null, 1: string|null, 2: string|null} [출처, 리스너 FQCN, 정의 위치(클래스를 모를 때)]
     */
    private static function describeCallback(?callable $callback): array
    {
        $listener = null;
        $where = null;

        try {
            if (is_array($callback)) {
                $listener = is_object($callback[0]) ? $callback[0]::class : (string) $callback[0];
            } elseif (is_string($callback)) {
                $listener = str_contains($callback, '::') ? explode('::', $callback, 2)[0] : null;
                $where = $listener === null ? $callback : null;
            } elseif ($callback instanceof \Closure) {
                $reflection = new \ReflectionFunction($callback);
                $captured = $reflection->getStaticVariables()['listenerClass'] ?? null;
                $scope = $reflection->getClosureScopeClass()?->getName();

                if (is_string($captured) && $captured !== '') {
                    $listener = $captured;
                } elseif ($scope !== null && ! in_array($scope, [self::class, HookListenerRegistrar::class], true)) {
                    $listener = $scope;
                }

                $file = (string) $reflection->getFileName();
                $relative = str_replace('\\', '/', str_starts_with($file, base_path()) ? substr($file, strlen(base_path()) + 1) : $file);
                $where = '클로저 '.$relative.':'.$reflection->getStartLine();

                if ($listener === null && preg_match('#^(?:modules|plugins)/(?:_bundled/)?([a-z0-9]+-[a-z0-9_]+)/#', $relative, $m) === 1) {
                    return [$m[1], null, $where];
                }
            } elseif (is_object($callback)) {
                $listener = $callback::class;
            }
        } catch (\Throwable) {
            // 추론 실패는 「출처 미상」으로 남긴다 — 실패 기록 자체가 던지면 안 된다.
        }

        if ($listener === null) {
            return [null, null, $where];
        }

        $listener = ltrim($listener, '\\');
        $source = str_starts_with($listener, 'App\\') ? 'core' : ExtensionManager::resolveExtensionByFqcn($listener);

        return [$source, $listener, null];
    }

    /**
     * Hook 이벤트에 콜백 함수를 등록합니다.
     *
     * @param  string  $hookName  Hook 이름
     * @param  callable  $callback  실행할 콜백 함수
     * @param  int  $priority  실행 우선순위 (기본값: 10)
     * @param  string|null  $source  등록 출처 키 "{출처}::{리스너 FQCN}" — 격리 실행의 실패 기록이 「어느 확장의 어느 리스너」인지 말하는 데 쓴다 (레지스트라가 넘긴다)
     * @return void 없음
     */
    public static function addAction(string $hookName, callable $callback, int $priority = 10, ?string $source = null): void
    {
        if (! isset(self::$hooks[$hookName])) {
            self::$hooks[$hookName] = [];
        }

        if (! isset(self::$hooks[$hookName][$priority])) {
            self::$hooks[$hookName][$priority] = [];
        }

        self::$hooks[$hookName][$priority][] = $callback;

        // 출처는 PHP 가 실제로 붙인 키로 기록한다 — 중간 키를 지운 뒤에도 count() 추정은 어긋난다.
        if ($source !== null) {
            self::$actionSources[$hookName][$priority][array_key_last(self::$hooks[$hookName][$priority])] = $source;
        }

        // Laravel 이벤트 시스템에도 미러 (외부 Event::dispatch("hook.x") 용) — 디스패처당 와일드카드 1개
        self::ensureWildcardMirror();
    }

    /**
     * 현재 이벤트 디스패처에 `hook.*` 와일드카드 미러를 한 번만 등록합니다.
     *
     * 콜백마다 이름 리스너를 걸던 방식은 요청마다 액션 수만큼 리스너를 쌓았다. 등록 여부는 디스패처 객체별로
     * 기억한다 — 새 앱·테스트마다 새 디스패처가 생기므로 정적 bool 로는 안 된다. `Event::fake()` 는 실제
     * 디스패처를 감싸 리스너 등록을 그대로 넘기므로, 감싼 쪽이 아니라 실제 디스패처를 키로 써서 같은
     * 디스패처에 미러가 두 번 걸리지(= 외부 dispatch 시 액션 2회) 않게 한다.
     *
     * @return void 없음
     */
    private static function ensureWildcardMirror(): void
    {
        $events = Event::getFacadeRoot();
        while ($events instanceof EventFake) {
            $events = $events->dispatcher;
        }

        if (! is_object($events)) {
            return;
        }

        self::$mirroredDispatchers ??= new \WeakMap;
        if (isset(self::$mirroredDispatchers[$events])) {
            return;
        }
        self::$mirroredDispatchers[$events] = true;

        $events->listen('hook.*', static function (string $event, array $payload): void {
            self::runMirroredAction(substr($event, 5), $payload);
        });
    }

    /**
     * 외부에서 보낸 `hook.{이름}` 이벤트로 그 훅의 액션 콜백을 실행합니다.
     *
     * doAction() 실행 중이면 배열에서 이미 실행했으므로 건너뛴다(가드 — 이중 실행 방지).
     *
     * @param  string  $hookName  Hook 이름
     * @param  array  $payload  이벤트 인수
     * @return void 없음
     */
    private static function runMirroredAction(string $hookName, array $payload): void
    {
        if (! empty(self::$dispatching[$hookName]) || empty(self::$hooks[$hookName])) {
            return;
        }

        // 격리하지 않는다 — 이 경로의 발화자는 외부 Event::dispatch('hook.x') 를 부른 코드이고, 격리는 발화하는
        // 호출부가 고르는 선택이다. 여기서 삼키면 모든 외부 디스패처의 예외 계약이 바뀐다.
        self::runActionChain($hookName, array_values($payload), false);
    }

    /**
     * Filter에 콜백 함수를 등록합니다.
     *
     * @param  string  $filterName  Filter 이름
     * @param  callable  $callback  실행할 콜백 함수
     * @param  int  $priority  실행 우선순위 (기본값: 10)
     * @param  string|null  $source  등록 출처 키 "{출처}::{리스너 FQCN}" — 격리 실행의 실패 기록이 「어느 확장의 어느 리스너」인지 말하는 데 쓴다 (레지스트라가 넘긴다)
     * @return void 없음
     */
    public static function addFilter(string $filterName, callable $callback, int $priority = 10, ?string $source = null): void
    {
        if (! isset(self::$filters[$filterName])) {
            self::$filters[$filterName] = [];
        }

        if (! isset(self::$filters[$filterName][$priority])) {
            self::$filters[$filterName][$priority] = [];
        }

        self::$filters[$filterName][$priority][] = $callback;

        // 출처는 PHP 가 실제로 붙인 키로 기록한다 — 중간 키를 지운 뒤에도 count() 추정은 어긋난다.
        if ($source !== null) {
            self::$filterSources[$filterName][$priority][array_key_last(self::$filters[$filterName][$priority])] = $source;
        }

        self::$filterRevision++;
    }

    /**
     * 필터 등록 변경 번호를 반환합니다.
     *
     * addFilter·removeFilter·clearFilter·resetAll 때마다 올라간다. 필터 결과를 요청 안에서 메모하는 쪽은
     * 이 값이 그대로일 때만 메모를 쓴다(내부 전용).
     *
     * @internal
     *
     * @return int 변경 번호
     */
    public static function filterRevision(): int
    {
        return self::$filterRevision;
    }

    /**
     * 이 사이트에서 방송이 실제로 나가는 상태인지 판정합니다.
     *
     * 화면이 「소켓이 있으니 폴링은 끈다」를 정할 때도 같은 식을 써야 한다. 키만 보고 판정하면
     * 키는 있는데 드라이버가 `null` 이거나 호스트가 비어 있는 사이트에서 방송도 폴링도 없어
     * 진행률이 멈춘다.
     *
     * @return bool 방송이 나가면 true
     */
    public static function broadcastingEnabled(): bool
    {
        $driver = config('broadcasting.default');

        if (in_array($driver, ['null', 'log', null], true)) {
            return false;
        }

        // Reverb/Pusher 드라이버: 호스트 미설정 시 연결 시도 없이 건너뜀
        $connection = config("broadcasting.connections.{$driver}");

        return ! empty($connection['options']['host'] ?? null);
    }

    /**
     * WebSocket 브로드캐스트를 실행합니다.
     *
     * broadcast(new Event(...)) 직접 호출 대신 이 메서드를 사용합니다.
     * 내부적으로 GenericBroadcastEvent를 생성하여 Laravel broadcast()를 실행합니다.
     *
     * @param  string  $channel  채널명 (예: 'admin.dashboard', 'user.notifications.123')
     * @param  string  $eventName  이벤트명 (예: 'dashboard.stats.updated', 'notification.received')
     * @param  array  $payload  브로드캐스트 데이터
     * @return void 없음
     */
    public static function broadcast(string $channel, string $eventName, array $payload = []): void
    {
        if (! self::broadcastingEnabled()) {
            return;
        }

        try {
            broadcast(new GenericBroadcastEvent($channel, $eventName, $payload));
        } catch (\Throwable $e) {
            Log::warning('브로드캐스트 실패 (Reverb 미실행 가능)', [
                'channel' => $channel,
                'event' => $eventName,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Hook 이벤트에서 콜백 함수를 제거합니다.
     *
     * @param  string  $hookName  Hook 이름
     * @param  callable  $callback  제거할 콜백 함수
     * @return void 없음
     */
    public static function removeAction(string $hookName, callable $callback): void
    {
        if (isset(self::$hooks[$hookName])) {
            foreach (self::$hooks[$hookName] as $priority => $callbacks) {
                $key = array_search($callback, $callbacks, true);
                if ($key !== false) {
                    unset(self::$hooks[$hookName][$priority][$key], self::$actionSources[$hookName][$priority][$key]);
                }
            }
        }

        // 미러는 와일드카드가 배열을 읽으므로 배열에서 지우면 끝 — 같은 훅의 외부 Event::listen 리스너는 남긴다
    }

    /**
     * Filter에서 콜백 함수를 제거합니다.
     *
     * @param  string  $filterName  Filter 이름
     * @param  callable  $callback  제거할 콜백 함수
     * @return void 없음
     */
    public static function removeFilter(string $filterName, callable $callback): void
    {
        if (isset(self::$filters[$filterName])) {
            foreach (self::$filters[$filterName] as $priority => $callbacks) {
                $key = array_search($callback, $callbacks, true);
                if ($key !== false) {
                    unset(self::$filters[$filterName][$priority][$key], self::$filterSources[$filterName][$priority][$key]);
                }
            }
        }

        self::$filterRevision++;
    }

    /**
     * 등록된 모든 Hook 목록을 조회합니다.
     *
     * @return array Hook 목록 배열
     */
    public static function getHooks(): array
    {
        return self::$hooks;
    }

    /**
     * 등록된 모든 Filter 목록을 조회합니다.
     *
     * @return array Filter 목록 배열
     */
    public static function getFilters(): array
    {
        return self::$filters;
    }

    /**
     * 특정 Hook에 등록된 모든 콜백을 제거합니다.
     *
     * @param  string  $hookName  Hook 이름
     * @return void 없음
     */
    public static function clearAction(string $hookName): void
    {
        if (isset(self::$hooks[$hookName])) {
            unset(self::$hooks[$hookName]);
        }
        unset(self::$actionSources[$hookName]);

        // Laravel 이벤트 시스템에서도 제거
        Event::forget("hook.{$hookName}");
    }

    /**
     * 특정 Filter에 등록된 모든 콜백을 제거합니다.
     *
     * @param  string  $filterName  Filter 이름
     * @return void 없음
     */
    public static function clearFilter(string $filterName): void
    {
        if (isset(self::$filters[$filterName])) {
            unset(self::$filters[$filterName]);
        }
        unset(self::$filterSources[$filterName]);

        self::$filterRevision++;
    }

    /**
     * 테스트 환경에서 등록된 모든 Hook과 Filter를 초기화합니다.
     *
     * 주의: 이 메서드는 테스트 환경에서만 사용해야 합니다.
     *
     * @return void 없음
     */
    public static function resetAll(): void
    {
        self::$hooks = [];
        self::$filters = [];
        self::$dispatching = [];
        // 출처 맵·실패 보고 기억도 함께 — 남기면 뒤 테스트에서 옛 출처가 붙거나 보고가 한 번으로 눌린다.
        self::$filterSources = [];
        self::$actionSources = [];
        self::$listenerFailureLogged = [];
        self::$filterRevision++;
    }

    /**
     * 훅에 권한이 매핑돼 있는지 판정합니다.
     *
     * 권한 검사를 지난 응답을 공유 캐시에 남겨도 되는지처럼, 검사 결과가 아니라 게이트의 존재만 알면 되는 자리가 쓴다.
     *
     * @param  string  $hookName  훅 이름
     * @return bool 권한이 매핑돼 있으면 true
     */
    public static function hasPermissionGate(string $hookName): bool
    {
        return PermissionHook::hasPermissionMapping($hookName);
    }

    /**
     * 훅 실행 전 권한 체크
     *
     * permission_hooks 테이블에 해당 훅이 매핑되어 있으면
     * 현재 사용자가 해당 권한을 보유하고 있는지 확인합니다.
     *
     * @param  string  $hookName  훅 이름
     * @param  User|null  $user  사용자 (null이면 현재 인증된 사용자)
     * @return void 없음
     *
     * @throws AuthorizationException 권한이 없는 경우
     */
    public static function checkHookPermission(string $hookName, ?User $user = null): void
    {
        // 훅에 권한 매핑이 없으면 모든 사용자 허용
        if (! PermissionHook::hasPermissionMapping($hookName)) {
            return;
        }

        // 사용자 결정 (파라미터 우선, 없으면 현재 인증 사용자)
        $user = $user ?? Auth::user();

        // 비인증 사용자는 권한 매핑된 훅 접근 불가
        if (! $user) {
            throw new AuthorizationException(__('auth.unauthorized'));
        }

        // 관리자는 모든 권한 보유
        if ($user->isAdmin()) {
            return;
        }

        // 사용자가 훅에 매핑된 권한 중 하나라도 보유하는지 확인
        $requiredPermissions = PermissionHook::getPermissionsForHook($hookName);

        foreach ($requiredPermissions as $permission) {
            if ($user->hasPermission($permission->identifier)) {
                return;
            }
        }

        throw new AuthorizationException(__('auth.unauthorized'));
    }

    /**
     * 훅 실행 전 권한 체크 후 Action 실행
     *
     * @param  string  $hookName  훅 이름
     * @param  User|null  $user  권한 체크 대상 사용자
     * @param  mixed  ...$args  훅에 전달할 인자
     * @return void 없음
     *
     * @throws AuthorizationException 권한이 없는 경우
     */
    public static function doActionWithPermission(string $hookName, ?User $user = null, ...$args): void
    {
        static::checkHookPermission($hookName, $user);
        static::doAction($hookName, ...$args);
    }

    /**
     * 훅 실행 전 권한 체크 후 Filter 실행
     *
     * @param  string  $hookName  훅 이름
     * @param  User|null  $user  권한 체크 대상 사용자
     * @param  mixed  $value  필터링할 값
     * @param  mixed  ...$args  필터에 전달할 추가 인자
     * @return mixed 필터링된 값
     *
     * @throws AuthorizationException 권한이 없는 경우
     */
    public static function applyFiltersWithPermission(string $hookName, ?User $user = null, mixed $value = null, ...$args): mixed
    {
        static::checkHookPermission($hookName, $user);

        return static::applyFilters($hookName, $value, ...$args);
    }

    /**
     * 표준 이름과 구 이름을 함께 발행하는 Action 실행
     *
     * 이미 공개된 액션 훅의 이름을 옮겨야 할 때 쓴다(공개 훅 이름은 마이너 버전에서 바꾸지 않는다 —
     * 새 이름을 더하고 옛 이름을 함께 발화하며, 제거는 메이저 버전에서). 표준 이름을 먼저 발화하고,
     * 구 이름에 구독자가 있을 때만 같은 인자로 한 번 더 발화하며 개명 경고를 한 번 남긴다.
     *
     * 공개 배포본에서 한 번도 발화된 적 없는 옛 이름은 이 헬퍼로 되살리지 않는다 — 한 번도 돈 적 없는
     * 서드파티 코드가 갑자기 돌게 된다(docs/extension/hooks.md 「사용 중단 훅」 의 공개 배포 발화 이력 「없음」).
     *
     * @param  string  $hookName  표준 훅 이름
     * @param  string  $legacyHookName  구 훅 이름 (하위호환용)
     * @param  mixed  ...$args  훅 인자
     * @return void
     */
    public static function doActionWithLegacyName(string $hookName, string $legacyHookName, ...$args): void
    {
        // 표준 이름 구독자가 던져도 구 이름은 발화한다 — 개명이 「새 이름 구독자의 결함이 옛 이름 구독자를 함께
        // 끊는」 통로가 되면 안 된다. 원 예외는 구 이름 발화 뒤에 그대로 올린다.
        $primary = null;
        try {
            static::doAction($hookName, ...$args);
        } catch (\Throwable $e) {
            $primary = $e;
        }

        if (! empty(self::$hooks[$legacyHookName])) {
            self::noticeLegacyHook($hookName, $legacyHookName);
            self::runLegacySecondary(fn () => static::doAction($legacyHookName, ...$args), $primary);
        }

        if ($primary !== null) {
            throw $primary;
        }
    }

    /**
     * 구 훅 이름 사용 경고를 이름마다 한 번만 남깁니다.
     *
     * @param  string  $hookName  표준 훅 이름
     * @param  string  $legacyHookName  구 훅 이름
     * @return void 없음
     */
    private static function noticeLegacyHook(string $hookName, string $legacyHookName): void
    {
        if (! isset(self::$legacyHookNoticeShown[$legacyHookName])) {
            self::$legacyHookNoticeShown[$legacyHookName] = true;
            Log::warning('구 훅 이름 사용 중 — 표준 이름으로 옮겨 주세요', [
                'legacy' => $legacyHookName,
                'standard' => $hookName,
            ]);
        }
    }

    /**
     * 표준 이름이 이미 던진 뒤의 구 이름 발화 — 여기서 난 2차 예외가 원 예외를 덮지 않게 가둡니다.
     *
     * 표준 이름이 던지지 않았으면 구 이름 예외는 종전대로 호출부로 올라갑니다.
     *
     * @param  callable  $fire  구 이름 발화
     * @param  \Throwable|null  $primary  표준 이름이 던진 예외 (없으면 null)
     * @return void 없음
     */
    private static function runLegacySecondary(callable $fire, ?\Throwable $primary): void
    {
        if ($primary === null) {
            $fire();

            return;
        }

        try {
            $fire();
        } catch (\Throwable $secondary) {
            report($secondary);
        }
    }

    /**
     * 표준 이름과 구 이름을 함께 발행하는 Filter 실행
     *
     * 이름이 표준(`core.{대상}.{동작}_validation_rules`)과 어긋난 채 이미 공개된 훅을 표준 이름으로
     * 옮길 때 사용합니다. 표준 이름을 먼저 적용하고 그 결과에 구 이름을 다시 적용하므로,
     * 새로 구독하는 확장과 구 이름을 구독 중인 기존 확장이 함께 동작합니다.
     *
     * 구 이름에 실제 구독자가 있을 때만 한 번 경고를 남깁니다 — 개명 사실을 확장 개발자가 알 수 있게
     * 하되, 구독자가 없는 환경에서 로그를 어지럽히지 않기 위함입니다.
     *
     * @param  string  $hookName  표준 훅 이름
     * @param  string  $legacyHookName  구 훅 이름 (하위호환용)
     * @param  mixed  $value  필터링할 값
     * @param  mixed  ...$args  필터에 전달할 추가 인자
     * @return mixed 필터링된 값
     */
    public static function applyFiltersWithLegacyName(
        string $hookName,
        string $legacyHookName,
        mixed $value = null,
        ...$args
    ): mixed {
        // 러너가 값을 참조로 갱신하므로, 표준 이름 체인이 중간에 던져도 직전 값으로 구 이름 체인을 잇는다.
        // 원 예외는 구 이름 적용 뒤에 그대로 올린다.
        $primary = null;
        try {
            self::runFilterChain($hookName, $value, $args, false);
        } catch (\Throwable $e) {
            $primary = $e;
        }

        if (isset(self::$filters[$legacyHookName])) {
            self::noticeLegacyHook($hookName, $legacyHookName);
            self::runLegacySecondary(function () use ($legacyHookName, &$value, $args): void {
                self::runFilterChain($legacyHookName, $value, $args, false);
            }, $primary);
        }

        if ($primary !== null) {
            throw $primary;
        }

        return $value;
    }
}
