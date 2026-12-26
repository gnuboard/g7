<?php

namespace Tests\Unit\Support\TemplateCompat;

use App\Support\TemplateCompat\ApiPathMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 레이아웃이 부르는 주소를 라우트와 대조하는 규칙.
 *
 * 느슨하면(동적 값이 고정 라우트에 붙으면) 사라진 주소를 놓치고, 빡빡하면 멀쩡한 화면을 오류로 알린다. 두 방향을 함께 잠근다.
 */
class ApiPathMatcherTest extends TestCase
{
    /**
     * 주소 값에서 비교용 경로를 뽑는 사례.
     *
     * @return array<string, array{0: string, 1: array<int, string>}> 값, 기대 경로
     */
    public static function extractProvider(): array
    {
        return [
            '고정 주소' => ['/api/users', ['/api/users']],
            '질의 문자열 제거' => ['/api/users?page={{query.page}}&q=1', ['/api/users']],
            '표현식 한 세그먼트' => ['/api/boards/{{route.slug}}/posts', ['/api/boards/*/posts']],
            '중괄호·콜론 매개변수' => ['/api/a/{id}/b/:slug', ['/api/a/*/b/*']],
            '이어 붙이기' => ["{{'/api/a/' + x + '/b'}}", ['/api/a/*/b']],
            '끝에 붙인 값' => ["{{'/api/a/' + (x ?? 'mail')}}", ['/api/a/*']],
            '삼항은 갈래마다' => ["{{route.id ? '/api/a/' + route.id : '/api/a'}}", ['/api/a/*', '/api/a']],
            '주소 가운데 고정 글자 삼항은 갈래마다' => ["/api/{{g === 'x' ? 'guest' : 'user'}}/orders/{{route.id}}/statement", ['/api/guest/orders/*/statement', '/api/user/orders/*/statement']],
            '한쪽만 고정 글자인 삼항은 동적 값' => ["/api/a/{{x ? 'mine' : route.id}}/b", ['/api/a/*/b']],
            '템플릿 리터럴' => ['{{`/api/a/${x.y}/b`}}', ['/api/a/*/b']],
            '질의 문자열을 덧붙이는 식' => ["/api/a{{q ? '?q=' + q : ''}}", ['/api/a']],
            '여러 세그먼트가 될 수 있는 값' => ["/api/a/{{x ?? 'b/c'}}", ['/api/a/**']],
            '주소가 아닌 값' => ['{{_global.name}}', []],
            '절대 주소' => ['https://example.com/api/a/1', ['/api/a/1']],
        ];
    }

    /**
     * 값 하나에서 정규화한 경로를 모은다.
     *
     * @param  string  $value  레이아웃 값
     * @param  array<int, string>  $expected  기대 경로
     *
     * @scenario case=api_path
     *
     * @effects api_paths_are_normalized
     *
     * @return void 반환값 없음
     */
    #[DataProvider('extractProvider')]
    public function test_extracts_and_normalizes(string $value, array $expected): void
    {
        $this->assertSame($expected, array_map(ApiPathMatcher::normalize(...), ApiPathMatcher::extract($value)));
    }

    /**
     * 호출과 라우트의 대조 사례.
     *
     * @return array<string, array{0: string, 1: string, 2: bool}> 호출, 라우트, 기대
     */
    public static function matchProvider(): array
    {
        return [
            '같은 글자' => ['/api/a/b', '/api/a/b', true],
            '고정 값이 매개변수에' => ['/api/a/7', '/api/a/*', true],
            '동적 값이 매개변수에' => ['/api/a/*', '/api/a/*', true],
            '동적 값은 고정 글자에 붙지 않는다' => ['/api/a/*', '/api/a/bulk', false],
            '세그먼트 수가 다르다' => ['/api/a', '/api/a/*', false],
            '라우트의 나머지 전부' => ['/api/files/x/y', '/api/files/**', true],
            '나머지 전부도 한 세그먼트는 필요' => ['/api/files', '/api/files/**', false],
            '호출의 여러 세그먼트 값' => ['/api/a/**', '/api/a/b/c', true],
            '다른 주소' => ['/api/a/b', '/api/a/c', false],
        ];
    }

    /**
     * 호출 주소가 라우트와 맞는지 판정한다.
     *
     * @param  string  $call  호출
     * @param  string  $route  라우트
     * @param  bool  $expected  기대
     *
     * @scenario case=api_path
     *
     * @effects dynamic_segment_matches_only_route_parameters
     *
     * @return void 반환값 없음
     */
    #[DataProvider('matchProvider')]
    public function test_matches_routes(string $call, string $route, bool $expected): void
    {
        $this->assertSame($expected, ApiPathMatcher::matches($call, $route));
    }

    /**
     * 메서드와 주소의 삼항은 순서대로 짝짓고, 갈래 수가 다르면 조합 전부다.
     *
     * @scenario case=api_path
     *
     * @effects method_and_path_branches_are_paired
     *
     * @return void 반환값 없음
     */
    public function test_pairs_method_and_path_branches(): void
    {
        $this->assertNull(ApiPathMatcher::methods(null));
        $this->assertSame(['POST'], ApiPathMatcher::methods('post'));
        $methods = ApiPathMatcher::methods("{{route.id ? 'PUT' : 'POST'}}");
        $this->assertSame(['PUT', 'POST'], $methods);
        $this->assertSame(['*'], ApiPathMatcher::methods('{{_local.method}}'));

        $paths = ApiPathMatcher::extract("{{route.id ? '/api/a/' + route.id : '/api/a'}}");
        $this->assertSame([['method' => 'PUT', 'path' => '/api/a/*'], ['method' => 'POST', 'path' => '/api/a']], ApiPathMatcher::pair($paths, $methods));
        $this->assertCount(2, ApiPathMatcher::pair(['/api/a'], ['PUT', 'POST']));
    }
}
