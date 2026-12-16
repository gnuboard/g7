<?php

namespace App\Support\TemplateCompat;

use App\Seo\TemplateRouteResolver;

/**
 * 활성 템플릿에 그 주소의 화면이 있는지 묻는 공용 창구.
 *
 * 서버가 메일·알림에 싣는 화면 주소(`/unsubscribe` 등)가 옛 템플릿에는 없을 수 있다. 확장은 이 판정으로 자기 대체 화면을 낼지
 * 정한다. 판정은 미등록 주소의 404 판정({@see TemplateRouteResolver::routeExists()})과 같은 것이라 「있다고 했는데 열면 404」가 없다.
 * 결과는 요청(큐 작업) 안에서 기억한다 — 광고 메일 발송처럼 회원마다 되묻는 자리에서 라우트를 매번 병합하지 않는다.
 */
class ActiveTemplateRoutes
{
    /**
     * 판정 기억 (`{종류}|{경로}` → 결과).
     *
     * @var array<string, bool>
     */
    private array $known = [];

    /**
     * @param  TemplateRouteResolver  $resolver  활성 템플릿 라우트 판정
     */
    public function __construct(private readonly TemplateRouteResolver $resolver) {}

    /**
     * 활성 템플릿에 그 주소의 라우트가 있는지 봅니다.
     *
     * @param  string  $path  화면 경로 (질의 문자열은 무시한다)
     * @param  string  $type  템플릿 종류 (`user`|`admin`)
     * @return bool 있으면 true (활성 템플릿을 읽지 못하면 true — 대체 화면으로 돌리지 않는다)
     */
    public function has(string $path, string $type = 'user'): bool
    {
        $path = self::pathOf($path);

        return $this->known[$type.'|'.$path] ??= $this->resolver->routeExists($path, $type);
    }

    /**
     * 주어진 라우트 목록에 그 주소가 있는지 봅니다 — 꺼진 템플릿처럼 병합 라우트가 없는 대상의 점검용.
     *
     * @param  array<int, array<string, mixed>>  $routes  라우트 항목 목록 (`routes.json` 의 `routes`)
     * @param  string  $path  화면 경로 (질의 문자열은 무시한다)
     * @return bool 있으면 true
     */
    public function hasIn(array $routes, string $path): bool
    {
        return $this->resolver->pathMatchesRoutes($routes, self::pathOf($path));
    }

    /**
     * 기억한 판정을 비웁니다 (템플릿을 바꾼 직후).
     *
     * @return void 반환값 없음
     */
    public function flush(): void
    {
        $this->known = [];
    }

    /**
     * 질의 문자열을 뗀 경로를 돌려줍니다.
     *
     * @param  string  $path  경로
     * @return string 질의 없는 경로
     */
    private static function pathOf(string $path): string
    {
        return (string) strtok($path, '?#') ?: '/';
    }
}
