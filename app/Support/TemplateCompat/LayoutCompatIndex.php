<?php

namespace App\Support\TemplateCompat;

use App\Support\LayoutMarkup\NodeCompiler;

/**
 * 레이아웃·조각 JSON 을 한 번씩 훑어 호환성 점검에 필요한 사실만 모읍니다.
 *
 * 관리자 템플릿 한 벌의 레이아웃 본문은 합계 10MB 를 넘는다. 점검 항목마다 본문을 다시 읽지 않도록 행이 지나갈 때 이름·주소·id
 * 같은 작은 값만 남기고 본문은 버린다. 부작용 없는 순수 수집기다.
 */
final class LayoutCompatIndex
{
    /** 실제로 부르는 주소가 아닌, 액션이 쓰는 상태 값 키 — `apiEndpoint`·`saveEndpoint` 등 */
    private const ENDPOINT_KEY = '/endpoint$/i';

    /** 업로더 설정의 동작별 메서드 */
    private const UPLOADER_METHODS = ['upload' => 'POST', 'delete' => 'DELETE', 'reorder' => 'PATCH'];

    /** @var array<string, string|null> 레이아웃 이름 → 부모 레이아웃 */
    private array $extends = [];

    /** @var array<string, true> 템플릿 자신의 레이아웃 이름 집합 */
    private array $owned = [];

    /** @var array<string, array<string, true>> 레이아웃 이름 → 노드 id 집합 */
    private array $ids = [];

    /** @var array<string, array<string, array<string, true>>> 확장점 이름 → 레이아웃 → 넘긴 속성 집합(그 레이아웃 안 모든 자리의 교집합) */
    private array $points = [];

    /** @var array<string, array<string, true>> 확장점 이름 → 템플릿이 가진 레이아웃 집합 */
    private array $ownedPoints = [];

    /** @var array<string, array<string, true>> 컴포넌트 이름 → 쓰는 자리 */
    private array $components = [];

    /** @var array<string, array<string, true>> 폐지 핸들러 이름 → 레이아웃 */
    private array $deprecatedHandlers = [];

    /** @var array<string, array<string, true>> `메서드 주소` → 레이아웃 */
    private array $apiCalls = [];

    /** @var array<string, true> 화면 폭 접두 클래스를 쓰는 템플릿 레이아웃 */
    private array $responsiveLayouts = [];

    /** @var array<string, array<string, true>> 템플릿 다국어 키 → 쓰는 자리 (확장 레이아웃·조각만) */
    private array $translationKeys = [];

    /**
     * 레이아웃 행 하나를 훑습니다.
     *
     * @param  string  $name  레이아웃 이름
     * @param  array<string, mixed>  $content  레이아웃 JSON
     * @param  bool  $owned  템플릿 자신의 레이아웃인지 (false 면 켜진 확장의 화면)
     * @return void 반환값 없음
     */
    public function addLayout(string $name, array $content, bool $owned): void
    {
        $this->extends[$name] = is_string($content['extends'] ?? null) ? $content['extends'] : null;
        $this->ids[$name] ??= [];
        if ($owned) {
            $this->owned[$name] = true;
        }
        $this->walk($content, $name, $name, $owned);
    }

    /**
     * 확장 조각 하나가 쓰는 컴포넌트·다국어 키를 훑습니다 (이 템플릿에 붙는 조각만 넘긴다).
     *
     * @param  string  $label  표시용 이름 (`{확장}:{조각}`)
     * @param  array<string, mixed>  $content  조각 JSON
     * @return void 반환값 없음
     */
    public function addFragment(string $label, array $content): void
    {
        $this->walk($content, $label, null, false);
    }

    /**
     * 노드 하나와 그 아래를 훑습니다.
     *
     * @param  array<int|string, mixed>  $node  노드
     * @param  string  $where  표시용 자리 이름
     * @param  string|null  $layout  레이아웃 이름 (조각이면 null)
     * @param  bool  $owned  템플릿 자신의 레이아웃인지
     * @return void 반환값 없음
     */
    private function walk(array $node, string $where, ?string $layout, bool $owned): void
    {
        $type = $node['type'] ?? null;
        $name = $node['name'] ?? null;

        if ($layout !== null && is_string($node['id'] ?? null)) {
            $this->ids[$layout][$node['id']] = true;
        }
        if ($type === 'extension_point' && is_string($name) && $layout !== null) {
            $props = is_array($node['props'] ?? null) ? array_fill_keys(array_keys($node['props']), true) : [];
            $this->points[$name][$layout] = isset($this->points[$name][$layout])
                ? array_intersect_key($this->points[$name][$layout], $props)
                : $props;
            if ($owned) {
                $this->ownedPoints[$name][$layout] = true;
            }
        } elseif (is_string($name) && $name !== '' && is_string($type) && in_array($type, NodeCompiler::COMPONENT_TYPES, true)) {
            $this->components[$name][$where] = true;
        }
        if ($owned && $layout !== null) {
            $this->collectOwned($node, $layout);
        }

        foreach ($node as $key => $value) {
            // 개발자 메모 — 화면에 쓰이지 않는 글이라 판정에 넣지 않는다
            if ($key === 'comment' || $key === '_comment') {
                continue;
            }
            if (is_array($value)) {
                $this->walk($value, $where, $layout, $owned);
            } elseif (is_string($value)) {
                if (! $owned) {
                    $this->collectTranslationKeys($value, $where);
                } elseif ($layout !== null && is_string($key) && ! isset($this->responsiveLayouts[$layout])
                    && DeprecatedLayoutSyntax::isClassKey($key) && DeprecatedLayoutSyntax::hasResponsiveClass($value)) {
                    $this->responsiveLayouts[$layout] = true;
                }
            }
        }
    }

    /**
     * 템플릿 자신의 레이아웃에서만 보는 값(핸들러 이름·API 주소)을 모읍니다.
     *
     * @param  array<int|string, mixed>  $node  노드
     * @param  string  $layout  레이아웃 이름
     * @return void 반환값 없음
     */
    private function collectOwned(array $node, string $layout): void
    {
        $handler = $node['handler'] ?? null;
        if (is_string($handler) && isset(DeprecatedLayoutSyntax::HANDLERS[$handler])) {
            $this->deprecatedHandlers[$handler][$layout] = true;
        }

        $params = is_array($node['params'] ?? null) ? $node['params'] : [];
        $method = ApiPathMatcher::methods($node['method'] ?? null) ?? ApiPathMatcher::methods($params['method'] ?? null) ?? ['GET'];
        foreach (['endpoint', 'target'] as $key) {
            $this->addCalls($node[$key] ?? null, $method, $layout);
            $this->addCalls($params[$key] ?? null, $method, $layout);
        }

        if (is_array($node['apiEndpoints'] ?? null)) {
            foreach (self::UPLOADER_METHODS as $key => $uploaderMethod) {
                $this->addCalls($node['apiEndpoints'][$key] ?? null, [$uploaderMethod], $layout);
            }
        }

        foreach ($node as $key => $value) {
            if (is_string($key) && $key !== 'endpoint' && is_string($value) && preg_match(self::ENDPOINT_KEY, $key) === 1) {
                $this->addCalls($value, ['*'], $layout);
            }
        }
    }

    /**
     * API 호출을 더합니다.
     *
     * @param  mixed  $value  주소 값
     * @param  array<int, string>  $methods  메서드 목록
     * @param  string  $layout  레이아웃 이름
     * @return void 반환값 없음
     */
    private function addCalls(mixed $value, array $methods, string $layout): void
    {
        foreach (ApiPathMatcher::pair(ApiPathMatcher::extract($value), $methods) as $call) {
            $this->apiCalls[$call['method'].' '.$call['path']][$layout] = true;
        }
    }

    /**
     * 템플릿이 주인인 다국어 키(`$t:auth.login` 처럼 확장 식별자 접두가 없는 키)를 모읍니다.
     *
     * @param  string  $value  문자열 값
     * @param  string  $where  자리 이름
     * @return void 반환값 없음
     */
    private function collectTranslationKeys(string $value, string $where): void
    {
        if (! str_contains($value, '$t:')) {
            return;
        }

        preg_match_all('/\$t:(?:defer:)?([A-Za-z][A-Za-z0-9_-]*(?:\.[A-Za-z0-9_-]+)+)(?![A-Za-z0-9_.{-])/', $value, $matches);
        foreach ($matches[1] as $key) {
            $this->translationKeys[$key][$where] = true;
        }
    }

    /**
     * 확장점이 이 템플릿에 있는지 봅니다.
     *
     * @param  string  $point  확장점 이름
     * @return bool 있으면 true
     */
    public function hasPoint(string $point): bool
    {
        return isset($this->points[$point]);
    }

    /**
     * 확장점이 놓인 레이아웃과 넘긴 속성을 돌려줍니다.
     *
     * @param  string  $point  확장점 이름
     * @return array<string, array<string, true>> 레이아웃 → 속성 집합
     */
    public function pointProps(string $point): array
    {
        return array_intersect_key($this->points[$point] ?? [], $this->ownedPoints[$point] ?? []);
    }

    /**
     * 조각이 겨냥한 레이아웃 이름에 맞는 레이아웃들을 돌려줍니다 — 확장 화면은 `{확장}.{이름}` 으로 저장된다.
     *
     * @param  string  $target  조각의 대상 레이아웃 이름
     * @return array<int, string> 레이아웃 이름 목록
     */
    public function layoutsFor(string $target): array
    {
        return array_values(array_filter(
            array_map('strval', array_keys($this->extends)),
            static fn (string $name): bool => $name === $target || str_ends_with($name, '.'.$target),
        ));
    }

    /**
     * 템플릿 자신의 레이아웃만 남깁니다 — 확장이 가진 화면의 자리는 그 확장의 책임이다.
     *
     * @param  array<int, string>  $layouts  레이아웃 이름 목록
     * @return array<int, string> 템플릿이 가진 것
     */
    public function owned(array $layouts): array
    {
        return array_values(array_filter($layouts, fn (string $layout): bool => isset($this->owned[$layout])));
    }

    /**
     * 레이아웃(과 그 부모들)에 노드 id 가 있는지 봅니다. `payment_{{index}}` 같은 동적 id 도 맞춘다.
     *
     * @param  array<int, string>  $layouts  레이아웃 이름 목록
     * @param  string  $id  노드 id
     * @return bool 있으면 true
     */
    public function hasNodeId(array $layouts, string $id): bool
    {
        $pattern = str_contains($id, '{{')
            ? '/^'.implode('.+', array_map(static fn (string $part): string => preg_quote($part, '/'), preg_split('/\{\{.*?\}\}/s', $id) ?: [])).'$/s'
            : null;

        foreach ($layouts as $layout) {
            for ($name = $layout, $guard = 0; $name !== null && isset($this->ids[$name]) && $guard < 10; $name = $this->extends[$name] ?? null, $guard++) {
                if (isset($this->ids[$name][$id])) {
                    return true;
                }
                if ($pattern !== null && preg_grep($pattern, array_map('strval', array_keys($this->ids[$name]))) !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 쓰인 컴포넌트 이름과 자리를 돌려줍니다.
     *
     * @return array<string, array<int, string>> 컴포넌트 → 자리 목록
     */
    public function components(): array
    {
        return self::lists($this->components);
    }

    /**
     * 폐지 핸들러와 쓰는 레이아웃을 돌려줍니다.
     *
     * @return array<string, array<int, string>> 핸들러 → 레이아웃 목록
     */
    public function deprecatedHandlers(): array
    {
        return self::lists($this->deprecatedHandlers);
    }

    /**
     * 템플릿이 부르는 API 와 레이아웃을 돌려줍니다.
     *
     * @return array<string, array<int, string>> `메서드 주소` → 레이아웃 목록
     */
    public function apiCalls(): array
    {
        return self::lists($this->apiCalls);
    }

    /**
     * 화면 폭 접두 클래스를 쓰는 템플릿 레이아웃을 돌려줍니다.
     *
     * @return array<int, string> 레이아웃 목록
     */
    public function responsiveLayouts(): array
    {
        return array_map('strval', array_keys($this->responsiveLayouts));
    }

    /**
     * 확장이 쓰는 템플릿 다국어 키와 자리를 돌려줍니다.
     *
     * @return array<string, array<int, string>> 키 → 자리 목록
     */
    public function translationKeys(): array
    {
        return self::lists($this->translationKeys);
    }

    /**
     * 집합 맵을 정렬된 목록 맵으로 바꿉니다.
     *
     * @param  array<string, array<string, true>>  $sets  집합 맵
     * @return array<string, array<int, string>> 목록 맵
     */
    private static function lists(array $sets): array
    {
        ksort($sets);

        return array_map(static function (array $set): array {
            $names = array_map('strval', array_keys($set));
            sort($names);

            return $names;
        }, $sets);
    }
}
