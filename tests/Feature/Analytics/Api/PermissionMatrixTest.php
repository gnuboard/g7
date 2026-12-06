<?php

namespace Tests\Feature\Analytics\Api;

use App\Models\Analytics\AnalyticsArchiveRun;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

/**
 * 권한 매트릭스 — 권한 셋이 실제로 갈리는지.
 *
 * 화면은 권한이 없는 메뉴를 숨기지만, 그것은 게이트가 아니다. 주소를 직접 치는 경로가
 * 남으므로 실질 차단은 라우트 미들웨어이고, 여기서 그 갈림을 전수로 잠근다.
 */
class PermissionMatrixTest extends AnalyticsApiTestCase
{
    /**
     * 통계 관리자 라우트 전량을 등록부에서 파생합니다 — 401 축의 모집단입니다.
     *
     * 종전에는 `readEndpoints` 11경로를 손으로 적어 401 축의 유일한 모집단으로 썼습니다.
     * 실측으로 조회 권한 GET 라우트가 **15개**였고 `archive-runs/{run}`·`referrer-urls`·
     * `registered`·`reports/{report}/labels/count` 넷이 그 목록에 없어, 인증 없이 열리는
     * 라우트가 생겨도 이 시험이 잡지 못하는 상태였습니다.
     *
     * 실행 이력 경로 인자는 실재 행이어야 합니다 — 모델 바인딩이 인증보다 먼저 돌아
     * 없는 id 면 401 대신 404 가 옵니다.
     *
     * @param  string  $runId  실행 이력 경로 인자 (실재 행의 id)
     * @return array<int, array{0: string, 1: string}> 메서드와 경로
     */
    private function everyAdminRoute(string $runId): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin/analytics/')) {
                continue;
            }

            // 경로 인자를 치환하지 않으면 라우팅 자체가 404 를 낸다. 실행 이력은 **실재 행**이어야
            // 한다 — 모델 바인딩이 인증보다 먼저 돌아 없는 id 면 401 대신 404 가 온다.
            $uri = '/'.strtr($route->uri(), [
                '{run}' => $runId,
                '{report}' => 'page_url',
                '{visitorKey}' => str_repeat('a', 32),
            ]);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = [strtolower($method), $uri];
            }
        }

        return $routes;
    }

    /**
     * 조회 권한으로 **200** 이 나와야 하는 경로 목록입니다.
     *
     * 이 목록은 손으로 적습니다 — 질의 인자(`?label=`)가 있어야 200 이 되는 라우트가 있어
     * 등록부 파생만으로는 `assertOk` 를 걸 수 없습니다. 대신 아래
     * `test_every_read_route_is_covered_by_the_ok_list` 가 **파생한 조회 라우트 전량이 이
     * 목록에 들어 있는지**를 재서, 새 조회 라우트가 조용히 빠지지 않게 합니다.
     *
     * @return array<int, array{0: string, 1: string}> 메서드와 경로
     */
    private function readEndpoints(): array
    {
        return [
            ['get', '/api/admin/analytics/overview'],
            ['get', '/api/admin/analytics/series'],
            ['get', '/api/admin/analytics/patterns'],
            ['get', '/api/admin/analytics/bots'],
            ['get', '/api/admin/analytics/realtime'],
            ['get', '/api/admin/analytics/diagnostics'],
            ['get', '/api/admin/analytics/collect-failures'],
            ['get', '/api/admin/analytics/archive-runs'],
            ['get', '/api/admin/analytics/data'],
            ['get', '/api/admin/analytics/reports/page_url'],
            ['get', '/api/admin/analytics/reports/page_url/series?label=example.test/'],
            ['get', '/api/admin/analytics/referrer-urls?host=example.test'],
            ['get', '/api/admin/analytics/registered'],
            // 라벨 건수는 검색어 차원만 받는다(다른 차원은 422 가 정상이다 — 지울 라벨이 아니다).
            ['get', '/api/admin/analytics/reports/site_search/labels/count?labels[]=example'],
        ];
    }

    /**
     * 로그인하지 않으면 전부 막히는지 확인합니다.
     *
     * @return void 없음
     *
     * @scenario endpoint=overview, role=none
     *
     * @effects unauthenticated_requests_are_rejected
     */
    public function test_unauthenticated_requests_are_rejected(): void
    {
        $run = AnalyticsArchiveRun::factory()->create();
        $routes = $this->everyAdminRoute((string) $run->id);

        $this->assertGreaterThanOrEqual(30,
            count($routes),
            '통계 관리자 라우트 모집단이 줄었다 — 파생이 깨졌는지 본다', );

        foreach ($routes as [$method, $path]) {
            $status = $this->{$method.'Json'}($path)->status();

            $this->assertSame(401,
                $status,
                "{$method} {$path}: 인증 없이 401 이 아니라 {$status} 다", );
        }
    }

    /**
     * 파생한 조회 라우트가 전부 200 목록에 들어 있는지 확인합니다.
     *
     * 이것이 없으면 새 조회 라우트가 손으로 적은 목록에 들지 않아도 아무 시험이 red 가 되지
     * 않습니다 — 실제로 조회 GET 라우트 15개 가운데 4개가 그렇게 빠져 있었습니다.
     *
     * @return void 없음
     *
     * @scenario endpoint=overview, role=read
     *
     * @effects every_admin_route_is_gated_by_exactly_its_permission
     */
    public function test_every_read_route_is_covered_by_the_ok_list(): void
    {
        // 치환값이 아니라 **라우트 패턴**으로 비교한다 — 같은 라우트를 `{report}` 자리에 어떤
        // 차원으로 불러야 200 이 되는지는 라우트마다 달라서(라벨 건수는 검색어 차원만 받는다)
        // 치환값을 맞추려면 그 규칙을 여기 복제해야 한다.
        $toPattern = static fn (string $path): string => preg_replace(['#/reports/[^/?]+#', '#/archive-runs/[^/?]+#', '#/visitors/[^/?]+#'],
            ['/reports/{report}', '/archive-runs/{run}', '/visitors/{visitorKey}'],
            explode('?', $path)[0], ) ?? $path;

        $listed = [];

        foreach ($this->readEndpoints() as [$method, $path]) {
            $listed[] = strtolower($method).' '.$toPattern($path);
        }

        $derived = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin/analytics/')) {
                continue;
            }

            $permission = '';

            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/:admin,core\.analytics\.(\w+)$/', $middleware, $m) === 1) {
                    $permission = $m[1];
                }
            }

            if ($permission !== 'read' || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $derived[] = 'get /'.$route->uri();
        }

        $this->assertGreaterThanOrEqual(15,
            count($derived),
            '조회 권한 GET 라우트를 하나도 파생하지 못했다 — 아래 단언이 조용히 통과한다', );

        // 실행 이력 상세(`archive-runs/{run}`)는 실재 행이 있어야 200 이라 200 목록이 아니라
        // 파생 격자(`test_every_route_opens_only_for_its_permission`)가 담당한다.
        $missing = array_values(array_diff(array_filter($derived, static fn (string $uri): bool => ! str_contains($uri, '{run}')),
            $listed, ));

        $this->assertSame([],
            $missing,
            '조회 라우트가 200 목록에 없다 — 더하거나, 질의 인자가 필요하면 그 형태로 적는다: '
            .implode(', ', $missing), );
    }

    /**
     * 조회 권한만 있으면 조회 경로가 열리는지 확인합니다.
     *
     * @return void 없음
     *
     * @scenario endpoint=overview, role=read
     *
     * @effects read_permission_cannot_reach_update_endpoints
     */
    public function test_read_permission_opens_the_read_endpoints(): void
    {
        $admin = $this->readAdmin();

        foreach ($this->readEndpoints() as [$method, $path]) {
            $this->actingAs($admin)->{$method.'Json'}($path)->assertOk();
        }
    }

    /**
     * 조회 권한으로는 상태를 바꾸지 못하는지 확인합니다.
     *
     * @return void 없음
     *
     * @scenario endpoint=settings, role=read
     *
     * @effects read_permission_cannot_reach_update_endpoints
     */
    public function test_read_permission_cannot_change_state(): void
    {
        $admin = $this->readAdmin();

        $this->actingAs($admin)->getJson('/api/admin/analytics/settings')->assertStatus(403);
        $this->actingAs($admin)->putJson('/api/admin/analytics/settings', ['retention_days' => 30])->assertStatus(403);
        $this->actingAs($admin)->deleteJson('/api/admin/analytics/data', ['confirm' => true])->assertStatus(403);
        $this->actingAs($admin)->postJson('/api/admin/analytics/archive-runs', ['run_type' => 'hour'])->assertStatus(403);
        $this->actingAs($admin)->postJson('/api/admin/analytics/cloud-ranges/refresh')->assertStatus(403);
        $this->actingAs($admin)->postJson('/api/admin/analytics/opt-out')->assertStatus(403);
    }

    /**
     * 조회 권한으로는 개별 방문자를 보지 못하는지 확인합니다.
     *
     * @return void 없음
     *
     * @scenario endpoint=privacy_subjects, role=read
     *
     * @effects read_permission_cannot_reach_privacy_endpoints
     */
    public function test_read_permission_cannot_reach_visitor_records(): void
    {
        $admin = $this->readAdmin();

        $this->actingAs($admin)->getJson('/api/admin/analytics/visitors?user_id=1')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/admin/analytics/privacy/subjects?user_id=1')->assertStatus(403);
        $this->actingAs($admin)
            ->postJson('/api/admin/analytics/privacy/subjects/export', ['user_id' => 1])
            ->assertStatus(403);
        $this->actingAs($admin)
            ->deleteJson('/api/admin/analytics/privacy/subjects', ['user_id' => 1, 'confirm' => true])
            ->assertStatus(403);
    }

    /**
     * 설정 권한으로 설정을 저장할 수 있는지 확인합니다.
     *
     * @return void 없음
     *
     * @scenario endpoint=settings, role=update
     *
     * @effects update_permission_can_save_settings
     */
    public function test_update_permission_can_save_settings(): void
    {
        $this->actingAs($this->updateAdmin())
            ->putJson('/api/admin/analytics/settings', ['retention_days' => 30])
            ->assertOk();
    }

    /**
     * 개인정보 권한으로 방문자 기록을 볼 수 있는지 확인합니다.
     *
     * @return void 없음
     *
     * @scenario endpoint=privacy_subjects, role=privacy
     *
     * @effects privacy_permission_can_read_visitor_profiles
     */
    public function test_privacy_permission_can_read_visitor_profiles(): void
    {
        $this->visit(['user_id' => 55]);

        $this->actingAs($this->privacyAdmin())
            ->getJson('/api/admin/analytics/visitors?user_id=55')
            ->assertOk();
    }

    /**
     * 통계 관리자 라우트마다 선언한 권한 하나로만 열리고, 다른 권한으로는 403 이다.
     *
     * 손으로 적은 경로 목록은 새 라우트가 붙어도 늘지 않는다. 라우트 등록부에서 모집단을 파생하고
     * (라우트 × 권한 셋) 격자를 전부 돈다 — 권한 미들웨어가 빠진 라우트도 여기서 걸린다.
     *
     * @scenario endpoint=overview, role=read
     *
     * @effects every_admin_route_is_gated_by_exactly_its_permission
     *
     * @return void 없음
     */
    public function test_every_route_opens_only_for_its_permission(): void
    {
        Http::fake();

        $run = AnalyticsArchiveRun::factory()->create();
        $routes = $this->analyticsRoutes((string) $run->id);

        // 하한은 **지금 등록된 수**로 둔다 — 모집단이 비지 않았는지만 보려고 느슨하게 두면,
        // 라우트가 그 차이만큼 사라져도 초록으로 지나간다(이 라벨 삭제·건수 2개를 더해
        // 30 이 됐는데 하한은 27 이어서 3개가 사라져도 통과하는 상태였다 — 13차 검증).
        // 라우트를 더하거나 뺄 때 이 수도 함께 고친다.
        $this->assertGreaterThanOrEqual(30, count($routes), '통계 관리자 라우트 모집단이 줄었다 — 파생이 깨졌는지 본다');

        $admins = [];

        foreach (['read', 'update', 'privacy'] as $permission) {
            $admins[$permission] = $this->adminWith(['core.analytics.'.$permission]);
        }

        foreach ($routes as [$method, $uri, $permission]) {
            $this->assertArrayHasKey($permission, $admins, "{$method} {$uri}: 통계 권한 게이트가 없다");

            // 치환하지 못한 경로 인자가 남아 있으면 모델 바인딩이 권한보다 먼저 404 를 내고, 아래
            // 「열려야 한다」가 그 404 를 열림으로 읽어 조용히 통과한다 — 치환 표에 없는 새 인자명이
            // 붙은 라우트가 그렇게 검사 밖에 남는다.
            $this->assertDoesNotMatchRegularExpression('/\{\w+\??\}/',
                $uri,
                "{$method} {$uri}: 경로 인자를 치환하지 못했다 — analyticsRoutes 치환 표에 그 인자를 더한다", );

            foreach ($admins as $held => $admin) {
                $status = $this->actingAs($admin)->json($method, $uri)->status();

                if ($held === $permission) {
                    $this->assertNotContains($status,
                        [401, 403, 404],
                        "{$method} {$uri}: {$held} 권한으로 열려야 한다 — 받은 코드 {$status}", );
                } else {
                    $this->assertSame(403, $status, "{$method} {$uri}: {$held} 권한으로는 막혀야 한다");
                }
            }
        }
    }

    /**
     * 등록된 통계 관리자 라우트와 그 권한을 모읍니다.
     *
     * @param  string  $runId  실행 이력 경로 인자 (모델 바인딩이 권한보다 먼저 404 를 내지 않게 실재 행)
     * @return array<int, array{0: string, 1: string, 2: string}> [메서드, 경로, 권한 이름(read·update·privacy)]
     */
    private function analyticsRoutes(string $runId): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin/analytics/')) {
                continue;
            }

            $permission = '';

            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/:admin,core\.analytics\.(\w+)$/', $middleware, $m) === 1) {
                    $permission = $m[1];
                }
            }

            $uri = '/'.strtr($route->uri(), ['{run}' => $runId, '{report}' => 'page_url', '{visitorKey}' => str_repeat('a', 32)]);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = [$method, $uri, $permission];
            }
        }

        return $routes;
    }
}
