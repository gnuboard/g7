<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\PersonalPayment;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsPersonalPayments;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 개인결제 권한(D7) — 관리자 라우트 전량을 라우트 컬렉션에서 파생해 요구 권한이 없는 운영자는 403, 메뉴는 조회 권한을 따른다
 *
 * 시나리오 매니페스트: `tests/scenarios/admin-personal-payment.yaml`
 */
class AdminPersonalPaymentPermissionTest extends ModuleTestCase
{
    use BuildsPersonalPayments;

    private const ACTIONS = ['read', 'update', 'delete', 'refund'];

    /**
     * 설정을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPersonalPaymentSettings();
    }

    /**
     * 개인결제 관리자 라우트와 각 라우트의 요구 권한을 라우트 컬렉션에서 뽑습니다.
     *
     * @return array<int, array{route: RoutingRoute, permission: string}> 라우트·요구 권한
     */
    private function personalPaymentAdminRoutes(): array
    {
        $rows = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/modules/sirsoft-ecommerce/admin/') || ! str_contains($uri, 'personal-payments')) {
                continue;
            }

            $permissions = [];
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^permission:admin,(.+)$/', $middleware, $m) === 1) {
                    $permissions[] = explode(',', $m[1])[0];
                }
            }

            $this->assertCount(1, $permissions, $uri.' 에 권한 미들웨어가 하나가 아니다');
            $rows[] = ['route' => $route, 'permission' => $permissions[0]];
        }

        return $rows;
    }

    /**
     * 라우트 주소의 자리표시자를 채웁니다.
     *
     * @param  RoutingRoute  $route  라우트
     * @param  string  $paymentNumber  개인결제 번호
     * @param  int  $orderId  주문 ID
     * @return string 요청 주소
     */
    private function urlFor(RoutingRoute $route, string $paymentNumber, int $orderId): string
    {
        return '/'.strtr($route->uri(), ['{paymentNumber}' => $paymentNumber, '{action}' => 'send', '{order}' => (string) $orderId]);
    }

    /**
     * 관리자 개인결제 라우트 전량 — 요구 권한(4종 중 하나)만 빠진 운영자는 403, 다 가진 운영자는 403 이 아니다 (D7)
     *
     * @scenario permission=derived_all_routes
     *
     * @effects personal_payment_every_admin_route_requires_its_permission
     *
     * @return void 반환값 없음
     */
    public function test_every_admin_route_requires_its_permission(): void
    {
        [$payment] = $this->makePersonalPayment();
        $order = Order::factory()->create();
        $rows = $this->personalPaymentAdminRoutes();

        $this->assertGreaterThanOrEqual(20, count($rows), '파생한 개인결제 관리자 라우트 모집단이 비었거나 줄었다');
        $required = array_values(array_unique(array_column($rows, 'permission')));
        $this->assertEqualsCanonicalizing(array_map(fn ($a) => 'sirsoft-ecommerce.personal-payments.'.$a, self::ACTIONS), $required, '권한 4종이 모두 라우트에 걸려 있어야 한다');

        $full = $this->personalPaymentAdmin();
        $checked = 0;

        foreach ($rows as ['route' => $route, 'permission' => $permission]) {
            $action = substr($permission, strlen('sirsoft-ecommerce.personal-payments.'));
            $lacking = $this->personalPaymentAdmin(array_values(array_diff(self::ACTIONS, [$action])));
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $url = $this->urlFor($route, (string) $payment->payment_number, (int) $order->id);

            $this->app['auth']->forgetGuards();
            $this->actingAs($lacking)->json($method, $url)->assertStatus(403);

            $this->app['auth']->forgetGuards();
            $status = $this->actingAs($full)->json($method, $url)->getStatusCode();
            $this->assertNotSame(403, $status, $method.' '.$url.' 는 권한을 다 가진 운영자에게도 403');
            $checked++;
        }

        $this->assertSame(count($rows), $checked);
    }

    /**
     * 메뉴 — 개인결제 메뉴는 personal-payments.read 를 요구하고, 그 권한은 모듈 권한 선언에 있다 (D7)
     *
     * @scenario permission=menu
     *
     * @effects personal_payment_menu_follows_read_permission
     *
     * @return void 반환값 없음
     */
    public function test_menu_follows_read_permission(): void
    {
        $module = new Module;
        $children = collect($module->getAdminMenus())->flatMap(fn (array $menu) => $menu['children'] ?? []);
        $entry = $children->firstWhere('url', '/admin/ecommerce/personal-payment');

        $this->assertNotNull($entry, '개인결제 메뉴가 없다');
        $this->assertSame('sirsoft-ecommerce.personal-payments.read', $entry['permission']);

        $declared = collect($module->getPermissions()['categories'] ?? [])->firstWhere('identifier', 'personal-payments');
        $this->assertNotNull($declared, '개인결제 권한 분류가 선언되지 않았다');
        $this->assertEqualsCanonicalizing(self::ACTIONS, array_column($declared['permissions'], 'action'));

        // 메뉴가 여는 화면 라우트도 같은 조회 권한을 요구한다
        $routes = json_decode((string) file_get_contents(base_path('modules/_bundled/sirsoft-ecommerce/resources/routes/admin.json')), true);
        $list = collect($routes['routes'] ?? $routes)->firstWhere('path', '*/admin/ecommerce/personal-payment');
        $this->assertSame('sirsoft-ecommerce.personal-payments.read', $list['permission'] ?? null);
    }
}
