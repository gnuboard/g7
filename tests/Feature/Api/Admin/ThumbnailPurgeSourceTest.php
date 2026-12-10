<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\ExtensionOwnerType;
use App\Extension\HookManager;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ThumbnailAdminService;
use App\Thumbnails\Contracts\ScopedThumbnailSourceProvider;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 원천별·범위별 썸네일 비우기
 *
 * 썸네일에는 DB 메타가 없고 파생본 키(`thumbnails/{원본 디스크}/{원본 경로}/{규격}_{지문}.{ext}`)가 곧 원천이다.
 * 원천 하나만, 원천 안의 범위(게시판 하나)만, 어느 원천에도 맞지 않는 「분류 안 됨」만 지우는지 잠근다.
 */
class ThumbnailPurgeSourceTest extends TestCase
{
    use DatabaseTransactions;

    /** 범위를 나누는 시험 원천의 파생본 (범위 a·b) */
    private const SCOPED_A = 'thumbnails/attachments/scoped/a/2026/one.png';

    /** @see self::SCOPED_A */
    private const SCOPED_B = 'thumbnails/attachments/scoped/b/2026/two.png';

    /** 코어 첨부(권한) 파생본 */
    private const CORE = 'thumbnails/attachments/2026/11/05/core.png';

    /** 레이아웃 첨부(공개) 파생본 */
    private const LAYOUT = 'thumbnails/attachments/template-layout-attachments/sirsoft-basic/hero.png';

    /** 어느 원천에도 맞지 않는 파생본(꺼진 확장·옛 디스크) */
    private const ORPHAN = 'thumbnails/retired-disk/old/pic.png';

    /** @var \Closure|null 시험 원천 필터 */
    private ?\Closure $providerFilter = null;

    /** @var list<array<int, mixed>> before_purge 훅 인자 */
    private array $beforePurge = [];

    /** @var \Closure|null before_purge 기록기 */
    private ?\Closure $beforeListener = null;

    /** @var list<list<array<string, mixed>>> after_purge 묶음 */
    private array $afterPurge = [];

    /** @var \Closure|null after_purge 기록기 */
    private ?\Closure $afterListener = null;

    /**
     * 가짜 디스크와 범위 원천을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('ko');

        foreach (['attachments', 'thumbnails', 'public'] as $disk) {
            Storage::fake($disk);
        }

        Config::set('attachment.disk', 'attachments');
        Config::set('core.thumbnail.enabled', true);
        Config::set('core.thumbnail.presets', null);
        Config::set('core.thumbnail.disk_public', 'thumbnails');
        Config::set('core.thumbnail.disk_gated', 'thumbnails');

        $this->providerFilter = fn (array $providers) => [...$providers, $this->scopedProvider()];
        HookManager::addFilter('core.thumbnail.filter_source_providers', $this->providerFilter);

        $this->beforeListener = function (...$args): void {
            $this->beforePurge[] = $args;
        };
        HookManager::addAction('core.thumbnail.before_purge', $this->beforeListener);
        $this->afterListener = function (array $items): void {
            $this->afterPurge[] = $items;
        };
        HookManager::addAction('core.thumbnail.after_purge', $this->afterListener);

        cache()->flush();
    }

    /**
     * 건 훅을 걷습니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        HookManager::removeFilter('core.thumbnail.filter_source_providers', $this->providerFilter);
        HookManager::removeAction('core.thumbnail.before_purge', $this->beforeListener);
        HookManager::removeAction('core.thumbnail.after_purge', $this->afterListener);

        parent::tearDown();
    }

    /**
     * 경로 `scoped/{범위}/…` 를 맡는 시험 원천.
     *
     * @return ScopedThumbnailSourceProvider 제공자
     */
    private function scopedProvider(): ScopedThumbnailSourceProvider
    {
        return new class implements ScopedThumbnailSourceProvider
        {
            /** {@inheritDoc} */
            public function key(): string
            {
                return 'test.scoped';
            }

            /** {@inheritDoc} */
            public function label(): string
            {
                return 'thumbnail.sources.core_attachment';
            }

            /** {@inheritDoc} */
            public function gated(): bool
            {
                return true;
            }

            /** {@inheritDoc} */
            public function matches(string $disk, string $path): bool
            {
                return str_starts_with(ltrim($path, '/'), 'scoped/');
            }

            /** {@inheritDoc} */
            public function count(): int
            {
                return 0;
            }

            /** {@inheritDoc} */
            public function chunk(?string $cursor, int $limit): array
            {
                return ['items' => [], 'next' => null];
            }

            /** {@inheritDoc} */
            public function scopes(?string $search, int $limit): array
            {
                return array_values(array_filter(
                    [['key' => 'a', 'label' => 'A 게시판'], ['key' => 'b', 'label' => 'B 게시판']],
                    fn (array $scope) => $search === null || str_contains($scope['label'], $search)
                ));
            }

            /** {@inheritDoc} */
            public function matchesScope(string $disk, string $path, string $scope): bool
            {
                return str_starts_with(ltrim($path, '/'), "scoped/{$scope}/");
            }
        };
    }

    /**
     * 파생본을 심습니다 — 원본 하나에 규격 둘(sm·md).
     *
     * @param  string  $directory  원본의 파생본 디렉터리
     * @param  string  $disk  썸네일 디스크
     * @return void 반환값 없음
     */
    private function plant(string $directory, string $disk = 'thumbnails'): void
    {
        foreach (['sm', 'md'] as $preset) {
            Storage::disk($disk)->put("{$directory}/{$preset}_0123abcd.png", str_repeat('x', 10));
        }
    }

    /**
     * 다섯 원본의 파생본(각 2개, 모두 10개)을 심습니다.
     *
     * @return void 반환값 없음
     */
    private function plantAll(): void
    {
        foreach ([self::SCOPED_A, self::SCOPED_B, self::CORE, self::LAYOUT, self::ORPHAN] as $directory) {
            $this->plant($directory);
        }
    }

    /**
     * 디렉터리의 남은 파일 수.
     *
     * @param  string  $directory  파생본 디렉터리
     * @param  string  $disk  썸네일 디스크
     * @return int 파일 수
     */
    private function left(string $directory, string $disk = 'thumbnails'): int
    {
        return count(Storage::disk($disk)->files($directory));
    }

    /**
     * 비우기를 끝까지 걷습니다(서비스).
     *
     * @param  string  $source  원천
     * @param  string|null  $scope  범위
     * @param  string|null  $preset  규격
     * @param  float|null  $budget  걸음 예산
     * @return array{deleted: int, steps: int} 모두 지운 수와 걸음 수
     */
    private function purgeAll(string $source, ?string $scope = null, ?string $preset = null, ?float $budget = null): array
    {
        $service = app(ThumbnailAdminService::class);
        $cursor = null;
        $deleted = 0;
        $steps = 0;

        do {
            $result = $service->purge('all', $preset, $cursor, $budget, $source, $scope);
            $deleted += $result['deleted'][$source];
            $cursor = $result['next_cursor'];
            $steps++;
        } while ($cursor !== null && $steps < 100);

        return ['deleted' => $deleted, 'steps' => $steps];
    }

    /**
     * 원천 하나만 지우고 다른 원천은 그대로 둔다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=source_only
     *
     * @effects purge_source_deletes_only_that_source
     */
    public function test_purge_source_deletes_only_that_source(): void
    {
        $this->plantAll();

        $this->assertSame(4, $this->purgeAll('test.scoped')['deleted']);

        $this->assertSame(0, $this->left(self::SCOPED_A));
        $this->assertSame(0, $this->left(self::SCOPED_B));
        $this->assertSame(2, $this->left(self::CORE));
        $this->assertSame(2, $this->left(self::LAYOUT));
        $this->assertSame(2, $this->left(self::ORPHAN));
    }

    /**
     * 범위를 주면 그 범위만 지우고 같은 원천의 다른 범위는 보존한다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=scope_only
     *
     * @effects purge_scope_keeps_other_scopes
     */
    public function test_purge_scope_keeps_other_scopes(): void
    {
        $this->plantAll();

        $this->assertSame(2, $this->purgeAll('test.scoped', 'a')['deleted']);

        $this->assertSame(0, $this->left(self::SCOPED_A));
        $this->assertSame(2, $this->left(self::SCOPED_B));
        $this->assertSame(2, $this->left(self::CORE));
    }

    /**
     * 「분류 안 됨」은 어느 원천에도 맞지 않는 파생본만 지운다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=unclassified
     *
     * @effects purge_unclassified_only_orphans
     */
    public function test_purge_unclassified_only_orphans(): void
    {
        $this->plantAll();

        $this->assertSame(2, $this->purgeAll(ThumbnailStore::UNCLASSIFIED_SOURCE)['deleted']);

        $this->assertSame(0, $this->left(self::ORPHAN));
        $this->assertSame(8, count(Storage::disk('thumbnails')->allFiles('thumbnails')));
    }

    /**
     * 규격을 함께 주면 그 규격 파일만 지운다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=preset_combo
     *
     * @effects purge_source_with_preset
     */
    public function test_purge_source_with_preset(): void
    {
        $this->plantAll();

        $this->assertSame(2, $this->purgeAll('test.scoped', null, 'md')['deleted']);

        $this->assertSame(['sm_0123abcd.png'], array_map('basename', Storage::disk('thumbnails')->files(self::SCOPED_A)));
    }

    /**
     * 시간 예산을 넘기면 커서로 이어 걷고, 끝까지 걸으면 모두 지운다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=cursor_resume
     *
     * @effects purge_source_resumes_with_cursor
     */
    public function test_purge_source_resumes_with_cursor(): void
    {
        $this->plantAll();

        $run = $this->purgeAll('test.scoped', null, null, 0.0);

        $this->assertSame(4, $run['deleted']);
        $this->assertGreaterThan(1, $run['steps'], '예산 0 이면 파일 하나마다 멈춘다');
        $this->assertSame(2, $this->left(self::CORE));
    }

    /**
     * 공개·권한이 다른 디스크면 두 디스크를 모두 걷고, 같으면 한 번만 걷는다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=disks
     *
     * @effects purge_source_walks_each_thumbnail_disk_once
     */
    public function test_purge_source_walks_each_thumbnail_disk_once(): void
    {
        $this->assertSame(['thumbnails'], app(ThumbnailStore::class)->thumbnailDisks());

        Config::set('core.thumbnail.disk_public', 'public');
        $this->plant(self::ORPHAN, 'public');
        $this->plant(self::ORPHAN, 'thumbnails');

        $this->assertSame(['public', 'thumbnails'], app(ThumbnailStore::class)->thumbnailDisks());
        $this->assertSame(4, $this->purgeAll(ThumbnailStore::UNCLASSIFIED_SOURCE)['deleted']);
        $this->assertSame(0, $this->left(self::ORPHAN, 'public'));
        $this->assertSame(0, $this->left(self::ORPHAN, 'thumbnails'));
    }

    /**
     * 시작 훅은 원천·범위를 뒤에 덧붙여 받고, 지운 디렉터리는 CDN 무효화 묶음에 실린다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=hooks
     *
     * @effects before_purge_appends_source_scope_and_after_purge_carries_prefixes
     */
    public function test_hooks_receive_source_scope_and_prefixes(): void
    {
        $this->plantAll();

        $this->purgeAll('test.scoped', 'a');

        $this->assertSame(['all', null, 'test.scoped', 'a'], $this->beforePurge[0]);
        $prefixes = array_column(array_merge(...$this->afterPurge), 'prefix');
        $this->assertContains('scoped/a/2026/one.png', $prefixes);
        $this->assertNotContains('scoped/b/2026/two.png', $prefixes);
    }

    /**
     * 원격 썸네일 디스크도 걸어서 지우고, 예상 개수는 세지 않는다(remote).
     *
     * @return void 반환값 없음
     *
     * @scenario case=remote_disk
     *
     * @effects remote_disk_purged_by_walk_and_estimate_is_remote
     */
    public function test_remote_disk_is_walked_and_estimate_is_remote(): void
    {
        $this->plantAll();
        Config::set('filesystems.disks.thumbnails.driver', 's3');

        $estimate = app(ThumbnailAdminService::class)->estimate('all', null, 'test.scoped');
        $this->assertSame(['count' => null, 'bytes' => null, 'remote' => true], $estimate);

        $this->assertSame(4, $this->purgeAll('test.scoped')['deleted']);
    }

    /**
     * 관리자를 만듭니다(admin 역할 + 지정 권한).
     *
     * @param  list<string>  $permissions  권한 식별자
     * @return User 관리자
     */
    private function admin(array $permissions): User
    {
        $user = User::factory()->create();
        $ids = [];

        foreach ($permissions as $identifier) {
            $ids[] = Permission::firstOrCreate(
                ['identifier' => $identifier],
                [
                    'name' => json_encode(['ko' => $identifier, 'en' => $identifier]),
                    'description' => json_encode(['ko' => $identifier, 'en' => $identifier]),
                    'extension_type' => ExtensionOwnerType::Core,
                    'extension_identifier' => 'core',
                    'type' => 'admin',
                ]
            )->id;
        }

        $role = Role::create([
            'identifier' => 'thumb_source_'.uniqid(),
            'name' => json_encode(['ko' => '시험', 'en' => 'Test']),
            'description' => json_encode(['ko' => '시험', 'en' => 'Test']),
            'is_active' => true,
        ]);
        $role->permissions()->sync($ids);
        $adminRole = Role::firstOrCreate(
            ['identifier' => 'admin'],
            [
                'name' => json_encode(['ko' => '관리자', 'en' => 'Administrator']),
                'description' => json_encode(['ko' => '관리자', 'en' => 'Administrator']),
                'extension_type' => ExtensionOwnerType::Core,
                'extension_identifier' => 'core',
                'is_active' => true,
            ]
        );
        $user->roles()->attach($adminRole->id, ['assigned_at' => now(), 'assigned_by' => null]);
        $user->roles()->attach($role->id, ['assigned_at' => now(), 'assigned_by' => null]);

        return $user->fresh();
    }

    /**
     * 토큰 헤더.
     *
     * @param  User  $user  관리자
     * @return array<string, string> 헤더
     */
    private function headers(User $user): array
    {
        app('auth')->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken, 'Accept' => 'application/json'];
    }

    /**
     * 비우기 API 검증 — 범위를 못 나누는 원천의 scope, 원천과 위치 하나의 짝은 422.
     *
     * @return void 반환값 없음
     *
     * @scenario case=api_validation
     *
     * @effects purge_api_rejects_invalid_source_scope_pairs
     */
    public function test_purge_api_rejects_invalid_source_scope_pairs(): void
    {
        $headers = $this->headers($this->admin(['core.settings.read', 'core.settings.update']));

        $this->postJson('/api/admin/thumbnails/purge', ['location' => 'all', 'source' => 'core.attachment', 'scope' => 'x'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['scope']);
        $this->postJson('/api/admin/thumbnails/purge', ['location' => 'public', 'source' => 'test.scoped'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['location']);
        $this->postJson('/api/admin/thumbnails/purge', ['location' => 'all', 'source' => 'no.such'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['source']);
        $this->postJson('/api/admin/thumbnails/purge', ['location' => 'all', 'scope' => 'a'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['scope']);

        $this->plantAll();
        // 원천 키에 점이 있어 경로 표기 대신 배열로 읽는다
        $deleted = $this->postJson('/api/admin/thumbnails/purge', ['location' => 'all', 'source' => 'test.scoped', 'scope' => 'b'], $headers)
            ->assertOk()->json('data.deleted');
        $this->assertSame(2, $deleted['test.scoped']);
        $this->assertSame(0, $this->left(self::SCOPED_B));
    }

    /**
     * 범위 목록·예상 개수 API 와 권한, stats 의 원천별 집계.
     *
     * @return void 반환값 없음
     *
     * @scenario case=api_scopes_estimate
     *
     * @effects scopes_and_estimate_api_with_permissions_and_stats_by_source
     */
    public function test_scopes_estimate_and_stats_by_source(): void
    {
        $this->plantAll();
        $reader = $this->headers($this->admin(['core.settings.read']));

        $this->getJson('/api/admin/thumbnails/scopes?source=test.scoped&q=B', $reader)
            ->assertOk()->assertJsonPath('data.scopes', [['key' => 'b', 'label' => 'B 게시판']]);
        $this->getJson('/api/admin/thumbnails/scopes?source=core.attachment', $reader)
            ->assertOk()->assertJsonPath('data.scopes', []);

        $this->getJson('/api/admin/thumbnails/estimate?location=all&source=test.scoped&scope=a', $reader)
            ->assertOk()->assertJsonPath('data.count', 2)->assertJsonPath('data.bytes', 20)->assertJsonPath('data.remote', false);
        $this->getJson('/api/admin/thumbnails/estimate?location=public', $reader)
            ->assertOk()->assertJsonPath('data.count', 2);

        $stats = $this->getJson('/api/admin/thumbnails/stats', $reader)->assertOk();
        $this->assertSame(4, $stats->json('data.by_source')['test.scoped']['count']);
        $this->assertSame(2, $stats->json('data.by_source')[ThumbnailStore::UNCLASSIFIED_SOURCE]['count']);
        $sources = collect($stats->json('data.sources'))->keyBy('key');
        $this->assertTrue($sources['test.scoped']['scoped']);
        $this->assertFalse($sources['core.attachment']['scoped']);
        $this->assertSame('분류 안 됨 (꺼진 확장, 옛 저장소)', $sources[ThumbnailStore::UNCLASSIFIED_SOURCE]['label']);

        // 읽기만 있으면 비우기는 403, 읽기도 없으면 범위·예상도 403
        $this->postJson('/api/admin/thumbnails/purge', ['location' => 'all', 'source' => 'test.scoped'], $reader)->assertForbidden();
        $none = $this->headers($this->admin(['core.users.read']));
        $this->getJson('/api/admin/thumbnails/scopes?source=test.scoped', $none)->assertForbidden();
        $this->getJson('/api/admin/thumbnails/estimate?location=all', $none)->assertForbidden();
    }

    /**
     * 위치 줄에서 규격 하나만 골라도 예상 값에 용량이 실린다.
     *
     * 확인 창은 「지울 파일: N개 (용량)」을 보인다. 규격을 고르면 용량이 null 이라 「(-)」로 그려졌다 —
     * 사용량을 세는 훑기가 이미 파일마다 크기를 읽으므로 규격별로도 함께 더해 둔다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=api_estimate_location_preset
     *
     * @effects estimate_for_one_preset_of_a_location_carries_bytes
     */
    public function test_estimate_for_one_preset_of_a_location_carries_bytes(): void
    {
        $this->plantAll();
        // 규격마다 크기가 다르게 — 전체를 규격 수로 나눈 어림값이 아니라 그 규격의 합이어야 한다
        Storage::disk('thumbnails')->put(self::CORE.'/md_0123abcd.png', str_repeat('x', 25));
        $reader = $this->headers($this->admin(['core.settings.read']));

        $all = $this->getJson('/api/admin/thumbnails/estimate?location=all', $reader)->assertOk();
        $sm = $this->getJson('/api/admin/thumbnails/estimate?location=all&preset=sm', $reader)->assertOk();
        $md = $this->getJson('/api/admin/thumbnails/estimate?location=all&preset=md', $reader)->assertOk();

        $this->assertSame(5, $sm->json('data.count'));
        $this->assertSame(50, $sm->json('data.bytes'), '규격 하나를 고르면 용량이 비어 확인 창이 「(-)」를 그린다');
        $this->assertSame(5, $md->json('data.count'));
        $this->assertSame(65, $md->json('data.bytes'));
        $this->assertSame($all->json('data.bytes'), $sm->json('data.bytes') + $md->json('data.bytes'));

        $this->getJson('/api/admin/thumbnails/estimate?location=all&preset=lg', $reader)
            ->assertOk()->assertJsonPath('data.count', 0)->assertJsonPath('data.bytes', 0);
    }
}
