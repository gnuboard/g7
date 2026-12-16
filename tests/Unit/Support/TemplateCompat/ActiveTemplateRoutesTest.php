<?php

namespace Tests\Unit\Support\TemplateCompat;

use App\Seo\TemplateRouteResolver;
use App\Support\TemplateCompat\ActiveTemplateRoutes;
use Tests\TestCase;

/**
 * 활성 템플릿에 그 주소의 화면이 있는지 묻는 공용 창구.
 */
class ActiveTemplateRoutesTest extends TestCase
{
    /**
     * 질의 문자열을 떼고 묻고, 같은 물음은 한 번만 계산하며, 비우면 다시 계산한다.
     *
     * @scenario case=active_routes
     *
     * @effects active_route_lookup_is_memoized
     *
     * @return void 반환값 없음
     */
    public function test_asks_once_per_path(): void
    {
        $asked = [];
        $resolver = $this->createMock(TemplateRouteResolver::class);
        $resolver->method('routeExists')->willReturnCallback(static function (string $path, string $type) use (&$asked): bool {
            $asked[] = $type.$path;

            return $path === '/mypage';
        });
        $routes = new ActiveTemplateRoutes($resolver);

        $this->assertFalse($routes->has('/unsubscribe?u=1&sig=x'));
        $this->assertFalse($routes->has('/unsubscribe'));
        $this->assertTrue($routes->has('/mypage#top'));
        $this->assertFalse($routes->has('/unsubscribe', 'admin'));
        $this->assertSame(['user/unsubscribe', 'user/mypage', 'admin/unsubscribe'], $asked);

        $routes->flush();
        $routes->has('/unsubscribe');
        $this->assertCount(4, $asked);
    }

    /**
     * 주어진 라우트 목록에서는 매개변수·표현식 경로를 서빙과 같은 규칙으로 맞춘다.
     *
     * @scenario case=active_routes
     *
     * @effects route_list_lookup_uses_serving_rules
     *
     * @return void 반환값 없음
     */
    public function test_matches_given_routes_like_serving(): void
    {
        $routes = app(ActiveTemplateRoutes::class);
        $list = [
            ['path' => '/mypage/claims/:claim_number', 'layout' => 'a', 'auth_required' => true],
            ['path' => '*/boards', 'layout' => 'b'],
        ];

        $this->assertTrue($routes->hasIn($list, '/mypage/claims/7?x=1'), '로그인이 필요한 화면도 있는 화면이다');
        $this->assertFalse($routes->hasIn($list, '/mypage/claims'));
        $this->assertFalse($routes->hasIn([], '/mypage/claims/7'));
    }

    /**
     * 요청(작업)마다 새로 만들어진다 — 상주 프로세스에서 템플릿을 바꾼 뒤 옛 판정이 남지 않는다.
     *
     * @scenario case=active_routes
     *
     * @effects active_route_lookup_is_memoized
     *
     * @return void 반환값 없음
     */
    public function test_is_scoped_per_request(): void
    {
        $first = app(ActiveTemplateRoutes::class);
        $this->assertSame($first, app(ActiveTemplateRoutes::class));

        app()->forgetScopedInstances();
        $this->assertNotSame($first, app(ActiveTemplateRoutes::class));
    }
}
