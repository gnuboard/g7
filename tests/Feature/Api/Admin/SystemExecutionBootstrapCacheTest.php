<?php

namespace Tests\Feature\Api\Admin;

use App\Enums\ExtensionOwnerType;
use App\Enums\PermissionType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\BootstrapCacheMarker;
use App\Support\FreshAppBootBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 부팅 캐시 미생성 상태 노출
 *
 * 메모리 여유가 없어 라우트·config 캐시를 굽지 못하면 서버가 표식(`bootstrap/cache/{routes|config}-cache.unavailable`)을
 * 남긴다. 실행 상태 API 와 확장 목록 배너 소스(자동 비활성화 API)가 같은 `bootstrap_cache` 블록으로 그 상태를 싣는다.
 */
class SystemExecutionBootstrapCacheTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 시험마다 바꾼 전역 상태(메모리 한도·예산·잠금 기록·임시 파일)를 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        BootstrapCacheMarker::clear(BootstrapCacheMarker::ROUTES);
        BootstrapCacheMarker::clear(BootstrapCacheMarker::CONFIG);

        parent::tearDown();
    }

    /**
     * 지정 권한만 가진 관리자로 요청합니다.
     *
     * @param  array<int, string>  $permissions  권한 식별자
     * @return static 인증 헤더를 단 테스트
     */
    private function asAdmin(array $permissions): static
    {
        $user = User::factory()->create();

        $ids = [];
        foreach ($permissions as $identifier) {
            $ids[] = Permission::firstOrCreate(['identifier' => $identifier], [
                'name' => json_encode(['ko' => $identifier, 'en' => $identifier]),
                'description' => json_encode(['ko' => $identifier, 'en' => $identifier]),
                'extension_type' => ExtensionOwnerType::Core,
                'extension_identifier' => 'core',
                'type' => PermissionType::Admin,
            ])->id;
        }

        $role = Role::create([
            'identifier' => 'i990_'.uniqid(),
            'name' => json_encode(['ko' => '시험', 'en' => 'Test']),
            'description' => json_encode(['ko' => '시험', 'en' => 'Test']),
            'is_active' => true,
        ]);
        $role->permissions()->sync($ids);

        $admin = Role::firstOrCreate(['identifier' => 'admin'], [
            'name' => json_encode(['ko' => '관리자', 'en' => 'Administrator']),
            'description' => json_encode(['ko' => '관리자', 'en' => 'Administrator']),
            'extension_type' => ExtensionOwnerType::Core,
            'extension_identifier' => 'core',
            'is_active' => true,
        ]);

        $user->roles()->attach($admin->id, ['assigned_at' => now(), 'assigned_by' => null]);
        $user->roles()->attach($role->id, ['assigned_at' => now(), 'assigned_by' => null]);

        return $this->withHeaders([
            'Authorization' => 'Bearer '.$user->fresh()->createToken('t')->plainTextToken,
            'Accept' => 'application/json',
        ]);
    }

    /**
     * 모두 구워졌으면 빈 블록을 싣는다.
     *
     * @scenario case=status_empty_block_when_baked
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function status_carries_an_empty_block_when_every_cache_was_baked(): void
    {
        $response = $this->asAdmin(['core.settings.read'])->getJson('/api/admin/settings/system/status');

        $response->assertOk();
        $response->assertJsonPath('data.bootstrap_cache.unavailable', []);
    }

    /**
     * 굽지 못한 캐시마다 사유와 명령을 싣는다.
     *
     * @scenario case=status_reports_unbaked_cache
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function status_reports_each_unbaked_cache_with_reason_and_command(): void
    {
        BootstrapCacheMarker::mark(BootstrapCacheMarker::ROUTES, 'insufficient_memory');

        $response = $this->asAdmin(['core.settings.read'])->getJson('/api/admin/settings/system/status');

        $response->assertOk();
        $response->assertJsonCount(1, 'data.bootstrap_cache.unavailable');
        $response->assertJsonPath('data.bootstrap_cache.unavailable.0.cache', 'routes');
        $response->assertJsonPath('data.bootstrap_cache.unavailable.0.reason', 'insufficient_memory');
        $response->assertJsonPath('data.bootstrap_cache.unavailable.0.command', PHP_BINARY.' artisan route:cache');
    }

    /**
     * 표식은 그때의 메모리 한도와 목표 한도를 함께 적고, 배너 문구가 쓰는 한도가 응답에 실린다 (계획 §4 G6 ⑤ 표식 JSON `limit`·`target`).
     *
     * 배너의 「메모리 한도(…)를 확보하지 못해」 문구는 이 `limit` 을 넣는다 — 빠지면 운영자가 어느 한도에서 막혔는지 알 수 없다.
     *
     * @scenario case=marker_records_limit_and_target
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function marker_records_the_memory_limit_and_the_raise_target(): void
    {
        BootstrapCacheMarker::mark(BootstrapCacheMarker::ROUTES, 'insufficient_memory');

        $written = json_decode((string) file_get_contents(BootstrapCacheMarker::path(BootstrapCacheMarker::ROUTES)), true);
        $this->assertSame((string) ini_get('memory_limit'), $written['limit'] ?? null, '표식에 그때의 메모리 한도가 없다.');
        $this->assertSame(FreshAppBootBudget::RAISE_TARGET, $written['target'] ?? null, '표식에 목표 한도가 없다.');
        $this->assertSame(FreshAppBootBudget::RAISE_TARGET, BootstrapCacheMarker::read(BootstrapCacheMarker::ROUTES)['target'] ?? null);

        $this->asAdmin(['core.settings.read'])->getJson('/api/admin/settings/system/status')
            ->assertOk()
            ->assertJsonPath('data.bootstrap_cache.unavailable.0.limit', (string) ini_get('memory_limit'));
    }

    /**
     * 확장 목록 배너 소스가 같은 블록을 싣는다.
     *
     * @scenario case=extension_banner_source_carries_block
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function extension_list_banner_source_carries_the_same_block(): void
    {
        BootstrapCacheMarker::mark(BootstrapCacheMarker::CONFIG, 'insufficient_memory');

        $response = $this->asAdmin(['core.modules.activate'])->getJson('/api/admin/extensions/auto-deactivated');

        $response->assertOk();
        $response->assertJsonPath('data.bootstrap_cache.unavailable.0.cache', 'config');
        $response->assertJsonPath('data.bootstrap_cache.unavailable.0.command', PHP_BINARY.' artisan config:cache');
    }

    /**
     * 다시 구우면 표식이 사라진다.
     *
     * @scenario case=marker_cleared_after_bake
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function marker_disappears_once_the_cache_is_baked_again(): void
    {
        BootstrapCacheMarker::mark(BootstrapCacheMarker::ROUTES, 'insufficient_memory');
        BootstrapCacheMarker::clear(BootstrapCacheMarker::ROUTES);

        $this->assertSame([], BootstrapCacheMarker::summary()['unavailable']);
    }

    /**
     * 굽기를 시도했지만 실패해 캐시가 없는 채로 끝나도 경고한다.
     *
     * 메모리 예산이 굽기를 허락해도(같은 프로세스·별도 프로세스) 굽기 자체가 실패할 수 있다(자식이 PHP 를 못 찾음,
     * 512M 에서도 고갈, 임시 파일 없음). 그때 헬퍼는 낡은 캐시를 지우므로 사이트는 비캐시로 느려진다 — 포기(SKIP)와 같은
     * 상태라 같은 경고가 나와야 한다. 굽기가 성공하면 표식을 지운다.
     *
     * @scenario case=marker_on_failed_bake
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function failed_bake_leaves_the_same_warning_and_a_later_success_clears_it(): void
    {
        BootstrapCacheMarker::settle(BootstrapCacheMarker::ROUTES, false);

        $unavailable = BootstrapCacheMarker::summary()['unavailable'];
        $this->assertCount(1, $unavailable, '굽기가 실패해 캐시가 없는데 경고가 없다.');
        $this->assertSame('routes', $unavailable[0]['cache']);
        $this->assertSame('bake_failed', $unavailable[0]['reason']);

        BootstrapCacheMarker::settle(BootstrapCacheMarker::ROUTES, true);

        $this->assertSame([], BootstrapCacheMarker::summary()['unavailable'], '굽기가 성공했는데 경고가 남았다.');
    }

    /**
     * 배너가 안내한 명령을 운영자가 직접 실행하면 경고가 사라진다.
     *
     * 배너는 Laravel 기본 명령(`php artisan route:cache`)을 안내한다 — 그 명령은 표식을 모른다. 표식보다 새 캐시 파일이
     * 있으면 「다시 구워졌다」로 본다. 표식보다 오래된 캐시는 그 근거가 되지 않는다.
     *
     * @scenario case=marker_resolved_by_operator_bake
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function marker_resolves_once_the_operator_runs_the_suggested_command(): void
    {
        $cache = app()->getCachedRoutesPath();
        $existed = is_file($cache);
        $original = $existed ? file_get_contents($cache) : null;

        BootstrapCacheMarker::mark(BootstrapCacheMarker::ROUTES, 'insufficient_memory');

        try {
            // 표식보다 오래된 캐시 — 운영자가 구운 증거가 아니다
            file_put_contents($cache, '<?php return [];');
            touch($cache, time() - 3600);
            clearstatcache(true, $cache);
            $this->assertCount(1, BootstrapCacheMarker::summary()['unavailable'], '표식보다 오래된 캐시를 「다시 구워졌다」로 오판했다.');

            // 운영자가 안내대로 `route:cache` 를 실행 — 표식보다 새 캐시
            touch($cache, time() + 5);
            clearstatcache(true, $cache);
            $this->assertSame([], BootstrapCacheMarker::summary()['unavailable'], '안내한 명령을 실행했는데도 경고가 남는다.');
            $this->assertFileDoesNotExist(BootstrapCacheMarker::path(BootstrapCacheMarker::ROUTES), '해소된 표식이 남아 있다.');
        } finally {
            $existed ? file_put_contents($cache, (string) $original) : @unlink($cache);
        }
    }

    /**
     * 권한이 없으면 블록을 읽을 수 없다.
     *
     * @scenario case=block_permission_gate
     *
     * @effects bootstrap_cache_unavailable_is_reported
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function users_without_activation_or_settings_permission_cannot_read_the_block(): void
    {
        BootstrapCacheMarker::mark(BootstrapCacheMarker::ROUTES, 'insufficient_memory');

        $this->asAdmin(['core.modules.read'])->getJson('/api/admin/extensions/auto-deactivated')->assertForbidden();
        $this->asAdmin(['core.modules.read'])->getJson('/api/admin/settings/system/status')->assertForbidden();
        // 앞 요청이 남긴 인증 헤더·가드 사용자를 비운 뒤 비로그인으로 요청한다
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/extensions/auto-deactivated')->assertUnauthorized();
    }
}
