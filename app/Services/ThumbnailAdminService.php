<?php

namespace App\Services;

use App\Contracts\Extension\CacheInterface;
use App\Extension\HookManager;
use App\Support\ExecutionEnvironment;
use App\Support\LocalizedValue;
use App\Thumbnails\Contracts\ScopedThumbnailSourceProvider;
use App\Thumbnails\DTO\ThumbnailSpec;
use App\Thumbnails\ThumbnailPregenerator;
use App\Thumbnails\ThumbnailPresetRegistry;
use App\Thumbnails\ThumbnailPurgeBuffer;
use App\Thumbnails\ThumbnailSourceProviders;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Support\Facades\Lang;

/**
 * 썸네일 캐시 관리 서비스 (환경설정 > 업로드 탭 「저장 위치 · 캐시」)
 *
 * 저장 위치는 원본 분류(공개·권한)별 두 줄이다. 두 분류가 같은 디스크를 써도 한 줄로 합치지 않고
 * 원본 제공자 판정으로 따로 세고 따로 지운다 — 공개만 비웠는데 권한 이미지 썸네일까지 사라지면 안 된다.
 */
class ThumbnailAdminService
{
    /** @var list<string> 저장 위치 종류 (화면 표시 순서) */
    public const LOCATIONS = [ThumbnailStore::KIND_PUBLIC, ThumbnailStore::KIND_GATED];

    /** 두 저장 위치 모두 */
    public const LOCATION_ALL = 'all';

    /** 사용량 캐시 유지 시간(초) — 업로드 탭을 열 때마다 디스크 전체를 훑지 않게 하되, 숫자가 오래 어긋나지는 않게 짧게 둔다 */
    private const STATS_CACHE_TTL = 60;

    /** 범위 선택칸이 한 번에 받는 범위 수 */
    private const SCOPES_LIMIT = 50;

    /**
     * ThumbnailAdminService 생성자
     *
     * @param  ThumbnailStore  $store  파생본 저장소
     * @param  ThumbnailPurgeBuffer  $purgeBuffer  퍼지 묶음
     * @param  ThumbnailPregenerator  $pregenerator  미리 만들기
     * @param  ThumbnailPresetRegistry  $registry  규격 레지스트리
     * @param  ThumbnailSourceProviders  $providers  원본 제공자
     * @param  DriverRegistryService  $drivers  드라이버 카탈로그 (디스크 라벨)
     * @param  CacheInterface  $cache  코어 캐시 (사용량)
     */
    public function __construct(
        private readonly ThumbnailStore $store,
        private readonly ThumbnailPurgeBuffer $purgeBuffer,
        private readonly ThumbnailPregenerator $pregenerator,
        private readonly ThumbnailPresetRegistry $registry,
        private readonly ThumbnailSourceProviders $providers,
        private readonly DriverRegistryService $drivers,
        private readonly CacheInterface $cache,
    ) {}

    /**
     * 저장 위치별 사용량과 화면 선택지
     *
     * 로컬 디스크만 파일 수·용량을 센다. 원격 디스크(S3·CDN)는 목록 조회 비용 때문에 `remote: true` 에 null 이다.
     * 파일 수가 원본 수 × 규격 수로 늘어 전체 순회가 비싸므로 집계는 짧게 캐시하고, 비우기·미리 만들기 뒤에 지운다.
     * 키에 디스크 이름을 넣어 저장 위치를 바꾸면 옛 집계를 보지 않는다. 명령으로 만들거나 지운 변화는 유지 시간이 지나면 보인다.
     *
     * @return array{locations: list<array<string, mixed>>, presets: list<string>, sources: list<array{key: string, label: string, scoped: bool}>, by_source: object|null} 사용량
     */
    public function stats(): array
    {
        // 두 위치가 같은 디스크를 쓰면 그 디스크를 한 번만 훑는다(statsAll)
        $cached = $this->cache->remember(
            $this->statsCacheKey(),
            fn () => ['locations' => $this->store->statsAll(), 'by_source' => $this->store->statsBySource()],
            self::STATS_CACHE_TTL
        );
        $locations = array_map(
            fn (array $stats) => $stats + ['disk_label' => $this->diskLabel($stats['disk'])],
            $cached['locations']
        );
        $remote = in_array(true, array_column($locations, 'remote'), true);

        // 원천 목록 끝에 「분류 안 됨」(꺼진 확장·옛 저장소의 파생본)을 붙인다. scoped 원천은 화면이 범위 선택칸을 연다.
        $sources = array_values(array_map(
            fn ($provider) => [
                'key' => $provider->key(),
                'label' => (string) __($provider->label()),
                'scoped' => $provider instanceof ScopedThumbnailSourceProvider,
            ],
            $this->providers->all()
        ));
        $sources[] = ['key' => ThumbnailStore::UNCLASSIFIED_SOURCE, 'label' => (string) __('thumbnail.sources.unclassified'), 'scoped' => false];

        return [
            'locations' => $locations,
            'presets' => $this->presetNames(),
            'sources' => $sources,
            // 로컬 디스크만 센다 — 원격 썸네일 디스크가 있으면 원천별 개수는 모른다(null)
            'by_source' => $remote ? null : (object) $cached['by_source'],
        ];
    }

    /**
     * 저장 위치 하나(또는 둘 다)의 썸네일을 한 걸음 지웁니다. 화면은 `next_cursor` 가 null 이 될 때까지 부른다.
     *
     * 같은 디스크를 나눠 쓰는 위치나 규격 하나만 지울 때는 파일마다 판정해야 해서, 한 요청이 파일 전체를 훑지 않게
     * 시간 예산만큼만 걷고 커서를 돌려준다. 커서는 `{위치 순번}:{마지막으로 본 파생본 키의 base64url}` 이다
     * (위치 순번은 `all` 일 때 public 0·gated 1, 한 위치면 0). 시작 훅 `core.thumbnail.before_purge` 는 첫 걸음에만
     * 발화한다. 지운 접두는 퍼지 묶음으로 모아 요청 끝에 `core.thumbnail.after_purge` 를 한 번 발화한다.
     *
     * @param  string  $location  public·gated·all
     * @param  string|null  $preset  규격 이름 (null 이면 전 규격)
     * @param  string|null  $cursor  이전 걸음의 next_cursor (처음이면 null)
     * @param  float|null  $timeBudget  이번 걸음의 시간 예산(초, null 이면 업로드 탭 「고급」 `core.thumbnail.purge_time_budget` — 시험이 좁혀 쓴다)
     * @param  string|null  $source  원천(원본 제공자 키 또는 「분류 안 됨」) — 주면 위치 대신 원천으로 지운다(location 은 all)
     * @param  string|null  $scope  원천 안의 범위(게시판 slug 등) — 범위 계약을 구현한 원천만
     * @return array{deleted: array<string, int>, next_cursor: ?string} 이번 걸음에 위치별(원천이면 원천 키 하나)로 지운 파일 수(디스크를 통째로 비우면 -1)와 다음 커서
     */
    public function purge(string $location, ?string $preset = null, ?string $cursor = null, ?float $timeBudget = null, ?string $source = null, ?string $scope = null): array
    {
        $budget = $timeBudget ?? $this->timeBudget((float) config('core.thumbnail.purge_time_budget', 10));
        $startedAt = microtime(true);

        if ($cursor === null) {
            // 원천·범위 인자는 뒤에 덧붙인다 — 위치·규격만 받던 기존 리스너가 그대로 돈다
            HookManager::doAction('core.thumbnail.before_purge', $location, $preset, $source, $scope);
        }

        if ($source !== null) {
            $result = $this->purgeSource($source, $scope, $preset, $cursor, $budget, $startedAt);
            $this->cache->forget($this->statsCacheKey());

            return $result;
        }

        $kinds = $location === self::LOCATION_ALL ? self::LOCATIONS : [$location];
        [$index, $after] = $this->parsePurgeCursor($cursor, count($kinds));

        $result = $this->purgeBuffer->batch(function () use ($kinds, $preset, $index, $after, $budget, $startedAt) {
            $deleted = [];
            $next = null;

            for ($i = $index; $i < count($kinds); $i++) {
                $elapsed = microtime(true) - $startedAt;

                // 앞 위치에서 예산을 다 썼으면 다음 위치는 다음 걸음에 처음부터
                if ($i > $index && $elapsed >= $budget) {
                    $next = $i.':';
                    break;
                }

                $step = $this->store->purgeLocationStep($kinds[$i], $preset, $i === $index ? $after : null, max(0.0, $budget - $elapsed));
                $deleted[$kinds[$i]] = $step['deleted'];

                if ($step['next_cursor'] !== null) {
                    $next = $i.':'.rtrim(strtr(base64_encode($step['next_cursor']), '+/', '-_'), '=');
                    break;
                }
            }

            return ['deleted' => $deleted, 'next_cursor' => $next];
        });

        $this->cache->forget($this->statsCacheKey());

        return $result;
    }

    /**
     * 원천(·범위·규격)의 썸네일을 한 걸음 지웁니다 — 썸네일 디스크(공개·권한, 같으면 하나)를 차례로 걷는다.
     *
     * 커서는 위치 비우기와 같은 `{디스크 순번}:{마지막으로 본 파생본 키의 base64url}` 이다. 응답의 `deleted` 는
     * 원천 키 하나에 이번 걸음에 지운 개수를 싣는다.
     *
     * @param  string  $source  제공자 키 또는 ThumbnailStore::UNCLASSIFIED_SOURCE
     * @param  string|null  $scope  범위 키
     * @param  string|null  $preset  규격 이름
     * @param  string|null  $cursor  이전 걸음의 next_cursor
     * @param  float  $budget  시간 예산(초)
     * @param  float  $startedAt  시작 시각(microtime)
     * @return array{deleted: array<string, int>, next_cursor: ?string} 지운 수와 다음 커서
     */
    private function purgeSource(string $source, ?string $scope, ?string $preset, ?string $cursor, float $budget, float $startedAt): array
    {
        $disks = $this->store->thumbnailDisks();
        [$index, $after] = $this->parsePurgeCursor($cursor, count($disks));

        return $this->purgeBuffer->batch(function () use ($disks, $source, $scope, $preset, $index, $after, $budget, $startedAt) {
            $deleted = 0;
            $next = null;

            for ($i = $index; $i < count($disks); $i++) {
                $elapsed = microtime(true) - $startedAt;

                if ($i > $index && $elapsed >= $budget) {
                    $next = $i.':';
                    break;
                }

                $step = $this->store->purgeSourceStep($disks[$i], $source, $scope, $preset, $i === $index ? $after : null, max(0.0, $budget - $elapsed));
                $deleted += $step['deleted'];

                if ($step['next_cursor'] !== null) {
                    $next = $i.':'.rtrim(strtr(base64_encode($step['next_cursor']), '+/', '-_'), '=');
                    break;
                }
            }

            return ['deleted' => [$source => $deleted], 'next_cursor' => $next];
        });
    }

    /**
     * 원천이 범위를 나눠 지울 수 있는지(범위 계약 구현 여부) — 요청 검증이 씁니다.
     *
     * @param  string  $source  제공자 키
     * @return bool 범위 계약을 구현했으면 true
     */
    public function isScopedSource(string $source): bool
    {
        return ($this->providers->all()[$source] ?? null) instanceof ScopedThumbnailSourceProvider;
    }

    /**
     * 범위를 나눌 수 있는 원천의 범위 목록 — 원천이 범위 계약을 구현하지 않으면 빈 목록.
     *
     * @param  string  $source  제공자 키
     * @param  string|null  $search  검색어
     * @return list<array{key: string, label: string}> 범위 목록 (최대 50개)
     */
    public function scopes(string $source, ?string $search = null): array
    {
        $provider = $this->providers->all()[$source] ?? null;

        if (! $provider instanceof ScopedThumbnailSourceProvider) {
            return [];
        }

        return array_values(array_slice($provider->scopes($search !== '' ? $search : null, self::SCOPES_LIMIT), 0, self::SCOPES_LIMIT));
    }

    /**
     * 비우기 확인 모달의 예상 개수·용량 — 위치만 고르면 사용량 캐시를, 원천을 고르면 파생본을 세어 낸다.
     *
     * 원격 썸네일 디스크는 세지 않는다(`remote: true`, 개수 null).
     *
     * @param  string  $location  public·gated·all
     * @param  string|null  $preset  규격 이름
     * @param  string|null  $source  제공자 키 또는 「분류 안 됨」
     * @param  string|null  $scope  범위 키
     * @return array{count: ?int, bytes: ?int, remote: bool} 예상 값
     */
    public function estimate(string $location, ?string $preset = null, ?string $source = null, ?string $scope = null): array
    {
        if ($source !== null) {
            $stats = $this->store->statsForScope($source, $scope, $preset);

            return ['count' => $stats['count'] ?? null, 'bytes' => $stats['bytes'] ?? null, 'remote' => $stats === null];
        }

        $kinds = $location === self::LOCATION_ALL ? self::LOCATIONS : [$location];
        $count = 0;
        $bytes = 0;

        foreach ($this->stats()['locations'] as $stats) {
            if (! in_array($stats['kind'], $kinds, true)) {
                continue;
            }

            if ($stats['remote'] || $stats['count'] === null) {
                return ['count' => null, 'bytes' => null, 'remote' => true];
            }

            // 규격 하나만 지우면 그 규격의 개수와 용량 — 사용량 훑기가 규격별로 함께 더해 둔 값이다
            if ($preset !== null) {
                $count += (int) ($stats['by_preset'][$preset] ?? 0);
                $bytes = $bytes === null || ! is_array($stats['bytes_by_preset'] ?? null)
                    ? null
                    : $bytes + (int) ($stats['bytes_by_preset'][$preset] ?? 0);

                continue;
            }

            $count += (int) $stats['count'];
            $bytes = $bytes === null ? null : $bytes + (int) $stats['bytes'];
        }

        return ['count' => $count, 'bytes' => $bytes, 'remote' => false];
    }

    /**
     * 비우기 커서를 위치 순번과 마지막으로 본 파생본 키로 나눕니다 — 형식이 틀리면 처음부터(비우기는 다시 걸어도 같다).
     *
     * @param  string|null  $cursor  커서
     * @param  int  $locations  위치 수
     * @return array{0: int, 1: ?string} [위치 순번, 파생본 키]
     */
    private function parsePurgeCursor(?string $cursor, int $locations): array
    {
        if ($cursor === null || preg_match('/^(\d):([A-Za-z0-9_-]*)$/', $cursor, $matches) !== 1 || (int) $matches[1] >= $locations) {
            return [0, null];
        }

        $decoded = $matches[2] === '' ? null : base64_decode(strtr($matches[2], '-_', '+/'), true);

        return [(int) $matches[1], is_string($decoded) && $decoded !== '' ? $decoded : null];
    }

    /**
     * 「기존 이미지 썸네일 만들기」 한 번분을 처리합니다. 화면은 `next_cursor` 가 null 이 될 때까지 부른다.
     *
     * @param  string|null  $cursor  이전 호출의 next_cursor (처음이면 null)
     * @param  list<string>  $sources  원본 제공자 키 (빈 목록이면 전부)
     * @param  list<string>  $presets  규격 이름 (빈 목록이면 사용 중인 규격 전부)
     * @return array{processed: int, generated: int, next_cursor: ?string, total: int} 진행 결과
     */
    public function pregenerate(?string $cursor, array $sources, array $presets): array
    {
        $result = $this->pregenerator->batch(
            $cursor,
            $sources,
            $presets,
            max(1, (int) config('core.thumbnail.pregenerate_batch', 20)),
            timeBudget: $this->timeBudget((float) config('core.thumbnail.pregenerate_time_budget', 15))
        );

        $this->cache->forget($this->statsCacheKey());

        return $result;
    }

    /**
     * 사용량 캐시 키 — 저장 위치별 디스크 이름을 넣는다.
     *
     * @return string 캐시 키
     */
    private function statsCacheKey(): string
    {
        // v3 — 위치별 값에 규격별 용량(bytes_by_preset)이 더해졌다(v2: 원천별 집계). 옛 모양의 캐시를 읽지 않게 키를 바꾼다.
        return 'thumbnail.stats.v3.'.md5(implode('|', array_map($this->store->diskForKind(...), self::LOCATIONS)));
    }

    /**
     * 요청 하나에 쓸 시간 예산(초) — 서버의 `max_execution_time` 이 더 짧으면 그 절반.
     *
     * @param  float  $configured  설정된 예산(초)
     * @return float 시간 예산
     */
    private function timeBudget(float $configured): float
    {
        $budget = max(0.0, $configured);
        $limit = ExecutionEnvironment::hasFunction('ini_get') ? (int) ini_get('max_execution_time') : 0;

        // audit:allow service-config-value-clamp reason: 입력 상한이 아니라 서버 실행 시간과 맞추는 계산이다 — 절반은 원본 하나분의 여유
        return $limit > 0 ? min($budget, $limit / 2) : $budget;
    }

    /**
     * 규격 이름 전부 (꺼진 규격 포함 — 꺼 둔 규격의 파일도 비울 수 있어야 한다)
     *
     * @return list<string> 규격 이름
     */
    public function presetNames(): array
    {
        return array_values(array_map(fn (ThumbnailSpec $spec) => $spec->name, $this->registry->all()));
    }

    /**
     * 원본 제공자 키 전부
     *
     * @return list<string> 키
     */
    public function sourceKeys(): array
    {
        return array_keys($this->providers->all());
    }

    /**
     * 디스크 표시 이름 — 썸네일 전용 디스크는 `thumbnail.disks.*`, 그 밖은 공개 자산 디스크 카탈로그 라벨, 둘 다 없으면 디스크 이름.
     *
     * @param  string  $disk  디스크 이름
     * @return string 표시 이름
     */
    private function diskLabel(string $disk): string
    {
        $key = "thumbnail.disks.{$disk}";

        if (Lang::has($key)) {
            return (string) __($key);
        }

        foreach ($this->drivers->getAvailableDrivers('public_asset') as $driver) {
            if (($driver['id'] ?? null) !== $disk) {
                continue;
            }

            $label = $driver['label'] ?? null;

            if (is_array($label)) {
                $label = LocalizedValue::pick($label);
            }

            if (is_string($label) && $label !== '') {
                return $label;
            }
        }

        return $disk;
    }
}
